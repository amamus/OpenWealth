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
            // (a) No copy of session data may exist outside the approved store
            // (handle run on a small store, where the pre-session cleanup
            // completes within budget — fix round 3 order).
            $marker = 'OW-MARKER-' . bin2hex(random_bytes(8));
            $r1 = $this->runHarness($this->job($root, $config, ['marker' => $marker]));
            $this->assertNull($r1['threw'], 'request must not throw: ' . json_encode($r1['threw']));
            $this->assertSame(200, $r1['response']['status'] ?? null);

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
            // The approved store holds only native session files plus the
            // documented empty technical lock file (.cleanup.lock, owner-only,
            // ADR-0013) — no logs, backups, planning data or second copies.
            foreach (glob($storage . '/*') ?: [] as $file) {
                $base = basename($file);
                $this->assertTrue(
                    str_starts_with($base, 'sess_') || $base === '.cleanup.lock',
                    'unexpected file in the approved store: ' . $base
                );
            }

            // (b) Bounded removal with explicit operation budgets (cleanup
            // action — pre-session pass, no session_start; fix round 3,
            // Important 3 / ADR-0013).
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

            // Cap-binding pass: deletion_cap 100 with a generous work budget →
            // explicit SATURATED at the 101st expired file (END not proven),
            // exactly 100 removed, truthful telemetry — never silent success.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'deletion_cap' => 100, 'max_work' => 1000000,
            ]));
            $this->assertNull($out['threw'], 'cleanup pass must not throw: ' . json_encode($out['threw']));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('SATURATED', $c['status'] ?? null, 'cap exhaustion before proven END must be explicit SATURATED');
            $this->assertSame('deletion_cap', $c['reason'] ?? null);
            $this->assertSame(100, $c['removed'] ?? null, 'exactly the bounded batch is removed');
            $this->assertFalse($c['end_proven'] ?? true, 'END must not be claimed when the cap bound');
            $this->assertSame(150, count(glob($storage . '/sess_0expired*') ?: []));
            $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []), 'fresh files must survive cleanup');

            // Completion pass: cap and budget sufficient → COMPLETE with proven
            // END; the remaining expired files are removed.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'deletion_cap' => 250, 'max_work' => 1000000,
            ]));
            $this->assertNull($out['threw']);
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertTrue($c['end_proven'] ?? false, 'COMPLETE requires proven END');
            $this->assertSame(150, $c['removed'] ?? null);
            $this->assertSame(0, count(glob($storage . '/sess_0expired*') ?: []), 'all expired files removed by the completing pass');
            $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []), 'fresh files must always survive cleanup');

            // A further complete pass is idempotent.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'deletion_cap' => 250, 'max_work' => 1000000,
            ]));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertSame(0, $c['removed'] ?? null, 'a further complete pass removes nothing (idempotent)');
            $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []));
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
            // (a) Hostile inherited GC settings (probability 1, divisor 1) must
            // be overridden by apply() — native GC would otherwise delete all
            // 250 expired files at session_start outside any bound.
            $now = time();
            $old = $now - self::ABSOLUTE_SECONDS - 3600;
            for ($i = 0; $i < 250; $i++) {
                $file = $storage . '/sess_0expired' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            clearstatcache();
            $out = $this->runHarness($this->job($root, $config, ['action' => 'apply_only', 'hostile_gc' => true]));
            $this->assertNull($out['threw'], 'apply must not throw: ' . json_encode($out['threw']));
            $this->assertSame('0', $out['gc_probability'], 'apply() must disable native GC');
            $this->assertSame(250, count(glob($storage . '/sess_0expired*') ?: []), 'native GC must not have deleted anything at start');

            // (b) Deterministic bounded removal via the operation-accounted
            // cleanup pass (fix round 3): a cap-binding pass is explicitly
            // SATURATED with exactly the bounded batch removed; a completing
            // pass proves END and removes the rest; a further pass is
            // idempotent. Fresh files always survive.
            for ($i = 0; $i < 3; $i++) {
                $file = $storage . '/sess_9fresh' . $i;
                file_put_contents($file, 'fresh');
                touch($file, $now);
            }
            clearstatcache();

            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'deletion_cap' => 100, 'max_work' => 1000000, 'hostile_gc' => true,
            ]));
            $this->assertNull($out['threw'], 'cap-binding pass must not throw: ' . json_encode($out['threw']));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('SATURATED', $c['status'] ?? null);
            $this->assertSame('deletion_cap', $c['reason'] ?? null);
            $this->assertSame(100, $c['removed'] ?? null, 'exactly the bounded batch removed (native GC would have deleted all 250)');
            $this->assertFalse($c['end_proven'] ?? true);
            $this->assertSame(150, count(glob($storage . '/sess_0expired*') ?: []), 'expired files remaining after the bounded pass');
            $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []), 'fresh files survive');

            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'deletion_cap' => 250, 'max_work' => 1000000,
            ]));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null, 'sufficient cap and budget complete the pass');
            $this->assertTrue($c['end_proven'] ?? false);
            $this->assertSame(150, $c['removed'] ?? null);
            $this->assertSame(0, count(glob($storage . '/sess_0expired*') ?: []));
            $this->assertSame(3, count(glob($storage . '/sess_9fresh*') ?: []));

            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'deletion_cap' => 250, 'max_work' => 1000000,
            ]));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertSame(0, $c['removed'] ?? null, 'idempotent: nothing left to remove');

            // (c) Native handler still creates session files owner-only.
            $out = $this->runHarness($this->job($root, $config, ['hostile_gc' => true]));
            $this->assertNull($out['threw']);
            $this->assertSame('0', $out['gc_probability']);
            $ownFile = $storage . '/sess_' . $out['session_id'];
            $this->assertTrue(is_file($ownFile));
            $this->assertSame(0600, fileperms($ownFile) & 0777, 'session files must be created 0600');
        } finally {
            $this->removeTree($root);
        }
    }

    /**
     * Fix round 3 (Important 3 / ADR-0013) — replaces the round-2 examination
     * cap test: cleanup now uses ONE explicit operation budget with per-operation
     * charging, and COMPLETE requires a proven END including the charged final
     * unsuccessful read. Boundary tests pin the exact accounting (cost table
     * documented in SessionCleanup's docblock):
     *   empty store      = construct 1 + rewind 1 + 2 dots x 3 + final valid 1 = 9
     *   + 1 foreign file = 9 + (valid 1 + current 1 + next 1)              = 12
     *   + 1 expired file = 12 + (isFile 1 + clearstatcache 1 + filemtime 1
     *                       + open 1 + close reserve 1 + lock 1 + unlock
     *                       reserve 1 + recheck clearstatcache 1 + recheck
     *                       stat 1 + unlink 1)                           = 22
     * C-1 must SATURATE at the END-proving read (end_proven false); C must
     * COMPLETE with remaining_work 0; C+1 must COMPLETE with remaining_work 1.
     */
    public function testCleanupOperationBudgetBoundariesAreExact(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            // --- Empty store: total cost 9. ---
            $run = fn(int $maxWork) => $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'max_work' => $maxWork, 'deletion_cap' => 10,
            ]))['cleanup'] ?? null;

            $c = $run(8); // C-1: cannot afford the END-proving final read
            $this->assertSame('SATURATED', $c['status'] ?? null, 'C-1 must saturate');
            $this->assertSame('budget', $c['reason'] ?? null);
            $this->assertFalse($c['end_proven'] ?? true, 'C-1 must not claim proven END');
            $this->assertSame(0, $c['remaining_work'] ?? null);

            $c = $run(9); // C: exact fit
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertTrue($c['end_proven'] ?? false, 'C must prove END via the charged final read');
            $this->assertSame(0, $c['remaining_work'] ?? null);
            $this->assertSame(0, $c['examined'] ?? null);

            $c = $run(10); // C+1
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertSame(1, $c['remaining_work'] ?? null);

            // --- One foreign file: total cost 12. ---
            file_put_contents($storage . '/foreign.txt', 'x');
            clearstatcache();
            $c = $run(11); // C-1
            $this->assertSame('SATURATED', $c['status'] ?? null);
            $this->assertFalse($c['end_proven'] ?? true, 'the final read must be charged: C-1 cannot prove END');
            $this->assertSame(1, $c['examined'] ?? null, 'the foreign entry was examined and charged');
            $this->assertTrue(is_file($storage . '/foreign.txt'), 'foreign files are never touched');

            $c = $run(12); // C
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertTrue($c['end_proven'] ?? false);
            $this->assertSame(1, $c['examined'] ?? null);
            $this->assertSame(0, $c['remaining_work'] ?? null);
            unlink($storage . '/foreign.txt');
            clearstatcache();

            // --- One expired session file: total cost 22 (deletion_cap 10). ---
            $old = time() - self::ABSOLUTE_SECONDS - 3600;
            $expired = $storage . '/sess_boundary1';
            file_put_contents($expired, 'expired');
            touch($expired, $old);
            clearstatcache();

            $c = $run(21); // C-1: the file is deleted but END cannot be proven
            $this->assertSame('SATURATED', $c['status'] ?? null);
            $this->assertFalse($c['end_proven'] ?? true, 'even after a deletion, C-1 cannot prove END');
            $this->assertSame(1, $c['removed'] ?? null, 'the deletion itself was afforded and performed');
            $this->assertFalse(is_file($expired));

            // Recreate and run with the exact budget.
            file_put_contents($expired, 'expired');
            touch($expired, $old);
            clearstatcache();
            $c = $run(22); // C
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertTrue($c['end_proven'] ?? false);
            $this->assertSame(1, $c['removed'] ?? null);
            $this->assertSame(0, $c['remaining_work'] ?? null);
            $this->assertFalse(is_file($expired), 'the expired file is removed on a completing pass');
        } finally {
            $this->removeTree($root);
        }
    }

    /**
     * Fix round 4 (operation accounting, locked path): a locked expired entry
     * costs exactly 9 work units including its initial clearstatcache (unlock
     * reserve refunded; 10 without). It fails before the under-lock recheck,
     * so only one cache clear is charged. With the 9-unit store overhead a
     * single-locked-entry store needs exactly 18: C=17 saturates before the
     * END-proving final read; C=18 completes with the entry counted and
     * untouched. Single non-dot entry, so totals are readdir-order independent.
     */
    public function testCleanupLockedEntryAccountingIsExact(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $lockHandle = null;
        try {
            $config = $this->validConfig($storage);
            $file = $storage . '/sess_locked';
            file_put_contents($file, 'x');
            touch($file, time() - self::ABSOLUTE_SECONDS - 3600);
            $lockHandle = fopen($file, 'r');
            $this->assertTrue(is_resource($lockHandle));
            $this->assertTrue(flock($lockHandle, LOCK_EX | LOCK_NB), 'the test process must hold the entry lock');
            clearstatcache();

            // C-1 = 17: the END-proving final read is unaffordable -> SATURATED.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'max_work' => 17, 'deletion_cap' => 10,
            ]));
            $this->assertNull($out['threw']);
            $c = $out['cleanup'] ?? null;
            $this->assertSame('SATURATED', $c['status'] ?? null);
            $this->assertSame('budget', $c['reason'] ?? null);
            $this->assertFalse($c['end_proven'] ?? true);
            $this->assertSame(1, $c['examined'] ?? null);
            $this->assertSame(1, $c['locked'] ?? null, 'the locked entry was reached and counted');
            $this->assertSame(0, $c['removed'] ?? null);
            $this->assertTrue(is_file($file), 'the locked file is never touched');

            // C = 18: exact fit -> COMPLETE with proven END, entry still untouched.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'max_work' => 18, 'deletion_cap' => 10,
            ]));
            $this->assertNull($out['threw']);
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertTrue($c['end_proven'] ?? false);
            $this->assertSame(0, $c['remaining_work'] ?? null, 'exact fit leaves zero remaining work');
            $this->assertSame(1, $c['locked'] ?? null);
            $this->assertSame(0, $c['removed'] ?? null);
            $this->assertTrue(is_file($file));
        } finally {
            if (is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
            $this->removeTree($root);
        }
    }

    public function testCleanupChargesEveryTraversedEntryBeforeFiltering(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            // 40 non-session files, 2 non-session directories and 2
            // session-SHAPED directories (44 non-dot entries, NO session
            // files): every traversed non-dot entry must be charged against
            // the operation budget BEFORE any prefix filtering or isFile()
            // stat work (fix round 2 Important 3, kept and tightened in fix
            // round 3 — previously only session-file candidates were charged,
            // so foreign entries were traversed uncounted).
            for ($i = 0; $i < 40; $i++) {
                file_put_contents($storage . '/other_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT), 'x');
            }
            for ($i = 0; $i < 2; $i++) {
                mkdir($storage . '/other_dir_' . $i);
            }
            for ($i = 0; $i < 2; $i++) {
                mkdir($storage . '/sess_dir_' . $i);
            }
            clearstatcache();

            // Total cost of a complete pass over this store (cost table in
            // SessionCleanup's docblock): construct 1 + rewind 1 + 2 dots x 3
            // + 42 foreign entries x 3 + 2 session-shaped directories x 4
            // (entry 3 + isFile stat 1) + final valid 1 = 143.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'max_work' => 143, 'deletion_cap' => 10,
            ]));
            $this->assertNull($out['threw'], 'cleanup must not throw: ' . json_encode($out['threw']));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertTrue($c['end_proven'] ?? false);
            $this->assertSame(44, $c['examined'] ?? null, 'EVERY traversed non-dot entry — foreign files, foreign directories and session-shaped directories — is charged and counted');
            $this->assertSame(0, $c['removed'] ?? null, 'directories are never removed');
            $this->assertSame(0, $c['remaining_work'] ?? null);
            $this->assertSame(40, count(glob($storage . '/other_0*') ?: []), 'non-session files must never be touched');
            $this->assertSame(2, count(glob($storage . '/other_dir_*', GLOB_ONLYDIR) ?: []), 'non-session directories must never be touched');
            $this->assertSame(2, count(glob($storage . '/sess_dir_*', GLOB_ONLYDIR) ?: []), 'session-shaped directories must never be removed');

            // One unit less: the budget exhausts before END is proven →
            // explicit SATURATED, never a successful-looking capped pass.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'max_work' => 142, 'deletion_cap' => 10,
            ]));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('SATURATED', $c['status'] ?? null, 'budget exhaustion before proven END must be explicit');
            $this->assertSame('budget', $c['reason'] ?? null);
            $this->assertFalse($c['end_proven'] ?? true);
            $this->assertSame(0, $c['remaining_work'] ?? null);
            $this->assertSame(40, count(glob($storage . '/other_0*') ?: []), 'foreign files must never be touched even on saturation');
            $this->assertSame(2, count(glob($storage . '/other_dir_*', GLOB_ONLYDIR) ?: []));
            $this->assertSame(2, count(glob($storage . '/sess_dir_*', GLOB_ONLYDIR) ?: []));
        } finally {
            $this->removeTree($root);
        }
    }

    public function testCleanupFailedUnlinksAreSaturatedNotComplete(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            $old = time() - self::ABSOLUTE_SECONDS - 3600;
            for ($i = 0; $i < 3; $i++) {
                $file = $storage . '/sess_xu' . $i;
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            clearstatcache();

            // Portable operation-boundary fault: validation and the real native
            // filesystem remain in use; only unlink() returns false. Proven END
            // is NOT sufficient for COMPLETE while required deletions failed.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'fault' => 'cleanup_unlink', 'max_work' => 1000, 'deletion_cap' => 10,
            ]));
            $this->assertNull($out['threw'], 'cleanup must report unlink failure without throwing: ' . json_encode($out['threw']));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('SATURATED', $c['status'] ?? null, 'failed required unlinks must never produce COMPLETE');
            $this->assertSame('io_unlink', $c['reason'] ?? null);
            $this->assertTrue($c['end_proven'] ?? false, 'END may be proven, but the unresolved I/O failure still prevents COMPLETE');
            $this->assertSame(0, $c['removed'] ?? null, 'failed unlinks must not be counted as removed');
            $this->assertSame(3, $c['delete_failures'] ?? null, 'failed unlinks must be reported explicitly');
            $this->assertSame(3, $c['io_failures'] ?? null, 'required I/O failures need truthful aggregate telemetry');
            $this->assertSame(3, $c['examined'] ?? null, 'the 3 expired files are examined and charged');
            $this->assertSame(3, count(glob($storage . '/sess_xu*') ?: []), 'undeletable files must remain for a later pass');
        } finally {
            @chmod($storage, 0700);
            $this->removeTree($root);
        }
    }

    public function testCleanupRequiredOperationFailuresAreNeverComplete(): void
    {
        $faults = [
            'stat' => 'io_stat',
            'filemtime' => 'io_filemtime',
            'cleanup_open' => 'io_open',
            'cleanup_unlock' => 'io_unlock',
            'cleanup_close' => 'io_close',
        ];
        foreach ($faults as $fault => $reason) {
            $root = $this->makeProjectRoot();
            $storage = $root . '/storage/sessions';
            $config = $this->validConfig($storage);
            try {
                $file = $storage . '/sess_adverse';
                file_put_contents($file, 'expired');
                touch($file, time() - self::ABSOLUTE_SECONDS - 3600);
                clearstatcache();

                $out = $this->runHarness($this->job($root, $config, [
                    'action' => 'cleanup', 'fault' => $fault, 'max_work' => 1000, 'deletion_cap' => 10,
                ]));
                $this->assertNull($out['threw'], "{$fault} must be reported, not thrown: " . json_encode($out['threw']));
                $c = $out['cleanup'] ?? null;
                $this->assertSame('SATURATED', $c['status'] ?? null, "{$fault} must never produce COMPLETE");
                $this->assertSame($reason, $c['reason'] ?? null, "{$fault} needs a truthful operation reason");
                $this->assertTrue($c['end_proven'] ?? false, "{$fault}: the final read can still prove END independently of I/O status");
                $this->assertTrue(($c['io_failures'] ?? 0) >= 1, "{$fault} must increment I/O failure telemetry");
            } finally {
                $this->removeTree($root);
            }
        }
    }

    /**
     * Fix round 3 (Important 3) — controller starvation probe reproduction:
     * a fresh prefix larger than the operation budget plus an expired tail.
     * Every capped pass must return explicit SATURATED with truthful telemetry
     * (never successful-looking capped/zero statistics); the expired tail makes
     * no silent progress claim. A sufficient-budget pass then completes and
     * removes the tail; a further pass is idempotent.
     */
    public function testCleanupStarvationIsExplicitSaturationNotSilentSuccess(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            $now = time();
            $old = $now - self::ABSOLUTE_SECONDS - 3600;
            // 100 fresh session files (the prefix) + 105 expired (the tail).
            for ($i = 0; $i < 100; $i++) {
                $file = $storage . '/sess_fresh' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
                file_put_contents($file, 'fresh');
                touch($file, $now);
            }
            for ($i = 0; $i < 105; $i++) {
                $file = $storage . '/sess_expired' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
                file_put_contents($file, 'expired');
                touch($file, $old);
            }
            clearstatcache();

            // Small direct-cleanup budget (160): a full pass over this store
            // costs roughly two thousand work units, so every capped pass must
            // exhaust the budget long before END can be proven. APFS readdir
            // order is hash-based (NOT creation order), so WHICH entries a
            // capped pass reaches is not deterministic — all assertions here
            // are therefore order-independent: explicit SATURATED status,
            // truthful telemetry, and work bounded by C.
            for ($pass = 1; $pass <= 5; $pass++) {
                $expiredBefore = count(glob($storage . '/sess_expired*') ?: []);
                $out = $this->runHarness($this->job($root, $config, [
                    'action' => 'cleanup', 'max_work' => 160, 'deletion_cap' => 1000,
                ]));
                $this->assertNull($out['threw'], "pass {$pass} must not throw: " . json_encode($out['threw']));
                $c = $out['cleanup'] ?? null;
                $this->assertSame('SATURATED', $c['status'] ?? null, "pass {$pass}: capped incomplete pass must be explicit SATURATED, not silent success");
                $this->assertSame('budget', $c['reason'] ?? null, "pass {$pass}: the work budget (not the deletion cap) binds");
                $this->assertFalse($c['end_proven'] ?? true, "pass {$pass}: END must not be claimed");
                $this->assertTrue(($c['examined'] ?? 0) > 0, "pass {$pass}: examined must be truthful (work was performed)");
                $this->assertTrue(($c['examined'] ?? 999) < 205, "pass {$pass}: examined must be bounded by the budget");
                $this->assertTrue(($c['remaining_work'] ?? -1) >= 0, "pass {$pass}: work never exceeds C");
                $expiredAfter = count(glob($storage . '/sess_expired*') ?: []);
                $this->assertSame($expiredBefore - $expiredAfter, $c['removed'] ?? null, "pass {$pass}: removed telemetry must match actual deletions");
                $this->assertSame(100, count(glob($storage . '/sess_fresh*') ?: []), "pass {$pass}: fresh files untouched");
                // At most floor((160-9)/13) = 11 expired files can be removed
                // within C=160, so the tail can never be fully consumed by a
                // capped pass — saturation, not silent completion, is the only
                // truthful outcome.
                $this->assertTrue($expiredAfter > 0, "pass {$pass}: a capped pass cannot reach the whole tail");
            }

            // Sufficient budget and cap: the pass proves END and removes the
            // whole remaining expired tail while fresh files are preserved.
            $expiredBefore = count(glob($storage . '/sess_expired*') ?: []);
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'max_work' => 100000, 'deletion_cap' => 1000,
            ]));
            $this->assertNull($out['threw']);
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null, 'sufficient budget completes the pass');
            $this->assertTrue($c['end_proven'] ?? false);
            $this->assertSame($expiredBefore, $c['removed'] ?? null, 'the whole remaining expired tail is removed');
            $this->assertSame(0, count(glob($storage . '/sess_expired*') ?: []));
            $this->assertSame(100, count(glob($storage . '/sess_fresh*') ?: []), 'fresh files preserved');

            // Idempotent further pass.
            $out = $this->runHarness($this->job($root, $config, [
                'action' => 'cleanup', 'max_work' => 100000, 'deletion_cap' => 1000,
            ]));
            $c = $out['cleanup'] ?? null;
            $this->assertSame('COMPLETE', $c['status'] ?? null);
            $this->assertSame(0, $c['removed'] ?? null);
            $this->assertSame(100, count(glob($storage . '/sess_fresh*') ?: []));
        } finally {
            $this->removeTree($root);
        }
    }

    /**
     * Fix round 3 (re-review Minor 4b): an iterator construction fault must
     * fail closed (throw) — it must never look like a successful cleanup with
     * zeroed statistics. The store is locked to write/execute-only (0300) so
     * DirectoryIterator construction fails while the path still exists.
     */
    public function testCleanupIteratorFaultFailsClosed(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        $config = $this->validConfig($storage);
        try {
            file_put_contents($storage . '/sess_somefile', 'x');
            chmod($storage, 0300);
            clearstatcache();
            try {
                $out = $this->runHarness($this->job($root, $config, [
                    'action' => 'cleanup', 'max_work' => 1000, 'deletion_cap' => 10,
                ]));
                $this->assertTrue($out['threw'] !== null, 'an iterator fault must throw, never return success-looking stats: ' . json_encode($out));
                $this->assertSame('cleanup', $out['threw_at']);
                $this->assertTrue(
                    str_contains((string)($out['threw']['message'] ?? ''), 'iterator') || str_contains((string)($out['threw']['message'] ?? ''), 'cleanup'),
                    'the fault must be named: ' . json_encode($out['threw'])
                );
                $this->assertTrue(!isset($out['cleanup']) || $out['cleanup'] === null, 'no success-looking cleanup telemetry may be emitted on an iterator fault');
                $this->assertTrue(is_file($storage . '/sess_somefile'), 'files must be untouched on an iterator fault');
            } finally {
                @chmod($storage, 0700);
                clearstatcache();
            }
        } finally {
            @chmod($storage, 0700);
            $this->removeTree($root);
        }
    }

    /**
     * Fix round 5 (ADR-0015): one end-to-end operation budget C defaults to
     * 166 fixed online units + cleanup_batch × 16, with checked arithmetic.
     * The 45-unit increase reserves presented/post-start identity checks and
     * the maximum classification-aware rollback package before side effects.
     * The optional override selects that same C, never separate budgets.
     */
    public function testOperationBudgetArithmeticIsChecked(): void
    {
        $root = $this->makeProjectRoot();
        $storage = $root . '/storage/sessions';
        try {
            // Independent literal cost model: previous fixed 121 + identity
            // 20 + native rollback 19 + rollback coordination lock 6 = 166.
            $units = 16;
            $fixed = 166;
            $maxSafe = intdiv(PHP_INT_MAX - $fixed, $units);

            $config = $this->validConfig($storage);
            $config['session']['cleanup_batch'] = $maxSafe;
            $cfg = \OpenWealth\Infrastructure\Session\SessionConfig::fromArray($config, $root, $root . '/public');
            $this->assertSame($fixed + $maxSafe * $units, $cfg->operationBudget(), 'exact checked fixed+product arithmetic at the boundary');

            $config['session']['cleanup_batch'] = $maxSafe + 1;
            $this->assertThrows(
                static fn() => \OpenWealth\Infrastructure\Session\SessionConfig::fromArray($config, $root, $root . '/public'),
                \InvalidArgumentException::class,
                'a cleanup_batch whose end-to-end budget arithmetic would overflow must be refused'
            );

            $default = \OpenWealth\Infrastructure\Session\SessionConfig::fromArray($this->validConfig($storage), $root, $root . '/public');
            $this->assertSame(1766, $default->operationBudget(), 'default C = 166 + 100×16');
            $this->assertSame(self::CLEANUP_BATCH, $default->cleanupBatch(), 'the deletion cap remains independent of C');

            $override = $this->validConfig($storage);
            $override['session']['operation_budget'] = 178;
            $configured = \OpenWealth\Infrastructure\Session\SessionConfig::fromArray($override, $root, $root . '/public');
            $this->assertSame(178, $configured->operationBudget(), 'the optional override selects the same single end-to-end C');
            $this->assertSame(self::CLEANUP_BATCH, $configured->cleanupBatch(), 'override does not create a separate deletion budget');
            foreach ([0, -1, '178'] as $invalid) {
                $override['session']['operation_budget'] = $invalid;
                $this->assertThrows(
                    static fn() => \OpenWealth\Infrastructure\Session\SessionConfig::fromArray($override, $root, $root . '/public'),
                    \InvalidArgumentException::class,
                    'operation_budget must be a positive integer'
                );
            }
        } finally {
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
