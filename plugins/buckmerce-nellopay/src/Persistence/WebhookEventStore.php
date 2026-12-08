<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Persistence;

use Buckmerce\NelloPay\Exception\PersistenceException;
use Buckmerce\NelloPay\NelloPay\DTO\WebhookEvent;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; lease claims must bypass object caches.

/**
 * Durable inbox for authenticated Nello Pay webhook updates.
 *
 * Nello Pay delivers every update at least once and sends no event ID, so the identity of an
 * update is the hash of its content (UNIQUE event_key): a redelivery is the same row. An
 * update is stored before the webhook request is acknowledged and processed afterwards under
 * an owner-token lease, so a crashed worker's update is reclaimed and an update is never
 * processed by two workers.
 */
final class WebhookEventStore
{
    public const LEASE_SECONDS = 120;
    public const MAX_ATTEMPTS = 20;

    public const RECEIVED = 'received';
    public const PROCESSING = 'processing';
    public const PROCESSED = 'processed';
    public const IGNORED = 'ignored';
    public const RETRY = 'retry';
    public const ABANDONED = 'abandoned';

    public const NEW_EVENT = 'new';
    public const DUPLICATE = 'duplicate';

    /**
     * @return string NEW_EVENT when the update was stored now, DUPLICATE when it was already stored.
     * @throws PersistenceException
     */
    public function record(WebhookEvent $event): string
    {
        global $wpdb;
        $modified = '' === $event->modified_at ? false : strtotime($event->modified_at);
        $result = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i (event_key, checkout_id, reference_id, provider_status, event_data, status, attempts, provider_modified_at, created_at, updated_at)
             VALUES (%s, %s, NULLIF(%s, ''), %s, %s, %s, 0, NULLIF(%s, ''), UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            Installer::events_table(),
            $event->key(),
            $event->checkout_id,
            $event->reference_id,
            $event->status,
            (string) wp_json_encode($event->to_array()),
            self::RECEIVED,
            false === $modified ? '' : gmdate('Y-m-d H:i:s', $modified)
        ));
        if (false === $result) {
            throw new PersistenceException('The webhook update could not be recorded.');
        }
        return 1 === $result ? self::NEW_EVENT : self::DUPLICATE;
    }

    /**
     * Claims up to $limit processable updates in the order they were received, optionally of
     * one checkout only.
     *
     * @return list<array{id:int, owner_token:string, event:WebhookEvent, attempts:int}>
     * @throws PersistenceException
     */
    public function claim_batch(int $limit, string $checkout_id = ''): array
    {
        global $wpdb;
        $candidates = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i
             WHERE attempts < %d AND (%s = '' OR checkout_id = %s)
               AND (status = %s OR (status IN (%s, %s) AND lease_expires_at < UTC_TIMESTAMP()))
             ORDER BY id ASC LIMIT %d",
            Installer::events_table(),
            self::MAX_ATTEMPTS,
            $checkout_id,
            $checkout_id,
            self::RECEIVED,
            self::RETRY,
            self::PROCESSING,
            max(1, min(200, $limit))
        ));
        if (! is_array($candidates)) {
            throw new PersistenceException('Webhook updates could not be read.');
        }
        $claimed = array();
        foreach ($candidates as $id) {
            $token = bin2hex(random_bytes(32));
            $updated = $wpdb->query($wpdb->prepare(
                'UPDATE %i SET status = %s, owner_token = %s, lease_expires_at = %s, attempts = attempts + 1, updated_at = UTC_TIMESTAMP()
                 WHERE id = %d AND attempts < %d
                   AND (status = %s OR (status IN (%s, %s) AND lease_expires_at < UTC_TIMESTAMP()))',
                Installer::events_table(),
                self::PROCESSING,
                $token,
                gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS),
                (int) $id,
                self::MAX_ATTEMPTS,
                self::RECEIVED,
                self::RETRY,
                self::PROCESSING
            ));
            if (1 !== $updated) {
                continue;
            }
            $row = $wpdb->get_row($wpdb->prepare('SELECT event_data, attempts FROM %i WHERE id = %d AND owner_token = %s', Installer::events_table(), (int) $id, $token), ARRAY_A);
            $data = is_array($row) ? json_decode((string) $row['event_data'], true) : null;
            $event = is_array($data) ? WebhookEvent::from_array($data) : null;
            if (null === $event) {
                // A corrupted row must never block the updates behind it (poison row).
                $this->finish((int) $id, $token, self::ABANDONED, 'unreadable_event_data');
                continue;
            }
            $claimed[] = array(
                'id' => (int) $id,
                'owner_token' => $token,
                'event' => $event,
                'attempts' => (int) $row['attempts'],
            );
        }
        return $claimed;
    }

    /** Terminal outcome for a claimed update. Returns false if the lease was lost. */
    public function finish(int $id, string $owner_token, string $status, string $error_code = '', int $order_id = 0): bool
    {
        global $wpdb;
        return 1 === $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = %s, error_code = NULLIF(%s, ''), order_id = NULLIF(%d, 0), owner_token = NULL,
                    lease_expires_at = NULL, processed_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()
             WHERE id = %d AND owner_token = %s AND status = %s",
            Installer::events_table(),
            $status,
            substr($error_code, 0, 64),
            $order_id,
            $id,
            $owner_token,
            self::PROCESSING
        ));
    }

    /** Releases a claimed update for a later retry with exponential backoff (1 minute to 6 hours). */
    public function defer(int $id, string $owner_token, string $error_code, int $attempts): bool
    {
        global $wpdb;
        if ($attempts >= self::MAX_ATTEMPTS) {
            return $this->finish($id, $owner_token, self::ABANDONED, $error_code);
        }
        return 1 === $wpdb->query($wpdb->prepare(
            'UPDATE %i SET status = %s, error_code = %s, owner_token = NULL, lease_expires_at = %s, updated_at = UTC_TIMESTAMP()
             WHERE id = %d AND owner_token = %s AND status = %s',
            Installer::events_table(),
            self::RETRY,
            substr($error_code, 0, 64),
            gmdate('Y-m-d H:i:s', time() + self::retry_delay($attempts)),
            $id,
            $owner_token,
            self::PROCESSING
        ));
    }

    public static function retry_delay(int $attempts): int
    {
        return (int) min(6 * 3600, 60 * (2 ** min(8, max(0, $attempts - 1))));
    }

    /** @return array<string, int> Update counts per processing status. */
    public function counts(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT status, COUNT(*) AS total FROM %i GROUP BY status', Installer::events_table()), ARRAY_A);
        $counts = array();
        foreach (is_array($rows) ? $rows : array() as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    /**
     * Updates that are not final yet: waiting, or deferred for a later retry (backoff lease
     * still running). They are operational work — maintenance must keep running until each
     * one is processed, ignored or abandoned.
     */
    public function has_backlog(): bool
    {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM %i WHERE status IN (%s, %s, %s) AND attempts < %d LIMIT 1',
            Installer::events_table(),
            self::RECEIVED,
            self::RETRY,
            self::PROCESSING,
            self::MAX_ATTEMPTS
        ));
    }

    /** Updates that can be claimed right now (received, or retry/processing with an expired lease). */
    public function has_processable(string $checkout_id = ''): bool
    {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM %i WHERE attempts < %d AND (%s = '' OR checkout_id = %s) AND (status = %s OR (status IN (%s, %s) AND lease_expires_at < UTC_TIMESTAMP())) LIMIT 1",
            Installer::events_table(),
            self::MAX_ATTEMPTS,
            $checkout_id,
            $checkout_id,
            self::RECEIVED,
            self::RETRY,
            self::PROCESSING
        ));
    }
}
