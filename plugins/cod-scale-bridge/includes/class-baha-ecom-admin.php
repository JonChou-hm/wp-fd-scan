<?php
/**
 * COD Scale Bridge - Admin Settings Page
 */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Admin
{
    const OPTION_API_URL = 'baha_ecom_api_url';

    const OPTION_API_KEY = 'baha_ecom_api_key';

    const OPTION_EMBED_CREDENTIAL_ID = 'baha_ecom_embed_credential_id';

    const OPTION_EMBED_PRIVATE_KEY = 'baha_ecom_embed_private_key';

    const OPTION_LAST_PRODUCT_SYNC = 'baha_ecom_last_product_sync';

    const OPTION_PRODUCT_MAPPINGS = 'baha_ecom_product_mappings';

    // Preserve the historical admin URL for seamless upgrades from beta builds.
    const MENU_SLUG_DASHBOARD = 'baha-ecom-bridge';

    const MENU_SLUG_SETTINGS = 'baha-ecom-bridge-settings';

    const MENU_SLUG_HEALTH = 'baha-ecom-bridge-health';

    const MENU_SLUG_QA = 'baha-ecom-bridge-qa';

    const MENU_SLUG_SYNC = 'baha-ecom-bridge-sync';

    const NONCE_SETTINGS = 'baha_ecom_save_settings';

    const NONCE_TEST = 'baha_ecom_test_connection';

    const NONCE_SYNC = 'baha_ecom_sync_products';

    const NONCE_ORDER_SYNC = 'baha_ecom_sync_order_statuses';

    const NONCE_SCHEMA = 'baha_ecom_schema_tools';

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_menu_page']);
        add_action('admin_init', [$this, 'handle_form_submission']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_filter('plugin_action_links_'.BAHA_ECOM_BRIDGE_BASENAME, [$this, 'plugin_action_links']);
        add_action('wp_ajax_baha_ecom_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_baha_ecom_sync_products', [$this, 'ajax_sync_products']);
        add_action('wp_ajax_baha_ecom_sync_order_statuses', [$this, 'ajax_sync_order_statuses']);
        add_action('wp_ajax_baha_ecom_clear_schema_cache', [$this, 'ajax_clear_schema_cache']);
        add_action('wp_ajax_baha_ecom_preview_schema', [$this, 'ajax_preview_schema']);
    }

    public function add_menu_page()
    {
        add_menu_page(
            __('COD Scale', 'cod-scale-bridge'),
            __('COD Scale', 'cod-scale-bridge'),
            'manage_options',
            self::MENU_SLUG_DASHBOARD,
            [$this, 'render_dashboard_page'],
            'dashicons-store',
            56
        );

        add_submenu_page(
            self::MENU_SLUG_DASHBOARD,
            __('Store Workspace', 'cod-scale-bridge'),
            __('Store Workspace', 'cod-scale-bridge'),
            'manage_options',
            self::MENU_SLUG_DASHBOARD,
            [$this, 'render_dashboard_page']
        );

        add_submenu_page(
            self::MENU_SLUG_DASHBOARD,
            __('Bridge Settings', 'cod-scale-bridge'),
            __('Bridge Settings', 'cod-scale-bridge'),
            'manage_options',
            self::MENU_SLUG_SETTINGS,
            [$this, 'render_settings_page']
        );

        add_submenu_page(
            self::MENU_SLUG_DASHBOARD,
            __('Product Sync', 'cod-scale-bridge'),
            __('Product Sync', 'cod-scale-bridge'),
            'manage_options',
            self::MENU_SLUG_SYNC,
            [$this, 'render_settings_page']
        );

        add_submenu_page(
            null,
            __('Connection Health', 'cod-scale-bridge'),
            __('Connection Health', 'cod-scale-bridge'),
            'manage_options',
            self::MENU_SLUG_HEALTH,
            [$this, 'render_settings_page']
        );

        add_submenu_page(
            null,
            __('Checkout Shortcodes / QA', 'cod-scale-bridge'),
            __('Checkout Shortcodes / QA', 'cod-scale-bridge'),
            'manage_options',
            self::MENU_SLUG_QA,
            [$this, 'render_settings_page']
        );

    }

    public function enqueue_admin_assets($hook)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing parameter.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $allowed_pages = [
            self::MENU_SLUG_DASHBOARD,
            self::MENU_SLUG_SETTINGS,
            self::MENU_SLUG_HEALTH,
            self::MENU_SLUG_QA,
            self::MENU_SLUG_SYNC,
        ];

        if (! in_array($page, $allowed_pages, true)) {
            return;
        }

        wp_enqueue_style('baha-ecom-admin', BAHA_ECOM_BRIDGE_URL.'assets/css/admin.css', [], BAHA_ECOM_BRIDGE_VERSION);
        wp_enqueue_script('baha-ecom-admin', BAHA_ECOM_BRIDGE_URL.'assets/js/admin.js', ['jquery'], BAHA_ECOM_BRIDGE_VERSION, true);
        wp_localize_script('baha-ecom-admin', 'bahaEcom', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE_TEST),
            'productSyncNonce' => wp_create_nonce(self::NONCE_SYNC),
            'orderSyncNonce' => wp_create_nonce(self::NONCE_ORDER_SYNC),
            'schemaNonce' => wp_create_nonce(self::NONCE_SCHEMA),
            'i18n' => [
                'testing' => __('Testing connection...', 'cod-scale-bridge'),
                'syncing' => __('Syncing products...', 'cod-scale-bridge'),
                'syncCompleted' => __('Product sync completed.', 'cod-scale-bridge'),
                'syncingOrders' => __('Synchronizing order statuses...', 'cod-scale-bridge'),
                'orderSyncCompleted' => __('Order status synchronization completed.', 'cod-scale-bridge'),
                'loadingSchema' => __('Loading checkout schema...', 'cod-scale-bridge'),
                'clearingCache' => __('Clearing checkout schema cache...', 'cod-scale-bridge'),
                'cacheCleared' => __('Checkout schema cache cleared.', 'cod-scale-bridge'),
                'error' => __('An unexpected error occurred.', 'cod-scale-bridge'),
            ],
        ]);
    }

    public function plugin_action_links($links)
    {
        $action_links = [
            'dashboard' => '<a href="'.esc_url(admin_url('admin.php?page='.self::MENU_SLUG_DASHBOARD)).'">'.esc_html__('Dashboard', 'cod-scale-bridge').'</a>',
            'settings' => '<a href="'.esc_url(admin_url('admin.php?page='.self::MENU_SLUG_SETTINGS)).'">'.esc_html__('Settings', 'cod-scale-bridge').'</a>',
        ];

        return array_merge($action_links, $links);
    }

    public function handle_form_submission()
    {
        if (! isset($_POST['baha_ecom_save_settings'])) {
            return;
        }
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized.', 'cod-scale-bridge'));
        }
        check_admin_referer(self::NONCE_SETTINGS, 'baha_ecom_nonce');

        // Explicit disconnect takes precedence over every connection input,
        // including stale fields submitted by a previously rendered form.
        $clear_api_key = ! empty($_POST['baha_ecom_clear_api_key']);
        $pairing_code = ! $clear_api_key && isset($_POST['baha_ecom_pairing_code'])
            ? sanitize_text_field(wp_unslash($_POST['baha_ecom_pairing_code']))
            : '';
        $connection_package_raw = ! $clear_api_key && isset($_POST['baha_ecom_connection_package'])
            ? sanitize_textarea_field(wp_unslash($_POST['baha_ecom_connection_package']))
            : '';
        if (strlen($connection_package_raw) > 65536) {
            add_settings_error(
                'baha_ecom_messages',
                'baha_ecom_connection_package_too_large',
                __('The connection package is too large. Generate a fresh one-time code in COD Scale.', 'cod-scale-bridge'),
                'error'
            );

            return;
        }
        $connection_package = $connection_package_raw !== ''
            ? $this->parse_connection_package($connection_package_raw)
            : null;

        if ($pairing_code !== '') {
            $pairing = Baha_Ecom_Api::redeem_pairing_code($pairing_code);

            if (empty($pairing['success']) || ! is_array($pairing['connection_package'] ?? null)) {
                add_settings_error(
                    'baha_ecom_messages',
                    'baha_ecom_pairing_failed',
                    sanitize_text_field((string) ($pairing['message'] ?? __('The connection code could not be redeemed.', 'cod-scale-bridge'))),
                    'error'
                );

                return;
            }

            $connection_package_raw = wp_json_encode($pairing['connection_package']);
            $connection_package = $this->parse_connection_package($connection_package_raw);
        }

        $raw_api_url = isset($_POST['baha_ecom_api_url']) ? esc_url_raw(wp_unslash($_POST['baha_ecom_api_url']), ['http', 'https']) : '';
        $api_url = Baha_Ecom_Api::normalize_base_url($raw_api_url);
        $api_key = isset($_POST['baha_ecom_api_key']) ? sanitize_text_field(wp_unslash($_POST['baha_ecom_api_key'])) : '';
        $embed_credential_id = isset($_POST['baha_ecom_embed_credential_id']) ? sanitize_text_field(wp_unslash($_POST['baha_ecom_embed_credential_id'])) : '';
        $embed_private_key = isset($_POST['baha_ecom_embed_private_key']) ? sanitize_textarea_field(wp_unslash($_POST['baha_ecom_embed_private_key'])) : '';
        $clear_embed_credential = ! empty($_POST['baha_ecom_clear_embed_credential']);

        if (($connection_package_raw !== '' || $pairing_code !== '') && ! is_array($connection_package)) {
            add_settings_error(
                'baha_ecom_messages',
                'baha_ecom_invalid_connection_package',
                __('The connection response is invalid or incomplete. Generate a fresh one-time code in COD Scale.', 'cod-scale-bridge'),
                'error'
            );

            return;
        }

        if (is_array($connection_package)) {
            $raw_api_url = (string) $connection_package['api_url'];
            $api_url = Baha_Ecom_Api::normalize_base_url($raw_api_url);
            $api_key = (string) $connection_package['api_key'];
            $embed_credential_id = (string) $connection_package['dashboard_sso']['credential_id'];
            $embed_private_key = wp_json_encode($connection_package['dashboard_sso']);
            $adapter_mcp_secret = ! empty($connection_package['adapter_mcp_secret']) ? (string) $connection_package['adapter_mcp_secret'] : $api_key;
            $clear_api_key = false;
            $clear_embed_credential = false;
        }

        if (! $clear_api_key && (($raw_api_url !== '' && $api_url === '') || ! $this->is_valid_api_url($api_url))) {
            add_settings_error('baha_ecom_messages', 'baha_ecom_invalid_url', __('Enter a valid http or https COD Scale API Base URL.', 'cod-scale-bridge'), 'error');

            return;
        }

        if (! $clear_api_key) {
            update_option(self::OPTION_API_URL, $api_url);
        }

        if ($clear_api_key) {
            update_option(self::OPTION_API_KEY, '');
            update_option('baha_ecom_adapter_mcp_secret', '');
        } elseif ($api_key !== '') {
            update_option(self::OPTION_API_KEY, $api_key);
            if (! empty($adapter_mcp_secret)) {
                update_option('baha_ecom_adapter_mcp_secret', $adapter_mcp_secret);
            } elseif (get_option('baha_ecom_adapter_mcp_secret', '') === '') {
                update_option('baha_ecom_adapter_mcp_secret', $api_key);
            }
        }

        if (! $clear_api_key && isset($_POST['baha_ecom_adapter_mcp_secret'])) {
            $posted_mcp_secret = sanitize_text_field(wp_unslash($_POST['baha_ecom_adapter_mcp_secret']));
            if ($posted_mcp_secret !== '') {
                update_option('baha_ecom_adapter_mcp_secret', $posted_mcp_secret);
            }
        }

        if ($clear_embed_credential) {
            update_option(self::OPTION_EMBED_CREDENTIAL_ID, '');
            update_option(self::OPTION_EMBED_PRIVATE_KEY, '');
        } elseif (is_array($connection_package) || isset($_POST['baha_ecom_embed_credential_id'])) {
            update_option(self::OPTION_EMBED_CREDENTIAL_ID, $embed_credential_id);

            if ($embed_private_key !== '') {
                update_option(self::OPTION_EMBED_PRIVATE_KEY, $embed_private_key);
            }
        }

        if (! empty($_POST['baha_ecom_checkout_placement_present'])) {
            update_option(
                Baha_Ecom_Woo_Checkout_Integration::OPTION_PRODUCT_PAGE_ENABLED,
                ! empty($_POST['baha_ecom_product_page_checkout_enabled']) ? '1' : '0'
            );
            update_option(
                Baha_Ecom_Woo_Checkout_Integration::OPTION_REPLACE_CHECKOUT_ENABLED,
                ! empty($_POST['baha_ecom_replace_woo_checkout_enabled']) ? '1' : '0'
            );
        }

        Baha_Ecom_Api::clear_checkout_schema_cache();

        if (! Baha_Ecom_Api::is_configured()) {
            add_settings_error('baha_ecom_messages', 'baha_ecom_saved', __('Settings saved. Add a connection key to finish connecting this store.', 'cod-scale-bridge'), 'updated');

            return;
        }

        $connection = Baha_Ecom_Api::test_connection();

        if (! empty($connection['success'])) {
            add_settings_error('baha_ecom_messages', 'baha_ecom_connected', __('Store connected and verified successfully.', 'cod-scale-bridge'), 'updated');
        } else {
            add_settings_error(
                'baha_ecom_messages',
                'baha_ecom_connection_failed',
                sprintf(
                    /* translators: %s: safe connection failure message */
                    __('Settings were saved, but COD Scale could not verify the connection: %s', 'cod-scale-bridge'),
                    sanitize_text_field((string) ($connection['message'] ?? __('Unknown connection error.', 'cod-scale-bridge')))
                ),
                'error'
            );
        }
    }

    public function ajax_test_connection()
    {
        check_ajax_referer(self::NONCE_TEST, 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'cod-scale-bridge')]);
        }
        $result = Baha_Ecom_Api::test_connection();
        $result['success'] ? wp_send_json_success($result) : wp_send_json_error($result);
    }

    public function ajax_sync_products()
    {
        check_ajax_referer(self::NONCE_SYNC, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'cod-scale-bridge')]);
        }

        if (! Baha_Ecom_Api::is_configured()) {
            wp_send_json_error(['message' => __('Configure the API URL and key before syncing products.', 'cod-scale-bridge')]);
        }

        if (! $this->is_woocommerce_available()) {
            wp_send_json_error(['message' => __('WooCommerce is not active. Product sync is available only for WooCommerce stores.', 'cod-scale-bridge')]);
        }

        $page = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
        $per_page = isset($_POST['per_page']) ? min(25, max(1, absint($_POST['per_page']))) : 25;
        $batch_id = isset($_POST['batch_id']) ? sanitize_text_field(wp_unslash($_POST['batch_id'])) : 'wp-products-'.gmdate('YmdHis');

        $query = wc_get_products([
            'limit' => $per_page,
            'page' => $page,
            'paginate' => true,
            'status' => ['publish', 'draft', 'pending', 'private'],
            'return' => 'objects',
        ]);

        $products = [];

        foreach ($query->products as $product) {
            try {
                $products[] = $this->normalize_woo_product($product);
            } catch (Throwable $exception) {
                wp_send_json_error(['message' => __('A product or variation could not be read. No products were sent; please try again.', 'cod-scale-bridge')]);
                return;
            }
        }

        $pages = max(1, (int) $query->max_num_pages);
        $has_more = $page < $pages;
        $is_final_page = ! $has_more;

        $payload = [
            'platform' => 'wordpress',
            'source' => 'woocommerce',
            'sync_origin' => 'manual',
            'batch_id' => $batch_id,
            'cursor' => 'page-'.$page,
            // Browser/cache membership is not a durable deletion ledger.
            'is_full_sync' => false,
            'archive_missing_products' => false,
            'products' => $products,
        ];

        $owner = Baha_Ecom_Catalog_Worker::lock('catalog');
        if (! $owner) {
            wp_send_json_error(['message' => __('Catalog synchronization is already running. Wait a moment and try again.', 'cod-scale-bridge')]);
            return;
        }
        try {
            $result = Baha_Ecom_Api::bulk_sync_products($payload);
            $result['page'] = $page;
            $result['pages'] = $pages;
            $result['has_more'] = $has_more;
            $result['total'] = (int) $query->total;
            $result['batch_id'] = $batch_id;
            $result['sent_count'] = count($products);

            if (! empty($result['success'])) {
                Baha_Ecom_Api::clear_checkout_schema_cache();
                $this->persist_product_mappings($result['data']['mappings'] ?? []);

                if ($is_final_page) {
                    update_option(self::OPTION_LAST_PRODUCT_SYNC, [
                        'completed_at' => gmdate('c'),
                        'batch_id' => $batch_id,
                        'total' => (int) $query->total,
                        'summary' => is_array($result['data'] ?? null) ? $result['data'] : [],
                    ], false);
                }
            }
        } finally {
            Baha_Ecom_Catalog_Worker::unlock('catalog', $owner);
        }

        $result['success'] ? wp_send_json_success($result) : wp_send_json_error($result);
    }

    public function ajax_sync_order_statuses()
    {
        check_ajax_referer(self::NONCE_ORDER_SYNC, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'cod-scale-bridge')]);
        }

        if (! Baha_Ecom_Api::is_configured() || ! class_exists('Baha_Ecom_Woo_Order_Mirror')) {
            wp_send_json_error(['message' => __('Configure the COD Scale bridge before synchronizing order statuses.', 'cod-scale-bridge')]);
        }

        $result = Baha_Ecom_Woo_Order_Mirror::pull_status_events();
        $status = sanitize_key((string) ($result['status'] ?? 'failed'));
        $success = in_array($status, ['healthy', 'partial'], true);
        $result['message'] = $success
            ? __('Order statuses were synchronized. Review unresolved events if the result is partial.', 'cod-scale-bridge')
            : __('Order status synchronization could not complete. Review connection health and try again.', 'cod-scale-bridge');

        $success ? wp_send_json_success($result) : wp_send_json_error($result);
    }

    public function ajax_clear_schema_cache()
    {
        check_ajax_referer(self::NONCE_SCHEMA, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'cod-scale-bridge')]);
        }

        Baha_Ecom_Api::clear_checkout_schema_cache();

        wp_send_json_success(['message' => __('Checkout schema cache cleared.', 'cod-scale-bridge')]);
    }

    public function ajax_preview_schema()
    {
        check_ajax_referer(self::NONCE_SCHEMA, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'cod-scale-bridge')]);
        }

        if (! Baha_Ecom_Api::is_configured()) {
            wp_send_json_error(['message' => __('Configure the API URL and key before previewing checkout schema.', 'cod-scale-bridge')]);
        }

        $context = [
            'placement_mode' => isset($_POST['placement_mode']) ? sanitize_key(wp_unslash($_POST['placement_mode'])) : 'manual_shortcode',
            'baha_product_id' => isset($_POST['baha_product_id']) ? sanitize_text_field(wp_unslash($_POST['baha_product_id'])) : '',
            'external_product_id' => isset($_POST['external_product_id']) ? sanitize_text_field(wp_unslash($_POST['external_product_id'])) : '',
        ];
        $context = array_filter($context, fn ($value) => $value !== '');
        $schema = Baha_Ecom_Api::get_checkout_schema($context);
        $debug = Baha_Ecom_Api::get_last_checkout_schema_debug();

        if (! is_array($schema)) {
            wp_send_json_error([
                'message' => __('Checkout schema could not be loaded. Try clearing the cache or testing the API connection.', 'cod-scale-bridge'),
                'debug' => $this->schema_preview_debug($debug),
            ]);
        }

        $checkout = $schema['data']['checkout'] ?? [];

        wp_send_json_success([
            'message' => __('Checkout schema loaded successfully.', 'cod-scale-bridge'),
            'summary' => [
                'placement_mode' => $checkout['placement_mode'] ?? ($context['placement_mode'] ?? ''),
                'product_selection_mode' => $checkout['product_selection_mode'] ?? '',
                'product_resolved' => ! empty($checkout['product']),
                'product_name' => $checkout['product']['name'] ?? '',
                'fallback_reason' => $checkout['fallback_reason'] ?? '',
                'manual_product_allowed' => ! empty($checkout['manual_product_allowed']),
                'shipping_methods_present' => ! empty($checkout['shipping_methods']['enabled']) && ! empty($checkout['shipping_methods']['methods']),
                'shipping_methods_count' => is_array($checkout['shipping_methods']['methods'] ?? null) ? count($checkout['shipping_methods']['methods']) : 0,
                'pixel_enabled' => ! empty($checkout['pixel']['enabled']),
                'conversion_strategy' => sanitize_key((string) ($checkout['pixel']['conversion_strategy'] ?? 'standard_purchase_on_order')),
                'submit_pixel_event' => $this->schema_preview_submit_pixel_event($checkout['pixel'] ?? []),
                'tiktok_enabled' => ! empty($checkout['pixel']['platforms']['tiktok']['enabled']),
                'tiktok_browser_events_enabled' => ! empty($checkout['pixel']['platforms']['tiktok']['browser_events_enabled']),
                'tiktok_submit_event' => $this->schema_preview_platform_submit_event($checkout['pixel']['platforms']['tiktok'] ?? []),
                'google_ads_enabled' => ! empty($checkout['pixel']['platforms']['google_ads']['enabled']),
                'google_ads_browser_events_enabled' => ! empty($checkout['pixel']['platforms']['google_ads']['browser_events_enabled']),
                'google_ads_submit_event' => $this->schema_preview_platform_submit_event($checkout['pixel']['platforms']['google_ads'] ?? []),
                'ga4_enabled' => ! empty($checkout['pixel']['platforms']['ga4']['enabled']),
                'ga4_browser_events_enabled' => ! empty($checkout['pixel']['platforms']['ga4']['browser_events_enabled']),
                'ga4_submit_event' => $this->schema_preview_platform_submit_event($checkout['pixel']['platforms']['ga4'] ?? []),
                'snapchat_enabled' => ! empty($checkout['pixel']['platforms']['snapchat']['enabled']),
                'snapchat_browser_events_enabled' => ! empty($checkout['pixel']['platforms']['snapchat']['browser_events_enabled']),
                'snapchat_submit_event' => $this->schema_preview_platform_submit_event($checkout['pixel']['platforms']['snapchat'] ?? []),
                'snapchat_capi_status' => __('deferred', 'cod-scale-bridge'),
                'whatsapp_enabled' => ! empty($checkout['whatsapp']['enabled']),
                'store_checkout_deferred' => ! empty($checkout['store_checkout_deferred']),
            ],
            'debug' => $this->schema_preview_debug($debug),
        ]);
    }

    private function schema_preview_debug($debug)
    {
        return [
            'cache_key' => $debug['cache_key'] ?? '',
            'cache_hit' => ! empty($debug['cache_hit']),
            'request_url' => $debug['request_url'] ?? '',
            'response_code' => $debug['response_code'] ?? null,
            'fallback_reason' => $debug['fallback_reason'] ?? null,
            'error' => $debug['error'] ?? null,
        ];
    }

    private function schema_preview_submit_pixel_event($pixel)
    {
        if (! is_array($pixel) || empty($pixel['enabled']) || empty($pixel['browser_events_enabled'])) {
            return 'none';
        }

        $strategy = sanitize_key((string) ($pixel['conversion_strategy'] ?? 'standard_purchase_on_order'));
        $events = is_array($pixel['events'] ?? null) ? $pixel['events'] : [];

        if ($strategy === 'delivered_purchase') {
            return ! empty($events['lead']['enabled']) ? 'Lead' : 'none';
        }

        if ($strategy === 'manual_offline_upload') {
            return ! empty($events['lead']['enabled']) ? 'Lead' : 'none';
        }

        return ! empty($events['purchase']['enabled']) ? 'Purchase' : 'none';
    }

    private function schema_preview_platform_submit_event($platform)
    {
        if (! is_array($platform) || empty($platform['enabled']) || empty($platform['browser_events_enabled'])) {
            return 'none';
        }

        $strategy = sanitize_key((string) ($platform['conversion_strategy'] ?? 'standard_purchase_on_order'));
        $events = is_array($platform['events'] ?? null) ? $platform['events'] : [];

        if ($strategy === 'delivered_purchase') {
            return ! empty($events['lead']['enabled']) ? sanitize_text_field((string) ($events['lead']['name'] ?? 'Lead')) : 'none';
        }

        if ($strategy === 'manual_offline_upload') {
            return ! empty($events['lead']['enabled']) ? sanitize_text_field((string) ($events['lead']['name'] ?? 'Lead')) : 'none';
        }

        return ! empty($events['purchase']['enabled']) ? sanitize_text_field((string) ($events['purchase']['name'] ?? 'Purchase')) : 'none';
    }

    private function render_admin_tabs($active_tab)
    {
        $dashboard_url = admin_url('admin.php?page='.self::MENU_SLUG_DASHBOARD);
        $settings_url = admin_url('admin.php?page='.self::MENU_SLUG_SETTINGS);
        $health_url = admin_url('admin.php?page='.self::MENU_SLUG_HEALTH);
        $qa_url = admin_url('admin.php?page='.self::MENU_SLUG_QA);
        $sync_url = admin_url('admin.php?page='.self::MENU_SLUG_SYNC);
        ?>
        <nav class="baha-ecom-admin-tabs" aria-label="<?php esc_attr_e('COD Scale Bridge sections', 'cod-scale-bridge'); ?>">
            <a href="<?php echo esc_url($dashboard_url); ?>" class="<?php echo $active_tab === 'dashboard' ? 'is-active' : ''; ?>">
                <?php esc_html_e('Store Workspace', 'cod-scale-bridge'); ?>
            </a>
            <a href="<?php echo esc_url($settings_url); ?>" class="<?php echo $active_tab === 'settings' ? 'is-active' : ''; ?>">
                <?php esc_html_e('Bridge Settings', 'cod-scale-bridge'); ?>
            </a>
            <a href="<?php echo esc_url($health_url); ?>" class="<?php echo $active_tab === 'health' ? 'is-active' : ''; ?>">
                <?php esc_html_e('Connection Health', 'cod-scale-bridge'); ?>
            </a>
            <a href="<?php echo esc_url($qa_url); ?>" class="<?php echo $active_tab === 'qa' ? 'is-active' : ''; ?>">
                <?php esc_html_e('Checkout Shortcodes / QA', 'cod-scale-bridge'); ?>
            </a>
            <a href="<?php echo esc_url($sync_url); ?>" class="<?php echo $active_tab === 'sync' ? 'is-active' : ''; ?>">
                <?php esc_html_e('Product Sync', 'cod-scale-bridge'); ?>
            </a>
        </nav>
        <?php
    }

    private function current_admin_section()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing parameter.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : self::MENU_SLUG_SETTINGS;

        return match ($page) {
            self::MENU_SLUG_HEALTH => 'health',
            self::MENU_SLUG_QA => 'qa',
            self::MENU_SLUG_SYNC => 'sync',
            default => 'settings',
        };
    }

    private function dashboard_url_from_api_url($api_url)
    {
        $api_url = trim((string) $api_url);

        if ($api_url === '') {
            return '';
        }

        $base_url = untrailingslashit($api_url);
        $base_url = preg_replace('#/api/v[0-9]+$#i', '', $base_url);
        $base_url = preg_replace('#/api$#i', '', $base_url);

        if (empty($base_url)) {
            return '';
        }

        return $this->browser_safe_dashboard_url(add_query_arg(
            [
                'embedded' => 'wordpress',
                'source' => 'wp_bridge',
            ],
            trailingslashit($base_url).'dashboard/workspace'
        ));
    }

    private function browser_safe_dashboard_url($url)
    {
        $parts = wp_parse_url($url);

        if (! is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return $url;
        }

        $host = strtolower((string) $parts['host']);
        $home_parts = wp_parse_url(home_url('/'));
        $home_host = strtolower((string) ($home_parts['host'] ?? ''));

        if (! $this->is_loopback_host($host) || $home_host === '' || $this->is_loopback_host($home_host)) {
            return $url;
        }

        $parts['host'] = $home_host;

        return $this->build_url_from_parts($parts);
    }

    private function is_loopback_host($host)
    {
        return in_array(strtolower((string) $host), ['127.0.0.1', 'localhost', '::1', '[::1]'], true);
    }

    private function build_url_from_parts($parts)
    {
        $scheme = (string) ($parts['scheme'] ?? 'http');
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':'.absint($parts['port']) : '';
        $path = (string) ($parts['path'] ?? '');
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#'.$parts['fragment'] : '';

        return esc_url_raw($scheme.'://'.$host.$port.$path.$query.$fragment);
    }

    private function render_dashboard_launcher($api_url, $is_configured)
    {
        $dashboard_url = $this->dashboard_url_from_api_url($api_url);
        $workspace_sso = $is_configured ? Baha_Ecom_Api::create_dashboard_sso_url(['embedded' => false]) : ['success' => false];
        $workspace_url = ! empty($workspace_sso['success'])
            ? $this->browser_safe_dashboard_url($workspace_sso['sso_url'])
            : $dashboard_url;
        ?>
        <div class="baha-ecom-card baha-ecom-dashboard-launcher-card">
            <span class="baha-ecom-launcher-icon dashicons dashicons-external" aria-hidden="true"></span>
            <div class="baha-ecom-dashboard-launcher-copy">
                <h2><?php esc_html_e('Manage this store in COD Scale', 'cod-scale-bridge'); ?></h2>
                <p><?php esc_html_e('Checkout design, tracking, fulfillment, finance, and store diagnostics are managed in the secure COD Scale workspace.', 'cod-scale-bridge'); ?></p>
            </div>
            <?php if (! $is_configured || empty($workspace_url)) { ?>
                <p class="baha-ecom-inline-warning">
                    <?php esc_html_e('Paste your one-time COD Scale connection code in Bridge Settings before opening the dashboard.', 'cod-scale-bridge'); ?>
                </p>
                <p>
                    <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page='.self::MENU_SLUG_SETTINGS)); ?>">
                        <?php esc_html_e('Configure Bridge Settings', 'cod-scale-bridge'); ?>
                    </a>
                </p>
            <?php } else { ?>
                <?php if (empty($workspace_sso['success'])) { ?>
                    <p class="baha-ecom-inline-warning">
                        <?php echo esc_html($workspace_sso['message'] ?? __('Secure one-click sign-in is unavailable right now. Open COD Scale and sign in normally.', 'cod-scale-bridge')); ?>
                    </p>
                <?php } ?>
                <p>
                    <a
                        class="button button-primary button-hero"
                        href="<?php echo esc_url($workspace_url); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <?php esc_html_e('Open secure store workspace', 'cod-scale-bridge'); ?>
                        <span class="dashicons dashicons-external" aria-hidden="true"></span>
                    </a>
                </p>
                <p class="description"><?php esc_html_e('The workspace opens in a new tab so WordPress remains available for content and plugin administration.', 'cod-scale-bridge'); ?></p>
            <?php } ?>
        </div>
        <?php
    }

    public function render_dashboard_page()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $api_url = Baha_Ecom_Api::get_base_url();
        $is_configured = Baha_Ecom_Api::is_configured();
        settings_errors('baha_ecom_messages');
        ?>
        <div class="wrap baha-ecom-wrap">
            <h1 class="screen-reader-text"><?php esc_html_e('COD Scale Store Workspace', 'cod-scale-bridge'); ?></h1>
            <?php $this->render_dashboard_launcher($api_url, $is_configured); ?>
        </div>
        <?php
    }

    public function render_settings_page()
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        $api_url = Baha_Ecom_Api::get_base_url();
        $api_key = get_option(self::OPTION_API_KEY, '');
        $embed_credential_id = get_option(self::OPTION_EMBED_CREDENTIAL_ID, '');
        $has_embed_private_key = trim((string) get_option(self::OPTION_EMBED_PRIVATE_KEY, '')) !== '';
        $is_configured = Baha_Ecom_Api::is_configured();
        $woocommerce_available = $this->is_woocommerce_available();
        $active_section = $this->current_admin_section();
        $last_product_sync = get_option(self::OPTION_LAST_PRODUCT_SYNC, []);
        $status_sync_health = Baha_Ecom_Woo_Order_Mirror::status_sync_health();
        $product_page_checkout_enabled = Baha_Ecom_Woo_Checkout_Integration::productPageEnabled();
        $replace_woo_checkout_enabled = Baha_Ecom_Woo_Checkout_Integration::checkoutReplacementEnabled();
        settings_errors('baha_ecom_messages');
        ?>
        <div class="wrap baha-ecom-wrap">
            <h1>
                <span class="baha-ecom-logo" aria-hidden="true">
                    <span class="dashicons dashicons-store"></span>
                </span>
                <?php esc_html_e('COD Scale Bridge', 'cod-scale-bridge'); ?>
            </h1>

            <div class="baha-ecom-card baha-ecom-version-card">
                <strong><?php esc_html_e('Plugin version', 'cod-scale-bridge'); ?>:</strong>
                <code><?php echo esc_html(BAHA_ECOM_BRIDGE_VERSION); ?></code>
                <span class="baha-ecom-version-badge"><?php echo $is_configured ? esc_html__('Connected config present', 'cod-scale-bridge') : esc_html__('Setup needed', 'cod-scale-bridge'); ?></span>
            </div>

            <?php if ($active_section === 'settings') { ?>
            <div class="baha-ecom-card baha-ecom-setup-card">
                <div class="baha-ecom-card-heading">
                    <div>
                        <h2><?php esc_html_e('Connect this store', 'cod-scale-bridge'); ?></h2>
                        <p class="description"><?php esc_html_e('Paste one short code. COD Scale securely configures the store mapping, API access, and dashboard sign-in together.', 'cod-scale-bridge'); ?></p>
                    </div>
                    <span class="baha-ecom-connection-state <?php echo $is_configured ? 'is-ready' : 'is-pending'; ?>">
                        <?php echo $is_configured ? esc_html__('Key saved', 'cod-scale-bridge') : esc_html__('Connection needed', 'cod-scale-bridge'); ?>
                    </span>
                </div>

                <ol class="baha-ecom-setup-steps">
                    <li class="<?php echo ! empty($api_key) ? 'is-complete' : 'is-current'; ?>">
                        <span aria-hidden="true">1</span>
                        <div>
                            <strong><?php esc_html_e('Connect', 'cod-scale-bridge'); ?></strong>
                            <small><?php esc_html_e('Save and verify the store key.', 'cod-scale-bridge'); ?></small>
                        </div>
                    </li>
                    <li class="<?php echo ! empty($last_product_sync['completed_at']) ? 'is-complete' : (! empty($api_key) ? 'is-current' : ''); ?>">
                        <span aria-hidden="true">2</span>
                        <div>
                            <strong><?php esc_html_e('Sync products', 'cod-scale-bridge'); ?></strong>
                            <small><?php esc_html_e('Create reliable WooCommerce mappings.', 'cod-scale-bridge'); ?></small>
                        </div>
                    </li>
                    <li>
                        <span aria-hidden="true">3</span>
                        <div>
                            <strong><?php esc_html_e('Publish checkout', 'cod-scale-bridge'); ?></strong>
                            <small><?php esc_html_e('Add the Elementor widget or shortcode.', 'cod-scale-bridge'); ?></small>
                        </div>
                    </li>
                </ol>

                <form method="post" action="">
                    <?php wp_nonce_field(self::NONCE_SETTINGS, 'baha_ecom_nonce'); ?>
                    <div class="baha-ecom-primary-field">
                        <label for="baha_ecom_pairing_code"><?php esc_html_e('One-time connection code', 'cod-scale-bridge'); ?></label>
                        <input
                            type="text"
                            id="baha_ecom_pairing_code"
                            name="baha_ecom_pairing_code"
                            class="regular-text code"
                            placeholder="<?php echo ! empty($api_key) ? esc_attr__('Connected — leave blank to keep this connection', 'cod-scale-bridge') : 'CS-1234-ABCD-5678-EF90'; ?>"
                            autocomplete="off"
                            spellcheck="false"
                            autocapitalize="characters"
                        />
                        <p class="description"><?php esc_html_e('Generate it from this WordPress store in COD Scale. It expires after 15 minutes and can be used only by this site.', 'cod-scale-bridge'); ?></p>
                    </div>

                    <?php if ($is_configured) { ?>
                        <div class="baha-ecom-inline-success">
                            <strong><?php esc_html_e('Automatic sync is active.', 'cod-scale-bridge'); ?></strong>
                            <?php esc_html_e('Checkout design, fields, products, pixels, consent rules, and server-event settings are loaded from COD Scale. You do not need to configure them again in WordPress.', 'cod-scale-bridge'); ?>
                        </div>
                    <?php } ?>

                    <div class="baha-ecom-checkout-placement">
                        <h3><?php esc_html_e('WooCommerce checkout placement', 'cod-scale-bridge'); ?></h3>
                        <input type="hidden" name="baha_ecom_checkout_placement_present" value="1" />
                        <label>
                            <input
                                type="checkbox"
                                name="baha_ecom_product_page_checkout_enabled"
                                value="1"
                                <?php checked($product_page_checkout_enabled); ?>
                                <?php disabled(! $woocommerce_available || ! $is_configured); ?>
                            />
                            <strong><?php esc_html_e('Show COD Scale checkout on WooCommerce product pages', 'cod-scale-bridge'); ?></strong>
                        </label>
                        <p class="description"><?php esc_html_e('Adds the mapped COD form below the native product controls. Pages that already contain a COD Scale shortcode or Elementor widget are left unchanged.', 'cod-scale-bridge'); ?></p>

                        <label>
                            <input
                                type="checkbox"
                                name="baha_ecom_replace_woo_checkout_enabled"
                                value="1"
                                <?php checked($replace_woo_checkout_enabled); ?>
                                <?php disabled(! $woocommerce_available || ! $is_configured); ?>
                            />
                            <strong><?php esc_html_e('Replace the native WooCommerce checkout page with COD Scale Direct', 'cod-scale-bridge'); ?></strong>
                        </label>
                        <p class="description"><?php esc_html_e('Keeps the same checkout URL and preserves native payment/receipt endpoints. COD Scale falls back to the native checkout if the cart is empty, a product is not mapped, mirroring is unavailable, or store checkout is not enabled in COD Scale.', 'cod-scale-bridge'); ?></p>

                        <?php if (! $woocommerce_available || ! $is_configured) { ?>
                            <p class="baha-ecom-inline-warning"><?php esc_html_e('Connect COD Scale and activate WooCommerce before enabling automatic checkout placement.', 'cod-scale-bridge'); ?></p>
                        <?php } ?>
                    </div>

                    <details class="baha-ecom-advanced">
                        <summary><?php esc_html_e('Advanced connection settings', 'cod-scale-bridge'); ?></summary>
                        <div class="baha-ecom-advanced__body">
                            <label for="baha_ecom_connection_package"><?php esc_html_e('Manual connection package (legacy fallback)', 'cod-scale-bridge'); ?></label>
                            <textarea
                                id="baha_ecom_connection_package"
                                name="baha_ecom_connection_package"
                                class="large-text code"
                                rows="7"
                                placeholder="<?php esc_attr_e('Paste a complete JSON package only when COD Scale support asks you to', 'cod-scale-bridge'); ?>"
                                autocomplete="off"
                                spellcheck="false"
                            ></textarea>
                            <p class="description"><?php esc_html_e('This package contains credentials. Prefer the short one-time code above.', 'cod-scale-bridge'); ?></p>
                            <label for="baha_ecom_api_url"><?php esc_html_e('COD Scale API endpoint', 'cod-scale-bridge'); ?></label>
                            <input type="url" id="baha_ecom_api_url" name="baha_ecom_api_url" value="<?php echo esc_attr($api_url); ?>" class="regular-text code" placeholder="https://app.codscale.io/api/v1" />
                            <p class="description"><?php esc_html_e('Keep the production default unless COD Scale support gave you a staging or self-hosted endpoint.', 'cod-scale-bridge'); ?></p>
                            <label for="baha_ecom_adapter_mcp_secret"><?php esc_html_e('MCP Adapter Signing Secret', 'cod-scale-bridge'); ?></label>
                            <input type="password" id="baha_ecom_adapter_mcp_secret" name="baha_ecom_adapter_mcp_secret" value="" class="regular-text code" placeholder="<?php echo ! empty(get_option('baha_ecom_adapter_mcp_secret', '')) ? esc_attr__('Secret configured', 'cod-scale-bridge') : esc_attr__('Auto-configured from Bridge connection', 'cod-scale-bridge'); ?>" autocomplete="off" />
                            <p class="description"><?php esc_html_e('Used to authorize incoming COD Scale AI agent & MCP adapter operations. Auto-configured when connecting. Leave blank to keep the saved secret; disconnect clears both the bridge key and this secret.', 'cod-scale-bridge'); ?></p>
                            <label class="baha-ecom-clear-key">
                                <input type="checkbox" name="baha_ecom_clear_api_key" value="1" />
                                <?php esc_html_e('Disconnect this store and clear the saved key', 'cod-scale-bridge'); ?>
                            </label>
                        </div>
                    </details>

                    <p class="submit">
                        <input type="submit" name="baha_ecom_save_settings" class="button button-primary button-hero" value="<?php esc_attr_e('Save and verify connection', 'cod-scale-bridge'); ?>" />
                    </p>
                </form>
            </div>
            <?php } ?>

            <?php if ($active_section === 'qa') { ?>
            <div class="baha-ecom-card">
                <h2><?php esc_html_e('Usage', 'cod-scale-bridge'); ?></h2>
                <p><?php esc_html_e('Use product-backed checkout shortcodes after syncing WooCommerce products to COD Scale.', 'cod-scale-bridge'); ?></p>
                <div class="baha-ecom-shortcode-list">
                    <code class="baha-ecom-shortcode">[baha_checkout_form mode="product_page"]</code>
                    <code class="baha-ecom-shortcode">[baha_checkout_form mode="inline_checkout" baha_product_id="..."]</code>
                    <code class="baha-ecom-shortcode">[baha_checkout_form mode="inline_checkout" product_id="..."]</code>
                    <code class="baha-ecom-shortcode">[baha_checkout_form mode="manual_shortcode"]</code>
                </div>
                <p class="description"><?php esc_html_e('Use baha_product_id when possible. It is stable after product sync. Use product_id for WooCommerce product IDs.', 'cod-scale-bridge'); ?></p>
            </div>

            <div class="baha-ecom-card">
                <h2><?php esc_html_e('Launch QA Guide', 'cod-scale-bridge'); ?></h2>
                <p class="description"><?php esc_html_e('Use this matrix before publishing checkout pages.', 'cod-scale-bridge'); ?></p>
                <table class="baha-ecom-debug-table">
                    <tr>
                        <td><code>[baha_checkout_form]</code></td>
                        <td><?php esc_html_e('Uses SaaS placement settings and default product when configured.', 'cod-scale-bridge'); ?></td>
                    </tr>
                    <tr>
                        <td><code>[baha_checkout_form mode="manual_shortcode"]</code></td>
                        <td><?php esc_html_e('Always shows manual fallback fields for advanced testing.', 'cod-scale-bridge'); ?></td>
                    </tr>
                    <tr>
                        <td><code>inline_checkout + baha_product_id</code></td>
                        <td><?php esc_html_e('Uses the synced SaaS product directly and overrides dashboard default product.', 'cod-scale-bridge'); ?></td>
                    </tr>
                    <tr>
                        <td><code>inline_checkout + product_id</code></td>
                        <td><?php esc_html_e('Resolves WooCommerce product ID through COD Scale external mappings.', 'cod-scale-bridge'); ?></td>
                    </tr>
                    <tr>
                        <td><code>product_page</code></td>
                        <td><?php esc_html_e('Prefers the current WooCommerce product page context.', 'cod-scale-bridge'); ?></td>
                    </tr>
                    <tr>
                        <td><code>store_checkout</code></td>
                        <td><?php esc_html_e('Renders the COD Scale cart checkout when explicitly enabled; otherwise preserves the native WooCommerce checkout.', 'cod-scale-bridge'); ?></td>
                    </tr>
                </table>
                <p class="baha-ecom-inline-warning"><?php esc_html_e('LocalWP note: the active installed plugin folder can differ from this repository copy. After editing bridge files, replace the active LocalWP plugin files, clear schema cache, then retest checkout.', 'cod-scale-bridge'); ?></p>
            </div>

            <div class="baha-ecom-card">
                <h2><?php esc_html_e('Checkout Schema Tools', 'cod-scale-bridge'); ?></h2>
                <p class="description"><?php esc_html_e('Preview the SaaS checkout schema and clear the local schema cache after changing dashboard checkout settings.', 'cod-scale-bridge'); ?></p>
                <div class="baha-ecom-schema-controls">
                    <label>
                        <?php esc_html_e('Placement', 'cod-scale-bridge'); ?>
                        <select id="baha-schema-placement">
                            <option value="manual_shortcode"><?php esc_html_e('Manual shortcode', 'cod-scale-bridge'); ?></option>
                            <option value="inline_checkout"><?php esc_html_e('Inline checkout', 'cod-scale-bridge'); ?></option>
                            <option value="product_page"><?php esc_html_e('Product page', 'cod-scale-bridge'); ?></option>
                            <option value="store_checkout"><?php esc_html_e('Store checkout', 'cod-scale-bridge'); ?></option>
                        </select>
                    </label>
                    <label>
                        <?php esc_html_e('Baha product ID', 'cod-scale-bridge'); ?>
                        <input type="text" id="baha-schema-baha-product-id" class="small-text" placeholder="3" />
                    </label>
                    <label>
                        <?php esc_html_e('Woo product ID', 'cod-scale-bridge'); ?>
                        <input type="text" id="baha-schema-external-product-id" class="small-text" placeholder="11" />
                    </label>
                </div>
                <p class="submit">
                    <button type="button" class="button button-secondary" id="baha-preview-schema" <?php echo ! $is_configured ? 'disabled' : ''; ?>>
                        <?php esc_html_e('Preview Checkout Schema', 'cod-scale-bridge'); ?>
                    </button>
                    <button type="button" class="button button-secondary" id="baha-clear-schema-cache" <?php echo ! $is_configured ? 'disabled' : ''; ?>>
                        <?php esc_html_e('Clear Schema Cache', 'cod-scale-bridge'); ?>
                    </button>
                </p>
                <div id="baha-schema-tools-result" class="baha-ecom-notice" style="display:none;"></div>
            </div>
            <?php } ?>

            <?php if ($active_section === 'sync') { ?>
            <div class="baha-ecom-card">
                <h2><?php esc_html_e('Product Sync', 'cod-scale-bridge'); ?></h2>
                <p class="description"><?php esc_html_e('Catalog changes synchronize in the background when WooCommerce Action Scheduler and site cron are running. This button is a manual recovery scan. Products missing from a partial scan are never automatically deleted.', 'cod-scale-bridge'); ?></p>
                <?php $catalog_health = Baha_Ecom_Catalog_Worker::health(); ?>
                <p><?php echo esc_html($catalog_health['scheduler_available'] ? __('Background scheduler is available. Catalog upserts do not yet certify native WooCommerce order import or deleted-product reconciliation.', 'cod-scale-bridge') : __('Background synchronization is unavailable. Check WooCommerce Action Scheduler and site cron; use manual recovery meanwhile.', 'cod-scale-bridge')); ?></p>
                <?php if (! empty($catalog_health['scan_completed_at'])) { ?>
                <p><?php esc_html_e('Last background catalog traversal', 'cod-scale-bridge'); ?>: <code><?php echo esc_html(gmdate('c', (int) $catalog_health['scan_completed_at'])); ?></code></p>
                <?php } ?>
                <?php if (! empty($last_product_sync['completed_at'])) { ?>
                    <p class="baha-ecom-sync-status">
                        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                        <strong><?php esc_html_e('Last complete sync', 'cod-scale-bridge'); ?>:</strong>
                        <code><?php echo esc_html((string) $last_product_sync['completed_at']); ?></code>
                        <span>
                            <?php
                            printf(
                                /* translators: %d: number of WooCommerce products */
                                esc_html__('%d WooCommerce products', 'cod-scale-bridge'),
                                absint($last_product_sync['total'] ?? 0)
                            );
                            ?>
                        </span>
                    </p>
                <?php } else { ?>
                    <p class="baha-ecom-inline-warning"><?php esc_html_e('No complete catalog sync has been recorded yet.', 'cod-scale-bridge'); ?></p>
                <?php } ?>
                <?php if (! $woocommerce_available) { ?>
                    <p class="baha-ecom-inline-warning"><?php esc_html_e('WooCommerce is not active, so product sync is disabled.', 'cod-scale-bridge'); ?></p>
                <?php } ?>
                <p class="submit">
                    <button type="button" class="button button-primary" id="baha-sync-products" <?php echo (! $is_configured || ! $woocommerce_available) ? 'disabled' : ''; ?>>
                        <?php esc_html_e('Run complete product sync', 'cod-scale-bridge'); ?>
                    </button>
                </p>
                <div id="baha-product-sync-result" class="baha-ecom-notice" style="display:none;"></div>
            </div>
            <?php } ?>

            <?php if ($active_section === 'health') { ?>
            <div class="baha-ecom-card baha-ecom-status">
                <h2><?php esc_html_e('Connection Health', 'cod-scale-bridge'); ?></h2>
                <p class="description"><?php esc_html_e('Verify server-to-server mapping and confirm WordPress never exposes the saved API key to the browser.', 'cod-scale-bridge'); ?></p>
                <table class="baha-ecom-status-table">
                    <tr>
                        <td><?php esc_html_e('API URL', 'cod-scale-bridge'); ?></td>
                        <td><span class="baha-ecom-badge baha-ecom-badge--ok"><?php esc_html_e('Production endpoint ready', 'cod-scale-bridge'); ?></span></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e('API Key', 'cod-scale-bridge'); ?></td>
                        <td><?php echo ! empty($api_key) ? '<span class="baha-ecom-badge baha-ecom-badge--ok">Set</span>' : '<span class="baha-ecom-badge baha-ecom-badge--missing">Not set</span>'; ?></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e('Version', 'cod-scale-bridge'); ?></td>
                        <td><code><?php echo esc_html(BAHA_ECOM_BRIDGE_VERSION); ?></code></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e('WooCommerce', 'cod-scale-bridge'); ?></td>
                        <td><?php echo $woocommerce_available ? '<span class="baha-ecom-badge baha-ecom-badge--ok">'.esc_html__('Available', 'cod-scale-bridge').'</span>' : '<span class="baha-ecom-badge baha-ecom-badge--missing">'.esc_html__('Not active', 'cod-scale-bridge').'</span>'; ?></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e('Order status sync', 'cod-scale-bridge'); ?></td>
                        <td>
                            <?php if (($status_sync_health['status'] ?? '') === 'healthy') { ?>
                                <span class="baha-ecom-badge baha-ecom-badge--ok"><?php esc_html_e('Healthy', 'cod-scale-bridge'); ?></span>
                            <?php } elseif (! empty($status_sync_health['attempted_at'])) { ?>
                                <span class="baha-ecom-badge baha-ecom-badge--missing"><?php echo esc_html(ucfirst((string) ($status_sync_health['status'] ?? 'Needs attention'))); ?></span>
                            <?php } else { ?>
                                <span class="baha-ecom-badge baha-ecom-badge--missing"><?php esc_html_e('Waiting for first sync', 'cod-scale-bridge'); ?></span>
                            <?php } ?>
                            <?php if (! empty($status_sync_health['attempted_at'])) { ?>
                                <code><?php echo esc_html((string) $status_sync_health['attempted_at']); ?></code>
                            <?php } ?>
                        </td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e('Dashboard SSO', 'cod-scale-bridge'); ?></td>
                        <td><?php echo ($is_configured && $embed_credential_id !== '' && $has_embed_private_key) ? '<span class="baha-ecom-badge baha-ecom-badge--ok">'.esc_html__('Secure one-click sign-in ready', 'cod-scale-bridge').'</span>' : '<span class="baha-ecom-badge baha-ecom-badge--missing">'.esc_html__('Generate and paste a fresh one-time connection code', 'cod-scale-bridge').'</span>'; ?></td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="button" class="button button-primary" id="baha-test-connection" <?php echo ! $is_configured ? 'disabled' : ''; ?>><?php esc_html_e('Test Connection', 'cod-scale-bridge'); ?></button>
                    <button type="button" class="button button-secondary" id="baha-sync-order-statuses" <?php echo ! $is_configured ? 'disabled' : ''; ?>><?php esc_html_e('Sync order statuses now', 'cod-scale-bridge'); ?></button>
                    <a class="button button-secondary" href="<?php echo esc_url(admin_url('admin.php?page='.self::MENU_SLUG_DASHBOARD)); ?>"><?php esc_html_e('Open Store Workspace', 'cod-scale-bridge'); ?></a>
                </p>
                <div id="baha-connection-result" class="baha-ecom-notice" style="display:none;"></div>
                <div id="baha-order-sync-result" class="baha-ecom-notice" style="display:none;"></div>
                <p class="baha-ecom-inline-warning"><?php esc_html_e('The Store Workspace page generates a fresh one-time sign-in link and opens COD Scale securely in a new tab.', 'cod-scale-bridge'); ?></p>
            </div>
            <?php } ?>
        </div>
        <?php
    }

    private function is_woocommerce_available()
    {
        return class_exists('WooCommerce') && function_exists('wc_get_products') && function_exists('wc_get_product');
    }

    /**
     * Validate a one-time package before persisting any of its secrets.
     *
     * @return array|null
     */
    private function parse_connection_package($raw_package)
    {
        $package = json_decode((string) $raw_package, true);
        $sso = is_array($package) ? ($package['dashboard_sso'] ?? null) : null;
        $api_url = is_array($package) ? Baha_Ecom_Api::normalize_base_url((string) ($package['api_url'] ?? '')) : '';
        $api_key = is_array($package) ? trim((string) ($package['api_key'] ?? '')) : '';

        if (! is_array($package)
            || (int) ($package['version'] ?? 0) !== 1
            || ($package['adapter'] ?? '') !== 'wordpress'
            || ! $this->is_valid_api_url($api_url)
            || $api_url === ''
            || preg_match('/^baha_(live|test)_[a-f0-9]{40}$/', $api_key) !== 1
            || ! is_array($sso)
            || ! preg_match('/^bec_live_[A-Za-z0-9_-]{16,}$/', (string) ($sso['credential_id'] ?? ''))
            || ! preg_match('/^[1-9][0-9]*$/', (string) ($sso['tenant_user_id'] ?? ''))
            || ($sso['adapter'] ?? '') !== 'wordpress'
            || ($sso['algorithm'] ?? '') !== 'ed25519-v1'
            || ($sso['kty'] ?? '') !== 'OKP'
            || ($sso['crv'] ?? '') !== 'Ed25519'
            || preg_match('/^[A-Za-z0-9_-]{43}$/', (string) ($sso['d'] ?? '')) !== 1
            || preg_match('/^[A-Za-z0-9_-]{43}$/', (string) ($sso['x'] ?? '')) !== 1) {
            return null;
        }

        $package['api_url'] = $api_url;
        $package['api_key'] = $api_key;

        return $package;
    }

    private function is_valid_api_url($api_url)
    {
        if ($api_url === '') {
            return true;
        }

        $parts = wp_parse_url($api_url);

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return in_array($scheme, ['http', 'https'], true) && ! empty($parts['host']);
    }

    private function normalize_woo_product($product)
    {
        return (new Baha_Ecom_Woo_Catalog())->normalize($product);
    }

    private function persist_product_mappings($mappings)
    {
        (new Baha_Ecom_Woo_Catalog())->persist_mappings($mappings);
    }
}
