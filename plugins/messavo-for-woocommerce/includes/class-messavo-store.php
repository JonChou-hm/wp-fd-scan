<?php

defined('ABSPATH') || exit;

final class Messavo_WC_Store {
    private const OPTION_SETTINGS = 'messavo_wc_settings';
    private const OPTION_STORE_ID = 'messavo_wc_store_id';
    private const DB_VERSION = '4';
    private const PERMISSIONS = ['sms.send'];

    public static function boot(): void {
        if (get_option('messavo_wc_db_version') !== self::DB_VERSION) {
            self::install();
        }
        add_action('messavo_wc_maintenance', [self::class, 'maintenance']);
        if (function_exists('as_has_scheduled_action') && function_exists('as_schedule_recurring_action')) {
            if (!as_has_scheduled_action('messavo_wc_maintenance', [], 'messavo')) {
                as_schedule_recurring_action(time() + 300, HOUR_IN_SECONDS, 'messavo_wc_maintenance', [], 'messavo', true);
            }
        } elseif (!wp_next_scheduled('messavo_wc_maintenance')) {
            wp_schedule_event(time() + 300, 'hourly', 'messavo_wc_maintenance');
        }
    }

    public static function tables(): array {
        global $wpdb;
        return [
            'devices' => $wpdb->prefix . 'messavo_devices',
            'pairings' => $wpdb->prefix . 'messavo_pairings',
            'jobs' => $wpdb->prefix . 'messavo_jobs',
            'inbox' => $wpdb->prefix . 'messavo_inbox',
            'logs' => $wpdb->prefix . 'messavo_logs',
        ];
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::tables();
        $c = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$t['devices']} (
            id char(36) NOT NULL,
            public_id varchar(191) NOT NULL,
            name varchar(191) NOT NULL,
            token_hash char(64) NOT NULL,
            data_scope varchar(24) NOT NULL DEFAULT 'store_activity',
            priority int unsigned NOT NULL DEFAULT 100,
            status varchar(20) NOT NULL DEFAULT 'active',
            relay_capable tinyint(1) NOT NULL DEFAULT 0,
            relay_issue varchar(120) NULL,
            automation_plan varchar(16) NULL,
            battery_level int NULL,
            charging tinyint(1) NULL,
            subscriptions longtext NULL,
            permissions longtext NULL,
            permissions_granted_at datetime NULL,
            permissions_version int unsigned NOT NULL DEFAULT 1,
            inbox_since_ms bigint unsigned NULL,
            preferred_subscription_id bigint NULL,
            preferred_subscription_fingerprint varchar(191) NULL,
            last_seen_at datetime NULL,
            created_at datetime NOT NULL,
            revoked_at datetime NULL,
            PRIMARY KEY (id),
            UNIQUE KEY public_id (public_id),
            UNIQUE KEY token_hash (token_hash),
            KEY eligible (status, relay_capable, priority, last_seen_at)
        ) $c;");

        dbDelta("CREATE TABLE {$t['pairings']} (
            challenge_id char(36) NOT NULL,
            token_hash char(64) NOT NULL,
            expires_at datetime NOT NULL,
            used_at datetime NULL,
            created_by bigint unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (challenge_id),
            UNIQUE KEY token_hash (token_hash),
            KEY expires_at (expires_at)
        ) $c;");

        dbDelta("CREATE TABLE {$t['jobs']} (
            id char(36) NOT NULL,
            message_id char(36) NOT NULL,
            idempotency_key varchar(191) NOT NULL,
            event_key varchar(191) NOT NULL,
            recipient varchar(32) NOT NULL,
            body text NOT NULL,
            status varchar(24) NOT NULL DEFAULT 'ready',
            device_id char(36) NULL,
            subscription_id bigint NULL,
            subscription_fingerprint varchar(191) NULL,
            claim_request_id char(36) NULL,
            attempts int unsigned NOT NULL DEFAULT 0,
            lease_until datetime NULL,
            scheduled_at datetime NOT NULL,
            last_error varchar(191) NULL,
            context longtext NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY message_id (message_id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY claim_replay (device_id, claim_request_id, status),
            KEY available (status, scheduled_at, created_at)
        ) $c;");

        dbDelta("CREATE TABLE {$t['logs']} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            event_key varchar(191) NOT NULL,
            status varchar(32) NOT NULL,
            message text NOT NULL,
            context longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY created_at (created_at),
            KEY event_status (event_key, status)
        ) $c;");

        self::store_id();
        // WordPress connections are send-only. Preserve device identities and
        // queued work while revoking every former inbox grant and deleting only
        // this store's synchronized inbox copy.
        $wpdb->query('START TRANSACTION');
        try {
            $devices = $wpdb->get_results("SELECT id,permissions,data_scope,permissions_granted_at,created_at FROM {$t['devices']} FOR UPDATE", ARRAY_A);
            if (!is_array($devices)) throw new RuntimeException('device_permission_migration_failed');
            foreach ($devices as $device) {
                $permissions = self::permissions($device);
                $updated = $wpdb->update($t['devices'], [
                    'data_scope' => 'store_activity',
                    'permissions' => wp_json_encode($permissions, JSON_UNESCAPED_SLASHES),
                    'permissions_granted_at' => $device['permissions_granted_at'] ?: $device['created_at'],
                    'permissions_version' => 2,
                    'inbox_since_ms' => null,
                ], ['id' => $device['id']]);
                if ($updated === false) throw new RuntimeException('device_permission_migration_failed');
            }
            if (self::inbox_table_exists() && $wpdb->query("DELETE FROM {$t['inbox']}") === false) {
                throw new RuntimeException('inbox_purge_failed');
            }
            $wpdb->query('COMMIT');
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            return;
        }
        update_option('messavo_wc_db_version', self::DB_VERSION, false);
    }

    public static function store_id(): string {
        $id = (string) get_option(self::OPTION_STORE_ID, '');
        if (!wp_is_uuid($id)) {
            $id = wp_generate_uuid4();
            update_option(self::OPTION_STORE_ID, $id, false);
        }
        return $id;
    }

    public static function settings(): array {
        return wp_parse_args((array) get_option(self::OPTION_SETTINGS, []), [
            'automation_enabled' => false,
            'owner_numbers' => '',
            'fallback_after_minutes' => 45,
        ]);
    }

    public static function save_settings(array $settings): void {
        $current = self::settings();
        $allowed = array_intersect_key($settings, $current);
        if (isset($allowed['automation_enabled'])) {
            $allowed['automation_enabled'] = (bool) $allowed['automation_enabled'];
        }
        if (isset($allowed['fallback_after_minutes'])) {
            $allowed['fallback_after_minutes'] = max(15, min(1440, absint($allowed['fallback_after_minutes'])));
        }
        if (isset($allowed['owner_numbers'])) {
            $allowed['owner_numbers'] = sanitize_textarea_field((string) $allowed['owner_numbers']);
        }
        update_option(self::OPTION_SETTINGS, array_merge($current, $allowed), false);
    }

    public static function secret_hash(string $secret): string {
        return hash_hmac('sha256', $secret, wp_salt('auth'));
    }

    public static function new_secret(string $prefix = ''): string {
        return $prefix . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function create_pairing(): array|WP_Error {
        global $wpdb;
        $t = self::tables();
        $token = self::new_secret('mwp_');
        $challenge = wp_generate_uuid4();
        $expires = gmdate('Y-m-d H:i:s', time() + 600);
        $inserted = $wpdb->insert($t['pairings'], [
            'challenge_id' => $challenge,
            'token_hash' => self::secret_hash($token),
            'expires_at' => $expires,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql', true),
        ], ['%s', '%s', '%s', '%d', '%s']);
        if (!$inserted) {
            return new WP_Error('pairing_create_failed', __('The pairing code could not be created.', 'messavo-for-woocommerce'));
        }
        $api = untrailingslashit(rest_url('messavo/v1'));
        return [
            'challengeId' => $challenge,
            'token' => $token,
            'expiresAt' => mysql_to_rfc3339($expires),
            'pairingUrl' => $api . '/connect-phone#token=' . rawurlencode($token),
            'apiBaseUrl' => $api,
        ];
    }

    public static function pairing(string $token, ?string $challenge = null): ?array {
        global $wpdb;
        $t = self::tables();
        $hash = self::secret_hash($token);
        if ($challenge === null) {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM %i WHERE token_hash = %s AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
                $t['pairings'],
                $hash
            ), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM %i WHERE token_hash = %s AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() AND challenge_id = %s',
                $t['pairings'],
                $hash,
                $challenge
            ), ARRAY_A);
        }
        return $row ?: null;
    }

    public static function confirm_pairing(array $pairing, string $public_id, string $name, string $scope, ?array $permissions = null, ?int $inbox_since_ms = null): array|WP_Error {
        global $wpdb;
        $t = self::tables();
        $scope = 'store_activity';
        $permissions = $permissions === null ? self::PERMISSIONS : self::normalize_permissions($permissions);
        $inbox_since_ms = null;
        $device_id = wp_generate_uuid4();
        $secret = self::new_secret('mwd_');
        $now = current_time('mysql', true);
        $wpdb->query('START TRANSACTION');
        try {
            $locked = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$t['pairings']} WHERE challenge_id = %s AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE",
                $pairing['challenge_id']
            ), ARRAY_A);
            if (!$locked) {
                throw new RuntimeException('pairing_expired');
            }
            $priority = (int) $wpdb->get_var("SELECT COALESCE(MAX(priority), 0) + 100 FROM {$t['devices']}");
            $ok = $wpdb->insert($t['devices'], [
                'id' => $device_id,
                'public_id' => $public_id,
                'name' => $name,
                'token_hash' => self::secret_hash($secret),
                'data_scope' => $scope,
                'permissions' => wp_json_encode($permissions, JSON_UNESCAPED_SLASHES),
                'permissions_granted_at' => $now,
                'permissions_version' => 2,
                'inbox_since_ms' => $inbox_since_ms,
                'priority' => $priority,
                'status' => 'active',
                'relay_capable' => 0,
                'created_at' => $now,
            ]);
            if (!$ok) {
                throw new RuntimeException('device_already_connected');
            }
            $wpdb->update($t['pairings'], ['used_at' => $now], ['challenge_id' => $pairing['challenge_id']], ['%s'], ['%s']);
            $wpdb->query('COMMIT');
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            return new WP_Error($error->getMessage(), __('This pairing code cannot be used.', 'messavo-for-woocommerce'), ['status' => 409]);
        }
        self::log('device.connected', 'success', 'A phone connected to this store.', ['deviceId' => $device_id, 'dataScope' => $scope]);
        return [
            'storeId' => self::store_id(),
            'storeName' => get_bloginfo('name'),
            'deviceId' => $device_id,
            'deviceToken' => $secret,
            'dataScope' => $scope,
            'permissions' => $permissions,
            'inboxSinceMs' => $inbox_since_ms,
            'apiBaseUrl' => untrailingslashit(rest_url('messavo/v1')),
        ];
    }

    public static function authenticate(string $authorization): array|WP_Error {
        global $wpdb;
        $t = self::tables();
        if (!preg_match('/^Bearer\s+(mwd_[A-Za-z0-9_-]{32,})$/i', trim($authorization), $match)) {
            return new WP_Error('device_authentication_required', __('A valid phone token is required.', 'messavo-for-woocommerce'), ['status' => 401]);
        }
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$t['devices']} WHERE token_hash = %s AND status <> 'revoked'",
            self::secret_hash($match[1])
        ), ARRAY_A);
        return $row ?: new WP_Error('invalid_device_token', __('The phone token is invalid or revoked.', 'messavo-for-woocommerce'), ['status' => 401]);
    }

    /** @return list<string> */
    public static function permissions(array $device): array {
        $stored = $device['permissions'] ?? null;
        if ($stored === null) return self::PERMISSIONS;
        $decoded = json_decode((string) $stored, true);
        if (is_array($decoded)) return self::normalize_permissions($decoded);
        return [];
    }

    public static function has_permission(array $device, string $permission): bool {
        return in_array($permission, self::permissions($device), true);
    }

    /** Phone-authorized update. The administration UI may only remove grants. */
    public static function set_permissions(array $device, array $permissions, ?int $inbox_since_ms = null): ?int {
        return self::update_permissions($device, $permissions, $inbox_since_ms, false);
    }

    /** Administrator-side removal; additions require a request from the phone. */
    public static function restrict_permissions(array $device, array $permissions, ?int $inbox_since_ms = null): bool {
        try {
            self::update_permissions($device, $permissions, $inbox_since_ms, true);
            return true;
        } catch (Throwable $error) {
            return false;
        }
    }

    private static function update_permissions(array $device, array $permissions, ?int $inbox_since_ms, bool $only_restrict): ?int {
        global $wpdb;
        $t = self::tables();
        $permissions = self::normalize_permissions($permissions);
        $inbox_since_ms = null;
        $wpdb->query('START TRANSACTION');
        try {
            $current = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['devices']} WHERE id=%s FOR UPDATE", $device['id']), ARRAY_A);
            if (!$current || $current['status'] !== 'active') throw new RuntimeException('permission_update_failed');
            if ($only_restrict && array_diff($permissions, self::permissions($current))) throw new RuntimeException('permission_escalation');
            $values = [
                'permissions' => wp_json_encode($permissions, JSON_UNESCAPED_SLASHES),
                'permissions_granted_at' => current_time('mysql', true),
                'permissions_version' => 2,
                'inbox_since_ms' => $inbox_since_ms,
                'data_scope' => 'store_activity',
            ];
            if ($wpdb->update($t['devices'], $values, ['id' => $device['id']]) === false) throw new RuntimeException('permission_update_failed');
            if (self::inbox_table_exists()) {
                if ($wpdb->delete($t['inbox'], ['device_id' => $device['id']]) === false) throw new RuntimeException('inbox_delete_failed');
            }
            $wpdb->query('COMMIT');
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
        self::log('device.permissions', 'success', 'Phone access changed.', [
            'deviceId' => $device['id'], 'permissions' => $permissions, 'inboxSinceMs' => $inbox_since_ms,
        ]);
        return $inbox_since_ms;
    }

    public static function set_preferred_subscription(array $device, ?int $subscription_id, ?string $fingerprint): bool {
        global $wpdb;
        $fingerprint = $fingerprint === null ? null : strtolower(trim($fingerprint));
        if (($subscription_id === null) !== ($fingerprint === null)) return false;
        if ($subscription_id !== null && ($subscription_id < 0 || !preg_match('/^[a-f0-9]{64}$/', (string) $fingerprint))) return false;
        return $wpdb->update(self::tables()['devices'], [
            'preferred_subscription_id' => $subscription_id,
            'preferred_subscription_fingerprint' => $fingerprint,
        ], ['id' => $device['id']]) !== false;
    }

    /** @return list<array<string,mixed>> */
    public static function subscriptions(array $device): array {
        $decoded = json_decode((string) ($device['subscriptions'] ?? ''), true);
        return is_array($decoded['subscriptions'] ?? null) ? $decoded['subscriptions'] : [];
    }

    /** @param array<mixed> $permissions @return list<string> */
    private static function normalize_permissions(array $permissions): array {
        $permissions = array_values(array_unique(array_filter(array_map(
            static fn($permission): string => sanitize_text_field((string) $permission),
            $permissions
        ), static fn(string $permission): bool => in_array($permission, self::PERMISSIONS, true))));
        return array_values(array_intersect(self::PERMISSIONS, $permissions));
    }

    private static function inbox_table_exists(): bool {
        global $wpdb;
        $table = self::tables()['inbox'];
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    public static function enqueue(string $event_key, string $recipient, string $body, array $args = []): string|WP_Error {
        global $wpdb;
        $t = self::tables();
        $recipient = trim($recipient);
        $body = trim($body);
        if (!preg_match('/^\+[1-9][0-9]{6,14}$/', $recipient) || $body === '' || mb_strlen($body) > 5000) {
            return new WP_Error('invalid_message', __('A valid E.164 number and non-empty message are required.', 'messavo-for-woocommerce'));
        }
        $idempotency = sanitize_text_field((string) ($args['idempotency_key'] ?? 'manual:' . wp_generate_uuid4()));
        $existing = $wpdb->get_row($wpdb->prepare("SELECT id,event_key,recipient,body FROM {$t['jobs']} WHERE idempotency_key = %s", $idempotency), ARRAY_A);
        if ($existing) {
            if (hash_equals((string) $existing['event_key'], sanitize_key($event_key))
                && hash_equals((string) $existing['recipient'], $recipient)
                && hash_equals((string) $existing['body'], $body)) {
                return (string) $existing['id'];
            }
            return new WP_Error('idempotency_conflict', __('This notification key was already used for different content.', 'messavo-for-woocommerce'));
        }
        $id = wp_generate_uuid4();
        $message_id = wp_generate_uuid4();
        $now = current_time('mysql', true);
        $scheduled = isset($args['scheduled_at']) ? get_gmt_from_date((string) $args['scheduled_at']) : $now;
        $context = is_array($args['context'] ?? null) ? $args['context'] : [];
        foreach (['source_type', 'source_id', 'order_id', 'consent_verified'] as $key) {
            if (array_key_exists($key, $args)) $context[$key] = $args[$key];
        }
        $previous = $wpdb->suppress_errors(true);
        try {
            $inserted = $wpdb->insert($t['jobs'], [
                'id' => $id,
                'message_id' => $message_id,
                'idempotency_key' => $idempotency,
                'event_key' => sanitize_key($event_key),
                'recipient' => $recipient,
                'body' => $body,
                'status' => 'ready',
                'device_id' => isset($args['device_id']) && wp_is_uuid((string) $args['device_id']) ? (string) $args['device_id'] : null,
                'scheduled_at' => $scheduled,
                'context' => wp_json_encode($context, JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } finally {
            $wpdb->suppress_errors($previous);
        }
        if (!$inserted) {
            // Resolve the only expected concurrent failure: another request won
            // the same idempotency key. Never accept changed immutable content.
            $winner = $wpdb->get_row($wpdb->prepare("SELECT id,event_key,recipient,body FROM {$t['jobs']} WHERE idempotency_key=%s", $idempotency), ARRAY_A);
            if ($winner) {
                if (hash_equals((string) $winner['event_key'], sanitize_key($event_key))
                    && hash_equals((string) $winner['recipient'], $recipient)
                    && hash_equals((string) $winner['body'], $body)) {
                    return (string) $winner['id'];
                }
                return new WP_Error('idempotency_conflict', __('This notification key was already used for different content.', 'messavo-for-woocommerce'));
            }
            return new WP_Error('queue_failed', __('The message could not be queued.', 'messavo-for-woocommerce'));
        }
        self::log($event_key, 'queued', 'SMS queued.', ['jobId' => $id]);
        return $id;
    }

    /** Create an explicit resend without discarding the original safety context. */
    public static function resend_job(string $job_id, ?string $request_id = null): string|WP_Error {
        global $wpdb;
        $t = self::tables();
        $request_id ??= wp_generate_uuid4();
        if (!wp_is_uuid($request_id)) return new WP_Error('invalid_resend_request', __('A valid resend request ID is required.', 'messavo-for-woocommerce'));
        $job = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$t['jobs']} WHERE id=%s AND status IN ('failed','outcome_unknown')",
            $job_id
        ), ARRAY_A);
        if (!$job) return new WP_Error('resend_not_allowed', __('Only failed or outcome-unknown messages can be sent again.', 'messavo-for-woocommerce'));
        $allowed = apply_filters('messavo_wc_job_claim_allowed', true, $job);
        if ($allowed !== true) {
            return is_wp_error($allowed) ? $allowed : new WP_Error('resend_validation_failed', __('Consent, suppression, or link validity no longer allows this message.', 'messavo-for-woocommerce'));
        }
        $context = json_decode((string) ($job['context'] ?? ''), true);
        if (!is_array($context)) $context = [];
        $context['originalJobId'] = $job_id;
        $context['explicitResend'] = true;
        return self::enqueue((string) $job['event_key'], (string) $job['recipient'], (string) $job['body'], [
            'idempotency_key' => 'resend:' . $job_id . ':' . $request_id,
            'context' => $context,
            'device_id' => !empty($job['device_id']) ? (string) $job['device_id'] : null,
        ]);
    }

    public static function log(string $event, string $status, string $message, array $context = []): void {
        global $wpdb;
        $t = self::tables();
        foreach (['token', 'deviceToken', 'resetKey', 'password'] as $sensitive) {
            unset($context[$sensitive]);
        }
        $wpdb->insert($t['logs'], [
            'event_key' => sanitize_key($event),
            'status' => sanitize_key($status),
            'message' => sanitize_text_field($message),
            'context' => wp_json_encode($context, JSON_UNESCAPED_SLASHES),
            'created_at' => current_time('mysql', true),
        ]);
    }

    public static function eligible_device(string $requesting_device_id): bool {
        global $wpdb;
        $t = self::tables();
        $minutes = (int) self::settings()['fallback_after_minutes'];
        $recent = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$t['devices']}
             WHERE status = 'active' AND relay_capable = 1
               AND last_seen_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d MINUTE)
             ORDER BY priority ASC, created_at ASC",
            $minutes
        ), ARRAY_A);
        $preferred = current(array_filter($recent, static fn(array $candidate): bool =>
            self::has_permission($candidate, 'sms.send') && !is_wp_error(self::preferred_subscription($candidate))));
        if ($preferred) {
            return hash_equals((string) $preferred['id'], $requesting_device_id);
        }
        $fallbacks = $wpdb->get_results("SELECT * FROM {$t['devices']} WHERE status = 'active' AND relay_capable = 1 ORDER BY priority ASC, created_at ASC", ARRAY_A);
        $fallback = current(array_filter($fallbacks, static fn(array $candidate): bool =>
            self::has_permission($candidate, 'sms.send') && !is_wp_error(self::preferred_subscription($candidate))));
        return $fallback && hash_equals((string) $fallback['id'], $requesting_device_id);
    }

    public static function claim_jobs(array $device, string $claim_request_id, int $limit): array|WP_Error {
        global $wpdb;
        $t = self::tables();
        if ($device['status'] !== 'active') {
            return new WP_Error('device_draining', __('This phone is disconnecting.', 'messavo-for-woocommerce'), ['status' => 409]);
        }
        $wpdb->query('START TRANSACTION');
        try {
            $locked_device = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$t['devices']} WHERE id=%s FOR UPDATE",
                $device['id']
            ), ARRAY_A);
            if (!$locked_device || $locked_device['status'] !== 'active' || !(bool) $locked_device['relay_capable']) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('device_not_eligible', __('This phone is not currently able to send SMS.', 'messavo-for-woocommerce'), ['status' => 409]);
            }
            $device = $locked_device;
            if (!self::has_permission($device, 'sms.send')) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('send_permission_required', __('This phone has not approved sending SMS for this store.', 'messavo-for-woocommerce'), ['status' => 403]);
            }
            $wpdb->query(
                "UPDATE {$t['jobs']} SET status='outcome_unknown', lease_until=NULL, last_error='delivery_outcome_unknown', updated_at=UTC_TIMESTAMP()
                 WHERE status='leased' AND lease_until < UTC_TIMESTAMP()"
            );
            $replay = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t['jobs']} WHERE device_id=%s AND claim_request_id=%s AND status='leased' AND lease_until > UTC_TIMESTAMP() ORDER BY created_at ASC",
                $device['id'], $claim_request_id
            ), ARRAY_A);
            if ($replay) {
                $wpdb->query('COMMIT');
                return $replay;
            }
            $preferred_subscription = self::preferred_subscription($device);
            if (is_wp_error($preferred_subscription)) {
                $wpdb->query('ROLLBACK');
                return $preferred_subscription;
            }
            $assigned = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$t['jobs']} WHERE status='ready' AND scheduled_at <= UTC_TIMESTAMP() AND device_id=%s",
                $device['id']
            ));
            if (!$assigned && !self::eligible_device($device['id'])) {
                $wpdb->query('COMMIT');
                return [];
            }
            if ($assigned) {
                $candidates = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$t['jobs']} WHERE status='ready' AND scheduled_at <= UTC_TIMESTAMP() AND device_id=%s ORDER BY created_at ASC LIMIT %d FOR UPDATE",
                    $device['id'], max(1, min(20, $limit))
                ), ARRAY_A);
            } else {
                $candidates = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$t['jobs']} WHERE status='ready' AND scheduled_at <= UTC_TIMESTAMP() AND device_id IS NULL ORDER BY created_at ASC LIMIT %d FOR UPDATE",
                    max(1, min(20, $limit))
                ), ARRAY_A);
            }
            if (!$candidates) {
                $wpdb->query('COMMIT');
                return [];
            }
            $ids = [];
            foreach ($candidates as $candidate) {
                $allowed = apply_filters('messavo_wc_job_claim_allowed', true, $candidate);
                if ($allowed === true) {
                    $ids[] = $candidate['id'];
                    continue;
                }
                $reason = is_wp_error($allowed) ? sanitize_key($allowed->get_error_code()) : 'recipient_suppressed_or_consent_withdrawn';
                $wpdb->update($t['jobs'], [
                    'status' => 'canceled',
                    'last_error' => $reason,
                    'updated_at' => current_time('mysql', true),
                ], ['id' => $candidate['id']]);
                self::log($candidate['event_key'], 'canceled', 'SMS canceled before phone claim.', ['jobId' => $candidate['id'], 'reason' => $reason]);
            }
            if (!$ids) {
                $wpdb->query('COMMIT');
                return [];
            }
            $lease = gmdate('Y-m-d H:i:s', time() + 120);
            foreach ($ids as $id) {
                if ($preferred_subscription['id'] === null) {
                    $wpdb->query($wpdb->prepare(
                        "UPDATE {$t['jobs']} SET status='leased', device_id=%s, claim_request_id=%s, attempts=attempts+1, lease_until=%s, updated_at=UTC_TIMESTAMP() WHERE id=%s AND status='ready' AND (device_id IS NULL OR device_id=%s)",
                        $device['id'], $claim_request_id, $lease, $id, $device['id']
                    ));
                } else {
                    $wpdb->query($wpdb->prepare(
                        "UPDATE {$t['jobs']} SET status='leased', device_id=%s, subscription_id=COALESCE(subscription_id,%d), subscription_fingerprint=COALESCE(subscription_fingerprint,%s), claim_request_id=%s, attempts=attempts+1, lease_until=%s, updated_at=UTC_TIMESTAMP() WHERE id=%s AND status='ready' AND (device_id IS NULL OR device_id=%s)",
                        $device['id'], $preferred_subscription['id'], $preferred_subscription['fingerprint'], $claim_request_id, $lease, $id, $device['id']
                    ));
                }
            }
            $placeholders = implode(',', array_fill(0, count($ids), '%s'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t['jobs']} WHERE id IN ($placeholders) AND status='leased' AND device_id=%s AND claim_request_id=%s ORDER BY created_at ASC",
                ...array_merge($ids, [$device['id'], $claim_request_id])
            ), ARRAY_A);
            $wpdb->query('COMMIT');
            return $rows;
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            self::log('jobs.claim', 'error', 'Phone claim failed.', ['error' => get_class($error)]);
            return new WP_Error('claim_failed', __('Messages could not be claimed.', 'messavo-for-woocommerce'), ['status' => 500]);
        }
    }

    /** @return array{id:?int,fingerprint:?string}|WP_Error */
    private static function preferred_subscription(array $device): array|WP_Error {
        $preferred_id = $device['preferred_subscription_id'] ?? null;
        $preferred_fingerprint = $device['preferred_subscription_fingerprint'] ?? null;
        if ($preferred_id === null || $preferred_fingerprint === null || $preferred_fingerprint === '') {
            return ['id' => null, 'fingerprint' => null];
        }
        foreach (self::subscriptions($device) as $subscription) {
            if ((int) ($subscription['id'] ?? -1) === (int) $preferred_id
                && hash_equals((string) $preferred_fingerprint, strtolower((string) ($subscription['identityFingerprint'] ?? '')))) {
                return ['id' => (int) $preferred_id, 'fingerprint' => (string) $preferred_fingerprint];
            }
        }
        return new WP_Error('preferred_sim_unavailable', __('The selected SIM is no longer available on this phone.', 'messavo-for-woocommerce'), ['status' => 409]);
    }

    public static function record_result(array $device, string $job_id, string $state, int $attempt, ?string $error): bool {
        global $wpdb;
        $t = self::tables();
        $job = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['jobs']} WHERE id=%s AND device_id=%s", $job_id, $device['id']), ARRAY_A);
        if (!$job || (int) $job['attempts'] !== $attempt) {
            return false;
        }
        $allowed = ['sent', 'delivered', 'failed'];
        if (!in_array($state, $allowed, true)) {
            return false;
        }
        $current = $job['status'];
        $valid = $current === 'leased'
            || ($current === 'sent' && in_array($state, ['sent', 'delivered'], true))
            || ($current === 'outcome_unknown');
        if (!$valid && $current !== $state && !($current === 'delivered' && $state === 'sent')) {
            return false;
        }
        if ($current !== 'delivered' && !($current === 'sent' && $state === 'failed')) {
            $wpdb->update($t['jobs'], [
                'status' => $state,
                'lease_until' => null,
                'last_error' => $error ? sanitize_key($error) : null,
                'updated_at' => current_time('mysql', true),
            ], ['id' => $job_id], ['%s', '%s', '%s', '%s'], ['%s']);
        }
        self::log('message.' . $state, $state, 'Phone reported an SMS result.', ['jobId' => $job_id, 'deviceId' => $device['id']]);
        return true;
    }

    public static function sync_inbox(array $device, array $messages): WP_Error {
        return new WP_Error('inbox_not_supported', __('This connection supports sending SMS only.', 'messavo-for-woocommerce'), ['status' => 410]);
    }

    public static function set_scope(array $device, string $scope): void {
        if ($scope !== 'store_activity') throw new InvalidArgumentException('inbox_not_supported');
        self::set_permissions($device, ['sms.send']);
    }

    public static function maintenance(): void {
        global $wpdb;
        $t = self::tables();
        $wpdb->query("DELETE FROM {$t['pairings']} WHERE used_at IS NOT NULL OR expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)");
        $wpdb->query("UPDATE {$t['jobs']} SET status='outcome_unknown', lease_until=NULL, last_error='delivery_outcome_unknown', updated_at=UTC_TIMESTAMP() WHERE status='leased' AND lease_until < UTC_TIMESTAMP()");
        $wpdb->query("UPDATE {$t['devices']} d SET d.status='revoked', d.revoked_at=UTC_TIMESTAMP(), d.token_hash=SHA2(CONCAT(UUID(), RAND()), 256) WHERE d.status='draining' AND d.last_seen_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY) AND NOT EXISTS (SELECT 1 FROM {$t['jobs']} j WHERE j.device_id=d.id AND j.status='leased')");
    }
}
