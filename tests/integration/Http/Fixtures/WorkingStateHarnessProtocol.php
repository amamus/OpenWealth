<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Http\Fixtures;

/**
 * Shared child/parent stdout contract for the redacted working-state harness.
 * Only fixed enums, booleans, nulls, and bounded integers cross stdout. Private
 * credentials and canonical input use separate private pipes, never this schema.
 */
final class WorkingStateHarnessProtocol
{
    public const PROTOCOL = 'ow-working-state-redacted-v1';
    public const MAX_TRANSPORT_INT = 9007199254740991;

    private const MAX_LINE_BYTES = 65536;
    private const MAX_DEPTH = 12;
    private const MAX_KEYS = 64;
    private const MAX_COUNT = 1000000;

    private const CATEGORIES = [
        'admission_required', 'method_not_allowed', 'session_closed',
        'invalid_state', 'invalid_snapshot', 'non_canonical_snapshot',
        'snapshot_too_large', 'revision_conflict', 'revision_overflow',
        'invalid_revision', 'invalid_client_sequence', 'invalid_mode',
        'invalid_locale', 'close_failed', 'close_warning', 'harness_error',
        'protocol_error', 'csrf_rejected', 'request_rejected', 'logout_failed',
        'expired', 'stale_response',
    ];
    private const OUTCOMES = ['COMPLETE', 'REJECTED', 'UNKNOWN', 'NOT_ATTEMPTED'];
    private const HTTP_ERRORS = [
        'csrf.token_missing', 'csrf.token_invalid', 'http.body_too_large',
        'http.invalid_json', 'http.json_depth_exceeded',
        'session.post_start_failed', 'session.cleanup_saturated',
        'workload.rate_exceeded', 'validation.locale_invalid',
        'validation.working_state_invalid',
        // Slice 3A: fixed controller-phase working-state body codes.
        'working_state.invalid_snapshot', 'working_state.non_canonical_snapshot',
        'working_state.snapshot_too_large', 'working_state.revision_overflow',
        'working_state.invalid_revision', 'working_state.invalid_client_sequence',
        'working_state.invalid_state', 'working_state.method_not_allowed',
        'working_state.admission_required', 'working_state.invalid_mode',
        'working_state.invalid_locale', 'working_state.revision_conflict',
        'working_state.session_closed', 'working_state.close_failed',
        'working_state.close_warning',
    ];

    /** result keys are optional; every present key must have exactly this type. */
    private const RESULT_SCHEMA = [
        'httpStatus' => 'http',
        'revision' => 'revision',
        'mode' => '?mode',
        'locale' => '?locale',
        'clientSequence' => 'revision',
        'commit' => 'outcome',
        'outcome' => 'outcome',
        'reason' => 'category',
        'httpError' => 'httpError',
        'snapshotPresent' => 'bool',
        'snapshotValid' => 'bool',
        'snapshotComplete' => 'bool',
        'publicSnapshotJsonExcluded' => 'bool',
        'canonicalMatch' => 'bool',
        'floatTypesPreserved' => 'bool',
        'provenancePreserved' => 'bool',
        'unknownPreserved' => 'bool',
        'sessionFileCount' => 'count',
        'retiredSessionFileCount' => 'count',
        'admissionCount' => 'count',
        'storeCalls' => 'count',
        'outsideCanaryHits' => 'count',
        'canaryInsideStoreCount' => 'count',
        'backupCount' => 'count',
        'publicFileCount' => 'count',
        'spyCalls' => 'count',
        'closeCalls' => 'count',
        'closeWarnings' => 'count',
        'sessionActive' => 'bool',
        'nativeCloseSerializedWholeSession' => 'bool',
        'csrfAccessRejected' => 'bool',
        'csrfPreserved' => 'bool',
        'timestampsPreserved' => 'bool',
        'sessionUnchanged' => 'bool',
        'topLevelKeyCount' => 'count',
        'workingStateKeyCount' => 'count',
        'idRegenerated' => 'bool',
        'presentedIdAccepted' => 'bool',
        'crossClientIsolated' => 'bool',
        'retiredCookieRejected' => 'bool',
        'fresh' => 'bool',
        'distinctRequestObjects' => 'bool',
        'generationRotated' => 'bool',
        'lockReleased' => 'bool',
        'manualReopenRejected' => 'bool',
        'previousHandlerRestored' => 'bool',
        'cookieSecure' => 'bool',
        'cookieHttpOnly' => 'bool',
        'cookieSameSiteStrict' => 'bool',
        'strictCookieOnly' => 'bool',
        'privateStore' => 'bool',
        'logoutCleanup' => 'bool',
        'revisionPreserved' => 'bool',
        'legacyCallbackCompatible' => 'bool',
        'storeShared' => 'bool',
        'newAdmissionWriteAccepted' => 'bool',
        'rawWarningReflected' => 'bool',
        'simulationPrevented' => 'bool',
        'controllerPhaseMapped' => 'bool',
        'securityHeadersPresent' => 'bool',
    ];

    private const SENSITIVE_KEYS = [
        'sessionid', 'csrf', 'csrftoken', 'token', 'accesstoken',
        'snapshot', 'snapshotjson', 'snapshotdata', 'workingstate',
        'sessiondata', 'wholesession', 'body', 'rawbody', 'requestbody',
        'warning', 'warningmessage', 'exception', 'exceptionmessage',
        'errormessage', 'path', 'filepath', 'savepath', 'storagepath',
        'privatepath', 'canary', 'canaryvalue', 'credential', 'credentials',
        'cookie', 'cookievalue', 'authorization', 'password', 'secret',
    ];

    /** @param array<string, mixed> $message */
    public static function encode(array $message): string
    {
        self::assertMessage($message);
        try {
            return json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Redacted message encoding failed');
        }
    }

    /** @return array<string, mixed> */
    public static function decode(string $line): array
    {
        if ($line === '' || strlen($line) > self::MAX_LINE_BYTES) {
            throw new \InvalidArgumentException('Invalid redacted message size');
        }
        try {
            $message = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Invalid redacted message JSON');
        }
        if (!is_array($message) || array_is_list($message)) {
            throw new \InvalidArgumentException('Redacted message must be an object');
        }
        self::assertMessage($message);
        return $message;
    }

    /** Recursive defense independent of the structural schema. */
    public static function assertNoSensitiveKeys(mixed $value, int $depth = 0): bool
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Redacted message nesting exceeds the bound');
        }
        if (!is_array($value)) {
            if (is_object($value) || is_resource($value)) {
                throw new \InvalidArgumentException('Redacted messages contain values only');
            }
            return true;
        }
        if (count($value) > self::MAX_KEYS) {
            throw new \InvalidArgumentException('Redacted message key count exceeds the bound');
        }
        foreach ($value as $key => $nested) {
            if (!is_string($key)) {
                if (!is_int($key)) {
                    throw new \InvalidArgumentException('Invalid redacted message key');
                }
            } else {
                $normalized = strtolower(str_replace(['_', '-'], '', $key));
                if (in_array($normalized, self::SENSITIVE_KEYS, true) || str_contains($normalized, 'path')) {
                    throw new \InvalidArgumentException('Sensitive key refused by redacted protocol');
                }
            }
            self::assertNoSensitiveKeys($nested, $depth + 1);
        }
        return true;
    }

    /** @param array<string, mixed> $message */
    private static function assertMessage(array $message): void
    {
        self::assertNoSensitiveKeys($message);
        if (($message['protocol'] ?? null) !== self::PROTOCOL) {
            throw new \InvalidArgumentException('Unknown redacted protocol');
        }
        $type = $message['type'] ?? null;
        if ($type === 'event') {
            self::exactKeys($message, ['protocol', 'type', 'event', 'revision', 'lockReleased']);
            if (($message['event'] ?? null) !== 'simulation_entered') {
                throw new \InvalidArgumentException('Unknown redacted event');
            }
            self::assertValue($message['revision'], 'revision');
            self::assertValue($message['lockReleased'], 'bool');
            return;
        }
        if ($type !== 'result') {
            throw new \InvalidArgumentException('Unknown redacted message type');
        }
        $status = $message['status'] ?? null;
        if (!in_array($status, ['OK', 'ERROR'], true)) {
            throw new \InvalidArgumentException('Unknown redacted result status');
        }
        $required = ['protocol', 'type', 'status'];
        $allowed = ['protocol', 'type', 'status', 'result', 'error'];
        if ($status === 'OK') {
            $required[] = 'result';
        } else {
            $required[] = 'error';
        }
        self::exactKeys($message, $required, $allowed);
        if (array_key_exists('result', $message)) {
            if (!is_array($message['result']) || array_is_list($message['result']) || $message['result'] === []) {
                throw new \InvalidArgumentException('Invalid redacted result object');
            }
            self::assertSchema($message['result'], self::RESULT_SCHEMA);
        }
        if (array_key_exists('error', $message)) {
            if (!is_array($message['error']) || array_is_list($message['error'])) {
                throw new \InvalidArgumentException('Invalid redacted error object');
            }
            self::exactKeys($message['error'], ['category', 'outcome']);
            self::assertValue($message['error']['category'], 'category');
            self::assertValue($message['error']['outcome'], 'outcome');
        }
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<string, string> $schema
     */
    private static function assertSchema(array $value, array $schema): void
    {
        self::exactKeys($value, [], array_keys($schema));
        foreach ($value as $key => $nested) {
            self::assertValue($nested, $schema[$key]);
        }
    }

    /**
     * @param array<array-key, mixed> $value
     * @param list<string> $required
     * @param list<string>|null $allowed
     */
    private static function exactKeys(array $value, array $required, ?array $allowed = null): void
    {
        $allowed ??= $required;
        foreach ($required as $key) {
            if (!array_key_exists($key, $value)) {
                throw new \InvalidArgumentException('Required redacted key is missing');
            }
        }
        foreach (array_keys($value) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new \InvalidArgumentException('Unknown redacted key');
            }
        }
    }

    private static function assertValue(mixed $value, string $type): void
    {
        if ($type === 'bool') {
            if (!is_bool($value)) {
                throw new \InvalidArgumentException('Expected a redacted boolean');
            }
            return;
        }
        if ($type === 'revision' || $type === 'count' || $type === 'http') {
            if (!is_int($value)) {
                throw new \InvalidArgumentException('Expected a redacted integer');
            }
            $maximum = $type === 'count' ? self::MAX_COUNT : ($type === 'http' ? 599 : self::MAX_TRANSPORT_INT);
            $minimum = $type === 'http' ? 100 : 0;
            if ($value < $minimum || $value > $maximum) {
                throw new \InvalidArgumentException('Redacted integer exceeds its bound');
            }
            return;
        }
        if ($type === '?mode') {
            if ($value !== null && !in_array($value, ['quick', 'expert'], true)) {
                throw new \InvalidArgumentException('Invalid redacted mode');
            }
            return;
        }
        if ($type === '?locale') {
            if ($value !== null && !in_array($value, ['de-DE', 'en-GB'], true)) {
                throw new \InvalidArgumentException('Invalid redacted locale');
            }
            return;
        }
        if ($type === 'outcome') {
            if (!is_string($value) || !in_array($value, self::OUTCOMES, true)) {
                throw new \InvalidArgumentException('Invalid redacted outcome');
            }
            return;
        }
        if ($type === 'category') {
            if (!is_string($value) || !in_array($value, self::CATEGORIES, true)) {
                throw new \InvalidArgumentException('Invalid redacted category');
            }
            return;
        }
        if ($type === 'httpError') {
            if (!is_string($value) || !in_array($value, self::HTTP_ERRORS, true)) {
                throw new \InvalidArgumentException('Invalid redacted HTTP error');
            }
            return;
        }
        throw new \InvalidArgumentException('Unknown redacted value type');
    }
}
