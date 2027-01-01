<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Tests\Framework\TestCase;

/**
 * Session boundary integration tests (M2 Task 1, slice 1A).
 *
 * These tests drive the ACTUAL native PHP file save handler and actual
 * session files through isolated PHP subprocesses (see Fixtures/
 * session_harness.php); session storage is never mocked. Two isolated
 * cookie jars are simulated by adopting session ids before session start,
 * which is exactly what the strict cookie-only configuration validates.
 * All project roots are temporary directories outside the repository.
 */
final class SessionBoundaryTest extends TestCase
{
    private const IDLE_SECONDS = 1800;
    private const ABSOLUTE_SECONDS = 28800;
    private const CLEANUP_BATCH = 100;

    public function testUnsafeSessionConfigurationFailsClosedBeforeStart(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        try {
            // Storage inside the public web root must be rejected.
            mkdir($root . '/public/sessions', 0700, true);
            $out = $this->runHarness($this->job($root, $this->validConfig($root . '/public/sessions'), ['action' => 'apply_only']));
            $this->assertTrue($out['threw'] !== null, 'storage inside public/ must throw: ' . json_encode($out));
            $this->assertSame(PHP_SESSION_NONE, $out['session_status'], 'no session may start for storage inside public/');
            $this->assertSame([], $this->sessionFiles($root), 'no session files may be created for unsafe config');

            // Missing storage directory must be rejected (no silent fallback).
            $out = $this->runHarness($this->job($root, $this->validConfig($root . '/storage/missing'), ['action' => 'apply_only']));
            $this->assertTrue($out['threw'] !== null, 'missing storage dir must throw');
            $this->assertSame(PHP_SESSION_NONE, $out['session_status'], 'no session may start for missing storage');
            $this->assertSame([], $this->sessionFiles($root), 'no session files may be created for missing storage');

            // Unwritable storage directory must be rejected.
            chmod($storage, 0500);
            clearstatcache();
            $out = $this->runHarness($this->job($root, $this->validConfig($storage), ['action' => 'apply_only']));
            $this->assertTrue($out['threw'] !== null, 'unwritable storage dir must throw');
            $this->assertSame(PHP_SESSION_NONE, $out['session_status'], 'no session may start for unwritable storage');
            chmod($storage, 0700);
            clearstatcache();

            // World-writable storage directory is unsafe and must be rejected.
            chmod($storage, 0777);
            clearstatcache();
            $out = $this->runHarness($this->job($root, $this->validConfig($storage), ['action' => 'apply_only']));
            $this->assertTrue($out['threw'] !== null, 'world-writable storage dir must throw');
            $this->assertSame(PHP_SESSION_NONE, $out['session_status'], 'no session may start for world-writable storage');
            chmod($storage, 0700);
            clearstatcache();

            // A regular file is not a storage directory.
            $filePath = $root . '/storage/notadir';
            file_put_contents($filePath, 'x');
            $out = $this->runHarness($this->job($root, $this->validConfig($filePath), ['action' => 'apply_only']));
            $this->assertTrue($out['threw'] !== null, 'non-directory storage path must throw');
            $this->assertSame(PHP_SESSION_NONE, $out['session_status'], 'no session may start for non-directory storage');

            // Invalid scalar values are rejected by fromArray before any start.
            // Weakened cookie flags have NO owner-approved exception (fix round 1).
            $base = $this->validConfig($storage);
            $cases = [
                'idle_seconds zero' => ['idle_seconds' => 0],
                'idle_seconds negative' => ['idle_seconds' => -5],
                'idle_seconds wrong type' => ['idle_seconds' => '1800'],
                'absolute below idle' => ['absolute_seconds' => 100],
                'absolute wrong type' => ['absolute_seconds' => 28800.5],
                'cleanup_batch zero' => ['cleanup_batch' => 0],
                'samesite invalid' => ['cookie_samesite' => 'Bogus'],
                'samesite Lax weakened' => ['cookie_samesite' => 'Lax'],
                'samesite None weakened' => ['cookie_samesite' => 'None'],
                'cookie_secure false weakened' => ['cookie_secure' => false],
                'cookie_httponly false weakened' => ['cookie_httponly' => false],
                'storage_path empty' => ['storage_path' => ''],
            ];
            foreach ($cases as $label => $override) {
                $config = ['session' => array_merge($base['session'], $override)];
                $out = $this->runHarness($this->job($root, $config, ['action' => 'apply_only']));
                $this->assertSame('fromArray', $out['threw_at'], "expected fromArray rejection for {$label}: " . json_encode($out));
                $this->assertSame(PHP_SESSION_NONE, $out['session_status'], "no session may start for {$label}");
            }
            $this->assertSame([], $this->sessionFiles($root), 'no session files may be created by any rejected config');
        } finally {
            @chmod($storage, 0700);
            $this->removeTree($root);
        }
    }

    public function testStrictCookieOnlyParametersAndPrivateStorageAreEnforced(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        try {
            $out = $this->runHarness($this->job($root, $this->validConfig($storage)));
            $this->assertNull($out['threw'], 'valid config must not throw: ' . json_encode($out['threw']));
            $this->assertSame(PHP_SESSION_ACTIVE, $out['session_status'], 'session must be active after apply()');
            $this->assertSame('files', $out['module'], 'the actual native file save handler must be used');
            $this->assertSame(realpath($storage), realpath((string)$out['save_path']), 'save path must be the private storage dir');

            $params = $out['cookie_params'];
            $this->assertSame(0, $params['lifetime'], 'session cookie must expire with the browser session');
            $this->assertSame('/', $params['path']);
            $this->assertTrue($params['secure'], 'Secure cookie flag must be enforced');
            $this->assertTrue($params['httponly'], 'HttpOnly cookie flag must be enforced');
            $this->assertSame('Strict', $params['samesite'], 'SameSite=Strict must be enforced');

            $this->assertSame('1', $out['ini']['use_strict_mode'], 'strict mode must be enabled');
            $this->assertSame('1', $out['ini']['use_only_cookies'], 'cookie-only sessions must be enforced');
            $this->assertSame('0', $out['ini']['use_trans_sid'], 'URL session ids must be disabled');
            $this->assertSame('1', $out['ini']['use_cookies'], 'cookies must be enabled');
            $this->assertSame('0', $out['ini']['cookie_lifetime'], 'cookie lifetime must be a browser-session cookie');

            // Private storage lives outside the web root but inside the project.
            $this->assertTrue(str_starts_with(realpath($storage), realpath($root) . DIRECTORY_SEPARATOR));
            $this->assertFalse(str_starts_with(realpath($storage), realpath($root . '/public') . DIRECTORY_SEPARATOR));

            // The native handler actually created exactly one session file.
            $files = glob($storage . '/sess_*') ?: [];
            $this->assertCount(1, $files, 'native handler must create the session file in private storage');
            $this->assertSame('sess_' . $out['session_id'], basename($files[0]));

            // The middleware passed the request through untouched and returned
            // the downstream response, stamping fresh session timestamps.
            $this->assertSame(['method' => 'GET', 'path' => '/'], $out['request_seen']);
            $this->assertSame(200, $out['response']['status']);
            $this->assertSame('ok', $out['response']['body']);
            $this->assertTrue(isset($out['session_data']['created_at']), 'created_at must be stamped');
            $this->assertTrue(isset($out['session_data']['last_activity']), 'last_activity must be stamped');
        } finally {
            $this->removeTree($root);
        }
    }

    public function testIdleAndAbsoluteExpiryAreEnforced(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            // Establish session A with a marker.
            $a = $this->runHarness($this->job($root, $config, ['marker' => 'IDLE-MARKER']));
            $this->assertNull($a['threw'], 'setup must not throw: ' . json_encode($a['threw']));
            $idA = $a['session_id'];
            $this->assertSame('IDLE-MARKER', $a['session_data']['marker'] ?? null);
            $this->assertTrue(is_file($storage . '/sess_' . $idA), 'session file must exist');

            // Returning request whose last activity is beyond the idle limit:
            // data must be discarded, the id regenerated and the old file removed.
            $stale = time() - self::IDLE_SECONDS - 10;
            $b = $this->runHarness($this->job($root, $config, [
                'session_id' => $idA,
                'poke' => ['last_activity' => $stale],
            ]));
            $this->assertNull($b['threw'], 'idle-expired request must not throw: ' . json_encode($b['threw']));
            $this->assertFalse(isset($b['session_data']['marker']), 'idle-expired session data must be discarded');
            $this->assertTrue($b['session_id'] !== $idA, 'idle expiry must regenerate the session id');
            $this->assertFalse(is_file($storage . '/sess_' . $idA), 'old session file must be deleted on regeneration');
            $this->assertTrue(is_file($storage . '/sess_' . $b['session_id']), 'regenerated session file must exist');
            $this->assertTrue(isset($b['session_data']['created_at'], $b['session_data']['last_activity']));

            // Establish session C, then return with an ancient created_at but
            // fresh idle time: the absolute limit must still expire it.
            $c = $this->runHarness($this->job($root, $config, ['marker' => 'ABS-MARKER']));
            $this->assertNull($c['threw']);
            $idC = $c['session_id'];
            $ancient = time() - self::ABSOLUTE_SECONDS - 10;
            $d = $this->runHarness($this->job($root, $config, [
                'session_id' => $idC,
                'poke' => ['created_at' => $ancient],
                'marker' => 'CONTROL-MARKER',
            ]));
            $this->assertNull($d['threw'], 'absolute-expired request must not throw: ' . json_encode($d['threw']));
            $this->assertFalse(isset($d['session_data']['marker']) && $d['session_data']['marker'] === 'ABS-MARKER', 'absolute-expired data must be discarded');
            $this->assertTrue($d['session_id'] !== $idC, 'absolute expiry must regenerate the session id');
            $this->assertFalse(is_file($storage . '/sess_' . $idC), 'old session file must be deleted on absolute expiry');

            // Control: a fresh returning request keeps its data and its id.
            $e = $this->runHarness($this->job($root, $config, ['session_id' => $d['session_id']]));
            $this->assertNull($e['threw']);
            $this->assertSame($d['session_id'], $e['session_id'], 'non-expired session must keep its id');
            $this->assertSame('CONTROL-MARKER', $e['session_data']['marker'] ?? null, 'non-expired session data must survive');
        } finally {
            $this->removeTree($root);
        }
    }

    public function testTwoCookieJarsAreIsolatedAndLogoutDestroysServerState(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            $markerA = 'ALPHA-' . bin2hex(random_bytes(4));
            $markerB = 'BETA-' . bin2hex(random_bytes(4));

            // Two isolated cookie jars (two independent clients).
            $a = $this->runHarness($this->job($root, $config, ['marker' => $markerA]));
            $b = $this->runHarness($this->job($root, $config, ['marker' => $markerB]));
            $this->assertNull($a['threw']);
            $this->assertNull($b['threw']);
            $idA = $a['session_id'];
            $idB = $b['session_id'];
            $this->assertTrue($idA !== $idB, 'independent clients must receive distinct session ids');
            $this->assertSame($markerA, $a['session_data']['marker'] ?? null);
            $this->assertSame($markerB, $b['session_data']['marker'] ?? null);

            // Each jar only ever sees its own server-side state.
            $a2 = $this->runHarness($this->job($root, $config, ['session_id' => $idA]));
            $this->assertSame($idA, $a2['session_id']);
            $this->assertSame($markerA, $a2['session_data']['marker'] ?? null, 'jar A must see only its own data');
            $b2 = $this->runHarness($this->job($root, $config, ['session_id' => $idB]));
            $this->assertSame($idB, $b2['session_id']);
            $this->assertSame($markerB, $b2['session_data']['marker'] ?? null, 'jar B must see only its own data');

            // File-level isolation proof on the actual save-handler files.
            $contentA = (string)file_get_contents($storage . '/sess_' . $idA);
            $contentB = (string)file_get_contents($storage . '/sess_' . $idB);
            $this->assertTrue(str_contains($contentA, $markerA));
            $this->assertFalse(str_contains($contentA, $markerB), 'jar A file must not contain jar B data');
            $this->assertTrue(str_contains($contentB, $markerB));
            $this->assertFalse(str_contains($contentB, $markerA), 'jar B file must not contain jar A data');

            // Logout destroys the server-side state of jar A only.
            $destroyed = $this->runHarness($this->job($root, $config, ['session_id' => $idA, 'action' => 'destroy']));
            $this->assertNull($destroyed['threw'], 'logout must not throw: ' . json_encode($destroyed['threw']));
            $this->assertFalse(is_file($storage . '/sess_' . $idA), 'logout must delete the server-side session file');
            $this->assertTrue(is_file($storage . '/sess_' . $idB), 'logout of jar A must not touch jar B');

            // Reusing the destroyed id: strict mode rejects it and no data returns.
            $a3 = $this->runHarness($this->job($root, $config, ['session_id' => $idA]));
            $this->assertNull($a3['threw']);
            $this->assertTrue($a3['session_id'] !== $idA, 'strict mode must reject the destroyed session id');
            $this->assertFalse(isset($a3['session_data']['marker']), 'destroyed server state must not reappear');
            $this->assertFalse(is_file($storage . '/sess_' . $idA), 'destroyed session file must stay deleted');

            // Jar B is fully intact afterwards.
            $b3 = $this->runHarness($this->job($root, $config, ['session_id' => $idB]));
            $this->assertSame($markerB, $b3['session_data']['marker'] ?? null, 'jar B state must survive jar A logout');
        } finally {
            $this->removeTree($root);
        }
    }

    public function testCleanupIsBoundedAndNoCopyExistsOutsideApprovedStore(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            $now = time();
            $old = $now - self::ABSOLUTE_SECONDS - 3600;
            // 250 long-expired session files (mtime beyond the absolute lifetime).
            for ($i = 0; $i < 250; $i++) {
                $file = $storage . '/sess_0expired' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            // 3 fresh files that must survive cleanup.
            for ($i = 0; $i < 3; $i++) {
                $file = $storage . '/sess_9fresh' . $i;
                file_put_contents($file, 'fresh');
                touch($file, $now);
            }
            clearstatcache();

            $marker = 'OW-MARKER-' . bin2hex(random_bytes(8));
            $r1 = $this->runHarness($this->job($root, $config, ['marker' => $marker]));
            $this->assertNull($r1['threw'], 'cleanup run must not throw: ' . json_encode($r1['threw']));
            $this->assertSame(150, count(glob($storage . '/sess_0expired*') ?: []), 'one cleanup call must remove at most cleanup_batch expired files');
            $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []), 'fresh files must survive cleanup');

            $r2 = $this->runHarness($this->job($root, $config));
            $this->assertNull($r2['threw']);
            $this->assertSame(50, count(glob($storage . '/sess_0expired*') ?: []), 'second cleanup call removes the next bounded batch');

            $r3 = $this->runHarness($this->job($root, $config));
            $this->assertNull($r3['threw']);
            $this->assertSame(0, count(glob($storage . '/sess_0expired*') ?: []), 'remaining expired files are removed by later bounded calls');
            $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []), 'fresh files must always survive cleanup');

            // No copy of session data may exist outside the approved store.
            $matches = $this->filesContaining($root, $marker);
            $this->assertTrue(count($matches) >= 1, 'the marker must exist inside the approved store');
            foreach ($matches as $match) {
                $this->assertTrue(
                    str_starts_with($match, $storage . DIRECTORY_SEPARATOR),
                    "session data copy outside approved store: {$match}"
                );
            }
            foreach ($this->sessionFiles($root) as $file) {
                $this->assertTrue(
                    str_starts_with($file, $storage . DIRECTORY_SEPARATOR),
                    "session file outside approved store: {$file}"
                );
            }
            // The approved store holds only native session files (no logs,
            // backups or second copies).
            foreach (glob($storage . '/*') ?: [] as $file) {
                $this->assertTrue(
                    str_starts_with(basename($file), 'sess_'),
                    'unexpected non-session file in the approved store: ' . basename($file)
                );
            }
        } finally {
            $this->removeTree($root);
        }
    }

    public function testNonPrivateDirectoryModesAndSymlinkedPathsAreRejected(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        try {
            // Group/other permission bits are not private: 0755 lets other local
            // users list session ids, 0770 lets group users replace files.
            foreach ([0755, 0770, 0777] as $mode) {
                chmod($storage, $mode);
                clearstatcache();
                $out = $this->runHarness($this->job($root, $this->validConfig($storage), ['action' => 'apply_only']));
                $this->assertTrue($out['threw'] !== null, sprintf('mode %o must be rejected', $mode));
                $this->assertSame(PHP_SESSION_NONE, $out['session_status'], sprintf('no session may start for mode %o', $mode));
                $this->assertSame([], $this->sessionFiles($root), sprintf('no session files for mode %o', $mode));
            }
            chmod($storage, 0700);
            clearstatcache();

            // A symlinked storage directory must be rejected.
            $realDir = $root . '/storage/real';
            mkdir($realDir, 0700, true);
            $linkDir = $root . '/storage/link';
            symlink($realDir, $linkDir);
            $out = $this->runHarness($this->job($root, $this->validConfig($linkDir), ['action' => 'apply_only']));
            $this->assertTrue($out['threw'] !== null, 'symlinked storage directory must be rejected');
            $this->assertSame(PHP_SESSION_NONE, $out['session_status']);

            // A symlinked PARENT directory must be rejected as well.
            $realParent = $root . '/realparent';
            mkdir($realParent . '/sessions', 0700, true);
            $linkParent = $root . '/linkparent';
            symlink($realParent, $linkParent);
            $out = $this->runHarness($this->job($root, $this->validConfig($linkParent . '/sessions'), ['action' => 'apply_only']));
            $this->assertTrue($out['threw'] !== null, 'symlinked parent directory must be rejected');
            $this->assertSame(PHP_SESSION_NONE, $out['session_status']);
        } finally {
            @chmod($storage, 0700);
            $this->removeTree($root);
        }
    }

    public function testNativeFilesHandlerIsRequiredBeforeStartup(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        try {
            // A host that registered a non-files save handler must fail closed
            // BEFORE session_start(): the dummy handler must never write.
            $out = $this->runHarness($this->job($root, $this->validConfig($storage), [
                'action' => 'apply_only',
                'dummy_handler' => true,
            ]));
            $this->assertTrue($out['threw'] !== null, 'non-files save handler must be rejected: ' . json_encode($out));
            $this->assertSame(PHP_SESSION_NONE, $out['session_status'], 'no session may start with a non-files handler');
            $this->assertSame(0, $out['dummy_writes'], 'the non-files handler must never write session state');
            $this->assertSame([], $this->sessionFiles($root), 'no session files may be created');
        } finally {
            $this->removeTree($root);
        }
    }

    public function testRequiredIniSettingsAreVerifiedBeforeSessionStart(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        try {
            // (a) Isolated setting application: an ini_set() that FAILS must
            // throw, naming the setting. An unknown key takes the same
            // return-false branch as a host-locked php.ini setting (which
            // cannot be simulated from userland on this host — recorded
            // honestly here and in the fix report). Before the fix the
            // helper did not exist and apply() ignored every ini_set() result.
            $out = $this->runIniProbe($this->iniJob($root, $this->validConfig($storage), [
                'helper' => ['key' => 'session.ow_nonexistent_probe', 'value' => '1'],
            ]));
            $this->assertSame('RuntimeException', $out['threw']['class'] ?? null, 'a failed ini_set() must throw RuntimeException: ' . json_encode($out));
            $this->assertTrue(
                str_contains((string)($out['threw']['message'] ?? ''), 'session.ow_nonexistent_probe'),
                'the failure must name the setting: ' . json_encode($out)
            );

            // (b) Isolated setting application: a cleanly applied setting must
            // read back the exact effective value (a non-default value proves
            // the set actually happened).
            $out = $this->runIniProbe($this->iniJob($root, $this->validConfig($storage), [
                'helper' => ['key' => 'session.gc_maxlifetime', 'value' => '1234'],
            ]));
            $this->assertNull($out['threw'], 'a cleanly applied setting must not throw: ' . json_encode($out));
            $this->assertSame('1234', $out['helper_effective'], 'the effective value must be read back after applying');

            // (c) End-to-end adverse: output before apply() makes every session
            // ini_set() fail ("headers already sent" — the same ini_set()
            // failure branch as a host-locked setting). apply() must fail
            // closed at the FIRST unverifiable setting, before session_start().
            $out = $this->runIniProbe(
                $this->iniJob($root, $this->validConfig($storage), ['early_output' => true]),
                true
            );
            $this->assertSame('RuntimeException', $out['threw']['class'] ?? null, 'unapplicable ini settings must fail closed: ' . json_encode($out));
            $this->assertSame('apply', $out['threw_at']);
            $this->assertTrue(
                str_contains((string)($out['threw']['message'] ?? ''), 'session.save_path'),
                'the first unverifiable setting must be named: ' . json_encode($out)
            );
            $this->assertSame(PHP_SESSION_NONE, $out['session_status'], 'no session may start when required ini settings cannot be verified');
            $this->assertSame([], $this->sessionFiles($root), 'no session files may be created on the adverse path');

            // (d) Control: without the adverse trigger the same probe applies
            // cleanly, proving the probe itself is valid. Immediate-pass
            // characterization (guards the probe, not the fixed behavior).
            $out = $this->runIniProbe($this->iniJob($root, $this->validConfig($storage)));
            $this->assertNull($out['threw'], 'control apply() must not throw: ' . json_encode($out));
            $this->assertSame(PHP_SESSION_ACTIVE, $out['session_status']);
            $this->assertSame(realpath($storage), realpath((string)$out['save_path']));
        } finally {
            $this->removeTree($root);
        }
    }

    public function testNativeGcIsDisabledAndCleanupIsDeterministic(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            $now = time();
            $old = $now - self::ABSOLUTE_SECONDS - 3600;
            for ($i = 0; $i < 250; $i++) {
                $file = $storage . '/sess_0expired' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            for ($i = 0; $i < 3; $i++) {
                $file = $storage . '/sess_9fresh' . $i;
                file_put_contents($file, 'fresh');
                touch($file, $now);
            }
            clearstatcache();

            // Hostile inherited GC settings (probability 1, divisor 1) must be
            // overridden by apply(); cleanup stays exactly batch-bounded. The
            // deletion count and remaining files are deterministic; the
            // examined count is order-dependent (the deletion cap can bind
            // first) and is proven exactly in testCleanupBoundsTotalExaminationWork.
            $jar = null;
            $expectedRemaining = [150, 50, 0];
            $expectedRemoved = [100, 100, 50];
            foreach ([1, 2, 3] as $run) {
                $job = $this->job($root, $config, ['hostile_gc' => true]);
                if ($jar !== null) {
                    $job['session_id'] = $jar; // same jar: no extra session files accumulate
                }
                $out = $this->runHarness($job);
                $this->assertNull($out['threw'], "run {$run} must not throw: " . json_encode($out['threw']));
                $this->assertSame('0', $out['gc_probability'], 'apply() must disable native GC');
                $jar = $out['session_id'];
                $remaining = count(glob($storage . '/sess_0expired*') ?: []);
                $this->assertSame($expectedRemaining[$run - 1], $remaining, "run {$run}: expired files remaining");
                $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []), "run {$run}: fresh files survive");
                $stats = $out['cleanup'] ?? null;
                $this->assertSame($expectedRemoved[$run - 1], $stats['removed'] ?? null, "run {$run}: exactly the bounded batch removed (native GC would have deleted all 250 at start)");
                $this->assertTrue(($stats['examined'] ?? 0) >= ($stats['removed'] ?? 0), "run {$run}: examined covers removed");
                // Native handler creates session files with owner-only mode.
                $ownFile = $storage . '/sess_' . $jar;
                $this->assertTrue(is_file($ownFile));
                $this->assertSame(0600, fileperms($ownFile) & 0777, 'session files must be created 0600');
            }
        } finally {
            $this->removeTree($root);
        }
    }

    public function testCleanupBoundsTotalExaminationWork(): void
    {
        $root = $this->makeProjectRoot();
        $root2 = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $storage2 = $root2 . '/storage/sessions';
        try {
            // Scenario 1: all files expired, batch 10 (examination cap 100,
            // deletion cap 10). The deletion cap binds first: exactly 10
            // examined, 10 removed, 190 remain. Names avoid the hex session-id
            // charset so globs cannot collide with the real session file.
            $config = $this->validConfig($storage);
            $config['session']['cleanup_batch'] = 10;
            $now = time();
            $old = $now - self::ABSOLUTE_SECONDS - 3600;
            for ($i = 0; $i < 200; $i++) {
                $file = $storage . '/sess_x' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            clearstatcache();
            $out = $this->runHarness($this->job($root, $config));
            $this->assertNull($out['threw']);
            $stats = $out['cleanup'] ?? null;
            $this->assertSame(10, $stats['removed'] ?? null, 'deletion cap binds at batch size');
            // Recorded contract correction (fix round 2, Important 3): every
            // traversed non-dot entry is now charged against the examination
            // cap BEFORE filtering, including the current session's own file.
            // The own file's directory position is hash-ordered, so examined
            // is 10 (own file beyond the deletion-cap break) or 11 (own file
            // charged inside the traversed prefix); removed and the remaining
            // file count stay exact.
            $this->assertTrue(
                in_array($stats['examined'] ?? null, [10, 11], true),
                'examination must charge every traversed entry including possibly the own session file: ' . json_encode($stats)
            );
            $this->assertSame(190, count(glob($storage . '/sess_x*') ?: []));

            // Scenario 2: mostly FRESH files (which never increment the
            // deletion counter) plus a few expired ones. The TOTAL examination
            // cap (10x batch = 100) must bind: exactly 100 files examined even
            // though 155 candidates exist. The deletion cap (10) can never bind
            // here because only 5 expired files exist.
            $config2 = $this->validConfig($storage2);
            $config2['session']['cleanup_batch'] = 10;
            for ($i = 0; $i < 150; $i++) {
                file_put_contents($storage2 . '/sess_zf' . str_pad((string)$i, 4, '0', STR_PAD_LEFT), 'fresh');
            }
            for ($i = 0; $i < 5; $i++) {
                $file = $storage2 . '/sess_qe' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            clearstatcache();
            $out2 = $this->runHarness($this->job($root2, $config2));
            $this->assertNull($out2['threw']);
            $stats = $out2['cleanup'] ?? null;
            $this->assertSame(100, $stats['examined'] ?? null, 'total examination work must be capped at 10x batch');
            $this->assertTrue(($stats['removed'] ?? 99) <= 5, 'at most the 5 expired files can be removed');
            $this->assertSame(150, count(glob($storage2 . '/sess_zf*') ?: []), 'fresh files always survive');
        } finally {
            $this->removeTree($root);
            $this->removeTree($root2);
        }
    }

    public function testCleanupChargesEveryTraversedEntryBeforeFiltering(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        $config['session']['cleanup_batch'] = 10; // examination cap 100, deletion cap 10
        try {
            $old = time() - self::ABSOLUTE_SECONDS - 3600;
            // 150 non-session files, 5 non-session directories and 2
            // directories whose names LOOK like session files: every traversed
            // non-dot entry must be charged against the total examination cap
            // BEFORE any prefix filtering or isFile() stat work (fix round 2,
            // Important 3 — previously only session-file candidates were
            // charged, so arbitrary numbers of other_* entries were traversed
            // uncounted).
            for ($i = 0; $i < 150; $i++) {
                file_put_contents($storage . '/other_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT), 'x');
            }
            for ($i = 0; $i < 5; $i++) {
                mkdir($storage . '/other_dir_' . $i);
            }
            for ($i = 0; $i < 2; $i++) {
                mkdir($storage . '/sess_dir_' . $i);
            }
            // Only 3 expired session files exist, so the deletion cap (10) can
            // never bind; the examination cap (100) must bind at exactly 100
            // charged entries regardless of directory iteration order.
            for ($i = 0; $i < 3; $i++) {
                $file = $storage . '/sess_xe' . $i;
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            clearstatcache();

            $out = $this->runHarness($this->job($root, $config));
            $this->assertNull($out['threw'], 'cleanup must not throw: ' . json_encode($out['threw']));
            $stats = $out['cleanup'] ?? null;
            $this->assertSame(100, $stats['examined'] ?? null, 'every traversed non-dot entry must be charged before filtering, so the total cap binds at exactly 100');
            $this->assertTrue(($stats['removed'] ?? 99) <= 3, 'at most the 3 expired session files can be removed');
            $this->assertSame(0, $stats['delete_failures'] ?? null, 'no deletion failures in a writable store');
            $this->assertSame(150, count(glob($storage . '/other_0*') ?: []), 'non-session files must never be touched');
            $this->assertSame(5, count(glob($storage . '/other_dir_*', GLOB_ONLYDIR) ?: []), 'non-session directories must never be touched');
            $this->assertSame(2, count(glob($storage . '/sess_dir_*', GLOB_ONLYDIR) ?: []), 'session-shaped directories must never be removed');
            $this->assertSame(200, $out['response']['status'] ?? null, 'the request must still be served');
        } finally {
            $this->removeTree($root);
        }
    }

    public function testCleanupCountsOnlySuccessfulUnlinks(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        $config['session']['cleanup_batch'] = 10;
        try {
            $old = time() - self::ABSOLUTE_SECONDS - 3600;
            for ($i = 0; $i < 3; $i++) {
                $file = $storage . '/sess_xu' . $i;
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            clearstatcache();

            // Adverse filesystem: after apply() created the own session file,
            // the store is locked to owner read/execute (0500) — reading and
            // locking files still works, but unlink() fails (no write
            // permission on the directory). A failed deletion must NEVER be
            // counted as removed (fix round 2, Important 3 / Minor 2); the
            // file remains for a later pass and the failure is reported
            // explicitly in the cleanup telemetry.
            $out = $this->runHarness($this->job($root, $config, ['dir_mode' => 0500]));
            $this->assertNull($out['threw'], 'cleanup must not throw on unlink failure: ' . json_encode($out['threw']));
            $stats = $out['cleanup'] ?? null;
            $this->assertSame(0, $stats['removed'] ?? null, 'failed unlinks must not be counted as removed');
            $this->assertSame(3, $stats['delete_failures'] ?? null, 'failed unlinks must be reported explicitly');
            $this->assertSame(4, $stats['examined'] ?? null, 'all traversed entries (3 expired files + own file) must be charged');
            $this->assertSame(3, count(glob($storage . '/sess_xu*') ?: []), 'undeletable files must remain for a later pass');
            $this->assertSame(200, $out['response']['status'] ?? null, 'the request must still be served');
            $this->assertTrue(is_file($storage . '/sess_' . $out['session_id']), 'own session file must exist');
        } finally {
            @chmod($storage, 0700);
            $this->removeTree($root);
        }
    }

    public function testMalformedSessionStateIsDiscardedAndExpiryBoundaryIsInclusive(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            // Corrupt/legacy state (non-integer timestamp) with other data
            // present must be discarded entirely and the id regenerated —
            // not stamped fresh while preserving the old data (fix round 1,
            // Minor 1, fixed and declared in the fix report).
            $a = $this->runHarness($this->job($root, $config, ['marker' => 'CORRUPT-MARKER']));
            $this->assertNull($a['threw']);
            $jarA = $a['session_id'];
            $b = $this->runHarness($this->job($root, $config, [
                'session_id' => $jarA,
                'poke' => ['created_at' => 'not-an-integer'],
            ]));
            $this->assertNull($b['threw']);
            $this->assertFalse(isset($b['session_data']['marker']), 'corrupt session state must be discarded');
            $this->assertTrue($b['session_id'] !== $jarA, 'corrupt state must regenerate the id');
            $this->assertFalse(is_file($storage . '/sess_' . $jarA), 'corrupt session file must be deleted');

            // Expiry boundary is inclusive: exactly idle_seconds of inactivity
            // expires the session (>= semantics, verified against the child
            // clock via relative pokes so the assertion is deterministic).
            $c = $this->runHarness($this->job($root, $config, ['marker' => 'BOUNDARY-MARKER']));
            $this->assertNull($c['threw']);
            $jarC = $c['session_id'];
            $d = $this->runHarness($this->job($root, $config, [
                'session_id' => $jarC,
                'poke' => ['last_activity' => ['$now_minus' => self::IDLE_SECONDS]],
            ]));
            $this->assertNull($d['threw']);
            $this->assertFalse(isset($d['session_data']['marker']), 'exactly idle_seconds of inactivity must expire the session');
            $this->assertTrue($d['session_id'] !== $jarC, 'boundary expiry must regenerate the id');

            // Control: comfortably inside the idle window keeps data and id.
            $e = $this->runHarness($this->job($root, $config, ['marker' => 'INSIDE-MARKER']));
            $jarE = $e['session_id'];
            $f = $this->runHarness($this->job($root, $config, [
                'session_id' => $jarE,
                'poke' => ['last_activity' => ['$now_minus' => self::IDLE_SECONDS - 60]],
            ]));
            $this->assertNull($f['threw']);
            $this->assertSame($jarE, $f['session_id'], 'inside the idle window the id must be kept');
            $this->assertSame('INSIDE-MARKER', $f['session_data']['marker'] ?? null);
        } finally {
            $this->removeTree($root);
        }
    }

    public function testImpossibleFutureTimestampsAreDiscardedAndRegenerated(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            // Semantically impossible FUTURE integer timestamps (corrupted or
            // locally manipulated session state) must never extend lifetimes:
            // the state is discarded entirely and the id regenerated (fix
            // round 2, Minor 3). Before the fix only is_int() was checked, so
            // a future created_at postponed absolute expiry while preserving
            // all other data under a fresh idle stamp.
            $a = $this->runHarness($this->job($root, $config, ['marker' => 'FUTURE-MARKER']));
            $this->assertNull($a['threw']);
            $jarA = $a['session_id'];
            $future = time() + 3600;
            $b = $this->runHarness($this->job($root, $config, [
                'session_id' => $jarA,
                'poke' => [
                    'created_at' => $future,
                    'last_activity' => $future,
                    'legacy_data' => 'KEEP-ME',
                ],
            ]));
            $this->assertNull($b['threw'], 'future-timestamp state must be handled without throwing: ' . json_encode($b['threw']));
            $this->assertTrue($b['session_id'] !== $jarA, 'impossible future timestamps must regenerate the session id');
            $this->assertFalse(isset($b['session_data']['legacy_data']), 'future-timestamp state must be discarded entirely');
            $this->assertFalse(isset($b['session_data']['marker']), 'future-timestamp state must discard prior data');
            $createdAt = $b['session_data']['created_at'] ?? null;
            $this->assertTrue(is_int($createdAt), 'fresh timestamps must be stamped');
            $this->assertTrue($createdAt <= time() + 5, 'stamped created_at must not be in the future');
            $this->assertTrue($createdAt >= time() - 60, 'stamped created_at must be fresh');
            $this->assertFalse(is_file($storage . '/sess_' . $jarA), 'old session file must be deleted on regeneration');
            $this->assertTrue(is_file($storage . '/sess_' . $b['session_id']), 'regenerated session file must exist');
        } finally {
            $this->removeTree($root);
        }
    }

    /**
     * Fix round 3 (re-review Minor 4): session_regenerate_id(true) returns
     * false when headers were already sent; the middleware must fail closed
     * (throw, contained by the kernel boundary as a decorated 500) instead of
     * continuing with a stale session id.
     */
    public function testRegenerationFailureFailsContained(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            $a = $this->runHarness($this->job($root, $config, ['marker' => 'REGEN-MARKER']));
            $this->assertNull($a['threw']);
            $jarA = $a['session_id'];

            // Return with an EXPIRED state (forces discardAndRegenerate) while
            // output was already sent after apply(): session_regenerate_id()
            // fails. The result goes to a file because stdout is polluted.
            $resultFile = tempnam(sys_get_temp_dir(), 'ow_regen_result_');
            $this->assertTrue(is_string($resultFile));
            $stale = time() - self::IDLE_SECONDS - 10;
            $out = $this->runHarness($this->job($root, $config, [
                'session_id' => $jarA,
                'poke' => ['last_activity' => $stale],
                'output_before_handle' => true,
                'result_file' => $resultFile,
            ]), true);
            $this->assertTrue($out['threw'] !== null, 'a failed session_regenerate_id must throw, not be ignored: ' . json_encode($out));
            $this->assertSame('handle', $out['threw_at']);
            $this->assertTrue(
                str_contains((string)($out['threw']['message'] ?? ''), 'regenerat'),
                'the failure must name regeneration: ' . json_encode($out['threw'])
            );
        } finally {
            $this->removeTree($root);
        }
    }

    /** @return array{session: array<string, mixed>} */
    private function validConfig(string $storagePath): array
    {
        return [
            'session' => [
                'storage_path' => $storagePath,
                'idle_seconds' => self::IDLE_SECONDS,
                'absolute_seconds' => self::ABSOLUTE_SECONDS,
                'cleanup_batch' => self::CLEANUP_BATCH,
                'cookie_secure' => true,
                'cookie_httponly' => true,
                'cookie_samesite' => 'Strict',
            ],
        ];
    }

    /** @param array<string, mixed> $config @param array<string, mixed> $overrides @return array<string, mixed> */
    private function job(string $root, array $config, array $overrides = []): array
    {
        return array_merge([
            'project_root' => $root,
            'config' => $config,
            'session_id' => null,
            'action' => 'handle',
            'poke' => null,
            'marker' => null,
            'request' => ['method' => 'GET', 'uri' => '/', 'remote_addr' => '127.0.0.1'],
        ], $overrides);
    }

    /** @param array<string, mixed> $job @return array<string, mixed> */
    /**
     * @param array<string, mixed> $job
     * @return array<string, mixed>
     */
    private function runHarness(array $job, bool $expectHeaderWarnings = false): array
    {
        $jobFile = tempnam(sys_get_temp_dir(), 'ow_job_');
        if ($jobFile === false) {
            $this->fail('could not create harness job file');
        }
        file_put_contents($jobFile, (string)json_encode($job));
        $command = [PHP_BINARY, $this->harnessPath(), $jobFile, $this->repoRoot()];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            @unlink($jobFile);
            $this->fail('could not start harness process');
        }
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        @unlink($jobFile);
        // Jobs that deliberately pollute stdout (output_before_handle) write
        // their result to a file instead (fix round 3, Minor 4).
        if (isset($job['result_file']) && is_string($job['result_file']) && $job['result_file'] !== '') {
            $raw = (string)@file_get_contents($job['result_file']);
            @unlink($job['result_file']);
        } else {
            $raw = $stdout;
        }
        $out = json_decode($raw, true);
        if (!is_array($out)) {
            $this->fail("harness did not return JSON (exit {$exit})\nstdout: {$stdout}\nstderr: {$stderr}");
        }
        if ($exit !== 0) {
            $this->fail("harness exited with code {$exit}\nstdout: {$stdout}\nstderr: {$stderr}");
        }
        // Fix round 2, Minor 7: successful subprocess runs must not emit
        // warnings — stderr is required empty so the zero-warning claim is
        // continuously evidenced, not assumed. Jobs that deliberately trigger
        // a known PHP warning pass $expectHeaderWarnings and every line is
        // classified explicitly.
        if ($expectHeaderWarnings) {
            $lines = array_values(array_filter(
                array_map('trim', explode("\n", $stderr)),
                static fn (string $line): bool => $line !== ''
            ));
            foreach ($lines as $line) {
                $this->assertTrue(
                    str_contains($line, 'headers have already been sent'),
                    'unclassified subprocess stderr line: ' . $line
                );
            }
        } else {
            $this->assertSame('', trim($stderr), 'successful session harness run must not emit warnings/notices on stderr');
        }
        return $out;
    }

    /** @param array<string, mixed> $config @param array<string, mixed> $overrides @return array<string, mixed> */
    private function iniJob(string $root, array $config, array $overrides = []): array
    {
        $resultFile = tempnam(sys_get_temp_dir(), 'ow_ini_result_');
        if ($resultFile === false) {
            $this->fail('could not create ini probe result file');
        }
        return array_merge([
            'project_root' => $root,
            'config' => $config,
            'result_file' => $resultFile,
            'early_output' => false,
            'helper' => null,
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $job
     * @return array<string, mixed>
     */
    private function runIniProbe(array $job, bool $expectHeaderWarnings = false): array
    {
        $jobFile = tempnam(sys_get_temp_dir(), 'ow_inijob_');
        if ($jobFile === false) {
            $this->fail('could not create ini probe job file');
        }
        file_put_contents($jobFile, (string)json_encode($job));
        $command = [PHP_BINARY, __DIR__ . '/Fixtures/session_ini_probe.php', $jobFile, $this->repoRoot()];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            @unlink($jobFile);
            $this->fail('could not start ini probe process');
        }
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        @unlink($jobFile);
        $resultFile = (string)$job['result_file'];
        $raw = (string)@file_get_contents($resultFile);
        @unlink($resultFile);
        $out = json_decode($raw, true);
        if ($exit !== 0 || !is_array($out)) {
            $this->fail("ini probe failed (exit {$exit})\nstdout: {$stdout}\nstderr: {$stderr}\nresult: {$raw}");
        }
        // Subprocess warning evidence (fix round 2, Minor 7 direction):
        // successful runs require empty or explicitly classified stderr.
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $stderr)),
            static fn (string $line): bool => $line !== ''
        ));
        if ($expectHeaderWarnings) {
            foreach ($lines as $line) {
                $this->assertTrue(
                    str_contains($line, 'headers have already been sent'),
                    'unclassified subprocess stderr line: ' . $line
                );
            }
        } else {
            $this->assertSame([], $lines, 'successful ini probe must not emit warnings: ' . $stderr);
        }
        return $out;
    }

    private function harnessPath(): string
    {
        return __DIR__ . '/Fixtures/session_harness.php';
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function makeProjectRoot(): string
    {
        $root = sys_get_temp_dir() . '/ow_sess_' . bin2hex(random_bytes(6));
        mkdir($root . '/public', 0700, true);
        mkdir($root . '/storage/sessions', 0700, true);
        return $root;
    }

    /** @return list<string> */
    private function sessionFiles(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && str_starts_with($file->getFilename(), 'sess_')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);
        return $files;
    }

    /** @return list<string> */
    private function filesContaining(string $root, string $needle): array
    {
        $matches = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $contents = @file_get_contents($file->getPathname());
            if (is_string($contents) && str_contains($contents, $needle)) {
                $matches[] = $file->getPathname();
            }
        }
        return $matches;
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($dir);
    }
}
