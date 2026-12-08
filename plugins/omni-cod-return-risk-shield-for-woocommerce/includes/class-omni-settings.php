<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * WooCommerce -> Settings -> Omni by Devlusion
 * Modeled after official PayHere & KokoPay plugin configuration pages.
 */
class Omni_Settings_Page {
    public static function init(): void {
        add_filter('woocommerce_settings_tabs_array', [__CLASS__, 'add_tab'], 50);
        add_action('woocommerce_settings_tabs_omni', [__CLASS__, 'render_settings']);
        add_action('woocommerce_update_options_omni', [__CLASS__, 'save_settings']);
    }

    public static function add_tab(array $tabs): array {
        $tabs['omni'] = __('Omni by Devlusion', 'omni-cod-return-risk-shield-for-woocommerce');
        return $tabs;
    }

    public static function get_fields(): array {
        $fields = [
            [
                'name' => __('Omni by Devlusion — Store Connection & License', 'omni-cod-return-risk-shield-for-woocommerce'),
                'type' => 'title',
                'desc' => __('Connect your WooCommerce store using 1-click Opt-In above or your API Keys from your Omni Dashboard. Use Staging / Simulation Mode for localhost testing.', 'omni-cod-return-risk-shield-for-woocommerce'),
                'id'   => 'omni_section_title',
            ],
            [
                'name'    => __('Environment Mode', 'omni-cod-return-risk-shield-for-woocommerce'),
                'type'    => 'select',
                'id'      => 'omni_mode',
                'default' => 'SIMULATION',
                'options' => [
                    'SIMULATION' => __('Staging / Simulation Mode (Localhost Allowed — No Real Couriers)', 'omni-cod-return-risk-shield-for-woocommerce'),
                    'LIVE'       => __('Live Production Mode (Requires Registered HTTPS Domain)', 'omni-cod-return-risk-shield-for-woocommerce'),
                ],
            ],
        ];

        // Only expose custom API Endpoint URL in UAT/DEV builds (OMNI_ALLOW_CUSTOM_API_URL = true).
        // Production WordPress.org builds are locked to https://api.omni.devlusion.com.
        if (Omni_API_Client::allows_custom_api_url()) {
            $fields[] = [
                'name'    => __('Omni API Endpoint URL (Dev / UAT)', 'omni-cod-return-risk-shield-for-woocommerce'),
                'type'    => 'text',
                'id'      => 'omni_api_url',
                'default' => defined('OMNI_PROD_API_URL') ? OMNI_PROD_API_URL : 'https://api.omni.devlusion.com',
                'desc'    => __('UAT/DEV only: e.g. https://uat.api.omni.devlusion.com or http://localhost:8081.', 'omni-cod-return-risk-shield-for-woocommerce'),
            ];
        }

        $fields[] = [
            'name' => __('Merchant ID (MCH-*, Optional)', 'omni-cod-return-risk-shield-for-woocommerce'),
            'type' => 'text',
            'id'   => 'omni_merchant_id',
            'desc' => __('Optional for 1-click Free Opt-In. Only needed if you linked this store to an Omni Merchant Portal account.', 'omni-cod-return-risk-shield-for-woocommerce'),
        ];
        $fields[] = [
            'name' => __('Store Instance ID', 'omni-cod-return-risk-shield-for-woocommerce'),
            'type' => 'text',
            'id'   => 'omni_store_id',
            'desc' => __('The UUID of this specific store instance in Omni (auto-filled on Opt-In).', 'omni-cod-return-risk-shield-for-woocommerce'),
        ];
        $fields[] = [
            'name' => __('Live API Key (omni_live_*)', 'omni-cod-return-risk-shield-for-woocommerce'),
            'type' => 'password',
            'id'   => 'omni_live_api_key',
            'desc' => __('Auto-filled on Opt-In, or issued once your Live HTTPS domain is saved in Omni Key Manager.', 'omni-cod-return-risk-shield-for-woocommerce'),
        ];
        $fields[] = [
            'name' => __('Staging / Simulation API Key (omni_test_*)', 'omni-cod-return-risk-shield-for-woocommerce'),
            'type' => 'password',
            'id'   => 'omni_staging_api_key',
            'desc' => __('Works with localhost, .local WordPress domains, LAN IPs, or staging subdomains.', 'omni-cod-return-risk-shield-for-woocommerce'),
        ];
        $fields[] = [
            'name' => __('Webhook Signing Secret', 'omni-cod-return-risk-shield-for-woocommerce'),
            'type' => 'password',
            'id'   => 'omni_webhook_secret',
        ];
        $fields[] = [
            'type' => 'sectionend',
            'id'   => 'omni_section_end',
        ];

        return $fields;
    }

    public static function render_settings(): void {
        $notice_key = 'omni_activate_notice_' . get_current_user_id();
        $act_notice = get_transient($notice_key);
        if (is_array($act_notice) && !empty($act_notice['message'])) {
            delete_transient($notice_key);
            $cls = !empty($act_notice['success']) ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($cls) . ' is-dismissible"><p>' . esc_html((string) $act_notice['message']) . '</p></div>';
        }

        // Guideline #7 & #11 compliant: never contact external servers or display
        // promotional banners before explicit administrator opt-in.
        if (!Omni_API_Client::is_connected()) {
            $activate_url = wp_nonce_url(add_query_arg('omni_activate_free', '1'), 'omni_admin_action');
            echo '<div style="margin:12px 0 16px;padding:14px 16px;background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;max-width:760px;">';
            echo '<p style="margin:0 0 10px;font-size:13px;color:#0f172a;"><strong>' . esc_html__('Connect Omni COD Return Risk Shield (Opt-In)', 'omni-cod-return-risk-shield-for-woocommerce') . '</strong></p>';
            echo '<p style="margin:0 0 12px;font-size:12px;color:#475569;">' . esc_html__('No external requests are made until you opt in. Click below to provision a free store token (transmits your site URL and store name to api.omni.devlusion.com), or enter existing keys below.', 'omni-cod-return-risk-shield-for-woocommerce') . '</p>';
            echo '<a href="' . esc_url($activate_url) . '" class="button button-primary">' . esc_html__('Activate Free COD Shield (Opt-In)', 'omni-cod-return-risk-shield-for-woocommerce') . '</a>';
            echo '</div>';
        } else {
            $analytics_url = admin_url('admin.php?page=omni-cod-shield');
            $mode_label    = Omni_API_Client::get_mode() === 'LIVE' ? __('Live Production Mode', 'omni-cod-return-risk-shield-for-woocommerce') : __('Staging / Simulation Mode', 'omni-cod-return-risk-shield-for-woocommerce');
            echo '<div style="margin:12px 0 16px;padding:12px 16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;max-width:760px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">';
            echo '<div style="font-size:13px;color:#166534;"><strong>&#10003; ' . esc_html__('Omni COD Return Risk Shield Connected', 'omni-cod-return-risk-shield-for-woocommerce') . '</strong> &middot; ' . esc_html($mode_label) . '</div>';
            echo '<a href="' . esc_url($analytics_url) . '" class="button button-secondary">' . esc_html__('View Omni Shield Analytics', 'omni-cod-return-risk-shield-for-woocommerce') . '</a>';
            echo '</div>';

            $claim_token = function_exists('omni_get_claim_token') ? omni_get_claim_token() : '';
            $merchant_id = trim((string) get_option('omni_merchant_id', ''));
            if ($claim_token !== '' && $merchant_id === '') {
                $claim_url = (string) get_option('omni_claim_url', 'https://app.omni.devlusion.com');
                echo '<div style="margin:0 0 16px;padding:14px 16px;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;max-width:760px;">';
                echo '<p style="margin:0 0 6px;font-size:13px;color:#0f172a;"><strong>' . esc_html__('Shop Claim Token (Connect to Omni Merchant Portal)', 'omni-cod-return-risk-shield-for-woocommerce') . '</strong></p>';
                echo '<p style="margin:0 0 10px;font-size:12px;color:#475569;">' . esc_html__('Paste this Claim Token inside app.omni.devlusion.com -> Claim Existing Plugin Store to sync this shop with your Merchant Portal account.', 'omni-cod-return-risk-shield-for-woocommerce') . '</p>';
                echo '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">';
                echo '<input type="text" readonly id="omni-claim-token-field" value="' . esc_attr($claim_token) . '" onclick="this.select();" style="font-family:monospace;font-size:12px;min-width:280px;flex:1;max-width:420px;background:#ffffff;border:1px solid #cbd5e1;border-radius:6px;padding:6px 10px;color:#0f172a;" />';
                echo '<button type="button" class="button button-secondary" onclick="(function(b){var el=document.getElementById(\'omni-claim-token-field\');if(!el)return;el.select();if(navigator.clipboard){navigator.clipboard.writeText(el.value);}else{document.execCommand(\'copy\');}b.textContent=\'Copied!\';setTimeout(function(){b.textContent=\'Copy Claim Token\';},2000);})(this);">' . esc_html__('Copy Claim Token', 'omni-cod-return-risk-shield-for-woocommerce') . '</button>';
                echo '<a href="' . esc_url($claim_url) . '" target="_blank" rel="noopener noreferrer" class="button button-primary">' . esc_html__('Open Merchant Portal', 'omni-cod-return-risk-shield-for-woocommerce') . '</a>';
                echo '</div>';
                echo '</div>';
            }
        }
        woocommerce_admin_fields(self::get_fields());
        $has_valid_nonce = current_user_can('manage_woocommerce')
            && isset($_GET['_wpnonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'omni_admin_action');

        if ($has_valid_nonce && isset($_GET['omni_test_connection'])) {
            $res = Omni_API_Client::post('/v1/plugin/verify-connection', []);
            if (is_wp_error($res)) {
                echo '<div class="notice notice-error"><p><strong>Omni Connection Failed:</strong> ' . esc_html($res->get_error_message()) . '</p></div>';
            } else {
                if (function_exists('omni_save_sync_policy')) {
                    omni_save_sync_policy($res);
                }
                if (function_exists('omni_sync_wc_store_config')) {
                    omni_sync_wc_store_config();
                }
                $sync_summary = '';
                if (function_exists('omni_get_sync_settings') && !empty($res['gold_sync_entitled'])) {
                    $sp = omni_get_sync_settings();
                    $active_flags = [];
                    foreach (['inventory' => 'Inventory', 'stocks' => 'Stocks', 'customers' => 'Customers', 'orders' => 'Orders'] as $k => $lbl) {
                        $active_flags[] = $lbl . ': ' . (!empty($sp[$k]) ? 'ON' : 'OFF');
                    }
                    $sync_summary = ' &bull; Omni Gold Sync (' . implode(', ', $active_flags) . ')';
                }
                echo '<div class="notice notice-success"><p><strong>Connected to Omni by Devlusion!</strong> Store: ' . esc_html((string) ($res['store_name'] ?? '')) . ' &bull; Plan: ' . esc_html((string) ($res['plan_code'] ?? '')) . ' &bull; Mode: ' . esc_html(!empty($res['is_simulation']) ? 'SIMULATION' : 'LIVE') . ' (Payment &amp; Shipping options synced)' . esc_html($sync_summary) . '</p></div>';
            }
        }
        if ($has_valid_nonce && isset($_GET['omni_sync_config'])) {
            $res = function_exists('omni_sync_wc_store_config') ? omni_sync_wc_store_config() : new WP_Error('missing', 'Sync helper unavailable.');
            if (is_wp_error($res)) {
                echo '<div class="notice notice-error"><p><strong>Store Config Sync Failed:</strong> ' . esc_html($res->get_error_message()) . '</p></div>';
            } else {
                echo '<div class="notice notice-success"><p><strong>Store Configuration Synced!</strong> Payment gateways, shipping zones, categories, coupons &amp; tax settings are now live in your Omni Dashboard &rarr; Store Setup.</p></div>';
            }
        }
        if ($has_valid_nonce && isset($_GET['omni_sync_products'])) {
            $sync = function_exists('omni_get_sync_settings') ? omni_get_sync_settings() : ['inventory' => false, 'stocks' => false, 'customers' => false, 'orders' => false];
            $wc_products = wc_get_products(['status' => 'publish', 'limit' => 200]);
            $batch = [];
            foreach ($wc_products as $p) {
                if (function_exists('omni_build_wc_product_payload_items')) {
                    foreach (omni_build_wc_product_payload_items($p) as $item) {
                        $batch[] = $item;
                    }
                } else {
                    $sku = trim((string) $p->get_sku());
                    if ($sku === '') {
                        $sku = 'WC-' . $p->get_id();
                    }
                    $batch[] = [
                        'external_product_id' => (string) $p->get_id(),
                        'title'               => $p->get_name(),
                        'sku'                 => $sku,
                        'price_lkr'           => (string) ($p->get_price() ?: '0'),
                        'stock_quantity'      => (int) ($p->get_stock_quantity() ?? 0),
                        'warranty_months'     => 0,
                    ];
                }
            }
            $res = Omni_API_Client::post('/v1/plugin/products/sync', [
                'source'       => 'WOOCOMMERCE',
                'update_stock' => !empty($sync['stocks']),
                'products'     => $batch,
            ]);
            if (is_wp_error($res)) {
                echo '<div class="notice notice-error"><p><strong>Product Sync Failed:</strong> ' . esc_html($res->get_error_message()) . '</p></div>';
            } else {
                echo '<div class="notice notice-success"><p><strong>WooCommerce Product Sync Complete!</strong> Synced ' . esc_html((string) ($res['synced_count'] ?? 0)) . ' product(s) to your Omni Dashboard.</p></div>';
            }
        }
        if ($has_valid_nonce && isset($_GET['omni_pull_updates'])) {
            $res = Omni_API_Client::get('/v1/plugin/sync/changes');
            if (is_wp_error($res)) {
                echo '<div class="notice notice-error"><p><strong>Pull Failed:</strong> ' . esc_html($res->get_error_message()) . '</p></div>';
            } else {
                $sync = function_exists('omni_get_sync_settings') ? omni_get_sync_settings() : ['inventory' => false, 'stocks' => false, 'customers' => false, 'orders' => false];
                $pCount = 0;
                $oCount = 0;
                // Re-entrancy guard prevents save() calls from triggering push webhooks back to Omni.
                set_transient('omni_pull_in_progress', 1, 60);
                try {
                    foreach (($res['products'] ?? []) as $p) {
                        $target_id = !empty($p['external_variant_id']) ? (int) $p['external_variant_id'] : (int) ($p['external_product_id'] ?? 0);
                        $wc_p = wc_get_product($target_id);
                        if ($wc_p) {
                            if (!empty($sync['inventory'])) {
                                if (!empty($p['title']) && !$wc_p->is_type('variation')) {
                                    $wc_p->set_name($p['title']);
                                }
                                if (isset($p['price_lkr'])) {
                                    $wc_p->set_regular_price((string) $p['price_lkr']);
                                }
                                if (isset($p['is_active'])) {
                                    $wc_p->set_status($p['is_active'] ? 'publish' : 'draft');
                                }
                            }
                            if (!empty($sync['stocks']) && isset($p['stock_quantity'])) {
                                $wc_p->set_manage_stock(true);
                                $wc_p->set_stock_quantity((int) $p['stock_quantity']);
                            }
                            $wc_p->save();
                            $pCount++;
                        }
                    }
                    $statusMap = [
                        'PENDING' => 'pending', 'PROCESSING' => 'processing', 'ON_HOLD' => 'on-hold',
                        'COMPLETED' => 'completed', 'CANCELLED' => 'cancelled', 'REFUNDED' => 'refunded',
                    ];
                    foreach (($res['orders'] ?? []) as $o) {
                        $wc_o = wc_get_order((int) ($o['external_order_id'] ?? 0));
                        if ($wc_o) {
                            $f = strtoupper((string) ($o['fulfillment_status'] ?? ''));
                            if (isset($statusMap[$f]) && $wc_o->get_status() !== $statusMap[$f]) {
                                $wc_o->set_status($statusMap[$f], 'Synced from Omni by Devlusion Dashboard');
                            }
                            $wc_o->update_meta_data('_omni_is_returned_rto', !empty($o['is_returned_rto']));
                            $wc_o->save();
                            $oCount++;
                        }
                    }
                } finally {
                    delete_transient('omni_pull_in_progress');
                }
                echo '<div class="notice notice-success"><p><strong>Two-Way Sync Complete!</strong> Updated ' . esc_html((string) $pCount) . ' product(s) and ' . esc_html((string) $oCount) . ' order(s) from Omni Dashboard.</p></div>';
            }
        }
        if ($has_valid_nonce && isset($_GET['omni_backfill_orders'])) {
            $months = max(1, min(12, absint(wp_unslash($_GET['months'] ?? 6))));
            $since  = gmdate('Y-m-d', strtotime("-{$months} months"));
            $wc_orders = wc_get_orders([
                'limit'        => 100,
                'date_created' => '>=' . $since,
                'orderby'      => 'date',
                'order'        => 'DESC',
            ]);
            $batch = [];
            foreach ($wc_orders as $ord) {
                $phone = trim((string) $ord->get_billing_phone());
                if ($phone === '') {
                    continue;
                }
                $st = $ord->get_status();
                $isRet = in_array($st, ['failed', 'refunded'], true) || (bool) $ord->get_meta('_omni_is_returned_rto');
                $batch[] = [
                    'external_order_id' => (string) $ord->get_id(),
                    'customer_phone'    => $phone,
                    'is_returned'       => $isRet,
                    'reason_code'       => $isRet ? 'REFUSED_DELIVERY' : '',
                ];
            }
            $res = Omni_API_Client::post('/v1/plugin/orders/backfill', ['orders' => $batch]);
            if (is_wp_error($res)) {
                echo '<div class="notice notice-error"><p><strong>Historical Backfill Failed:</strong> ' . esc_html($res->get_error_message()) . '</p></div>';
            } else {
                echo '<div class="notice notice-success"><p><strong>Optional Historical Backfill Complete!</strong> Hashed ' . esc_html((string) ($res['processed'] ?? 0)) . ' past order(s) (0 free monthly quota used). Plaintext numbers are never sold or exposed.</p></div>';
            }
        }
        if (Omni_API_Client::is_connected() && function_exists('omni_get_sync_settings') && get_option('omni_gold_sync_entitled', '0') === '1') {
            $sync = omni_get_sync_settings();
            echo '<div style="margin-top:16px;padding:16px;background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;max-width:760px;">';
            echo '<h3 style="margin:0 0 6px;">' . esc_html__('Optional E-Commerce Sync (Omni Gold)', 'omni-cod-return-risk-shield-for-woocommerce') . '</h3>';
            echo '<p style="margin:0 0 10px;font-size:12px;color:#475569;">' . esc_html__('Managed per-store in Omni Merchant Portal -> Store Setup. Click "Test Connection & Verify Site" below to refresh toggles.', 'omni-cod-return-risk-shield-for-woocommerce') . '</p>';
            echo '<div style="display:flex;gap:8px;flex-wrap:wrap;">';
            foreach (['inventory' => 'Inventory', 'stocks' => 'Stocks', 'customers' => 'Customers', 'orders' => 'Orders & Billing'] as $k => $lbl) {
                $on = !empty($sync[$k]);
                $bg = $on ? '#dcfce7' : '#f1f5f9';
                $fg = $on ? '#166534' : '#475569';
                echo '<span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;background:' . esc_attr($bg) . ';color:' . esc_attr($fg) . ';">' . esc_html($lbl . ': ' . ($on ? 'ON' : 'OFF')) . '</span>';
            }
            echo '</div></div>';
        }
        $test_url     = wp_nonce_url(add_query_arg('omni_test_connection', '1'), 'omni_admin_action');
        $backfill_url = wp_nonce_url(add_query_arg(['omni_backfill_orders' => '1', 'months' => '6']), 'omni_admin_action');
        $replay_url   = wp_nonce_url(add_query_arg('omni_replay_welcome', '1'), 'omni_admin_action');
        echo '<div style="margin-top:16px;padding:16px;background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;max-width:760px;">';
        echo '<h3 style="margin:0 0 6px;">Quick Actions &amp; Optional Historical Backfill</h3>';
        echo '<p style="margin:0 0 12px;font-size:12px;color:#475569;">Backfilling past orders is <strong>100% optional</strong> and does <strong>not</strong> count against your 25 free orders/month limit.</p>';
        echo '<p style="display:flex;gap:8px;flex-wrap:wrap;margin:0;">';
        echo '<a href="' . esc_url($test_url) . '" class="button button-primary">Test Connection &amp; Verify Site</a>';
        echo '<a href="' . esc_url($backfill_url) . '" class="button button-secondary" onclick="return confirm(\'Optionally hash and import up to 100 past orders from the last 6 months? Uses 0 monthly quota.\');">Import Past 6 Months Orders (Optional)</a>';
        echo '<a href="' . esc_url($replay_url) . '" class="button button-link">Replay Welcome Guide</a>';
        echo '</p></div>';
    }

    public static function save_settings(): void {
        woocommerce_update_options(self::get_fields());
    }
}
