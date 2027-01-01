<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Domain\Model\InputLimits;
use OpenWealth\Domain\Model\InputSnapshotValidator;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Domain\Property\AcquisitionDerivation;
use OpenWealth\Infrastructure\Input\JsonSnapshotCodec;
use OpenWealth\Infrastructure\Session\WorkingStateRevision;
use OpenWealth\Infrastructure\Session\WorkingStateStore;
use OpenWealth\Tests\Framework\CanonicalSnapshotFixtures;
use OpenWealth\Tests\Framework\TestCase;
use OpenWealth\Tests\Integration\Http\Fixtures\WorkingStateHarnessClient;

final class WorkingStateTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    public function testCompleteSnapshotRoundTripUsesSharedComposition(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = (new JsonSnapshotCodec())->encode($data);
            $form = $this->request($env, $jar, 'GET', '/csrf-form');
            $this->assertSame(200, $form['httpStatus'] ?? null);
            $this->assertTrue($form['storeShared'] ?? false, 'composition must inject one shared store');

            $write = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json,
                'mode' => 'quick',
                'expected_revision' => 0,
                'client_sequence' => 1,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame('OK', $write['_status'] ?? null);
            $this->assertSame(200, $write['httpStatus'] ?? null);
            $this->assertSame(1, $write['revision'] ?? null);
            $this->assertSame('quick', $write['mode'] ?? null);
            $this->assertSame('COMPLETE', $write['commit'] ?? null);
            $this->assertTrue($write['canonicalMatch'] ?? false, 'complete canonical array/bytes must survive');
            $this->assertTrue($write['floatTypesPreserved'] ?? false, 'float types must survive');
            $this->assertTrue($write['provenancePreserved'] ?? false, 'provenance must survive');
            $this->assertSame(1, $write['closeCalls'] ?? null);
            $this->assertFalse($write['sessionActive'] ?? true, 'write must explicitly close the native session');
            $this->assertTrue($write['csrfAccessRejected'] ?? false, 'admission must be revoked before close');
            $this->assertTrue($write['csrfPreserved'] ?? false, 'working-state write must not rotate CSRF');
            $this->assertTrue($write['timestampsPreserved'] ?? false, 'store must not own Task 1 timestamps');
            $this->assertSame(1, $write['sessionFileCount'] ?? null);

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame(1, $read['revision'] ?? null);
            $this->assertSame('quick', $read['mode'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false, 'read must restore the same canonical snapshot');
            $this->assertTrue($read['floatTypesPreserved'] ?? false);
            $this->assertTrue($read['provenancePreserved'] ?? false);
            $this->assertSame(1, $read['sessionFileCount'] ?? null, 'read must not create a copy');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testValidIncompleteAndModeOnlyInitialStateSurviveWithoutClear(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $data['household']['incomeSources'][0]['monthlyAmountCents'] = [
                'value' => null,
                'provenance' => 'unknown',
            ];
            $validation = $this->validator()->validate($data);
            $this->assertTrue($validation->isValid() && !$validation->isComplete(), 'independent incomplete fixture');
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $write = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json,
                'mode' => 'expert',
                'expected_revision' => 0,
                'client_sequence' => 1,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame(1, $write['revision'] ?? null, 'valid incomplete input must be accepted');
            $this->assertTrue($write['unknownPreserved'] ?? false, 'unknown must not become zero');

            $modeOnlyEnv = $this->environment();
            $modeJar = [];
            $this->request($modeOnlyEnv, $modeJar, 'GET', '/csrf-form');
            $initial = $this->request($modeOnlyEnv, $modeJar, 'POST', '/working-state/write', [
                'snapshot_json' => null,
                'mode' => 'quick',
                'expected_revision' => 0,
                'client_sequence' => 1,
            ]);
            $this->assertSame(1, $initial['revision'] ?? null);
            $this->assertSame('quick', $initial['mode'] ?? null);
            $this->assertFalse($initial['snapshotPresent'] ?? true, 'mode-only initial state allows null snapshot');

            $switch = $this->request($modeOnlyEnv, $modeJar, 'POST', '/working-state/write', [
                'snapshot_json' => null,
                'mode' => 'expert',
                'expected_revision' => 1,
                'client_sequence' => 2,
            ]);
            $this->assertSame(2, $switch['revision'] ?? null);
            $this->assertSame('expert', $switch['mode'] ?? null);
            $this->assertFalse($switch['snapshotPresent'] ?? true, 'null snapshot input preserves rather than clears');

            $preserve = $this->request($modeOnlyEnv, $modeJar, 'POST', '/working-state/write', [
                'snapshot_json' => null,
                'mode' => null,
                'expected_revision' => 2,
                'client_sequence' => 3,
            ]);
            $this->assertSame(2, $preserve['revision'] ?? null, 'null mode/snapshot is a no-op');
            $this->assertSame('expert', $preserve['mode'] ?? null);
            $this->assertFalse($preserve['snapshotPresent'] ?? true);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testModeAndLocaleSwitchesPreserveSnapshotAndNoOpRevisions(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $expected = ['expected_snapshot' => $data, 'expected_json' => $json];

            $mode = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => 1, 'client_sequence' => 2,
            ], $expected);
            $this->assertSame(2, $mode['revision'] ?? null, 'actual mode mutation increments once');
            $this->assertTrue($mode['canonicalMatch'] ?? false, 'mode switch must preserve snapshot');

            $identical = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'expert',
                'expected_revision' => 2, 'client_sequence' => 3,
            ], $expected + ['expected_revision_after' => 2]);
            $this->assertSame(2, $identical['revision'] ?? null, 'identical write preserves revision');
            $this->assertTrue($identical['revisionPreserved'] ?? false);

            $locale = $this->request($env, $jar, 'POST', '/working-state/locale', [
                'locale' => 'en-GB', 'expected_revision' => 2, 'client_sequence' => 4,
            ], $expected + ['expected_revision_after' => 2]);
            $this->assertSame(2, $locale['revision'] ?? null, 'locale-only switch preserves revision');
            $this->assertSame('en-GB', $locale['locale'] ?? null);
            $this->assertTrue($locale['canonicalMatch'] ?? false, 'locale switch must preserve snapshot');
            $this->assertTrue($locale['revisionPreserved'] ?? false);

            $invalidLocale = $this->request($env, $jar, 'POST', '/working-state/locale', [
                'locale' => 'fr-FR', 'expected_revision' => 2, 'client_sequence' => 5,
            ], $expected + ['observe_unchanged' => true]);
            $this->assertSame('invalid_locale', $invalidLocale['_category'] ?? null);
            $this->assertSame(2, $invalidLocale['revision'] ?? null);
            $this->assertSame('en-GB', $invalidLocale['locale'] ?? null);
            $this->assertTrue($invalidLocale['sessionUnchanged'] ?? false);

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 6,
            ], $expected);
            $this->assertSame(2, $read['revision'] ?? null);
            $this->assertSame('expert', $read['mode'] ?? null);
            $this->assertSame('en-GB', $read['locale'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testStaleCasAndInvalidSequencesFailBeforeMutation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $expected = ['expected_snapshot' => $data, 'expected_json' => $json, 'observe_unchanged' => true];

            $stale = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => 0, 'client_sequence' => 2,
            ], $expected);
            $this->assertSame('revision_conflict', $stale['_category'] ?? null);
            $this->assertSame('REJECTED', $stale['_outcome'] ?? null);
            $this->assertSame(409, $stale['httpStatus'] ?? null);
            $this->assertSame(1, $stale['revision'] ?? null);
            $this->assertSame('quick', $stale['mode'] ?? null);
            $this->assertTrue($stale['sessionUnchanged'] ?? false, 'stale CAS must not mutate session state');
            $this->assertTrue($stale['canonicalMatch'] ?? false);

            $invalidSequence = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => 1, 'client_sequence' => 9007199254740992,
            ], $expected);
            $this->assertSame('invalid_client_sequence', $invalidSequence['_category'] ?? null);
            $this->assertSame(1, $invalidSequence['revision'] ?? null);
            $this->assertTrue($invalidSequence['sessionUnchanged'] ?? false);

            $invalidMode = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'invalid',
                'expected_revision' => 1, 'client_sequence' => 3,
            ], $expected);
            $this->assertSame('invalid_mode', $invalidMode['_category'] ?? null);
            $this->assertSame(1, $invalidMode['revision'] ?? null);
            $this->assertTrue($invalidMode['sessionUnchanged'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testOversizedAndNonCanonicalWritesFailBeforeMutation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $expected = ['expected_snapshot' => $data, 'expected_json' => $json, 'observe_unchanged' => true];

            $nonCanonical = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => ' ' . $json, 'mode' => 'quick',
                'expected_revision' => 1, 'client_sequence' => 2,
            ], $expected);
            $this->assertSame('non_canonical_snapshot', $nonCanonical['_category'] ?? null);
            $this->assertSame(1, $nonCanonical['revision'] ?? null);
            $this->assertTrue($nonCanonical['sessionUnchanged'] ?? false);

            $large = $this->largeValidSnapshot();
            $largeJson = (new JsonSnapshotCodec())->encode($large);
            $this->assertTrue(strlen($largeJson) > 65536, 'independent oversized-but-valid fixture');
            $this->assertTrue($this->validator()->validate($large)->isValid(), 'oversized fixture remains semantically valid');
            $oversized = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $largeJson, 'mode' => 'quick',
                'expected_revision' => 1, 'client_sequence' => 3,
            ], $expected);
            $this->assertSame('snapshot_too_large', $oversized['_category'] ?? null);
            $this->assertSame(1, $oversized['revision'] ?? null);
            $this->assertTrue($oversized['sessionUnchanged'] ?? false);
            $this->assertTrue($oversized['canonicalMatch'] ?? false, 'rejected write must leave original bytes');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testRevisionOverflowRejectsMutationButAllowsNoOp(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $expected = ['expected_snapshot' => $data, 'expected_json' => $json, 'observe_unchanged' => true];

            $overflow = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => WorkingStateRevision::MAX, 'client_sequence' => 2,
            ], $expected + ['inject' => ['revision' => WorkingStateRevision::MAX]]);
            $this->assertSame('revision_overflow', $overflow['_category'] ?? null);
            $this->assertSame(WorkingStateRevision::MAX, $overflow['revision'] ?? null);
            $this->assertSame('quick', $overflow['mode'] ?? null);
            $this->assertTrue($overflow['sessionUnchanged'] ?? false);

            $noOp = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => WorkingStateRevision::MAX, 'client_sequence' => 3,
            ], $expected + ['expected_revision_after' => WorkingStateRevision::MAX]);
            $this->assertSame('OK', $noOp['_status'] ?? null);
            $this->assertSame(WorkingStateRevision::MAX, $noOp['revision'] ?? null);
            $this->assertTrue($noOp['revisionPreserved'] ?? false, 'no-op at cap must not increment');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testUnknownTopLevelKeyFailsBeforeMutation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $json = (new JsonSnapshotCodec())->encode(CanonicalSnapshotFixtures::validData());
            $this->request($env, $jar, 'GET', '/csrf-form');
            $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $out = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => 1, 'client_sequence' => 2,
            ], [
                'observe_unchanged' => true,
                'inject' => ['top_level_key' => 'unknown_top', 'top_level_value' => 'private-canary'],
            ]);
            $this->assertSame('invalid_state', $out['_category'] ?? null);
            $this->assertSame(1, $out['revision'] ?? null);
            $this->assertSame('quick', $out['mode'] ?? null);
            $this->assertTrue($out['sessionUnchanged'] ?? false);
            $this->assertSame(5, $out['topLevelKeyCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testUnknownNestedKeyFailsBeforeMutation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $json = (new JsonSnapshotCodec())->encode(CanonicalSnapshotFixtures::validData());
            $this->request($env, $jar, 'GET', '/csrf-form');
            $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $out = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => 1, 'client_sequence' => 2,
            ], [
                'observe_unchanged' => true,
                'inject' => ['nested_key' => 'unknown_nested', 'nested_value' => 'private-canary'],
            ]);
            $this->assertSame('invalid_state', $out['_category'] ?? null);
            $this->assertSame(1, $out['revision'] ?? null);
            $this->assertTrue($out['sessionUnchanged'] ?? false);
            $this->assertSame(4, $out['workingStateKeyCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCloseFailureHasUnknownOutcome(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $json = (new JsonSnapshotCodec())->encode(CanonicalSnapshotFixtures::validData());
            $this->request($env, $jar, 'GET', '/csrf-form');
            $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $out = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => 1, 'client_sequence' => 2,
            ], ['close_fault' => 'false']);
            $this->assertSame('close_failed', $out['_category'] ?? null);
            $this->assertSame('UNKNOWN', $out['_outcome'] ?? null);
            $this->assertSame(500, $out['httpStatus'] ?? null);
            $this->assertSame(1, $out['closeCalls'] ?? null, 'no failed-close retry');
            $this->assertFalse($out['sessionActive'] ?? true);
            $this->assertTrue($out['csrfAccessRejected'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPreAdmissionReadFailsWithoutStartingANativeSession(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $this->assertSame(PHP_SESSION_NONE, session_status(), 'parent must begin without a native session');
            $store = new WorkingStateStore(
                new \OpenWealth\Infrastructure\Session\WorkingStateCodec(
                    $this->validator(),
                    new JsonSnapshotCodec()
                ),
                new \OpenWealth\Http\CsrfTokenProvider(),
                new \OpenWealth\Infrastructure\I18n\LocaleNegotiator('de-DE')
            );
            $request = \OpenWealth\Http\Request::fromGlobals([
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/working-state/read',
            ], [], [], '');
            try {
                $store->read($request, 0);
                $this->fail('pre-admission read must be rejected');
            } catch (\OpenWealth\Infrastructure\Session\WorkingStateException $error) {
                $this->assertSame('admission_required', $error->reason());
                $this->assertSame('REJECTED', $error->outcome());
            }
            $this->assertSame(PHP_SESSION_NONE, session_status(), 'store must never start a session');
            $this->assertCount(0, glob($env['root'] . '/sessions/sess_*') ?: [], 'pre-admission read must create no session file');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testSafeMethodWriteIsRejectedAfterAdmissionWithoutMutation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $out = $this->request($env, $jar, 'GET', '/working-state/write', [
                'snapshot_json' => null,
                'mode' => 'quick',
                'expected_revision' => 0,
                'client_sequence' => 1,
            ], ['observe_unchanged' => true]);
            $this->assertSame('method_not_allowed', $out['_category'] ?? null);
            $this->assertSame(405, $out['httpStatus'] ?? null);
            $this->assertSame(0, $out['revision'] ?? null);
            $this->assertSame(1, $out['closeCalls'] ?? null);
            $this->assertTrue($out['sessionUnchanged'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    private function assertStoreApi(): void
    {
        $this->assertTrue(class_exists(WorkingStateStore::class), 'WorkingStateStore is missing');
        foreach (['read', 'write', 'selectLocale'] as $method) {
            $this->assertTrue(method_exists(WorkingStateStore::class, $method), "WorkingStateStore::{$method} is missing");
        }
    }

    /** @return array<string, mixed> */
    private function environment(): array
    {
        $root = sys_get_temp_dir() . '/ow_ws_' . bin2hex(random_bytes(6));
        mkdir($root . '/sessions', 0700, true);
        mkdir($root . '/workload', 0700, true);
        mkdir($root . '/public', 0700, true);
        mkdir($root . '/outside', 0700, true);
        $this->tempDirs[] = $root;
        return [
            'root' => $root,
            'config' => [
                'app' => ['environment' => 'production', 'default_locale' => 'de-DE'],
                'session' => [
                    'storage_path' => $root . '/sessions',
                    'idle_seconds' => 1800,
                    'absolute_seconds' => 28800,
                    'cleanup_batch' => 100,
                ],
                'http' => ['max_body_bytes' => 2000000, 'max_json_depth' => 32],
                'workload' => [
                    'storage_path' => $root . '/workload',
                    'client_hash_key' => bin2hex(random_bytes(32)),
                    'client_limit' => 1000,
                    'global_limit' => 10000,
                ],
                'security' => ['force_https' => false],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $env
     * @param array<string, mixed> $jar
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function request(array $env, array &$jar, string $method, string $path, array $body = [], array $options = []): array
    {
        $request = array_merge([
            'method' => $method,
            'path' => $path,
            'body' => $body,
            'session_id' => $jar['session_id'] ?? null,
            'csrf_token' => $jar['csrf_token'] ?? null,
        ], $options);
        $job = ['config' => $env['config'], 'request' => $request];
        if (isset($options['canary_value'])) {
            $job['scan'] = [
                'root' => $env['root'],
                'store' => $env['root'] . '/sessions',
                'public' => $env['root'] . '/public',
                'value' => $options['canary_value'],
            ];
        }
        $out = WorkingStateHarnessClient::request($job);
        $jar = $out['credentials'];
        $message = $out['message'];
        $result = $message['result'] ?? [];
        $result['_status'] = $message['status'] ?? null;
        $result['_category'] = $message['error']['category'] ?? null;
        $result['_outcome'] = $message['error']['outcome'] ?? null;
        return $result;
    }

    /** @return array<string, mixed> */
    private function largeValidSnapshot(): array
    {
        $data = CanonicalSnapshotFixtures::validData();
        for ($i = 0; $i < 60; $i++) {
            $portfolio = CanonicalSnapshotFixtures::portfolioData('large-portfolio-' . $i, 100000, 'confirmed');
            $portfolio['contributions'][0]['id'] = 'large-contribution-' . $i;
            $portfolio['withdrawals'][0]['id'] = 'large-withdrawal-' . $i;
            $data['portfolios'][] = $portfolio;
        }
        return $data;
    }

    private function validator(): InputSnapshotValidator
    {
        return new InputSnapshotValidator(
            new InputLimits(),
            new AcquisitionDerivation(new AcquisitionCostCalculator())
        );
    }

    private function cleanupTempDirs(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tempDirs = [];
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
            if ($file->isDir() && !$file->isLink()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($dir);
    }
}
