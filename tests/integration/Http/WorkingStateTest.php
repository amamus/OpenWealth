<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Domain\Model\InputLimits;
use OpenWealth\Domain\Model\InputSnapshotValidator;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Domain\Property\AcquisitionDerivation;
use OpenWealth\Http\CsrfTokenProvider;
use OpenWealth\Http\Kernel;
use OpenWealth\Http\Middleware\SessionBoundaryMiddleware;
use OpenWealth\Http\Request;
use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
use OpenWealth\Infrastructure\Input\JsonSnapshotCodec;
use OpenWealth\Infrastructure\Session\WorkingStateCodec;
use OpenWealth\Infrastructure\Session\WorkingStateException;
use OpenWealth\Infrastructure\Session\WorkingStateRevision;
use OpenWealth\Infrastructure\Session\WorkingStateStore;
use OpenWealth\Tests\Framework\CanonicalSnapshotFixtures;
use OpenWealth\Tests\Framework\TestCase;
use OpenWealth\Tests\Integration\Http\Fixtures\WorkingStateHarnessClient;
use OpenWealth\Tests\Integration\Http\Fixtures\WorkingStateInteractiveHarness;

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

    public function testPublicResultOmitsRawSnapshotJsonWhileCanonicalRoundTripPasses(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $evidence = [
                'expected_snapshot' => $data,
                'expected_json' => $json,
                'observe_public_dto' => true,
            ];

            $write = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json,
                'mode' => 'quick',
                'expected_revision' => 0,
                'client_sequence' => 1,
            ], $evidence);
            $this->assertTrue($write['canonicalMatch'] ?? false, 'private native bytes must still match canonically');
            $this->assertTrue($write['floatTypesPreserved'] ?? false);
            $this->assertTrue($write['provenancePreserved'] ?? false);
            $this->assertTrue($write['publicSnapshotJsonExcluded'] ?? false, 'public write DTO must exclude raw snapshot_json');

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], $evidence);
            $this->assertSame(1, $read['revision'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false, 'public read must still restore the canonical snapshot');
            $this->assertTrue($read['floatTypesPreserved'] ?? false);
            $this->assertTrue($read['provenancePreserved'] ?? false);
            $this->assertTrue($read['publicSnapshotJsonExcluded'] ?? false, 'public read DTO must exclude raw snapshot_json');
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

    public function testControllerPhaseWorkingStateExceptionsMapToFixedKernelResponses(): void
    {
        $this->assertStoreApi();
        // Slice 3A ruling matrix: reason => [expected outcome, expected
        // status]. Each case uses an isolated environment and establishes a
        // real session/CSRF jar via GET /csrf-form before POSTing the
        // test-registrar-only probe route through the real kernel. Outcomes
        // are passed explicitly and are store-natural (close failures
        // UNKNOWN, everything else REJECTED).
        $cases = [
            'revision_conflict' => ['REJECTED', 409],
            'admission_required' => ['REJECTED', 403],
            'method_not_allowed' => ['REJECTED', 405],
            'invalid_state' => ['REJECTED', 422],
            'close_failed' => ['UNKNOWN', 500],
            'close_warning' => ['UNKNOWN', 500],
        ];
        foreach ($cases as $reason => [$outcome, $status]) {
            $env = $this->environment();
            try {
                $jar = [];
                $form = $this->request($env, $jar, 'GET', '/csrf-form');
                $this->assertSame(200, $form['httpStatus'] ?? null, "csrf-form setup for {$reason}");

                $out = $this->request($env, $jar, 'POST', '/working-state/controller-error', [], [
                    'controller_error_reason' => $reason,
                    'controller_error_outcome' => $outcome,
                ]);
                $this->assertSame($status, $out['httpStatus'] ?? null, "controller-phase status for {$reason}");
                $this->assertSame('ERROR', $out['_status'] ?? null, "result status for {$reason}");
                $this->assertSame($reason, $out['reason'] ?? null, "mapped reason for {$reason}");
                $this->assertSame($reason, $out['_category'] ?? null, "error category for {$reason}");
                $this->assertSame($outcome, $out['_outcome'] ?? null, "mapped outcome for {$reason}");
                $this->assertSame('working_state.' . $reason, $out['httpError'] ?? null, "body code for {$reason}");
                $this->assertTrue($out['controllerPhaseMapped'] ?? false, "controller phase must map {$reason}");
                $this->assertTrue($out['securityHeadersPresent'] ?? false, "mandatory security headers for {$reason}");
            } finally {
                $this->cleanupTempDirs();
            }
        }
    }

    public function testControllerPhaseOutcomeHeaderPassesThroughThrownOutcome(): void
    {
        $this->assertStoreApi();
        // Slice 3A passthrough proof (controller ruling): the
        // X-Working-State-Outcome header must equal the thrown outcome
        // exactly while the STATUS map stays reason-based. These inputs are
        // deliberately NOT store-natural: a close failure thrown as REJECTED
        // must not be overridden to UNKNOWN, and a non-close reason thrown as
        // UNKNOWN must not be downgraded to REJECTED.
        $cases = [
            ['close_failed', 'REJECTED', 500],
            ['invalid_state', 'UNKNOWN', 422],
        ];
        foreach ($cases as [$reason, $outcome, $status]) {
            $env = $this->environment();
            try {
                $jar = [];
                $form = $this->request($env, $jar, 'GET', '/csrf-form');
                $this->assertSame(200, $form['httpStatus'] ?? null, "csrf-form setup for {$reason}/{$outcome}");

                $out = $this->request($env, $jar, 'POST', '/working-state/controller-error', [], [
                    'controller_error_reason' => $reason,
                    'controller_error_outcome' => $outcome,
                ]);
                $this->assertSame($status, $out['httpStatus'] ?? null, "status stays reason-based for {$reason}/{$outcome}");
                $this->assertSame('ERROR', $out['_status'] ?? null, "result status for {$reason}/{$outcome}");
                $this->assertSame($reason, $out['reason'] ?? null, "mapped reason for {$reason}/{$outcome}");
                $this->assertSame($reason, $out['_category'] ?? null, "error category for {$reason}/{$outcome}");
                $this->assertSame($outcome, $out['_outcome'] ?? null, "outcome header must pass through the thrown outcome for {$reason}/{$outcome}");
                $this->assertSame('working_state.' . $reason, $out['httpError'] ?? null, "body code for {$reason}/{$outcome}");
                $this->assertTrue($out['controllerPhaseMapped'] ?? false, "controller phase must map {$reason}/{$outcome}");
                $this->assertTrue($out['securityHeadersPresent'] ?? false, "mandatory security headers for {$reason}/{$outcome}");
            } finally {
                $this->cleanupTempDirs();
            }
        }
    }

    public function testSecurityHeadersProofAcceptsExactMandatoryDefaultsThroughRealKernel(): void
    {
        $this->assertSecurityHeadersProofCase([], true, 'exact mandatory defaults');
    }

    public function testSecurityHeadersProofRejectsFrameAncestorsStarThroughRealKernel(): void
    {
        // Review F-1 negative control: a CSP that allows framing must NOT
        // count as mandatory security headers present.
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'; frame-ancestors *"],
            false,
            'CSP frame-ancestors *'
        );
    }

    public function testSecurityHeadersProofRejectsCspWithoutFrameAncestorsThroughRealKernel(): void
    {
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'"],
            false,
            'CSP without frame-ancestors'
        );
    }

    public function testSecurityHeadersProofRejectsUnsafeReferrerPolicyThroughRealKernel(): void
    {
        // Review F-1 negative control: any string is not enough; the policy
        // must be exactly no-referrer.
        $this->assertSecurityHeadersProofCase(
            ['referrer_policy' => 'unsafe-url'],
            false,
            'Referrer-Policy unsafe-url'
        );
    }

    public function testSecurityHeadersProofRejectsBothWrongThroughRealKernel(): void
    {
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "frame-ancestors *", 'referrer_policy' => 'unsafe-url'],
            false,
            'CSP frame-ancestors * and Referrer-Policy unsafe-url'
        );
    }

    public function testSecurityHeadersProofAcceptsAdditionalConfiguredCspDirectivesThroughRealKernel(): void
    {
        // Positive control: other configured directives may surround the
        // exact frame-ancestors 'none' directive.
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; img-src 'self'"],
            true,
            'CSP with additional configured directives'
        );
    }

    public function testSecurityHeadersProofRejectsUnsafeFirstDuplicateFrameAncestorsThroughRealKernel(): void
    {
        // Review F-5: CSP3 first-directive-wins honors the unsafe first
        // occurrence; a duplicate frame-ancestors directive must fail even
        // when a later occurrence is the exact mandatory directive.
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'; frame-ancestors *; frame-ancestors 'none'"],
            false,
            'CSP duplicate frame-ancestors unsafe first'
        );
    }

    public function testSecurityHeadersProofRejectsSafeFirstDuplicateFrameAncestorsThroughRealKernel(): void
    {
        // Duplicates are rejected in EITHER order through the real kernel.
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'; frame-ancestors 'none'; frame-ancestors *"],
            false,
            'CSP duplicate frame-ancestors safe first'
        );
    }

    public function testSecurityHeadersProofRejectsRepeatedIdenticalFrameAncestorsThroughRealKernel(): void
    {
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'; frame-ancestors 'none'; frame-ancestors 'none'"],
            false,
            'CSP repeated identical frame-ancestors directives'
        );
    }

    public function testSecurityHeadersProofRejectsMultipleUnsafeFirstDuplicatesThroughRealKernel(): void
    {
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "frame-ancestors *; frame-ancestors *; frame-ancestors 'none'"],
            false,
            'CSP multiple unsafe-first frame-ancestors duplicates'
        );
    }

    public function testSecurityHeadersProofRejectsMixedCaseUnsafeFirstDuplicateThroughRealKernel(): void
    {
        // Controller round-2 addition: CSP3 directive names are
        // case-insensitive and first occurrence wins, so an uppercase unsafe
        // first directive must be counted; duplicates fail in any casing.
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'; FRAME-ANCESTORS *; frame-ancestors 'none'"],
            false,
            'CSP mixed-case duplicate unsafe first'
        );
    }

    public function testSecurityHeadersProofRejectsMixedCaseSafeFirstDuplicateThroughRealKernel(): void
    {
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self'; frame-ancestors 'none'; FRAME-ANCESTORS *"],
            false,
            'CSP mixed-case duplicate safe first'
        );
    }

    public function testSecurityHeadersProofRejectsDifferentlyCasedRepeatedNamesThroughRealKernel(): void
    {
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "FRAME-ANCESTORS 'none'; frame-ancestors 'none'"],
            false,
            'CSP differently-cased repeated frame-ancestors names'
        );
    }

    public function testSecurityHeadersProofRejectsCommaSeparatedMultiPolicyCspThroughRealKernel(): void
    {
        // Single-policy only: any comma is rejected fail-closed through the
        // real kernel rather than inferring multi-policy semantics.
        $this->assertSecurityHeadersProofCase(
            ['content_security_policy' => "default-src 'self', frame-ancestors *; frame-ancestors 'none'"],
            false,
            'CSP comma-separated multi-policy near-miss'
        );
    }

    public function testStrictCookieParametersPrivateStoreAndFixationResistance(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $fixation = bin2hex(random_bytes(16));
            $jar = ['session_id' => $fixation, 'csrf_token' => null];
            $out = $this->request($env, $jar, 'GET', '/csrf-form');
            $this->assertSame(200, $out['httpStatus'] ?? null);
            $this->assertTrue($out['cookieSecure'] ?? false, 'Secure cookie flag');
            $this->assertTrue($out['cookieHttpOnly'] ?? false, 'HttpOnly cookie flag');
            $this->assertTrue($out['cookieSameSiteStrict'] ?? false, 'SameSite=Strict cookie flag');
            $this->assertTrue($out['strictCookieOnly'] ?? false, 'strict cookie-only native mode');
            $this->assertTrue($out['privateStore'] ?? false, 'private 0700 store outside public/');
            $this->assertFalse($out['presentedIdAccepted'] ?? true, 'unknown presented id must not be adopted');
            $this->assertTrue($out['idRegenerated'] ?? false, 'fixation attempt must regenerate id');
            $this->assertTrue($jar['session_id'] !== $fixation, 'native id must differ from the fixation value');
            $this->assertSame(1, $out['sessionFileCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testAdmissionRejectionPrecedesSessionAndStoreSideEffects(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $env['config']['workload']['client_limit'] = 1;
            $env['config']['workload']['window_seconds'] = 3600;
            $jar = [];
            $json = (new JsonSnapshotCodec())->encode(CanonicalSnapshotFixtures::validData());
            $first = $this->request($env, $jar, 'GET', '/csrf-form');
            $this->assertSame(200, $first['httpStatus'] ?? null);
            $out = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ]);
            $this->assertSame(429, $out['httpStatus'] ?? null);
            $this->assertSame('workload.rate_exceeded', $out['httpError'] ?? null);
            $this->assertSame(0, $out['storeCalls'] ?? null, 'admission rejection must precede the store controller');
            $this->assertSame(0, $out['closeCalls'] ?? null);
            $this->assertFalse($out['sessionActive'] ?? true, 'rejected request must not start a native session');
            $this->assertSame(1, $out['sessionFileCount'] ?? null, 'only the first admitted request may have a file');
            $this->assertSame(1, $out['admissionCount'] ?? null, 'only the allowed consume increments; denial consumes no budget');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCsrfRejectionPreservesWorkingStateAndToken(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = $this->establishSnapshot($env, $jar, $data);
            $validToken = $jar['csrf_token'];
            $out = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => 'expert',
                'expected_revision' => 1, 'client_sequence' => 2,
            ], ['csrf_token' => str_repeat('0', 64)]);
            $this->assertSame(403, $out['httpStatus'] ?? null);
            $this->assertSame('csrf.token_invalid', $out['httpError'] ?? null);
            $this->assertSame(0, $out['storeCalls'] ?? null, 'CSRF rejection must precede the store controller');
            $this->assertSame(0, $out['closeCalls'] ?? null);
            $this->assertSame(1, $out['revision'] ?? null);
            $this->assertTrue($jar['csrf_token'] === $validToken, 'rejected request must not rotate the token');

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 3,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame(1, $read['revision'] ?? null);
            $this->assertSame('quick', $read['mode'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false, 'CSRF rejection must not mutate snapshot bytes');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCrossClientIsolation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jarA = [];
            $jarB = [];
            $dataA = CanonicalSnapshotFixtures::validData();
            $dataA['properties'][0]['label'] = 'client-A';
            $dataB = CanonicalSnapshotFixtures::validData();
            $dataB['properties'][0]['label'] = 'client-B';
            $jsonA = $this->establishSnapshot($env, $jarA, $dataA, 'quick');
            $jsonB = $this->establishSnapshot($env, $jarB, $dataB, 'expert');

            $readA = $this->request($env, $jarA, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], [
                'expected_snapshot' => $dataA, 'expected_json' => $jsonA,
                'forbidden_snapshot' => $dataB, 'forbidden_json' => $jsonB,
            ]);
            $this->assertTrue($readA['canonicalMatch'] ?? false);
            $this->assertTrue($readA['crossClientIsolated'] ?? false, 'client A must not contain client B state');
            $this->assertSame('quick', $readA['mode'] ?? null);
            $this->assertSame(2, $readA['sessionFileCount'] ?? null);

            $readB = $this->request($env, $jarB, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], [
                'expected_snapshot' => $dataB, 'expected_json' => $jsonB,
                'forbidden_snapshot' => $dataA, 'forbidden_json' => $jsonA,
            ]);
            $this->assertTrue($readB['canonicalMatch'] ?? false);
            $this->assertTrue($readB['crossClientIsolated'] ?? false, 'client B must not contain client A state');
            $this->assertSame('expert', $readB['mode'] ?? null);
            $this->assertSame(2, $readB['sessionFileCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testIdleExpiryAndInsideWindowControl(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = $this->establishSnapshot($env, $jar, $data);
            $age = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => null,
                'expected_revision' => 1, 'client_sequence' => 2,
            ], ['inject' => ['last_activity' => time() - 1800]]);
            $this->assertSame(1, $age['revision'] ?? null, 'age setup is a no-op revision');
            $expired = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 3,
            ]);
            $this->assertSame(0, $expired['revision'] ?? null, 'inclusive idle expiry clears working state');
            $this->assertFalse($expired['snapshotPresent'] ?? true);
            $this->assertTrue($expired['idRegenerated'] ?? false);
            $this->assertFalse($expired['presentedIdAccepted'] ?? true);
            $this->assertSame(0, $expired['retiredSessionFileCount'] ?? null);
            $this->assertTrue($expired['retiredCookieRejected'] ?? false);

            $controlEnv = $this->environment();
            $controlJar = [];
            $controlJson = $this->establishSnapshot($controlEnv, $controlJar, $data);
            $this->request($controlEnv, $controlJar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => null,
                'expected_revision' => 1, 'client_sequence' => 2,
            ], ['inject' => ['last_activity' => time() - 1740]]);
            $inside = $this->request($controlEnv, $controlJar, 'GET', '/working-state/read', [
                'client_sequence' => 3,
            ], ['expected_snapshot' => $data, 'expected_json' => $controlJson]);
            $this->assertSame(1, $inside['revision'] ?? null, 'inside idle window preserves state');
            $this->assertFalse($inside['idRegenerated'] ?? true);
            $this->assertTrue($inside['presentedIdAccepted'] ?? false);
            $this->assertTrue($inside['canonicalMatch'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testAbsoluteExpiryWithFreshIdleActivity(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $now = time();
            $age = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null, 'mode' => null,
                'expected_revision' => 1, 'client_sequence' => 2,
            ], ['inject' => ['created_at' => $now - 28800, 'last_activity' => $now]]);
            $this->assertSame(1, $age['revision'] ?? null);
            $expired = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 3,
            ]);
            $this->assertSame(0, $expired['revision'] ?? null, 'absolute expiry applies even with fresh idle activity');
            $this->assertFalse($expired['snapshotPresent'] ?? true);
            $this->assertTrue($expired['idRegenerated'] ?? false);
            $this->assertSame(0, $expired['retiredSessionFileCount'] ?? null);
            $this->assertTrue($expired['retiredCookieRejected'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCorruptTopLevelStateValidCsrfLogoutDestroysSession(): void
    {
        $this->assertCorruptStateValidCsrfLogoutDestroys([
            'top_level_key' => 'logout_corrupt_top',
            'top_level_value' => 'private-canary',
        ]);
    }

    public function testCorruptNestedStateValidCsrfLogoutDestroysSession(): void
    {
        $this->assertCorruptStateValidCsrfLogoutDestroys([
            'nested_key' => 'logout_corrupt_nested',
            'nested_value' => 'private-canary',
        ]);
    }

    public function testCorruptStateInvalidCsrfLogoutPreservesState(): void
    {
        $this->assertCorruptStateRejectedLogoutWithoutDestruction(
            str_repeat('0', 64),
            'csrf.token_invalid'
        );
    }

    public function testCorruptStateMissingCsrfLogoutPreservesState(): void
    {
        $this->assertCorruptStateRejectedLogoutWithoutDestruction(null, 'csrf.token_missing');
    }

    public function testLogoutGuardBypassIsLimitedToExactPostPath(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $seed = $this->request($env, $jar, 'POST', '/working-state/seed', [], [
                'inject' => [
                    'top_level_key' => 'logout_lookalike_corrupt',
                    'top_level_value' => 'private-canary',
                ],
            ]);
            $this->assertSame(200, $seed['httpStatus'] ?? null);

            foreach ([['POST', '/logout/'], ['GET', '/logout']] as [$method, $path]) {
                $out = $this->request($env, $jar, $method, $path);
                $this->assertSame(422, $out['httpStatus'] ?? null, 'only exact POST /logout may bypass the guard');
                $this->assertSame('invalid_state', $out['_category'] ?? null);
                $this->assertSame('validation.working_state_invalid', $out['httpError'] ?? null);
                $this->assertSame(1, $out['sessionFileCount'] ?? null, 'lookalike rejection must not destroy state');
            }
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLogoutCleanupAndRetiredCookieNonResurrection(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $retiredId = $jar['session_id'];
            $logout = $this->request($env, $jar, 'POST', '/logout');
            $this->assertSame(200, $logout['httpStatus'] ?? null);
            $this->assertTrue($logout['logoutCleanup'] ?? false, 'logout must destroy server-side state');
            $this->assertSame(0, $logout['sessionFileCount'] ?? null);
            $this->assertSame(0, $logout['retiredSessionFileCount'] ?? null);
            $this->assertSame(0, $logout['revision'] ?? null);
            $this->assertFalse($logout['snapshotPresent'] ?? true);

            $retired = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], ['session_id' => $retiredId, 'csrf_token' => null]);
            $this->assertSame(0, $retired['revision'] ?? null, 'retired cookie must not resurrect working state');
            $this->assertFalse($retired['snapshotPresent'] ?? true);
            $this->assertTrue($retired['idRegenerated'] ?? false);
            $this->assertFalse($retired['presentedIdAccepted'] ?? true);
            $this->assertSame(0, $retired['retiredSessionFileCount'] ?? null, 'retired file must remain absent');
            $this->assertTrue($retired['retiredCookieRejected'] ?? false);
            $this->assertSame(1, $retired['sessionFileCount'] ?? null, 'only the fresh replacement session may exist');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCanaryScansReportNoOutsideCopyAndNoBackups(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $canary = bin2hex(random_bytes(8));
            $data = CanonicalSnapshotFixtures::validData();
            $data['properties'][0]['label'] = $canary;
            $this->assertTrue($this->validator()->validate($data)->isValid(), 'canary fixture must remain valid');
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $write = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json, 'mode' => 'quick',
                'expected_revision' => 0, 'client_sequence' => 1,
            ], [
                'expected_snapshot' => $data, 'expected_json' => $json,
                'canary_value' => $canary,
            ]);
            $this->assertSame(0, $write['outsideCanaryHits'] ?? null, 'no canary copy outside the agreed store');
            $this->assertSame(1, $write['canaryInsideStoreCount'] ?? null, 'only the native session file contains the canary');
            $this->assertSame(0, $write['backupCount'] ?? null, 'no backup copy');
            $this->assertSame(0, $write['publicFileCount'] ?? null, 'no public copy');
            $this->assertSame(1, $write['sessionFileCount'] ?? null);

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], [
                'expected_snapshot' => $data, 'expected_json' => $json,
                'canary_value' => $canary,
            ]);
            $this->assertSame(0, $read['outsideCanaryHits'] ?? null, 'read must not create an outside copy');
            $this->assertSame(1, $read['canaryInsideStoreCount'] ?? null);
            $this->assertSame(0, $read['backupCount'] ?? null);
            $this->assertSame(0, $read['publicFileCount'] ?? null);
            $this->assertSame(1, $read['sessionFileCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testIdleExpiredCorruptStateIsRegeneratedBeforeValidation(): void
    {
        $this->assertExpiredCorruptStateIsRegenerated([
            'nested_key' => 'idle_expired_corrupt',
            'nested_value' => 'private-canary',
            'last_activity' => time() - 1800,
        ]);
    }

    public function testAbsoluteExpiredCorruptStateIsRegeneratedBeforeValidation(): void
    {
        $this->assertExpiredCorruptStateIsRegenerated([
            'top_level_key' => 'absolute_expired_corrupt',
            'top_level_value' => 'private-canary',
            'created_at' => time() - 28800,
            'last_activity' => time(),
        ]);
    }

    public function testPreExistingUnknownTopLevelKeyIsRejectedBeforeExpiryMutation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $seededActivity = time() - 60;
            $seed = $this->request($env, $jar, 'POST', '/working-state/seed', [], [
                'inject' => [
                    'top_level_key' => 'genuine_unknown_top',
                    'top_level_value' => 'private-canary',
                    'last_activity' => $seededActivity,
                ],
            ]);
            $this->assertSame(200, $seed['httpStatus'] ?? null);

            $out = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], ['expected_last_activity' => $seededActivity]);
            $this->assertSame('invalid_state', $out['_category'] ?? null);
            $this->assertSame(422, $out['httpStatus'] ?? null);
            $this->assertTrue($out['timestampsPreserved'] ?? false, 'rejection must precede Task 1 activity mutation');
            $this->assertSame(0, $out['storeCalls'] ?? null, 'pre-expiry guard must reject before the controller');
            $this->assertSame(1, $out['revision'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testPreExistingUnknownNestedKeyIsRejectedBeforeExpiryMutation(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $seededActivity = time() - 60;
            $seed = $this->request($env, $jar, 'POST', '/working-state/seed', [], [
                'inject' => [
                    'nested_key' => 'genuine_unknown_nested',
                    'nested_value' => 'private-canary',
                    'last_activity' => $seededActivity,
                ],
            ]);
            $this->assertSame(200, $seed['httpStatus'] ?? null);

            $out = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], ['expected_last_activity' => $seededActivity]);
            $this->assertSame('invalid_state', $out['_category'] ?? null);
            $this->assertSame(422, $out['httpStatus'] ?? null);
            $this->assertTrue($out['timestampsPreserved'] ?? false, 'nested rejection must precede activity mutation');
            $this->assertSame(0, $out['storeCalls'] ?? null, 'pre-expiry guard must reject before the controller');
            $this->assertSame(1, $out['revision'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testNonArraySessionFailsFixedSafeInStoreValidation(): void
    {
        $store = new WorkingStateStore(
            new WorkingStateCodec($this->validator(), new JsonSnapshotCodec()),
            new CsrfTokenProvider(),
            new LocaleNegotiator('de-DE')
        );
        $this->assertSame(PHP_SESSION_NONE, session_status(), 'direct guard probe must not need a native session');
        try {
            foreach (['scalar', 7, new \stdClass()] as $value) {
                $_SESSION = $value;
                $this->assertInvalidState(static function () use ($store): void {
                    $store->validateBeforeExpiry();
                });
            }
            $this->assertSame(PHP_SESSION_NONE, session_status(), 'guard rejection must not start a session');
        } finally {
            $_SESSION = [];
        }
    }

    public function testNonArraySessionFailsFixedSafeInComposedBootstrapGuard(): void
    {
        $this->assertSame(PHP_SESSION_NONE, session_status(), 'composition must begin without a native session');
        $env = $this->environment();
        try {
            [$kernel, $guard] = $this->composedWorkingStateGuard($env);
            $this->assertTrue($guard instanceof \Closure, 'actual composed guard must be available');
            $request = Request::fromGlobals([
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/working-state/read',
            ], [], [], '');

            foreach (['scalar', 7, new \stdClass()] as $value) {
                $_SESSION = $value;
                $this->assertInvalidState(static function () use ($guard, $request): void {
                    $guard($request);
                });
            }
            $this->assertSame(PHP_SESSION_NONE, session_status(), 'composed guard rejection must not start a session');
            $this->assertCount(0, glob($env['root'] . '/sessions/sess_*') ?: [], 'guard probe must create no native file');
        } finally {
            $_SESSION = [];
            $this->cleanupTempDirs();
        }
    }

    public function testNonArraySessionFailsFixedSafeBeforeExactLogoutBypass(): void
    {
        $this->assertSame(PHP_SESSION_NONE, session_status(), 'logout composition must begin without a native session');
        $env = $this->environment();
        try {
            [$kernel, $guard] = $this->composedWorkingStateGuard($env);
            $this->assertTrue($guard instanceof \Closure, 'actual composed logout guard must be available');
            $logout = Request::fromGlobals([
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/logout',
            ], [], [], '');
            $ordinary = Request::fromGlobals([
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/working-state/read',
            ], [], [], '');

            foreach (['scalar', 7, new \stdClass()] as $value) {
                $_SESSION = $value;
                $this->assertInvalidState(static function () use ($guard, $ordinary): void {
                    $guard($ordinary);
                }, 'ordinary GET guard must still reject');
                $this->assertInvalidState(static function () use ($guard, $logout): void {
                    $guard($logout);
                }, 'exact logout must reject non-array state before its array-only bypass');
            }
            $this->assertSame(PHP_SESSION_NONE, session_status(), 'logout guard rejection must not start a session');
            $this->assertCount(0, glob($env['root'] . '/sessions/sess_*') ?: [], 'logout guard probe must create no native file');
        } finally {
            $_SESSION = [];
            $this->cleanupTempDirs();
        }
    }

    public function testSimulationCopiesStateAndReleasesLockBeforeSpy(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = $this->establishSnapshot($env, $jar, $data);
            $out = $this->request($env, $jar, 'POST', '/working-state/simulate', [
                'expected_revision' => 1,
                'client_sequence' => 2,
            ], [
                'expected_snapshot' => $data,
                'expected_json' => $json,
                'verify_native_close' => true,
            ]);
            $this->assertSame('OK', $out['_status'] ?? null);
            $this->assertSame(1, $out['revision'] ?? null);
            $this->assertSame('COMPLETE', $out['commit'] ?? null);
            $this->assertSame(1, $out['spyCalls'] ?? null, 'simulation spy runs once after checked close');
            $this->assertSame(1, $out['closeCalls'] ?? null);
            $this->assertTrue($out['lockReleased'] ?? false, 'native lock must be released before simulation spy');
            $this->assertFalse($out['sessionActive'] ?? true);
            $this->assertTrue($out['nativeCloseSerializedWholeSession'] ?? false, 'close must serialize all Task 1 and working-state bytes');
            $this->assertTrue($out['canonicalMatch'] ?? false, 'simulation receives the validated request-local copy');
            $this->assertTrue($out['csrfAccessRejected'] ?? false, 'CSRF admission is revoked before close');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testStaleSimulationRejectsAndClosesWithoutSpy(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $out = $this->request($env, $jar, 'POST', '/working-state/simulate', [
                'expected_revision' => 0,
                'client_sequence' => 2,
            ]);
            $this->assertSame('revision_conflict', $out['_category'] ?? null);
            $this->assertSame(409, $out['httpStatus'] ?? null);
            $this->assertSame(1, $out['closeCalls'] ?? null, 'stale admitted exit must close');
            $this->assertSame(0, $out['spyCalls'] ?? null, 'stale preview must not reach simulation');
            $this->assertTrue($out['simulationPrevented'] ?? false);
            $this->assertFalse($out['sessionActive'] ?? true);
            $this->assertSame(1, $out['revision'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCorruptSimulationRejectsAndClosesWithoutSpy(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $out = $this->request($env, $jar, 'POST', '/working-state/simulate', [
                'expected_revision' => 1,
                'client_sequence' => 2,
            ], [
                'observe_unchanged' => true,
                'inject' => ['snapshot_json' => '{'],
            ]);
            $this->assertSame('invalid_snapshot', $out['_category'] ?? null);
            $this->assertSame(1, $out['closeCalls'] ?? null, 'corrupt admitted exit must close');
            $this->assertSame(0, $out['spyCalls'] ?? null);
            $this->assertTrue($out['simulationPrevented'] ?? false);
            $this->assertTrue($out['sessionUnchanged'] ?? false, 'corrupt read must not mutate state');
            $this->assertFalse($out['sessionActive'] ?? true);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testInvalidPreviewSequenceRejectsAndClosesWithoutSpy(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $out = $this->request($env, $jar, 'POST', '/working-state/simulate', [
                'expected_revision' => 1,
                'client_sequence' => 9007199254740992,
            ]);
            $this->assertSame('invalid_client_sequence', $out['_category'] ?? null);
            $this->assertSame(1, $out['closeCalls'] ?? null);
            $this->assertSame(0, $out['spyCalls'] ?? null);
            $this->assertTrue($out['simulationPrevented'] ?? false);
            $this->assertSame(1, $out['revision'] ?? null);
            $this->assertFalse($out['sessionActive'] ?? true);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testCloseWarningAndExceptionAreUnknownAndContainDiagnostics(): void
    {
        $this->assertSimulationApi();
        foreach (['warning' => 'close_warning', 'throw' => 'close_failed'] as $fault => $category) {
            $env = $this->environment();
            try {
                $jar = [];
                $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
                $out = $this->request($env, $jar, 'POST', '/working-state/simulate', [
                    'expected_revision' => 1,
                    'client_sequence' => 2,
                ], ['close_fault' => $fault, 'previous_handler_probe' => true]);
                $this->assertSame($category, $out['_category'] ?? null);
                $this->assertSame('UNKNOWN', $out['_outcome'] ?? null);
                $this->assertSame(500, $out['httpStatus'] ?? null);
                $this->assertSame(1, $out['closeCalls'] ?? null, 'no close retry after failure/warning');
                $this->assertSame($fault === 'warning' ? 1 : 0, $out['closeWarnings'] ?? null);
                $this->assertSame(0, $out['spyCalls'] ?? null, 'close failure must prevent simulation');
                $this->assertTrue($out['simulationPrevented'] ?? false);
                $this->assertTrue($out['previousHandlerRestored'] ?? false, 'scoped diagnostic handler must be restored');
                $this->assertFalse($out['rawWarningReflected'] ?? true, 'raw diagnostics must not be reflected');
                $this->assertFalse($out['sessionActive'] ?? true);
            } finally {
                $this->cleanupTempDirs();
            }
        }
    }

    public function testFailedCloseCannotBeRetriedInSameRequest(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = $this->establishSnapshot($env, $jar, $data);
            $out = $this->request($env, $jar, 'POST', '/working-state/retry', [
                'expected_revision' => 1,
                'client_sequence' => 2,
            ], ['close_fault' => 'false']);
            $this->assertSame('session_closed', $out['_category'] ?? null, 'same-request retry must be rejected');
            $this->assertSame('close_failed', $out['reason'] ?? null, 'first close failure remains fixed-safe');
            $this->assertSame('UNKNOWN', $out['commit'] ?? null, 'first commit outcome remains UNKNOWN');
            $this->assertSame(1, $out['closeCalls'] ?? null, 'failed close must not be retried');
            $this->assertSame(0, $out['spyCalls'] ?? null);

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 4,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame(1, $read['revision'] ?? null);
            $this->assertSame('quick', $read['mode'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false, 'retry must not mutate working state');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testManualNativeReopenCannotRestoreWriteWithDistinctRequestInSameGeneration(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = $this->establishSnapshot($env, $jar, $data);
            $out = $this->request($env, $jar, 'POST', '/working-state/reopen', [
                'expected_revision' => 1,
                'client_sequence' => 2,
            ]);
            $this->assertSame('session_closed', $out['_category'] ?? null);
            $this->assertTrue($out['distinctRequestObjects'] ?? false, 'probe must use a genuinely distinct Request instance');
            $this->assertTrue($out['manualReopenRejected'] ?? false, 'manual native reopen must not restore write admission');
            $this->assertSame(1, $out['closeCalls'] ?? null);
            $this->assertTrue($out['sessionActive'] ?? false, 'test must prove rejection even after manual reopen');

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 4,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame(1, $read['revision'] ?? null);
            $this->assertSame('quick', $read['mode'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testLaterNewAdmittedRequestCanWriteWithSameCookieAndCsrf(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = $this->establishSnapshot($env, $jar, $data);
            $this->request($env, $jar, 'POST', '/working-state/simulate', [
                'expected_revision' => 1,
                'client_sequence' => 2,
            ]);
            $write = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => null,
                'mode' => 'expert',
                'expected_revision' => 1,
                'client_sequence' => 3,
            ], [
                'expected_snapshot' => $data,
                'expected_json' => $json,
                'expected_new_admission' => true,
            ]);
            $this->assertSame(2, $write['revision'] ?? null, 'new admitted request may write with same cookie/CSRF/revision');
            $this->assertTrue($write['newAdmissionWriteAccepted'] ?? false);
            $this->assertTrue($write['presentedIdAccepted'] ?? false, 'same cookie is replayed');
            $this->assertTrue($write['csrfPreserved'] ?? false, 'same CSRF token is preserved');
            $this->assertTrue($write['canonicalMatch'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testGenuineLaterKernelGenerationCanWriteInSameProcess(): void
    {
        $this->assertSimulationApi();
        $this->assertTrue(
            method_exists(CsrfTokenProvider::class, 'beginRequest'),
            'CsrfTokenProvider::beginRequest is missing'
        );
        $this->assertTrue(
            method_exists(CsrfTokenProvider::class, 'requestGeneration'),
            'CsrfTokenProvider::requestGeneration is missing'
        );
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = $this->establishSnapshot($env, $jar, $data);
            $out = $this->request($env, $jar, 'POST', '/working-state/simulate', [
                'expected_revision' => 1,
                'client_sequence' => 2,
            ], [
                'two_genuine_generations' => true,
                'second_request' => [
                    'method' => 'POST',
                    'path' => '/working-state/write',
                    'session_id' => $jar['session_id'],
                    'csrf_token' => $jar['csrf_token'],
                    'body' => [
                        'snapshot_json' => null,
                        'mode' => 'expert',
                        'expected_revision' => 1,
                        'client_sequence' => 3,
                    ],
                ],
                'expected_snapshot' => $data,
                'expected_json' => $json,
                'expected_new_admission' => true,
            ]);

            $this->assertSame(200, $out['httpStatus'] ?? null);
            $this->assertSame(2, $out['revision'] ?? null, 'a genuine later kernel generation may write revision 2');
            $this->assertTrue($out['generationRotated'] ?? false, 'Kernel::handle() must rotate the generation object');
            $this->assertTrue($out['distinctRequestObjects'] ?? false, 'the two handles must receive distinct Request objects');
            $this->assertTrue($out['newAdmissionWriteAccepted'] ?? false);
            $this->assertTrue($out['presentedIdAccepted'] ?? false, 'both generations use the same cookie');
            $this->assertTrue($out['csrfPreserved'] ?? false, 'both generations use the same CSRF token');
            $this->assertTrue($out['canonicalMatch'] ?? false);
            $this->assertSame(2, $out['storeCalls'] ?? null, 'both real controllers must execute');
            $this->assertSame(2, $out['closeCalls'] ?? null, 'each generation closes exactly once');
            $this->assertFalse($out['sessionActive'] ?? true);

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 4,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame(2, $read['revision'] ?? null);
            $this->assertSame('expert', $read['mode'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testSeparateProcessCommitWinsWhileSimulationResponseIsStale(): void
    {
        $this->assertSimulationApi();
        $env = $this->environment();
        $interactive = null;
        try {
            $jar = [];
            $dataA = CanonicalSnapshotFixtures::validData();
            $dataA['properties'][0]['label'] = 'revision-one';
            $jsonA = $this->establishSnapshot($env, $jar, $dataA);
            $dataB = $dataA;
            $dataB['properties'][0]['label'] = 'revision-two';
            $jsonB = (new JsonSnapshotCodec())->encode($dataB);

            $interactive = new WorkingStateInteractiveHarness();
            $interactive->start($this->makeJob(
                $env,
                $jar,
                'POST',
                '/working-state/simulate',
                ['expected_revision' => 1, 'client_sequence' => 2],
                [
                    'expected_snapshot' => $dataA,
                    'expected_json' => $jsonA,
                    'block_simulation' => true,
                ]
            ));
            $event = $interactive->readMessage();
            $this->assertSame('event', $event['type'] ?? null);
            $this->assertSame('simulation_entered', $event['event'] ?? null);
            $this->assertSame(1, $event['revision'] ?? null);
            $this->assertTrue($event['lockReleased'] ?? false, 'A must finish checked close before blocking in spy');
            $this->assertTrue($interactive->isRunning(), 'A must remain blocked inside simulation spy');

            $writeB = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $jsonB,
                'mode' => 'expert',
                'expected_revision' => 1,
                'client_sequence' => 3,
            ], ['expected_snapshot' => $dataB, 'expected_json' => $jsonB]);
            $this->assertSame(2, $writeB['revision'] ?? null, 'B commits revision 2 while A is blocked');
            $this->assertSame('COMPLETE', $writeB['commit'] ?? null);
            $this->assertSame(1, $writeB['closeCalls'] ?? null);
            $this->assertFalse($writeB['sessionActive'] ?? true);
            $this->assertTrue($interactive->isRunning(), 'B must not release or terminate A');

            $interactive->send([
                'action' => 'release',
                'latest_revision' => 2,
                'latest_client_sequence' => 3,
            ]);
            $final = $interactive->finish();
            $jar = $final['credentials'];
            $messageA = $final['message'];
            $responseA = $messageA['result'] ?? [];
            $this->assertSame('OK', $messageA['status'] ?? null);
            $this->assertSame(1, $responseA['revision'] ?? null, 'A retains its request-local revision-1 copy');
            $this->assertSame('quick', $responseA['mode'] ?? null);
            $this->assertSame(1, $responseA['spyCalls'] ?? null);
            $this->assertTrue($responseA['lockReleased'] ?? false);
            $this->assertFalse($responseA['fresh'] ?? true, 'A revision-1 response must be stale against B revision 2');
            $this->assertTrue($responseA['canonicalMatch'] ?? false, 'A copy remains internally canonical');
            $this->assertFalse(WorkingStateRevision::isFresh(1, 2, 2, 3), 'independent literal stale-pair check');

            $current = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 4,
            ], ['expected_snapshot' => $dataB, 'expected_json' => $jsonB]);
            $this->assertSame(2, $current['revision'] ?? null, 'only revision 2 remains');
            $this->assertSame('expert', $current['mode'] ?? null);
            $this->assertTrue($current['canonicalMatch'] ?? false, 'only B canonical bytes remain');
            $this->assertSame(1, $current['sessionFileCount'] ?? null, 'no revision copy or backup remains');
            $this->assertSame(0, $current['backupCount'] ?? null);
        } finally {
            $interactive?->abort();
            $this->cleanupTempDirs();
        }
    }

    public function testLegacyThreeArgumentRouteRegistrarRemainsCompatible(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $out = $this->request($env, $jar, 'GET', '/legacy-callback', [], [
                'legacy_registrar' => true,
            ]);
            $this->assertSame(200, $out['httpStatus'] ?? null);
            $this->assertTrue($out['legacyCallbackCompatible'] ?? false, 'three declared parameters must remain compatible');
            $this->assertTrue($out['storeShared'] ?? false, 'argument four still carries the shared store');
            $this->assertSame(1, $out['sessionFileCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    public function testDefaultNativeCloseCompositionNeedsNoTestSubstitution(): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $data = CanonicalSnapshotFixtures::validData();
            $json = (new JsonSnapshotCodec())->encode($data);
            $this->request($env, $jar, 'GET', '/csrf-form');
            $write = $this->request($env, $jar, 'POST', '/working-state/write', [
                'snapshot_json' => $json,
                'mode' => 'quick',
                'expected_revision' => 0,
                'client_sequence' => 1,
            ], [
                'expected_snapshot' => $data,
                'expected_json' => $json,
                'native_close_default' => true,
            ]);
            $this->assertSame(1, $write['revision'] ?? null);
            $this->assertFalse($write['sessionActive'] ?? true, 'default NativeSessionClose must close the real session');
            $this->assertSame(0, $write['closeCalls'] ?? null, 'no test close port is substituted');
            $this->assertTrue($write['storeShared'] ?? false);
            $this->assertTrue($write['canonicalMatch'] ?? false);

            $read = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], ['expected_snapshot' => $data, 'expected_json' => $json]);
            $this->assertSame(1, $read['revision'] ?? null);
            $this->assertTrue($read['canonicalMatch'] ?? false, 'default close must persist canonical bytes');
        } finally {
            $this->cleanupTempDirs();
        }
    }

    private function assertSimulationApi(): void
    {
        $this->assertStoreApi();
        $this->assertTrue(
            method_exists(WorkingStateStore::class, 'readForSimulation'),
            'WorkingStateStore::readForSimulation is missing'
        );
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
    private function makeJob(array $env, array $jar, string $method, string $path, array $body = [], array $options = []): array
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
        return $job;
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
        $out = WorkingStateHarnessClient::request($this->makeJob($env, $jar, $method, $path, $body, $options));
        $jar = $out['credentials'];
        $message = $out['message'];
        $result = $message['result'] ?? [];
        $result['_status'] = $message['status'] ?? null;
        $result['_category'] = $message['error']['category'] ?? null;
        $result['_outcome'] = $message['error']['outcome'] ?? null;
        return $result;
    }

    /**
     * Real-harness security-headers proof control (review F-1): isolated
     * environment with the given security config overrides, a real
     * session/CSRF jar from GET /csrf-form, then the controller-error probe
     * through the real kernel. Asserts the controller-phase mapping still
     * happens (controllerPhaseMapped unchanged) and that the redacted
     * securityHeadersPresent fixed boolean equals the expected value.
     *
     * @param array<string, string> $securityOverride
     */
    private function assertSecurityHeadersProofCase(array $securityOverride, bool $expectedPresent, string $label): void
    {
        $env = $this->environment();
        try {
            $env['config']['security'] = array_merge(['force_https' => false], $securityOverride);
            $jar = [];
            $form = $this->request($env, $jar, 'GET', '/csrf-form');
            $this->assertSame(200, $form['httpStatus'] ?? null, "csrf-form setup for {$label}");

            $out = $this->request($env, $jar, 'POST', '/working-state/controller-error', [], [
                'controller_error_reason' => 'revision_conflict',
                'controller_error_outcome' => 'REJECTED',
            ]);
            $this->assertSame(409, $out['httpStatus'] ?? null, "mapped status for {$label}");
            $this->assertSame('revision_conflict', $out['_category'] ?? null, "mapped category for {$label}");
            $this->assertTrue($out['controllerPhaseMapped'] ?? false, "controller phase must still map for {$label}");
            $this->assertSame($expectedPresent, $out['securityHeadersPresent'] ?? null, "securityHeadersPresent for {$label}");
        } finally {
            $this->cleanupTempDirs();
        }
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

    /**
     * @param array<string, mixed> $env
     * @param array<string, mixed> $jar
     * @param array<string, mixed> $data
     */
    private function establishSnapshot(array $env, array &$jar, array $data, string $mode = 'quick'): string
    {
        $json = (new JsonSnapshotCodec())->encode($data);
        $this->request($env, $jar, 'GET', '/csrf-form');
        $out = $this->request($env, $jar, 'POST', '/working-state/write', [
            'snapshot_json' => $json,
            'mode' => $mode,
            'expected_revision' => 0,
            'client_sequence' => 1,
        ]);
        $this->assertSame(1, $out['revision'] ?? null, 'isolated setup must commit revision 1');
        return $json;
    }

    /** @param array<string, mixed> $inject */
    private function assertCorruptStateValidCsrfLogoutDestroys(array $inject): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $seed = $this->request($env, $jar, 'POST', '/working-state/seed', [], [
                'inject' => $inject,
            ]);
            $this->assertSame(200, $seed['httpStatus'] ?? null, 'corrupt fixture must be persisted before logout');
            $retiredId = $jar['session_id'];

            $logout = $this->request($env, $jar, 'POST', '/logout');
            $this->assertSame(200, $logout['httpStatus'] ?? null, 'valid-CSRF logout must reach destruction despite corrupt working state');
            $this->assertTrue($logout['logoutCleanup'] ?? false);
            $this->assertSame(0, $logout['sessionFileCount'] ?? null);
            $this->assertSame(0, $logout['retiredSessionFileCount'] ?? null);
            $this->assertSame(0, $logout['revision'] ?? null);
            $this->assertFalse($logout['snapshotPresent'] ?? true);

            $retired = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ], ['session_id' => $retiredId, 'csrf_token' => null]);
            $this->assertSame(200, $retired['httpStatus'] ?? null);
            $this->assertSame(0, $retired['revision'] ?? null, 'retired cookie must not resurrect corrupt working state');
            $this->assertFalse($retired['snapshotPresent'] ?? true);
            $this->assertTrue($retired['idRegenerated'] ?? false);
            $this->assertFalse($retired['presentedIdAccepted'] ?? true);
            $this->assertSame(0, $retired['retiredSessionFileCount'] ?? null);
            $this->assertTrue($retired['retiredCookieRejected'] ?? false);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    private function assertCorruptStateRejectedLogoutWithoutDestruction(
        ?string $providedToken,
        string $expectedError
    ): void {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $seed = $this->request($env, $jar, 'POST', '/working-state/seed', [], [
                'inject' => [
                    'nested_key' => 'logout_rejected_corrupt',
                    'nested_value' => 'private-canary',
                ],
            ]);
            $this->assertSame(200, $seed['httpStatus'] ?? null);
            $validToken = $jar['csrf_token'];

            $out = $this->request($env, $jar, 'POST', '/logout', [], [
                'csrf_token' => $providedToken,
            ]);
            $this->assertSame(403, $out['httpStatus'] ?? null, 'CSRF rejection must still precede logout destruction');
            $this->assertSame($expectedError, $out['httpError'] ?? null);
            $this->assertSame(1, $out['sessionFileCount'] ?? null, 'rejected logout must not destroy the native file');
            $this->assertSame(1, $out['retiredSessionFileCount'] ?? null);
            $this->assertSame(1, $out['revision'] ?? null);
            $this->assertSame(4, $out['workingStateKeyCount'] ?? null, 'corrupt nested fixture must remain present');
            $this->assertTrue($out['snapshotPresent'] ?? false);
            $this->assertFalse($out['logoutCleanup'] ?? true);
            $this->assertSame($validToken, $jar['csrf_token'], 'rejected logout must not rotate CSRF');

            $cleanup = $this->request($env, $jar, 'POST', '/logout');
            $this->assertSame(200, $cleanup['httpStatus'] ?? null, 'a later valid-CSRF logout must still clean up');
            $this->assertTrue($cleanup['logoutCleanup'] ?? false);
            $this->assertSame(0, $cleanup['sessionFileCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /** @param array<string, mixed> $inject */
    private function assertExpiredCorruptStateIsRegenerated(array $inject): void
    {
        $this->assertStoreApi();
        $env = $this->environment();
        try {
            $jar = [];
            $this->establishSnapshot($env, $jar, CanonicalSnapshotFixtures::validData());
            $seed = $this->request($env, $jar, 'POST', '/working-state/seed', [], [
                'inject' => $inject,
            ]);
            $this->assertSame(200, $seed['httpStatus'] ?? null, 'corrupt fixture must be persisted before the probe');

            $out = $this->request($env, $jar, 'GET', '/working-state/read', [
                'client_sequence' => 2,
            ]);
            $this->assertSame(200, $out['httpStatus'] ?? null, 'expiry cleanup must precede corrupt-state validation');
            $this->assertSame(null, $out['_category'] ?? null, 'fresh replacement state must not retain the corruption category');
            $this->assertSame(0, $out['revision'] ?? null, 'expired snapshot revision must not resurrect');
            $this->assertSame(null, $out['mode'] ?? null, 'fresh replacement has no mode');
            $this->assertFalse($out['snapshotPresent'] ?? true, 'expired canonical bytes must not resurrect');
            $this->assertTrue($out['idRegenerated'] ?? false, 'expired corrupt state must regenerate the native id');
            $this->assertFalse($out['presentedIdAccepted'] ?? true, 'retired cookie must not be adopted');
            $this->assertSame(0, $out['retiredSessionFileCount'] ?? null, 'old native file must be destroyed');
            $this->assertTrue($out['retiredCookieRejected'] ?? false);
            $this->assertSame(1, $out['sessionFileCount'] ?? null, 'only the fresh replacement file may remain');
            $this->assertSame(0, $out['backupCount'] ?? null);
        } finally {
            $this->cleanupTempDirs();
        }
    }

    /**
     * @param array<string, mixed> $env
     * @return array{0: Kernel, 1: mixed}
     */
    private function composedWorkingStateGuard(array $env): array
    {
        $root = dirname(__DIR__, 3);
        require_once $root . '/src/bootstrap.php';
        $base = require $root . '/config/app.php';
        $config = \OpenWealth\mergeConfig($base, $env['config']);
        $kernel = \OpenWealth\createKernel($config, $root);
        $boundaryProperty = new \ReflectionProperty(Kernel::class, 'sessionBoundary');
        $boundary = $boundaryProperty->getValue($kernel);
        $guardProperty = new \ReflectionProperty(SessionBoundaryMiddleware::class, 'preExpiryGuard');
        $guard = $guardProperty->getValue($boundary);
        return [$kernel, $guard];
    }

    private function assertInvalidState(
        callable $operation,
        string $message = 'non-array state must have a fixed-safe category'
    ): void {
        try {
            $operation();
        } catch (WorkingStateException $error) {
            $this->assertSame('invalid_state', $error->reason(), $message);
            $this->assertSame('REJECTED', $error->outcome(), $message);
            return;
        } catch (\Throwable) {
            $this->fail($message . ': wrong throwable category');
            return;
        }
        $this->fail($message . ': non-array state was not rejected');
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
