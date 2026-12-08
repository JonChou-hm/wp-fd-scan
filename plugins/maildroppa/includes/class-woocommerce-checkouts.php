<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are displayed only by escaped wp_die output or server-side diagnostics.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Plugin-owned checkout storage needs atomic serialization and uncached reads.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers contain only the trusted WordPress prefix.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Restore tokens use the specified base64url encoding.

/** Classic checkout and Store API share the same durable, recipient-bound checkout. */
final class WooCommerce_Checkouts
{
    public const CRON_HOOK = 'maildroppa_woocommerce_checkout_delivery';
    private const SCHEMA_KEY = 'maildroppa_woocommerce_checkout_schema';
    private const SESSION_ID = 'maildroppa_checkout_id';
    private const SESSION_EMAIL = 'maildroppa_checkout_email';
    private const CONTENT_LIFETIME_SECONDS = 30 * DAY_IN_SECONDS;
    private const DELIVERY_LIFETIME_SECONDS = DAY_IN_SECONDS;
    private const CHANGE_INTERVAL_SECONDS = 30;
    private const MAX_ATTEMPTS = 8;
    private const LOCK_WAIT_SECONDS = 5;
    private const TOKEN_BYTES = 32;
    private const RETURN_PAGE_PRIORITY = 1;
    private WooCommerce_Connection $connection;
    private bool $restoring = false;

    public function __construct(WooCommerce_Connection $connection)
    {
        $this->connection = $connection;
    }

    public static function storage_installed(): bool
    {
        return get_option(self::SCHEMA_KEY) === '1';
    }

    public static function install(): void
    {
        if (self::storage_installed()) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
        $collation = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            checkout_id char(36) NOT NULL,
            credential_id char(36) NOT NULL,
            recipient_email varchar(320) NOT NULL,
            restore_hash char(64) NOT NULL,
            expires_at_epoch_seconds bigint(20) unsigned NOT NULL,
            state_json longtext NOT NULL,
            PRIMARY KEY  (checkout_id),
            KEY restore_hash (restore_hash),
            KEY recipient_email (recipient_email(191)),
            KEY expires_at_epoch_seconds (expires_at_epoch_seconds)
        ) {$collation};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_STORAGE_UNAVAILABLE');
        }
        update_option(self::SCHEMA_KEY, '1', false);
    }

    /** Activation restores only this feature's existing, bounded delivery work. */
    public static function resume_pending(): void
    {
        self::install();
        global $wpdb;
        $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
        $rows = $wpdb->get_results($wpdb->prepare('SELECT checkout_id, state_json FROM %i WHERE expires_at_epoch_seconds > %d', $table, time()), ARRAY_A);
        foreach ($rows as $row) {
            $state = json_decode($row['state_json'], true, 512, JSON_THROW_ON_ERROR);
            if ($state['accessRevoked'] || $state['lastDeliveredRevision'] >= $state['revision']) {
                continue;
            }
            $pending = $state['pending'];
            if ($pending !== null && ($pending['attempts'] >= self::MAX_ATTEMPTS || time() - $pending['createdAt'] >= self::DELIVERY_LIFETIME_SECONDS)) {
                continue;
            }
            if (! wp_next_scheduled(self::CRON_HOOK, [$row['checkout_id']])) {
                wp_schedule_single_event(max(time() + 1, $pending === null ? time() + 1 : $pending['nextAttemptAt']), self::CRON_HOOK, [$row['checkout_id']]);
            }
        }
    }

    /** Current checkout work, independent of the connection's successful status ping. */
    public function delivery_status(): array
    {
        $status = ['pendingCount' => 0, 'unscheduledCount' => 0, 'nextRunAt' => 0, 'lastDeliveryAt' => 0];
        if (get_option(WooCommerce_Connection::OPTION_KEY, []) === []) {
            return $status;
        }
        global $wpdb;
        $rows = $wpdb->get_col($wpdb->prepare(
            'SELECT state_json FROM %i WHERE credential_id = %s AND expires_at_epoch_seconds > %d',
            $wpdb->prefix . 'maildroppa_woocommerce_checkouts', $this->connection->credential_id(), time()
        ));
        foreach ($rows as $json) {
            $state = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if ($state['accessRevoked'] || ! is_email($state['email'])) {
                continue;
            }
            $status['lastDeliveryAt'] = max($status['lastDeliveryAt'], $state['lastDeliveryAt']);
            if ($state['lastDeliveredRevision'] >= $state['revision']) {
                continue;
            }
            $status['pendingCount']++;
            $scheduled = wp_next_scheduled(self::CRON_HOOK, [$state['id']]);
            if ($scheduled === false) {
                $status['unscheduledCount']++;
            } elseif ($status['nextRunAt'] === 0 || $scheduled < $status['nextRunAt']) {
                $status['nextRunAt'] = $scheduled;
            }
        }
        return $status;
    }

    public function register(): void
    {
        self::install();
        add_action('wp_enqueue_scripts', [$this, 'enqueue_classic']);
        add_action('woocommerce_checkout_update_order_review', [$this, 'classic_customer']);
        add_action('woocommerce_store_api_cart_update_customer_from_request', [$this, 'block_customer']);
        add_action('woocommerce_store_api_checkout_update_customer_from_request', [$this, 'block_customer']);
        add_action('woocommerce_after_calculate_totals', [$this, 'capture']);
        add_action('woocommerce_cart_emptied', [$this, 'capture']);
        add_action('woocommerce_checkout_create_order', [$this, 'bind_order']);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [$this, 'bind_order']);
        add_action('woocommerce_checkout_order_processed', [$this, 'classic_order'], 10, 3);
        add_action('woocommerce_store_api_checkout_order_processed', [$this, 'order']);
        add_action(self::CRON_HOOK, [$this, 'deliver']);
        add_action('rest_api_init', [$this, 'register_rest']);
        // The fixed checkout URL must render before WordPress adds a canonical trailing slash.
        add_action('template_redirect', [$this, 'return_page'], self::RETURN_PAGE_PRIORITY);
    }

    public function register_stored_data(): void
    {
        // Maildroppa addresses these fixed callbacks even on sites using plain permalinks.
        add_action('parse_request', [$this, 'shop_rest_request'], 1);
        add_action('rest_api_init', function (): void {
            register_rest_route('maildroppa/v1', '/woocommerce/connection/revoke', ['methods' => 'POST',
                'permission_callback' => '__return_true', 'callback' => [$this, 'revoke']]);
        });
        add_action(WordPress_Event_Deliveries::RETENTION_CRON_HOOK, [self::class, 'prune']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'exporters']);
    }

    public function enqueue_classic(): void
    {
        if (WooCommerce_Connection::available() && is_checkout() && ! has_block('woocommerce/checkout', get_post())
            && $this->connection->newsletter_delivery_allowed()) {
            wp_enqueue_script('maildroppa-woocommerce-checkouts', MAILDROPPA_PLUGIN_URL . 'assets/js/woocommerce-checkouts.js',
                ['jquery', 'wc-checkout'], MAILDROPPA_VERSION, true);
        }
    }

    public function classic_customer(string $postData): void
    {
        parse_str($postData, $values);
        $email = isset($values['billing_email']) && is_string($values['billing_email']) ? $values['billing_email'] : '';
        // A page's initial empty form is not an address change, especially after a restore.
        if (is_email($email) || ($values['maildroppa_email_changed'] ?? '') === '1') {
            $this->customer_email($email);
        }
    }

    public function block_customer($customer): void
    {
        $this->customer_email($customer->get_billing_email());
    }

    private function customer_email(string $email): void
    {
        if ($this->connection->newsletter_delivery_allowed() && WC()->session !== null) {
            WC()->session->set(self::SESSION_EMAIL, strtolower(trim($email)));
        }
    }

    public function capture(): void
    {
        if ($this->restoring || ! $this->connection->newsletter_delivery_allowed() || WC()->session === null || WC()->cart === null) {
            return;
        }
        $email = WC()->session->get(self::SESSION_EMAIL, '');
        $id = WC()->session->get(self::SESSION_ID, '');
        if (! is_email($email) && $id === '') {
            return;
        }
        if ($id === '') {
            if (WC()->cart->is_empty()) {
                return;
            }
            $id = wp_generate_uuid4();
            WC()->session->set(self::SESSION_ID, $id);
        }
        try {
            $items = $this->cart_items();
            $total = ['amount' => wc_format_decimal(WC()->cart->get_total('edit'), wc_get_price_decimals()), 'currency' => get_woocommerce_currency()];
            $activity = array_map(static function (array $item): array {
                return [$item['product_id'], $item['variant_id'], $item['quantity']];
            }, $items);
            $activityHash = hash('sha256', wp_json_encode([$email, $activity, WC()->cart->get_applied_coupons()]));
            $this->locked($id, function () use ($id, $email, $items, $total, $activityHash): void {
                $previous = $this->read($id);
                if ($previous !== null && ($previous['status'] !== 'updated' || $previous['expiresAt'] <= time()
                    || $previous['accessRevoked'] || $previous['credentialId'] !== $this->connection->credential_id())) {
                    return;
                }
                $contentHash = hash('sha256', wp_json_encode([$email, $items, $total, $activityHash]));
                if ($previous !== null && $previous['contentHash'] === $contentHash) {
                    return;
                }
                $now = time();
                $credential = $this->connection->credential_id();
                $protection = $this->connection->protected_data($credential);
                $state = $previous ?? [
                    'id' => $id, 'credentialId' => $credential, 'revision' => 0, 'createdAt' => $now,
                    'expiresAt' => $now + self::CONTENT_LIFETIME_SECONDS, 'lastDeliveredRevision' => 0,
                    'accessRevoked' => false, 'lastDeliveryAt' => 0, 'pending' => null, 'token' => null, 'tokenHash' => '', 'error' => '',
                ];
                if (($previous !== null && $previous['email'] !== $email) || ! is_email($email) || $items === []) {
                    $state['token'] = null;
                    $state['tokenHash'] = '';
                }
                if (is_email($email) && $items !== [] && $state['token'] === null) {
                    $token = rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
                    $state['tokenHash'] = hash('sha256', $token);
                    $state['token'] = $protection->protect($id, 'restore-token', $token);
                }
                $state['revision']++;
                $state['eventId'] = wp_generate_uuid4();
                $state['occurredAt'] = $now;
                $state['activityAt'] = $previous === null || $previous['activityHash'] !== $activityHash ? $now : $previous['activityAt'];
                $state['activityHash'] = $activityHash;
                $state['contentHash'] = $contentHash;
                $state['email'] = $email;
                $state['items'] = $items;
                $state['total'] = $total;
                $state['status'] = $items === [] ? 'empty' : 'updated';
                $this->save($state);
                $this->schedule($id, $previous === null ? $now + 1 : max($now + 1, $state['lastDeliveryAt'] + self::CHANGE_INTERVAL_SECONDS));
            });
            if ($items === []) {
                WC()->session->__unset(self::SESSION_ID);
                WC()->session->__unset(self::SESSION_EMAIL);
            }
        } catch (\RuntimeException $exception) {
            WC()->session->set('maildroppa_checkout_error', $exception->getMessage());
        }
    }

    private function cart_items(): array
    {
        $items = [];
        foreach (WC()->cart->get_cart() as $lineId => $line) {
            $product = $line['data'];
            $quantity = $line['quantity'];
            if ($quantity <= 0 || floor((float) $quantity) !== (float) $quantity) {
                throw new \RuntimeException('PLUGIN_CHECKOUT_QUANTITY_UNSUPPORTED');
            }
            $items[] = ['line_id' => (string) $lineId, 'product_id' => (string) $line['product_id'],
                'variant_id' => $line['variation_id'] ? (string) $line['variation_id'] : null,
                'name' => wp_strip_all_tags($product->get_name()), 'quantity' => (int) $quantity,
                'unit_price' => wc_format_decimal($product->get_price(), wc_get_price_decimals())];
        }
        return $items;
    }

    public function bind_order($order): void
    {
        if (WC()->session !== null && $this->connection->newsletter_delivery_allowed()) {
            $id = WC()->session->get(self::SESSION_ID, '');
            if ($id !== '') {
                $order->update_meta_data('_maildroppa_cart_id', $id);
            }
        }
    }

    public function classic_order(int $orderId, array $postedData, $order): void
    {
        unset($orderId, $postedData);
        $this->order($order);
    }

    public function order($order): void
    {
        $id = $order->get_meta('_maildroppa_cart_id', true);
        if ($id === '') {
            return;
        }
        $this->locked($id, function () use ($id, $order): void {
            $state = $this->read($id);
            if ($state === null || $state['status'] === 'closed') {
                return;
            }
            $state['revision']++;
            $state['eventId'] = wp_generate_uuid4();
            $state['occurredAt'] = time();
            $state['status'] = 'closed';
            $state['orderId'] = (string) $order->get_id();
            $state['token'] = null;
            $state['tokenHash'] = '';
            $this->save($state);
            $this->schedule($id, time() + 1);
        });
        if (WC()->session !== null) {
            WC()->session->__unset(self::SESSION_ID);
            WC()->session->__unset(self::SESSION_EMAIL);
        }
    }

    public function deliver(string $id): void
    {
        $attempt = null;
        try {
            $this->locked($id, function () use ($id, &$attempt): void {
                $state = $this->read($id);
                if ($state === null || $state['accessRevoked'] || $state['expiresAt'] <= time() || ! is_email($state['email'])
                    || ! $this->connection->newsletter_delivery_allowed() || $state['credentialId'] !== $this->connection->credential_id()) {
                    return;
                }
                if ($state['pending'] === null && $state['lastDeliveredRevision'] >= $state['revision']) {
                    return;
                }
                if ($state['pending'] === null) {
                    $body = wp_json_encode(['protocolVersion' => 1, 'credentialId' => $state['credentialId'],
                        'siteUrl' => WooCommerce_Connection::site_url(), 'cart' => $this->cart_report($state)]);
                    $state['pending'] = ['revision' => $state['revision'], 'eventId' => $state['eventId'],
                        'email' => $state['email'], 'createdAt' => time(), 'attempts' => 0, 'nextAttemptAt' => time(),
                        'payload' => $this->connection->protected_data($state['credentialId'])->protect($id, 'inflight-payload', $body)];
                    $this->save($state);
                }
                $pending = $state['pending'];
                if ($pending['attempts'] >= self::MAX_ATTEMPTS || time() - $pending['createdAt'] >= self::DELIVERY_LIFETIME_SECONDS) {
                    $state['error'] = 'PLUGIN_CHECKOUT_DELIVERY_EXPIRED';
                    $this->save($state);
                    return;
                }
                if ($pending['nextAttemptAt'] > time()) {
                    $this->schedule($id, $pending['nextAttemptAt']);
                    return;
                }
                $state['pending']['attempts']++;
                $state['pending']['nextAttemptAt'] = time() + MINUTE_IN_SECONDS;
                $this->save($state);
                $this->schedule($id, $state['pending']['nextAttemptAt']);
                $attempt = ['credentialId' => $state['credentialId'], 'pending' => $state['pending']];
            });
            if ($attempt === null) {
                return;
            }
            $body = $this->connection->protected_data($attempt['credentialId'])->reveal($id, 'inflight-payload', $attempt['pending']['payload']);
            $response = $this->connection->send_checkout($body, $attempt['credentialId']);
            if ($this->connection->accept_revocation($response, $attempt['credentialId'])) {
                return;
            }
            $this->locked($id, function () use ($id, $attempt, $response): void {
                $state = $this->read($id);
                if ($state === null || $state['credentialId'] !== $attempt['credentialId'] || $state['pending'] === null
                    || $state['pending']['eventId'] !== $attempt['pending']['eventId']) {
                    return;
                }
                $receipt = $response['data'];
                if ($response['status'] === 200 && is_array($receipt) && ($receipt['contract'] ?? '') === 'CART'
                    && ($receipt['externalEventId'] ?? '') === $attempt['pending']['eventId']
                    && is_string($receipt['receiptId'] ?? null) && wp_is_uuid($receipt['receiptId'])) {
                    $state['lastDeliveredRevision'] = $attempt['pending']['revision'];
                    $state['lastDeliveryAt'] = time();
                    $state['pending'] = null;
                    $state['error'] = '';
                    $this->save($state);
                    wp_clear_scheduled_hook(self::CRON_HOOK, [$id]);
                    if ($state['lastDeliveredRevision'] < $state['revision']) {
                        $this->schedule($id, time() + self::CHANGE_INTERVAL_SECONDS);
                    }
                    return;
                }
                $state['error'] = $response['status'] === 426 ? 'PLUGIN_UPDATE_REQUIRED' : 'PLUGIN_CHECKOUT_DELIVERY_UNCONFIRMED';
                $state['pending']['nextAttemptAt'] = time() + max(MINUTE_IN_SECONDS, (int) $response['retryAfterSeconds']);
                $this->save($state);
                wp_clear_scheduled_hook(self::CRON_HOOK, [$id]);
                if ($response['status'] === 0 || $response['status'] === 429 || $response['status'] >= 500 || $response['status'] === 200) {
                    $this->schedule($id, $state['pending']['nextAttemptAt']);
                }
            });
        } catch (\RuntimeException $exception) {
            $this->locked($id, function () use ($id, $exception): void {
                $state = $this->read($id);
                if ($state !== null) {
                    $state['error'] = $exception->getMessage();
                    $this->save($state);
                }
            });
        }
    }

    private function cart_report(array $state): array
    {
        $cart = ['id' => $state['eventId'], 'cart_id' => $state['id'], 'email' => $state['email'],
            'occurred_at' => gmdate('c', $state['occurredAt']), 'activity_at' => gmdate('c', $state['activityAt']),
            'status' => $state['status'], 'sequence' => $state['revision'], 'source_revision' => (string) $state['revision'],
            'source_updated_at' => gmdate('c', $state['occurredAt']), 'items_complete' => true,
            'items' => $state['items'], 'total' => $state['total'], 'valid_until' => gmdate('c', $state['expiresAt'])];
        if ($state['token'] !== null) {
            $token = $this->connection->protected_data($state['credentialId'])->reveal($state['id'], 'restore-token', $state['token']);
            $cart['cart_url'] = add_query_arg('token', $token, home_url('/maildroppa/checkout-return'));
        }
        return $cart;
    }

    public function shop_rest_request(\WP $request): void
    {
        if (! isset($_SERVER['REQUEST_METHOD']) || sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) !== 'post') {
            return;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compare the exact callback path; WordPress authenticates and dispatches its registered route.
        $path = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $prefix = wp_parse_url(home_url('/wp-json'), PHP_URL_PATH);
        foreach (['/checkouts/state', '/privacy/erase', '/connection/revoke'] as $operation) {
            $route = '/maildroppa/v1/woocommerce' . $operation;
            if ($path === $prefix . $route) {
                $request->query_vars['rest_route'] = $route;
                return;
            }
        }
    }

    public function register_rest(): void
    {
        register_rest_route('maildroppa/v1', '/woocommerce/checkouts/state', ['methods' => 'POST',
            'permission_callback' => '__return_true', 'callback' => [$this, 'current_state']]);
    }

    private function authorized_body(\WP_REST_Request $request, array $fields): array
    {
        $connection = $this->connection->authorize_checkout_request($request);
        $body = json_decode($request->get_body(), true);
        if (! is_array($body) || array_diff(array_keys($body), $fields) !== [] || array_diff($fields, array_keys($body)) !== []
            || $body['protocolVersion'] !== 1 || $body['credentialId'] !== $connection['credentialId'] || $body['siteUrl'] !== $connection['siteUrl']) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_REQUEST_INVALID');
        }
        return $body;
    }

    public function current_state(\WP_REST_Request $request)
    {
        try {
            $body = $this->authorized_body($request, ['protocolVersion', 'credentialId', 'siteUrl', 'requestId', 'checkoutId']);
            if (! is_string($body['requestId']) || ! wp_is_uuid($body['requestId']) || ! is_string($body['checkoutId']) || ! wp_is_uuid($body['checkoutId'])) {
                return new \WP_Error('PLUGIN_CHECKOUT_REQUEST_INVALID', 'Invalid checkout reference.', ['status' => 400]);
            }
            $state = $this->read($body['checkoutId']);
            if ($state === null || $state['credentialId'] !== $body['credentialId']) {
                return new \WP_Error('PLUGIN_CHECKOUT_NOT_FOUND', 'Checkout not found.', ['status' => 404]);
            }
            if ($state['accessRevoked'] || $state['expiresAt'] <= time()) {
                return new \WP_Error('PLUGIN_CHECKOUT_EXPIRED', 'Checkout expired.', ['status' => 410]);
            }
            if (! $this->connection->newsletter_delivery_allowed() || ! is_email($state['email'])) {
                return new \WP_Error('PLUGIN_CHECKOUT_UNAVAILABLE', 'Checkout is not currently available.', ['status' => 409]);
            }
            return ['checkoutId' => $state['id'], 'revision' => $state['revision'], 'cart' => $this->cart_report($state)];
        } catch (\RuntimeException $exception) {
            return new \WP_Error($exception->getMessage(), 'The signed checkout request could not be accepted.', ['status' => 403]);
        }
    }

    public function revoke(\WP_REST_Request $request)
    {
        try {
            $body = json_decode($request->get_body(), true);
            $fields = ['protocolVersion', 'credentialId', 'siteUrl', 'requestId'];
            if (! is_array($body) || array_diff(array_keys($body), $fields) !== [] || array_diff($fields, array_keys($body)) !== []
                || $body['protocolVersion'] !== 1 || ! is_string($body['credentialId']) || ! wp_is_uuid($body['credentialId'])
                || ! is_string($body['siteUrl']) || ! is_string($body['requestId']) || ! wp_is_uuid($body['requestId'])) {
                return new \WP_Error('PLUGIN_REVOCATION_REQUEST_INVALID', 'Invalid revocation request.', ['status' => 400]);
            }
            return $this->connection->revoke_request($request, $body);
        } catch (\RuntimeException $exception) {
            return new \WP_Error($exception->getMessage(), 'The signed revocation could not be accepted.', ['status' => 403]);
        }
    }

    public function return_page(): void
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compare the exact request path with the fixed return route.
        if (wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== wp_parse_url(home_url('/maildroppa/checkout-return'), PHP_URL_PATH)) {
            return;
        }
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        try {
            // phpcs:disable WordPress.Security.NonceVerification -- GET is read-only; POST verifies its nonce before cart changes.
            $token = isset($_REQUEST['token']) && is_string($_REQUEST['token']) ? sanitize_text_field(wp_unslash($_REQUEST['token'])) : '';
            // phpcs:enable WordPress.Security.NonceVerification
            if (! preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) {
                throw new \RuntimeException(__('This checkout link is invalid.', 'maildroppa'));
            }
            global $wpdb;
            $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
            $row = $wpdb->get_row($wpdb->prepare('SELECT state_json FROM %i WHERE restore_hash = %s', $table, hash('sha256', $token)), ARRAY_A);
            $state = $row === null ? null : json_decode($row['state_json'], true, 512, JSON_THROW_ON_ERROR);
            if ($state === null || $state['expiresAt'] <= time() || $state['status'] !== 'updated'
                || ! $this->connection->newsletter_delivery_allowed() || $state['credentialId'] !== $this->connection->credential_id()) {
                throw new \RuntimeException(__('This checkout is no longer available. Start a new cart in the shop.', 'maildroppa'));
            }
            $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'get';
            if ($method === 'post') {
                check_admin_referer('maildroppa_checkout_return');
                $replaceCart = isset($_POST['replace_cart']) && is_string($_POST['replace_cart']) && sanitize_text_field(wp_unslash($_POST['replace_cart'])) === '1';
                $this->restore($state, $replaceCart);
                wp_safe_redirect(wc_get_checkout_url());
                exit;
            }
            status_header(200);
            echo '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html__('Return to your checkout', 'maildroppa') . '</title></head><body><main><h1>' . esc_html__('Return to your checkout', 'maildroppa') . '</h1><p>' . esc_html__('The shop will check current prices and availability. Your saved payment and billing details are not restored.', 'maildroppa') . '</p><form method="post"><input type="hidden" name="token" value="' . esc_attr($token) . '">';
            wp_nonce_field('maildroppa_checkout_return');
            if (WC()->cart !== null && ! WC()->cart->is_empty()) {
                echo '<p><label><input type="checkbox" name="replace_cart" value="1" required> ' . esc_html__('Replace the items currently in my cart.', 'maildroppa') . '</label></p>';
            }
            echo '<button type="submit">' . esc_html__('Restore cart', 'maildroppa') . '</button></form></main></body></html>';
            exit;
        } catch (\RuntimeException $exception) {
            wp_die(esc_html($exception->getMessage()), esc_html__('Checkout unavailable', 'maildroppa'), ['response' => 409]);
        }
    }

    private function restore(array $state, bool $replaceCart): void
    {
        $this->locked($state['id'], function () use ($state, $replaceCart): void {
            $current = $this->read($state['id']);
            if ($current === null || $current['tokenHash'] !== $state['tokenHash'] || $current['status'] !== 'updated' || $current['expiresAt'] <= time()) {
                throw new \RuntimeException(__('This checkout is no longer available. Start a new cart in the shop.', 'maildroppa'));
            }
            if (! WC()->cart->is_empty() && ! $replaceCart) {
                throw new \RuntimeException(__('Confirm that you want to replace your current cart.', 'maildroppa'));
            }
            foreach ($current['items'] as $item) {
                $product = wc_get_product($item['variant_id'] ?? $item['product_id']);
                if (! $product || ! $product->is_purchasable() || ! $product->is_in_stock() || ! $product->has_enough_stock($item['quantity'])) {
                    throw new \RuntimeException(__('An item is no longer available in the requested quantity. Please select available items in the shop.', 'maildroppa'));
                }
            }
            $cart = WC()->cart;
            $originalItems = $cart->get_cart();
            $removedItems = $cart->get_removed_cart_contents();
            $appliedCoupons = $cart->get_applied_coupons();
            $checkoutSession = [];
            foreach (['chosen_shipping_methods', 'previous_shipping_methods', 'shipping_method_counts', 'store_api_draft_order'] as $key) {
                $checkoutSession[$key] = WC()->session->get($key);
            }
            $this->restoring = true;
            try {
                $cart->empty_cart(false);
                foreach ($current['items'] as $item) {
                    $variationId = $item['variant_id'] === null ? 0 : (int) $item['variant_id'];
                    $variation = $variationId ? wc_get_product($variationId)->get_variation_attributes() : [];
                    if (! WC()->cart->add_to_cart((int) $item['product_id'], $item['quantity'], $variationId, $variation)) {
                        throw new \RuntimeException(__('An item could not be restored. Your previous cart has been kept.', 'maildroppa'));
                    }
                }
                WC()->cart->calculate_totals();
                WC()->session->set(self::SESSION_ID, $current['id']);
                WC()->session->set(self::SESSION_EMAIL, $current['email']);
            } catch (\Throwable $exception) {
                $cart->set_cart_contents($originalItems);
                $cart->set_removed_cart_contents($removedItems);
                $cart->set_applied_coupons($appliedCoupons);
                foreach ($checkoutSession as $key => $value) {
                    WC()->session->set($key, $value);
                }
                $cart->calculate_totals();
                $session = new \WC_Cart_Session($cart);
                $session->set_session();
                $session->persistent_cart_update();
                throw $exception;
            } finally {
                $this->restoring = false;
            }
        });
    }

    public function exporters(array $exporters): array
    {
        $exporters['maildroppa-woocommerce-checkouts'] = ['exporter_friendly_name' => __('Maildroppa checkouts', 'maildroppa'), 'callback' => [$this, 'export_person']];
        return $exporters;
    }

    public function export_person(string $email, int $page = 1): array
    {
        unset($page);
        global $wpdb;
        $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
        $email = strtolower(trim($email));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT checkout_id, state_json FROM %i WHERE recipient_email = %s OR JSON_UNQUOTE(JSON_EXTRACT(state_json, '$.pending.email')) = %s", $table, $email, $email), ARRAY_A);
        $data = [];
        foreach ($rows as $row) {
            $state = json_decode($row['state_json'], true, 512, JSON_THROW_ON_ERROR);
            if ($state['email'] === $email) {
                $data[] = $this->checkout_export($row['checkout_id'], $state);
            }
            if ($state['pending'] !== null && $state['pending']['email'] === $email) {
                $payload = $this->connection->protected_data($state['credentialId'])->reveal($row['checkout_id'], 'inflight-payload', $state['pending']['payload']);
                $cart = json_decode($payload, true, 512, JSON_THROW_ON_ERROR)['cart'];
                $data[] = $this->checkout_export($row['checkout_id'] . '-pending', $cart);
            }
        }
        return ['data' => $data, 'done' => true];
    }

    /** Export only the recipient's checkout facts, never restore URLs or encrypted access material. */
    private function checkout_export(string $id, array $cart): array
    {
        return ['group_id' => 'maildroppa-checkouts', 'group_label' => __('Maildroppa checkouts', 'maildroppa'),
            'item_id' => $id, 'data' => [
                ['name' => __('Email address', 'maildroppa'), 'value' => $cart['email']],
                ['name' => __('Checkout status', 'maildroppa'), 'value' => $cart['status']],
                ['name' => __('Items', 'maildroppa'), 'value' => implode(', ', array_column($cart['items'], 'name'))],
                ['name' => __('Purpose', 'maildroppa'), 'value' => __('Checkout recovery and reminder status.', 'maildroppa')]]];
    }

    /** Called only by an explicit WordPress personal-data erasure request. */
    public function erase_person(string $email, int $page = 1): array
    {
        unset($page);
        $result = $this->erase_emails([strtolower(trim($email))], null);
        return ['items_removed' => $result['removedCheckoutCount'] > 0 || $result['removedPendingDeliveryCount'] > 0, 'items_retained' => false, 'messages' => [], 'done' => true];
    }

    /** Remote erasure is restricted to the signed credential; WordPress's own eraser covers this site's copies. */
    public function erase_emails(array $emails, ?string $credentialId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
        $removedCheckouts = 0;
        $removedPending = 0;
        foreach ($emails as $email) {
            $ids = $wpdb->get_col($wpdb->prepare("SELECT checkout_id FROM %i WHERE recipient_email = %s OR JSON_UNQUOTE(JSON_EXTRACT(state_json, '$.pending.email')) = %s", $table, $email, $email));
            foreach ($ids as $id) {
                $this->locked($id, function () use ($wpdb, $table, $id, $email, $credentialId, &$removedCheckouts, &$removedPending): void {
                    $state = $this->read($id);
                    if ($state === null || ($credentialId !== null && $state['credentialId'] !== $credentialId)) {
                        return;
                    }
                    if ($state['email'] === $email) {
                        $removed = $wpdb->delete($table, ['checkout_id' => $id], ['%s']);
                        if ($removed === false) { throw new \RuntimeException('PLUGIN_CHECKOUT_ERASURE_FAILED'); }
                        $removedCheckouts += $removed;
                        $removedPending += $removed > 0 && $state['pending'] !== null ? 1 : 0;
                        wp_clear_scheduled_hook(self::CRON_HOOK, [$id]);
                    } elseif ($state['pending'] !== null && $state['pending']['email'] === $email) {
                        $state['pending'] = null;
                        $this->save($state);
                        ++$removedPending;
                    }
                });
            }
        }
        return ['removedCheckoutCount' => $removedCheckouts, 'removedPendingDeliveryCount' => $removedPending];
    }

    /** Revocation invalidates only temporary access and work, preserving stored checkout facts. */
    public static function revoke_access(): void
    {
        if (! self::storage_installed()) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
        $revoked = $wpdb->query($wpdb->prepare("UPDATE %i SET restore_hash = '', state_json = JSON_SET(state_json, '$.token', NULL, '$.tokenHash', '', '$.pending', NULL, '$.accessRevoked', true)", $table));
        if ($revoked === false) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_STORAGE_UNAVAILABLE');
        }
        wp_unschedule_hook(self::CRON_HOOK);
    }

    /** Only this new feature's specified fixed 30-day lifetime is enforced here. */
    public static function prune(): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE expires_at_epoch_seconds <= %d', $table, time()));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) <= %d", $wpdb->esc_like('maildroppa_shop_nonce_') . '%', time()));
    }

    private function read(string $id): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'maildroppa_woocommerce_checkouts';
        $stored = $wpdb->get_var($wpdb->prepare('SELECT state_json FROM %i WHERE checkout_id = %s', $table, $id));
        return $stored === null ? null : json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
    }

    private function save(array $state): void
    {
        global $wpdb;
        $result = $wpdb->replace($wpdb->prefix . 'maildroppa_woocommerce_checkouts', [
            'checkout_id' => $state['id'], 'credential_id' => $state['credentialId'], 'recipient_email' => $state['email'],
            'restore_hash' => $state['tokenHash'], 'expires_at_epoch_seconds' => $state['expiresAt'], 'state_json' => wp_json_encode($state),
        ], ['%s', '%s', '%s', '%s', '%d', '%s']);
        if ($result === false) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_STORAGE_UNAVAILABLE');
        }
    }

    private function schedule(string $id, int $dueAt): void
    {
        $scheduled = wp_next_scheduled(self::CRON_HOOK, [$id]);
        if ($scheduled !== false && $scheduled <= $dueAt) {
            return;
        }
        if ($scheduled !== false) {
            wp_clear_scheduled_hook(self::CRON_HOOK, [$id]);
        }
        wp_schedule_single_event($dueAt, self::CRON_HOOK, [$id]);
    }

    private function locked(string $id, callable $work): void
    {
        global $wpdb;
        $lock = hash('sha256', DB_NAME . ':' . $wpdb->prefix . 'maildroppa_checkout:' . $id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT_SECONDS)) !== 1) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_BUSY');
        }
        try {
            $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}
