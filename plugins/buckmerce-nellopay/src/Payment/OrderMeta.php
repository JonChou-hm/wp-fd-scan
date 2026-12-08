<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/** Plugin-owned private order meta keys. Written only through WooCommerce order CRUD (HPOS-safe). */
final class OrderMeta
{
    public const ENVIRONMENT = '_bmnp_environment';
    /** Non-secret identity of the Nello Pay account (API key) that created the current attempt. */
    public const ACCOUNT_FINGERPRINT = '_bmnp_account_fingerprint';
    public const PAYMENT_STATE = '_bmnp_payment_state';
    public const PAYMENT_SNAPSHOT = '_bmnp_payment_snapshot';
    /** ID of the Nello Pay checkout request of the current attempt. */
    public const CHECKOUT_ID = '_bmnp_checkout_id';
    /** Hosted checkout address of the current attempt (usable for 15 minutes after creation). */
    public const REDIRECT_URL = '_bmnp_redirect_url';
    /** Last checkout status and transaction status reported by Nello Pay. */
    public const CHECKOUT_STATUS = '_bmnp_checkout_status';
    public const TRANSACTION_STATUS = '_bmnp_transaction_status';
    /** UTC ISO-8601 times of the current attempt. */
    public const CHECKOUT_CREATED_AT = '_bmnp_checkout_created_at';
    public const LAST_ACTIVITY_AT = '_bmnp_last_activity_at';
    public const INITIATED_AT = '_bmnp_initiated_at';
    public const COMPLETED_AT = '_bmnp_completed_at';
    /** lastModifiedDate of the last update that was applied. */
    public const LAST_EVENT_AT = '_bmnp_last_event_at';
    /** End-to-end ID Nello Pay generated for the bank payment (appears on bank statements). */
    public const END_TO_END_ID = '_bmnp_end_to_end_id';
    /** abortReason of a failed, cancelled or timed-out checkout. */
    public const ABORT_REASON = '_bmnp_abort_reason';
    public const FAILURE_CODE = '_bmnp_failure_code';
    /** x-correlation-id of the last Nello Pay API response for this attempt. */
    public const CORRELATION_ID = '_bmnp_correlation_id';
    /** Verification of Payee status returned when the checkout was created. */
    public const PAYEE_VERIFICATION = '_bmnp_payee_verification';
    /**
     * How the customer came back from Nello Pay ("cancel" or "fail"). A hint only: it lets the
     * customer start a new attempt at once and never changes the payment state.
     */
    public const RETURN_RESULT = '_bmnp_return_result';
    public const MANUAL_REVIEW_REASON = '_bmnp_manual_review_reason';
    /** Manual review was resolved by a merchant (who, when, decision) — kept for audit. */
    public const MANUAL_REVIEW_RESOLUTION = '_bmnp_manual_review_resolution';
    /** A merchant confirmed or denied the receipt of funds (who, when, decision) — kept for audit. */
    public const MERCHANT_DECISION = '_bmnp_merchant_decision';
    /** The "funds not confirmed yet" alert of the current attempt was already raised. */
    public const OVERDUE_ALERTED = '_bmnp_overdue_alerted';
    /** Audit trail of payment attempts that were retired and replaced by a new attempt. */
    public const RETIRED_ATTEMPTS = '_bmnp_retired_attempts';

    private function __construct()
    {
    }
}
