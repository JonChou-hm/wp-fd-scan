<?php
/**
 * Plugin Name: SeeItOnYou AI Try-On for WooCommerce
 * Description: Connects your WooCommerce store to the SeeItOnYou dashboard and adds the AI try-on button to product pages.
 * Version: 1.0.4
 * Author: SeeItOnYou
 * Requires at least: 6.4
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * Text Domain: seeitonyou
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 8.0
 * WC tested up to: 9.8
 */

if (!defined('ABSPATH')) {
    exit;
}

const SIOY_WC_VERSION = '1.0.4';
const SIOY_WC_TRYON_BLOCK = 'seeitonyou/try-on';
const SIOY_WC_DEFAULT_API_BASE = 'https://app.seeitonyou.com';

// Privacy policy suggestions + personal data export/erase handlers.
require_once __DIR__ . '/includes/privacy.php';

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 * Must run before WooCommerce initializes features.
 */
add_action('before_woocommerce_init', function (): void {
    if (!class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        return;
    }
    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
        'custom_order_tables',
        __FILE__,
        true
    );
});

function sioy_wc_default_secret(): string {
    $secret = get_option('sioy_wc_storefront_secret');
    if (!$secret) {
        $secret = wp_generate_password(48, false, false);
        update_option('sioy_wc_storefront_secret', $secret, false);
    }
    return (string) $secret;
}

register_activation_hook(__FILE__, function (): void {
    sioy_wc_default_secret();
    if (!wp_next_scheduled('sioy_wc_catalog_sync_event')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'sioy_wc_catalog_sync_event');
    }
});

register_deactivation_hook(__FILE__, function (): void {
    sioy_wc_disconnect_store(true);
    wp_clear_scheduled_hook('sioy_wc_catalog_sync_event');
});

add_action('sioy_wc_catalog_sync_event', function (): void {
    // complete=true lets the backend prune products deleted while it was unreachable.
    sioy_wc_push_catalog_to_backend(true);
});

add_action('admin_init', function (): void {
    register_setting('sioy_wc_settings', 'sioy_wc_auto_insert', [
        'type' => 'string',
        'sanitize_callback' => function ($value): string {
            return $value === 'yes' ? 'yes' : 'no';
        },
        'default' => 'yes',
    ]);
});

add_action('admin_notices', function (): void {
    if (sioy_wc_woocommerce_active()) {
        return;
    }
    if (!current_user_can('activate_plugins')) {
        return;
    }
    printf(
        '<div class="notice notice-error"><p>%s</p></div>',
        esc_html__('SeeItOnYou AI Try-On requires WooCommerce to be installed and active. The plugin is paused until WooCommerce is activated.', 'seeitonyou')
    );
});

// WordPress.org auto-loads translations for the plugin slug since WP 4.6.
// Do not call load_plugin_textdomain() here.

add_action('load-woocommerce_page_seeitonyou-woocommerce', function (): void {
    if (empty($_GET['sioy_connected'])) {
        return;
    }
    // The dashboard only sends a completion flag; the session token stays in
    // WordPress options so it never travels through URLs, logs, or referers.
    $pending = trim((string) get_option('sioy_wc_pending_session', ''));
    if ($pending === '' && !empty($_GET['sioy_session'])) {
        // Back-compat with dashboards that still append the session token.
        $pending = sanitize_text_field(wp_unslash($_GET['sioy_session']));
    }
    if ($pending !== '') {
        sioy_wc_finalize_connection($pending);
    } else {
        sioy_wc_add_notice('error', __('No pending SeeItOnYou connect session was found. Start the connect flow again.', 'seeitonyou'));
    }
    wp_safe_redirect(admin_url('admin.php?page=seeitonyou-woocommerce'));
    exit;
});

add_action('admin_post_sioy_wc_connect', function (): void {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('Unauthorized', 'seeitonyou'));
    }
    check_admin_referer('sioy_wc_connect');
    sioy_wc_start_dashboard_connect();
});

add_action('admin_post_sioy_wc_open_dashboard', function (): void {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('Unauthorized', 'seeitonyou'));
    }
    check_admin_referer('sioy_wc_open_dashboard');
    $path = isset($_GET['path']) ? sanitize_text_field(wp_unslash((string) $_GET['path'])) : '';
    sioy_wc_open_dashboard($path);
});

add_action('admin_post_sioy_wc_disconnect', function (): void {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('Unauthorized', 'seeitonyou'));
    }
    check_admin_referer('sioy_wc_disconnect');
    sioy_wc_disconnect_store();
    wp_safe_redirect(admin_url('admin.php?page=seeitonyou-woocommerce&disconnected=1'));
    exit;
});

add_action('admin_menu', function (): void {
    add_submenu_page(
        'woocommerce',
        'SeeItOnYou',
        'SeeItOnYou',
        'manage_woocommerce',
        'seeitonyou-woocommerce',
        'sioy_wc_render_settings_page'
    );
});

add_action('admin_enqueue_scripts', function (string $hook): void {
    if ($hook !== 'woocommerce_page_seeitonyou-woocommerce') {
        return;
    }
    wp_enqueue_style(
        'seeitonyou-woocommerce-admin',
        plugins_url('assets/seeitonyou-woocommerce-admin.css', __FILE__),
        [],
        SIOY_WC_VERSION
    );
});

function sioy_wc_api_base(): string {
    return untrailingslashit(SIOY_WC_DEFAULT_API_BASE);
}

function sioy_wc_woocommerce_active(): bool {
    return class_exists('WooCommerce');
}

/**
 * Admin notices that survive redirects (unlike add_settings_error, which lives
 * in a per-request global and is lost when the connect flow redirects).
 */
function sioy_wc_add_notice(string $type, string $message): void {
    $notices = get_transient('sioy_wc_admin_notices');
    if (!is_array($notices)) {
        $notices = [];
    }
    $notices[] = ['type' => $type, 'message' => $message];
    set_transient('sioy_wc_admin_notices', $notices, 5 * MINUTE_IN_SECONDS);
}

function sioy_wc_render_notices(): void {
    $notices = get_transient('sioy_wc_admin_notices');
    if (!is_array($notices) || !$notices) {
        return;
    }
    delete_transient('sioy_wc_admin_notices');
    foreach ($notices as $notice) {
        if (!is_array($notice) || empty($notice['message'])) {
            continue;
        }
        $type = in_array($notice['type'] ?? '', ['success', 'error', 'warning', 'info'], true)
            ? $notice['type']
            : 'info';
        printf(
            '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr($type),
            esc_html($notice['message'])
        );
    }
}

function sioy_wc_dashboard_url(): string {
    return sioy_wc_api_base() . '/dashboard';
}

/**
 * WordPress admin identity — used for connect auto-provision and dashboard SSO.
 */
function sioy_wc_wp_admin_contact(): array {
    $current_user = wp_get_current_user();
    $admin_email = ($current_user && !empty($current_user->user_email))
        ? $current_user->user_email
        : (string) get_option('admin_email', '');
    $admin_name = ($current_user && !empty($current_user->display_name))
        ? $current_user->display_name
        : '';

    return [
        'email' => sanitize_email($admin_email),
        'name' => sanitize_text_field($admin_name),
    ];
}

/**
 * Plain portal URL with ?store= (no SSO). Used as fallback when SSO mint fails.
 */
function sioy_wc_dashboard_plain_link(string $path = ''): string {
    $url = sioy_wc_dashboard_url() . $path;
    $shop_domain = trim((string) get_option('sioy_wc_shop_domain', ''));
    if ($shop_domain === '') {
        $shop_domain = 'woocommerce:' . sioy_wc_shop_host();
    }
    return add_query_arg('store', rawurlencode($shop_domain), $url);
}

/**
 * Dashboard deep link. When connected, routes through a WordPress handoff that
 * mints a one-time SSO URL so the merchant is signed into the portal automatically
 * (same behaviour as Shopify / BigCommerce "Open dashboard").
 */
function sioy_wc_dashboard_link(string $path = ''): string {
    if (sioy_wc_is_connected()) {
        return wp_nonce_url(
            admin_url('admin-post.php?action=sioy_wc_open_dashboard&path=' . rawurlencode($path)),
            'sioy_wc_open_dashboard'
        );
    }

    return sioy_wc_dashboard_plain_link($path);
}

/**
 * Request a portal SSO URL from the API (authenticated with the store sync token).
 */
function sioy_wc_fetch_dashboard_sso_url(string $path = ''): ?string {
    $token = sioy_wc_sync_token();
    if ($token === '') {
        return null;
    }

    $contact = sioy_wc_wp_admin_contact();
    $dashboard_path = $path !== '' ? '/dashboard' . $path : '/dashboard';

    $response = wp_remote_post(sioy_wc_api_base() . '/platform/woocommerce/dashboard-sso', [
        'timeout' => 20,
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $token,
        ],
        'body' => wp_json_encode([
            'adminEmail' => $contact['email'],
            'adminName' => $contact['name'],
            'path' => $dashboard_path,
        ]),
    ]);

    if (is_wp_error($response)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($code < 200 || $code >= 300 || empty($body['dashboardSsoUrl'])) {
        return null;
    }

    return (string) $body['dashboardSsoUrl'];
}

/** Redirect the merchant into the portal, signing them in via SSO when possible. */
function sioy_wc_open_dashboard(string $path = ''): void {
    $sso_url = sioy_wc_fetch_dashboard_sso_url($path);
    if ($sso_url) {
        sioy_wc_redirect_external($sso_url);
    }

    // Fallback if SSO could not be minted (e.g. API unreachable).
    sioy_wc_redirect_external(sioy_wc_dashboard_plain_link($path));
}

function sioy_wc_sync_token(): string {
    return trim((string) get_option('sioy_wc_sync_token', ''));
}

function sioy_wc_is_connected(): bool {
    return sioy_wc_sync_token() !== '';
}

function sioy_wc_shop_host(): string {
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    return strtolower(preg_replace('/^www\./', '', (string) $host));
}

function sioy_wc_settings_page_url(): string {
    return admin_url('admin.php?page=seeitonyou-woocommerce');
}

/**
 * Redirect to the SeeItOnYou dashboard (external). wp_safe_redirect() only allows
 * same-host URLs and silently falls back to wp-admin when blocked.
 */
function sioy_wc_redirect_external(string $url, string $redirect_by = 'SeeItOnYou'): void {
    $url = esc_url_raw($url);
    $expected_host = wp_parse_url(sioy_wc_api_base(), PHP_URL_HOST);
    $target_host = wp_parse_url($url, PHP_URL_HOST);
    $scheme = wp_parse_url($url, PHP_URL_SCHEME);

    if (
        !$url
        || $scheme !== 'https'
        || !$target_host
        || !$expected_host
        || strtolower((string) $target_host) !== strtolower((string) $expected_host)
    ) {
        wp_die(esc_html__('Invalid SeeItOnYou redirect URL.', 'seeitonyou'));
    }

    wp_redirect($url, 302, $redirect_by);
    exit;
}

function sioy_wc_start_dashboard_connect(): void {
    $contact = sioy_wc_wp_admin_contact();

    $payload = [
        'shopUrl' => home_url(),
        'shopName' => get_bloginfo('name'),
        'storefrontSecret' => sioy_wc_default_secret(),
        'returnUrl' => sioy_wc_settings_page_url(),
        'pluginVersion' => SIOY_WC_VERSION,
        'adminEmail' => $contact['email'],
        'adminName' => $contact['name'],
    ];

    $response = wp_remote_post(sioy_wc_api_base() . '/platform/woocommerce/connect/start', [
        'timeout' => 20,
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ],
        'body' => wp_json_encode($payload),
    ]);

    if (is_wp_error($response)) {
        wp_die(esc_html__('Could not start SeeItOnYou connection: ', 'seeitonyou') . esc_html($response->get_error_message()));
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($code < 200 || $code >= 300 || empty($body['connectUrl'])) {
        $message = is_array($body) && !empty($body['error']) ? $body['error'] : __('Unexpected response from SeeItOnYou.', 'seeitonyou');
        wp_die(esc_html__('Could not start SeeItOnYou connection: ', 'seeitonyou') . esc_html($message));
    }

    // Store the pending session so the dashboard can verify site ownership via
    // /connect-challenge and so the return redirect does not need the token.
    if (!empty($body['sessionToken'])) {
        update_option('sioy_wc_pending_session', sanitize_text_field($body['sessionToken']), false);
    }

    sioy_wc_redirect_external($body['connectUrl']);
}

function sioy_wc_finalize_connection(string $session_token): void {
    if ($session_token === '') {
        return;
    }

    $response = wp_remote_get(
        sioy_wc_api_base() . '/platform/woocommerce/connect/status?session=' . rawurlencode($session_token),
        ['timeout' => 20, 'headers' => ['Accept' => 'application/json']]
    );

    if (is_wp_error($response)) {
        sioy_wc_add_notice('error', sprintf(
            /* translators: %s: error message */
            __('Could not confirm the SeeItOnYou connection: %s', 'seeitonyou'),
            $response->get_error_message()
        ));
        return;
    }

    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if (!is_array($body) || ($body['status'] ?? '') !== 'completed' || empty($body['syncToken'])) {
        $status = is_array($body) ? (string) ($body['status'] ?? '') : '';
        if (in_array($status, ['expired', 'not_found'], true)) {
            delete_option('sioy_wc_pending_session');
        }
        $message = is_array($body) && !empty($body['error'])
            ? $body['error']
            : __('Connection is not ready yet. Start the connect flow again if this keeps happening.', 'seeitonyou');
        sioy_wc_add_notice('error', $message);
        return;
    }

    update_option('sioy_wc_sync_token', sanitize_text_field($body['syncToken']), false);
    update_option('sioy_wc_connected_at', current_time('mysql'), false);
    // Track who connected so privacy erase only clears site data for that admin.
    $contact = sioy_wc_wp_admin_contact();
    if ($contact['email'] !== '') {
        update_option('sioy_wc_connected_admin_email', $contact['email'], false);
    }
    if (!empty($body['shopDomain'])) {
        update_option('sioy_wc_shop_domain', sanitize_text_field($body['shopDomain']), false);
    }
    delete_option('sioy_wc_pending_session');

    sioy_wc_pull_dashboard_settings();
    sioy_wc_pull_tryon_products_from_dashboard();
    sioy_wc_push_catalog_to_backend(true);

    sioy_wc_add_notice(
        'success',
        __('Connected to SeeItOnYou. Product sync and storefront settings are now managed from your dashboard.', 'seeitonyou')
    );
}

function sioy_wc_disconnect_store(bool $silent = false): void {
    $token = sioy_wc_sync_token();
    $api_ok = true;
    if ($token !== '') {
        $response = wp_remote_post(sioy_wc_api_base() . '/platform/woocommerce/disconnect', [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ],
        ]);
        $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $api_ok = $code >= 200 && $code < 300;
    }

    delete_option('sioy_wc_sync_token');
    delete_option('sioy_wc_connected_at');
    delete_option('sioy_wc_shop_domain');
    delete_option('sioy_wc_pending_session');
    delete_option('sioy_wc_connected_admin_email');
    // Rotate the storefront secret on the next connect. Safe here because the
    // storefront button stops rendering once the sync token is gone.
    delete_option('sioy_wc_storefront_secret');

    if ($silent) {
        return;
    }

    if ($api_ok) {
        sioy_wc_add_notice('success', __('Store disconnected from SeeItOnYou.', 'seeitonyou'));
    } else {
        sioy_wc_add_notice('warning', __('Store disconnected locally, but SeeItOnYou could not be reached. If this store still appears in your dashboard, disconnect it there too.', 'seeitonyou'));
    }
}

const SIOY_WC_SYNC_BATCH_SIZE = 100;

function sioy_wc_record_sync_result(bool $ok, string $error = ''): void {
    update_option('sioy_wc_last_sync_at', current_time('mysql'), false);
    update_option('sioy_wc_last_sync_error', $ok ? '' : $error, false);
    if (!$ok && $error !== '') {
        error_log('SeeItOnYou catalog sync failed: ' . $error);
    }
}

/** Returns an empty string on success, or an error message on failure. */
function sioy_wc_post_sync_catalog(array $body, int $timeout = 30): string {
    $response = wp_remote_post(sioy_wc_api_base() . '/platform/woocommerce/sync-catalog', [
        'timeout' => $timeout,
        'headers' => [
            'Authorization' => 'Bearer ' . sioy_wc_sync_token(),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ],
        'body' => wp_json_encode($body),
    ]);

    if (is_wp_error($response)) {
        return $response->get_error_message();
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code < 200 || $code >= 300) {
        return 'HTTP ' . $code . ': ' . substr((string) wp_remote_retrieve_body($response), 0, 200);
    }
    return '';
}

function sioy_wc_push_catalog_to_backend(bool $complete = false): bool {
    if (!sioy_wc_is_connected() || !sioy_wc_woocommerce_active()) {
        return false;
    }

    // Page through the catalog so large stores don't exhaust memory or hit the
    // request timeout. Pruning of stale products happens in a final lightweight
    // request that lists every live product ID.
    $all_ids = [];
    $page = 1;
    do {
        $query = new WC_Product_Query([
            'limit' => SIOY_WC_SYNC_BATCH_SIZE,
            'page' => $page,
            'status' => ['publish', 'private', 'draft'],
            'return' => 'objects',
            'orderby' => 'ID',
            'order' => 'ASC',
        ]);
        $batch = $query->get_products();
        if (!$batch) {
            break;
        }

        $products = [];
        foreach ($batch as $product) {
            $products[] = sioy_wc_product_payload($product);
            $all_ids[] = (string) $product->get_id();
        }

        $result = sioy_wc_post_sync_catalog(['products' => $products, 'complete' => false]);
        if ($result !== '') {
            sioy_wc_record_sync_result(false, $result);
            return false;
        }

        $page++;
    } while (count($batch) === SIOY_WC_SYNC_BATCH_SIZE);

    if ($complete) {
        $result = sioy_wc_post_sync_catalog([
            'products' => [],
            'complete' => true,
            'activeProductIds' => $all_ids,
        ], 20);
        if ($result !== '') {
            sioy_wc_record_sync_result(false, $result);
            return false;
        }
    }

    sioy_wc_record_sync_result(true);
    return true;
}

function sioy_wc_push_product_delete(int $product_id): void {
    if (!sioy_wc_is_connected()) {
        return;
    }

    wp_remote_post(sioy_wc_api_base() . '/platform/woocommerce/sync-catalog', [
        'timeout' => 15,
        'headers' => [
            'Authorization' => 'Bearer ' . sioy_wc_sync_token(),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ],
        'body' => wp_json_encode(['deletedProductId' => (string) $product_id]),
    ]);
}

function sioy_wc_pull_dashboard_settings(): bool {
    $token = sioy_wc_sync_token();
    if ($token === '') {
        return false;
    }

    $response = wp_remote_get(sioy_wc_api_base() . '/platform/woocommerce/settings', [
        'timeout' => 15,
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ],
    ]);

    if (is_wp_error($response)) {
        return false;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($code < 200 || $code >= 300 || !is_array($body)) {
        return false;
    }

    if (!empty($body['buttonText'])) {
        update_option('sioy_wc_button_text', sanitize_text_field($body['buttonText']));
    }
    if (!empty($body['buttonColor'])) {
        update_option('sioy_wc_button_color', sanitize_hex_color($body['buttonColor']));
    }
    if (!empty($body['buttonTextColor'])) {
        update_option('sioy_wc_button_text_color', sanitize_hex_color($body['buttonTextColor']));
    }
    if (!empty($body['buttonHoverColor'])) {
        update_option('sioy_wc_button_hover_color', sanitize_hex_color($body['buttonHoverColor']));
    }
    if (!empty($body['buttonGradientFrom'])) {
        update_option('sioy_wc_button_gradient_from', sanitize_hex_color($body['buttonGradientFrom']));
    }
    if (!empty($body['buttonGradientTo'])) {
        update_option('sioy_wc_button_gradient_to', sanitize_hex_color($body['buttonGradientTo']));
    }
    if (array_key_exists('buttonGradientEnabled', $body)) {
        update_option('sioy_wc_button_gradient_enabled', $body['buttonGradientEnabled'] ? 'yes' : 'no');
    }
    if (array_key_exists('buttonShadowEnabled', $body)) {
        update_option('sioy_wc_button_shadow_enabled', $body['buttonShadowEnabled'] ? 'yes' : 'no');
    }
    if (array_key_exists('buttonGlowOnHover', $body)) {
        update_option('sioy_wc_button_glow_on_hover', $body['buttonGlowOnHover'] ? 'yes' : 'no');
    }
    if (array_key_exists('buttonBorderAnimation', $body)) {
        update_option('sioy_wc_button_border_animation', $body['buttonBorderAnimation'] ? 'yes' : 'no');
    }
    if (array_key_exists('buttonGlassEffect', $body)) {
        update_option('sioy_wc_button_glass_effect', $body['buttonGlassEffect'] ? 'yes' : 'no');
    }
    if (array_key_exists('buttonBlurBackground', $body)) {
        update_option('sioy_wc_button_blur_background', $body['buttonBlurBackground'] ? 'yes' : 'no');
    }
    if (array_key_exists('buttonDepthEffect', $body)) {
        update_option('sioy_wc_button_depth_effect', $body['buttonDepthEffect'] ? 'yes' : 'no');
    }
    if (isset($body['buttonBorderRadius'])) {
        update_option('sioy_wc_button_border_radius', absint($body['buttonBorderRadius']));
    }
    if (!empty($body['displayName'])) {
        update_option('sioy_wc_store_label', sanitize_text_field($body['displayName']));
    }

    sioy_wc_pull_tryon_products_from_dashboard();

    return true;
}

function sioy_wc_apply_dashboard_tryon_product(array $item): bool {
    if (!sioy_wc_woocommerce_active()) {
        return false;
    }
    $product_id = absint($item['id'] ?? 0);
    if ($product_id <= 0) {
        return false;
    }

    $product = wc_get_product($product_id);
    if (!$product) {
        return false;
    }

    $enabled = !empty($item['tryonEnabled']);
    $product->update_meta_data('_sioy_tryon_enabled', $enabled ? 'yes' : 'no');

    if (array_key_exists('tryonCategory', $item)) {
        $product->update_meta_data(
            '_sioy_tryon_category',
            sanitize_text_field((string) $item['tryonCategory'])
        );
    }
    if (array_key_exists('garmentPhotoType', $item)) {
        $product->update_meta_data(
            '_sioy_garment_photo_type',
            sanitize_text_field((string) $item['garmentPhotoType'])
        );
    }
    if (array_key_exists('tryonImageUrl', $item)) {
        $product->update_meta_data(
            '_sioy_tryon_image_url',
            esc_url_raw((string) $item['tryonImageUrl'])
        );
    }
    if (array_key_exists('tryonVariantImages', $item) && is_array($item['tryonVariantImages'])) {
        $product->update_meta_data(
            '_sioy_tryon_variant_images',
            wp_json_encode($item['tryonVariantImages'])
        );
    }

    $product->save();
    return $enabled;
}

function sioy_wc_pull_tryon_products_from_dashboard(): int {
    $token = sioy_wc_sync_token();
    if ($token === '') {
        return 0;
    }

    $response = wp_remote_get(sioy_wc_api_base() . '/platform/woocommerce/tryon-products', [
        'timeout' => 20,
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ],
    ]);

    if (is_wp_error($response)) {
        return 0;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($code < 200 || $code >= 300 || !is_array($body) || !isset($body['products']) || !is_array($body['products'])) {
        return 0;
    }

    $enabled_count = 0;
    foreach ($body['products'] as $item) {
        if (!is_array($item)) {
            continue;
        }
        if (sioy_wc_apply_dashboard_tryon_product($item)) {
            $enabled_count++;
        }
    }

    return $enabled_count;
}

function sioy_wc_maybe_pull_tryon_products_from_dashboard(): void {
    if (!sioy_wc_is_connected()) {
        return;
    }
    if (get_transient('sioy_wc_tryon_meta_pulled')) {
        return;
    }

    sioy_wc_pull_tryon_products_from_dashboard();
    set_transient('sioy_wc_tryon_meta_pulled', 1, 2 * MINUTE_IN_SECONDS);
}

function sioy_wc_render_settings_page(): void {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }

    $connected = sioy_wc_is_connected();
    if ($connected) {
        sioy_wc_pull_dashboard_settings();
    }

    $auto_insert = get_option('sioy_wc_auto_insert', 'yes');
    $store_label = esc_html(get_option('sioy_wc_store_label', get_bloginfo('name')));
    $connected_at = esc_html((string) get_option('sioy_wc_connected_at', ''));
    $last_sync_at = esc_html((string) get_option('sioy_wc_last_sync_at', ''));
    $last_sync_error = (string) get_option('sioy_wc_last_sync_error', '');
    $dashboard_url = esc_url(sioy_wc_dashboard_link());
    $products_url = esc_url(sioy_wc_dashboard_link('/products'));
    ?>
    <div class="wrap sioy-wc-admin">
        <div class="sioy-wc-admin__header">
            <h1 class="sioy-wc-admin__title">SeeItOnYou</h1>
            <p class="sioy-wc-admin__subtitle">
                <?php esc_html_e('AI virtual try-on for your WooCommerce store. Products, billing, and analytics live in your SeeItOnYou dashboard.', 'seeitonyou'); ?>
            </p>
        </div>

        <?php sioy_wc_render_notices(); ?>
        <?php settings_errors('sioy_wc_settings'); ?>

        <?php if ($connected && $last_sync_error !== '') : ?>
            <div class="notice notice-warning">
                <p>
                    <?php
                    printf(
                        /* translators: 1: last sync time, 2: error message */
                        esc_html__('The last catalog sync failed%1$s: %2$s', 'seeitonyou'),
                        $last_sync_at ? ' (' . esc_html($last_sync_at) . ')' : '',
                        esc_html($last_sync_error)
                    );
                    ?>
                </p>
            </div>
        <?php endif; ?>

        <?php if (!$connected) : ?>
            <div class="sioy-wc-admin__card">
                <div class="sioy-wc-admin__status">
                    <span class="sioy-wc-admin__status-dot sioy-wc-admin__status-dot--offline" aria-hidden="true"></span>
                    <div class="sioy-wc-admin__status-body">
                        <p class="sioy-wc-admin__status-label"><?php esc_html_e('Not connected', 'seeitonyou'); ?></p>
                        <p class="sioy-wc-admin__status-meta">
                            <?php esc_html_e("Link this store to your SeeItOnYou account. You'll manage try-on products from the dashboard — this plugin adds the storefront button and keeps everything in sync automatically.", 'seeitonyou'); ?>
                        </p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <?php wp_nonce_field('sioy_wc_connect'); ?>
                            <input type="hidden" name="action" value="sioy_wc_connect" />
                            <button type="submit" class="sioy-wc-admin__btn-primary button-hero">
                                <?php esc_html_e('Connect to SeeItOnYou', 'seeitonyou'); ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php else : ?>
            <div class="sioy-wc-admin__card">
                <div class="sioy-wc-admin__status">
                    <span class="sioy-wc-admin__status-dot" aria-hidden="true"></span>
                    <div class="sioy-wc-admin__status-body">
                        <p class="sioy-wc-admin__status-label">
                            <?php
                            printf(
                                /* translators: %s: store name */
                                esc_html__('Connected as %s', 'seeitonyou'),
                                $store_label
                            );
                            ?>
                        </p>
                        <p class="sioy-wc-admin__status-meta">
                            <?php if ($connected_at) : ?>
                                <?php
                                printf(
                                    /* translators: %s: connection date */
                                    esc_html__('Linked on %s.', 'seeitonyou'),
                                    $connected_at
                                );
                                ?>
                            <?php else : ?>
                                <?php esc_html_e('Your store is linked and syncing automatically.', 'seeitonyou'); ?>
                            <?php endif; ?>
                            <?php if ($last_sync_at && $last_sync_error === '') : ?>
                                <?php
                                printf(
                                    /* translators: %s: last sync time */
                                    esc_html__('Last catalog sync: %s.', 'seeitonyou'),
                                    $last_sync_at
                                );
                                ?>
                            <?php endif; ?>
                        </p>
                        <div class="sioy-wc-admin__actions">
                            <a href="<?php echo $dashboard_url; ?>" class="sioy-wc-admin__btn-primary" target="_blank" rel="noopener noreferrer">
                                <?php esc_html_e('Open dashboard', 'seeitonyou'); ?>
                            </a>
                            <a
                                href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=sioy_wc_disconnect'), 'sioy_wc_disconnect')); ?>"
                                class="sioy-wc-admin__btn-ghost"
                                onclick="return confirm('<?php echo esc_js(__('Disconnect this store from SeeItOnYou? Try-on will stop working on your storefront.', 'seeitonyou')); ?>');"
                            >
                                <?php esc_html_e('Disconnect', 'seeitonyou'); ?>
                            </a>
                        </div>
                        <div class="sioy-wc-admin__links">
                            <a class="sioy-wc-admin__chip" href="<?php echo $products_url; ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Products', 'seeitonyou'); ?></a>
                            <a class="sioy-wc-admin__chip" href="<?php echo esc_url(sioy_wc_dashboard_link('/analytics')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Analytics', 'seeitonyou'); ?></a>
                            <a class="sioy-wc-admin__chip" href="<?php echo esc_url(sioy_wc_dashboard_link('/settings')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Settings', 'seeitonyou'); ?></a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="sioy-wc-admin__card">
            <h2 class="sioy-wc-admin__card-title">Storefront</h2>
            <form method="post" action="options.php">
                <?php settings_fields('sioy_wc_settings'); ?>
                <p class="sioy-wc-admin__field">
                    <label class="sioy-wc-admin__toggle">
                        <?php // Hidden field ensures the unchecked state reaches the sanitize callback (unchecked checkboxes are absent from POST). ?>
                        <input type="hidden" name="sioy_wc_auto_insert" value="no" />
                        <input type="checkbox" name="sioy_wc_auto_insert" value="yes" <?php checked($auto_insert, 'yes'); ?> />
                        <span class="sioy-wc-admin__toggle-text">
                            <strong><?php esc_html_e('Show try-on button on product pages', 'seeitonyou'); ?></strong>
                            <span><?php esc_html_e('Places the button after Add to cart. Button style comes from your dashboard.', 'seeitonyou'); ?></span>
                        </span>
                    </label>
                </p>
                <?php if ($connected) : ?>
                    <p class="sioy-wc-admin__hint">
                        <?php
                        printf(
                            /* translators: %s: dashboard products URL */
                            wp_kses(
                                __('Enable try-on per product in <a href="%s" target="_blank" rel="noopener noreferrer">Dashboard → Products</a>. Changes sync automatically — no manual refresh needed. For custom placement, turn off auto-insert and use the <strong>SeeItOnYou Try-On</strong> block or <code>[seeitonyou_tryon]</code> shortcode.', 'seeitonyou'),
                                ['a' => ['href' => [], 'target' => [], 'rel' => []], 'strong' => [], 'code' => []]
                            ),
                            $products_url
                        );
                        ?>
                    </p>
                <?php endif; ?>
                <?php submit_button(__('Save storefront settings', 'seeitonyou')); ?>
            </form>
        </div>
    </div>
    <?php
}

add_action('woocommerce_update_product', function ($product_id): void {
    $product = wc_get_product($product_id);
    if ($product) {
        sioy_wc_sync_product($product);
    }
});

add_action('woocommerce_trash_product', function ($product_id): void {
    sioy_wc_push_product_delete((int) $product_id);
});

add_action('before_delete_post', function ($post_id): void {
    if (get_post_type($post_id) !== 'product') {
        return;
    }
    sioy_wc_push_product_delete((int) $post_id);
});

function sioy_wc_canonical_params(array $params): string {
    unset($params['signature']);
    ksort($params);
    $parts = [];
    foreach ($params as $key => $value) {
        $parts[] = rawurlencode((string) $key) . '=' . rawurlencode((string) $value);
    }
    return implode('&', $parts);
}

function sioy_wc_signature(array $params): string {
    return hash_hmac('sha256', sioy_wc_canonical_params($params), sioy_wc_default_secret());
}

function sioy_wc_signed_app_url(string $path, int $product_id, string $variant_id = ''): string {
    $product = sioy_wc_woocommerce_active() ? wc_get_product($product_id) : null;
    $params = [
        'product_handle' => $product ? $product->get_slug() : '',
        'product_id' => (string) $product_id,
        'shop' => sioy_wc_shop_host(),
        'ts' => (string) time() . '000',
        'variant_id' => $variant_id,
    ];
    $params['signature'] = sioy_wc_signature($params);
    return sioy_wc_api_base() . '/platform/woocommerce/' . ltrim($path, '/') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function sioy_wc_app_origin(): string {
    $base = sioy_wc_api_base();
    $scheme = wp_parse_url($base, PHP_URL_SCHEME) ?: 'https';
    $host = wp_parse_url($base, PHP_URL_HOST) ?: '';
    $port = wp_parse_url($base, PHP_URL_PORT);
    return $scheme . '://' . $host . ($port ? ':' . $port : '');
}

function sioy_wc_verify_sync_request(WP_REST_Request $request): bool {
    $auth = (string) $request->get_header('authorization');
    $token = preg_replace('/^Bearer\s+/i', '', $auth);
    $expected = sioy_wc_sync_token();
    return $expected !== '' && hash_equals($expected, trim($token));
}

/**
 * Auth for /connect-challenge during the SeeItOnYou dashboard connect probe.
 *
 * Not a logged-in WP capability check: the caller is our hosted dashboard, not a
 * WordPress user. Authorization is HMAC proof that the caller knows the
 * storefront secret this site sent on /connect/start:
 *   X-SeeItOnYou-Challenge = HMAC-SHA256(storefront_secret, "connect-challenge-auth:" + session)
 *
 * Also requires an active pending connect session that matches ?session=.
 */
function sioy_wc_verify_connect_challenge_request(WP_REST_Request $request): bool {
    $pending = trim((string) get_option('sioy_wc_pending_session', ''));
    if ($pending === '') {
        return false;
    }

    $session = sanitize_text_field((string) $request->get_param('session'));
    if ($session === '') {
        $session = $pending;
    }
    if (!hash_equals($pending, $session)) {
        return false;
    }

    $provided = trim((string) $request->get_header('x-seeitonyou-challenge'));
    if ($provided === '') {
        return false;
    }

    $expected = hash_hmac(
        'sha256',
        'connect-challenge-auth:' . $session,
        sioy_wc_default_secret()
    );

    return hash_equals($expected, $provided);
}

add_action('rest_api_init', function (): void {
    register_rest_route('seeitonyou/v1', '/connect-challenge', [
        'methods' => 'GET',
        // Dashboard-only: requires HMAC of the pending session (see sioy_wc_verify_connect_challenge_request).
        'permission_callback' => 'sioy_wc_verify_connect_challenge_request',
        'callback' => function (WP_REST_Request $request) {
            // Returns HMAC(pending_session, storefront_secret). Reveals no secrets;
            // proves this site started the connect flow for that session.
            // Permission callback already validated pending session + auth header.
            $pending = trim((string) get_option('sioy_wc_pending_session', ''));
            if ($pending === '') {
                return new WP_REST_Response(['error' => 'No pending connect session.'], 404);
            }

            $response = new WP_REST_Response([
                'challenge' => hash_hmac('sha256', $pending, sioy_wc_default_secret()),
            ]);
            $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            return $response;
        },
    ]);

    register_rest_route('seeitonyou/v1', '/sign', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => function (WP_REST_Request $request) {
            if (!sioy_wc_woocommerce_active()) {
                return new WP_REST_Response(['error' => 'WooCommerce is not active.'], 503);
            }
            $product_id = absint($request->get_param('product_id'));
            $variant_id = sanitize_text_field((string) $request->get_param('variant_id'));
            $product = wc_get_product($product_id);
            if (!$product || $product->get_meta('_sioy_tryon_enabled') !== 'yes') {
                return new WP_REST_Response(['error' => 'Product is not enabled for try-on.'], 404);
            }
            $response = new WP_REST_Response([
                'availabilityUrl' => sioy_wc_signed_app_url('availability', $product_id, $variant_id),
                'tryonUrl' => sioy_wc_signed_app_url('tryon', $product_id, $variant_id),
                'appOrigin' => sioy_wc_app_origin(),
            ]);
            $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->header('Pragma', 'no-cache');
            return $response;
        },
    ]);

    register_rest_route('seeitonyou/v1', '/catalog', [
        'methods' => 'GET',
        'permission_callback' => 'sioy_wc_verify_sync_request',
        'callback' => function () {
            if (!sioy_wc_woocommerce_active()) {
                return new WP_REST_Response(['error' => 'WooCommerce is not active.'], 503);
            }
            $query = new WC_Product_Query([
                'limit' => -1,
                'status' => ['publish', 'private', 'draft'],
                'return' => 'objects',
            ]);
            $products = [];
            foreach ($query->get_products() as $product) {
                $products[] = sioy_wc_product_payload($product);
            }
            return ['products' => $products];
        },
    ]);

    register_rest_route('seeitonyou/v1', '/products/(?P<id>\d+)/tryon', [
        'methods' => 'PUT',
        'permission_callback' => 'sioy_wc_verify_sync_request',
        'callback' => function (WP_REST_Request $request) {
            if (!sioy_wc_woocommerce_active()) {
                return new WP_REST_Response(['error' => 'WooCommerce is not active.'], 503);
            }
            $product = wc_get_product(absint($request['id']));
            if (!$product) {
                return new WP_REST_Response(['error' => 'Product not found.'], 404);
            }

            $params = $request->get_json_params();
            if (!is_array($params)) {
                return new WP_REST_Response(['error' => 'Invalid request body.'], 400);
            }

            if (array_key_exists('tryonEnabled', $params)) {
                $product->update_meta_data(
                    '_sioy_tryon_enabled',
                    !empty($params['tryonEnabled']) ? 'yes' : 'no'
                );
            }
            if (array_key_exists('tryonCategory', $params)) {
                $category = sanitize_text_field((string) $params['tryonCategory']);
                $product->update_meta_data('_sioy_tryon_category', $category);
            }
            if (array_key_exists('garmentPhotoType', $params)) {
                $photo_type = sanitize_text_field((string) $params['garmentPhotoType']);
                $product->update_meta_data('_sioy_garment_photo_type', $photo_type);
            }
            if (array_key_exists('tryonImageUrl', $params)) {
                $image_url = esc_url_raw((string) $params['tryonImageUrl']);
                $product->update_meta_data('_sioy_tryon_image_url', $image_url);
            }
            if (array_key_exists('tryonVariantImages', $params) && is_array($params['tryonVariantImages'])) {
                $product->update_meta_data(
                    '_sioy_tryon_variant_images',
                    wp_json_encode($params['tryonVariantImages'])
                );
            }

            $product->save();

            return sioy_wc_product_payload($product);
        },
    ]);

    register_rest_route('seeitonyou/v1', '/settings', [
        'methods' => 'PUT',
        'permission_callback' => 'sioy_wc_verify_sync_request',
        'callback' => function (WP_REST_Request $request) {
            $params = $request->get_json_params();
            if (!is_array($params)) {
                return new WP_REST_Response(['error' => 'Invalid request body.'], 400);
            }
            if (!empty($params['buttonText'])) {
                update_option('sioy_wc_button_text', sanitize_text_field($params['buttonText']));
            }
            if (!empty($params['buttonColor'])) {
                update_option('sioy_wc_button_color', sanitize_hex_color($params['buttonColor']));
            }
            if (!empty($params['buttonTextColor'])) {
                update_option('sioy_wc_button_text_color', sanitize_hex_color($params['buttonTextColor']));
            }
            if (!empty($params['buttonHoverColor'])) {
                update_option('sioy_wc_button_hover_color', sanitize_hex_color($params['buttonHoverColor']));
            }
            if (!empty($params['buttonGradientFrom'])) {
                update_option('sioy_wc_button_gradient_from', sanitize_hex_color($params['buttonGradientFrom']));
            }
            if (!empty($params['buttonGradientTo'])) {
                update_option('sioy_wc_button_gradient_to', sanitize_hex_color($params['buttonGradientTo']));
            }
            if (array_key_exists('buttonGradientEnabled', $params)) {
                update_option('sioy_wc_button_gradient_enabled', $params['buttonGradientEnabled'] ? 'yes' : 'no');
            }
            if (array_key_exists('buttonShadowEnabled', $params)) {
                update_option('sioy_wc_button_shadow_enabled', $params['buttonShadowEnabled'] ? 'yes' : 'no');
            }
            if (array_key_exists('buttonGlowOnHover', $params)) {
                update_option('sioy_wc_button_glow_on_hover', $params['buttonGlowOnHover'] ? 'yes' : 'no');
            }
            if (array_key_exists('buttonBorderAnimation', $params)) {
                update_option('sioy_wc_button_border_animation', $params['buttonBorderAnimation'] ? 'yes' : 'no');
            }
            if (array_key_exists('buttonGlassEffect', $params)) {
                update_option('sioy_wc_button_glass_effect', $params['buttonGlassEffect'] ? 'yes' : 'no');
            }
            if (array_key_exists('buttonBlurBackground', $params)) {
                update_option('sioy_wc_button_blur_background', $params['buttonBlurBackground'] ? 'yes' : 'no');
            }
            if (array_key_exists('buttonDepthEffect', $params)) {
                update_option('sioy_wc_button_depth_effect', $params['buttonDepthEffect'] ? 'yes' : 'no');
            }
            if (isset($params['buttonBorderRadius'])) {
                update_option('sioy_wc_button_border_radius', absint($params['buttonBorderRadius']));
            }
            if (!empty($params['displayName'])) {
                update_option('sioy_wc_store_label', sanitize_text_field($params['displayName']));
            }
            return ['ok' => true];
        },
    ]);

    register_rest_route('seeitonyou/v1', '/health', [
        'methods' => 'GET',
        'permission_callback' => 'sioy_wc_verify_sync_request',
        'callback' => function () {
            return ['ok' => true, 'connected' => sioy_wc_is_connected()];
        },
    ]);
});

function sioy_wc_product_enabled($product): bool {
    return $product && $product->get_meta('_sioy_tryon_enabled') === 'yes';
}

function sioy_wc_button_style_vars(): string {
    $button_color = esc_attr(get_option('sioy_wc_button_color', '#08275c'));
    $button_text_color = esc_attr(get_option('sioy_wc_button_text_color', '#ffffff'));
    $button_hover_color = esc_attr(get_option('sioy_wc_button_hover_color', '#0a3268'));
    $button_radius = absint(get_option('sioy_wc_button_border_radius', 10));
    $gradient_from = esc_attr(get_option('sioy_wc_button_gradient_from', $button_color));
    $gradient_to = esc_attr(get_option('sioy_wc_button_gradient_to', '#25c2ff'));

    return sprintf(
        '--sioy-wc-button-bg: %1$s; --sioy-wc-button-color: %2$s; --sioy-wc-button-hover-bg: %3$s; --sioy-wc-button-radius: %4$spx; --sioy-wc-button-gradient-from: %5$s; --sioy-wc-button-gradient-to: %6$s;',
        $button_color,
        $button_text_color,
        $button_hover_color,
        $button_radius,
        $gradient_from,
        $gradient_to
    );
}

function sioy_wc_button_effect_classes(): string {
    $flags = [
        'sioy-wc-fx-gradient' => get_option('sioy_wc_button_gradient_enabled', 'no') === 'yes',
        'sioy-wc-fx-shadow' => get_option('sioy_wc_button_shadow_enabled', 'yes') === 'yes',
        'sioy-wc-fx-glow' => get_option('sioy_wc_button_glow_on_hover', 'no') === 'yes',
        'sioy-wc-fx-border-anim' => get_option('sioy_wc_button_border_animation', 'no') === 'yes',
        'sioy-wc-fx-glass' => get_option('sioy_wc_button_glass_effect', 'no') === 'yes',
        'sioy-wc-fx-blur-bg' => get_option('sioy_wc_button_blur_background', 'no') === 'yes',
        'sioy-wc-fx-depth' => get_option('sioy_wc_button_depth_effect', 'yes') === 'yes',
    ];

    return implode(' ', array_keys(array_filter($flags)));
}

function sioy_wc_post_has_tryon_block($post = null): bool {
    if (!$post) {
        global $post;
    }
    if (!$post || empty($post->post_content)) {
        return false;
    }
    if (has_shortcode($post->post_content, 'seeitonyou_tryon')) {
        return true;
    }
    return function_exists('has_block') && has_block(SIOY_WC_TRYON_BLOCK, $post);
}

function sioy_wc_should_enqueue_assets(): bool {
    if (!sioy_wc_woocommerce_active() || !is_singular()) {
        return false;
    }
    global $post;
    if (!$post) {
        return false;
    }
    if (is_product()) {
        $product = wc_get_product($post->ID);
        return sioy_wc_product_enabled($product);
    }
    return sioy_wc_post_has_tryon_block($post);
}

function sioy_wc_enqueue_assets(): void {
    wp_enqueue_style(
        'seeitonyou-woocommerce',
        plugins_url('assets/seeitonyou-woocommerce.css', __FILE__),
        [],
        SIOY_WC_VERSION
    );
    wp_enqueue_script(
        'seeitonyou-woocommerce',
        plugins_url('assets/seeitonyou-woocommerce.js', __FILE__),
        [],
        SIOY_WC_VERSION,
        true
    );
}

function sioy_wc_render_tryon_button(int $product_id): string {
    if (!sioy_wc_is_connected() || !sioy_wc_woocommerce_active()) {
        return '';
    }

    $product = wc_get_product($product_id);
    if (!$product || !sioy_wc_product_enabled($product)) {
        return '';
    }

    $button_text = esc_html(get_option('sioy_wc_button_text', 'See It On You'));
    $sign_url = esc_url_raw(rest_url('seeitonyou/v1/sign'));
    $style_vars = sioy_wc_button_style_vars();
    $effect_classes = sioy_wc_button_effect_classes();

    ob_start();
    ?>
    <div
        class="sioy-wc-widget sioy-wc-widget--checking<?php echo $effect_classes ? ' ' . esc_attr($effect_classes) : ''; ?>"
        data-sioy-product-id="<?php echo esc_attr((string) $product_id); ?>"
        data-sioy-sign-url="<?php echo esc_url($sign_url); ?>"
        data-sioy-app-origin="<?php echo esc_attr(sioy_wc_app_origin()); ?>"
        data-sioy-product-available="<?php echo $product->is_purchasable() && $product->is_in_stock() ? 'true' : 'false'; ?>"
        style="<?php echo esc_attr($style_vars); ?>"
    >
        <button type="button" class="sioy-wc-button" data-sioy-wc-open><?php echo $button_text; ?></button>
        <div class="sioy-wc-modal" data-sioy-wc-modal hidden>
            <div class="sioy-wc-backdrop" data-sioy-wc-close></div>
            <div class="sioy-wc-dialog" role="dialog" aria-modal="true">
                <button type="button" class="sioy-wc-close" data-sioy-wc-close aria-label="Close">&times;</button>
                <iframe title="SeeItOnYou AI Try-On" data-sioy-wc-iframe allow="camera; clipboard-write"></iframe>
            </div>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

function sioy_wc_maybe_output_tryon_button(int $product_id): void {
    static $rendered_for = [];

    if ($product_id <= 0 || isset($rendered_for[$product_id])) {
        return;
    }

    $html = sioy_wc_render_tryon_button($product_id);
    if ($html === '') {
        return;
    }

    $rendered_for[$product_id] = true;
    sioy_wc_enqueue_assets();
    echo $html;
}

function sioy_wc_try_auto_insert_button(): void {
    if (get_option('sioy_wc_auto_insert', 'yes') !== 'yes') {
        return;
    }
    if (!function_exists('is_product') || !is_product()) {
        return;
    }

    sioy_wc_maybe_pull_tryon_products_from_dashboard();

    global $product;
    if (!$product) {
        $product = wc_get_product(get_queried_object_id());
    }
    if (!$product) {
        return;
    }

    sioy_wc_maybe_output_tryon_button((int) $product->get_id());
}

add_action('template_redirect', function (): void {
    if (!function_exists('is_product') || !is_product() || !sioy_wc_is_connected()) {
        return;
    }
    sioy_wc_maybe_pull_tryon_products_from_dashboard();
}, 5);

function sioy_wc_render_tryon_block(array $attributes, string $content, WP_Block $block): string {
    $product_id = absint($attributes['productId'] ?? 0);
    if (!$product_id && !empty($block->context['postId']) && ($block->context['postType'] ?? '') === 'product') {
        $product_id = absint($block->context['postId']);
    }
    if (!$product_id) {
        $product_id = get_the_ID();
    }
    if (!$product_id) {
        return '';
    }

    sioy_wc_enqueue_assets();
    $html = sioy_wc_render_tryon_button($product_id);
    if ($html === '') {
        return '';
    }

    $wrapper_attributes = get_block_wrapper_attributes(['class' => 'sioy-wc-block']);
    return sprintf('<div %s>%s</div>', $wrapper_attributes, $html);
}

function sioy_wc_register_tryon_block(): void {
    $block_dir = plugin_dir_path(__FILE__) . 'blocks/try-on';
    if (!file_exists($block_dir . '/block.json')) {
        return;
    }

    register_block_type($block_dir, [
        'render_callback' => 'sioy_wc_render_tryon_block',
    ]);

    $editor_handle = 'seeitonyou-try-on-editor-script';
    if (wp_script_is($editor_handle, 'registered')) {
        wp_localize_script($editor_handle, 'sioyWcBlock', [
            'buttonText' => get_option('sioy_wc_button_text', 'See It On You'),
            'buttonColor' => get_option('sioy_wc_button_color', '#08275c'),
            'buttonTextColor' => get_option('sioy_wc_button_text_color', '#ffffff'),
            'buttonHoverColor' => get_option('sioy_wc_button_hover_color', '#0a3268'),
            'buttonBorderRadius' => absint(get_option('sioy_wc_button_border_radius', 10)),
            'connected' => sioy_wc_is_connected(),
        ]);
    }
}
add_action('init', 'sioy_wc_register_tryon_block');

add_shortcode('seeitonyou_tryon', function ($atts) {
    $atts = shortcode_atts(['product_id' => 0], $atts, 'seeitonyou_tryon');
    $product_id = absint($atts['product_id']);
    if (!$product_id) {
        $product_id = get_the_ID();
    }
    if (!$product_id) {
        return '';
    }
    sioy_wc_enqueue_assets();
    return sioy_wc_render_tryon_button($product_id);
});

add_action('wp_enqueue_scripts', function (): void {
    if (!sioy_wc_should_enqueue_assets()) {
        return;
    }
    sioy_wc_enqueue_assets();
});

add_action('woocommerce_after_add_to_cart_button', 'sioy_wc_try_auto_insert_button');
add_action('woocommerce_single_product_summary', 'sioy_wc_try_auto_insert_button', 31);
add_action('woocommerce_after_add_to_cart_form', 'sioy_wc_try_auto_insert_button', 20);
add_action('wp_footer', 'sioy_wc_try_auto_insert_button', 99);

function sioy_wc_product_payload($product): array {
    $image_id = $product->get_image_id();
    $featured = $image_id ? wp_get_attachment_image_url($image_id, 'full') : null;
    $images = [];
    if ($featured) {
        $images[] = ['id' => (string) $image_id, 'url' => $featured, 'altText' => get_post_meta($image_id, '_wp_attachment_image_alt', true)];
    }
    foreach ($product->get_gallery_image_ids() as $gallery_id) {
        $url = wp_get_attachment_image_url($gallery_id, 'full');
        if ($url) {
            $images[] = ['id' => (string) $gallery_id, 'url' => $url, 'altText' => get_post_meta($gallery_id, '_wp_attachment_image_alt', true)];
        }
    }

    $variants = [];
    if ($product->is_type('variable')) {
        foreach ($product->get_children() as $variation_id) {
            $variation = wc_get_product($variation_id);
            if (!$variation) {
                continue;
            }
            $variation_image_id = $variation->get_image_id();
            $selected_options = [];
            foreach ($variation->get_attributes() as $name => $value) {
                $selected_options[] = ['name' => wc_attribute_label($name), 'value' => (string) $value];
            }
            $variants[] = [
                'id' => (string) $variation_id,
                'title' => wc_get_formatted_variation($variation, true, false, true),
                'sku' => $variation->get_sku(),
                'imageUrl' => $variation_image_id ? wp_get_attachment_image_url($variation_image_id, 'full') : null,
                'selectedOptions' => $selected_options,
            ];
        }
    }

    $variant_images_raw = $product->get_meta('_sioy_tryon_variant_images');
    $tryon_variant_images = [];
    if (is_string($variant_images_raw) && $variant_images_raw !== '') {
        $decoded = json_decode($variant_images_raw, true);
        if (is_array($decoded)) {
            $tryon_variant_images = $decoded;
        }
    }

    return [
        'id' => (string) $product->get_id(),
        'title' => $product->get_name(),
        'handle' => $product->get_slug(),
        'description' => $product->get_description(),
        'status' => $product->get_status(),
        'featuredImageUrl' => $featured,
        'images' => $images,
        'variants' => $variants,
        'categories' => wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']),
        'tryonEnabled' => $product->get_meta('_sioy_tryon_enabled') === 'yes',
        'tryonCategory' => $product->get_meta('_sioy_tryon_category') ?: null,
        'garmentPhotoType' => $product->get_meta('_sioy_garment_photo_type') ?: null,
        'tryonImageUrl' => $product->get_meta('_sioy_tryon_image_url') ?: null,
        'tryonVariantImages' => $tryon_variant_images,
    ];
}

function sioy_wc_sync_product($product): bool {
    if (!sioy_wc_is_connected()) {
        return false;
    }

    $result = sioy_wc_post_sync_catalog([
        'products' => [sioy_wc_product_payload($product)],
        'complete' => false,
    ], 15);
    sioy_wc_record_sync_result($result === '', $result);

    return $result === '';
}
