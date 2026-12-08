<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/**
 * Time rules of a payment attempt. Pure: every input is explicit.
 *
 * Nello Pay offers no way to read a checkout: its webhook is the only source of the payment
 * outcome. The plugin therefore never polls; it only applies local time rules that follow from
 * documented Nello Pay behaviour (docs/api/NELLO_PAY_CHECKOUT.md §3 and §5):
 *  - the checkout address can be opened for 15 minutes;
 *  - a hosted session ends 15 minutes after the customer's last activity;
 *  - updates are redelivered for up to 7 days.
 */
final class MonitoringPolicy
{
    /** Nello Pay keeps a checkout address usable for 15 minutes. */
    public const CHECKOUT_LINK_SECONDS = 900;
    /** The stored address is handed out again for 10 minutes, which leaves at least 5 minutes to open it. */
    public const REUSE_SECONDS = 600;
    /** A hosted session ends 15 minutes after the last activity; 5 more minutes allow for a late update. */
    public const SESSION_IDLE_SECONDS = 900;
    public const SESSION_GRACE_SECONDS = 300;
    /** No update this long after the last activity: the attempt is recorded as abandoned. */
    public const ABANDONED_AFTER_SECONDS = 7200;
    /** An approved payment without confirmation of the funds after this long is reported to the merchant. */
    public const CONFIRMATION_OVERDUE_SECONDS = 432000;

    /** Whether the stored checkout address may be handed to the customer again. */
    public static function link_reusable(?int $created_at, int $now): bool
    {
        return null !== $created_at && $now >= $created_at && $now - $created_at < self::REUSE_SECONDS;
    }

    /** Whether the customer may still be acting inside the hosted checkout. */
    public static function session_may_be_open(?int $last_activity_at, int $now): bool
    {
        return null !== $last_activity_at && $now - $last_activity_at < self::SESSION_IDLE_SECONDS + self::SESSION_GRACE_SECONDS;
    }

    /** Seconds until the hosted session has certainly ended. */
    public static function session_seconds_left(?int $last_activity_at, int $now): int
    {
        return null === $last_activity_at ? 0 : max(0, $last_activity_at + self::SESSION_IDLE_SECONDS + self::SESSION_GRACE_SECONDS - $now);
    }

    /**
     * @param array{state:string, now:int, last_activity_at?:int|null, initiated_at?:int|null, overdue_alerted?:bool} $input
     * @return int|null When the next local check of the attempt is due; null when none is needed.
     */
    public static function next_check(array $input): ?int
    {
        $state = $input['state'];
        $now = $input['now'];
        if (PaymentState::is_awaiting_customer($state)) {
            $due = (int) ($input['last_activity_at'] ?? $now) + self::ABANDONED_AFTER_SECONDS;
            return max($due, $now);
        }
        if (PaymentState::PAYMENT_INITIATED === $state && true !== ($input['overdue_alerted'] ?? false)) {
            $due = (int) ($input['initiated_at'] ?? $now) + self::CONFIRMATION_OVERDUE_SECONDS;
            return max($due, $now);
        }
        // Final states, quarantined payments and reported overdue payments need no local check:
        // whatever Nello Pay still reports arrives through the webhook.
        return null;
    }

    public static function abandonment_due(?int $last_activity_at, int $now): bool
    {
        return null !== $last_activity_at && $now - $last_activity_at >= self::ABANDONED_AFTER_SECONDS;
    }

    public static function confirmation_overdue(?int $initiated_at, int $now): bool
    {
        return null !== $initiated_at && $now - $initiated_at >= self::CONFIRMATION_OVERDUE_SECONDS;
    }
}
