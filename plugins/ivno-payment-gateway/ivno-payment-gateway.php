<?php
/**
 * Plugin Name:        Ivno Payment Gateway with Instant Approval
 * Plugin URI:         https://ivno.io
 * Description:        Accept Credit/Debit Cards, Apple Pay, Google Pay, and Crypto on your store. Includes Cart Abandonment Recovery, Native Modal Checkout, Crypto Selection & KYC Discounts.
 * Version:            3.2.1
 * Author:             Ivno
 * Author URI:         https://ivno.io
 * License:            GPLv2 or later
 * License URI:        https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:        ivno-payment-gateway
 * WC requires at least: 5.0
 * WC tested up to:    9.0
 */

if (!defined('WPINC')) {
    die;
}

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', 'ivno_gateway_init', 11);

//Clean up the self-healing cron when the plugin is deactivated
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('ivno_heal_pending_orders');
});

function ivno_gateway_init() {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    if (!class_exists('Ivno_WC_Gateway')) {
        class Ivno_WC_Gateway extends WC_Payment_Gateway {
            public $api_key;
            public $api_secret;
            public $webhook_secret;
            public $api_url;
            public $custom_logo;
            public $testmode;
            public $enable_modal;
            public $enable_fiat;
            public $enable_crypto;
            public $crypto_title;
            public $enabled_crypto_assets;
            public $crypto_api_key;
            public $crypto_api_secret;
            public $crypto_webhook_secret;
            public $crypto_webhook_url;
            public $minimum_order_amount;
            public $last_debug_wallet_source;
            public $last_debug_raw_wallet_combos = [];
            public $last_debug_all_keys_upper = [];
            public $last_debug_saved_selection = [];

            const WALLET_LOOKUP_FAILED_TRANSIENT = 'ivno_wallet_lookup_failed_notice';

            public function __construct() {
                $this->id = 'ivno';
                $this->method_title = __('Ivno Payment Gateway', 'ivno-payment-gateway');
                $this->method_description = __('Accept Credit/Debit Cards, Apple Pay, Google Pay, and Crypto via Ivno.', 'ivno-payment-gateway');

                $this->init_form_fields();
                $this->init_settings();

                $this->enabled = $this->get_option('enabled');
                $this->title = $this->get_option('title');
                $this->description = $this->get_option('description');

                if (empty(trim((string) $this->description))) {
                    $this->description = __('Pay with credit/debit card, Apple Pay, Google Pay, or Crypto.', 'ivno-payment-gateway');
                }

                $this->api_key = self::sanitize_api_credential($this->get_option('api_key'));
                $this->api_secret = self::sanitize_api_credential($this->get_option('api_secret'));
                $this->webhook_secret = self::sanitize_api_credential($this->get_option('webhook_secret'));
                $this->custom_logo = $this->get_option('custom_logo');
                $this->enable_fiat = $this->get_option('enable_fiat', 'yes');
                $this->enable_crypto = $this->get_option('enable_crypto', 'yes');
                $this->crypto_title = $this->get_option('crypto_title', __('Crypto', 'ivno-payment-gateway'));
                $this->enabled_crypto_assets = $this->get_option('enabled_crypto_assets', []);

                if (!is_array($this->enabled_crypto_assets)) {
                    $this->enabled_crypto_assets = [];
                }

                $this->crypto_api_key = self::sanitize_api_credential($this->get_option('crypto_api_key', ''));
                $this->crypto_api_secret = self::sanitize_api_credential($this->get_option('crypto_api_secret', ''));
                $this->crypto_webhook_secret = self::sanitize_api_credential($this->get_option('crypto_webhook_secret', ''));
                $this->crypto_webhook_url = trim((string) $this->get_option('crypto_webhook_url', ''));
                $this->minimum_order_amount = (float) $this->get_option('minimum_order_amount', '20');

                $this->icon = !empty($this->custom_logo) ? $this->custom_logo : plugins_url('assets/ivno-icon.png', __FILE__);
                $this->testmode = (strpos($this->api_key, 'iv_test_') === 0);
                $this->api_url = 'https://app.ivno.io/api/ivno/v1';

                $this->supports = array(
                    'products',
                    'subscriptions',
                    'subscription_cancellation',
                    'subscription_suspension',
                    'subscription_reactivation',
                    'subscription_amount_changes',
                    'subscription_date_changes',
                    'subscription_payment_method_change',
                    'subscription_payment_method_change_customer',
                    'subscription_payment_method_change_admin',
                    'multiple_subscriptions'
                );

                add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
                add_action('woocommerce_api_ivno_webhook', array($this, 'handle_webhook'));
                add_action('woocommerce_receipt_' . $this->id, array($this, 'receipt_page'));
                add_action('woocommerce_admin_order_data_after_billing_address', array($this, 'render_admin_order_meta_box'), 20, 1);
                add_action('woocommerce_checkout_process', array($this, 'validate_crypto_selection'));
				add_action('woocommerce_before_thankyou', array($this, 'maybe_heal_order_on_thankyou'), 10, 1);
				add_action('init', array($this, 'schedule_healing_cron'));
            }

            public static function sanitize_api_credential($value) {
                $value = (string) $value;
                $value = preg_replace('/[\x{FEFF}\x{200B}-\x{200D}\x{00A0}\x{2060}]/u', '', $value);
                $value = preg_replace('/[\x00-\x1F\x7F]/', '', $value);
                return trim((string) $value);
            }

            public function process_admin_options() {
                $old_crypto_api_key = self::sanitize_api_credential($this->get_option('crypto_api_key', ''));
                $saved = parent::process_admin_options();
                $option_key = 'woocommerce_' . $this->id . '_settings';
                $current_settings = get_option($option_key, []);

                if (!is_array($current_settings)) {
                    return $saved;
                }

                $credential_fields = ['api_key', 'api_secret', 'webhook_secret', 'crypto_api_key', 'crypto_api_secret', 'crypto_webhook_secret'];
                $changed = false;

                foreach ($credential_fields as $field) {
                    if (isset($current_settings[$field]) && $current_settings[$field] !== '') {
                        $clean = self::sanitize_api_credential($current_settings[$field]);
                        if ($clean !== $current_settings[$field]) {
                            $current_settings[$field] = $clean;
                            $changed = true;
                        }
                    }
                }

                if ($changed) {
                    update_option($option_key, $current_settings);
                    $this->api_key = self::sanitize_api_credential($current_settings['api_key'] ?? $this->api_key);
                    $this->api_secret = self::sanitize_api_credential($current_settings['api_secret'] ?? $this->api_secret);
                    $this->webhook_secret = self::sanitize_api_credential($current_settings['webhook_secret'] ?? $this->webhook_secret);
                    $this->crypto_api_key = self::sanitize_api_credential($current_settings['crypto_api_key'] ?? $this->crypto_api_key);
                    $this->crypto_api_secret = self::sanitize_api_credential($current_settings['crypto_api_secret'] ?? $this->crypto_api_secret);
                    $this->crypto_webhook_secret = self::sanitize_api_credential($current_settings['crypto_webhook_secret'] ?? $this->crypto_webhook_secret);
                }

                $new_crypto_api_key = self::sanitize_api_credential($current_settings['crypto_api_key'] ?? '');

                if (!empty($old_crypto_api_key)) {
                    delete_transient('ivno_wallet_assets_' . md5($old_crypto_api_key));
                }
                if (!empty($new_crypto_api_key)) {
                    delete_transient('ivno_wallet_assets_' . md5($new_crypto_api_key));
                }

                return $saved;
            }

            private function is_valid_checkout_request() {
                if (!isset($_POST['woocommerce-process-checkout-nonce'])) {
                    return false;
                }
                $nonce = sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce']));
                return wp_verify_nonce($nonce, 'woocommerce-process_checkout');
            }

            private function is_fiat_enabled() {
                return $this->enable_fiat === 'yes';
            }

            private function is_crypto_enabled() {
                return $this->enable_crypto === 'yes';
            }

            private function get_default_payment_variant() {
                if ($this->is_crypto_enabled()) {
                    return 'crypto';
                }
                if ($this->is_fiat_enabled()) {
                    return 'fiat';
                }
                return '';
            }

            public static function get_supported_crypto_options() {
                return [
                    'BTC:BTC'      => 'Bitcoin (BTC) — Bitcoin',
                    'ETH:ETH'      => 'Ethereum (ETH) — Ethereum',
                    'SOL:SOL'      => 'Solana (SOL) — Solana',
                    'LTC:LTC'      => 'Litecoin (LTC) — Litecoin',
                    'XMR:XMR'      => 'Monero (XMR) — Monero',
                    'DOGE:DOGE'    => 'Dogecoin (DOGE) — Dogecoin',
                    'ADA:ADA'      => 'Cardano (ADA) — Cardano',
                    'TRX:TRX'      => 'Tron (TRX) — Tron',
                    'USDT:TRX'     => 'Tether (USDT) — Tron',
                    'USDT:ETH'     => 'Tether (USDT) — Ethereum',
                    'USDT:POLYGON' => 'Tether (USDT) — Polygon',
                    'USDT:BSC'     => 'Tether (USDT) — BNB Smart Chain',
                    'USDC:POLYGON' => 'USD Coin (USDC) — Polygon',
                    'USDC:ETH'     => 'USD Coin (USDC) — Ethereum',
                    'USDC:BSC'     => 'USD Coin (USDC) — BNB Smart Chain',
                    'USDC:ARB'     => 'USD Coin (USDC) — Arbitrum',
                    'USDC:OP'      => 'USD Coin (USDC) — Optimism',
                    'USDC:SOL'     => 'USD Coin (USDC) — Solana',
                ];
            }

            private function resolve_merchant_user_id() {
                global $wpdb;
                $merchant_user_id = 0;
                $logger = wc_get_logger();
                $log_context = ['source' => 'ivno-crypto'];

                if (!empty($this->crypto_api_key)) {
                    $cache_key = 'ivno_merchant_id_by_crypto_key_' . md5($this->crypto_api_key);
                    $cached = wp_cache_get($cache_key, 'ivno_crypto');
                    if (false !== $cached) {
                        $merchant_user_id = (int) $cached;
                    } else {
                        $merchant_user_id = (int) $wpdb->get_var($wpdb->prepare(
                            "SELECT merchant_user_id FROM {$wpdb->prefix}ivno_crypto_api_credentials WHERE api_key = %s ORDER BY id DESC LIMIT 1",
                            $this->crypto_api_key
                        ));
                        wp_cache_set($cache_key, $merchant_user_id, 'ivno_crypto', 60);
                    }
                    if ($merchant_user_id > 0) {
                        $logger->debug('Ivno: Resolved merchant_user_id locally via Crypto API Key.', $log_context + [
                            'merchant_user_id' => $merchant_user_id,
                        ]);
                    }
                }

                if ($merchant_user_id <= 0 && !empty($this->api_key)) {
                    $cache_key = 'ivno_merchant_id_by_fiat_key_' . md5($this->api_key);
                    $cached = wp_cache_get($cache_key, 'ivno_crypto');
                    if (false !== $cached) {
                        $merchant_user_id = (int) $cached;
                    } else {
                        $merchant_user_id = (int) $wpdb->get_var($wpdb->prepare(
                            "SELECT user_id FROM {$wpdb->prefix}ivno_merchants WHERE api_key = %s LIMIT 1",
                            $this->api_key
                        ));
                        wp_cache_set($cache_key, $merchant_user_id, 'ivno_crypto', 60);
                    }
                    if ($merchant_user_id > 0) {
                        $logger->debug('Ivno: Resolved merchant_user_id locally via Fiat API Key fallback.', $log_context + [
                            'merchant_user_id' => $merchant_user_id,
                        ]);
                    }
                }

                if ($merchant_user_id <= 0) {
                    $logger->debug(
                        'Ivno: Could not resolve merchant_user_id from local tables (expected on a separate install). Will attempt remote API wallet check instead.',
                        $log_context
                    );
                }

                return $merchant_user_id;
            }

            public static function fetch_wallet_backed_assets_from_api($crypto_api_key, $crypto_api_secret, $all_keys_upper) {
                $crypto_api_key = self::sanitize_api_credential($crypto_api_key);
                $crypto_api_secret = self::sanitize_api_credential($crypto_api_secret);

                if (empty($crypto_api_key) || empty($crypto_api_secret)) {
                    return null;
                }

                $logger = wc_get_logger();
                $log_context = ['source' => 'ivno-crypto'];
                $cache_key = 'ivno_wallet_assets_' . md5($crypto_api_key);
                $cache_ttl = (int) apply_filters('ivno_crypto_wallet_lookup_cache_ttl', 10);
                $cached = ($cache_ttl > 0) ? get_transient($cache_key) : false;

                if (is_array($cached)) {
                    return array_values(array_intersect($cached, $all_keys_upper));
                }

                $endpoint = apply_filters(
                    'ivno_crypto_wallet_lookup_endpoint',
                    'https://ivno.io/api/ivno-crypto/v1/merchant/wallets/active'
                );

                $response = wp_remote_get($endpoint, [
                    'headers'   => [
                        'X-Api-Key'    => $crypto_api_key,
                        'X-Api-Secret' => $crypto_api_secret,
                    ],
                    'timeout'   => 15,
                    'sslverify' => true,
                ]);

                if (is_wp_error($response)) {
                    $logger->error('Ivno: Remote wallet lookup failed (transport error): ' . $response->get_error_message(), $log_context);
                    set_transient(self::WALLET_LOOKUP_FAILED_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS);
                    return null;
                }

                $code = wp_remote_retrieve_response_code($response);
                $raw_body = wp_remote_retrieve_body($response);
                $body = json_decode($raw_body, true);

                if ($code < 200 || $code >= 300 || empty($body['success']) || !isset($body['wallets']) || !is_array($body['wallets'])) {
                    $logger->error('Ivno: Remote wallet lookup failed (unexpected response).', $log_context + [
                        'http_code' => $code,
                        'endpoint'  => $endpoint,
                        'raw_body'  => $raw_body,
                    ]);
                    set_transient(self::WALLET_LOOKUP_FAILED_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS);
                    return null;
                }

                $assets = [];
                foreach ($body['wallets'] as $wallet) {
                    $currency = strtoupper(trim((string) ($wallet['currency'] ?? '')));
                    $network  = strtoupper(trim((string) ($wallet['network'] ?? '')));
                    $is_active = !array_key_exists('is_active', $wallet) || !empty($wallet['is_active']);

                    if ($currency === '' || $network === '' || !$is_active) {
                        continue;
                    }
                    $assets[] = $currency . ':' . $network;
                }

                $assets = array_values(array_unique($assets));

                if ($cache_ttl > 0) {
                    set_transient($cache_key, $assets, $cache_ttl);
                }
                delete_transient(self::WALLET_LOOKUP_FAILED_TRANSIENT);

                $logger->debug('Ivno: Remote wallet lookup succeeded.', $log_context + ['assets' => $assets]);
                return array_values(array_intersect($assets, $all_keys_upper));
            }

            public function get_enabled_crypto_options() {
                global $wpdb;
                $all_options = self::get_supported_crypto_options();
                $all_keys_upper = array_map('strtoupper', array_keys($all_options));
                $saved_selection = is_array($this->enabled_crypto_assets)
                    ? array_map('strtoupper', $this->enabled_crypto_assets)
                    : [];
                $merchant_user_id = $this->resolve_merchant_user_id();
                $wallet_backed_assets = [];
                $wallet_source = 'none';
                $raw_wallet_combos = [];

                if ($merchant_user_id > 0) {
                    $wallets_table_exists = $this->debug_panel_table_exists($wpdb->prefix . 'ivno_crypto_wallets');
                    if ($wallets_table_exists) {
                        $cache_key = 'ivno_local_wallet_rows_' . $merchant_user_id;
                        $cached_rows = wp_cache_get($cache_key, 'ivno_crypto');
                        if (false !== $cached_rows) {
                            $wallet_rows = $cached_rows;
                        } else {
                            $wallet_rows = $wpdb->get_results($wpdb->prepare(
                                "SELECT currency, network, wallet_address
                                FROM {$wpdb->prefix}ivno_crypto_wallets
                                WHERE merchant_user_id = %d
                                AND is_active = 1",
                                $merchant_user_id
                            ));
                            wp_cache_set($cache_key, $wallet_rows, 'ivno_crypto', 30);
                        }

                        if (!empty($wallet_rows)) {
                            foreach ($wallet_rows as $wallet) {
                                $currency = strtoupper(trim((string) $wallet->currency));
                                $network  = strtoupper(trim((string) $wallet->network));
                                $address  = trim((string) $wallet->wallet_address);
                                if ($currency === '' || $network === '' || $address === '') {
                                    continue;
                                }
                                $raw_wallet_combos[] = $currency . ':' . $network;
                            }
                        }

                        $raw_wallet_combos = array_values(array_unique($raw_wallet_combos));
                        $wallet_backed_assets = array_values(array_intersect($raw_wallet_combos, $all_keys_upper));
                        $wallet_source = 'local_table';

                        if (empty($raw_wallet_combos)) {
                            $meta_assets = get_user_meta($merchant_user_id, 'ivno_crypto_wallet_backed_assets', true);
                            if (is_array($meta_assets) && !empty($meta_assets)) {
                                $meta_assets = array_map(function ($item) {
                                    return strtoupper(wc_clean((string) $item));
                                }, $meta_assets);
                                $wallet_backed_assets = array_values(array_intersect($meta_assets, $all_keys_upper));
                                $wallet_source = 'user_meta_fallback_empty_live_query';
                            }
                        }
                    } else {
                        $meta_assets = get_user_meta($merchant_user_id, 'ivno_crypto_wallet_backed_assets', true);
                        if (!is_array($meta_assets)) {
                            $meta_assets = [];
                        }
                        $meta_assets = array_map(function ($item) {
                            return strtoupper(wc_clean((string) $item));
                        }, $meta_assets);
                        $wallet_backed_assets = array_values(array_intersect($meta_assets, $all_keys_upper));
                        $wallet_source = 'user_meta_fallback_no_table';
                    }
                }

                if (empty($wallet_backed_assets)) {
                    $remote_assets = self::fetch_wallet_backed_assets_from_api(
                        $this->crypto_api_key,
                        $this->crypto_api_secret,
                        $all_keys_upper
                    );
                    if (is_array($remote_assets) && !empty($remote_assets)) {
                        $wallet_backed_assets = $remote_assets;
                        $wallet_source = 'remote_api';
                    } elseif (is_array($remote_assets)) {
                        $wallet_source = 'remote_api_empty';
                    } else {
                        $wallet_source = ($wallet_source === 'none') ? 'remote_api_unreachable' : $wallet_source;
                    }
                }

                $this->last_debug_wallet_source     = $wallet_source;
                $this->last_debug_raw_wallet_combos = $raw_wallet_combos;
                $this->last_debug_all_keys_upper    = $all_keys_upper;
                $this->last_debug_saved_selection   = $saved_selection;

$final_options_keys = !empty($saved_selection)
    ? array_values(array_intersect($wallet_backed_assets, $saved_selection))
    : $wallet_backed_assets;
				
if (empty($final_options_keys) && !empty($saved_selection)) {
    $final_options_keys = array_values(array_intersect($all_keys_upper, $saved_selection));
}

$final_options = [];
foreach ($all_options as $key => $label) {
    if (in_array(strtoupper($key), $final_options_keys, true)) {
        $final_options[$key] = $label;
    }
}

                return $final_options;
            }

            public function is_crypto_asset_enabled($asset) {
                $asset = strtoupper(wc_clean((string) $asset));
                $enabled = $this->get_enabled_crypto_options();
                return isset($enabled[$asset]);
            }

            public static function is_debug_requested() {
                if (!current_user_can('manage_woocommerce')) {
                    return false;
                }
                return !empty($_GET['ivno_debug']);
            }

            private function debug_panel_table_exists($table_name) {
                global $wpdb;
                $table_name = (string) $table_name;
                $cache_key = 'ivno_debug_table_exists_' . md5($table_name);
                $cached = wp_cache_get($cache_key, 'ivno_debug');
                if (false !== $cached) {
                    return (bool) $cached;
                }
                $exists = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
                wp_cache_set($cache_key, $exists, 'ivno_debug', 60);
                return $exists;
            }

            private function debug_panel_wallet_count($merchant_user_id) {
                global $wpdb;
                $merchant_user_id = (int) $merchant_user_id;
                if ($merchant_user_id <= 0) {
                    return 0;
                }
                $cache_key = 'ivno_debug_wallet_count_' . $merchant_user_id;
                $cached = wp_cache_get($cache_key, 'ivno_debug');
                if (false !== $cached) {
                    return (int) $cached;
                }
                $count = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}ivno_crypto_wallets WHERE merchant_user_id = %d AND is_active = 1",
                    $merchant_user_id
                ));
                wp_cache_set($cache_key, $count, 'ivno_debug', 60);
                return $count;
            }

            public function get_debug_diagnostics() {
                global $wpdb;
                $all_keys_upper = array_map('strtoupper', array_keys(self::get_supported_crypto_options()));
                $merchant_user_id = $this->resolve_merchant_user_id();
                $merchants_table_exists = $this->debug_panel_table_exists($wpdb->prefix . 'ivno_merchants');
                $credentials_table_exists = $this->debug_panel_table_exists($wpdb->prefix . 'ivno_crypto_api_credentials');
                $wallets_table_exists = $this->debug_panel_table_exists($wpdb->prefix . 'ivno_crypto_wallets');
                $resolved_merchant_business_name = '';

                if ($merchant_user_id > 0 && $merchants_table_exists) {
                    $cache_key = 'ivno_debug_merchant_name_' . $merchant_user_id;
                    $cached_name = wp_cache_get($cache_key, 'ivno_debug');
                    if (false !== $cached_name) {
                        $resolved_merchant_business_name = $cached_name;
                    } else {
                        $resolved_merchant_business_name = (string) $wpdb->get_var($wpdb->prepare(
                            "SELECT business_name FROM {$wpdb->prefix}ivno_merchants WHERE user_id = %d LIMIT 1",
                            $merchant_user_id
                        ));
                        wp_cache_set($cache_key, $resolved_merchant_business_name, 'ivno_debug', 60);
                    }
                }

                $local_wallet_count = 0;
                if ($merchant_user_id > 0 && $wallets_table_exists) {
                    $local_wallet_count = $this->debug_panel_wallet_count($merchant_user_id);
                }

                $remote_assets = self::fetch_wallet_backed_assets_from_api($this->crypto_api_key, $this->crypto_api_secret, $all_keys_upper);
                $cart_total = 0.0;
                if (function_exists('WC') && WC()->cart) {
                    $cart_total = (float) WC()->cart->get_total('edit');
                }

                $minimum_order_amount = (float) $this->minimum_order_amount;
                $passes_minimum = ($minimum_order_amount <= 0) || ($cart_total >= $minimum_order_amount);

                $credential_checks = [];
                $credential_map = [
                    'Fiat API Key'      => $this->api_key,
                    'Fiat API Secret'   => $this->api_secret,
                    'Crypto API Key'    => $this->crypto_api_key,
                    'Crypto API Secret' => $this->crypto_api_secret,
                ];

                foreach ($credential_map as $label => $value) {
                    $credential_checks[$label] = [
                        'configured'  => !empty($value),
                        'looks_clean' => ($value === self::sanitize_api_credential($value)),
                    ];
                }

                $this->get_enabled_crypto_options();

                return [
                    'gateway_enabled'                  => ($this->enabled === 'yes'),
                    'crypto_api_key_configured'       => !empty($this->crypto_api_key),
                    'fiat_api_key_configured'         => !empty($this->api_key),
                    'credential_checks'               => $credential_checks,
                    'merchants_table_exists'          => $merchants_table_exists,
                    'credentials_table_exists'        => $credentials_table_exists,
                    'wallets_table_exists'            => $wallets_table_exists,
                    'merchant_user_id'                => $merchant_user_id,
                    'resolved_merchant_business_name' => $resolved_merchant_business_name,
                    'local_wallet_count'              => $local_wallet_count,
                    'remote_assets'                   => $remote_assets,
                    'minimum_order_amount'            => $minimum_order_amount,
                    'cart_total'                      => $cart_total,
                    'passes_minimum'                  => $passes_minimum,
                    'wallet_source'                   => $this->last_debug_wallet_source ?? 'not_computed',
                    'raw_wallet_combos'               => $this->last_debug_raw_wallet_combos ?? [],
                    'all_keys_upper_sample'           => array_slice($this->last_debug_all_keys_upper ?? [], 0, 30),
                    'saved_selection'                 => $this->last_debug_saved_selection ?? [],
                ];
            }

            private function maybe_render_debug_panel() {
                if (!self::is_debug_requested()) {
                    return;
                }
                $data = $this->get_debug_diagnostics();
                echo '<div style="background:#fff3cd;border:1px solid #ffe08a;padding:14px;border-radius:8px;margin:15px 0;font-family:monospace;font-size:12px;">';
                echo '<strong>Ivno Debug Panel (Classic Checkout)</strong> (admin only — remove <code>?ivno_debug=1</code> from the URL when done)<br><br>';
                echo 'Gateway Enabled: ' . ($data['gateway_enabled'] ? 'YES' : 'NO') . '<br>';
                echo 'Crypto API Key configured: ' . ($data['crypto_api_key_configured'] ? 'YES' : 'NO') . '<br>';
                echo 'Fiat API Key configured: ' . ($data['fiat_api_key_configured'] ? 'YES' : 'NO') . '<br>';
                foreach ($data['credential_checks'] as $label => $check) {
                    echo esc_html($label) . ' looks clean (no hidden characters): ' . ($check['looks_clean'] ? 'YES' : 'NO — re-paste this field, it may contain invisible characters') . '<br>';
                }
                echo 'wp_ivno_merchants table exists locally: ' . ($data['merchants_table_exists'] ? 'YES' : 'NO') . '<br>';
                echo 'wp_ivno_crypto_api_credentials table exists locally: ' . ($data['credentials_table_exists'] ? 'YES' : 'NO') . '<br>';
                echo 'wp_ivno_crypto_wallets table exists locally: ' . ($data['wallets_table_exists'] ? 'YES' : 'NO') . '<br>';
                echo 'Resolved merchant_user_id (local lookup): ' . intval($data['merchant_user_id']) . '<br>';
                if ($data['merchant_user_id'] > 0) {
                    echo 'Resolved account business name: <strong>' . esc_html($data['resolved_merchant_business_name'] ?: '(no business_name on file)') . '</strong>';
                    echo ' &mdash; <span style="color:#92400e;">if this is not YOUR business, your configured API key(s) belong to a different Ivno account.</span><br>';
                } else {
                    echo '<span style="color:#0369a1;">merchant_user_id is 0 — this is expected/normal if your Crypto Admin plugin runs on a separate WordPress install. The remote API check below is what matters in this case.</span><br>';
                }
                echo 'Local active wallet rows found: ' . intval($data['local_wallet_count']) . '<br>';
                echo 'Remote API wallet check (GET /merchant/wallets/active) result: ';
                if ($data['remote_assets'] === null) {
                    echo 'FAILED / UNREACHABLE — check WooCommerce → Status → Logs (source: ivno-crypto) for the exact HTTP code/response.';
                } elseif (empty($data['remote_assets'])) {
                    echo 'Reachable, but returned NO active wallet-backed assets for this Crypto API Key.';
                } else {
                    echo esc_html(implode(', ', $data['remote_assets']));
                }
                echo '<br>';
                echo 'Minimum order amount required: ' . esc_html(wc_format_decimal($data['minimum_order_amount'], 2)) . '<br>';
                echo 'Current cart total: ' . esc_html(wc_format_decimal($data['cart_total'], 2)) . '<br>';
                echo 'Cart passes minimum: ' . ($data['passes_minimum'] ? 'YES' : 'NO — this is why Ivno may be hidden at checkout') . '<br>';
                echo '<hr><strong>Crypto Wallet Resolution Detail:</strong><br>';
                echo 'Wallet data source used: <strong>' . esc_html($data['wallet_source']) . '</strong><br>';
                echo 'Raw wallet combos found in local table (currency:network): ' . esc_html(implode(', ', $data['raw_wallet_combos']) ?: '(none / not applicable)') . '<br>';
                echo 'Your "Enabled Cryptocurrencies" selection: ' . esc_html(implode(', ', $data['saved_selection']) ?: '(none set — no restriction)') . '<br>';
                echo 'Sample of this plugin\'s known supported keys: ' . esc_html(implode(', ', $data['all_keys_upper_sample'])) . (count($data['all_keys_upper_sample']) >= 30 ? '...' : '') . '<br>';
                echo '<span style="color:#92400e;">If wallet_source shows "remote_api_empty" or "remote_api_unreachable", the issue is on the remote Ivno API side (check your Crypto API Key/Secret and the remote wallet check result above), not in this plugin\'s local logic.</span><br>';
                echo '</div>';
            }

            public function init_form_fields() {
                $fiat_webhook_url = esc_url(add_query_arg('wc-api', 'ivno_webhook', home_url('/')));
                $crypto_webhook_url = esc_url(add_query_arg('wc-api', 'ivno_webhook', home_url('/')));
                $kyc_discount_description = sprintf(
                    '<div style="margin-top:8px; line-height:1.6; max-width:800px;">
                    <strong style="color:#00a32a; display:block; margin-bottom:6px; font-size:13px;">%s</strong>
                    %s
                    </div>',
                    esc_html__('🚀 Turn KYC Friction into Fast Conversions!', 'ivno-payment-gateway'),
                    esc_html__('Identity verification keeps payments secure, but extra steps can sometimes cause checkout hesitation. By offering an instant automated reward when customers select Ivno, you transform that friction into a perk.', 'ivno-payment-gateway')
                );

                $this->form_fields = array(
                    'enabled' => array(
                        'title'   => __('Enable/Disable', 'ivno-payment-gateway'),
                        'type'    => 'checkbox',
                        'label'   => __('Enable Ivno Payment Gateway', 'ivno-payment-gateway'),
                        'default' => 'yes'
                    ),
                    'title' => array(
                        'title'   => __('Title', 'ivno-payment-gateway'),
                        'type'    => 'text',
                        'default' => __('Credit/ Debit Cards, Apple Pay, GPay & Crypto', 'ivno-payment-gateway'),
                    ),
                    'description' => array(
                        'title'   => __('Description', 'ivno-payment-gateway'),
                        'type'    => 'textarea',
                        'default' => __('Pay with credit/debit card, Apple Pay, Google Pay & Crypto.', 'ivno-payment-gateway'),
                    ),
                    'minimum_order_amount' => array(
                        'title'       => __('Minimum Order Amount', 'ivno-payment-gateway'),
                        'type'        => 'number',
                        'description' => __('Ivno will be hidden at checkout for carts below this amount (store currency). Set to 0 to always show Ivno regardless of cart total. Applied identically on both classic and block-based checkout.', 'ivno-payment-gateway'),
                        'default'     => '20',
                        'desc_tip'    => true,
                        'custom_attributes' => array(
                            'step' => '0.01',
                            'min'  => '0'
                        ),
                    ),
                    'enable_fiat' => array(
                        'title'   => __('Enable Card / Fiat Option', 'ivno-payment-gateway'),
                        'type'    => 'checkbox',
                        'label'   => __('Allow customers to choose Credit / Debit Card, Apple Pay, and Google Pay', 'ivno-payment-gateway'),
                        'default' => 'yes'
                    ),
                    'api_key' => array(
                        'title'       => __('Fiat API Key', 'ivno-payment-gateway'),
                        'type'        => 'text',
                        'description' => __('Starts with iv_live_ or iv_test_', 'ivno-payment-gateway'),
                    ),
                    'api_secret' => array(
                        'title' => __('Fiat API Secret', 'ivno-payment-gateway'),
                        'type'  => 'password',
                    ),
                    'webhook_info' => array(
                        'title' => __('Fiat Webhook URL', 'ivno-payment-gateway'),
                        'type'  => 'title',
                        'description' => sprintf(
                            __(
                                'Copy and paste this exact URL into your <strong>Ivno Merchant Dashboard → Webhooks</strong> tab under <strong>Webhook URL</strong>:<br><br><code style="font-size:13px; padding:8px 12px; background:#f0f0f1; display:inline-block; border:1px solid #ccd0d4; border-radius:4px; user-select:all; cursor:pointer;">%s</code><br><br>Then copy the <strong>Webhook Secret</strong> from the same tab and paste it below.',
                                'ivno-payment-gateway'
                            ),
                            $fiat_webhook_url
                        ),
                    ),
                    'webhook_secret' => array(
                        'title'       => __('Fiat Webhook Secret', 'ivno-payment-gateway'),
                        'type'        => 'text',
                        'description' => __('Paste the Fiat Webhook Secret from your Ivno Merchant Dashboard → Webhooks tab.', 'ivno-payment-gateway'),
                        'default'     => '',
                    ),
                    'crypto_section_title' => array(
                        'title'       => __('Crypto Payments', 'ivno-payment-gateway'),
                        'type'        => 'title',
                        'description' => __('Enable crypto checkout alongside your existing card methods. Customers will be able to select a crypto asset/network combination at checkout.', 'ivno-payment-gateway'),
                    ),
                    'enable_crypto' => array(
                        'title'   => __('Enable Crypto Option', 'ivno-payment-gateway'),
                        'type'    => 'checkbox',
                        'label'   => __('Allow customers to choose Crypto in addition to cards', 'ivno-payment-gateway'),
                        'default' => 'yes'
                    ),
                    'crypto_title' => array(
                        'title'       => __('Crypto Checkout Label', 'ivno-payment-gateway'),
                        'type'        => 'text',
                        'default'     => __('Crypto Payments (BTC, ETH, SOL, etc.)', 'ivno-payment-gateway'),
                        'description' => __('Shown to customers above the crypto dropdown.', 'ivno-payment-gateway'),
                    ),
                    'enabled_crypto_assets' => array(
                        'title'       => __('Enabled Cryptocurrencies', 'ivno-payment-gateway'),
                        'type'        => 'multiselect',
                        'class'       => 'wc-enhanced-select',
                        'css'         => 'width: 100%; max-width: 600px;',
                        'description' => __('Select which cryptocurrency/network options should appear at checkout. If none are selected, wallet-backed assets from the merchant crypto dashboard will be used automatically. <strong>Note:</strong> To successfully process payments, you MUST have a saved, active payout wallet for the asset in your Ivno Crypto Dashboard. If your selected options don\'t match your configured wallets, the plugin will now gracefully show your selections (and display a clear error at checkout if a wallet is missing), rather than silently hiding the crypto option. Add <code>?ivno_debug=1</code> to the checkout URL (as an admin) to diagnose wallet visibility.', 'ivno-payment-gateway'),
                        'desc_tip'    => true,
                        'options'     => self::get_supported_crypto_options(),
                        'default'     => array(),
                    ),
                    'crypto_api_key' => array(
                        'title'       => __('Crypto API Key', 'ivno-payment-gateway'),
                        'type'        => 'text',
                        'description' => __('Paste your Ivno Crypto API Key from the Crypto Merchant Dashboard / API section.', 'ivno-payment-gateway'),
                        'default'     => '',
                    ),
                    'crypto_api_secret' => array(
                        'title'       => __('Crypto API Secret', 'ivno-payment-gateway'),
                        'type'        => 'password',
                        'description' => __('Paste your Ivno Crypto API Secret from the Crypto Merchant Dashboard / API section.', 'ivno-payment-gateway'),
                        'default'     => '',
                    ),
                    'crypto_webhook_info' => array(
                        'title' => __('Crypto Webhook URL', 'ivno-payment-gateway'),
                        'type'  => 'title',
                        'description' => sprintf(
                            __(
                                'Copy this exact WooCommerce callback URL into your <strong>Ivno Crypto Merchant Dashboard → Webhooks</strong> as the merchant webhook destination:<br><br><code style="font-size:13px; padding:8px 12px; background:#f0f0f1; display:inline-block; border:1px solid #ccd0d4; border-radius:4px; user-select:all; cursor:pointer;">%s</code><br><br>Then copy the <strong>Crypto Webhook Secret</strong> and paste it below.',
                                'ivno-payment-gateway'
                            ),
                            $crypto_webhook_url
                        ),
                    ),
                    'crypto_webhook_secret' => array(
                        'title'       => __('Crypto Webhook Secret', 'ivno-payment-gateway'),
                        'type'        => 'text',
                        'description' => __('Paste the Crypto Webhook Secret from your Ivno Crypto Merchant Dashboard → Webhooks panel.', 'ivno-payment-gateway'),
                        'default'     => '',
                    ),
                    'custom_logo' => array(
                        'title'       => __('Custom Checkout Icon (URL)', 'ivno-payment-gateway'),
                        'type'        => 'text',
                        'description' => __('Optional. Paste the URL of your own logo/image to replace the default Ivno icon on the checkout page.', 'ivno-payment-gateway'),
                        'default'     => '',
                    ),
                    'discount_title' => array(
                        'title'       => __('KYC Encouragement Discount', 'ivno-payment-gateway'),
                        'type'        => 'title',
                        'description' => $kyc_discount_description,
                    ),
                    'kyc_discount_enabled' => array(
                        'title'   => __('Enable KYC Discount', 'ivno-payment-gateway'),
                        'type'    => 'checkbox',
                        'label'   => __('Apply a discount if Ivno is selected', 'ivno-payment-gateway'),
                        'default' => 'no'
                    ),
                    'kyc_discount_type' => array(
                        'title'   => __('Discount Type', 'ivno-payment-gateway'),
                        'type'    => 'select',
                        'options' => array(
                            'percent' => __('Percentage (%)', 'ivno-payment-gateway'),
                            'fixed'   => __('Fixed Value', 'ivno-payment-gateway'),
                        ),
                        'default' => 'percent'
                    ),
                    'kyc_discount_value' => array(
                        'title'       => __('Discount Value', 'ivno-payment-gateway'),
                        'type'        => 'number',
                        'description' => __('Enter the percentage or fixed amount.', 'ivno-payment-gateway'),
                        'default'     => '0',
                        'custom_attributes' => array(
                            'step' => '0.01',
                            'min'  => '0'
                        )
                    ),
                );
            }

            public function admin_options() {
                parent::admin_options();
            }

            public function get_icon() {
                return '<img src="' . esc_url($this->icon) . '" alt="' . esc_attr($this->title) . '" style="max-height:25px; vertical-align:middle; margin-left:8px; width:auto;" />';
            }

            public function is_available() {
                if ('yes' !== $this->enabled) {
                    return false;
                }
                $fiat_enabled = $this->is_fiat_enabled();
                $crypto_enabled = $this->is_crypto_enabled();
                if (!$fiat_enabled && !$crypto_enabled) {
                    return false;
                }
                $fiat_ready = $fiat_enabled && !empty($this->api_key) && !empty($this->api_secret);
                $crypto_ready = $crypto_enabled && !empty($this->crypto_api_key) && !empty($this->crypto_api_secret);
                if (!$fiat_ready && !$crypto_ready) {
                    return false;
                }
                if ($this->minimum_order_amount > 0 && WC()->cart && WC()->cart->get_total('edit') < $this->minimum_order_amount) {
                    return false;
                }
                return true;
            }

            public function payment_fields() {
                $this->maybe_render_debug_panel();

                if (!empty($this->description)) {
                    $description = wp_kses_post($this->description);
                    echo wp_kses_post(wpautop($description));
                }

                $enabled_crypto_options = $this->get_enabled_crypto_options();
                $fiat_enabled = $this->is_fiat_enabled();
                $crypto_enabled = $this->is_crypto_enabled() && !empty($enabled_crypto_options);

                if (!$fiat_enabled && !$crypto_enabled) {
                    echo '<p>' . esc_html__('No Ivno payment methods are currently available.', 'ivno-payment-gateway') . '</p>';
                    return;
                }

                $posted_variant = null;
                $posted_crypto_asset = null;

                if ($this->is_valid_checkout_request()) {
                    if (isset($_POST['ivno_payment_variant'])) {
                        $posted_variant = sanitize_text_field(wp_unslash($_POST['ivno_payment_variant']));
                    }
                    if (isset($_POST['ivno_crypto_asset'])) {
                        $posted_crypto_asset = sanitize_text_field(wp_unslash($_POST['ivno_crypto_asset']));
                    }
                }

                $default_variant = $this->get_default_payment_variant();
                $selected = is_string($posted_variant) ? wc_clean($posted_variant) : $default_variant;
                $selected_crypto = is_string($posted_crypto_asset) ? strtoupper(wc_clean($posted_crypto_asset)) : '';

                if ($selected === 'fiat' && !$fiat_enabled) {
                    $selected = $default_variant;
                }
                if ($selected === 'crypto' && !$crypto_enabled) {
                    $selected = $default_variant;
                }
                if ($selected === 'crypto' && !$this->is_crypto_asset_enabled($selected_crypto)) {
                    $selected_crypto = '';
                }

                $show_crypto_selector = $crypto_enabled && ($selected === 'crypto' || (!$fiat_enabled && $crypto_enabled));
                $heading_text = ($fiat_enabled && $crypto_enabled)
                    ? __('Choose how you want to pay', 'ivno-payment-gateway')
                    : __('Payment method', 'ivno-payment-gateway');

                echo '<div class="ivno-payment-choice-box" style="margin-top:15px; padding:14px; border:1px solid #e2e8f0; border-radius:10px; background:#f8fafc;">';
                echo '<p style="margin:0 0 10px 0; font-weight:600;">' . esc_html($heading_text) . '</p>';

                if ($fiat_enabled && $crypto_enabled) {
                    echo '<p style="margin:0 0 10px 0;">';
                    echo '<label style="display:block; margin-bottom:6px;"><input type="radio" name="ivno_payment_variant" value="fiat" ' . checked($selected, 'fiat', false) . '> ' . esc_html__('Card / Apple Pay / Google Pay', 'ivno-payment-gateway') . '</label>';
                    echo '<label style="display:block;"><input type="radio" name="ivno_payment_variant" value="crypto" ' . checked($selected, 'crypto', false) . '> ' . esc_html__('Select BTC, ETH, SOL & More', 'ivno-payment-gateway') . '</label>';
                    echo '</p>';
                } elseif ($fiat_enabled) {
                    echo '<input type="hidden" name="ivno_payment_variant" value="fiat">';
                    echo '<p style="margin:0 0 10px 0;">' . esc_html__('Card / Apple Pay / Google Pay', 'ivno-payment-gateway') . '</p>';
                } elseif ($crypto_enabled) {
                    echo '<input type="hidden" name="ivno_payment_variant" value="crypto">';
                }

                if ($crypto_enabled) {
                    echo '<div id="ivno-crypto-selector-wrap" style="' . ($show_crypto_selector ? 'display:block;' : 'display:none;') . ' margin-top:10px;">';
                    echo '<label for="ivno_crypto_asset" style="display:block; font-weight:600; margin-bottom:6px;">' . esc_html($this->crypto_title) . '</label>';
                    echo '<select name="ivno_crypto_asset" id="ivno_crypto_asset" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">';
                    echo '<option value="">' . esc_html__('Select cryptocurrency', 'ivno-payment-gateway') . '</option>';
                    foreach ($enabled_crypto_options as $value => $label) {
                        echo '<option value="' . esc_attr($value) . '" ' . selected($selected_crypto, $value, false) . '>' . esc_html($label) . '</option>';
                    }
                    echo '</select>';
                    echo '<p style="font-size:12px; color:#64748b; margin:8px 0 0 0;">' . esc_html__('Each option already includes its specific network.', 'ivno-payment-gateway') . '</p>';
                    echo '</div>';
                }

                echo '</div>';
                ?>
                <script>
                jQuery(function($){
                    function ivnoToggleCryptoSelector() {
                        var selected = $('input[name="ivno_payment_variant"]:checked').val();
                        var wrap = $('#ivno-crypto-selector-wrap');
                        if (!wrap.length) return;
                        if (!selected) {
                            selected = $('input[name="ivno_payment_variant"]').val();
                        }
                        if (selected === 'crypto') {
                            wrap.css('display', 'block');
                        } else {
                            wrap.css('display', 'none');
                        }
                    }
                    $(document.body).on('change', 'input[name="ivno_payment_variant"]', function() {
                        ivnoToggleCryptoSelector();
                    });
                    $(document.body).on('updated_checkout updated_wc_div', function() {
                        setTimeout(ivnoToggleCryptoSelector, 50);
                    });
                    setTimeout(ivnoToggleCryptoSelector, 50);
                });
                </script>
                <?php
            }

            public function validate_crypto_selection() {
                if (!$this->is_valid_checkout_request()) {
                    return;
                }

                $posted_payment_method = null;
                $posted_variant = null;
                $posted_asset = null;

                if (isset($_POST['payment_method'])) {
                    $posted_payment_method = sanitize_text_field(wp_unslash($_POST['payment_method']));
                }
                $posted_payment_method = is_string($posted_payment_method) ? wc_clean($posted_payment_method) : '';

                if ($posted_payment_method !== $this->id) {
                    return;
                }

                if (isset($_POST['ivno_payment_variant'])) {
                    $posted_variant = sanitize_text_field(wp_unslash($_POST['ivno_payment_variant']));
                }

                $variant = is_string($posted_variant) ? wc_clean($posted_variant) : $this->get_default_payment_variant();

                if ($variant === 'fiat' && !$this->is_fiat_enabled()) {
                    wc_add_notice(__('Card payments are not available on this store.', 'ivno-payment-gateway'), 'error');
                    return;
                }
                if ($variant === 'crypto' && !$this->is_crypto_enabled()) {
                    wc_add_notice(__('Crypto payments are not available on this store.', 'ivno-payment-gateway'), 'error');
                    return;
                }

                if ($variant === 'crypto') {
                    if (isset($_POST['ivno_crypto_asset'])) {
                        $posted_asset = sanitize_text_field(wp_unslash($_POST['ivno_crypto_asset']));
                    }
                    $asset = is_string($posted_asset) ? strtoupper(wc_clean($posted_asset)) : '';

                    if (empty($asset)) {
                        wc_add_notice(__('Please select the cryptocurrency you want to pay with.', 'ivno-payment-gateway'), 'error');
                        return;
                    }
                    if (strpos($asset, ':') === false) {
                        wc_add_notice(__('Invalid cryptocurrency selection.', 'ivno-payment-gateway'), 'error');
                        return;
                    }
                    if (!$this->is_crypto_asset_enabled($asset)) {
                        wc_add_notice(__('The selected cryptocurrency is not available on this store.', 'ivno-payment-gateway'), 'error');
                        return;
                    }
                    if (empty($this->crypto_api_key) || empty($this->crypto_api_secret)) {
                        wc_add_notice(__('Crypto payments are not fully configured on this store yet.', 'ivno-payment-gateway'), 'error');
                        return;
                    }
                }
            }

			public function process_payment($order_id) {
				$order = wc_get_order($order_id);
				
				// FIX 1: Use the actual order currency (respects multi-currency/geolocation plugins)
				// This ensures EUR customers trigger the Ethereum network routing on the backend.
				$store_currency = strtoupper($order->get_currency()); 
				
				$posted_variant = null;
				if ($this->is_valid_checkout_request() && isset($_POST['ivno_payment_variant'])) {
					$posted_variant = sanitize_text_field(wp_unslash($_POST['ivno_payment_variant']));
				}

				$variant = is_string($posted_variant) ? wc_clean($posted_variant) : $this->get_default_payment_variant();

				if ($variant === 'crypto') {
					if (!$this->is_crypto_enabled()) {
						wc_add_notice(__('Crypto payments are not available on this store.', 'ivno-payment-gateway'), 'error');
						return array('result' => 'failure');
					}
					return $this->process_crypto_payment($order, $store_currency);
				}

				if ($variant !== 'fiat') {
					wc_add_notice(__('Invalid payment option selected.', 'ivno-payment-gateway'), 'error');
					return array('result' => 'failure');
				}

				if (!$this->is_fiat_enabled()) {
					wc_add_notice(__('Card payments are not available on this store.', 'ivno-payment-gateway'), 'error');
					return array('result' => 'failure');
				}

				if (empty($this->api_key) || empty($this->api_secret)) {
					wc_add_notice(__('Card payments are not fully configured on this store yet.', 'ivno-payment-gateway'), 'error');
					return array('result' => 'failure');
				}

				// Generate a unique order ID to force the remote API to create a fresh transaction record
				$unique_order_id = (string) $order->get_id() . '-' . time() . '-' . wp_generate_password(4, false, false);

				$request_body = array(
					'amount'      => number_format($order->get_total(), 2, '.', ''),
					'currency'    => $store_currency,
					'order_id'    => $unique_order_id,
					'email'       => $order->get_billing_email(),
					'return_url'  => $this->get_return_url($order),
					'webhook_url' => add_query_arg('wc-api', 'ivno_webhook', home_url('/')),
					'source'      => 'plugin',
					'domain'      => wp_parse_url(site_url(), PHP_URL_HOST),
				);

				$response = wp_remote_post($this->api_url . '/payments/create', array(
					'method'    => 'POST',
					'headers'   => array(
						'Content-Type' => 'application/json',
						'X-Api-Key'    => $this->api_key,
						'X-Api-Secret' => $this->api_secret
					),
					'body'      => wp_json_encode($request_body),
					'timeout'   => 45,
					'sslverify' => true
				));

				if (is_wp_error($response)) {
					wc_add_notice(__('Connection Failed: ', 'ivno-payment-gateway') . $response->get_error_message(), 'error');
					return array('result' => 'failure');
				}

				$code = wp_remote_retrieve_response_code($response);
				$body_raw = wp_remote_retrieve_body($response);
				$body = json_decode($body_raw, true);

				if ($code !== 200) {
					$error_msg = isset($body['message']) ? sanitize_text_field($body['message']) : 'Error ' . $code;
					wc_add_notice(__('Ivno API Error: ', 'ivno-payment-gateway') . $error_msg, 'error');
					return array('result' => 'failure');
				}

				// FIX 2: Prefer the cloaked URL if available. The cloaked URL acts as a permanent, non-expiring link.
				// If the underlying Stripe session expires while the customer is away, the cloaked URL handler
				// will automatically regenerate a fresh session on the fly before redirecting them to Stripe.
				$payment_url = !empty($body['cloaked_url']) ? $body['cloaked_url'] : ($body['payment_url'] ?? '');

				if (empty($payment_url)) {
					wc_add_notice(__('Initialization Failed: No payment URL received.', 'ivno-payment-gateway'), 'error');
					return array('result' => 'failure');
				}

				if (!empty($body['transaction_id'])) {
					$order->update_meta_data('_ivno_transaction_id', (string) $body['transaction_id']);
				}
				
				$order->update_meta_data('_ivno_payment_variant', 'fiat');
				$order->update_meta_data('_ivno_pay_url', esc_url_raw($payment_url));
				$order->save();

				$order->update_status('pending', __('Awaiting payment via Ivno.', 'ivno-payment-gateway'));

				return array(
					'result'   => 'success',
					'redirect' => esc_url_raw($payment_url)
				);
			}

            private function process_crypto_payment($order, $store_currency) {
                $logger = wc_get_logger();
                $log_context = ['source' => 'ivno-crypto'];
                $posted_asset = null;

                if ($this->is_valid_checkout_request() && isset($_POST['ivno_crypto_asset'])) {
                    $posted_asset = sanitize_text_field(wp_unslash($_POST['ivno_crypto_asset']));
                }

                $asset = is_string($posted_asset) ? strtoupper(wc_clean($posted_asset)) : '';

                if (empty($asset) || strpos($asset, ':') === false) {
                    wc_add_notice(__('Please select a valid cryptocurrency.', 'ivno-payment-gateway'), 'error');
                    return array('result' => 'failure');
                }
                if (!$this->is_crypto_asset_enabled($asset)) {
                    wc_add_notice(__('The selected cryptocurrency is not enabled on this store.', 'ivno-payment-gateway'), 'error');
                    return array('result' => 'failure');
                }
                if (empty($this->crypto_api_key) || empty($this->crypto_api_secret)) {
                    wc_add_notice(__('Crypto payments are not fully configured on this store yet.', 'ivno-payment-gateway'), 'error');
                    return array('result' => 'failure');
                }

                list($crypto_currency, $crypto_network) = array_map('trim', explode(':', $asset, 2));
                $remote_crypto_api_url = 'https://ivno.io/api/ivno-crypto/v1/payments/create';

                // Use a stable Order ID combined with the cart total to allow the API to reuse pending crypto transactions.
                $stable_crypto_order_id = (string) $order->get_id() . '-CRYPTO-' . number_format($order->get_total(), 2, '.', '');

                $request_body = [
                    'amount'          => (float) $order->get_total(),
                    'currency'        => strtoupper($store_currency),
                    'crypto_currency' => strtoupper($crypto_currency),
                    'crypto_network'  => strtoupper($crypto_network),
                    'order_id'        => $stable_crypto_order_id, // FIXED: Replaced undefined $unique_order_id
                    'email'           => $order->get_billing_email(),
                    'return_url'      => $this->get_return_url($order),
                    'webhook_url'     => add_query_arg('wc-api', 'ivno_webhook', home_url('/')),
                    'source'          => 'woocommerce_plugin_crypto',
                    'domain'          => wp_parse_url(site_url(), PHP_URL_HOST),
                    'order_context'   => 'woocommerce',
                ];

                $logger->info('Starting crypto payment init', $log_context + [
                    'order_id'        => $order->get_id(),
                    'crypto_currency' => strtoupper($crypto_currency),
                    'crypto_network'  => strtoupper($crypto_network),
                    'store_currency'  => strtoupper($store_currency),
                    'domain'          => wp_parse_url(site_url(), PHP_URL_HOST),
                ]);

                $response = wp_remote_post($remote_crypto_api_url, [
                    'method'    => 'POST',
                    'timeout'   => 45,
                    'sslverify' => true,
                    'headers'   => [
                        'Content-Type' => 'application/json',
                        'X-Api-Key'    => $this->crypto_api_key,
                        'X-Api-Secret' => $this->crypto_api_secret,
                    ],
                    'body'      => wp_json_encode($request_body),
                ]);

                if (is_wp_error($response)) {
                    $logger->error('Crypto remote request failed', $log_context + [
                        'order_id' => $order->get_id(),
                        'message'  => $response->get_error_message(),
                    ]);
                    $order->add_order_note('Ivno Crypto init failed: Remote request error - ' . $response->get_error_message());
                    wc_add_notice(__('Could not connect to the crypto payment server. Please try again in a moment.', 'ivno-payment-gateway'), 'error');
                    return array('result' => 'failure');
                }

                $code     = wp_remote_retrieve_response_code($response);
                $body_raw = wp_remote_retrieve_body($response);
                $body     = json_decode($body_raw, true);

                $logger->info('Crypto remote response received', $log_context + [
                    'order_id'     => $order->get_id(),
                    'http_code'    => $code,
                    'raw_body'     => $body_raw,
                    'decoded_body' => is_array($body) ? $body : null,
                ]);

                if ($code < 200 || $code >= 300 || empty($body['success']) || empty($body['payment_url'])) {
                    $raw_message = isset($body['message']) && !empty($body['message'])
                        ? sanitize_text_field($body['message'])
                        : __('Failed to initialize crypto checkout.', 'ivno-payment-gateway');
                    
                    $friendly_message = method_exists($this, 'map_crypto_error_message') ? $this->map_crypto_error_message($raw_message) : $raw_message;

                    $logger->error('Crypto init failed', $log_context + [
                        'order_id'         => $order->get_id(),
                        'http_code'        => $code,
                        'error_message'    => $raw_message,
                        'friendly_message' => $friendly_message,
                        'raw_body'         => $body_raw,
                    ]);

                    $order->add_order_note('Ivno Crypto init failed: ' . $raw_message);
                    wc_add_notice($friendly_message, 'error');
                    return array('result' => 'failure');
                }

                $logger->info('Crypto init success', $log_context + [
                    'order_id'       => $order->get_id(),
                    'transaction_id' => $body['transaction_id'] ?? '',
                    'provider_id'    => $body['provider_id'] ?? '',
                    'payment_url'    => $body['payment_url'] ?? '',
                ]);

                $order->update_meta_data('_ivno_payment_variant', 'crypto');
                $order->update_meta_data('_ivno_crypto_transaction_id', sanitize_text_field($body['transaction_id'] ?? ''));
                $order->update_meta_data('_ivno_crypto_provider_id', sanitize_text_field($body['provider_id'] ?? ''));
                $order->update_meta_data('_ivno_crypto_payment_url', esc_url_raw($body['payment_url']));
                $order->update_meta_data('_ivno_crypto_asset', strtoupper($crypto_currency) . ':' . strtoupper($crypto_network));
                $order->update_meta_data('_ivno_crypto_currency', strtoupper($crypto_currency));
                $order->update_meta_data('_ivno_crypto_network', strtoupper($crypto_network));
                $order->update_meta_data('_ivno_crypto_deposit_address', sanitize_text_field($body['deposit_address'] ?? ''));
                $order->save();
                $order->update_status('pending', __('Awaiting crypto payment via Ivno.', 'ivno-payment-gateway'));

                return array(
                    'result'   => 'success',
                    'redirect' => esc_url_raw($body['payment_url'])
                );
            }

            public function receipt_page($order_id) {
                $order = wc_get_order($order_id);
                if (!$order) {
                    return;
                }
                
                $variant = $order->get_meta('_ivno_payment_variant');
                $ivno_url = $order->get_meta('_ivno_pay_url');
                $fallback_url = $ivno_url ? $ivno_url : wc_get_checkout_url();
                $cancel_url = $order->get_cancel_order_url(wc_get_checkout_url());
                
                // Fiat must not use iframe modal because we want top-level cloaked redirect only.
                // Since the modal feature is removed, all variants now use this simple redirect fallback.
                ?>
                <div style="max-width:600px;margin:40px auto;padding:30px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;text-align:center;">
                    <h2 style="margin-top:0;color:#0f172a;">Redirecting to secure payment…</h2>
                    <p style="color:#64748b;">If you are not redirected automatically, click below.</p>
                    <p style="margin-top:20px;">
                        <a href="<?php echo esc_url($fallback_url); ?>" style="display:inline-block;background:#4f46e5;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:600;">
                            Continue to Payment
                        </a>
                    </p>
                    <p style="margin-top:12px;">
                        <a href="<?php echo esc_url($cancel_url); ?>" style="color:#64748b;text-decoration:none;">
                            Cancel and return
                        </a>
                    </p>
                </div>
                <script>
                (function() {
                    window.location.href = <?php echo wp_json_encode(esc_url_raw($fallback_url)); ?>;
                })();
                </script>
                <?php
            }

            public function handle_webhook() {
                $payload = file_get_contents('php://input');
                $data = json_decode($payload, true);

                if (!$data || empty($data['order_id'])) {
                    status_header(400);
                    exit('Invalid Payload');
                }

                // Extract the original WooCommerce Order ID from the unique order_id.
                // The unique order_id format is: {wc_order_id}-{timestamp}-{random} (fiat)
                // or {wc_order_id}-CRYPTO-{timestamp}-{random} (crypto)
                // explode() safely handles legacy order_ids without dashes as well.
                $raw_order_id = (string) $data['order_id'];
                $order_id_parts = explode('-', $raw_order_id);
                $wc_order_id = (int) $order_id_parts[0];

                $order = wc_get_order($wc_order_id);
                if (!$order) {
                    status_header(404);
                    exit('Order Not Found');
                }

                $received_sig = isset($_SERVER['HTTP_X_IVNO_SIGNATURE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_IVNO_SIGNATURE'])) : '';
                $is_crypto_webhook = !empty($data['event']) && strpos((string) $data['event'], 'crypto_') !== false;
                $secret_to_use = $is_crypto_webhook ? $this->crypto_webhook_secret : $this->webhook_secret;
                $secret_to_use = (string) $secret_to_use;

                if (empty($secret_to_use)) {
                    $order->add_order_note('Ivno webhook failed: Matching webhook secret not configured in WooCommerce settings.');
                    status_header(500);
                    exit('Webhook Secret Not Configured');
                }

                $expected_sig = hash_hmac('sha256', $payload, $secret_to_use);

                if (!hash_equals($expected_sig, $received_sig)) {
                    $order->add_order_note('Ivno webhook rejected: Invalid signature.');
                    status_header(401);
                    exit('Invalid Signature');
                }

                if (!empty($data['status']) && in_array($data['status'], ['completed', 'failed'], true)) {
                    if ($data['status'] === 'completed') {
                        $txid = isset($data['txid_out']) ? sanitize_text_field($data['txid_out']) : '';
                        $order->payment_complete($txid);
                        $order->add_order_note('Ivno Payment Confirmed. TX: ' . $txid);
                    } elseif ($data['status'] === 'failed') {
                        $order->update_status('failed', 'Ivno payment failed.');
                    }
                }

                status_header(200);
                exit('Webhook Processed');
            }

        /**
         * ==========================================
         * ORDER SELF-HEALING ENGINE
         * Guarantees orders can never stay stuck in "pending"
         * when a confirmation webhook is lost/blocked/delayed.
         * ==========================================
         */
        public function schedule_healing_cron() {
            if (!wp_next_scheduled('ivno_heal_pending_orders')) {
                wp_schedule_event(time() + 300, 'ivno_ten_minutes', 'ivno_heal_pending_orders');
            }
        }

        public function heal_pending_orders() {
            if (empty($this->api_key) || empty($this->api_secret) || !function_exists('wc_get_orders')) {
                return;
            }
            $orders = wc_get_orders(array(
                'payment_method' => 'ivno',
                'status'         => array('pending', 'on-hold'),
                'limit'          => 10,
                'orderby'        => 'date',
                'order'          => 'ASC',
            ));
            foreach ($orders as $order) {
                $this->heal_order($order);
            }
        }

        public function maybe_heal_order_on_thankyou($order_id) {
            $order = wc_get_order($order_id);
            if ($order) {
                $this->heal_order($order);
            }
        }

        public function heal_order($order) {
            if (!$order instanceof WC_Order || $order->get_payment_method() !== $this->id) {
                return;
            }
            if (!in_array($order->get_status(), array('pending', 'on-hold', 'failed', 'cancelled'), true)) {
                return;
            }
            // Only check orders between 2 minutes and 7 days old
            $created = $order->get_date_created();
            if (!$created) {
                return;
            }
            $age = time() - $created->getTimestamp();
            if ($age < 120 || $age > 7 * DAY_IN_SECONDS) {
                return;
            }
            $tx_id = $order->get_meta('_ivno_transaction_id');
            if (empty($tx_id) || empty($this->api_key) || empty($this->api_secret)) {
                return; // fiat flow only; crypto has its own webhook path
            }
            // Throttle: max 1 API check per order per 5 minutes
            $throttle_key = 'ivno_heal_' . $order->get_id();
            if (get_transient($throttle_key)) {
                return;
            }
            set_transient($throttle_key, 1, 5 * MINUTE_IN_SECONDS);

            $response = wp_remote_post($this->api_url . '/transactions/status', array(
                'method'    => 'POST',
                'timeout'   => 20,
                'sslverify' => true,
                'headers'   => array(
                    'Content-Type' => 'application/json',
                    'X-Api-Key'    => $this->api_key,
                    'X-Api-Secret' => $this->api_secret,
                ),
                'body'      => wp_json_encode(array('transaction_id' => (int) $tx_id)),
            ));

            if (is_wp_error($response)) {
                return;
            }
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (empty($body['success']) || empty($body['status'])) {
                return;
            }

            if ($body['status'] === 'completed') {
                $txid = isset($body['txid_out']) ? sanitize_text_field($body['txid_out']) : '';
                $order->add_order_note(__('Ivno reconciliation confirmed this payment as completed on the Ivno network. Order auto-completed (webhook was missed or delayed).', 'ivno-payment-gateway'));
                $order->payment_complete($txid); // also revives auto-cancelled orders
            } elseif ($body['status'] === 'failed') {
                $order->add_order_note(__('Ivno reported this payment as failed.', 'ivno-payment-gateway'));
                $order->update_status('failed', __('Ivno payment failed.', 'ivno-payment-gateway'));
            }
        }
            private function map_crypto_error_message($raw_message) {
                $raw = strtolower(trim((string) $raw_message));
                if ($raw === '') {
                    return __('Crypto checkout could not be started. Please try again.', 'ivno-payment-gateway');
                }
                if (strpos($raw, 'invalid crypto api key') !== false || strpos($raw, 'invalid crypto api secret') !== false) {
                    return __('This store\'s crypto payment credentials are invalid. Please contact the merchant.', 'ivno-payment-gateway');
                }
                if (strpos($raw, 'no matching crypto payout wallet') !== false) {
                    return __('The selected cryptocurrency is not currently available for this store because the merchant has not configured a payout wallet for that asset/network combination. Please choose another crypto and try again.', 'ivno-payment-gateway');
                }
                if (strpos($raw, 'wallet validation failed') !== false || strpos($raw, 'wallet is invalid') !== false) {
                    return __('This store\'s wallet configuration for the selected cryptocurrency is invalid. Please choose another asset or contact the merchant.', 'ivno-payment-gateway');
                }
                if (strpos($raw, 'below provider minimum') !== false || strpos($raw, 'minimum') !== false) {
                    return __('This order amount is below the minimum allowed for the selected cryptocurrency. Please choose another crypto or increase the order amount.', 'ivno-payment-gateway');
                }
                if (strpos($raw, 'unable to calculate crypto amount') !== false) {
                    return __('Could not calculate the crypto payment amount right now. Please try again in a moment.', 'ivno-payment-gateway');
                }
                if (strpos($raw, 'merchant context') !== false || strpos($raw, 'resolve merchant') !== false) {
                    return __('This store\'s crypto merchant account could not be resolved. Please contact the merchant.', 'ivno-payment-gateway');
                }
                if (strpos($raw, 'provider request failed') !== false) {
                    return __('The crypto provider could not initialize this payment route right now. Please try another supported cryptocurrency or try again in a moment.', 'ivno-payment-gateway');
                }
                return $raw_message;
            }

            public function render_admin_order_meta_box($order) {
                if (!$order instanceof WC_Order) {
                    return;
                }
                if ($order->get_payment_method() !== $this->id) {
                    return;
                }

                $variant            = $order->get_meta('_ivno_payment_variant');
                $fiat_tx_id         = $order->get_meta('_ivno_transaction_id');
                $crypto_tx_id       = $order->get_meta('_ivno_crypto_transaction_id');
                $crypto_provider    = $order->get_meta('_ivno_crypto_provider_id');
                $crypto_asset       = $order->get_meta('_ivno_crypto_asset');
                $crypto_currency    = $order->get_meta('_ivno_crypto_currency');
                $crypto_network     = $order->get_meta('_ivno_crypto_network');
                $crypto_deposit     = $order->get_meta('_ivno_crypto_deposit_address');
                $crypto_payment_url = $order->get_meta('_ivno_crypto_payment_url');
                $modal_url          = $order->get_meta('_ivno_pay_url');

                echo '<div style="margin-top:18px; padding:14px; border:1px solid #dcdcde; background:#fff; border-radius:6px;">';
                echo '<h3 style="margin-top:0;">Ivno Payment Details</h3>';
                echo '<p><strong>Payment Variant:</strong> ' . esc_html($variant ? ucfirst($variant) : 'Fiat') . '</p>';

                if (!empty($fiat_tx_id)) {
                    echo '<p><strong>Fiat Transaction ID:</strong> ' . esc_html($fiat_tx_id) . '</p>';
                }

                if (!empty($crypto_tx_id) || !empty($crypto_asset)) {
                    echo '<hr style="margin:12px 0;">';
                    echo '<p><strong>Crypto Asset:</strong> ' . esc_html($crypto_asset ?: (($crypto_currency && $crypto_network) ? ($crypto_currency . ':' . $crypto_network) : '-')) . '</p>';
                    if (!empty($crypto_tx_id)) {
                        echo '<p><strong>Crypto Transaction ID:</strong> ' . esc_html($crypto_tx_id) . '</p>';
                    }
                    if (!empty($crypto_provider)) {
                        echo '<p><strong>Provider ID:</strong> ' . esc_html($crypto_provider) . '</p>';
                    }
                    if (!empty($crypto_deposit)) {
                        echo '<p><strong>Deposit Address:</strong><br><code style="word-break:break-all;">' . esc_html($crypto_deposit) . '</code></p>';
                    }
                    if (!empty($crypto_payment_url)) {
                        echo '<p><strong>Crypto Checkout URL:</strong><br><a href="' . esc_url($crypto_payment_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($crypto_payment_url) . '</a></p>';
                    }
                }

                if (!empty($modal_url) && empty($crypto_payment_url)) {
                    echo '<p><strong>Checkout URL:</strong><br><a href="' . esc_url($modal_url) . '" target="_blank" rel="noopener noreferrer">' . esc_url($modal_url) . '</a></p>';
                }

                echo '</div>';
            }
        }
    }

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'Ivno_WC_Gateway';
        return $gateways;
    });

    add_action('wp_head', function () {
        if (function_exists('is_checkout') && is_checkout()) {
            echo '<style>
            .payment_method_ivno label img { display:inline-block !important; max-height:25px !important; width:auto !important; margin-left:8px !important; vertical-align:middle !important; }
            #payment .payment_method_ivno select#ivno_crypto_asset { margin-top:8px; }
            </style>';
        }
    });

    add_action('admin_notices', function () {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        if (get_transient(Ivno_WC_Gateway::WALLET_LOOKUP_FAILED_TRANSIENT)) {
            echo '<div class="notice notice-error"><p><strong>Ivno Payment Gateway:</strong> Could not verify wallet-backed crypto assets — both the local database lookup and the remote API check failed. Crypto checkout options are hidden on your store until this is resolved. Please verify your Crypto API Key/Secret under WooCommerce → Settings → Payments → Ivno, confirm the Ivno Crypto Admin plugin has the <code>GET /merchant/wallets/active</code> route deployed, and check WooCommerce → Status → Logs (source: <code>ivno-crypto</code>) for the exact error. You can also add <code>?ivno_debug=1</code> to your checkout URL while logged in as an admin to see a live diagnostic panel — this now works identically on both the classic and block-based checkout.</p></div>';
        }
    });

    add_action('rest_api_init', function () {
        register_rest_route('ivno-wc/v1', '/check-status', [
            'methods'  => 'POST',
            'callback' => function (WP_REST_Request $request) {
                $order_id = (int) $request->get_param('order_id');
                if (!$order_id) {
                    return new WP_REST_Response(['status' => 'not_found'], 404);
                }
                $order = wc_get_order($order_id);
                if (!$order) {
                    return new WP_REST_Response(['status' => 'not_found'], 404);
                }
                $status = $order->get_status();
                if (in_array($status, ['processing', 'completed'], true)) {
                    return new WP_REST_Response(['status' => 'completed'], 200);
                } elseif ($status === 'failed') {
                    return new WP_REST_Response(['status' => 'failed'], 200);
                } else {
                    return new WP_REST_Response(['status' => 'pending'], 200);
                }
            },
            'permission_callback' => '__return_true'
        ]);
    });

    add_action('woocommerce_blocks_payment_method_type_registration', function () {
        if (!class_exists('Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType')) {
            return;
        }
        if (!class_exists('Ivno_Blocks_Support')) {
            require_once plugin_dir_path(__FILE__) . 'includes/class-ivno-blocks-support.php';
        }
        if (class_exists('Ivno_Blocks_Support')) {
            \Automattic\WooCommerce\Blocks\Package::container()
                ->get(\Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry::class)
                ->register(new Ivno_Blocks_Support);
        }
    });
}

// ==========================================
// IVNO KYC DISCOUNT LOGIC
// ==========================================
add_action('woocommerce_cart_calculate_fees', 'ivno_apply_payment_method_discount', 20, 1);

function ivno_apply_payment_method_discount($cart) {
    if (is_admin() && !defined('DOING_AJAX')) {
        return;
    }
    if (is_cart() || !$cart || $cart->is_empty()) {
        return;
    }
    if (!isset(WC()->session)) {
        return;
    }

    $settings = get_option('woocommerce_ivno_settings');
    if (empty($settings) || !isset($settings['kyc_discount_enabled']) || $settings['kyc_discount_enabled'] !== 'yes') {
        return;
    }

    $chosen_payment_method = WC()->session->get('chosen_payment_method');
    if (empty($chosen_payment_method)) {
        $available_gateways = WC()->payment_gateways->get_available_payment_gateways();
        if (!empty($available_gateways)) {
            $chosen_payment_method = current(array_keys($available_gateways));
        }
    }

    if ($chosen_payment_method !== 'ivno') {
        return;
    }

    $manual_cart_total = 0;
    foreach ($cart->get_cart() as $item) {
        $manual_cart_total += (float) $item['data']->get_price() * (int) $item['quantity'];
    }

    if ($manual_cart_total < 50) {
        return;
    }

    $is_percent = (isset($settings['kyc_discount_type']) && $settings['kyc_discount_type'] === 'percent');
    $discount_value = isset($settings['kyc_discount_value']) ? (float) $settings['kyc_discount_value'] : 0;

    if ($discount_value <= 0) {
        return;
    }

    $discount_amount = 0;
    $was_capped = false;

    if ($is_percent) {
        $discount_amount = $manual_cart_total * ($discount_value / 100);
    } else {
        $discount_amount = $discount_value;
    }

    if (($manual_cart_total - $discount_amount) < 50) {
        $discount_amount = $manual_cart_total - 50;
        $was_capped = true;
    }

    if ($discount_amount > 0) {
        if ($is_percent && !$was_capped) {
            $discount_label = sprintf(__('Ivno Payment Discount (%s%%)', 'ivno-payment-gateway'), $discount_value);
        } else {
            $discount_label = __('Ivno Payment Discount', 'ivno-payment-gateway');
        }

        foreach ($cart->get_fees() as $fee) {
            if ($fee->name === $discount_label) {
                return;
            }
        }

        $cart->add_fee($discount_label, -$discount_amount, false);
    }
}

add_action('wp_footer', 'ivno_checkout_refresh_script');
function ivno_checkout_refresh_script() {
    if (function_exists('is_checkout') && is_checkout() && !is_order_received_page()) {
        $settings = get_option('woocommerce_ivno_settings');
        if (!empty($settings) && isset($settings['kyc_discount_enabled']) && $settings['kyc_discount_enabled'] === 'yes') {
            echo "<script>
            jQuery(document).ready(function($) {
                $('form.checkout').on('change', 'input[name^=\"payment_method\"]', function() {
                    $('body').trigger('update_checkout');
                });
            });
            </script>";
        }
    }
} // <--- ADDED MISSING CLOSING BRACE HERE

/**
 * ==========================================
 * EXCLUDE CHECKOUT FROM CACHE
 * Prevents caching plugins from breaking dynamic 
 * payment method selection and AJAX updates.
 * ==========================================
 */
add_action('wp', 'ivno_exclude_checkout_from_cache');
function ivno_exclude_checkout_from_cache() {
    if (function_exists('is_checkout') && is_checkout() && !is_order_received_page()) {
        // Standard WordPress caching constants
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        if (!defined('DONOTCACHEOBJECT')) define('DONOTCACHEOBJECT', true);
        if (!defined('DONOTCACHEDB')) define('DONOTCACHEDB', true);
        
        // Send HTTP headers to prevent browser and proxy caching
        nocache_headers();
    }
}

/**
 * ==========================================
 * PREVENT WOOCOMMERCE AUTO-CANCEL
 * Stops WooCommerce from auto-cancelling unpaid Ivno orders after 60 minutes.
 * Stripe Onramp (especially EUR -> ETH with KYC) frequently takes longer than 
 * WooCommerce's default "Hold Stock" timer.
 * ==========================================
 */
add_filter('woocommerce_cancel_unpaid_order', function($cancel, $order) {
    if ($order && $order->get_payment_method() === 'ivno') {
        return false; // Do NOT cancel this order, let the Ivno webhook handle it
    }
    return $cancel;
}, 10, 2);

add_filter('cron_schedules', function ($schedules) {
    $schedules['ivno_ten_minutes'] = array(
        'interval' => 600,
        'display'  => __('Every 10 minutes (Ivno order healing)', 'ivno-payment-gateway'),
    );
    return $schedules;
});

add_action('ivno_heal_pending_orders', function () {
    if (!function_exists('WC') || !WC()->payment_gateways()) {
        return;
    }
    $gateways = WC()->payment_gateways()->payment_gateways();
    if (isset($gateways['ivno']) && $gateways['ivno'] instanceof Ivno_WC_Gateway) {
        $gateways['ivno']->heal_pending_orders();
    }
});