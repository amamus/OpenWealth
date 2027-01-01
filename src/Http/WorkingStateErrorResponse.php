<?php
declare(strict_types=1);

namespace OpenWealth\Http;

use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Infrastructure\Session\WorkingStateException;

/**
 * Fixed controller-phase WorkingStateException → Response mapper (M2 Task 3
 * slice 3A controller ruling).
 *
 * The STATUS mapping is FIXED by the allowlisted reason, never by exception
 * text:
 *   - revision_conflict, revision_overflow, session_closed → 409
 *   - method_not_allowed → 405 with the fixed Allow: POST header (the store
 *     throws this only for its non-GET write/locale contract; any future
 *     method expansion requires a new reviewed contract)
 *   - admission_required → 403
 *   - close_failed, close_warning → 500
 *   - every other allowlisted reason → 422
 *
 * Every mapped response carries the stable "working_state.<reason>" body
 * code with the external de/en dictionary message via
 * ErrorResponse::localized, plus the X-Working-State-Reason header and an
 * X-Working-State-Outcome header that passes through the exception's own
 * fixed-safe outcome (REJECTED or UNKNOWN) EXACTLY — never rewritten or
 * downgraded from the reason (controller ruling). The exception message, raw
 * warning text, paths, session IDs, CSRF tokens, request bodies, canonical
 * snapshots and financial data are never reflected.
 */
final class WorkingStateErrorResponse
{
    public static function fromException(WorkingStateException $error, ?Translator $translator): Response
    {
        $reason = $error->reason();
        $status = match ($reason) {
            'revision_conflict', 'revision_overflow', 'session_closed' => 409,
            'method_not_allowed' => 405,
            'admission_required' => 403,
            'close_failed', 'close_warning' => 500,
            default => 422,
        };
        // The outcome header passes through the exception's own fixed-safe
        // outcome exactly (controller ruling); the status map above stays
        // reason-based and independent of the outcome.
        $headers = [
            'X-Working-State-Reason' => $reason,
            'X-Working-State-Outcome' => $error->outcome(),
        ];
        if ($reason === 'method_not_allowed') {
            $headers['Allow'] = 'POST';
        }
        return ErrorResponse::localized($status, 'working_state.' . $reason, $translator, $headers);
    }
}
