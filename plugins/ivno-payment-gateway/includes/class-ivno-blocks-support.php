<?php
use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class Ivno_Blocks_Support extends AbstractPaymentMethodType {
    protected $name = 'ivno';

    public function initialize() {
        $this->settings = get_option('woocommerce_ivno_settings', []);

        if (!is_array($this->settings)) {
            $this->settings = [];
        }

        if (class_exists('Ivno_WC_Gateway')) {
            foreach (['api_key', 'api_secret', 'crypto_api_key', 'crypto_api_secret'] as $field) {
                if (isset($this->settings[$field])) {
                    $this->settings[$field] = Ivno_WC_Gateway::sanitize_api_credential($this->settings[$field]);
                }
            }
        }
    }

    public function is_active() {
        $enabled = 'yes' === ($this->settings['enabled'] ?? 'no');

        if (!$enabled) {
            return false;
        }

        $enable_fiat = 'yes' === ($this->settings['enable_fiat'] ?? 'yes');
        $enable_crypto = 'yes' === ($this->settings['enable_crypto'] ?? 'yes');

        $fiat_api_key = (string) ($this->settings['api_key'] ?? '');
        $fiat_api_secret = (string) ($this->settings['api_secret'] ?? '');
        $crypto_api_key = (string) ($this->settings['crypto_api_key'] ?? '');
        $crypto_api_secret = (string) ($this->settings['crypto_api_secret'] ?? '');

        $fiat_ready = $enable_fiat && !empty($fiat_api_key) && !empty($fiat_api_secret);
        $crypto_ready = $enable_crypto && !empty($crypto_api_key) && !empty($crypto_api_secret);

        if (!$fiat_ready && !$crypto_ready) {
            return false;
        }

        $minimum_order_amount = (float) ($this->settings['minimum_order_amount'] ?? 20);
        if ($minimum_order_amount > 0 && function_exists('WC') && WC()->cart) {
            $cart_total = (float) WC()->cart->get_total('edit');
            if ($cart_total < $minimum_order_amount) {
                return false;
            }
        }

        if ($fiat_ready) {
            return true;
        }

        if ($crypto_ready) {
            $supported = $this->get_enabled_supported_cryptos();
            return !empty($supported);
        }

        return false;
    }

    public function get_payment_method_script_handles() {
        $plugin_root = dirname(dirname(__FILE__));
        $asset_path = $plugin_root . '/assets/js/ivno-blocks.js';
        $version = file_exists($asset_path) ? (string) filemtime($asset_path) : '3.0.0';

        wp_register_script(
            'ivno-blocks-integration',
            plugins_url('assets/js/ivno-blocks.js', dirname(dirname(__FILE__))),
            ['wc-blocks-registry', 'wp-element', 'wp-html-entities', 'wp-components'],
            $version,
            true
        );
        return ['ivno-blocks-integration'];
    }

    private function resolve_merchant_user_id() {
        global $wpdb;

        $merchant_user_id = 0;
        $logger = wc_get_logger();
        $log_context = ['source' => 'ivno-crypto'];

        $crypto_api_key = (string) ($this->settings['crypto_api_key'] ?? '');
        $fiat_api_key = (string) ($this->settings['api_key'] ?? '');

        if (!empty($crypto_api_key)) {
            $cache_key = 'ivno_merchant_id_by_crypto_key_' . md5($crypto_api_key);
            $cached = wp_cache_get($cache_key, 'ivno_crypto');

            if (false !== $cached) {
                $merchant_user_id = (int) $cached;
            } else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$merchant_user_id = (int) $wpdb->get_var($wpdb->prepare(
			    "SELECT merchant_user_id FROM {$wpdb->prefix}ivno_crypto_api_credentials WHERE api_key = %s ORDER BY id DESC LIMIT 1",
			    $crypto_api_key
			));

                wp_cache_set($cache_key, $merchant_user_id, 'ivno_crypto', 60);
            }

            if ($merchant_user_id > 0) {
                $logger->debug('Ivno Blocks: Resolved merchant_user_id locally via Crypto API Key.', $log_context + [
                    'merchant_user_id' => $merchant_user_id,
                ]);
            }
        }

        if ($merchant_user_id <= 0 && !empty($fiat_api_key)) {
            $cache_key = 'ivno_merchant_id_by_fiat_key_' . md5($fiat_api_key);
            $cached = wp_cache_get($cache_key, 'ivno_crypto');

            if (false !== $cached) {
                $merchant_user_id = (int) $cached;
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $merchant_user_id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT user_id FROM {$wpdb->prefix}ivno_merchants WHERE api_key = %s LIMIT 1",
                    $fiat_api_key
                ));

                wp_cache_set($cache_key, $merchant_user_id, 'ivno_crypto', 60);
            }

            if ($merchant_user_id > 0) {
                $logger->debug('Ivno Blocks: Resolved merchant_user_id locally via Fiat API Key fallback.', $log_context + [
                    'merchant_user_id' => $merchant_user_id,
                ]);
            }
        }

        if ($merchant_user_id <= 0) {
            $logger->debug(
                'Ivno Blocks: Could not resolve merchant_user_id from local tables. Will attempt remote API wallet check instead.',
                $log_context
            );
        }

        return $merchant_user_id;
    }

    private function get_enabled_supported_cryptos() {
        global $wpdb;

        $all = Ivno_WC_Gateway::get_supported_crypto_options();
        $all_keys_upper = array_map('strtoupper', array_keys($all));

        $saved = $this->settings['enabled_crypto_assets'] ?? [];
        if (!is_array($saved)) {
            $saved = [];
        }

        $saved = array_map(function($item) {
            return strtoupper(wc_clean((string) $item));
        }, $saved);
        $saved = array_values(array_intersect($saved, $all_keys_upper));

        $merchant_user_id = $this->resolve_merchant_user_id();
        $wallet_backed_assets = [];
        $raw_wallet_combos = [];

        if ($merchant_user_id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- SHOW TABLES is the canonical way to check table existence.
            $wallets_table_exists = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'ivno_crypto_wallets'));

            if ($wallets_table_exists) {
                $cache_key = 'ivno_local_wallet_rows_' . $merchant_user_id;
                $cached_rows = wp_cache_get($cache_key, 'ivno_crypto');

                if (false !== $cached_rows) {
                    $wallet_rows = $cached_rows;
                } else {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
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

                if (empty($raw_wallet_combos)) {
                    $meta_assets = get_user_meta($merchant_user_id, 'ivno_crypto_wallet_backed_assets', true);

                    if (is_array($meta_assets) && !empty($meta_assets)) {
                        $meta_assets = array_map(function ($item) {
                            return strtoupper(wc_clean((string) $item));
                        }, $meta_assets);

                        $wallet_backed_assets = array_values(array_intersect($meta_assets, $all_keys_upper));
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
            }
        }

        if (empty($wallet_backed_assets)) {
            $crypto_api_key = (string) ($this->settings['crypto_api_key'] ?? '');
            $crypto_api_secret = (string) ($this->settings['crypto_api_secret'] ?? '');

            $remote_assets = Ivno_WC_Gateway::fetch_wallet_backed_assets_from_api(
                $crypto_api_key,
                $crypto_api_secret,
                $all_keys_upper
            );

            if (is_array($remote_assets)) {
                $wallet_backed_assets = $remote_assets;
            }
        }

        if (empty($wallet_backed_assets)) {
            return [];
        }

        if (empty($saved)) {
            $filtered = [];
            foreach ($wallet_backed_assets as $asset_key) {
                if (isset($all[$asset_key])) {
                    $filtered[$asset_key] = $all[$asset_key];
                }
            }
            return $filtered;
        }

        $filtered = [];
        foreach ($saved as $selected_key) {
            if (in_array($selected_key, $wallet_backed_assets, true) && isset($all[$selected_key])) {
                $filtered[$selected_key] = $all[$selected_key];
            }
        }

        return $filtered;
    }

    private function get_gateway_instance() {
        if (function_exists('WC') && WC()->payment_gateways()) {
            $gateways = WC()->payment_gateways()->payment_gateways();
            if (isset($gateways['ivno']) && $gateways['ivno'] instanceof Ivno_WC_Gateway) {
                return $gateways['ivno'];
            }
        }

        return class_exists('Ivno_WC_Gateway') ? new Ivno_WC_Gateway() : null;
    }

    public function get_payment_method_data() {
        $debug_requested = class_exists('Ivno_WC_Gateway') && Ivno_WC_Gateway::is_debug_requested();
        $debug_data = [];

        if ($debug_requested) {
            $gateway = $this->get_gateway_instance();
            if ($gateway) {
                $debug_data = $gateway->get_debug_diagnostics();
            }
        }

        $cart_total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            $cart_total = (float) WC()->cart->get_total('edit');
        }

        return [
            'title'                => $this->settings['title'] ?? __('Credit/ Debit Cards, Apple Pay & GPay', 'ivno-payment-gateway'),
            'enable_fiat'          => $this->settings['enable_fiat'] ?? 'yes',
            'enable_crypto'        => $this->settings['enable_crypto'] ?? 'yes',
            'crypto_title'         => $this->settings['crypto_title'] ?? __('Crypto', 'ivno-payment-gateway'),
            'supported_cryptos'    => $this->get_enabled_supported_cryptos(),
            'minimum_order_amount' => (float) ($this->settings['minimum_order_amount'] ?? 20),
            'cart_total'           => $cart_total,
            'debug'                => $debug_requested,
            'debug_data'           => $debug_data,
        ];
    }
}