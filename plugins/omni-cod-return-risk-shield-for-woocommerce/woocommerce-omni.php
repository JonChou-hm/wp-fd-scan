<?php
/**
 * Plugin Name:       Omni COD Return Risk Shield for WooCommerce
 * Plugin URI:        https://omni.devlusion.com
 * Description:       Sri Lanka & International COD Return Risk Assessment for WooCommerce. Shows Risk of Return & Returns Frequency above every order and in the All Orders table, with fault-aware Mark as Returned reasons.
 * Version:           1.1.0
 * Author:            Devlusion (Pvt) Ltd
 * Author URI:        https://devlusion.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * Text Domain:       omni-cod-return-risk-shield-for-woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('OMNI_PLUGIN_VERSION')) {
    define('OMNI_PLUGIN_VERSION', '1.1.0');
}
if (!defined('OMNI_PROD_API_URL')) {
    define('OMNI_PROD_API_URL', 'https://api.omni.devlusion.com');
}
if (!defined('OMNI_ALLOW_CUSTOM_API_URL')) {
    define('OMNI_ALLOW_CUSTOM_API_URL', false);
}

require_once __DIR__ . '/includes/class-omni-api-client.php';
require_once __DIR__ . '/includes/class-omni-settings.php';
require_once __DIR__ . '/includes/class-omni-order-metabox.php';

/**
 * Explicit Opt-In Zero-Account Provisioning (WordPress.org Guideline #6 & #7 Compliant):
 * Never phones home silently on activation. Triggered ONLY when a store admin explicitly
 * clicks "Activate Free COD Shield" (verified via capability + nonce).
 */
function omni_auto_provision_shop(): array {
    $existingKey = trim((string) get_option('omni_live_api_key', ''));
    if ($existingKey !== '') {
        return ['success' => true, 'message' => __('Omni COD Shield is already connected.', 'omni-cod-return-risk-shield-for-woocommerce')];
    }
    $apiUrl = Omni_API_Client::get_api_url();
    $resp = wp_remote_post($apiUrl . '/v1/plugin/auto-provision', [
        'timeout' => 10,
        'headers' => ['Content-Type' => 'application/json'],
        'body'    => wp_json_encode([
            'site_url'  => home_url('/'),
            'shop_name' => get_bloginfo('name') ?: home_url('/'),
            'platform'  => 'WOOCOMMERCE',
        ]),
    ]);
    if (is_wp_error($resp)) {
        return ['success' => false, 'message' => $resp->get_error_message()];
    }
    $data = json_decode(wp_remote_retrieve_body($resp), true);
    if (!empty($data['success']) && !empty($data['shop_token'])) {
        if (Omni_API_Client::allows_custom_api_url()) {
            update_option('omni_api_url', esc_url_raw($apiUrl));
        }
        update_option('omni_live_api_key', sanitize_text_field((string) $data['shop_token']));
        update_option('omni_staging_api_key', sanitize_text_field((string) ($data['staging_token'] ?? '')));
        update_option('omni_store_id', sanitize_text_field((string) ($data['store_id'] ?? '')));
        if (!empty($data['merchant_id'])) {
            update_option('omni_merchant_id', sanitize_text_field((string) $data['merchant_id']));
        }
        if (!empty($data['claim_token'])) {
            update_option('omni_claim_token', sanitize_text_field((string) $data['claim_token']));
        }
        update_option('omni_claim_url', esc_url_raw((string) ($data['portal_claim_url'] ?? 'https://app.omni.devlusion.com')));
        update_option('omni_mode', 'LIVE');
        return ['success' => true, 'message' => __('Omni Free (25 COD checks/month) activated successfully!', 'omni-cod-return-risk-shield-for-woocommerce')];
    }
    return ['success' => false, 'message' => (string) ($data['message'] ?? __('Could not provision free shop token.', 'omni-cod-return-risk-shield-for-woocommerce'))];
}

/**
 * Returns the store's Merchant Portal Claim Token (clm_*), automatically falling back to
 * extracting ?claim_token= from omni_claim_url for existing v1.0.1 installs.
 */
function omni_get_claim_token(): string {
    $saved = trim((string) get_option('omni_claim_token', ''));
    if ($saved !== '') {
        return $saved;
    }
    $claimUrl = trim((string) get_option('omni_claim_url', ''));
    if ($claimUrl !== '') {
        $query = (string) wp_parse_url($claimUrl, PHP_URL_QUERY);
        if ($query !== '') {
            parse_str($query, $params);
            if (!empty($params['claim_token']) && is_string($params['claim_token'])) {
                $extracted = sanitize_text_field($params['claim_token']);
                if ($extracted !== '') {
                    update_option('omni_claim_token', $extracted);
                    return $extracted;
                }
            }
        }
    }
    return '';
}

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', function () {
    if (class_exists('WooCommerce')) {
        Omni_Settings_Page::init();
        Omni_Order_Metabox::init();
    }
});

/**
 * Dedicated Top-Level WordPress Admin Menu: "Omni COD Shield"
 * Displays store-specific COD risk analytics, synced monthly quota usage, and a 1-click shortcut to Omni Settings.
 */
add_action('admin_menu', function () {
    add_menu_page(
        __('Omni COD Risk Shield — Analytics', 'omni-cod-return-risk-shield-for-woocommerce'),
        __('Omni Shield', 'omni-cod-return-risk-shield-for-woocommerce'),
        'manage_woocommerce',
        'omni-cod-shield',
        'omni_render_analytics_page',
        'dashicons-shield-alt',
        56
    );
    add_submenu_page(
        'omni-cod-shield',
        __('Store Analytics', 'omni-cod-return-risk-shield-for-woocommerce'),
        __('Analytics', 'omni-cod-return-risk-shield-for-woocommerce'),
        'manage_woocommerce',
        'omni-cod-shield',
        'omni_render_analytics_page'
    );
    add_submenu_page(
        'omni-cod-shield',
        __('Omni Settings', 'omni-cod-return-risk-shield-for-woocommerce'),
        __('Settings', 'omni-cod-return-risk-shield-for-woocommerce'),
        'manage_woocommerce',
        'admin.php?page=wc-settings&tab=omni'
    );
});

function omni_render_analytics_page(): void {
    $settingsUrl = admin_url('admin.php?page=wc-settings&tab=omni');
    $claimUrl    = (string) get_option('omni_claim_url', 'https://app.omni.devlusion.com');
    $logoUrl     = plugins_url('assets/logo.svg', __FILE__);
    echo '<div class="wrap" style="max-width:960px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">';
    echo '<div style="display:flex;justify-content:space-between;align-items:center;margin:12px 0 18px;flex-wrap:wrap;gap:12px;">';
    echo '<div style="display:flex;align-items:center;gap:12px;"><img src="' . esc_url($logoUrl) . '" alt="Omni" style="width:40px;height:40px;border-radius:10px;background:#ffffff;padding:4px;border:1px solid #e2e8f0;" /><div><h1 style="margin:0;font-size:22px;font-weight:800;">Omni COD Risk Shield <span style="font-size:12px;background:#FCA311;color:#0f172a;padding:2px 8px;border-radius:999px;font-weight:800;">v' . esc_html(OMNI_PLUGIN_VERSION) . '</span></h1>';
    echo '<p style="margin:4px 0 0;color:#64748b;font-size:13px;">Store-specific COD return risk telemetry &amp; synced monthly quota.</p></div></div>';
    echo '<div style="display:flex;gap:8px;">';
    echo '<a href="' . esc_url($settingsUrl) . '" class="button button-primary">Open Omni Settings</a>';
    echo '<a href="' . esc_url($claimUrl) . '" target="_blank" rel="noopener noreferrer" class="button button-secondary">Open Merchant Portal</a>';
    echo '</div></div>';

    if (!Omni_API_Client::is_connected()) {
        $activateUrl = wp_nonce_url(add_query_arg('omni_activate_free', '1'), 'omni_admin_action');
        echo '<div style="background:#ffffff;border:1px solid #cbd5e1;border-radius:12px;padding:20px;">';
        echo '<h2 style="margin:0 0 8px;font-size:16px;">Connect Your Store (Opt-In)</h2>';
        echo '<p style="margin:0 0 14px;font-size:13px;color:#475569;">No data is transmitted to external servers until you opt in. Click below to provision a free store token (25 COD assessments/month, no account required), or enter your existing keys in Omni Settings.</p>';
        echo '<a href="' . esc_url($activateUrl) . '" class="button button-primary">Activate Free COD Shield (Opt-In)</a> ';
        echo '<a href="' . esc_url($settingsUrl) . '" class="button button-secondary">Enter Existing Keys</a>';
        echo '</div></div>';
        return;
    }

    $claimToken = omni_get_claim_token();
    $merchantId = trim((string) get_option('omni_merchant_id', ''));
    if ($claimToken !== '' && $merchantId === '') {
        echo '<div style="margin:0 0 18px;padding:14px 16px;background:#fffbeb;border:1px solid #fde68a;border-radius:12px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">';
        echo '<div><strong style="font-size:13px;color:#0f172a;">' . esc_html__('Shop Claim Token:', 'omni-cod-return-risk-shield-for-woocommerce') . '</strong> ';
        echo '<code id="omni-analytics-claim-token" style="background:#ffffff;border:1px solid #e2e8f0;padding:3px 8px;border-radius:6px;font-size:12px;color:#0f172a;">' . esc_html($claimToken) . '</code>';
        echo '<div style="margin-top:4px;font-size:11px;color:#475569;">' . esc_html__('Use this token in app.omni.devlusion.com -> Claim Existing Plugin Store to sync this shop to your Merchant Portal.', 'omni-cod-return-risk-shield-for-woocommerce') . '</div></div>';
        echo '<button type="button" class="button button-secondary" onclick="(function(b){var el=document.getElementById(\'omni-analytics-claim-token\');if(!el)return;var txt=el.textContent||\'\';if(navigator.clipboard){navigator.clipboard.writeText(txt);}b.textContent=\'Copied!\';setTimeout(function(){b.textContent=\'Copy Claim Token\';},2000);})(this);">' . esc_html__('Copy Claim Token', 'omni-cod-return-risk-shield-for-woocommerce') . '</button>';
        echo '</div>';
    }

    $res = Omni_API_Client::get('/v1/plugin/analytics');

    if (is_wp_error($res) || empty($res['success'])) {
        $msg = is_wp_error($res) ? $res->get_error_message() : 'Connect your store in Omni Settings to view live analytics.';
        echo '<div class="notice notice-warning"><p>' . esc_html($msg) . ' <a href="' . esc_url($settingsUrl) . '">Go to Omni Settings &rarr;</a></p></div></div>';
        return;
    }

    $used  = (int) ($res['monthly_used'] ?? 0);
    $quota = (int) ($res['monthly_quota'] ?? 25);
    $plan  = (string) ($res['plan_code'] ?? 'FREE_STARTER');
    $isUnlimited = $quota >= 999999 || $plan === 'OMNI_BASICS';
    $quotaText = $isUnlimited ? 'Unlimited (Omni Basics)' : ($used . ' / ' . $quota . ' used (Omni Free)');

    echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:20px;">';
    $cards = [
        ['Monthly Quota (Synced)', $quotaText, '#0f172a'],
        ['Orders Assessed', (string) ($res['total_orders'] ?? 0), '#2563eb'],
        ['Customer-Fault Returns', (string) ($res['customer_fault_returns'] ?? 0), '#dc2626'],
        ['Non-Fault Returns (Protected)', (string) ($res['non_fault_returns'] ?? 0), '#475569'],
    ];
    foreach ($cards as $c) {
        echo '<div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:16px;">';
        echo '<div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;">' . esc_html($c[0]) . '</div>';
        echo '<div style="font-size:22px;font-weight:800;margin-top:6px;color:' . esc_attr($c[2]) . ';">' . esc_html($c[1]) . '</div>';
        echo '</div>';
    }
    echo '</div>';

    if (!empty($res['top_return_reasons'])) {
        echo '<div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;">';
        echo '<h2 style="margin:0 0 12px;font-size:15px;">Top Return Reasons (Fault-Aware Breakdown)</h2>';
        foreach ($res['top_return_reasons'] as $rr) {
            $tagBg = !empty($rr['is_customer_fault']) ? '#fee2e2' : '#f1f5f9';
            $tagFg = !empty($rr['is_customer_fault']) ? '#b91c1c' : '#475569';
            $tagTxt = !empty($rr['is_customer_fault']) ? 'Customer Fault' : 'Non-Fault';
            echo '<div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:13px;">';
            echo '<span><span style="padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;background:' . esc_attr($tagBg) . ';color:' . esc_attr($tagFg) . ';margin-right:8px;">' . esc_html($tagTxt) . '</span>' . esc_html((string) ($rr['label'] ?? '')) . '</span>';
            echo '<strong>' . esc_html((string) ($rr['count'] ?? 0)) . '</strong></div>';
        }
        echo '</div>';
    }
    echo '</div>';
}

/**
 * First-Time Skippable Welcome Guide (v2.1.0):
 * Shown once after activation on WooCommerce Orders / Omni Settings screens.
 * Clearly labels Free (25 orders/mo) vs. Premium (Omni Basics — Unlimited) features.
 */
add_action('admin_init', function () {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    if (isset($_GET['omni_activate_free'], $_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'omni_admin_action')) {
        $res = omni_auto_provision_shop();
        set_transient('omni_activate_notice_' . get_current_user_id(), $res, 60);
        wp_safe_redirect(remove_query_arg(['omni_activate_free', '_wpnonce']));
        exit;
    }
    if (isset($_GET['omni_dismiss_welcome'], $_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'omni_admin_action')) {
        update_option('omni_welcome_dismissed', '1');
        wp_safe_redirect(remove_query_arg(['omni_dismiss_welcome', '_wpnonce']));
        exit;
    }
    if (isset($_GET['omni_replay_welcome'], $_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'omni_admin_action')) {
        delete_option('omni_welcome_dismissed');
        wp_safe_redirect(remove_query_arg(['omni_replay_welcome', '_wpnonce']));
        exit;
    }
    if (isset($_GET['omni_dismiss_release'], $_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'omni_admin_action')) {
        update_option('omni_seen_plugin_version', OMNI_PLUGIN_VERSION);
        wp_safe_redirect(remove_query_arg(['omni_dismiss_release', '_wpnonce']));
        exit;
    }
});

/**
 * Returns true only on Omni's own admin screens and WooCommerce Order screens
 * so notices never hijack unrelated WordPress Dashboard screens (Guideline #11).
 */
function omni_is_plugin_admin_screen(): bool {
    if (!function_exists('get_current_screen')) {
        return false;
    }
    $screen = get_current_screen();
    if (!$screen) {
        return false;
    }
    $allowed = [
        'toplevel_page_omni-cod-shield',
        'woocommerce_page_wc-orders',
        'edit-shop_order',
        'shop_order',
    ];
    if (in_array($screen->id, $allowed, true)) {
        return true;
    }
    if ($screen->id === 'woocommerce_page_wc-settings') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen tab check.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        return $tab === 'omni';
    }
    return false;
}

/**
 * Scoped, dismissible First-Time Setup Guide (Guideline #11 compliant):
 * Shown ONLY on Omni / WooCommerce Order screens until dismissed, with no
 * global dashboard hijacking and no promotional upgrade banners.
 */
add_action('admin_notices', function () {
    if (!current_user_can('manage_woocommerce') || get_option('omni_welcome_dismissed') === '1') {
        return;
    }
    if (!omni_is_plugin_admin_screen()) {
        return;
    }
    $settingsUrl = admin_url('admin.php?page=wc-settings&tab=omni');
    $dismissUrl  = wp_nonce_url(add_query_arg('omni_dismiss_welcome', '1'), 'omni_admin_action');
    $activateUrl = wp_nonce_url(add_query_arg('omni_activate_free', '1'), 'omni_admin_action');
    $connected   = Omni_API_Client::is_connected();

    echo '<div class="notice notice-info" style="border-left-color:#0276b3;padding:14px 18px;background:#ffffff;">';
    echo '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">';
    echo '<strong style="font-size:14px;color:#0f172a;">Omni COD Return Risk Shield (v' . esc_html(OMNI_PLUGIN_VERSION) . ') — Quick Setup</strong>';
    echo '<a href="' . esc_url($dismissUrl) . '" style="font-size:12px;color:#64748b;text-decoration:none;">Dismiss &times;</a>';
    echo '</div>';
    if (!$connected) {
        echo '<p style="margin:0 0 10px;font-size:12px;color:#334155;">No external requests are made until you opt in. Connect this site to Omni Free (25 COD assessments/month, no account required), or enter your existing API keys in Settings. Connecting sends your site URL and store name to <code>api.omni.devlusion.com</code>.</p>';
        echo '<p style="margin:0 0 10px;"><a href="' . esc_url($activateUrl) . '" class="button button-primary">Activate Free COD Shield (Opt-In)</a> <a href="' . esc_url($settingsUrl) . '" class="button button-secondary">Configure Keys</a></p>';
    } else {
        echo '<p style="margin:0 0 8px;font-size:12px;color:#334155;">Omni COD Return Risk Shield is connected.</p>';
    }
    echo '<ul style="margin:0 0 10px 18px;list-style:disc;font-size:12px;color:#334155;line-height:1.55;">';
    echo '<li><strong>Risk of Return &amp; Country Badge:</strong> View buyer return risk in the All Orders column and above every single order.</li>';
    echo '<li><strong>Fault-Aware Returns:</strong> Click <em>Mark Order as Returned</em> to choose from 8 tick-box reasons. Only customer-fault refusals add a strike; damaged or wrong items never penalize the buyer. Reversible in 1 click.</li>';
    echo '<li><strong>Staging Mode:</strong> Switch to Staging / Simulation Mode in <a href="' . esc_url($settingsUrl) . '">Omni Settings</a> to test safely with sample phone numbers (<code>0770009999</code>, <code>0770001111</code>, <code>0770002222</code>).</li>';
    echo '</ul>';
    echo '<a href="' . esc_url($dismissUrl) . '" class="button button-link">Dismiss Guide</a>';
    echo '</div>';
});

/**
 * Ingests a WooCommerce order into Omni by Devlusion and stores its risk score in order meta.
 * Idempotent: skips if already scored unless $force is true.
 */
function omni_ingest_wc_order($order_or_id, bool $force = false): void {
    if (!Omni_API_Client::is_connected()) {
        return;
    }
    $order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order($order_or_id);
    if (!$order) {
        return;
    }
    if (!$force && !empty($order->get_meta('_omni_order_id'))) {
        return;
    }
    $phone = trim((string) $order->get_billing_phone());
    if ($phone === '') {
        return; // Wait for checkout hook to finish populating billing phone
    }

    $line_items = [];
    foreach ($order->get_items() as $item) {
        $prod = is_callable([$item, 'get_product']) ? $item->get_product() : null;
        $sku  = ($prod && $prod->get_sku()) ? $prod->get_sku() : ('WC-' . $item->get_product_id());
        $qty  = max(1, (int) $item->get_quantity());
        $unit = $qty > 0 ? ((float) $item->get_total() / $qty) : 0;
        $line_items[] = [
            'sku'            => $sku,
            'title'          => $item->get_name(),
            'quantity'       => $qty,
            'unit_price_lkr' => number_format($unit, 2, '.', ''),
        ];
    }

    $res = Omni_API_Client::post('/v1/plugin/orders/ingest', [
        'external_order_id' => (string) $order->get_id(),
        'channel'           => 'WOOCOMMERCE',
        'payment_status'    => $order->is_paid() ? 'PAID' : 'PENDING',
        'customer_name'     => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
        'customer_phone'    => $phone,
        'shipping_address'  => wp_strip_all_tags($order->get_formatted_shipping_address() ?: $order->get_formatted_billing_address()),
        'city_name'         => $order->get_shipping_city() ?: $order->get_billing_city(),
        'payment_method'    => $order->get_payment_method() ?: 'cod',
        'wc_status'         => $order->get_status(),
        'total_lkr'         => (string) $order->get_total(),
        'items'             => $line_items,
    ]);

    if (!is_wp_error($res) && !empty($res['success'])) {
        $order->update_meta_data('_omni_order_id', sanitize_text_field($res['order_id'] ?? ''));
        $order->update_meta_data('_omni_risk_level', sanitize_text_field($res['risk_level'] ?? 'LOW'));
        $order->update_meta_data('_omni_risk_label', sanitize_text_field($res['risk_label'] ?? 'Low Risk'));
        $order->update_meta_data('_omni_returns_frequency', sanitize_text_field($res['returns_frequency'] ?? 'No previous customer-fault returns'));
        $order->update_meta_data('_omni_phone_country_code', sanitize_text_field($res['phone_country_code'] ?? 'LK'));
        $order->update_meta_data('_omni_phone_country_name', sanitize_text_field($res['phone_country_name'] ?? 'Sri Lanka'));
        $order->update_meta_data('_omni_rto_strikes', (int) ($res['customer_fault_returns'] ?? $res['rto_strikes'] ?? 0));
        $order->update_meta_data('_omni_is_simulation', !empty($res['is_simulation']));
        $order->save();
    }
}

// Hook classic checkout, WooCommerce Block Checkout (Store API), and admin-created orders
add_action('woocommerce_checkout_order_processed', function ($order_id) {
    omni_ingest_wc_order($order_id);
}, 20, 1);

add_action('woocommerce_store_api_checkout_order_processed', function ($order) {
    omni_ingest_wc_order($order);
}, 20, 1);

add_action('woocommerce_new_order', function ($order_id) {
    omni_ingest_wc_order($order_id);
}, 20, 1);

/**
 * Returns the cached per-store Omni Gold optional sync toggles.
 * All 4 toggles default strictly to false so Free/Basics stores never push
 * inventory, stock, or customer data unless explicitly opted in on Omni Gold.
 */
function omni_get_sync_settings(): array {
    $raw = get_option('omni_sync_settings', []);
    if (!is_array($raw)) {
        $raw = [];
    }
    return [
        'inventory' => !empty($raw['inventory']),
        'stocks'    => !empty($raw['stocks']),
        'customers' => !empty($raw['customers']),
        'orders'    => !empty($raw['orders']),
    ];
}

/**
 * Persists the store's Omni Gold entitlement and per-store sync toggles returned by
 * /v1/plugin/verify-connection or /v1/plugin/sync/config.
 */
function omni_save_sync_policy(array $data): void {
    $entitled = !empty($data['gold_sync_entitled']);
    if (array_key_exists('gold_sync_entitled', $data)) {
        update_option('omni_gold_sync_entitled', $entitled ? '1' : '0');
    } else {
        $entitled = get_option('omni_gold_sync_entitled', '0') === '1';
    }

    if (isset($data['sync_settings']) && is_array($data['sync_settings'])) {
        $s = $data['sync_settings'];
        update_option('omni_sync_settings', [
            'inventory' => $entitled && !empty($s['inventory']),
            'stocks'    => $entitled && !empty($s['stocks']),
            'customers' => $entitled && !empty($s['customers']),
            'orders'    => $entitled && !empty($s['orders']),
        ]);
    } elseif (array_key_exists('gold_sync_entitled', $data) && !$entitled) {
        update_option('omni_sync_settings', [
            'inventory' => false,
            'stocks'    => false,
            'customers' => false,
            'orders'    => false,
        ]);
    }
}

/**
 * Builds normalized Omni product payload item(s) for a simple or variable WooCommerce product.
 */
function omni_build_wc_product_payload_items($product): array {
    if (!$product || !is_object($product)) {
        return [];
    }
    $category = '';
    $cat_ids = is_callable([$product, 'get_category_ids']) ? $product->get_category_ids() : [];
    if (!empty($cat_ids)) {
        $term = get_term((int) $cat_ids[0], 'product_cat');
        if ($term && !is_wp_error($term)) {
            $category = (string) $term->name;
        }
    }
    $is_active = ($product->get_status() === 'publish');
    $items = [];

    if (is_callable([$product, 'is_type']) && $product->is_type('variable')) {
        $children = is_callable([$product, 'get_children']) ? $product->get_children() : [];
        foreach ($children as $child_id) {
            $variation = wc_get_product($child_id);
            if (!$variation) {
                continue;
            }
            $vsku = trim((string) $variation->get_sku());
            if ($vsku === '') {
                $vsku = 'WC-' . $product->get_id() . '-V' . $variation->get_id();
            }
            $items[] = [
                'external_product_id' => (string) $product->get_id(),
                'external_variant_id' => (string) $variation->get_id(),
                'title'               => $variation->get_name() ?: $product->get_name(),
                'sku'                 => $vsku,
                'category'            => $category,
                'price_lkr'           => (string) ($variation->get_price() ?: '0'),
                'stock_quantity'      => (int) ($variation->get_stock_quantity() ?? 0),
                'is_active'           => $is_active && ($variation->get_status() === 'publish'),
                'warranty_months'     => 0,
            ];
        }
    }

    if (empty($items)) {
        $sku = trim((string) $product->get_sku());
        if ($sku === '') {
            $sku = 'WC-' . $product->get_id();
        }
        $items[] = [
            'external_product_id' => (string) $product->get_id(),
            'external_variant_id' => '',
            'title'               => $product->get_name(),
            'sku'                 => $sku,
            'category'            => $category,
            'price_lkr'           => (string) ($product->get_price() ?: '0'),
            'stock_quantity'      => (int) ($product->get_stock_quantity() ?? 0),
            'is_active'           => $is_active,
            'warranty_months'     => 0,
        ];
    }

    return $items;
}

/**
 * Syncs a single WooCommerce product (and its variations) to Omni when Inventory Sync is enabled.
 * Strictly gated behind loop guard + per-store opt-in setting.
 */
function omni_sync_single_wc_product(int $product_id): void {
    if (get_transient('omni_pull_in_progress')) {
        return;
    }
    $sync = omni_get_sync_settings();
    if (empty($sync['inventory']) || !Omni_API_Client::is_connected() || !function_exists('wc_get_product')) {
        return;
    }
    $product = wc_get_product($product_id);
    if (!$product || $product->get_status() !== 'publish') {
        return;
    }
    $items = omni_build_wc_product_payload_items($product);
    if (empty($items)) {
        return;
    }
    Omni_API_Client::post('/v1/plugin/products/sync', [
        'source'       => 'WOOCOMMERCE',
        'update_stock' => !empty($sync['stocks']),
        'products'     => $items,
    ]);
}

add_action('woocommerce_new_product', 'omni_sync_single_wc_product', 20, 1);
add_action('woocommerce_update_product', 'omni_sync_single_wc_product', 20, 1);

/**
 * Syncs stock quantity updates to Omni's Stock Ledger when Stocks Sync is enabled.
 * Strictly gated behind loop guard + per-store opt-in setting.
 */
function omni_sync_wc_product_stock($product_or_id): void {
    if (get_transient('omni_pull_in_progress')) {
        return;
    }
    $sync = omni_get_sync_settings();
    if (empty($sync['stocks']) || !Omni_API_Client::is_connected() || !function_exists('wc_get_product')) {
        return;
    }
    $product = is_object($product_or_id) ? $product_or_id : wc_get_product((int) $product_or_id);
    if (!$product) {
        return;
    }
    $is_variation = is_callable([$product, 'is_type']) && $product->is_type('variation');
    $sku = trim((string) $product->get_sku());
    if ($sku === '') {
        $sku = $is_variation
            ? ('WC-' . $product->get_parent_id() . '-V' . $product->get_id())
            : ('WC-' . $product->get_id());
    }
    Omni_API_Client::post('/v1/plugin/stocks/sync', [
        'source' => 'WOOCOMMERCE',
        'items'  => [[
            'sku'                 => $sku,
            'external_variant_id' => $is_variation ? (string) $product->get_id() : '',
            'stock_quantity'      => (int) ($product->get_stock_quantity() ?? 0),
        ]],
    ]);
}

add_action('woocommerce_product_set_stock', 'omni_sync_wc_product_stock', 20, 1);
add_action('woocommerce_variation_set_stock', 'omni_sync_wc_product_stock', 20, 1);

/**
 * Syncs a WooCommerce customer record to Omni's encrypted CRM when Customers Sync is enabled.
 */
function omni_sync_wc_customer(int $customer_id): void {
    $sync = omni_get_sync_settings();
    if (empty($sync['customers']) || !Omni_API_Client::is_connected() || !class_exists('WC_Customer')) {
        return;
    }
    try {
        $customer = new WC_Customer($customer_id);
    } catch (\Exception $e) {
        return;
    }
    $phone = trim((string) $customer->get_billing_phone());
    if ($phone === '') {
        return;
    }
    $full_name = trim($customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name());
    if ($full_name === '') {
        $full_name = trim((string) $customer->get_display_name());
    }
    $email = trim((string) ($customer->get_billing_email() ?: $customer->get_email()));
    $addr_parts = array_filter([
        trim((string) $customer->get_billing_address_1()),
        trim((string) $customer->get_billing_address_2()),
        trim((string) $customer->get_billing_city()),
        trim((string) $customer->get_billing_state()),
        trim((string) $customer->get_billing_postcode()),
    ]);
    Omni_API_Client::post('/v1/plugin/customers/sync', [
        'source'    => 'WOOCOMMERCE',
        'customers' => [[
            'external_customer_id' => (string) $customer_id,
            'full_name'            => $full_name !== '' ? $full_name : 'WooCommerce Customer',
            'phone'                => $phone,
            'email'                => $email,
            'address'              => implode(', ', $addr_parts),
        ]],
    ]);
}

add_action('woocommerce_created_customer', 'omni_sync_wc_customer', 20, 1);
add_action('woocommerce_update_customer', 'omni_sync_wc_customer', 20, 1);

// Push WooCommerce order status changes to Omni Dashboard (loop-safe)
add_action('woocommerce_order_status_changed', function ($order_id, $old_status, $new_status) {
    if (get_transient('omni_pull_in_progress') || !Omni_API_Client::is_connected()) {
        return;
    }
    Omni_API_Client::post('/v1/plugin/orders/sync-status', [
        'external_order_id' => (string) $order_id,
        'wc_status'         => (string) $new_status,
    ]);
}, 20, 3);

/**
 * Syncs WooCommerce store configuration (Payment Gateways, Shipping Zones & Methods,
 * Product Categories, Active Coupons, Tax & Environment Telemetry) to Omni Dashboard (v1.3.0).
 */
function omni_sync_wc_store_config() {
    if (!function_exists('WC')) {
        return new WP_Error('no_wc', 'WooCommerce is not active.');
    }

    // 1. Payment Gateways
    $gateways = [];
    if (WC()->payment_gateways()) {
        foreach (WC()->payment_gateways()->payment_gateways() as $gw) {
            $gateways[] = [
                'id'           => (string) $gw->id,
                'title'        => wp_strip_all_tags((string) $gw->get_title()),
                'method_title' => wp_strip_all_tags((string) $gw->get_method_title()),
                'enabled'      => ($gw->enabled === 'yes'),
            ];
        }
    }

    // 2. Shipping Zones & Methods
    $shipping_zones = [];
    if (class_exists('WC_Shipping_Zones')) {
        $zones = WC_Shipping_Zones::get_zones();
        $zone0 = new WC_Shipping_Zone(0);
        $zones[] = [
            'zone_id'          => 0,
            'zone_name'        => $zone0->get_zone_name() ?: 'Islandwide / Rest of World',
            'shipping_methods' => $zone0->get_shipping_methods(),
        ];
        foreach ($zones as $z) {
            $methods = [];
            foreach (($z['shipping_methods'] ?? []) as $m) {
                $methods[] = [
                    'id'      => (string) ($m->id ?? ''),
                    'title'   => wp_strip_all_tags((string) ($m->title ?? '')),
                    'enabled' => (($m->enabled ?? 'no') === 'yes'),
                    'cost'    => isset($m->cost) ? (string) $m->cost : '',
                ];
            }
            $shipping_zones[] = [
                'zone_id'   => (int) ($z['zone_id'] ?? $z['id'] ?? 0),
                'zone_name' => (string) ($z['zone_name'] ?? 'Shipping Zone'),
                'methods'   => $methods,
            ];
        }
    }

    // 3. Product Categories
    $categories = [];
    $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 100]);
    if (!is_wp_error($terms) && is_array($terms)) {
        foreach ($terms as $t) {
            $categories[] = [
                'id'    => (int) $t->term_id,
                'name'  => (string) $t->name,
                'slug'  => (string) $t->slug,
                'count' => (int) $t->count,
            ];
        }
    }

    // 4. Active Coupons
    $coupons = [];
    $coupon_posts = get_posts(['post_type' => 'shop_coupon', 'post_status' => 'publish', 'numberposts' => 50]);
    foreach ($coupon_posts as $cp) {
        $c = new WC_Coupon($cp->ID);
        $coupons[] = [
            'code'          => (string) $c->get_code(),
            'discount_type' => (string) $c->get_discount_type(),
            'amount'        => (string) $c->get_amount(),
            'usage_count'   => (int) $c->get_usage_count(),
        ];
    }

    // 5. Tax & Environment Telemetry
    $hpos = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')
        && wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled();

    return Omni_API_Client::post('/v1/plugin/store-config/sync', [
        'payment_gateways' => $gateways,
        'shipping_zones'   => $shipping_zones,
        'categories'       => $categories,
        'active_coupons'   => $coupons,
        'tax_settings'     => [
            'currency'           => get_woocommerce_currency(),
            'taxes_enabled'      => wc_tax_enabled(),
            'prices_include_tax' => wc_prices_include_tax(),
        ],
        'environment_info' => [
            'site_url'       => home_url(),
            'wp_version'     => get_bloginfo('version'),
            'wc_version'     => defined('WC_VERSION') ? WC_VERSION : '',
            'php_version'    => PHP_VERSION,
            'hpos_enabled'   => (bool) $hpos,
            'store_address'  => (string) get_option('woocommerce_store_address', ''),
            'store_city'     => (string) get_option('woocommerce_store_city', ''),
            'store_postcode' => (string) get_option('woocommerce_store_postcode', ''),
        ],
    ]);
}
