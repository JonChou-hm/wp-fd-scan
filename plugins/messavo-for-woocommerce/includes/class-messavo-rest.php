<?php

defined('ABSPATH') || exit;

final class Messavo_WC_REST {
    private const NS = 'messavo/v1';
    /** @var WeakMap<WP_REST_Request,array<string,mixed>>|null */
    private static ?WeakMap $authenticated_devices = null;

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes(): void {
        register_rest_route(self::NS, '/meta', ['methods' => 'GET', 'callback' => [self::class, 'meta'], 'permission_callback' => '__return_true']);
        register_rest_route(self::NS, '/pairing/inspect', ['methods' => 'POST', 'callback' => [self::class, 'inspect'], 'permission_callback' => '__return_true']);
        register_rest_route(self::NS, '/pairing/confirm', ['methods' => 'POST', 'callback' => [self::class, 'confirm'], 'permission_callback' => '__return_true']);

        foreach ([
            ['/device/status', 'PUT', 'status'],
            ['/device/subscriptions', 'PUT', 'subscriptions'],
            ['/device/jobs/claim', 'POST', 'claim'],
            ['/device/sync', 'POST', 'sync'],
            ['/device/consent', 'PUT', 'consent'],
            ['/device/consent', 'DELETE', 'withdraw_consent'],
            ['/device/connection', 'DELETE', 'disconnect'],
        ] as [$route, $method, $callback]) {
            register_rest_route(self::NS, $route, [
                'methods' => $method,
                'callback' => [self::class, $callback],
                'permission_callback' => [self::class, 'device_permission'],
            ]);
        }
        register_rest_route(self::NS, '/device/jobs/(?P<id>[0-9a-f-]{36})/result', [
            'methods' => 'POST',
            'callback' => [self::class, 'result'],
            'permission_callback' => [self::class, 'device_permission'],
        ]);
    }

    public static function meta(): WP_REST_Response {
        $connection = self::connection_descriptor();
        return new WP_REST_Response([
            'name' => 'Messavo WordPress',
            'version' => MESSAVO_WC_VERSION,
            'protocolVersion' => 1,
            'storeId' => Messavo_WC_Store::store_id(),
            'storeName' => get_bloginfo('name'),
            'capabilities' => [
                'multiplePhones' => true,
                'dataScopes' => ['store_activity'],
                'polling' => true,
                'push' => false,
                'inboxReadReply' => false,
                'mms' => false,
                'pollIntervalSeconds' => 900,
            ],
            'connection' => $connection,
        ]);
    }

    public static function inspect(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $token = sanitize_text_field((string) $request->get_param('token'));
        $pairing = Messavo_WC_Store::pairing($token);
        if (!$pairing) {
            return new WP_Error('invalid_pairing_code', __('The pairing code is invalid or expired.', 'messavo-for-woocommerce'), ['status' => 404]);
        }
        return new WP_REST_Response([
            'challengeId' => $pairing['challenge_id'],
            'storeId' => Messavo_WC_Store::store_id(),
            'storeName' => get_bloginfo('name'),
            'expiresAt' => mysql_to_rfc3339($pairing['expires_at']),
            'requestedDataScope' => 'store_activity',
            'capabilities' => ['store_activity'],
            'connection' => self::connection_descriptor(),
            'requestedPermissions' => ['sms.send'],
            'supportedPermissions' => ['sms.send'],
        ]);
    }

    public static function confirm(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $token = sanitize_text_field((string) $request->get_param('token'));
        $challenge = sanitize_text_field((string) $request->get_param('challengeId'));
        $public_id = sanitize_text_field((string) $request->get_param('publicId'));
        $name = sanitize_text_field((string) $request->get_param('name'));
        $scope = sanitize_key((string) ($request->get_param('dataScope') ?: 'store_activity'));
        $permissions = $request->get_param('permissions');
        if ($permissions !== null && !is_array($permissions)) {
            return new WP_Error('invalid_permissions', __('Permissions must be a list.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        if (is_array($permissions)) {
            $invalid = array_diff(array_map('strval', $permissions), ['sms.send']);
            if ($invalid) return self::inbox_not_supported();
        }
        $inbox_since_ms = $request->get_param('inboxSinceMs');
        if ($scope === 'full_inbox') return self::inbox_not_supported();
        if (!wp_is_uuid($challenge) || !wp_is_uuid($public_id) || $name === '' || mb_strlen($name) > 191) {
            return new WP_Error('invalid_pairing_request', __('The phone details are incomplete.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        $pairing = Messavo_WC_Store::pairing($token, $challenge);
        if (!$pairing) {
            return new WP_Error('invalid_pairing_code', __('The pairing code is invalid or expired.', 'messavo-for-woocommerce'), ['status' => 404]);
        }
        $confirmed = Messavo_WC_Store::confirm_pairing($pairing, $public_id, $name, $scope,
            is_array($permissions) ? $permissions : null, $inbox_since_ms === null ? null : (int) $inbox_since_ms);
        if (is_wp_error($confirmed)) return $confirmed;
        $confirmed['serviceId'] = Messavo_WC_Store::store_id();
        $confirmed['serviceName'] = get_bloginfo('name');
        $confirmed['connection'] = self::connection_descriptor();
        return new WP_REST_Response($confirmed, 201);
    }

    public static function device_permission(WP_REST_Request $request): bool|WP_Error {
        $device = Messavo_WC_Store::authenticate((string) $request->get_header('authorization'));
        if (is_wp_error($device)) return $device;
        self::$authenticated_devices ??= new WeakMap();
        self::$authenticated_devices[$request] = $device;
        return true;
    }

    private static function device(WP_REST_Request $request): array {
        if (self::$authenticated_devices === null || !isset(self::$authenticated_devices[$request])) {
            throw new LogicException('Authenticated phone context is unavailable.');
        }
        return self::$authenticated_devices[$request];
    }

    public static function status(WP_REST_Request $request): WP_REST_Response|WP_Error {
        global $wpdb;
        $device = self::device($request);
        $t = Messavo_WC_Store::tables();
        $relay = rest_sanitize_boolean($request->get_param('relayCapable'));
        $previous = $wpdb->suppress_errors(true);
        try {
            $updated = $wpdb->update($t['devices'], [
                'relay_capable' => $relay ? 1 : 0,
                'relay_issue' => sanitize_key((string) $request->get_param('relayIssue')) ?: null,
                'automation_plan' => in_array($request->get_param('automationPlan'), ['offer', 'free', 'pro'], true) ? $request->get_param('automationPlan') : null,
                'battery_level' => is_numeric($request->get_param('batteryLevel')) ? max(0, min(100, (int) $request->get_param('batteryLevel'))) : null,
                'charging' => rest_sanitize_boolean($request->get_param('charging')) ? 1 : 0,
                'last_seen_at' => current_time('mysql', true),
            ], ['id' => $device['id']]);
        } finally {
            $wpdb->suppress_errors($previous);
        }
        if ($updated === false) {
            return new WP_Error('device_status_write_failed', __('Phone status could not be stored.', 'messavo-for-woocommerce'), ['status' => 500]);
        }
        return new WP_REST_Response(['status' => 'connected', 'serverTime' => gmdate(DATE_RFC3339), 'retryAfterSeconds' => 900]);
    }

    public static function subscriptions(WP_REST_Request $request): WP_REST_Response|WP_Error {
        global $wpdb;
        $device = self::device($request);
        $t = Messavo_WC_Store::tables();
        $input = $request->get_json_params();
        if (!is_array($input) || !isset($input['subscriptions']) || !is_array($input['subscriptions'])) {
            return new WP_Error('invalid_subscription_metadata', __('Phone subscription metadata is invalid.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        $subscriptions = [];
        foreach (array_slice($input['subscriptions'], 0, 8) as $candidate) {
            if (!is_array($candidate)
                || !isset($candidate['id'], $candidate['slotIndex'], $candidate['identityFingerprint'])
                || !is_numeric($candidate['id'])
                || !is_numeric($candidate['slotIndex'])
                || (int) $candidate['id'] < 0
                || (int) $candidate['slotIndex'] < 0
                || !preg_match('/^[a-f0-9]{64}$/i', (string) $candidate['identityFingerprint'])) {
                return new WP_Error('invalid_subscription_metadata', __('Phone subscription metadata is invalid.', 'messavo-for-woocommerce'), ['status' => 400]);
            }
            $subscriptions[] = [
                'id' => (int) $candidate['id'],
                'slotIndex' => (int) $candidate['slotIndex'],
                'displayName' => mb_substr(sanitize_text_field((string) ($candidate['displayName'] ?? '')), 0, 120),
                'carrierName' => mb_substr(sanitize_text_field((string) ($candidate['carrierName'] ?? '')), 0, 120),
                'identityFingerprint' => strtolower((string) $candidate['identityFingerprint']),
            ];
        }
        $default_id = $input['defaultSubscriptionId'] ?? null;
        if ($default_id !== null && (!is_numeric($default_id) || (int) $default_id < 0)) {
            return new WP_Error('invalid_subscription_metadata', __('Phone subscription metadata is invalid.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        $inventory_fingerprint = strtolower(sanitize_text_field((string) ($input['inventoryFingerprint'] ?? '')));
        if ($inventory_fingerprint !== '' && !preg_match('/^[a-f0-9]{64}$/', $inventory_fingerprint)) {
            return new WP_Error('invalid_subscription_metadata', __('Phone subscription metadata is invalid.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        $changed_at = $input['inventoryChangedAt'] ?? null;
        if ($changed_at !== null && (!is_numeric($changed_at) || (int) $changed_at < 0)) {
            return new WP_Error('invalid_subscription_metadata', __('Phone subscription metadata is invalid.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        $payload = [
            'subscriptions' => $subscriptions,
            'defaultSubscriptionId' => $default_id === null ? null : (int) $default_id,
            'inventoryFingerprint' => $inventory_fingerprint,
            'inventoryChanged' => rest_sanitize_boolean($input['inventoryChanged'] ?? false),
            'inventoryChangedAt' => $changed_at === null ? null : (int) $changed_at,
        ];
        $encoded = wp_json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($encoded === false || strlen($encoded) > 65535) {
            return new WP_Error('invalid_subscription_metadata', __('Phone subscription metadata is invalid.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        $previous = $wpdb->suppress_errors(true);
        try {
            $updated = $wpdb->update($t['devices'], [
                'subscriptions' => $encoded,
                'last_seen_at' => current_time('mysql', true),
            ], ['id' => $device['id']]);
        } finally {
            $wpdb->suppress_errors($previous);
        }
        if ($updated === false) {
            return new WP_Error('subscription_metadata_write_failed', __('Phone subscription metadata could not be stored.', 'messavo-for-woocommerce'), ['status' => 500]);
        }
        return new WP_REST_Response(['stored' => true]);
    }

    public static function claim(WP_REST_Request $request): WP_REST_Response|WP_Error {
        global $wpdb;
        $device = self::device($request);
        $claim = sanitize_text_field((string) ($request->get_param('claimRequestId') ?: wp_generate_uuid4()));
        if (!wp_is_uuid($claim)) {
            return new WP_Error('invalid_claim_request', __('A UUID claim request ID is required.', 'messavo-for-woocommerce'), ['status' => 400]);
        }
        $t = Messavo_WC_Store::tables();
        $wpdb->update($t['devices'], ['last_seen_at' => current_time('mysql', true)], ['id' => $device['id']]);
        $jobs = Messavo_WC_Store::claim_jobs($device, $claim, max(1, min(20, (int) ($request->get_param('limit') ?: 10))));
        if (is_wp_error($jobs)) return $jobs;
        $result = array_map(static fn(array $job): array => [
            'id' => $job['id'],
            'message_id' => $job['message_id'],
            'recipient' => $job['recipient'],
            'body' => $job['body'],
            'subscription_id' => $job['subscription_id'] === null ? null : (int) $job['subscription_id'],
            'subscription_fingerprint' => $job['subscription_fingerprint'],
            'scheduled_at' => mysql_to_rfc3339($job['scheduled_at']),
            'attempts' => (int) $job['attempts'],
            'lease_until' => mysql_to_rfc3339($job['lease_until']),
        ], $jobs);
        return new WP_REST_Response(['jobs' => $result, 'serverTime' => gmdate(DATE_RFC3339), 'retryAfterSeconds' => 900]);
    }

    public static function result(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $device = self::device($request);
        $state = sanitize_key((string) $request->get_param('state'));
        $attempt = max(1, (int) $request->get_param('attempt'));
        $error = sanitize_key((string) $request->get_param('errorCode')) ?: null;
        if (!Messavo_WC_Store::record_result($device, (string) $request['id'], $state, $attempt, $error)) {
            return new WP_Error('claim_not_found', __('No matching message claim was found.', 'messavo-for-woocommerce'), ['status' => 404]);
        }
        return new WP_REST_Response(null, 204);
    }

    public static function sync(WP_REST_Request $request): WP_REST_Response|WP_Error {
        return self::inbox_not_supported();
    }

    public static function consent(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $permissions = $request->get_param('permissions');
        $scope = sanitize_key((string) $request->get_param('dataScope'));
        if ($scope === 'full_inbox') return self::inbox_not_supported();
        if ($permissions !== null) {
            if (!is_array($permissions)) return new WP_Error('invalid_permissions', __('Permissions must be a list.', 'messavo-for-woocommerce'), ['status' => 400]);
            $permissions = array_values(array_map('strval', $permissions));
            if (array_diff($permissions, ['sms.send'])) return self::inbox_not_supported();
            $permissions = array_values(array_intersect(['sms.send'], array_unique($permissions)));
            try {
                Messavo_WC_Store::set_permissions(self::device($request), $permissions);
            } catch (Throwable $error) {
                return new WP_Error('consent_update_failed', __('The sharing preference could not be saved.', 'messavo-for-woocommerce'), ['status' => 500]);
            }
            return new WP_REST_Response([
                'permissions' => $permissions,
                'inboxSinceMs' => null,
                'dataScope' => 'store_activity',
            ]);
        }
        if ($scope !== 'store_activity') return new WP_Error('invalid_data_scope', __('Choose store activity.', 'messavo-for-woocommerce'), ['status' => 400]);
        try {
            Messavo_WC_Store::set_scope(self::device($request), $scope);
        } catch (Throwable $error) {
            return new WP_Error('consent_update_failed', __('The sharing preference could not be saved.', 'messavo-for-woocommerce'), ['status' => 500]);
        }
        return new WP_REST_Response(['dataScope' => $scope]);
    }

    public static function withdraw_consent(WP_REST_Request $request): WP_REST_Response {
        try {
            Messavo_WC_Store::set_permissions(self::device($request), ['sms.send']);
        } catch (Throwable $error) {
            return new WP_REST_Response(['error' => 'consent_update_failed'], 500);
        }
        return new WP_REST_Response(['dataScope' => 'store_activity', 'permissions' => ['sms.send'], 'inboxDeleted' => true]);
    }

    private static function connection_descriptor(): array {
        return [
            'protocol' => 'messavo-direct',
            'protocolVersion' => 1,
            'serviceId' => Messavo_WC_Store::store_id(),
            'serviceName' => get_bloginfo('name'),
            'platform' => ['id' => 'woocommerce', 'name' => 'WooCommerce'],
            'capabilities' => ['sms.send'],
            'requestedPermissions' => ['sms.send'],
            'supportedPermissions' => ['sms.send'],
        ];
    }

    private static function inbox_not_supported(): WP_Error {
        return new WP_Error('inbox_not_supported', __('This connection supports sending SMS only.', 'messavo-for-woocommerce'), ['status' => 410]);
    }

    public static function disconnect(WP_REST_Request $request): WP_REST_Response {
        global $wpdb;
        $device = self::device($request);
        $t = Messavo_WC_Store::tables();
        $wpdb->update($t['devices'], ['status' => 'draining', 'relay_capable' => 0], ['id' => $device['id']]);
        Messavo_WC_Store::log('device.disconnect', 'draining', 'Phone stopped accepting new work and will retain pending results.', ['deviceId' => $device['id']]);
        return new WP_REST_Response(['status' => 'draining']);
    }
}
