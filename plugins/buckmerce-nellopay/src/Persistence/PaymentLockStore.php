<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Persistence;

use Buckmerce\NelloPay\Payment\PaymentState;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; compare-and-set locking must bypass object caches.

/**
 * Durable, database-backed fence around checkout creation for one order, and the payment
 * index: one row per order for its current attempt.
 *
 * Every state change is a compare-and-set on the owner token, so a worker that
 * lost its reservation can never overwrite a newer attempt.
 */
final class PaymentLockStore
{
    public const LEASE_SECONDS = 120;

    public function acquire(int $order_id, string $environment, string $attempt_id, string $account_fp = ''): PaymentReservation
    {
        global $wpdb;
        $token = bin2hex(random_bytes(32));
        $lease = gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS);
        // INSERT IGNORE turns only the expected primary-key collision into a
        // deterministic branch; a real DB error returns false and fails closed.
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i (order_id, environment, status, owner_token, lease_expires_at, attempts, attempt_id, account_fp, created_at, updated_at)
             VALUES (%d, %s, %s, %s, %s, 1, %s, NULLIF(%s, ''), UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            Installer::locks_table(),
            $order_id,
            $environment,
            PaymentLockStatus::PREPARING,
            $token,
            $lease,
            $attempt_id,
            $account_fp
        ));
        if (false === $inserted) {
            return new PaymentReservation(PaymentReservation::ERROR);
        }
        if (1 === $inserted) {
            return new PaymentReservation(PaymentReservation::ACQUIRED, $token);
        }
        if (! $this->expire_abandoned($order_id)) {
            return new PaymentReservation(PaymentReservation::ERROR);
        }
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE %i
             SET environment = %s, status = %s, owner_token = %s, lease_expires_at = %s, attempt_id = %s, account_fp = NULLIF(%s, ''),
                 snapshot_hash = NULL, checkout_id = NULL, redirect_url = NULL, reconcile_after = NULL, payment_state = NULL,
                 error_code = NULL, attempts = attempts + 1, created_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
             WHERE order_id = %d
               AND (status IN (%s, %s, %s) OR (status = %s AND lease_expires_at < UTC_TIMESTAMP()))",
            Installer::locks_table(),
            $environment,
            PaymentLockStatus::PREPARING,
            $token,
            $lease,
            $attempt_id,
            $account_fp,
            $order_id,
            PaymentLockStatus::UNCERTAIN,
            PaymentLockStatus::FAILED,
            PaymentLockStatus::RETIRED,
            PaymentLockStatus::PREPARING
        ));
        if (false === $claimed) {
            return new PaymentReservation(PaymentReservation::ERROR);
        }
        if (1 === $claimed) {
            return new PaymentReservation(PaymentReservation::ACQUIRED, $token);
        }
        return new PaymentReservation(PaymentLockStatus::CREATED === $this->status($order_id) ? PaymentReservation::ACTIVE_CHECKOUT : PaymentReservation::BUSY);
    }

    /** Crosses the point after which a crash has an ambiguous remote outcome. */
    public function begin_creation(int $order_id, string $owner_token, string $snapshot_hash): bool
    {
        global $wpdb;
        return 1 === $wpdb->query($wpdb->prepare(
            'UPDATE %i SET status = %s, snapshot_hash = %s, lease_expires_at = %s, updated_at = UTC_TIMESTAMP()
             WHERE order_id = %d AND status = %s AND owner_token = %s',
            Installer::locks_table(),
            PaymentLockStatus::CREATING,
            $snapshot_hash,
            gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS),
            $order_id,
            PaymentLockStatus::PREPARING,
            $owner_token
        ));
    }

    /** Durably records the created checkout (ID and address) before any order meta is written. */
    public function mark_created(int $order_id, string $owner_token, string $checkout_id, string $redirect_url): bool
    {
        global $wpdb;
        return 1 === $wpdb->query($wpdb->prepare(
            'UPDATE %i SET status = %s, checkout_id = %s, redirect_url = %s, owner_token = NULL, lease_expires_at = NULL, updated_at = UTC_TIMESTAMP()
             WHERE order_id = %d AND status = %s AND owner_token = %s',
            Installer::locks_table(),
            PaymentLockStatus::CREATED,
            $checkout_id,
            $redirect_url,
            $order_id,
            PaymentLockStatus::CREATING,
            $owner_token
        ));
    }

    public function mark_failed(int $order_id, string $owner_token, string $error_code): bool
    {
        return $this->finish($order_id, $owner_token, array(PaymentLockStatus::PREPARING, PaymentLockStatus::CREATING), PaymentLockStatus::FAILED, $error_code);
    }

    public function mark_uncertain(int $order_id, string $owner_token, string $error_code): bool
    {
        return $this->finish($order_id, $owner_token, array(PaymentLockStatus::CREATING, PaymentLockStatus::CREATING), PaymentLockStatus::UNCERTAIN, $error_code);
    }

    /** Retire the checkout of the row so exactly one new attempt may reserve the order. */
    public function retire(int $order_id, string $checkout_id): bool
    {
        global $wpdb;
        $updated = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET status = %s, owner_token = NULL, lease_expires_at = NULL, reconcile_after = NULL, redirect_url = NULL, updated_at = UTC_TIMESTAMP()
             WHERE order_id = %d AND status = %s AND checkout_id = %s',
            Installer::locks_table(),
            PaymentLockStatus::RETIRED,
            $order_id,
            PaymentLockStatus::CREATED,
            $checkout_id
        ));
        return false !== $updated;
    }

    /**
     * Makes an earlier attempt of the order its current attempt again (money arrived for it
     * after it was replaced). Only called under the order's payment mutex, which every creator
     * of a new attempt holds as well, so no live reservation can be overwritten.
     */
    public function adopt(int $order_id, string $environment, string $account_fp, string $attempt_id, string $snapshot_hash, string $checkout_id): bool
    {
        global $wpdb;
        $written = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (order_id, environment, status, owner_token, lease_expires_at, attempts, attempt_id, snapshot_hash, checkout_id, account_fp, created_at, updated_at)
             VALUES (%d, %s, %s, NULL, NULL, 1, %s, %s, %s, NULLIF(%s, ''), UTC_TIMESTAMP(), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE environment = VALUES(environment), status = VALUES(status), owner_token = NULL, lease_expires_at = NULL,
                 attempt_id = VALUES(attempt_id), snapshot_hash = VALUES(snapshot_hash), checkout_id = VALUES(checkout_id), redirect_url = NULL,
                 account_fp = VALUES(account_fp), reconcile_after = NULL, payment_state = NULL, error_code = NULL, updated_at = UTC_TIMESTAMP()",
            Installer::locks_table(),
            $order_id,
            $environment,
            PaymentLockStatus::CREATED,
            $attempt_id,
            $snapshot_hash,
            $checkout_id,
            $account_fp
        ));
        return false !== $written;
    }

    /**
     * The order whose current attempt owns this checkout.
     *
     * @return array{order_id:int, status:string}|null
     */
    public function find_by_checkout_id(string $checkout_id): ?array
    {
        global $wpdb;
        if ('' === $checkout_id) {
            return null;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT order_id, status FROM %i WHERE checkout_id = %s LIMIT 2',
            Installer::locks_table(),
            $checkout_id
        ), ARRAY_A);
        if (! is_array($rows) || 1 !== count($rows)) {
            // Zero: unknown. Two: a correlation conflict that must never be guessed.
            return null;
        }
        return array('order_id' => (int) $rows[0]['order_id'], 'status' => (string) $rows[0]['status']);
    }

    /**
     * Orders whose current attempt has a local check due, oldest first. Storage-independent
     * (does not rely on WooCommerce order meta queries, which legacy storage lacks).
     *
     * @return list<int>
     */
    public function due_for_reconciliation(int $limit): array
    {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            'SELECT order_id FROM %i
             WHERE status = %s AND reconcile_after IS NOT NULL AND reconcile_after <= UTC_TIMESTAMP()
             ORDER BY reconcile_after ASC LIMIT %d',
            Installer::locks_table(),
            PaymentLockStatus::CREATED,
            max(1, min(100, $limit))
        ));
        return is_array($ids) ? array_values(array_map('intval', $ids)) : array();
    }

    /** Next local check for the order; null stops scheduled checks. */
    public function schedule_reconciliation(int $order_id, ?int $delay_seconds): void
    {
        global $wpdb;
        if (null === $delay_seconds) {
            $wpdb->query($wpdb->prepare(
                'UPDATE %i SET reconcile_after = NULL, updated_at = UTC_TIMESTAMP() WHERE order_id = %d',
                Installer::locks_table(),
                $order_id
            ));
            return;
        }
        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET reconcile_after = %s, updated_at = UTC_TIMESTAMP() WHERE order_id = %d',
            Installer::locks_table(),
            gmdate('Y-m-d H:i:s', time() + $delay_seconds),
            $order_id
        ));
    }

    /**
     * Projection of the order's payment state and its next local check into the index, so that
     * monitoring, diagnostics and the webhook key guard never scan WooCommerce orders.
     * Only the row of the order's current attempt is updated.
     */
    public function record_monitoring(int $order_id, string $attempt_id, string $payment_state, ?int $next_check_at): bool
    {
        global $wpdb;
        // Timestamps are formatted as UTC in PHP: FROM_UNIXTIME() would use the session time zone.
        return false !== $wpdb->query($wpdb->prepare(
            "UPDATE %i SET payment_state = NULLIF(%s, ''), reconcile_after = NULLIF(%s, ''), updated_at = UTC_TIMESTAMP()
             WHERE order_id = %d AND attempt_id = %s AND status = %s",
            Installer::locks_table(),
            $payment_state,
            null === $next_check_at ? '' : gmdate('Y-m-d H:i:s', $next_check_at),
            $order_id,
            $attempt_id,
            PaymentLockStatus::CREATED
        ));
    }

    /**
     * Current attempts whose outcome still depends on Nello Pay: an open checkout or an
     * authorized payment whose funds are not confirmed. Optionally limited to one environment.
     *
     * @return array{count:int, oldest:string}
     */
    public function open_payments(string $environment = ''): array
    {
        global $wpdb;
        $states = PaymentState::OPEN;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS total, MIN(created_at) AS oldest FROM %i
             WHERE status = %s AND (%s = '' OR environment = %s) AND payment_state IN (%s, %s, %s, %s)",
            Installer::locks_table(),
            PaymentLockStatus::CREATED,
            $environment,
            $environment,
            $states[0],
            $states[1],
            $states[2],
            $states[3]
        ), ARRAY_A);
        return array('count' => is_array($row) ? (int) $row['total'] : 0, 'oldest' => is_array($row) ? (string) ($row['oldest'] ?? '') : '');
    }

    /** Current attempts with a scheduled local check (abandonment or overdue confirmation). */
    public function pending_checks(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE status = %s AND reconcile_after IS NOT NULL',
            Installer::locks_table(),
            PaymentLockStatus::CREATED
        ));
    }

    /** @return array<string, int> Current attempts per payment state. */
    public function count_by_state(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT COALESCE(payment_state, %s) AS state, COUNT(*) AS total FROM %i WHERE status = %s GROUP BY state',
            'unknown',
            Installer::locks_table(),
            PaymentLockStatus::CREATED
        ), ARRAY_A);
        $counts = array();
        foreach (is_array($rows) ? $rows : array() as $row) {
            $counts[(string) $row['state']] = (int) $row['total'];
        }
        return $counts;
    }

    public function count_by_lock_status(string $status): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE status = %s', Installer::locks_table(), $status));
    }

    /** @return array{status:string, attempt_id:string, checkout_id:string, redirect_url:string, snapshot_hash:string, environment:string, account_fp:string, payment_state:string, reconcile_after:string}|null */
    public function row(int $order_id): ?array
    {
        global $wpdb;
        if (! $this->expire_abandoned($order_id)) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT status, attempt_id, checkout_id, redirect_url, snapshot_hash, environment, account_fp, payment_state, reconcile_after FROM %i WHERE order_id = %d',
            Installer::locks_table(),
            $order_id
        ), ARRAY_A);
        if (! is_array($row)) {
            return null;
        }
        return array(
            'status' => (string) ($row['status'] ?? ''),
            'attempt_id' => (string) ($row['attempt_id'] ?? ''),
            'checkout_id' => (string) ($row['checkout_id'] ?? ''),
            'redirect_url' => (string) ($row['redirect_url'] ?? ''),
            'snapshot_hash' => (string) ($row['snapshot_hash'] ?? ''),
            'environment' => (string) ($row['environment'] ?? ''),
            'account_fp' => (string) ($row['account_fp'] ?? ''),
            'payment_state' => (string) ($row['payment_state'] ?? ''),
            'reconcile_after' => (string) ($row['reconcile_after'] ?? ''),
        );
    }

    public function status(int $order_id): ?string
    {
        $row = $this->row($order_id);
        return null === $row ? null : $row['status'];
    }

    /**
     * A CREATING lease that expired belongs to a worker that died mid-call.
     * Its outcome is unknown, so it becomes UNCERTAIN (never silently reused).
     * Returns false only on a database error.
     */
    public function expire_abandoned(int $order_id): bool
    {
        global $wpdb;
        return false !== $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = %s, owner_token = NULL, lease_expires_at = NULL, error_code = 'lease_expired', updated_at = UTC_TIMESTAMP()
             WHERE order_id = %d AND status = %s AND lease_expires_at < UTC_TIMESTAMP()",
            Installer::locks_table(),
            PaymentLockStatus::UNCERTAIN,
            $order_id,
            PaymentLockStatus::CREATING
        ));
    }

    /** @param array{string, string} $from The two statuses the owner may finish from (repeat one to allow a single status). */
    private function finish(int $order_id, string $owner_token, array $from, string $to, string $error_code): bool
    {
        global $wpdb;
        return 1 === $wpdb->query($wpdb->prepare(
            'UPDATE %i SET status = %s, error_code = %s, owner_token = NULL, lease_expires_at = NULL, updated_at = UTC_TIMESTAMP()
             WHERE order_id = %d AND owner_token = %s AND status IN (%s, %s)',
            Installer::locks_table(),
            $to,
            substr($error_code, 0, 64),
            $order_id,
            $owner_token,
            $from[0],
            $from[1]
        ));
    }
}
