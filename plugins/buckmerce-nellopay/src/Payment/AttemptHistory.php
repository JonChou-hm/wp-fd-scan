<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/**
 * Durable history of an order's payment attempts.
 *
 * The current attempt lives in the order's _bmnp_* meta and the payment index. When a new
 * attempt replaces it (after a failure, a cancellation, an expired checkout address or a
 * changed order), the complete attempt is archived here first. Nello Pay can still report on
 * an archived checkout — its hosted session may outlive the plugin's decision to replace it —
 * so an archived attempt keeps its own state, is found by its checkout ID, and can become the
 * current attempt again when money arrives for it (WebhookEventProcessor).
 *
 * Attempts the customer authorized are never dropped; other attempts are capped to keep the
 * order bounded.
 */
final class AttemptHistory
{
    public const MAX_WITHOUT_AUTHORIZATION = 20;

    /** Per-attempt meta kept in the history: entry field => order meta key. */
    public const ATTEMPT_FIELDS = array(
        'payment_state' => OrderMeta::PAYMENT_STATE,
        'snapshot' => OrderMeta::PAYMENT_SNAPSHOT,
        'environment' => OrderMeta::ENVIRONMENT,
        'account_fp' => OrderMeta::ACCOUNT_FINGERPRINT,
        'checkout_id' => OrderMeta::CHECKOUT_ID,
        'checkout_status' => OrderMeta::CHECKOUT_STATUS,
        'transaction_status' => OrderMeta::TRANSACTION_STATUS,
        'checkout_created_at' => OrderMeta::CHECKOUT_CREATED_AT,
        'last_activity_at' => OrderMeta::LAST_ACTIVITY_AT,
        'initiated_at' => OrderMeta::INITIATED_AT,
        'completed_at' => OrderMeta::COMPLETED_AT,
        'last_event_at' => OrderMeta::LAST_EVENT_AT,
        'end_to_end_id' => OrderMeta::END_TO_END_ID,
        'abort_reason' => OrderMeta::ABORT_REASON,
        'failure_code' => OrderMeta::FAILURE_CODE,
        'correlation_id' => OrderMeta::CORRELATION_ID,
        'payee_verification' => OrderMeta::PAYEE_VERIFICATION,
        'return_result' => OrderMeta::RETURN_RESULT,
        'manual_review_reason' => OrderMeta::MANUAL_REVIEW_REASON,
        'overdue_alerted' => OrderMeta::OVERDUE_ALERTED,
    );

    /** @return list<string> Per-attempt meta that must not leak into the next attempt. */
    public static function attempt_keys(): array
    {
        // The checkout address of a replaced attempt is not kept: it must never be handed out again.
        return array_merge(array_values(self::ATTEMPT_FIELDS), array(OrderMeta::REDIRECT_URL));
    }

    /** @return list<array<string, string>> Oldest first. */
    public static function all(\WC_Order $order): array
    {
        $stored = $order->get_meta(OrderMeta::RETIRED_ATTEMPTS, true);
        $history = array();
        foreach (is_array($stored) ? $stored : array() as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $clean = array();
            foreach ($entry as $key => $value) {
                if (is_string($key) && is_scalar($value)) {
                    $clean[$key] = (string) $value;
                }
            }
            if ('' !== ($clean['attempt_id'] ?? '')) {
                $history[] = $clean;
            }
        }
        return $history;
    }

    /** @return array<string, string>|null The archived attempt that owns the checkout. */
    public static function find_by_checkout(\WC_Order $order, string $checkout_id): ?array
    {
        if ('' === $checkout_id) {
            return null;
        }
        foreach (self::all($order) as $entry) {
            if (hash_equals((string) ($entry['checkout_id'] ?? ''), $checkout_id)) {
                return $entry;
            }
        }
        return null;
    }

    /**
     * Archives the current attempt and clears its per-attempt meta (the caller saves).
     * Returns the archived entry.
     *
     * @return array<string, string>
     */
    public static function archive(\WC_Order $order, string $reason): array
    {
        $snapshot = PaymentSnapshot::from_json((string) $order->get_meta(OrderMeta::PAYMENT_SNAPSHOT, true));
        $entry = array(
            'attempt_id' => null === $snapshot ? '' : $snapshot->attempt_id,
            'amount' => null === $snapshot ? '' : $snapshot->amount,
            'currency' => null === $snapshot ? '' : $snapshot->currency,
            'created_at' => null === $snapshot ? '' : $snapshot->created_at,
        );
        foreach (self::ATTEMPT_FIELDS as $field => $key) {
            $entry[$field] = (string) $order->get_meta($key, true);
        }
        $entry['retired_state'] = $entry['payment_state'];
        $entry['reason'] = substr(preg_replace('/[^a-z0-9_]/', '', $reason) ?? '', 0, 64);
        $entry['retired_at'] = gmdate('c');
        if ('' !== $entry['attempt_id']) {
            $history = self::all($order);
            $history[] = $entry;
            $order->update_meta_data(OrderMeta::RETIRED_ATTEMPTS, self::retain($history));
        }
        foreach (self::attempt_keys() as $key) {
            $order->delete_meta_data($key);
        }
        return $entry;
    }

    /**
     * Records what Nello Pay reported for an archived attempt (the caller saves).
     *
     * @param array<string, string> $changes
     */
    public static function update(\WC_Order $order, string $attempt_id, array $changes): bool
    {
        $history = self::all($order);
        $found = false;
        foreach ($history as $index => $entry) {
            if (hash_equals($entry['attempt_id'], $attempt_id)) {
                $history[$index] = array_merge($entry, $changes, array('attempt_id' => $entry['attempt_id']));
                $found = true;
            }
        }
        if ($found) {
            $order->update_meta_data(OrderMeta::RETIRED_ATTEMPTS, $history);
        }
        return $found;
    }

    /**
     * Makes an archived attempt the order's current attempt again: its meta is written back
     * and it leaves the history (the caller archives the attempt it replaces first, and saves).
     *
     * @return array<string, string>|null The restored entry.
     */
    public static function restore(\WC_Order $order, string $attempt_id): ?array
    {
        $restored = null;
        $kept = array();
        foreach (self::all($order) as $entry) {
            if (null === $restored && hash_equals($entry['attempt_id'], $attempt_id)) {
                $restored = $entry;
                continue;
            }
            $kept[] = $entry;
        }
        if (null === $restored || null === PaymentSnapshot::from_json($restored['snapshot'] ?? '')) {
            return null;
        }
        $order->update_meta_data(OrderMeta::RETIRED_ATTEMPTS, $kept);
        foreach (self::ATTEMPT_FIELDS as $field => $key) {
            $value = $restored[$field] ?? '';
            if ('' === $value) {
                $order->delete_meta_data($key);
            } else {
                $order->update_meta_data($key, $value);
            }
        }
        $order->delete_meta_data(OrderMeta::REDIRECT_URL);
        return $restored;
    }

    /**
     * Attempts the customer authorized are always kept; only the oldest other attempts are dropped.
     *
     * @param list<array<string, string>> $history
     * @return list<array<string, string>>
     */
    public static function retain(array $history): array
    {
        $unauthorized = count(array_filter($history, static fn (array $entry): bool => ! PaymentState::is_authorized($entry['payment_state'] ?? '')));
        $drop = max(0, $unauthorized - self::MAX_WITHOUT_AUTHORIZATION);
        $kept = array();
        foreach ($history as $entry) {
            if ($drop > 0 && ! PaymentState::is_authorized($entry['payment_state'] ?? '')) {
                --$drop;
                continue;
            }
            $kept[] = $entry;
        }
        return $kept;
    }
}
