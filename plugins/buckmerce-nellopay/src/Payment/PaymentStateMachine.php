<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/** The only component that decides whether a payment state change is allowed. */
final class PaymentStateMachine
{
    /** The transition is valid and must be applied. */
    public const APPLY = 'apply';
    /** Same state again (duplicate/replayed evidence): harmless no-op. */
    public const NOOP = 'noop';
    /** Older/weaker evidence arriving after newer state: ignored, never regresses. */
    public const STALE = 'stale';
    /** Contradictory evidence that is neither allowed nor merely stale: never applied, always reported. */
    public const CONFLICT = 'conflict';

    public static function decide(string $from, string $to): string
    {
        if (! PaymentState::is_known($from) || ! PaymentState::is_known($to) || PaymentState::NEW === $to) {
            return self::CONFLICT;
        }
        if ($from === $to) {
            return self::NOOP;
        }
        if (in_array($to, PaymentState::TRANSITIONS[$from], true)) {
            return self::APPLY;
        }
        $from_rank = PaymentState::LIFECYCLE_RANK[$from] ?? null;
        $to_rank = PaymentState::LIFECYCLE_RANK[$to] ?? null;
        if (null !== $to_rank && null !== $from_rank && $to_rank < $from_rank) {
            return self::STALE;
        }
        if (PaymentState::ABANDONED === $to) {
            // A local conclusion never replaces what Nello Pay already reported.
            return self::STALE;
        }
        if (null !== $to_rank && $to_rank < PaymentState::LIFECYCLE_RANK[PaymentState::PAYMENT_INITIATED]) {
            // Late progress of a checkout that is already final, quarantined or past authorization.
            return self::STALE;
        }
        if (PaymentState::MANUAL_REVIEW === $from && PaymentState::is_authorized($to)) {
            // A quarantined payment is never fulfilled automatically.
            return self::STALE;
        }
        if (PaymentState::NONTRACKABLE === $from && PaymentState::PAYMENT_INITIATED === $to) {
            return self::STALE;
        }
        if (PaymentState::COMPLETED === $from && in_array($to, array(PaymentState::PAYMENT_INITIATED, PaymentState::NONTRACKABLE), true)) {
            return self::STALE;
        }
        if (PaymentState::is_negative($from) && PaymentState::is_negative($to)) {
            // A second negative outcome for a payment that already ended without money.
            return self::STALE;
        }
        // Everything left contradicts the recorded outcome: money after a final failure, a failure
        // after completion, a session timeout after the bank accepted the authorization.
        return self::CONFLICT;
    }
}
