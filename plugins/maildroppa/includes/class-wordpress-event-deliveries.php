<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The delivery queue is a plugin-owned mutable job table; direct atomic SQL and uncached reads are required.

final class WordPress_Event_Deliveries
{
    public const CRON_HOOK = 'maildroppa_deliver_wordpress_events';

    public const RETENTION_CRON_HOOK = 'maildroppa_prune_wordpress_event_deliveries';

    private const SCHEMA_VERSION = '4';

    private const SCHEMA_VERSION_KEY = 'maildroppa_wordpress_event_delivery_schema';

    private const MAX_ATTEMPTS = 6;

    private const BATCH_SIZE = 20;

    private const DELIVERY_LEASE_SECONDS = 900;

    private const WORKER_BUDGET_SECONDS = 20;

    public const PENDING_RETENTION_DAYS = 30;

    private const LOCKED_RETRY_DELAY_SECONDS = 300;

    public const FAILED_RETENTION_DAYS = 30;

    public const FAILED_PAGE_SIZE = 20;

    /**
     * @var int[]
     */
    private const RETRY_DELAYS_SECONDS = [60, 300, 1800, 7200, 43200];

    private const SIGNUP_RETRY_DELAYS_SECONDS = [60, 300, 900, 3600, 7200, 14400, 28800];

    private const SIGNUP_MAX_ATTEMPTS = 8;

    private const SIGNUP_MAX_PAYLOAD_BYTES = 65536;

    private const SIGNUP_MAX_QUEUED = 5000;

    private Api_Client $apiClient;

    private Settings $settings;

    public function __construct(Api_Client $apiClient, Settings $settings)
    {
        $this->apiClient = $apiClient;
        $this->settings = $settings;
    }

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $tableName = $wpdb->prefix . 'maildroppa_event_deliveries';
        $charsetCollate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$tableName} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            account_identity char(64) NOT NULL DEFAULT '',
            event_key varchar(100) NOT NULL,
            idempotency_key varchar(191) NOT NULL,
            occurred_at_utc datetime NOT NULL,
            email varchar(320) NOT NULL,
            properties_json longtext NOT NULL,
            status varchar(20) NOT NULL,
            attempts smallint(5) unsigned NOT NULL DEFAULT 0,
            next_attempt_at_utc datetime NOT NULL,
            last_error text NOT NULL,
            created_at_utc datetime NOT NULL,
            updated_at_utc datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY due_deliveries (status, next_attempt_at_utc),
            KEY failed_retention (status, updated_at_utc),
            KEY pending_retention (status, created_at_utc)
        ) {$charsetCollate};";

        dbDelta($sql);
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tableName))) !== $tableName) {
            throw new \RuntimeException('Maildroppa storage could not be installed.');
        }
        update_option(self::SCHEMA_VERSION_KEY, self::SCHEMA_VERSION);

        if (! wp_next_scheduled(self::RETENTION_CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::RETENTION_CRON_HOOK);
        }
    }

    public static function ensure_installed(): void
    {
        if (! wp_next_scheduled(self::RETENTION_CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::RETENTION_CRON_HOOK);
        }
        if (get_option(self::SCHEMA_VERSION_KEY) !== self::SCHEMA_VERSION) {
            self::install();
        }
    }

    public function schedule_pending(): void
    {
        $this->schedule_next_pending();
    }

    /**
     * @param array<string,string> $properties
     */
    public function queue(
        string $eventKey,
        string $idempotencyKey,
        string $occurredAtUtc,
        string $email,
        array $properties
    ): void {
        global $wpdb;

        $propertiesJson = wp_json_encode($properties);

        if (! is_string($propertiesJson)) {
            throw new \RuntimeException('WordPress event properties could not be encoded.');
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i
                (account_identity, event_key, idempotency_key, occurred_at_utc, email, properties_json, status, attempts, next_attempt_at_utc, last_error, created_at_utc, updated_at_utc)
             VALUES (%s, %s, %s, %s, %s, %s, 'pending', 0, %s, '', %s, %s)",
            $this->table_name(),
            $this->settings->account_identity(),
            $eventKey,
            $idempotencyKey,
            $this->mysql_datetime($occurredAtUtc),
            $email,
            $propertiesJson,
            $nowUtc,
            $nowUtc,
            $nowUtc
        ));

        if ($inserted === false) {
            throw new \RuntimeException('WordPress event delivery could not be stored.');
        }

        $this->schedule();
    }

    public function deliver_due(): void
    {
        $this->expire_pending();
        if (! $this->settings->has_valid_api_key()) {
            if ($this->has_undelivered()) {
                $this->schedule_locked_retry();
            }

            return;
        }

        global $wpdb;

        $nowUtc = gmdate('Y-m-d H:i:s');
        $staleUtc = gmdate('Y-m-d H:i:s', time() - self::DELIVERY_LEASE_SECONDS);

        $wpdb->query($wpdb->prepare(
            "UPDATE %i
             SET status = 'pending', updated_at_utc = %s
             WHERE status = 'delivering' AND updated_at_utc < %s",
            $this->table_name(),
            $nowUtc,
            $staleUtc
        ));

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i
             WHERE status = 'pending' AND next_attempt_at_utc <= %s
             ORDER BY id ASC
             LIMIT %d",
            $this->table_name(),
            $nowUtc,
            self::BATCH_SIZE
        ));

        $startedAt = microtime(true);
        foreach ($ids as $id) {
            if (microtime(true) - $startedAt >= self::WORKER_BUDGET_SECONDS) {
                break;
            }
            $deliveryId = (int) $id;
            $claimed = $wpdb->query($wpdb->prepare(
                "UPDATE %i
                 SET status = 'delivering', updated_at_utc = %s
                 WHERE id = %d AND status = 'pending'",
                $this->table_name(),
                $nowUtc,
                $deliveryId
            ));

            if ($claimed !== 1) {
                continue;
            }

            $this->schedule_at(time() + self::DELIVERY_LEASE_SECONDS + 1);
            try {
                if (! $this->deliver($deliveryId)) {
                    break;
                }
            } catch (\Throwable $exception) {
                $delivery = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $this->table_name(), $deliveryId), ARRAY_A);
                if (! is_array($delivery)) {
                    throw $exception;
                }
                $this->fail($delivery, 'WordPress could not complete this delivery.', false);
            }
        }

        $this->schedule_next_pending();
    }

    public function queue_signup(string $requestId, int $contactFormId, string $context, array $signup): void
    {
        $this->queue_form_signup(Contact_Form_Signups::EVENT_KEY, $requestId, [
            'contactFormId' => $contactFormId, 'context' => $context, 'signup' => $signup,
            'placementId' => Website_Signups::placement('CONTACT_FORM_7', (string) $contactFormId, null),
        ]);
    }

    public function queue_wpforms_signup(string $requestId, int $formId, string $context, array $signup): void
    {
        $this->queue_form_signup(WPForms_Signups::EVENT_KEY, $requestId, [
            'wpformsFormId' => $formId, 'context' => $context, 'signup' => $signup,
            'placementId' => Website_Signups::placement('WPFORMS', (string) $formId, null),
        ]);
    }

    public function queue_woocommerce_signup(string $requestId, string $context, string $credentialId, array $signup): void
    {
        $this->queue_form_signup(WooCommerce_Signups::EVENT_KEY, $requestId, [
            'context' => $context, 'signup' => $signup, 'credentialId' => $credentialId,
            'placementId' => Website_Signups::placement('WOOCOMMERCE', 'checkout', null),
        ]);
    }

    private function queue_form_signup(string $eventKey, string $requestId, array $payload): void
    {
        global $wpdb;
        $payload['requestId'] = $requestId;
        $payload['submittedAtUtc'] = gmdate('c');
        if (strlen(wp_json_encode($payload)) > self::SIGNUP_MAX_PAYLOAD_BYTES
            || (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_key IN (%s, %s, %s)',
                $this->table_name(), Contact_Form_Signups::EVENT_KEY, WPForms_Signups::EVENT_KEY, WooCommerce_Signups::EVENT_KEY)) >= self::SIGNUP_MAX_QUEUED) {
            throw new \RuntimeException('Newsletter signup queue is full.');
        }
        $this->queue($eventKey, 'signup:' . $requestId, $payload['submittedAtUtc'], $payload['signup']['email'], $payload);
    }

    private function is_newsletter_signup(string $eventKey): bool
    {
        return in_array($eventKey, [Contact_Form_Signups::EVENT_KEY, WPForms_Signups::EVENT_KEY, WooCommerce_Signups::EVENT_KEY], true);
    }

    /**
     * @return array{pending:int,failed:int}
     */
    public function counts(): array
    {
        global $wpdb;

        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE status IN ('pending', 'delivering')",
            $this->table_name()
        ));
        $failed = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE status = 'failed'",
            $this->table_name()
        ));

        return [
            'pending' => $pending,
            'failed'  => $failed,
        ];
    }

    /**
     * @return array<int,array{id:int,eventKey:string,email:string,attempts:int,lastError:string,createdAtUtc:string,updatedAtUtc:string}>
     */
    public function failed(int $page = 1): array
    {
        global $wpdb;

        $offset = (max(1, $page) - 1) * self::FAILED_PAGE_SIZE;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, event_key, email, attempts, last_error, created_at_utc, updated_at_utc
             FROM %i
             WHERE status = 'failed'
             ORDER BY updated_at_utc DESC, id DESC
             LIMIT %d OFFSET %d",
            $this->table_name(),
            self::FAILED_PAGE_SIZE,
            $offset
        ), ARRAY_A);

        if (! is_array($rows)) {
            throw new \RuntimeException('Failed WordPress event deliveries could not be loaded.');
        }

        return array_map(static function (array $row): array {
            return [
                'id'           => (int) $row['id'],
                'eventKey'     => (string) $row['event_key'],
                'email'        => (string) $row['email'],
                'attempts'     => (int) $row['attempts'],
                'lastError'    => (string) $row['last_error'],
                'createdAtUtc' => (string) $row['created_at_utc'],
                'updatedAtUtc' => (string) $row['updated_at_utc'],
            ];
        }, $rows);
    }

    public function failed_count(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE status = 'failed'",
            $this->table_name()
        ));
    }

    public function retry_failed(int $deliveryId): void
    {
        global $wpdb;
        $delivery = $wpdb->get_row($wpdb->prepare('SELECT account_identity, created_at_utc, event_key FROM %i WHERE id = %d', $this->table_name(), $deliveryId), ARRAY_A);
        if (is_array($delivery) && $delivery['event_key'] === WooCommerce_Privacy::EVENT_KEY) {
            throw new \UnexpectedValueException('This erasure confirmation has ended. Complete the source-specific erasure in Maildroppa.');
        }
        if (is_array($delivery) && $this->is_newsletter_signup($delivery['event_key'])) {
            throw new \UnexpectedValueException('This newsletter signup has ended. A new signup requires new consent.');
        }
        if (! is_array($delivery) || $delivery['account_identity'] !== $this->settings->account_identity()
            || strtotime($delivery['created_at_utc'] . ' UTC') < time() - self::PENDING_RETENTION_DAYS * DAY_IN_SECONDS) {
            throw new \UnexpectedValueException('This event has expired or does not belong to the connected account. Delete it instead of retrying.');
        }


        $updated = $wpdb->update(
            $this->table_name(),
            [
                'status'              => 'pending',
                'attempts'            => 0,
                'next_attempt_at_utc' => gmdate('Y-m-d H:i:s'),
                'last_error'          => '',
                'updated_at_utc'      => gmdate('Y-m-d H:i:s'),
            ],
            ['id' => $deliveryId, 'status' => 'failed'],
            ['%s', '%d', '%s', '%s', '%s'],
            ['%d', '%s']
        );

        if ($updated !== 1) {
            throw new \UnexpectedValueException('Failed WordPress event delivery could not be retried.');
        }

        $this->schedule();
    }

    public function delete_failed(int $deliveryId): void
    {
        global $wpdb;

        $deleted = $wpdb->delete(
            $this->table_name(),
            ['id' => $deliveryId, 'status' => 'failed'],
            ['%d', '%s']
        );

        if ($deleted !== 1) {
            throw new \UnexpectedValueException('Failed WordPress event delivery could not be deleted.');
        }
    }

    public function delete_all_failed(): int
    {
        global $wpdb;

        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE status = 'failed'",
            $this->table_name()
        ));

        if ($deleted === false) {
            throw new \RuntimeException('Failed WordPress event deliveries could not be deleted.');
        }

        return (int) $deleted;
    }

    private function expire_pending(): void
    {
        global $wpdb;
        $expiredErasures = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'failed', properties_json = '{}', last_error = %s, updated_at_utc = %s
             WHERE event_key = %s AND status IN ('pending', 'delivering') AND created_at_utc <= %s",
            $this->table_name(), 'WordPress erasure confirmation expired. Complete the source-specific erasure in Maildroppa.',
            gmdate('Y-m-d H:i:s'), WooCommerce_Privacy::EVENT_KEY, gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)
        ));
        if ($expiredErasures === false) { throw new \RuntimeException('PLUGIN_PRIVACY_EXPIRY_FAILED'); }
        $expiredSignups = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'failed', properties_json = '{}', last_error = %s, updated_at_utc = %s
             WHERE event_key IN (%s, %s, %s) AND status IN ('pending', 'delivering') AND created_at_utc <= %s",
            $this->table_name(), 'This newsletter signup expired after 24 hours.', gmdate('Y-m-d H:i:s'),
            Contact_Form_Signups::EVENT_KEY, WPForms_Signups::EVENT_KEY, WooCommerce_Signups::EVENT_KEY, gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)
        ));
        if ($expiredSignups === false) throw new \RuntimeException('Expired newsletter signups could not be marked as failed.');
        $expiredAtUtc = gmdate('Y-m-d H:i:s', time() - self::PENDING_RETENTION_DAYS * DAY_IN_SECONDS);
        $result = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'failed', last_error = %s, updated_at_utc = %s
             WHERE status IN ('pending', 'delivering') AND created_at_utc < %s",
            $this->table_name(),
            'This event expired after 30 days without delivery. It will not trigger an outdated automation.',
            gmdate('Y-m-d H:i:s'),
            $expiredAtUtc
        ));
        if ($result === false) {
            throw new \RuntimeException('Expired WordPress events could not be marked as failed.');
        }
    }

    public function prune_failed(): int
    {
        WordPress_User_Events::undelivered_event();
        $this->expire_pending();
        global $wpdb;

        $cutoffUtc = gmdate('Y-m-d H:i:s', time() - (self::FAILED_RETENTION_DAYS * DAY_IN_SECONDS));
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE status = 'failed' AND updated_at_utc < %s",
            $this->table_name(),
            $cutoffUtc
        ));

        if ($deleted === false) {
            throw new \RuntimeException('Expired WordPress event deliveries could not be pruned.');
        }

        return (int) $deleted;
    }

    /**
     * @return array{data:array<int,array{group_id:string,group_label:string,item_id:string,data:array<int,array{name:string,value:string}>}>,done:bool}
     */
    public function export_personal_data(string $emailAddress, int $page = 1): array
    {
        global $wpdb;

        $email = sanitize_email($emailAddress);
        $offset = (max(1, $page) - 1) * self::FAILED_PAGE_SIZE;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, event_key, email, properties_json, status, attempts, last_error, created_at_utc, updated_at_utc
             FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d",
            $this->table_name(),
            $email,
            self::FAILED_PAGE_SIZE,
            $offset
        ), ARRAY_A);

        if (! is_array($rows)) {
            throw new \RuntimeException('WordPress event delivery personal data could not be exported.');
        }

        $data = array_map(static function (array $row): array {
            return [
                'group_id'    => 'maildroppa-wordpress-events',
                'group_label' => __('Maildroppa WordPress event deliveries', 'maildroppa'),
                'item_id'     => 'maildroppa-wordpress-event-' . (int) $row['id'],
                'data'        => [
                    ['name' => __('Event', 'maildroppa'), 'value' => (string) $row['event_key']],
                    ['name' => __('Email', 'maildroppa'), 'value' => (string) $row['email']],
                    ['name' => __('Selected profile properties', 'maildroppa'), 'value' => (string) $row['properties_json']],
                    ['name' => __('Status', 'maildroppa'), 'value' => (string) $row['status']],
                    ['name' => __('Attempts', 'maildroppa'), 'value' => (string) $row['attempts']],
                    ['name' => __('Last error', 'maildroppa'), 'value' => (string) $row['last_error']],
                    ['name' => __('Created', 'maildroppa'), 'value' => (string) $row['created_at_utc']],
                    ['name' => __('Last updated', 'maildroppa'), 'value' => (string) $row['updated_at_utc']],
                ],
            ];
        }, $rows);

        $undelivered = $page === 1 ? $this->undelivered_event_for_email($email) : null;
        if ($undelivered !== null) {
            $data[] = [
                'group_id'    => 'maildroppa-wordpress-events',
                'group_label' => __('Maildroppa WordPress event deliveries', 'maildroppa'),
                'item_id'     => 'maildroppa-wordpress-event-undelivered',
                'data'        => [
                    ['name' => __('Event', 'maildroppa'), 'value' => $undelivered['eventKey']],
                    ['name' => __('Last error', 'maildroppa'), 'value' => $undelivered['message']],
                    ['name' => __('Created', 'maildroppa'), 'value' => $undelivered['failedAtUtc']],
                ],
            ];
        }

        return [
            'data' => $data,
            'done' => count($rows) < self::FAILED_PAGE_SIZE,
        ];
    }

    /**
     * @return array{count:int,eventKey:string,userId:int,failedAtUtc:string,message:string}|null
     */
    private function undelivered_event_for_email(string $email): ?array
    {
        $undelivered = WordPress_User_Events::undelivered_event();
        $user = $email !== '' ? get_user_by('email', $email) : false;

        return $undelivered !== null && $user instanceof \WP_User && $undelivered['userId'] === $user->ID
            ? $undelivered
            : null;
    }

    /**
     * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
     */
    public function erase_personal_data(string $emailAddress, int $page = 1): array
    {
        unset($page);
        global $wpdb;

        $email = sanitize_email($emailAddress);
        $deleted = $wpdb->delete($this->table_name(), ['email' => $email], ['%s']);

        if ($deleted !== false && $this->undelivered_event_for_email($email) !== null) {
            WordPress_User_Events::clear_undelivered_event();
            ++$deleted;
        }

        if ($deleted === false) {
            return [
                'items_removed'  => false,
                'items_retained' => true,
                'messages'       => [__('Maildroppa WordPress event deliveries could not be erased.', 'maildroppa')],
                'done'           => true,
            ];
        }

        return [
            'items_removed'  => $deleted > 0,
            'items_retained' => false,
            'messages'       => [],
            'done'           => true,
        ];
    }

    /**
     * @return bool False when the remaining batch must wait, because Maildroppa rejected the API key.
     */
    private function deliver(int $deliveryId): bool
    {
        global $wpdb;

        $delivery = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE id = %d",
            $this->table_name(),
            $deliveryId
        ), ARRAY_A);

        if (! is_array($delivery)) {
            throw new \RuntimeException('Claimed WordPress event delivery is missing.');
        }

        if ($delivery['account_identity'] === '' || $delivery['account_identity'] !== $this->settings->account_identity()) {
            $this->fail($delivery, 'This event belongs to a different or unidentified Maildroppa account.', true);
            return true;
        }

        $properties = json_decode((string) $delivery['properties_json'], true);

        if (! is_array($properties)) {
            $this->fail($delivery, 'Stored WordPress event properties are invalid.', true);
            return true;
        }

        if ($delivery['event_key'] === WooCommerce_Privacy::EVENT_KEY) {
            return $this->deliver_erasure($delivery, $properties);
        }

        if ($this->is_newsletter_signup($delivery['event_key'])) {
            if (! match ($delivery['event_key']) {
                Contact_Form_Signups::EVENT_KEY => Contact_Form_Signups::still_enabled($properties, $this->settings),
                WPForms_Signups::EVENT_KEY => WPForms_Signups::still_enabled($properties, $this->settings),
                WooCommerce_Signups::EVENT_KEY => WooCommerce_Signups::still_enabled($properties, $this->settings),
            }) {
                $this->fail($delivery, 'The newsletter configuration is no longer active. A new signup is required.', true);
                return true;
            }
            $result = $this->apiClient->wordpress_signup($properties['requestId'], [
                'submittedAtUtc' => $properties['submittedAtUtc'], 'signup' => $properties['signup'],
            ], $properties['placementId'] ?? '', $delivery['event_key'] === WooCommerce_Signups::EVENT_KEY ? $properties['credentialId'] : '');
            if ($delivery['event_key'] === WooCommerce_Signups::EVENT_KEY
                && (new WooCommerce_Connection($this->settings))->accept_revocation($result, $properties['credentialId'])) {
                return true;
            }
        } else {
            $result = $this->apiClient->send_wordpress_event([
            'eventKey'          => (string) $delivery['event_key'],
            'email'             => (string) $delivery['email'],
            'occurredAt'        => gmdate('c', strtotime((string) $delivery['occurred_at_utc'] . ' UTC')),
            'idempotencyKey'    => (string) $delivery['idempotency_key'],
            'triggerAutomations' => true,
            'properties'        => (object) $properties,
        ]);
        }

        $signupAccepted = $this->is_newsletter_signup($delivery['event_key']) && $result['ok'] && $result['status'] === 202
            && isset($result['data']['signupAttemptId'], $result['data']['doubleOptInMailDecision'])
            && is_string($result['data']['signupAttemptId']) && wp_is_uuid($result['data']['signupAttemptId'])
            && in_array($result['data']['doubleOptInMailDecision'], [
                'QUEUED', 'CONFIRMATION_MAIL_ALREADY_SENT', 'SUPPRESSED_ALREADY_SUBSCRIBED', 'SUPPRESSED_COOLDOWN',
                'SUPPRESSED_SUBSCRIBER_LIMIT', 'SUPPRESSED_CUSTOMER_LIMIT', 'SUPPRESSED_SUBSCRIBER_POLICY',
            ], true);
        if ($signupAccepted || (! $this->is_newsletter_signup($delivery['event_key']) && $this->accepted($result))) {
            $wpdb->delete($this->table_name(), ['id' => (int) $delivery['id']], ['%d']);
            return true;
        }

        $status = (int) ($result['status'] ?? 500);

        if ($status === 401) {
            // A rejected key affects every queued event: keep them pending until the site is reconnected.
            $this->settings->invalidate_api_key();
            $wpdb->update(
                $this->table_name(),
                ['status' => 'pending', 'updated_at_utc' => gmdate('Y-m-d H:i:s')],
                ['id' => (int) $delivery['id']],
                ['%s', '%s'],
                ['%d']
            );

            return false;
        }

        $error = is_array($result['error'] ?? null) ? $result['error'] : [];
        $message = isset($error['message']) && is_string($error['message'])
            ? $error['message']
            : 'Maildroppa rejected the WordPress event delivery.';
        $terminal = ($status >= 400 && $status < 500 && ! in_array($status, [403, 408, 429], true))
            || ($this->is_newsletter_signup($delivery['event_key']) && $status >= 200 && $status < 300);
        if ($this->is_newsletter_signup($delivery['event_key']) && $status === 403) {
            $terminal = true;
        }
        if ($this->is_newsletter_signup($delivery['event_key']) && $status === 202) {
            $message = 'Maildroppa could not start confirmation: ' . ($result['data']['doubleOptInMailDecision'] ?? 'invalid response');
        }

        $this->fail($delivery, $message, $terminal, (int) ($result['retryAfterUtc'] ?? 0));

        return true;
    }

    private function deliver_erasure(array $delivery, array $properties): bool
    {
        global $wpdb;
        if (time() - strtotime($delivery['created_at_utc'] . ' UTC') >= DAY_IN_SECONDS) {
            $wpdb->update($this->table_name(), ['properties_json' => '{}'], ['id' => (int) $delivery['id']], ['%s'], ['%d']);
            $this->fail($delivery, 'WordPress erasure confirmation expired. Complete the source-specific erasure in Maildroppa.', true);
            return true;
        }
        try {
            $connection = new WooCommerce_Connection($this->settings);
            $body = $connection->protected_data($properties['credentialId'])->reveal($properties['requestId'], 'privacy-erasure', $properties['envelope']);
            $response = $connection->send_erasure($body, $properties['credentialId']);
            $result = $response['data'];
            if ($response['status'] === 200 && is_array($result) && ($result['requestId'] ?? '') === $properties['requestId']
                && ($result['credentialId'] ?? '') === $properties['credentialId'] && ($result['status'] ?? '') === 'ERASED') {
                $wpdb->delete($this->table_name(), ['id' => (int) $delivery['id']], ['%d']);
                return true;
            }
            $terminal = $response['status'] >= 400 && $response['status'] < 500 && $response['status'] !== 429;
            $this->fail($delivery, 'WordPress erasure confirmation is pending in Maildroppa.', $terminal,
                time() + (int) $response['retryAfterSeconds']);
        } catch (\RuntimeException $exception) {
            $this->fail($delivery, 'The original shop connection is unavailable. Complete the source-specific erasure in Maildroppa.', true);
        }
        return true;
    }

    /**
     * @param array<string,mixed> $result
     */
    private function accepted(array $result): bool
    {
        if (empty($result['ok']) || ! is_array($result['data'] ?? null)) {
            return false;
        }

        $response = $result['data'];
        $properties = array_keys($response);
        sort($properties);

        if ($properties !== ['eventId', 'status'] || ! is_string($response['status'])) {
            return false;
        }

        if ($response['status'] === 'accepted') {
            return is_string($response['eventId']) && trim($response['eventId']) !== '';
        }

        return $response['status'] === 'duplicate' && $response['eventId'] === null;
    }

    /**
     * @param array<string,mixed> $delivery
     */
    private function fail(array $delivery, string $message, bool $terminal, int $retryAfterUtc = 0): void
    {
        global $wpdb;

        $attempts = ((int) $delivery['attempts']) + 1;
        $signup = $this->is_newsletter_signup($delivery['event_key']);
        $delays = $signup ? self::SIGNUP_RETRY_DELAYS_SECONDS : self::RETRY_DELAYS_SECONDS;
        $failed = $terminal || $attempts >= ($signup ? self::SIGNUP_MAX_ATTEMPTS : self::MAX_ATTEMPTS);
        $delayIndex = min($attempts - 1, count($delays) - 1);
        $nextAttemptUtc = gmdate('Y-m-d H:i:s', max(time() + $delays[$delayIndex], $retryAfterUtc));
        $fields = [
            'status'              => $failed ? 'failed' : 'pending',
            'attempts'            => $attempts,
            'next_attempt_at_utc' => $nextAttemptUtc,
            'last_error'          => sanitize_textarea_field($message),
            'updated_at_utc'      => gmdate('Y-m-d H:i:s'),
        ];
        $formats = ['%s', '%d', '%s', '%s', '%s'];
        if ($failed && ($signup || $delivery['event_key'] === WooCommerce_Privacy::EVENT_KEY)) {
            $fields['properties_json'] = '{}';
            $formats[] = '%s';
        }
        $wpdb->update($this->table_name(), $fields, ['id' => (int) $delivery['id']], $formats, ['%d']);
    }

    private function schedule(): void
    {
        $this->schedule_at(time() + 1);
    }

    private function schedule_at(int $timestamp): void
    {
        $scheduled = wp_next_scheduled(self::CRON_HOOK);
        if ($scheduled !== false && $scheduled <= $timestamp) {
            return;
        }
        if ($scheduled !== false) {
            wp_unschedule_event($scheduled, self::CRON_HOOK);
        }
        wp_schedule_single_event($timestamp, self::CRON_HOOK);
    }

    private function schedule_next_pending(): void
    {
        global $wpdb;
        $nextAttemptUtc = $wpdb->get_var($wpdb->prepare(
            "SELECT MIN(CASE WHEN status = 'delivering' THEN DATE_ADD(updated_at_utc, INTERVAL %d SECOND)
                             ELSE next_attempt_at_utc END)
             FROM %i WHERE status IN ('pending', 'delivering')",
            self::DELIVERY_LEASE_SECONDS + 1,
            $this->table_name()
        ));
        if (! is_string($nextAttemptUtc) || $nextAttemptUtc === '') {
            return;
        }
        $delay = $this->settings->has_valid_api_key() ? 1 : self::LOCKED_RETRY_DELAY_SECONDS;
        $this->schedule_at(max(time() + $delay, strtotime($nextAttemptUtc . ' UTC')));
    }

    private function schedule_locked_retry(): void
    {
        $this->schedule_at(time() + self::LOCKED_RETRY_DELAY_SECONDS);
    }

    private function has_undelivered(): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM %i WHERE status IN ('pending', 'delivering') LIMIT 1",
            $this->table_name()
        )) !== null;
    }

    private function mysql_datetime(string $rfc3339): string
    {
        $timestamp = strtotime($rfc3339);

        if ($timestamp === false) {
            throw new \UnexpectedValueException('WordPress event timestamp is invalid.');
        }

        return gmdate('Y-m-d H:i:s', $timestamp);
    }

    private function table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'maildroppa_event_deliveries';
    }
}
