<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Http;

use OpenWealth\Http\WorkingStateErrorResponse;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Session\WorkingStateException;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Slice 3A controller ruling: the controller-phase WorkingStateException →
 * Response mapper. Every allowlisted reason maps to a fixed reason-based
 * status, the stable "working_state.<reason>" body code, the
 * X-Working-State-Reason header, and an X-Working-State-Outcome header that
 * passes through the exception's own fixed-safe outcome EXACTLY (REJECTED or
 * UNKNOWN — never rewritten or downgraded from the reason). Allow: POST only
 * for method_not_allowed, and de/en localized messages via
 * ErrorResponse::localized. The exception message, raw warning text, paths,
 * session IDs, tokens, request bodies, snapshots and financial data are
 * never reflected.
 */
final class WorkingStateErrorResponseTest extends TestCase
{
    /**
     * The fixed ruling map: reason => [status, store-natural outcome]. The
     * STATUS is reason-based and independent of the thrown outcome; the
     * outcome element records how WorkingStateStore naturally throws each
     * reason (close failures UNKNOWN, all others REJECTED) and is only used
     * for store-natural construction — the mapper itself must pass through
     * whatever outcome the exception carries.
     *
     * @return array<string, array{0: int, 1: string}>
     */
    private function fixedMap(): array
    {
        return [
            'invalid_snapshot' => [422, 'REJECTED'],
            'non_canonical_snapshot' => [422, 'REJECTED'],
            'snapshot_too_large' => [422, 'REJECTED'],
            'revision_overflow' => [409, 'REJECTED'],
            'invalid_revision' => [422, 'REJECTED'],
            'invalid_client_sequence' => [422, 'REJECTED'],
            'invalid_state' => [422, 'REJECTED'],
            'method_not_allowed' => [405, 'REJECTED'],
            'admission_required' => [403, 'REJECTED'],
            'invalid_mode' => [422, 'REJECTED'],
            'invalid_locale' => [422, 'REJECTED'],
            'revision_conflict' => [409, 'REJECTED'],
            'session_closed' => [409, 'REJECTED'],
            'close_failed' => [500, 'UNKNOWN'],
            'close_warning' => [500, 'UNKNOWN'],
        ];
    }

    public function testEveryAllowlistedReasonMapsToItsFixedStatusCodeHeadersAndOutcome(): void
    {
        foreach ($this->fixedMap() as $reason => [$status, $outcome]) {
            // Store-natural construction: close failures carry UNKNOWN,
            // every other reason the default REJECTED outcome.
            $exception = in_array($reason, ['close_failed', 'close_warning'], true)
                ? new WorkingStateException($reason, 'UNKNOWN')
                : new WorkingStateException($reason);
            $response = WorkingStateErrorResponse::fromException($exception, null);

            $this->assertSame($status, $response->status(), "status for {$reason}");
            $headers = $response->headers();
            $this->assertSame('application/json; charset=UTF-8', $headers['Content-Type'] ?? null, "content type for {$reason}");
            $this->assertSame($reason, $headers['X-Working-State-Reason'] ?? null, "reason header for {$reason}");
            $this->assertSame($outcome, $headers['X-Working-State-Outcome'] ?? null, "outcome header for {$reason}");

            $decoded = json_decode($response->body(), true);
            $this->assertTrue(is_array($decoded), "body must be JSON for {$reason}");
            $this->assertSame('working_state.' . $reason, $decoded['error']['code'] ?? null, "body code for {$reason}");
            // Code-only without a translator: no message key, no extra fields.
            $this->assertSame(['error' => ['code' => 'working_state.' . $reason]], $decoded, "code-only body for {$reason}");
        }
    }

    public function testOutcomeHeaderPassesThroughRejectedForEveryAllowlistedReason(): void
    {
        // Controller ruling: X-Working-State-Outcome must equal the thrown
        // outcome exactly — including a close failure thrown as REJECTED,
        // which must NOT be overridden to UNKNOWN. The status stays
        // reason-based and independent of the outcome.
        foreach ($this->fixedMap() as $reason => [$status]) {
            $response = WorkingStateErrorResponse::fromException(
                new WorkingStateException($reason, 'REJECTED'),
                null
            );
            $this->assertSame($status, $response->status(), "status stays reason-based for {$reason}/REJECTED");
            $this->assertSame($reason, $response->headers()['X-Working-State-Reason'] ?? null, "reason header for {$reason}/REJECTED");
            $this->assertSame('REJECTED', $response->headers()['X-Working-State-Outcome'] ?? null, "outcome header must pass through the thrown outcome for {$reason}/REJECTED");
        }
    }

    public function testOutcomeHeaderPassesThroughUnknownForEveryAllowlistedReason(): void
    {
        // Controller ruling: a non-close reason thrown as UNKNOWN must NOT be
        // downgraded to REJECTED; the header passes the thrown outcome
        // through exactly while the status stays reason-based.
        foreach ($this->fixedMap() as $reason => [$status]) {
            $response = WorkingStateErrorResponse::fromException(
                new WorkingStateException($reason, 'UNKNOWN'),
                null
            );
            $this->assertSame($status, $response->status(), "status stays reason-based for {$reason}/UNKNOWN");
            $this->assertSame($reason, $response->headers()['X-Working-State-Reason'] ?? null, "reason header for {$reason}/UNKNOWN");
            $this->assertSame('UNKNOWN', $response->headers()['X-Working-State-Outcome'] ?? null, "outcome header must pass through the thrown outcome for {$reason}/UNKNOWN (never downgraded from the reason)");
        }
    }

    public function testMethodNotAllowedCarriesAllowPostAndOtherReasonsDoNot(): void
    {
        $response = WorkingStateErrorResponse::fromException(new WorkingStateException('method_not_allowed'), null);
        $this->assertSame(405, $response->status());
        $this->assertSame('POST', $response->headers()['Allow'] ?? null, 'method_not_allowed must carry the fixed Allow: POST');

        foreach (['revision_conflict', 'admission_required', 'invalid_state', 'close_failed'] as $reason) {
            $other = WorkingStateErrorResponse::fromException(new WorkingStateException($reason), null);
            $this->assertFalse(isset($other->headers()['Allow']), "no Allow header for {$reason}");
        }
    }

    public function testLocalizedBodiesCarryEquivalentDeAndEnMessagesForEveryReason(): void
    {
        $dir = dirname(__DIR__, 3) . '/translations';
        $de = new Translator('de-DE', $dir);
        $en = new Translator('en-GB', $dir);

        foreach (array_keys($this->fixedMap()) as $reason) {
            $code = 'working_state.' . $reason;
            $deBody = json_decode(WorkingStateErrorResponse::fromException(new WorkingStateException($reason), $de)->body(), true);
            $enBody = json_decode(WorkingStateErrorResponse::fromException(new WorkingStateException($reason), $en)->body(), true);

            $this->assertSame($code, $deBody['error']['code'] ?? null, "stable code (de) for {$reason}");
            $this->assertSame($code, $enBody['error']['code'] ?? null, "stable code (en) for {$reason}");
            $this->assertSame($de->trans($code), $deBody['error']['message'] ?? null, "de message for {$reason}");
            $this->assertSame($en->trans($code), $enBody['error']['message'] ?? null, "en message for {$reason}");
            $this->assertTrue(($deBody['error']['message'] ?? '') !== '', "de message must be non-empty for {$reason}");
            $this->assertTrue(($enBody['error']['message'] ?? '') !== '', "en message must be non-empty for {$reason}");
            $this->assertTrue(
                ($deBody['error']['message'] ?? null) !== ($enBody['error']['message'] ?? null),
                "de/en messages must be equivalent translations, not the same string, for {$reason}"
            );
            // Nothing beyond the stable code and the dictionary message.
            $keys = array_keys($deBody['error'] ?? []);
            sort($keys);
            $this->assertSame(['code', 'message'], $keys, "body must not reflect exception text for {$reason}");
        }
    }
}
