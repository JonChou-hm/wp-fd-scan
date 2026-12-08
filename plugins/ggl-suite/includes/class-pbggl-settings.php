<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Settings {
    const OPTION = 'pbggl_settings';
    const MIGRATION_VERSION_OPTION = 'pbggl_migration_version';
    const AUDIENCE_CHECKOUT_DEFAULT_FIXED_OPTION = 'pbggl_audience_checkout_default_fixed';

    /** @var array|null */
    private $settings_cache = null;

    public function get_all(): array {
        if (is_array($this->settings_cache)) {
            return $this->settings_cache;
        }

        $defaults = [
            'enabled' => 1,
            'gtm_id' => '',
            'server_container_url' => '', // e.g. https://gtm.yourdomain.com
            'use_server_loader' => 0,
            'data_layer_enabled' => 1,
            'data_layer_without_gtm_enabled' => 0,
            'currency' => '', // optional override
            'anonymize_ip' => 0,
            'debug' => 0,
            'debug_param' => 'pbggl_debug',
            'legal_basis_confirmed' => 0,
            'agency_hide_branding' => 0,
            'agency_client_safe_reports' => 0,
            'agency_hide_commercial_ctas' => 0,
            'agency_multisite_mode' => 0,

            // Brand mapping
            'brand_source' => 'taxonomy', // taxonomy|meta
            'brand_taxonomy' => 'product_brand',
            'brand_meta_key' => '',

            // Consent mode
            'consent_mode_enabled' => 0,
            'consent_ad_storage' => 'denied',
            'consent_analytics_storage' => 'denied',
            'consent_ad_user_data' => 'denied',
            'consent_ad_personalization' => 'denied',
            'consent_functionality_storage' => 'granted',
            'consent_personalization_storage' => 'denied',
            'consent_security_storage' => 'granted',
            'consent_accept_selector' => '',
            'consent_reject_selector' => '',
            'consent_event_suppression_enabled' => 0,

            // Attribution
            'attribution_enabled' => 0,
            'attribution_cookie_days' => 90,

            // Cookie extender
            'cookie_extender_enabled' => 0,
            'cookie_extender_days' => 90,
            'cookie_extender_list' => '_ga,_gid,_gcl_au,_fbp,_fbc',
            'cookie_extender_utm' => 1,

            // Enhanced conversions
            'enhanced_conversions_enabled' => 0,
            'enhanced_conversions_push_event' => 1,
            'enhanced_conversions_capture_checkout' => 1,
            'enhanced_conversions_capture_thankyou' => 1,
            'enhanced_conversions_capture_client_side' => 1,

            // Local script proxy
            'local_scripts_enabled' => 0,
            'local_scripts_use_proxy' => 0,
            'local_scripts_refresh_hours' => 24,

            // Custom events
            'custom_events_enabled' => 0,
            'custom_events_json' => '',

            // Reliability / server-side backup (Measurement Protocol via your sGTM domain)
            'shadow_tracking_enabled' => 0,
            'ga4_mp_enabled' => 0,
            'ga4_measurement_id' => '',
            'ga4_api_secret' => '',
            'shadow_endpoint_base' => '', // optional override; default uses server_container_url
            'server_event_retry_attempts' => 5,

            // Google Ads
            'google_ads_enabled' => 0,
            'google_ads_conversion_id' => '',
            'google_ads_purchase_label' => '',
            'google_ads_extra_conversions_json' => '',
            'google_ads_enhanced_conversions' => 0,
            'google_ads_remarketing_enabled' => 0,

            // Profit-aware conversion value
            'value_mode' => 'revenue', // revenue|profit|margin
            'margin_mode' => 'fixed_percent', // fixed_percent|product_meta|category_rule|cost_of_goods|regular_price
            'fixed_margin_percent' => 40,
            'product_margin_meta_key' => '',
            'product_cogs_meta_key' => '',
            'cost_source' => 'auto',
            'category_margin_rules_json' => '',

            // Logging & monitoring
            'logging_enabled' => 0,
            'logging_retention_days' => 15,
            'logging_event_names' => 'purchase,add_to_cart,begin_checkout',
            'health_monitor_enabled' => 0,
            'health_monitor_hours' => 12,
            'health_monitor_email' => '',
            'coverage_window_days' => 30,
            'keep_data_on_uninstall' => 1,

            // Consent integrations
            'consent_integration' => 'off', // off|selectors|complianz|cookiebot|borlabs

            // Conflict scanner
            'conflict_scan_enabled' => 1,
            'conflict_disable_gtm_injection' => 0,

            // Optional export component
            'audience_enabled' => 0,
            'audience_consent_required' => 1,
            'audience_checkout_consent' => 0,
            'audience_consent_label' => 'I agree to receive marketing communications.',

            // Optional export component
            'feed_enabled' => 0,
            'feed_access_mode' => 'tokenized',
            'feed_batch_parent_products' => 150,
            'feed_gtin_meta_key' => '_gtin',
            'feed_mpn_meta_key' => '_mpn',
            'feed_google_category_meta_key' => '_google_product_category',
            'feed_condition' => 'new',

            // Rule engine (JSON)
            'event_logic_enabled' => 0,
            'event_logic_json' => '',
            // Event toggles
            'event_view_item' => 1,
            'event_view_item_list' => 1,
            'event_select_item' => 1,
            'event_add_to_cart' => 1,
            'event_remove_from_cart' => 1,
            'event_drawer_surface' => 1,
            'event_drawer_cart_click' => 1,
            'event_drawer_checkout_click' => 1,
            'event_view_cart' => 1,
            'event_begin_checkout' => 1,
            'event_add_shipping_info' => 1,
            'event_add_payment_info' => 1,
            'event_purchase' => 1,
            'event_refund' => 1,
            'event_checkout_error' => 1,
            'event_payment_failure' => 1,
            'event_view_promotion' => 1,
            'event_select_promotion' => 1,
            'ecommerce_cart_contents_enabled' => 1,
            'ecommerce_order_items_enabled' => 1,
            'ecommerce_order_details_enabled' => 1,
            'ecommerce_customer_data_enabled' => 0,
            'event_scroll' => 1,
            'event_user_register' => 1,
            'event_user_login' => 1,
            'event_form_submit' => 1,
            'event_page_url' => 1,
            'event_category_list' => 1,
            'event_post_author_id' => 1,
            'event_post_author_name' => 1,
            'event_post_count' => 1,
            'event_post_date' => 1,
            'event_post_format' => 1,
            'event_post_id' => 1,
            'event_post_terms' => 1,
            'event_post_title' => 1,
            'event_post_type' => 1,
            'event_post_tags' => 1,
            'event_search_data' => 1,
            'event_browser_data' => 1,
            'event_os_data' => 1,
            'event_device_data' => 1,
            'event_cloudflare_country' => 1,
            'event_outbound_click' => 1,
            'event_file_download' => 1,
            'event_video_engagement' => 1,
        ];

        $saved = get_option(self::OPTION, []);
        $saved = is_array($saved) ? $saved : [];
        $this->settings_cache = array_merge($defaults, $saved);
        return $this->settings_cache;
    }

    public function get(string $key, $default = null) {
        $all = $this->get_all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function has_legal_basis(): bool {
        return (int)$this->get('legal_basis_confirmed', 0) === 1;
    }

    public function maybe_migrate_options(): void {
        $this->maybe_fix_audience_checkout_consent_default();

        if ((string)get_option(self::MIGRATION_VERSION_OPTION, '') === (string)PBGGL_VERSION) {
            return;
        }

        update_option(self::MIGRATION_VERSION_OPTION, (string)PBGGL_VERSION, false);
    }

    private function maybe_fix_audience_checkout_consent_default(): void {
        if ((string)get_option(self::AUDIENCE_CHECKOUT_DEFAULT_FIXED_OPTION, '') === '1') {
            return;
        }

        $settings = get_option(self::OPTION, []);
        if (is_array($settings)) {
            $settings['audience_checkout_consent'] = 0;
            update_option(self::OPTION, $settings, false);
            $this->settings_cache = null;
        }

        update_option(self::AUDIENCE_CHECKOUT_DEFAULT_FIXED_OPTION, '1', false);
    }

    public function is_plugin_admin_request(): bool {
        if (!is_admin()) {
            return false;
        }

        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (in_array($page, ['pbggl', 'ggl-suite', 'pbggl-pluginbros'], true)) {
            return true;
        }

        global $pagenow;
        $option_page = isset($_POST['option_page']) ? sanitize_key(wp_unslash($_POST['option_page'])) : '';
        return $pagenow === 'options.php' && $option_page === 'pbggl';
    }

    public function register_menu(): void {
        $parent_slug = 'pbggl-pluginbros';
        $created_parent = false;

        if (!$this->menu_slug_exists($parent_slug)) {
            add_menu_page(
                'PluginBros',
                'PluginBros',
                'manage_options',
                $parent_slug,
                [$this, 'render_settings_page'],
                'dashicons-chart-area',
                58
            );
            $created_parent = true;
        }

        // When this plugin creates the shared PluginBros parent, use the parent
        // slug for its first submenu. This replaces WordPress's automatic first
        // child and prevents two visible "GGL Suite" entries.
        add_submenu_page(
            $parent_slug,
            'GGL Suite',
            'GGL Suite',
            'manage_options',
            $created_parent ? $parent_slug : 'pbggl',
            [$this, 'render_settings_page']
        );

        if ($created_parent) {
            // Keep page=pbggl registered for existing bookmarks, redirects and
            // internal links without showing it as a second submenu entry.
            add_submenu_page(
                null,
                'GGL Suite',
                'GGL Suite',
                'manage_options',
                'pbggl',
                [$this, 'render_settings_page']
            );
        }

        // Register the legacy settings slug as an actual top-level page, then hide it from the menu
        // so the visible navigation remains under the PluginBros parent.
        add_menu_page(
            'GGL Suite',
            'GGL Suite',
            'manage_options',
            'ggl-suite',
            [$this, 'render_settings_page'],
            'dashicons-chart-area',
            58.1
        );
        remove_menu_page('ggl-suite');
    }

    public function register_settings(): void {
        if (!$this->is_plugin_admin_request()) {
            return;
        }

        register_setting('pbggl', self::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
            'default' => $this->get_all(),
        ]);

        add_settings_section('pbggl_main', 'Main', function () {
            echo '<p>Configure your GTM container(s) and frontend injection settings.</p>';
        }, 'pbggl');

        add_settings_field('enabled', 'Enable GTM injection', [$this, 'field_checkbox'], 'pbggl', 'pbggl_main', [
            'key' => 'enabled',
            'label' => 'Inject the GTM script and noscript snippets on the frontend',
        ]);

        add_settings_field('gtm_id', 'GTM Container ID', [$this, 'field_text'], 'pbggl', 'pbggl_main', [
            'key' => 'gtm_id',
            'placeholder' => 'GTM-XXXXXXX',
            'help' => 'Your Web GTM container ID.',
        ]);

        add_settings_field('server_container_url', 'Server-side container URL', [$this, 'field_text'], 'pbggl', 'pbggl_main', [
            'key' => 'server_container_url',
            'placeholder' => 'https://gtm.yourdomain.com',
            'help' => 'Optional. Used for server-side tracking, server container recipes, and diagnostics. Local script proxy settings are configured separately below.',
        ]);
        add_settings_field('use_server_loader', 'First-party server loader', [$this, 'field_checkbox'], 'pbggl', 'pbggl_main', [
            'key' => 'use_server_loader',
            'label' => 'Route gtm.js and the noscript iframe through the configured custom server container',
            'help' => 'This Free feature changes the loader route only. Independent conversion recovery and Measurement Protocol remain Pro.',
        ]);

        add_settings_section('pbggl_datalayer_general', 'WooCommerce dataLayer', function () {
            echo '<p>Configure core dataLayer output and debugging. These settings can be used with the GTM snippet injected by this plugin or with another GTM plugin/theme.</p>';
        }, 'pbggl');

        add_settings_field('data_layer_enabled', 'WooCommerce dataLayer', [$this, 'field_checkbox'], 'pbggl', 'pbggl_datalayer_general', [
            'key' => 'data_layer_enabled',
            'label' => 'Enable ecommerce events + item payloads',
        ]);

        add_settings_field('data_layer_without_gtm_enabled', 'DataLayer without GTM injection', [$this, 'field_checkbox'], 'pbggl', 'pbggl_datalayer_general', [
            'key' => 'data_layer_without_gtm_enabled',
            'label' => 'Keep dataLayer pushes active when PluginBros GTM injection is disabled',
            'help' => 'Use this when another plugin or theme injects GTM and you only want PluginBros to provide dataLayer events for testing or migration.',
        ]);

        add_settings_field('currency', 'Currency override', [$this, 'field_text'], 'pbggl', 'pbggl_datalayer_general', [
            'key' => 'currency',
            'placeholder' => 'EUR',
            'help' => 'Leave empty to use WooCommerce currency.',
        ]);

        add_settings_field('debug', 'Debug / Inspector', [$this, 'field_checkbox'], 'pbggl', 'pbggl_datalayer_general', [
            'key' => 'debug',
            'label' => 'Enable a visible on-site inspector for admins (requires ?pbggl_debug=1 at the end of the URL)',
        ]);

        add_settings_field('debug_param', 'Debug query parameter', [$this, 'field_text'], 'pbggl', 'pbggl_datalayer_general', [
            'key' => 'debug_param',
            'placeholder' => 'pbggl_debug',
            'help' => 'When debug is enabled, the inspector appears for admins when this query parameter equals 1.',
        ]);

        add_settings_section('pbggl_legal', 'Legal basis & consent', function () {
            echo '<p>Privacy-sensitive features require explicit confirmation that you have a legal basis/consent.</p>';
        }, 'pbggl');

        add_settings_field('legal_basis_confirmed', 'Legal basis confirmation', [$this, 'field_checkbox'], 'pbggl', 'pbggl_legal', [
            'key' => 'legal_basis_confirmed',
            'label' => 'I confirm I have a legal basis/consent to enable features that handle user data',
        ]);
        add_settings_field('keep_data_on_uninstall', 'Uninstall data policy', [$this, 'field_checkbox'], 'pbggl', 'pbggl_legal', [
            'key' => 'keep_data_on_uninstall',
            'label' => 'Keep PluginBros settings, logs, cached files, audiences, and feeds when the plugin is uninstalled',
            'help' => 'Disable this before uninstalling if you want the plugin to remove its stored data.',
        ]);

        // Brand mapping
        add_settings_section('pbggl_brand', 'Brand mapping', function () {
            echo '<p>Select where the <code>item_brand</code> value comes from.</p>';
        }, 'pbggl');

        add_settings_field('brand_source', 'Brand source', [$this, 'field_select'], 'pbggl', 'pbggl_brand', [
            'key' => 'brand_source',
            'options' => [
                'taxonomy' => 'Taxonomy (term name)',
                'meta'     => 'Custom field (post meta key)',
            ],
        ]);

        add_settings_field('brand_taxonomy', 'Brand taxonomy slug', [$this, 'field_select'], 'pbggl', 'pbggl_brand', [
            'key' => 'brand_taxonomy',
            'options' => $this->get_brand_taxonomy_options(),
            'help' => 'Used when Brand source = Taxonomy. Example: product_brand, pa_brand, brand, ...',
            'class' => 'pbggl-brand-taxonomy',
        ]);

        add_settings_field('brand_meta_key', 'Brand meta key', [$this, 'field_select'], 'pbggl', 'pbggl_brand', [
            'key' => 'brand_meta_key',
            'options' => $this->get_brand_meta_key_options(),
            'help' => 'Used when Brand source = Custom field. Example: _yoast_wpseo_primary_brand, your_acf_field_name, ...',
            'class' => 'pbggl-brand-meta',
        ]);


        // Consent mode
        add_settings_section('pbggl_consent', 'Consent mode', function () {
            echo '<p>Emit Consent Mode defaults and (optionally) bind accept/reject buttons via CSS selectors.</p>';
        }, 'pbggl');

        add_settings_field('consent_mode_enabled', 'Enable Consent Mode', [$this, 'field_checkbox'], 'pbggl', 'pbggl_consent', [
            'key' => 'consent_mode_enabled',
            'label' => 'Push default consent state on every page load',
        ]);

        foreach ([
            'consent_ad_storage' => 'ad_storage',
            'consent_analytics_storage' => 'analytics_storage',
            'consent_ad_user_data' => 'ad_user_data',
            'consent_ad_personalization' => 'ad_personalization',
            'consent_functionality_storage' => 'functionality_storage',
            'consent_personalization_storage' => 'personalization_storage',
            'consent_security_storage' => 'security_storage',
        ] as $key => $label) {
            add_settings_field($key, $label . ' default', [$this, 'field_select'], 'pbggl', 'pbggl_consent', [
                'key' => $key,
                'options' => [
                    'granted' => 'granted',
                    'denied'  => 'denied',
                ],
            ]);
        }

        add_settings_field('consent_accept_selector', 'Accept selector', [$this, 'field_text'], 'pbggl', 'pbggl_consent', [
            'key' => 'consent_accept_selector',
            'placeholder' => '.cookie-accept, #accept',
            'help' => 'Optional CSS selector. When clicked, consent is updated to granted for ad_storage and analytics_storage.',
        ]);

        add_settings_field('consent_reject_selector', 'Reject selector', [$this, 'field_text'], 'pbggl', 'pbggl_consent', [
            'key' => 'consent_reject_selector',
            'placeholder' => '.cookie-reject, #reject',
            'help' => 'Optional CSS selector. When clicked, consent is updated to denied for ad_storage and analytics_storage.',
        ]);

        add_settings_field('consent_event_suppression_enabled', 'Suppress events before consent', [$this, 'field_checkbox'], 'pbggl', 'pbggl_consent', [
            'key' => 'consent_event_suppression_enabled',
            'label' => 'Queue non-essential frontend events until analytics or ads consent is granted',
            'requires_legal_basis' => true,
        ]);

        add_settings_section('pbggl_attribution', 'Attribution capture', function () {
            echo '<p>Capture first-touch and last-touch landing pages, referrers, UTMs, and click IDs for WooCommerce orders. When order attachment is enabled, the data is visible in WooCommerce order meta and summarized in the Logging attribution dashboard.</p>';
        }, 'pbggl');

        add_settings_field('attribution_enabled', 'Enable attribution capture', [$this, 'field_checkbox'], 'pbggl', 'pbggl_attribution', [
            'key' => 'attribution_enabled',
            'label' => 'Attach attribution data to orders',
            'requires_legal_basis' => true,
        ]);

        if (Entitlements::can('reporting.advanced')) {
            add_settings_field('attribution_cookie_days', 'Attribution cookie TTL', [$this, 'field_number'], 'pbggl', 'pbggl_attribution', [
                'key' => 'attribution_cookie_days',
                'min' => 1,
                'max' => 365,
                'help' => 'Pro: configure how long attribution cookies are retained. Free uses the standard 90-day lifetime.',
                'requires_legal_basis' => true,
            ]);
        }



        add_settings_section('pbggl_google_ads', 'Google Ads conversions', function () {
            echo '<p>Push Google Ads purchase conversion events and retail remarketing parameters through the dataLayer.</p>';
        }, 'pbggl');

        add_settings_field('google_ads_enabled', 'Enable Google Ads purchase event', [$this, 'field_checkbox'], 'pbggl', 'pbggl_google_ads', [
            'key' => 'google_ads_enabled',
            'label' => 'Push google_ads_purchase with send_to, value, currency, and transaction_id',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('google_ads_conversion_id', 'Google Ads conversion ID', [$this, 'field_text'], 'pbggl', 'pbggl_google_ads', [
            'key' => 'google_ads_conversion_id',
            'placeholder' => 'AW-123456789',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('google_ads_purchase_label', 'Purchase conversion label', [$this, 'field_text'], 'pbggl', 'pbggl_google_ads', [
            'key' => 'google_ads_purchase_label',
            'placeholder' => 'AbCdEfGhIjKlMnOpQrSt',
            'requires_legal_basis' => true,
        ]);


        add_settings_field('google_ads_remarketing_enabled', 'Google Ads remarketing params', [$this, 'field_checkbox'], 'pbggl', 'pbggl_google_ads', [
            'key' => 'google_ads_remarketing_enabled',
            'label' => 'Add retail remarketing parameters such as ecomm_prodid and ecomm_totalvalue',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('enhanced_conversions_enabled', 'Browser Enhanced Conversions', [$this, 'field_checkbox'], 'pbggl', 'pbggl_google_ads', [
            'key' => 'enhanced_conversions_enabled',
            'label' => 'Normalize and SHA-256 hash eligible checkout/order data in the browser',
            'requires_legal_basis' => true,
        ]);
        add_settings_field('google_ads_enhanced_conversions', 'Attach user data to Ads purchase', [$this, 'field_checkbox'], 'pbggl', 'pbggl_google_ads', [
            'key' => 'google_ads_enhanced_conversions',
            'label' => 'Attach hashed user_data to the Google Ads purchase event',
            'requires_legal_basis' => true,
        ]);
        add_settings_field('ecommerce_customer_data_enabled', 'Customer data payload', [$this, 'field_checkbox'], 'pbggl', 'pbggl_google_ads', [
            'key' => 'ecommerce_customer_data_enabled',
            'label' => 'Include hashed customer identifiers when Enhanced Conversions is enabled',
            'requires_legal_basis' => true,
        ]);


        // Logging & monitoring
        add_settings_section('pbggl_monitor', 'Visibility (Logging & Health Monitor)', function () {
            echo '<p>Optional: store a small rolling log of events for dashboards (cart insights + health monitor). Includes retention controls.</p>';
        }, 'pbggl');

        add_settings_field('logging_enabled', 'Enable event logging', [$this, 'field_checkbox'], 'pbggl', 'pbggl_monitor', [
            'key' => 'logging_enabled',
            'label' => 'Store a rolling event log in WordPress (Keep a retained event history for debugging and reporting)',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('logging_retention_days', 'Retention (days)', [$this, 'field_number'], 'pbggl', 'pbggl_monitor', [
            'key' => 'logging_retention_days',
            'min' => 1,
            'max' => 365,
            'help' => 'Retained history is purged by this day count. Default is 15 days to keep database growth under control.',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('logging_event_names', 'Events to log', [$this, 'field_text'], 'pbggl', 'pbggl_monitor', [
            'key' => 'logging_event_names',
            'placeholder' => 'purchase,add_to_cart,begin_checkout',
            'help' => 'Comma-separated event names. Leave empty to log all server-side events. This filtering happens only when a server-side WooCommerce event is already being processed, so it does not add frontend overhead.',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('health_monitor_enabled', 'Enable health monitor', [$this, 'field_checkbox'], 'pbggl', 'pbggl_monitor', [
            'key' => 'health_monitor_enabled',
            'label' => 'Alert if purchase events stop appearing for a set period',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('health_monitor_hours', 'Alert threshold (hours)', [$this, 'field_number'], 'pbggl', 'pbggl_monitor', [
            'key' => 'health_monitor_hours',
            'min' => 1,
            'max' => 168,
            'requires_legal_basis' => true,
        ]);

        add_settings_field('health_monitor_email', 'Alert email', [$this, 'field_text'], 'pbggl', 'pbggl_monitor', [
            'key' => 'health_monitor_email',
            'placeholder' => 'you@yourdomain.com',
            'help' => 'Leave empty to use the WordPress admin email.',
            'requires_legal_basis' => true,
        ]);

        add_settings_field('coverage_window_days', 'Conversion Coverage window', [$this, 'field_number'], 'pbggl', 'pbggl_monitor', [
            'key' => 'coverage_window_days',
            'min' => 1,
            'max' => 90,
            'help' => 'Recent order window used by Conversion Coverage. High-volume stores receive a clearly labelled bounded sample.',
        ]);

        // Consent integrations
        add_settings_section('pbggl_consent_int', 'Consent integration', function () {
            echo '<p>Select how to detect consent updates. Cookiebot and Complianz use their public frontend events; Borlabs support is best-effort because site implementations can differ. Use the generic selector fallback when your CMP markup is custom, and verify the result with the frontend inspector or Google tag diagnostics.</p>';
        }, 'pbggl');

        add_settings_field('consent_integration', 'CMP integration', [$this, 'field_select'], 'pbggl', 'pbggl_consent_int', [
            'key' => 'consent_integration',
            'options' => [
                'off' => 'Disabled',
                'selectors' => 'Generic selectors (any CMP)',
                'complianz' => 'Complianz',
                'cookiebot' => 'Cookiebot',
                'borlabs' => 'Borlabs Cookie',
                'cookieyes' => 'CookieYes',
                'wp_consent_api' => 'WP Consent API',
            ],
        ]);

        add_settings_section('pbggl_conflicts', 'Conflict scanner', function () {
            echo '<p>Detect common duplicate tracking patterns and optionally disable only the GTM snippet injected by this plugin.</p>';
        }, 'pbggl');

        add_settings_field('conflict_scan_enabled', 'Enable conflict scanner', [$this, 'field_checkbox'], 'pbggl', 'pbggl_conflicts', [
            'key' => 'conflict_scan_enabled',
            'label' => 'Run admin-only detection for duplicate GTM/gtag/GA4 config tags',
        ]);

        add_settings_field('conflict_disable_gtm_injection', 'Disable PluginBros GGL injection', [$this, 'field_checkbox'], 'pbggl', 'pbggl_conflicts', [
            'key' => 'conflict_disable_gtm_injection',
            'label' => 'Disable the GTM script + noscript injected by this plugin (dataLayer remains)',
            'help' => 'Use this if another plugin or theme already injects your GTM container.',
        ]);

        add_settings_section('pbggl_feed', 'Merchant Center Feed', function (): void {
            echo '<p>Generate one secure daily feed containing all eligible published WooCommerce products and variations.</p>';
        }, 'pbggl');
        add_settings_field('feed_enabled', 'Product feed', [$this, 'field_checkbox'], 'pbggl', 'pbggl_feed', [
            'key' => 'feed_enabled',
            'label' => 'Enable the daily Merchant Center product feed',
        ]);

        add_settings_field('feed_gtin_meta_key', 'GTIN custom field', [$this, 'field_text'], 'pbggl', 'pbggl_feed', [
            'key' => 'feed_gtin_meta_key',
            'help' => 'Primary WooCommerce product meta key for GTIN. Common plugin keys remain automatic fallbacks.',
        ]);
        add_settings_field('feed_mpn_meta_key', 'MPN custom field', [$this, 'field_text'], 'pbggl', 'pbggl_feed', [
            'key' => 'feed_mpn_meta_key',
            'help' => 'Primary WooCommerce product meta key for manufacturer part number.',
        ]);
        add_settings_field('feed_google_category_meta_key', 'Google category custom field', [$this, 'field_text'], 'pbggl', 'pbggl_feed', [
            'key' => 'feed_google_category_meta_key',
            'help' => 'Product meta key containing a Google Product Category ID or category path.',
        ]);
        add_settings_field('feed_condition', 'Default condition', [$this, 'field_select'], 'pbggl', 'pbggl_feed', [
            'key' => 'feed_condition',
            'options' => ['new' => 'New', 'refurbished' => 'Refurbished', 'used' => 'Used'],
        ]);
        add_settings_field('feed_batch_parent_products', 'Generation batch size', [$this, 'field_number'], 'pbggl', 'pbggl_feed', [
            'key' => 'feed_batch_parent_products',
            'min' => 25,
            'max' => 500,
            'help' => 'Products inspected per background action. Lower this on resource-constrained stores.',
        ]);

        add_settings_section('pbggl_audience', 'Customer Match Audience', function (): void {
            echo '<p>Generate one secure daily all-eligible-customer CSV. Identifiers are normalized and SHA-256 hashed before export.</p>';
        }, 'pbggl');
        add_settings_field('audience_enabled', 'Audience generation', [$this, 'field_checkbox'], 'pbggl', 'pbggl_audience', [
            'key' => 'audience_enabled',
            'label' => 'Enable daily Customer Match audience generation',
            'requires_legal_basis' => true,
        ]);
        add_settings_field('audience_consent_required', 'Require marketing consent', [$this, 'field_checkbox'], 'pbggl', 'pbggl_audience', [
            'key' => 'audience_consent_required',
            'label' => 'Exclude orders without a recognized or developer-approved marketing consent signal',
            'requires_legal_basis' => true,
        ]);
        add_settings_field('audience_checkout_consent', 'Checkout consent field', [$this, 'field_checkbox'], 'pbggl', 'pbggl_audience', [
            'key' => 'audience_checkout_consent',
            'label' => 'Add an optional marketing consent checkbox to classic checkout',
            'requires_legal_basis' => true,
        ]);
        add_settings_field('audience_consent_label', 'Consent label', [$this, 'field_text'], 'pbggl', 'pbggl_audience', [
            'key' => 'audience_consent_label',
            'requires_legal_basis' => true,
        ]);

        add_settings_section('pbggl_cost_source', 'Product Cost Source', function (): void {
            echo '<p>Choose where GGL Suite reads product cost. Free detects and stores cost data; Pro uses it for profit, POAS and profit-aware automation.</p>';
        }, 'pbggl');
        add_settings_field('cost_source', 'Cost source', [$this, 'field_select'], 'pbggl', 'pbggl_cost_source', [
            'key' => 'cost_source',
            'options' => [
                'auto' => 'Automatically detect WooCommerce/common cost fields',
                'woocommerce' => 'Native WooCommerce COGS',
                'ggl' => 'GGL unit cost field',
                'custom' => 'Custom product meta key',
            ],
        ]);
        add_settings_field('product_cogs_meta_key', 'Custom cost meta key', [$this, 'field_text'], 'pbggl', 'pbggl_cost_source', [
            'key' => 'product_cogs_meta_key',
            'help' => 'Used only when Cost source is Custom product meta key.',
        ]);


        // Rule engine
        add_settings_section('pbggl_logic', 'Custom Events', function () {
            echo '<p>Define simple rules that fire custom events based on page type, category, brand, cart value, or interaction triggers.</p>';
        }, 'pbggl');

        add_settings_field('event_logic_enabled', 'Enable custom events', [$this, 'field_checkbox'], 'pbggl', 'pbggl_logic', [
            'key' => 'event_logic_enabled',
            'label' => 'Evaluate rule-based custom events',
        ]);

        add_settings_field('event_logic_json', 'Event rules', [$this, 'field_event_logic_builder'], 'pbggl', 'pbggl_logic', [
            'key' => 'event_logic_json',
            'help' => 'Use the builder below to define when to fire custom events.',
        ]);

        add_settings_section('pbggl_events', 'Events', function () {
            echo '<p>Select which events to emit. Each event is pushed into <code>window.dataLayer</code> using GA4-style names.</p>';
        }, 'pbggl');

        foreach ([
            'event_view_item' => 'view_item (product detail)',
            'event_view_item_list' => 'view_item_list (shop/category/search)',
            'event_select_item' => 'select_item (product list selection)',
            'event_add_to_cart' => 'add_to_cart (AJAX + non-AJAX)',
            'event_remove_from_cart' => 'remove_from_cart (cart page)',
            'event_drawer_surface' => 'drawer_surface (mini-cart opened)',
            'event_drawer_cart_click' => 'drawer_cart_click (cart CTA)',
            'event_drawer_checkout_click' => 'drawer_checkout_click (checkout CTA)',
            'event_view_cart' => 'view_cart (cart page)',
            'event_begin_checkout' => 'begin_checkout (checkout page)',
            'event_add_shipping_info' => 'add_shipping_info (checkout interactions)',
            'event_add_payment_info' => 'add_payment_info (checkout interactions)',
            'event_purchase' => 'purchase (thankyou page)',
            'event_refund' => 'refund (WooCommerce refund)',
            'event_checkout_error' => 'ggl_checkout_error (checkout validation)',
            'event_payment_failure' => 'ggl_payment_failure (failed order/payment)',
            'event_view_promotion' => 'view_promotion (annotated promotion visibility)',
            'event_select_promotion' => 'select_promotion (annotated promotion click)',
            'event_scroll' => 'scroll tracking (25/50/75/90)',
            'event_user_register' => 'user registration',
            'event_user_login' => 'user login',
            'event_form_submit' => 'form submit',
            'event_page_url' => 'page URL',
            'event_post_title' => 'post title',
            'event_post_type' => 'post type',
            'event_search_data' => 'search data',
            'event_browser_data' => 'browser data',
            'event_os_data' => 'OS data',
            'event_device_data' => 'device data',
            'event_cloudflare_country' => 'Country header',
            'event_outbound_click' => 'outbound link clicks',
            'event_file_download' => 'file downloads',
            'event_video_engagement' => 'video engagement',
        ] as $key => $label) {
            $event_args = [
                'key' => $key,
                'label' => 'Enabled',
            ];
            add_settings_field($key, $label, [$this, 'field_checkbox'], 'pbggl', 'pbggl_events', $event_args);
        }
        do_action('pbggl_register_premium_settings', $this);
    }

    public function enqueue_admin_assets($hook = ''): void {
        $hook = is_string($hook) ? $hook : '';
        if (!in_array($hook, ['admin_page_pbggl', 'toplevel_page_pbggl', 'toplevel_page_ggl-suite', 'toplevel_page_pbggl-pluginbros', 'pbggl-pluginbros_page_pbggl', 'pbggl-pluginbros_page_ggl-suite', 'ggl-suite_page_pbggl'], true)) {
            return;
        }
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';
        $admin_css = PBGGL_PLUGIN_DIR . 'assets/css/pbggl-admin.css';
        $admin_css_ver = PBGGL_VERSION;
        if (is_readable($admin_css)) {
            $admin_css_ver = (string)filemtime($admin_css);
        }
        wp_enqueue_style('pbggl-admin', PBGGL_PLUGIN_URL . 'assets/css/pbggl-admin.css', [], $admin_css_ver);

        $admin_js = PBGGL_PLUGIN_DIR . 'assets/js/pbggl-admin.js';
        $admin_ver = PBGGL_VERSION;
        if (is_readable($admin_js)) {
            $admin_ver = (string)filemtime($admin_js);
        }
        wp_enqueue_script('pbggl-admin', PBGGL_PLUGIN_URL . 'assets/js/pbggl-admin.js', ['jquery'], $admin_ver, true);

        $active_events_group = isset($_GET['events_group']) ? sanitize_key(wp_unslash($_GET['events_group'])) : '';
        if ($active_tab === 'events' && $active_events_group === 'custom_events') {
            wp_add_inline_script(
                'pbggl-admin',
                'window.PBGGL_CATEGORY_SLUGS=' . wp_json_encode($this->get_category_slug_select_options()) . ';',
                'before'
            );
        }
    }

    public function handle_conflict_report(): void {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }
        check_ajax_referer('pbggl_conflict_report', 'nonce');

        $flags = isset($_POST['flags'])
            ? array_values(array_filter((array)map_deep(wp_unslash($_POST['flags']), 'sanitize_text_field')))
            : [];
        $details_raw = isset($_POST['details']) ? wp_unslash((string)$_POST['details']) : '';
        $details_decoded = json_decode($details_raw, true);
        $details = null;
        if (is_array($details_decoded)) {
            $details = [
                'gtmIds' => array_slice(array_values(array_filter(array_map('sanitize_text_field', (array)($details_decoded['gtmIds'] ?? [])))), 0, 10),
                'gtagIds' => array_slice(array_values(array_filter(array_map('sanitize_text_field', (array)($details_decoded['gtagIds'] ?? [])))), 0, 10),
                'gtmCount' => max(0, min(20, absint($details_decoded['gtmCount'] ?? 0))),
                'gtagCount' => max(0, min(20, absint($details_decoded['gtagCount'] ?? 0))),
            ];
        }

        $payload = [
            'ts' => time(),
            'flags' => $flags,
            'details' => $details,
        ];

        update_option('pbggl_conflict_report', $payload, false);
        wp_send_json_success(['ok' => true]);
    }

    public function handle_export_logs(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_export_logs', 'pbggl_logs_nonce');

        global $wpdb;
        if (class_exists('\PBGGL\Plugin')) {
            Plugin::instance()->logger->install();
        }
        $table = esc_sql($wpdb->prefix . 'pbggl_events');
        $where = ['1=1'];
        $params = [];

        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        $date_to = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';
        $event_name = isset($_GET['event_name']) ? sanitize_key(wp_unslash($_GET['event_name'])) : '';

        if ($date_from !== '') {
            $where[] = 'created_at >= %s';
            $params[] = $date_from . ' 00:00:00';
        }
        if ($date_to !== '') {
            $where[] = 'created_at <= %s';
            $params[] = $date_to . ' 23:59:59';
        }
        if ($event_name !== '') {
            $where[] = 'event_name = %s';
            $params[] = $event_name;
        }

        // Table name is escaped and built from the WordPress database prefix plus a fixed plugin suffix.
        $sql = "SELECT created_at, level, domain, event_name, message, client_id, user_id, order_id, product_id, value, currency, payload FROM {$table} WHERE " . implode(' AND ', $where) . ' ORDER BY created_at DESC LIMIT %d';
        $params[] = 10000;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query values are prepared above; table name is escaped and not user-controlled.
        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="pbggl-event-log-' . gmdate('Ymd-His') . '.csv"');

        $columns = ['created_at', 'level', 'domain', 'event_name', 'message', 'client_id', 'user_id', 'order_id', 'product_id', 'value', 'currency', 'payload'];
        $columns = array_values(array_intersect($columns, (array)apply_filters('pbggl_log_export_columns', $columns, $this)));
        echo pbggl_csv_line($columns); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV output is escaped by pbggl_csv_line().
        foreach ((array)$rows as $row) {
            $export_row = [];
            foreach ($columns as $column) {
                $export_row[] = $row[$column] ?? '';
            }
            echo pbggl_csv_line($export_row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV output is escaped by pbggl_csv_line().
        }
        exit;
    }

    public function handle_clear_logs(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_clear_logs', 'pbggl_logs_nonce');
        $confirm = isset($_POST['confirm']) ? sanitize_text_field(wp_unslash($_POST['confirm'])) : '';
        if ($confirm !== 'DELETE') {
            $this->redirect_monitor(['pbggl_logs' => 'confirm']);
        }

        global $wpdb;
        if (class_exists('\PBGGL\Plugin')) {
            Plugin::instance()->logger->install();
        }
        $table = esc_sql($wpdb->prefix . 'pbggl_events');
        $event_name = isset($_POST['event_name']) ? sanitize_key(wp_unslash($_POST['event_name'])) : '';
        if ($event_name !== '') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is escaped and built from the WordPress database prefix plus a fixed plugin suffix.
            $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE event_name = %s", $event_name));
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is escaped and built from the WordPress database prefix plus a fixed plugin suffix.
            $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE %d = %d", 1, 1));
        }

        delete_option('pbggl_event_log');
        $this->redirect_monitor(['pbggl_logs' => 'cleared', 'pbggl_logs_count' => (int)$wpdb->rows_affected]);
    }

    public function handle_purge_logs(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_purge_logs', 'pbggl_logs_nonce');
        $deleted = 0;
        if (class_exists('\PBGGL\Plugin')) {
            $deleted = Plugin::instance()->logger->purge_old();
        }
        $this->redirect_monitor(['pbggl_logs' => 'purged', 'pbggl_logs_count' => $deleted]);
    }

    private function redirect_monitor(array $args): void {
        wp_safe_redirect(add_query_arg(array_merge(['tab' => 'monitor'], $args), menu_page_url('pbggl', false)));
        exit;
    }

    public function handle_export_settings(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_export_settings', 'pbggl_settings_nonce');
        $export_settings = $this->get_all();
        unset($export_settings['ga4_api_secret']);
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="pbggl-settings-' . gmdate('Ymd-His') . '.json"');
        echo wp_json_encode([
            'exported_at' => time(),
            'version' => defined('PBGGL_VERSION') ? PBGGL_VERSION : '',
            'settings' => $export_settings,
            'redacted' => ['ga4_api_secret'],
        ]);
        exit;
    }

    public function handle_test_server_container(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_test_server_container', 'pbggl_setup_nonce');
        $settings = $this->get_all();
        $base = trim((string)$settings['server_container_url']);
        $gtm_id = trim((string)$settings['gtm_id']);
        $ok = false;
        $message = 'Server container URL or GTM ID is missing.';
        if ($base !== '' && $gtm_id !== '') {
            $url = rtrim($base, '/') . '/gtm.js?id=' . rawurlencode($gtm_id);
            $res = wp_safe_remote_get($url, ['timeout' => 10, 'redirection' => 2]);
            if (is_wp_error($res)) {
                $message = $res->get_error_message();
            } else {
                $code = (int)wp_remote_retrieve_response_code($res);
                $ok = $code >= 200 && $code < 300;
                $message = 'HTTP ' . $code . ' from ' . $url;
            }
        }
        wp_safe_redirect(add_query_arg([
            'tab' => 'setup',
            'pbggl_server_test' => $ok ? 'ok' : 'error',
            'pbggl_server_test_msg' => rawurlencode($message),
        ], menu_page_url('pbggl', false)));
        exit;
    }

    public function handle_export_gtm_container(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_export_gtm_container', 'pbggl_gtm_container_nonce');
        $template = new Container_Template($this);
        $container_type = isset($_POST['pbggl_container_type']) ? sanitize_key(wp_unslash($_POST['pbggl_container_type'])) : 'web';
        $is_server_recipe = $container_type === 'server';
        update_option('pbggl_container_exported_at', time(), false);
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $template->filename($is_server_recipe ? 'server' : 'web') . '"');
        echo wp_json_encode($is_server_recipe ? $template->server_recipe() : $template->generate(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function handle_dismiss_upgrade_notice(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_dismiss_upgrade_notice', 'pbggl_upgrade_nonce');
        update_user_meta(get_current_user_id(), 'pbggl_upgrade_notice_dismissed_at', time());
        wp_safe_redirect(menu_page_url('pbggl', false));
        exit;
    }

    public function sanitize($input): array {
        $defaults = $this->get_all();
        $out = $defaults;
        $bool_keys = [
            'enabled','use_server_loader','data_layer_enabled','data_layer_without_gtm_enabled','anonymize_ip','debug','legal_basis_confirmed',
            'agency_hide_branding','agency_client_safe_reports','agency_hide_commercial_ctas','agency_multisite_mode',
            'event_view_item','event_view_item_list','event_select_item','event_add_to_cart','event_remove_from_cart','event_drawer_surface','event_drawer_cart_click','event_drawer_checkout_click','event_view_cart','event_begin_checkout','event_add_shipping_info','event_add_payment_info','event_purchase','event_refund','event_checkout_error','event_payment_failure','event_view_promotion','event_select_promotion',
            'ecommerce_cart_contents_enabled','ecommerce_order_items_enabled','ecommerce_order_details_enabled','ecommerce_customer_data_enabled',
            'event_scroll','event_user_register','event_user_login','event_form_submit',
            'event_page_url','event_category_list','event_post_author_id','event_post_author_name','event_post_count','event_post_date','event_post_format','event_post_id','event_post_terms','event_post_title','event_post_type','event_post_tags','event_search_data',
            'event_browser_data','event_os_data','event_device_data','event_cloudflare_country',
            'event_outbound_click','event_file_download','event_video_engagement',
            'consent_mode_enabled','consent_event_suppression_enabled','cookie_extender_enabled','cookie_extender_utm',
            'enhanced_conversions_enabled','enhanced_conversions_push_event','enhanced_conversions_capture_checkout','enhanced_conversions_capture_thankyou','enhanced_conversions_capture_client_side',
            'attribution_enabled',
            'local_scripts_enabled','local_scripts_use_proxy','custom_events_enabled',
            'shadow_tracking_enabled','ga4_mp_enabled','google_ads_enabled','google_ads_enhanced_conversions','google_ads_remarketing_enabled','logging_enabled','health_monitor_enabled','event_logic_enabled',
            'conflict_scan_enabled','conflict_disable_gtm_injection',
            'audience_enabled','audience_consent_required','audience_checkout_consent',
            'feed_enabled','keep_data_on_uninstall',
        ];
        if (is_array($input)) {
            $clear_ga4_secret = !empty($input['ga4_api_secret_clear']);
            foreach ($defaults as $key => $default) {
                if (!array_key_exists($key, $input)) {
                    continue;
                }
                $val = $input[$key];
                if ($key === 'ga4_api_secret' && $clear_ga4_secret) {
                    $out[$key] = '';
                    continue;
                }
                if ($key === 'ga4_api_secret' && is_string($val) && trim($val) === '') {
                    $out[$key] = (string)$default;
                    continue;
                }
                if (is_int($default)) {
                    if (in_array($key, $bool_keys, true)) {
                        $out[$key] = (int) (!!$val);
                    } else {
                        $out[$key] = absint($val);
                    }
                } else {
                    // allow textarea fields to keep JSON characters.
                    if (in_array($key, ['custom_events_json','category_margin_rules_json','event_logic_json','google_ads_extra_conversions_json'], true)) {
                        $out[$key] = is_string($val) ? wp_kses_post($val) : '';
                    } else {
                        $out[$key] = is_string($val) ? sanitize_text_field($val) : '';
                    }
                }
            }
        }

        // Normalize URLs.
        if (!empty($out['server_container_url'])) {
            $url = pbggl_external_https_url($out['server_container_url']);
            $out['server_container_url'] = $url ?: '';
            if (!$url && function_exists('add_settings_error')) {
                add_settings_error(self::OPTION, 'pbggl_invalid_server_url', __('The server container URL must be an external HTTPS URL.', 'ggl-suite'));
            }
        }
        if (!empty($out['gtm_id'])) {
            $out['gtm_id'] = strtoupper($out['gtm_id']);
        }
        if (!empty($out['ga4_measurement_id'])) {
            $out['ga4_measurement_id'] = strtoupper($out['ga4_measurement_id']);
        }
        if (!empty($out['currency'])) {
            $out['currency'] = strtoupper($out['currency']);
        }
        if (empty($out['brand_taxonomy'])) {
            $out['brand_taxonomy'] = 'product_brand';
        }
        if (!in_array($out['brand_source'], ['taxonomy', 'meta'], true)) {
            $out['brand_source'] = 'taxonomy';
        }

        // Normalize consent values.
        foreach (['consent_ad_storage','consent_analytics_storage','consent_ad_user_data','consent_ad_personalization','consent_functionality_storage','consent_personalization_storage','consent_security_storage'] as $k) {
            if (!in_array($out[$k], ['denied','granted'], true)) {
                $out[$k] = 'denied';
            }
        }

        $out['cookie_extender_days'] = max(1, min(730, absint($out['cookie_extender_days'] ?: 90)));
        $out['attribution_cookie_days'] = max(1, min(365, absint($out['attribution_cookie_days'] ?: 90)));
        $out['local_scripts_refresh_hours'] = max(1, min(720, absint($out['local_scripts_refresh_hours'] ?: 24)));
        $out['server_event_retry_attempts'] = max(1, min(10, absint($out['server_event_retry_attempts'] ?: 5)));
        $out['feed_batch_parent_products'] = max(25, min(500, absint($out['feed_batch_parent_products'] ?: 150)));
        $out['coverage_window_days'] = max(1, min(90, absint($out['coverage_window_days'] ?: 30)));
        if (empty($out['debug_param'])) {
            $out['debug_param'] = 'pbggl_debug';
        }
        if (empty($out['audience_consent_label'])) {
            $out['audience_consent_label'] = 'I agree to receive marketing communications.';
        }
        if (!in_array($out['consent_integration'], ['off','selectors','complianz','cookiebot','borlabs','cookieyes','wp_consent_api'], true)) {
            $out['consent_integration'] = 'off';
        }
        if (!in_array($out['feed_access_mode'], ['public','tokenized','disabled'], true)) {
            $out['feed_access_mode'] = 'tokenized';
        }
        foreach (['feed_gtin_meta_key', 'feed_mpn_meta_key', 'feed_google_category_meta_key'] as $meta_key_setting) {
            $out[$meta_key_setting] = sanitize_key((string)$out[$meta_key_setting]);
        }
        if (!in_array($out['feed_condition'], ['new', 'refurbished', 'used'], true)) {
            $out['feed_condition'] = 'new';
        }
        if (!in_array($out['value_mode'], ['revenue','profit','margin'], true)) {
            $out['value_mode'] = 'revenue';
        }
        if (!in_array($out['margin_mode'], ['fixed_percent','product_meta','category_rule','cost_of_goods'], true)) {
            $out['margin_mode'] = 'fixed_percent';
        }
        if (!in_array($out['cost_source'], ['auto', 'woocommerce', 'ggl', 'custom'], true)) {
            $out['cost_source'] = 'auto';
        }
        $out['fixed_margin_percent'] = max(0, min(100, absint($out['fixed_margin_percent'])));
        if (!empty($out['shadow_endpoint_base'])) {
            $endpoint = pbggl_external_https_url($out['shadow_endpoint_base']);
            $out['shadow_endpoint_base'] = $endpoint ?: '';
            if (!$endpoint && function_exists('add_settings_error')) {
                add_settings_error(self::OPTION, 'pbggl_invalid_shadow_url', __('The server event endpoint must be an external HTTPS URL.', 'ggl-suite'));
            }
        }

        foreach (['custom_events_json', 'category_margin_rules_json', 'event_logic_json', 'google_ads_extra_conversions_json'] as $json_key) {
            if (trim((string)$out[$json_key]) === '') {
                continue;
            }
            json_decode((string)$out[$json_key], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $out[$json_key] = (string)$defaults[$json_key];
                if (function_exists('add_settings_error')) {
                    add_settings_error(self::OPTION, 'pbggl_invalid_' . $json_key, sprintf('%s was not saved because it is not valid JSON.', $json_key));
                }
            }
        }


        // Enforce legal basis gating for sensitive features.
        if ((int)($out['legal_basis_confirmed'] ?? 0) !== 1) {
            foreach ([
                'enhanced_conversions_enabled',
                'enhanced_conversions_push_event',
                'enhanced_conversions_capture_checkout',
                'enhanced_conversions_capture_thankyou',
                'enhanced_conversions_capture_client_side',
                'ecommerce_customer_data_enabled',
                'consent_event_suppression_enabled',
                'attribution_enabled',
                'cookie_extender_enabled',
                'shadow_tracking_enabled',
                'ga4_mp_enabled',
                'google_ads_enabled',
                'google_ads_enhanced_conversions',
                'google_ads_remarketing_enabled',
                'logging_enabled',
                'health_monitor_enabled',
                'audience_enabled',
            ] as $k) {
                $out[$k] = 0;
            }
        }

        $out = (array)apply_filters('pbggl_sanitized_settings', $out, $defaults, $this);
        do_action('pbggl_after_sanitize_settings', $out, $this);
        $this->settings_cache = $out;

        return $out;
    }

    public function render_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = $this->get_all();
        if (isset($_POST['pbggl_clear_conflict']) && check_admin_referer('pbggl_clear_conflict', 'pbggl_clear_conflict_nonce')) {
            delete_option('pbggl_conflict_report');
        }

        $tabs = [
            'dashboard' => 'Dashboard',
            'track' => 'Track',
            'verify' => 'Verify',
            'feeds' => 'Feed',
            'audiences' => 'Audiences',
            'optimise' => 'Optimise',
            'settings' => 'Settings',
            'setup' => 'GTM Setup',
        ];
        $tabs = (array)apply_filters('pbggl_admin_tabs', $tabs, $settings);
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'dashboard';
        $legacy_tabs = [
            'overview' => 'dashboard',
            'general' => 'settings',
            'privacy' => 'settings',
            'events' => 'track',
            'advanced' => 'optimise',
            'monitor' => 'verify',
        ];
        $active_tab = $legacy_tabs[$active_tab] ?? $active_tab;
        if (!array_key_exists($active_tab, $tabs)) {
            $active_tab = 'dashboard';
        }

        $hide_branding = (bool)apply_filters('pbggl_hide_admin_branding', false, $settings);

        echo '<div class="wrap pbggl-admin-wrap">';
        echo '<h1>' . esc_html($hide_branding ? 'GGL Suite' : 'PluginBros GGL Suite') . '</h1>';
        $this->render_upgrade_notice($active_tab);
        if (isset($_GET['pbggl_refresh'])) {
            $type = sanitize_text_field(wp_unslash($_GET['pbggl_refresh']));
            $msg = isset($_GET['pbggl_refresh_msg']) ? sanitize_text_field(wp_unslash($_GET['pbggl_refresh_msg'])) : '';
            if ($msg !== '') {
                $class = $type === 'success' ? 'notice-success' : 'notice-error';
                echo '<div class="notice ' . esc_attr($class) . '"><p>' . esc_html($msg) . '</p></div>';
            }
        }
        echo '<h2 class="nav-tab-wrapper" style="margin-bottom:16px">';
        foreach ($tabs as $tab_key => $tab_label) {
            $url = esc_url(add_query_arg(['tab' => $tab_key], menu_page_url('pbggl', false)));
            $active_class = $active_tab === $tab_key ? ' nav-tab-active' : '';
            echo '<a class="nav-tab' . esc_attr($active_class) . '" href="' . esc_url($url) . '">' . esc_html($tab_label) . '</a>';
        }
        echo '</h2>';
        $this->render_contextual_pro_entry($active_tab);

        $conflict = get_option('pbggl_conflict_report', []);
        if (is_array($conflict) && !empty($conflict['flags'])) {
            $when = !empty($conflict['ts']) ? date_i18n('Y-m-d H:i', (int)$conflict['ts']) : '';
            echo '<div class="notice notice-warning"><p><strong>Possible double tracking detected.</strong> Review your GTM/GA4 snippets to avoid duplicates.</p>';
            if (!empty($when)) {
                echo '<p class="description">Last detected: ' . esc_html($when) . '</p>';
            }
            echo '<ul style="margin:6px 0 0 18px">';
            foreach ((array)$conflict['flags'] as $flag) {
                echo '<li>' . esc_html($flag) . '</li>';
            }
            echo '</ul>';
            echo '<form method="post" style="margin-top:8px">';
            wp_nonce_field('pbggl_clear_conflict', 'pbggl_clear_conflict_nonce');
            echo '<button class="button button-secondary" name="pbggl_clear_conflict" value="1">Clear conflict report</button>';
            echo '</form>';
            echo '</div>';
        }

        if ($active_tab === 'dashboard') {
            $this->render_overview();
        } elseif ($active_tab === 'feeds') {
            echo '<form method="post" action="options.php">';
            settings_fields('pbggl');
            $this->render_sections(['pbggl_feed']);
            submit_button();
            echo '</form>';
            $this->render_feed_tab();
        } elseif ($active_tab === 'audiences') {
            echo '<form method="post" action="options.php">';
            settings_fields('pbggl');
            $this->render_sections(['pbggl_audience']);
            submit_button();
            echo '</form>';
            $this->render_audience_tab();
        } elseif (!in_array($active_tab, ['setup', 'support', 'tools', 'verify'], true)) {
            echo '<form method="post" action="options.php">';
            settings_fields('pbggl');
            if ($active_tab === 'settings') {
                $this->render_sections(['pbggl_main', 'pbggl_local', 'pbggl_legal', 'pbggl_consent', 'pbggl_consent_int', 'pbggl_attribution', 'pbggl_monitor', 'pbggl_conflicts']);
            } elseif ($active_tab === 'track') {
                $this->render_event_tabs();
                $this->render_sections(['pbggl_google_ads']);
            } elseif ($active_tab === 'optimise') {
                $this->render_sections(['pbggl_cost_source', 'pbggl_value', 'pbggl_reliability']);
            } elseif ($active_tab === 'agency') {
                $this->render_sections(['pbggl_agency']);
            }
            submit_button();
            echo '</form>';
        }

        if ($active_tab === 'dashboard') {
            // Rendered above without a settings form.
        } elseif ($active_tab === 'verify') {
            Plugin::instance()->health->render_admin();
            $this->render_monitor_tools();
            do_action('pbggl_render_admin_tab', $active_tab, $this);
        } elseif ($active_tab === 'setup') {
            Plugin::instance()->setup_assistant->render_admin();
            $this->render_setup_wizard();
        } else {
            do_action('pbggl_render_admin_tab', $active_tab, $this);
        }

        echo '</div>';
    }

    private function render_upgrade_notice(string $active_tab = ''): void {
        if (in_array($active_tab, ['feeds', 'audiences', 'optimise', 'verify'], true)) {
            return;
        }
        if (!$this->should_show_upgrade_notice()) {
            return;
        }

        echo '<div class="notice notice-info pbggl-upgrade-notice"><div class="pbggl-upgrade-notice__content">';
        echo '<p><strong>' . esc_html__('Need purchase protection, multiple advanced feeds and audiences, profit/POAS reporting, or agency controls?', 'ggl-suite') . '</strong><br />';
        echo esc_html__('Those additional capabilities are available in the separately distributed GGL Suite Pro and Agency editions. The Free features in this plugin remain complete and unrestricted.', 'ggl-suite') . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url('https://www.pluginbros.com/ggl-suite/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View GGL Suite Pro', 'ggl-suite') . '</a></p>';
        if (!Entitlements::has_used_trial()) {
            echo '<p><a class="button button-secondary" href="' . esc_url(Entitlements::trial_url()) . '">' . esc_html__('Start 14-day Pro trial', 'ggl-suite') . '</a> ';
            echo '<span class="description">' . esc_html__('Explicit opt-in, no payment card required.', 'ggl-suite') . '</span></p>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="pbggl_dismiss_upgrade_notice" />';
        wp_nonce_field('pbggl_dismiss_upgrade_notice', 'pbggl_upgrade_nonce');
        echo '<button type="submit" class="button-link">' . esc_html__('Dismiss for 30 days', 'ggl-suite') . '</button>';
        echo '</form></div></div>';
    }

    private function render_contextual_pro_entry(string $active_tab): void {
        if (
            Entitlements::plan() !== 'free'
            || Entitlements::is_trial()
            || (bool)apply_filters('pbggl_hide_commercial_ctas', false, $this->get_all())
        ) {
            return;
        }
        $contexts = [
            'feeds' => [
                __('Advanced feed automation and Catalog Health', 'ggl-suite'),
                __('Pro adds multiple feeds, conditional rules, countries/languages/currencies, SFTP, advanced validation, scheduled monitoring and remediation workflows.', 'ggl-suite'),
            ],
            'audiences' => [
                __('Intelligent Customer Match audiences', 'ggl-suite'),
                __('Pro adds multiple audiences with recency, spend, AOV, product, category, brand, repeat/lapsed, CLV and profit segments.', 'ggl-suite'),
            ],
            'optimise' => [
                __('Purchase Protection and profit optimisation', 'ggl-suite'),
                __('Pro adds independent server delivery, retry/recovery, product and campaign profit, POAS and profit-aware conversion values.', 'ggl-suite'),
            ],
            'verify' => [
                __('Detailed reconciliation and alerts', 'ggl-suite'),
                __('Pro adds browser/server path reconciliation, recovered-purchase evidence, reliability history, longer analysis and advanced alerts.', 'ggl-suite'),
            ],
        ];
        if (!isset($contexts[$active_tab])) {
            return;
        }
        echo '<div class="card" style="max-width:1000px;border-left:4px solid #72aee6"><h3 style="margin-top:0">' . esc_html($contexts[$active_tab][0]) . '</h3><p>' . esc_html($contexts[$active_tab][1]) . '</p><p>';
        if (!Entitlements::has_used_trial()) {
            echo '<a class="button button-primary" href="' . esc_url(Entitlements::trial_url()) . '">' . esc_html__('Start 14-day Pro trial', 'ggl-suite') . '</a> <span class="description">' . esc_html__('Explicit opt-in; no payment card required.', 'ggl-suite') . '</span> ';
        }
        echo '<a class="button button-secondary" href="' . esc_url(pbggl_pricing_url()) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Compare Pro', 'ggl-suite') . '</a></p></div>';
    }

    private function should_show_upgrade_notice(): bool {
        if ((bool)apply_filters('pbggl_hide_commercial_ctas', false, $this->get_all())) {
            return false;
        }
        if (Entitlements::plan() !== 'free' || Entitlements::is_trial()) {
            return false;
        }

        $dismissed_at = (int)get_user_meta(get_current_user_id(), 'pbggl_upgrade_notice_dismissed_at', true);
        return $dismissed_at <= 0 || $dismissed_at < (time() - 30 * DAY_IN_SECONDS);
    }

    private function render_overview(): void {
        $settings = $this->get_all();
        $woocommerce_ready = class_exists('WooCommerce');
        $data_layer_ready = !empty($settings['data_layer_enabled']);
        $gtm_id = strtoupper(trim((string)($settings['gtm_id'] ?? '')));
        $injects_valid_gtm = !empty($settings['enabled']) && (bool)preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id);
        $external_gtm = empty($settings['enabled']) && !empty($settings['data_layer_without_gtm_enabled']);
        $delivery_ready = $data_layer_ready && ($injects_valid_gtm || $external_gtm);
        $legal_ready = $this->has_legal_basis();
        $container_exported = (int)get_option('pbggl_container_exported_at', 0) > 0;
        $purchase_seen = (int)get_option('pbggl_last_purchase_seen_ts', 0) > 0;

        $checks = [
            ['ready' => $woocommerce_ready, 'label' => 'WooCommerce active', 'detail' => $woocommerce_ready ? 'Store integration is available.' : 'Install and activate WooCommerce before configuring ecommerce tracking.', 'tab' => ''],
            ['ready' => $data_layer_ready, 'label' => 'WooCommerce dataLayer enabled', 'detail' => $data_layer_ready ? 'Ecommerce event generation is enabled.' : 'Enable ecommerce events and item payloads.', 'tab' => 'events'],
            ['ready' => $delivery_ready, 'label' => 'GTM delivery configured', 'detail' => $delivery_ready ? ($injects_valid_gtm ? 'GGL Suite will inject a valid Web GTM container.' : 'The dataLayer is configured for GTM supplied elsewhere.') : 'Configure a valid GTM container or explicitly use dataLayer-only mode.', 'tab' => 'general'],
            ['ready' => $legal_ready, 'label' => 'Privacy basis reviewed', 'detail' => $legal_ready ? 'Privacy-sensitive features may run when enabled.' : 'Review consent settings before enabling user-data features.', 'tab' => 'privacy'],
            ['ready' => $container_exported, 'label' => 'GTM starter container downloaded', 'detail' => $container_exported ? 'A container template has been generated.' : 'Download the starter container and import it into Google Tag Manager.', 'tab' => 'setup'],
            ['ready' => $purchase_seen, 'label' => 'Purchase event generated', 'detail' => $purchase_seen ? 'GGL Suite has generated at least one WooCommerce purchase event.' : 'Place a test order, then confirm the purchase event in GTM Preview and GA4 DebugView.', 'tab' => 'monitor'],
        ];

        $completed = count(array_filter($checks, static function (array $check): bool { return $check['ready']; }));
        echo '<div class="pbggl-overview">';
        echo '<h2>' . esc_html__('Setup readiness', 'ggl-suite') . '</h2>';
        echo '<p>' . esc_html(sprintf('%d of %d checks complete. Work through the next incomplete item before relying on production measurement.', $completed, count($checks))) . '</p>';
        echo '<table class="widefat striped pbggl-readiness-table"><tbody>';
        foreach ($checks as $check) {
            $status = $check['ready'] ? 'yes-alt' : 'warning';
            $status_class = $check['ready'] ? 'pbggl-status-ok' : 'pbggl-status-warning';
            echo '<tr><td class="pbggl-readiness-status"><span class="dashicons dashicons-' . esc_attr($status) . ' ' . esc_attr($status_class) . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($check['ready'] ? 'Complete' : 'Needs attention') . '</span></td>';
            echo '<td><strong>' . esc_html($check['label']) . '</strong><br /><span class="description">' . esc_html($check['detail']) . '</span></td>';
            echo '<td class="pbggl-readiness-action">';
            if (!$check['ready'] && $check['tab'] !== '') {
                $url = add_query_arg(['tab' => $check['tab']], menu_page_url('pbggl', false));
                echo '<a class="button button-secondary" href="' . esc_url($url) . '">' . esc_html__('Open settings', 'ggl-suite') . '</a>';
            } elseif (!$check['ready'] && $check['label'] === 'WooCommerce active') {
                echo '<a class="button button-secondary" href="' . esc_url(admin_url('plugin-install.php?s=woocommerce&tab=search&type=term')) . '">' . esc_html__('Find WooCommerce', 'ggl-suite') . '</a>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<div class="pbggl-overview-tools">';
        echo '<h3>' . esc_html__('Configuration backup', 'ggl-suite') . '</h3>';
        echo '<p>' . esc_html__('Download a JSON copy of the current GGL Suite settings for safekeeping.', 'ggl-suite') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="pbggl_export_settings" />';
        wp_nonce_field('pbggl_export_settings', 'pbggl_settings_nonce');
        echo '<button type="submit" class="button button-secondary">' . esc_html__('Export settings', 'ggl-suite') . '</button>';
        echo '</form></div>';
        echo '</div>';
    }

    private function render_event_tabs(): void {
        $groups = [
            'general' => [
                'label' => 'General',
                'intro' => '',
                'sections' => ['pbggl_datalayer_general', 'pbggl_brand'],
            ],
            'ecommerce' => [
                'label' => 'Ecommerce',
                'intro' => 'Commerce lifecycle events for product views, cart actions, checkout, and purchase.',
                'events' => [
                    'event_view_item' => 'view_item (product detail)',
                    'event_view_item_list' => 'view_item_list (shop/category/search)',
                    'event_add_to_cart' => 'add_to_cart (AJAX + non-AJAX)',
                    'event_remove_from_cart' => 'remove_from_cart (cart page)',
                    'event_drawer_surface' => 'drawer_surface (mini-cart opened)',
                    'event_drawer_cart_click' => 'drawer_cart_click (cart CTA)',
                    'event_drawer_checkout_click' => 'drawer_checkout_click (checkout CTA)',
                    'event_view_cart' => 'view_cart (cart page)',
                    'event_begin_checkout' => 'begin_checkout (checkout page)',
                    'event_add_shipping_info' => 'add_shipping_info (checkout interactions)',
                    'event_add_payment_info' => 'add_payment_info (checkout interactions)',
                    'event_purchase' => 'purchase (thankyou page)',
                    'ecommerce_cart_contents_enabled' => 'include full cart contents on cart/checkout events',
                    'ecommerce_order_items_enabled' => 'include ordered products on purchase events',
                    'ecommerce_order_details_enabled' => 'include tax, shipping, coupon, and affiliation on purchase events',
                    'ecommerce_customer_data_enabled' => 'include hashed customer data when Enhanced Conversions is enabled',
                ],
            ],
            'engagement' => [
                'label' => 'Engagement',
                'intro' => 'On-page interaction events such as scrolling, form submissions, and media engagement.',
                'events' => [
                    'event_scroll' => 'scroll tracking (25/50/75/90)',
                    'event_form_submit' => 'form submit',
                    'event_video_engagement' => 'video engagement',
                ],
            ],
            'user' => [
                'label' => 'User',
                'intro' => 'Authentication events for account creation and login.',
                'events' => [
                    'event_user_register' => 'user registration',
                    'event_user_login' => 'user login',
                ],
            ],
            'page' => [
                'label' => 'Page context',
                'intro' => 'Metadata about the current page and search results.',
                'events' => [
                    'event_page_url' => 'page URL',
                    'event_category_list' => 'category list of current post/archive',
                    'event_post_author_id' => 'post author ID',
                    'event_post_author_name' => 'post author name',
                    'event_post_count' => 'post count',
                    'event_post_date' => 'post date',
                    'event_post_format' => 'post format',
                    'event_post_id' => 'post ID',
                    'event_post_terms' => 'post terms',
                    'event_post_title' => 'post title',
                    'event_post_type' => 'post type',
                    'event_post_tags' => 'tags of current post',
                    'event_search_data' => 'search data',
                ],
            ],
            'environment' => [
                'label' => 'Environment',
                'intro' => 'Visitor environment and traffic context details.',
                'events' => [
                    'event_browser_data' => 'browser data',
                    'event_os_data' => 'OS data',
                    'event_device_data' => 'device data',
                'event_cloudflare_country' => 'Country header',
                    'event_outbound_click' => 'outbound link clicks',
                    'event_file_download' => 'file downloads',
                ],
            ],
            'custom_events' => [
                'label' => 'Custom Events',
                'intro' => '',
                'sections' => ['pbggl_logic'],
            ],
        ];

        $active = isset($_GET['events_group']) ? sanitize_key(wp_unslash($_GET['events_group'])) : 'general';
        if (!isset($groups[$active])) {
            $active = 'general';
        }

        echo '<h2 class="nav-tab-wrapper" style="margin:12px 0 16px">';
        foreach ($groups as $key => $group) {
            $url = esc_url(add_query_arg(['tab' => 'events', 'events_group' => $key], menu_page_url('pbggl', false)));
            $active_class = $active === $key ? ' nav-tab-active' : '';
            echo '<a class="nav-tab' . esc_attr($active_class) . '" href="' . esc_url($url) . '">' . esc_html($group['label']) . '</a>';
        }
        echo '</h2>';

        $group = $groups[$active];
        if (!empty($group['sections'])) {
            $this->render_sections((array)$group['sections']);
            return;
        }

        echo '<p class="description" style="margin:0 0 12px">' . esc_html($group['intro']) . '</p>';
        echo '<table class="form-table" role="presentation">';
        foreach ($group['events'] as $key => $label) {
            echo '<tr>';
            echo '<th scope="row">' . esc_html($label) . '</th>';
            echo '<td>';
            $args = [
                'key' => $key,
                'label' => $this->event_narrative($key),
            ];
            if ($key === 'ecommerce_customer_data_enabled') {
                $args['requires_legal_basis'] = true;
            }
            $this->field_checkbox($args);
            echo '</td>';
            echo '</tr>';
        }
        echo '</table>';
    }

    private function event_narrative(string $key): string {
        $map = [
            'event_view_item' => 'Fires on product detail pages.',
            'event_view_item_list' => 'Fires on shop, category, tag, and search result pages.',
            'event_select_item' => 'Fires when a visitor selects a product from a classic or Blocks product list.',
            'event_add_to_cart' => 'Fires when a product is added to the cart.',
            'event_remove_from_cart' => 'Fires when a product is removed from the cart.',
            'event_drawer_surface' => 'Fires once whenever a supported mini-cart drawer opens.',
            'event_drawer_cart_click' => 'Fires when the cart CTA inside a supported mini-cart drawer is selected.',
            'event_drawer_checkout_click' => 'Fires when the checkout CTA inside a supported mini-cart drawer is selected.',
            'event_view_cart' => 'Fires on the cart page.',
            'event_begin_checkout' => 'Fires on the checkout page before order completion.',
            'event_add_shipping_info' => 'Fires when a shipping method is chosen in checkout.',
            'event_add_payment_info' => 'Fires when a payment method is chosen in checkout.',
            'event_purchase' => 'Fires on the order received (thank you) page.',
            'event_refund' => 'Records WooCommerce refunds with a stable event ID. Use the authenticated Browser Refund Dispatcher in Verify for Free browser delivery; Pro can deliver automatically server-side.',
            'event_checkout_error' => 'Fires a diagnostic event after WooCommerce checkout validation fails.',
            'event_payment_failure' => 'Fires a diagnostic event when WooCommerce marks an order as failed.',
            'event_view_promotion' => 'Fires when an annotated promotion element first enters the viewport.',
            'event_select_promotion' => 'Fires when a visitor selects an annotated promotion element.',
            'ecommerce_cart_contents_enabled' => 'Adds the current cart items array to view_cart and begin_checkout payloads. Add/remove events still include the interacted product.',
            'ecommerce_order_items_enabled' => 'Adds purchased products to the purchase ecommerce.items array.',
            'ecommerce_order_details_enabled' => 'Adds purchase metadata such as affiliation, tax, shipping, and coupon. Transaction ID, event ID, currency, and value remain available for reliable conversion tracking.',
            'ecommerce_customer_data_enabled' => 'Adds hashed user_data to checkout/purchase payloads only when Enhanced Conversions and legal basis are enabled.',
            'event_scroll' => 'Fires at 25%, 50%, 75%, and 90% scroll depth.',
            'event_form_submit' => 'Fires when a form is submitted on the page.',
            'event_video_engagement' => 'Fires on video start, progress, and completion.',
            'event_user_register' => 'Fires after a new account is created.',
            'event_user_login' => 'Fires after a user logs in.',
            'event_page_url' => 'Includes the current page URL in dataLayer.',
            'event_category_list' => 'Includes post categories, product categories, or the current archive term path where available.',
            'event_post_author_id' => 'Includes the author user ID on singular content.',
            'event_post_author_name' => 'Includes the display name of the author on singular content.',
            'event_post_count' => 'Includes the current query count and total found posts on archive/search/listing views.',
            'event_post_date' => 'Includes the publish date for singular content.',
            'event_post_format' => 'Includes the post format for singular content.',
            'event_post_id' => 'Includes the queried post ID for singular content.',
            'event_post_terms' => 'Includes grouped taxonomy terms for singular content.',
            'event_post_title' => 'Includes the current post/page title in dataLayer.',
            'event_post_type' => 'Includes the post type or archive type in dataLayer.',
            'event_post_tags' => 'Includes post tag names and slugs for singular posts.',
            'event_search_data' => 'Includes search term, referrer, and result count.',
            'event_browser_data' => 'Includes browser name, version, and engine.',
            'event_os_data' => 'Includes operating system name and version.',
            'event_device_data' => 'Includes device type, vendor, and model when available.',
            'event_cloudflare_country' => 'Includes country code from Cloudflare, CloudFront, App Engine, Vercel, or compatible proxy headers when available.',
            'event_outbound_click' => 'Fires when a visitor clicks an external link.',
            'event_file_download' => 'Fires when a visitor clicks a file link.',
        ];
        return $map[$key] ?? 'Enabled';
    }

    private function render_audience_tab(): void {
        if (!class_exists('\PBGGL\Plugin')) {
            return;
        }
        $plugin = Plugin::instance();
        if (!empty($plugin->audience)) {
            $plugin->audience->render_admin();
        }
    }

    private function render_feed_tab(): void {
        if (!class_exists('\PBGGL\Plugin')) {
            return;
        }
        $plugin = Plugin::instance();
        if (!empty($plugin->feed)) {
            $plugin->feed->render_admin();
        }
        if (!empty($plugin->catalog_health)) {
            $plugin->catalog_health->render_admin();
        }
    }

    private function render_sections(array $section_ids): void {
        global $wp_settings_sections, $wp_settings_fields;

        $page = 'pbggl';
        foreach ($section_ids as $section_id) {
            if (empty($wp_settings_sections[$page][$section_id])) {
                continue;
            }
            $section = $wp_settings_sections[$page][$section_id];
            if (!empty($section['title'])) {
                echo '<h2 id="' . esc_attr($section_id) . '">' . esc_html($section['title']) . '</h2>';
            }
            if (!empty($section['callback'])) {
                call_user_func($section['callback'], $section);
            }
            if (!empty($wp_settings_fields[$page][$section_id])) {
                echo '<table class="form-table" role="presentation">';
                do_settings_fields($page, $section_id);
                echo '</table>';
            }
        }
    }

    private function render_monitor_tools(): void {
        global $wpdb;
        $settings = $this->get_all();
        $table = esc_sql($wpdb->prefix . 'pbggl_events');
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
        // Event log table name is escaped and built from the WordPress database prefix plus a fixed plugin suffix.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed escaped plugin table name.
        $log_count = $table_exists ? (int)$wpdb->get_var("SELECT COUNT(*) FROM {$table}") : 0;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed escaped plugin table name.
        $last_event = $table_exists ? $wpdb->get_row("SELECT created_at, event_name FROM {$table} ORDER BY created_at DESC LIMIT 1", ARRAY_A) : null;
        $gtm_id = trim((string)$settings['gtm_id']);
        $server_url = trim((string)$settings['server_container_url']);
        $conflict = get_option('pbggl_conflict_report', []);
        $queue = Plugin::instance()->server_events->summary();
        $last_purchase = (int)get_option('pbggl_last_purchase_ts', 0);

        $cards = [
            'GTM ID' => [
                'status' => preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id) ? 'ok' : 'warning',
                'text' => preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id) ? 'Valid: ' . $gtm_id : 'Missing or invalid',
            ],
            'WooCommerce' => [
                'status' => class_exists('WooCommerce') ? 'ok' : 'warning',
                'text' => class_exists('WooCommerce') ? 'Active' : 'Not active',
            ],
            'HPOS compatibility' => [
                'status' => 'ok',
                'text' => 'Declared for WooCommerce custom order tables',
            ],
            'Consent basis' => [
                'status' => $this->has_legal_basis() ? 'ok' : 'warning',
                'text' => $this->has_legal_basis() ? 'Confirmed' : 'Not confirmed',
            ],
            'Server container' => [
                'status' => $server_url !== '' ? 'ok' : 'info',
                'text' => $server_url !== '' ? $server_url : 'Not configured',
            ],
            'Duplicate tracking' => [
                'status' => (is_array($conflict) && !empty($conflict['flags'])) ? 'warning' : 'ok',
                'text' => (is_array($conflict) && !empty($conflict['flags'])) ? 'Review warning active' : 'No warning reported',
            ],
            'Stored events' => [
                'status' => $log_count > 0 ? 'ok' : 'info',
                'text' => $log_count . ($last_event ? ' (last: ' . $last_event['event_name'] . ' at ' . $last_event['created_at'] . ')' : ''),
            ],
            'Server retry queue' => [
                'status' => (int)$queue['failed'] > 0 ? 'warning' : ((int)$queue['queued'] > 0 ? 'warning' : 'ok'),
                'text' => (int)$queue['queued'] . ' queued; ' . (int)$queue['failed'] . ' exhausted event(s)',
            ],
            'Last purchase seen' => [
                'status' => $last_purchase > 0 ? 'ok' : 'info',
                'text' => $last_purchase > 0 ? gmdate('Y-m-d H:i:s', $last_purchase) . ' UTC' : 'No purchase logged yet',
            ],
        ];

        echo '<hr /><h2>Health & Log Tools</h2>';
        if (isset($_GET['pbggl_logs'])) {
            $state = sanitize_key(wp_unslash($_GET['pbggl_logs']));
            $count = isset($_GET['pbggl_logs_count']) ? absint(wp_unslash($_GET['pbggl_logs_count'])) : 0;
            if ($state === 'confirm') {
                echo '<div class="notice notice-error"><p>Type DELETE to confirm log deletion.</p></div>';
            } elseif ($state === 'cleared') {
                echo '<div class="notice notice-success"><p>Event logs cleared.</p></div>';
            } elseif ($state === 'purged') {
                echo '<div class="notice notice-success"><p>Retention purge completed. Deleted rows: ' . esc_html((string)$count) . '.</p></div>';
            }
        }

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:12px 0 20px">';
        foreach ($cards as $label => $card) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px">';
            echo '<div style="display:flex;gap:8px;align-items:center;justify-content:space-between"><strong>' . esc_html($label) . '</strong>' . wp_kses_post($this->render_status_pill((string)$card['status'])) . '</div>';
            echo '<p style="margin:6px 0 0">' . esc_html((string)$card['text']) . '</p>';
            echo '</div>';
        }
        echo '</div>';

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;max-width:1000px">';

        echo '<div class="card" style="max-width:none"><h3>Export event log</h3>';
        echo '<form method="get" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="pbggl_export_logs" />';
        wp_nonce_field('pbggl_export_logs', 'pbggl_logs_nonce');
        echo '<p><label>From<br /><input type="date" name="date_from" /></label></p>';
        echo '<p><label>To<br /><input type="date" name="date_to" /></label></p>';
        echo '<p><label>Event name<br /><input type="text" name="event_name" placeholder="purchase" /></label></p>';
        submit_button('Export CSV', 'secondary', '', false);
        echo '</form>';
        echo '</div>';

        echo '<div class="card" style="max-width:none"><h3>Retention and deletion</h3>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-bottom:14px">';
        echo '<input type="hidden" name="action" value="pbggl_purge_logs" />';
        wp_nonce_field('pbggl_purge_logs', 'pbggl_logs_nonce');
        echo '<p>Deletes rows older than the configured retention period.</p>';
        submit_button('Run retention purge', 'secondary', '', false);
        echo '</form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="pbggl_clear_logs" />';
        wp_nonce_field('pbggl_clear_logs', 'pbggl_logs_nonce');
        echo '<p><label>Event name (optional)<br /><input type="text" name="event_name" placeholder="Leave empty for all events" /></label></p>';
        echo '<p><label>Type DELETE to confirm<br /><input type="text" name="confirm" /></label></p>';
        submit_button('Delete matching logs', 'delete', '', false);
        echo '</form></div>';

        echo '</div>';

        $this->render_event_tester($table_exists, $table);
        $this->render_attribution_dashboard();
    }

    private function render_setup_wizard(): void {
        $settings = $this->get_all();

        $this->render_container_template_tools();

        echo '<div class="card" style="max-width:900px"><h3>WooCommerce Event Preview</h3>';
        echo '<p>This is the expected purchase payload shape. Use the frontend inspector or event tester after a real test order to verify live values.</p>';
        $sample = [
            'event' => 'purchase',
            'ecommerce' => [
                'transaction_id' => '1001',
                'event_id' => 'pbggl_1001_abcd1234',
                'currency' => $settings['currency'] ?: 'EUR',
                'value' => 123.45,
                'items' => [
                    ['item_id' => '123', 'item_name' => 'Sample product', 'quantity' => 1, 'price' => 123.45],
                ],
            ],
        ];
        echo '<pre style="white-space:pre-wrap;background:#f6f7f7;padding:12px">' . esc_html(wp_json_encode($sample, JSON_PRETTY_PRINT)) . '</pre>';
        echo '<h3>Test Purchase Checklist</h3><ol>';
        foreach ([
            'Open the site as an administrator with the debug query parameter enabled.',
            'Place one test WooCommerce order.',
            'Confirm one purchase event appears in the inspector and event tester.',
            'Refresh the thank-you page and confirm no second purchase event fires.',
            'Confirm attribution fields are stored on the order.',
            'If server tracking is enabled, confirm the retry queue is empty after cron processing.',
        ] as $item) {
            echo '<li>' . esc_html($item) . '</li>';
        }
        echo '</ol></div>';
    }

    private function render_container_template_tools(): void {
        $template = new Container_Template($this);
        $events = $template->emitted_events();
        $recipes = $template->recipes();
        $checklist = $template->checklist();

        echo '<div class="card" style="max-width:1100px"><h3>GTM Container Template</h3>';
        echo '<p>Download a starter GTM container JSON with custom-event triggers, Data Layer variables, GA4 event tag recipes, Google Ads purchase mapping, and setup notes for all events emitted by this plugin.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:0 0 12px">';
        echo '<input type="hidden" name="action" value="pbggl_export_gtm_container" />';
        echo '<input type="hidden" name="pbggl_container_type" value="web" />';
        wp_nonce_field('pbggl_export_gtm_container', 'pbggl_gtm_container_nonce');
        submit_button('Download Web GTM container JSON', 'primary', '', false);
        echo '</form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:0 0 12px">';
        echo '<input type="hidden" name="action" value="pbggl_export_gtm_container" />';
        echo '<input type="hidden" name="pbggl_container_type" value="server" />';
        wp_nonce_field('pbggl_export_gtm_container', 'pbggl_gtm_container_nonce');
        submit_button('Download Server-side GTM recipe JSON', 'secondary', '', false);
        echo '</form>';
        echo '<p class="description">The web JSON is importable into a Web GTM container. The server-side JSON is an implementation recipe for teams using a GTM server container with Shadow Tracking or GA4 Measurement Protocol fallback.</p>';

        echo '<h4>Post-import checklist</h4><ol>';
        foreach ($checklist as $item) {
            echo '<li>' . esc_html($item) . '</li>';
        }
        echo '</ol>';

        echo '<h4>Emitted event coverage</h4>';
        echo '<table class="widefat striped"><thead><tr><th>Event</th><th>Group</th><th>Recommended GTM tag</th><th>Ecommerce payload</th></tr></thead><tbody>';
        foreach ($events as $event => $meta) {
            echo '<tr>';
            echo '<td><code>' . esc_html((string)$event) . '</code></td>';
            echo '<td>' . esc_html((string)$meta['group']) . '</td>';
            echo '<td>' . esc_html((string)$meta['recommendedTag']) . '</td>';
            echo '<td>' . (!empty($meta['ecommerce']) ? 'Yes' : 'No') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';

        echo '<h4>Tag recipes</h4>';
        echo '<table class="widefat striped"><thead><tr><th>Area</th><th>Trigger</th><th>Tag</th><th>Notes</th></tr></thead><tbody>';
        foreach ($recipes as $recipe) {
            echo '<tr>';
            echo '<td>' . esc_html((string)$recipe['area']) . '</td>';
            echo '<td>' . esc_html((string)$recipe['trigger']) . '</td>';
            echo '<td>' . esc_html((string)$recipe['tag']) . '</td>';
            echo '<td>' . esc_html((string)$recipe['notes']) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '</div>';
    }

    private function render_event_tester(bool $table_exists, string $table): void {
        global $wpdb;
        echo '<hr /><h2>Event Tester</h2>';
        if (!$table_exists) {
            echo '<p class="description">Event log table is not installed yet.</p>';
            return;
        }
        $limit = 250;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed escaped plugin table name.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT created_at, event_name, order_id, product_id, value, currency, payload FROM {$table} ORDER BY created_at DESC LIMIT %d", $limit), ARRAY_A);
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Time</th><th>Event</th><th>Value</th><th>Diagnostics</th></tr></thead><tbody>';
        if (empty($rows)) {
            echo '<tr><td colspan="4">No logged events yet.</td></tr>';
        }
        foreach ((array)$rows as $row) {
            $payload = !empty($row['payload']) ? json_decode((string)$row['payload'], true) : [];
            $warnings = $this->validate_event_payload((string)$row['event_name'], is_array($payload) ? $payload : []);
            echo '<tr>';
            echo '<td>' . esc_html((string)$row['created_at']) . '</td>';
            echo '<td><code>' . esc_html((string)$row['event_name']) . '</code></td>';
            echo '<td>' . esc_html((string)$row['value']) . ' ' . esc_html((string)$row['currency']) . '</td>';
            echo '<td>' . (empty($warnings) ? '<span style="color:#008a20">OK</span>' : esc_html(implode('; ', $warnings))) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    private function validate_event_payload(string $event, array $payload): array {
        $warnings = [];
        if (in_array($event, ['purchase', 'add_to_cart', 'begin_checkout'], true)) {
            $ecom = isset($payload['ecommerce']) && is_array($payload['ecommerce']) ? $payload['ecommerce'] : [];
            if (empty($ecom)) $warnings[] = 'Missing ecommerce object';
            $items_expected = $event === 'purchase'
                ? (int)$this->get('ecommerce_order_items_enabled', 1) === 1
                : (int)$this->get('ecommerce_cart_contents_enabled', 1) === 1;
            if ($items_expected && (empty($ecom['items']) || !is_array($ecom['items']))) $warnings[] = 'Missing items[]';
            if ($event === 'purchase' && empty($ecom['transaction_id'])) $warnings[] = 'Missing transaction_id';
            if ($event === 'purchase' && empty($ecom['event_id'])) $warnings[] = 'Missing event_id';
            if (!isset($ecom['value'])) $warnings[] = 'Missing value';
            if (empty($ecom['currency'])) $warnings[] = 'Missing currency';
        }
        return $warnings;
    }

    private function render_status_pill(string $status): string {
        $map = [
            'ok' => ['label' => 'OK', 'bg' => '#edfaef', 'border' => '#68de7c', 'color' => '#005c12'],
            'warning' => ['label' => 'Check', 'bg' => '#fcf9e8', 'border' => '#dba617', 'color' => '#614200'],
            'error' => ['label' => 'Error', 'bg' => '#fcf0f1', 'border' => '#d63638', 'color' => '#8a2424'],
            'info' => ['label' => 'Info', 'bg' => '#f0f6fc', 'border' => '#72aee6', 'color' => '#0a4b78'],
        ];
        $pill = $map[$status] ?? $map['info'];
        return sprintf(
            '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:%s;border:1px solid %s;color:%s;font-size:11px;line-height:1.5;font-weight:600;text-transform:uppercase;letter-spacing:.04em">%s</span>',
            esc_attr($pill['bg']),
            esc_attr($pill['border']),
            esc_attr($pill['color']),
            esc_html($pill['label'])
        );
    }

    private function render_attribution_dashboard(): void {
        if (!function_exists('wc_get_orders')) {
            return;
        }
        $advanced = Entitlements::can('reporting.advanced');
        $limit = $advanced ? 200 : 100;
        $orders = wc_get_orders([
            'limit' => $limit,
            'status' => function_exists('wc_get_is_paid_statuses') ? wc_get_is_paid_statuses() : ['processing', 'completed'],
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        $sources = [];
        $landing = [];
        $devices = [];
        $browsers = [];
        $countries = [];
        $paths = [];
        $touch_comparison = ['same first/last source' => 0, 'different first/last source' => 0];
        $total_revenue = 0.0;
        $total_value = 0.0;
        foreach ($orders as $order) {
            if (!$order instanceof \WC_Order) continue;
            $utm_source = (string)$order->get_meta('_pbggl_attr_last_utm_source', true);
            $utm_medium = (string)$order->get_meta('_pbggl_attr_last_utm_medium', true);
            $utm_campaign = (string)$order->get_meta('_pbggl_attr_last_utm_campaign', true);
            $source = trim($utm_source . ' / ' . $utm_medium . ' / ' . $utm_campaign, ' /');
            if ($source === '') $source = (string)$order->get_meta('_pbggl_attr_last_referrer', true);
            if ($source === '') $source = 'direct / unknown';
            $revenue = (float)$order->get_total();
            $value = (float)$order->get_meta('_pbggl_conversion_value', true);
            $sources[$source]['orders'] = (int)($sources[$source]['orders'] ?? 0) + 1;
            $sources[$source]['revenue'] = (float)($sources[$source]['revenue'] ?? 0) + $revenue;
            $sources[$source]['value'] = (float)($sources[$source]['value'] ?? 0) + $value;
            $total_revenue += $revenue;
            $total_value += $value;
            $lp = (string)$order->get_meta('_pbggl_attr_first_landing_page', true);
            if ($lp !== '') {
                $landing[$lp] = (int)($landing[$lp] ?? 0) + 1;
            }
            $device = (string)$order->get_meta('_pbggl_attr_device_type', true);
            $browser = (string)$order->get_meta('_pbggl_attr_browser', true);
            $country = (string)$order->get_meta('_pbggl_attr_country', true);
            $path = (string)$order->get_meta('_pbggl_attr_conversion_path', true);
            $first_source = trim((string)$order->get_meta('_pbggl_attr_first_utm_source', true) . ' / ' . (string)$order->get_meta('_pbggl_attr_first_utm_medium', true), ' /');
            $last_source = trim($utm_source . ' / ' . $utm_medium, ' /');
            if ($first_source !== '' || $last_source !== '') {
                $touch_comparison[$first_source === $last_source ? 'same first/last source' : 'different first/last source']++;
            }
            if ($device !== '') $devices[$device] = (int)($devices[$device] ?? 0) + 1;
            if ($browser !== '') $browsers[$browser] = (int)($browsers[$browser] ?? 0) + 1;
            if ($country !== '') $countries[$country] = (int)($countries[$country] ?? 0) + 1;
            if ($path !== '') $paths[$path] = (int)($paths[$path] ?? 0) + 1;
        }
        arsort($landing);
        arsort($devices);
        arsort($browsers);
        arsort($countries);
        arsort($paths);
        uasort($sources, function ($a, $b) {
            return ($b['revenue'] ?? 0) <=> ($a['revenue'] ?? 0);
        });

        echo '<hr /><h2>' . esc_html($advanced ? 'Advanced Attribution Report' : 'Basic Attribution Summary') . '</h2>';
        echo '<p><strong>' . esc_html(sprintf('Last %d paid orders.', $limit)) . '</strong>';
        if ($advanced) {
            echo ' ' . esc_html('Revenue: ' . number_format_i18n($total_revenue, 2) . ' | Conversion/profit value: ' . number_format_i18n($total_value, 2));
        }
        echo '</p>';
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Source / referrer</th><th>Orders</th>';
        if ($advanced) {
            echo '<th>Revenue</th><th>Conversion value</th>';
        }
        echo '</tr></thead><tbody>';
        if (empty($sources)) {
            echo '<tr><td colspan="' . esc_attr($advanced ? '4' : '2') . '">No paid orders found.</td></tr>';
        }
        foreach (array_slice($sources, 0, 15, true) as $source => $row) {
            echo '<tr><td>' . esc_html((string)$source) . '</td><td>' . esc_html((string)$row['orders']) . '</td>';
            if ($advanced) {
                echo '<td>' . esc_html(number_format_i18n((float)$row['revenue'], 2)) . '</td><td>' . esc_html(number_format_i18n((float)$row['value'], 2)) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;max-width:1100px;margin-top:16px">';
        $this->render_count_card('Top landing pages', $landing);
        if ($advanced) {
            $this->render_count_card('First vs last touch', $touch_comparison);
            $this->render_count_card('Device mix', $devices);
            $this->render_count_card('Browser mix', $browsers);
            $this->render_count_card('Country mix', $countries);
            $this->render_count_card('Top conversion paths', $paths);
        }
        echo '</div>';
    }

    private function render_count_card(string $title, array $rows): void {
        echo '<div class="card" style="max-width:none"><h3>' . esc_html($title) . '</h3>';
        if (empty($rows)) {
            echo '<p class="description">No attribution data captured yet.</p></div>';
            return;
        }
        echo '<table class="widefat striped"><tbody>';
        foreach (array_slice($rows, 0, 8, true) as $label => $count) {
            echo '<tr><td>' . esc_html((string)$label) . '</td><td style="text-align:right">' . esc_html((string)$count) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function menu_slug_exists(string $slug): bool {
        global $menu;
        if (!is_array($menu)) {
            return false;
        }
        foreach ($menu as $item) {
            if (!empty($item[2]) && $item[2] === $slug) {
                return true;
            }
        }
        return false;
    }

    private function get_brand_taxonomy_options(): array {
        $options = [
            '' => 'Select taxonomy',
        ];
        $taxonomies = [];
        if (function_exists('get_object_taxonomies')) {
            $product_taxes = get_object_taxonomies('product', 'objects');
            if (is_array($product_taxes)) {
                foreach ($product_taxes as $tax) {
                    if ($tax && !empty($tax->name)) {
                        $taxonomies[$tax->name] = $tax;
                    }
                }
            }
            $variation_taxes = get_object_taxonomies('product_variation', 'objects');
            if (is_array($variation_taxes)) {
                foreach ($variation_taxes as $tax) {
                    if ($tax && !empty($tax->name)) {
                        $taxonomies[$tax->name] = $tax;
                    }
                }
            }
        }
        foreach ($taxonomies as $name => $tax) {
            $label = isset($tax->label) && $tax->label ? $tax->label : $name;
            $options[$name] = $label . ' (' . $name . ')';
        }
        $current = trim((string)$this->get('brand_taxonomy', ''));
        if ($current !== '' && !array_key_exists($current, $options)) {
            $options[$current] = $current;
        }
        return $options;
    }

    private function get_brand_meta_key_options(): array {
        global $wpdb;
        $options = [
            '' => 'Select meta key',
        ];
        $cache = get_transient('pbggl_product_meta_key_options');
        if (is_array($cache)) {
            return array_merge($options, $cache);
        }
        $limit = 200;
        $table = esc_sql($wpdb->postmeta);
        $posts = esc_sql($wpdb->posts);
        $sql = $wpdb->prepare(
            "SELECT DISTINCT pm.meta_key
             FROM {$table} pm
             INNER JOIN {$posts} p ON p.ID = pm.post_id
             WHERE p.post_type IN ('product','product_variation')
             ORDER BY pm.meta_key ASC
             LIMIT %d",
            $limit
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- SQL is prepared above; table names use escaped WordPress core table properties.
        $keys = $wpdb->get_col($sql);
        if (is_array($keys)) {
            foreach ($keys as $key) {
                $key = (string)$key;
                if ($key === '') {
                    continue;
                }
                $options[$key] = $key;
            }
        }
        $current = trim((string)$this->get('brand_meta_key', ''));
        if ($current !== '' && !array_key_exists($current, $options)) {
            $options[$current] = $current;
        }
        set_transient('pbggl_product_meta_key_options', array_diff_key($options, ['' => true]), HOUR_IN_SECONDS);
        return $options;
    }

    private function get_category_slug_select_options(): array {
        $cache = get_transient('pbggl_category_slug_select_options');
        if (is_array($cache)) {
            return $cache;
        }
        $options = [
            [
                'value' => '',
                'label' => 'Select category',
            ],
        ];
        if (!function_exists('get_terms')) {
            return $options;
        }
        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        ]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return $options;
        }
        foreach ($terms as $term) {
            if (empty($term->slug)) {
                continue;
            }
            $label = $term->name ? $term->name . ' (' . $term->slug . ')' : $term->slug;
            $options[] = [
                'value' => (string)$term->slug,
                'label' => $label,
            ];
        }
        set_transient('pbggl_category_slug_select_options', $options, HOUR_IN_SECONDS);
        return $options;
    }
    public function field_text(array $args): void {
        $key = $args['key'];
        $settings = $this->get_all();
        $val = isset($settings[$key]) ? (string)$settings[$key] : '';
        $placeholder = isset($args['placeholder']) ? $args['placeholder'] : '';
        $help = isset($args['help']) ? $args['help'] : '';
        $requires_legal_basis = !empty($args['requires_legal_basis']);
        $disabled = ($requires_legal_basis && !$this->has_legal_basis()) ? 'disabled="disabled"' : '';

        printf(
            '<input type="text" class="regular-text" name="%s[%s]" value="%s" placeholder="%s" %s />',
            esc_attr(self::OPTION),
            esc_attr($key),
            esc_attr($val),
            esc_attr($placeholder),
            wp_kses_data($disabled)
        );

        $this->maybe_render_legal_basis_note($requires_legal_basis);
        if ($help) {
            echo '<p class="description">' . esc_html($help) . '</p>';
        }
    }

    public function field_password(array $args): void {
        $key = $args['key'];
        $settings = $this->get_all();
        $has_value = isset($settings[$key]) && (string)$settings[$key] !== '';
        $placeholder = isset($args['placeholder']) ? $args['placeholder'] : ($has_value ? 'Stored; leave blank to keep unchanged' : '');
        $help = isset($args['help']) ? $args['help'] : '';
        $requires_legal_basis = !empty($args['requires_legal_basis']);
        $disabled = ($requires_legal_basis && !$this->has_legal_basis()) ? 'disabled="disabled"' : '';

        printf(
            '<input type="password" class="regular-text" name="%s[%s]" value="%s" placeholder="%s" autocomplete="new-password" %s />',
            esc_attr(self::OPTION),
            esc_attr($key),
            '',
            esc_attr($placeholder),
            wp_kses_data($disabled)
        );

        if ($has_value && $key === 'ga4_api_secret') {
            printf(
                '<label style="display:block;margin-top:6px"><input type="checkbox" name="%s[ga4_api_secret_clear]" value="1" %s /> %s</label>',
                esc_attr(self::OPTION),
                wp_kses_data($disabled),
                esc_html__('Clear the stored secret', 'ggl-suite')
            );
        }

        $this->maybe_render_legal_basis_note($requires_legal_basis);
        if ($help) {
            echo '<p class="description">' . esc_html($help) . '</p>';
        }
    }

    public function field_event_logic_builder(array $args): void {
        $key = $args['key'];
        $settings = $this->get_all();
        $val = isset($settings[$key]) ? (string)$settings[$key] : '';
        $help = isset($args['help']) ? $args['help'] : '';
        $requires_legal_basis = !empty($args['requires_legal_basis']);
        $disabled = ($requires_legal_basis && !$this->has_legal_basis()) ? 'disabled="disabled"' : '';

        if ($help) {
            echo '<p class="description">' . esc_html($help) . '</p>';
        }
        echo '<div class="pbggl-rule-builder">';
        echo '<div class="pbggl-rule-builder__rows" id="pbggl-rule-rows"></div>';
        echo '<p><button type="button" class="button" id="pbggl-add-rule" ' . wp_kses_data($disabled) . '>Add rule</button></p>';
        echo '</div>';

        printf(
            '<textarea class="large-text code" rows="6" name="%s[%s]" id="pbggl-event-logic-json" %s>%s</textarea>',
            esc_attr(self::OPTION),
            esc_attr($key),
            wp_kses_data($disabled),
            esc_textarea($val)
        );

        $this->maybe_render_legal_basis_note($requires_legal_basis);
    }

    public function field_checkbox(array $args): void {
        $key = $args['key'];
        $settings = $this->get_all();
        $val = !empty($settings[$key]) ? 1 : 0;
        $label = isset($args['label']) ? $args['label'] : '';
        $requires_legal_basis = !empty($args['requires_legal_basis']);
        $disabled = ($requires_legal_basis && !$this->has_legal_basis()) ? 'disabled="disabled"' : '';

        printf(
            '<input type="hidden" name="%s[%s]" value="0" %s /><label><input type="checkbox" name="%s[%s]" value="1" %s %s /> %s</label>',
            esc_attr(self::OPTION),
            esc_attr($key),
            wp_kses_data($disabled),
            esc_attr(self::OPTION),
            esc_attr($key),
            checked(1, $val, false),
            wp_kses_data($disabled),
            esc_html($label)
        );

        $this->maybe_render_legal_basis_note($requires_legal_basis);
    }

    public function field_textarea(array $args): void {
        $key = $args['key'];
        $settings = $this->get_all();
        $val = isset($settings[$key]) ? (string)$settings[$key] : '';
        $help = isset($args['help']) ? $args['help'] : '';
        $requires_legal_basis = !empty($args['requires_legal_basis']);
        $disabled = ($requires_legal_basis && !$this->has_legal_basis()) ? 'disabled="disabled"' : '';

        printf(
            '<textarea class="large-text code" rows="6" name="%s[%s]" %s>%s</textarea>',
            esc_attr(self::OPTION),
            esc_attr($key),
            wp_kses_data($disabled),
            esc_textarea($val)
        );
        $this->maybe_render_legal_basis_note($requires_legal_basis);
        if ($help) {
            echo '<p class="description">' . wp_kses_post($help) . '</p>';
        }
    }

    public function field_select(array $args): void {
        $key = $args['key'];
        $settings = $this->get_all();
        $val = isset($settings[$key]) ? (string)$settings[$key] : '';
        $options = isset($args['options']) && is_array($args['options']) ? $args['options'] : [];
        $help = isset($args['help']) ? $args['help'] : '';
        $requires_legal_basis = !empty($args['requires_legal_basis']);
        $disabled = ($requires_legal_basis && !$this->has_legal_basis()) ? 'disabled="disabled"' : '';

        printf('<select name="%s[%s]" %s>', esc_attr(self::OPTION), esc_attr($key), wp_kses_data($disabled));
        foreach ($options as $k => $label) {
            printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($val, (string)$k, false), esc_html($label));
        }
        echo '</select>';
        $this->maybe_render_legal_basis_note($requires_legal_basis);
        if ($help) {
            echo '<p class="description">' . esc_html($help) . '</p>';
        }
    }

    private function maybe_render_legal_basis_note(bool $requires_legal_basis): void {
        if (!$requires_legal_basis || $this->has_legal_basis()) {
            return;
        }
        echo '<p class="description"><strong>Consent required.</strong> Confirm your legal basis above to enable this feature.</p>';
    }

    public function field_number(array $args): void {
        $key = $args['key'];
        $settings = $this->get_all();
        $val = isset($settings[$key]) ? (string)$settings[$key] : '';
        $min = isset($args['min']) ? (int)$args['min'] : 0;
        $max = isset($args['max']) ? (int)$args['max'] : 0;
        $help = isset($args['help']) ? $args['help'] : '';
        $requires_legal_basis = !empty($args['requires_legal_basis']);
        $disabled = ($requires_legal_basis && !$this->has_legal_basis()) ? 'disabled="disabled"' : '';

        printf(
            '<input type="number" name="%s[%s]" value="%s" min="%d" %s %s />',
            esc_attr(self::OPTION),
            esc_attr($key),
            esc_attr($val),
            absint($min),
            $max ? 'max="' . esc_attr((string)$max) . '"' : '',
            wp_kses_data($disabled)
        );
        $this->maybe_render_legal_basis_note($requires_legal_basis);
        if ($help) {
            echo '<p class="description">' . esc_html($help) . '</p>';
        }
    }

    public function field_refresh_now(array $args): void {
        $disabled = '';
        $nonce = wp_create_nonce('pbggl_refresh_now');
        $url = add_query_arg([
            'action' => 'pbggl_refresh_now',
            'pbggl_refresh_nonce' => $nonce,
        ], admin_url('admin-post.php'));
        printf('<a class="button" href="%s" %s>Refresh cached gtm.js now</a>', esc_url($url), wp_kses_data($disabled));
        echo '<p class="description">Use this to refresh the cached loader immediately.</p>';
    }
}
