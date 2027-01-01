<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http;

use OpenWealth\Tests\Framework\TestCase;
use OpenWealth\Tests\Integration\Http\Fixtures\WorkingStateHarnessProtocol;

final class WorkingStateHarnessProtocolTest extends TestCase
{
    public function testFixedSafeResultAndEventMessagesRoundTrip(): void
    {
        $result = [
            'protocol' => WorkingStateHarnessProtocol::PROTOCOL,
            'type' => 'result',
            'status' => 'OK',
            'result' => [
                'httpStatus' => 200,
                'revision' => 1,
                'mode' => 'quick',
                'locale' => 'de-DE',
                'clientSequence' => 1,
                'commit' => 'COMPLETE',
                'snapshotPresent' => true,
                'canonicalMatch' => true,
                'sessionFileCount' => 1,
                'outsideCanaryHits' => 0,
            ],
        ];
        $event = [
            'protocol' => WorkingStateHarnessProtocol::PROTOCOL,
            'type' => 'event',
            'event' => 'simulation_entered',
            'revision' => 1,
            'lockReleased' => true,
        ];

        $this->assertSame($result, WorkingStateHarnessProtocol::decode(
            WorkingStateHarnessProtocol::encode($result)
        ));
        $extended = $this->validResult();
        $this->assertSame($extended, WorkingStateHarnessProtocol::decode(
            WorkingStateHarnessProtocol::encode($extended)
        ));
        $this->assertSame($event, WorkingStateHarnessProtocol::decode(
            WorkingStateHarnessProtocol::encode($event)
        ));
    }

    public function testUnknownKeysAreRejectedAtEveryRecursiveLevel(): void
    {
        $validResult = $this->validResult();
        $root = $validResult;
        $root['unexpected'] = true;
        $nested = $validResult;
        $nested['result']['unexpected'] = 'fixed-safe-looking-string';
        $error = $this->validError();
        $error['error']['message'] = 'raw diagnostic';

        foreach ([$root, $nested, $error] as $message) {
            $this->assertThrows(
                static fn (): string => WorkingStateHarnessProtocol::encode($message),
                \InvalidArgumentException::class
            );
        }
    }

    public function testSensitiveKeyDefenseRecursesThroughArrays(): void
    {
        $sensitiveKeys = [
            'session_id',
            'csrfToken',
            'snapshot_json',
            'working_state',
            'sessionData',
            'raw_body',
            'requestBody',
            'warning_message',
            'exceptionMessage',
            'save_path',
            'canary_value',
            'credentials',
            'cookie_value',
        ];
        foreach ($sensitiveKeys as $key) {
            $this->assertThrows(
                static fn (): mixed => WorkingStateHarnessProtocol::assertNoSensitiveKeys([
                    'outer' => [['inner' => [$key => 'must-not-be-emitted']]],
                ]),
                \InvalidArgumentException::class
            );
        }
    }

    public function testArbitraryDiagnosticsCredentialsAndNonCanonicalValuesAreRejected(): void
    {
        $rawWarning = $this->validError();
        $rawWarning['error']['category'] = 'warning: private path and canary';
        $rawSnapshot = $this->validResult();
        $rawSnapshot['result']['mode'] = '{"household":{"private":true}}';
        $credential = $this->validResult();
        $credential['result']['revision'] = '0123456789abcdef0123456789abcdef';
        $negative = $this->validResult();
        $negative['result']['outsideCanaryHits'] = -1;
        $overflow = $this->validResult();
        $overflow['result']['revision'] = 9007199254740992;

        foreach ([$rawWarning, $rawSnapshot, $credential, $negative, $overflow] as $message) {
            $this->assertThrows(
                static fn (): string => WorkingStateHarnessProtocol::encode($message),
                \InvalidArgumentException::class
            );
        }
    }

    public function testDecoderRejectsMalformedOversizedAndNonObjectInput(): void
    {
        $this->assertThrows(
            static fn (): array => WorkingStateHarnessProtocol::decode('{'),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): array => WorkingStateHarnessProtocol::decode('[]'),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): array => WorkingStateHarnessProtocol::decode(str_repeat(' ', 65537)),
            \InvalidArgumentException::class
        );
    }

    /** @return array<string, mixed> */
    private function validResult(): array
    {
        return [
            'protocol' => WorkingStateHarnessProtocol::PROTOCOL,
            'type' => 'result',
            'status' => 'OK',
            'result' => [
                'httpStatus' => 200,
                'revision' => 1,
                'mode' => 'expert',
                'snapshotPresent' => false,
                'sessionFileCount' => 1,
                'retiredSessionFileCount' => 0,
                'admissionCount' => 2,
                'storeCalls' => 1,
                'httpError' => 'validation.working_state_invalid',
                'backupCount' => 0,
                'spyCalls' => 0,
                'closeCalls' => 1,
                'sessionActive' => false,
                'nativeCloseSerializedWholeSession' => true,
                'csrfPreserved' => true,
                'fresh' => false,
                'distinctRequestObjects' => true,
                'generationRotated' => true,
                'publicSnapshotJsonExcluded' => true,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function validError(): array
    {
        return [
            'protocol' => WorkingStateHarnessProtocol::PROTOCOL,
            'type' => 'result',
            'status' => 'ERROR',
            'error' => [
                'category' => 'revision_conflict',
                'outcome' => 'REJECTED',
            ],
            'result' => ['revision' => 1, 'spyCalls' => 0],
        ];
    }
}
