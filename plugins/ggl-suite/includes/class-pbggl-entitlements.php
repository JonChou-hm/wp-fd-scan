<?php
namespace PBGGL;

defined('ABSPATH') || exit;

/**
 * Canonical product entitlement registry.
 *
 * UI, jobs and request handlers must all use this service. Feature classes may
 * still live in Freemius premium-only files, but they do not inspect licences.
 */
final class Entitlements {
    private const TIERS = ['free' => 0, 'pro' => 1, 'agency' => 2];

    private static $capabilities = [
        // Free product.
        'track.ga4_ecommerce' => 'free',
        'track.select_item' => 'free',
        'track.refunds' => 'free',
        'track.checkout_diagnostics' => 'free',
        'track.ads_purchase' => 'free',
        'track.ads_remarketing' => 'free',
        'track.ads_enhanced_conversions_browser' => 'free',
        'track.consent_mode' => 'free',
        'track.consent_integrations' => 'free',
        'track.attribution' => 'free',
        'verify.health' => 'free',
        'verify.duplicates' => 'free',
        'verify.conversion_coverage' => 'free',
        'setup.migration' => 'free',
        'setup.gtm_assistant' => 'free',
        'feed.basic' => 'free',
        'catalog.basic' => 'free',
        'audience.basic_customer_match' => 'free',
        'support.standard' => 'free',

        // Pro product.
        'track.server_delivery' => 'pro',
        'track.measurement_protocol' => 'pro',
        'track.purchase_protection' => 'pro',
        'track.server_enhanced_conversions' => 'pro',
        'track.reconciliation' => 'pro',
        'feed.multiple' => 'pro',
        'feed.advanced_rules' => 'pro',
        'feed.multicountry' => 'pro',
        'feed.sftp' => 'pro',
        'catalog.advanced' => 'pro',
        'audience.multiple' => 'pro',
        'audience.advanced_segments' => 'pro',
        'audience.profit_segments' => 'pro',
        'optimise.cost_profit' => 'pro',
        'optimise.poas' => 'pro',
        'verify.alerts' => 'pro',
        'reporting.advanced' => 'pro',
        'support.priority' => 'pro',
        'track.local_gtm_cache' => 'pro',
        'settings.import' => 'pro',

        // Agency product.
        'agency.multisite' => 'agency',
        'agency.site_limits' => 'agency',
        'agency.client_safe' => 'agency',
        'agency.white_label' => 'agency',
        'agency.templates' => 'agency',
        'agency.config_portability' => 'agency',
        'agency.hide_commercial_ctas' => 'agency',
    ];

    private static $legacy_aliases = [
        'core_tracking' => 'track.ga4_ecommerce',
        'ga4_ecommerce_events' => 'track.ga4_ecommerce',
        'browser_purchase_deduplication' => 'track.ga4_ecommerce',
        'basic_google_ads_purchase' => 'track.ads_purchase',
        'basic_consent_mode' => 'track.consent_mode',
        'advanced_consent_integrations' => 'track.consent_integrations',
        'basic_attribution_capture' => 'track.attribution',
        'basic_debug_inspector' => 'verify.health',
        'basic_gtm_template' => 'setup.gtm_assistant',
        'limited_product_feed' => 'feed.basic',
        'limited_audience_export' => 'audience.basic_customer_match',
        'basic_health_monitor' => 'verify.health',
        'basic_payload_validation' => 'verify.health',
        'basic_attribution_dashboard' => 'track.attribution',
        'settings_export' => 'agency.config_portability',
        'server_side_setup_test' => 'setup.gtm_assistant',
        'video_tracking' => 'track.ga4_ecommerce',
        'unlimited_product_feeds' => 'feed.multiple',
        'advanced_feed_mapping' => 'feed.advanced_rules',
        'feed_custom_fields' => 'feed.advanced_rules',
        'feed_scheduling' => 'feed.multiple',
        'sftp_upload' => 'feed.sftp',
        'feed_config_import_export' => 'agency.config_portability',
        'unlimited_audiences' => 'audience.multiple',
        'audience_segments' => 'audience.advanced_segments',
        'audience_scheduling' => 'audience.multiple',
        'profit_aware_audiences' => 'audience.profit_segments',
        'enhanced_conversions' => 'track.ads_enhanced_conversions_browser',
        'full_server_side_tracking' => 'track.server_delivery',
        'measurement_protocol' => 'track.measurement_protocol',
        'retry_queue' => 'track.purchase_protection',
        'health_alerts' => 'verify.alerts',
        'full_event_logging' => 'reporting.advanced',
        'csv_exports' => 'reporting.advanced',
        'full_payload_validation' => 'reporting.advanced',
        'full_attribution_dashboard' => 'reporting.advanced',
        'profit_conversion_values' => 'optimise.cost_profit',
        'product_cogs' => 'optimise.cost_profit',
        'category_margin_rules' => 'optimise.cost_profit',
        'settings_import' => 'settings.import',
        'full_gtm_recipe_library' => 'feed.advanced_rules',
        'local_gtm_caching' => 'track.local_gtm_cache',
        'cookie_extender' => 'track.attribution',
        'brand_custom_field_mapping' => 'feed.basic',
        'multiple_google_ads_conversions' => 'track.server_delivery',
        'multisite_client_mode' => 'agency.multisite',
        'white_label' => 'agency.white_label',
        'client_safe_reports' => 'agency.client_safe',
        'hide_pluginbros_branding' => 'agency.white_label',
        'priority_support' => 'support.priority',
        'agency_templates' => 'agency.templates',
        'hide_commercial_ctas' => 'agency.hide_commercial_ctas',
        '__pro_feature' => 'track.server_delivery',
        '__agency_feature' => 'agency.multisite',
    ];

    public static function plan(): string {
        if (defined('PBGGL_FORCE_FREE') && PBGGL_FORCE_FREE) {
            return 'free';
        }
        if (defined('PBGGL_FORCE_AGENCY') && PBGGL_FORCE_AGENCY) {
            return 'agency';
        }
        if (defined('PBGGL_FORCE_PRO') && PBGGL_FORCE_PRO) {
            return 'pro';
        }

        $fs = self::freemius();
        if (!$fs) {
            return 'free';
        }

        // A trial is always Pro, even when Freemius reports the trial's target plan.
        if (method_exists($fs, 'is_trial') && $fs->is_trial()) {
            return 'pro';
        }

        if (method_exists($fs, 'is_plan')) {
            if ($fs->is_plan('agency', true) || $fs->is_plan('business', true)) {
                return 'agency';
            }
            if (
                $fs->is_plan('pro', true)
                || $fs->is_plan('professional', true)
                || $fs->is_plan('premium', true)
            ) {
                return 'pro';
            }
        }

        $premium_method = 'can_use_premium_code' . '__premium' . '_only';
        if (method_exists($fs, $premium_method) && $fs->{$premium_method}()) {
            return 'pro';
        }
        if (method_exists($fs, 'can_use_premium_code') && $fs->can_use_premium_code()) {
            return 'pro';
        }

        return 'free';
    }

    public static function can(string $capability): bool {
        $capability = self::$legacy_aliases[$capability] ?? $capability;
        $required = self::$capabilities[$capability] ?? 'pro';
        return self::TIERS[self::plan()] >= self::TIERS[$required];
    }

    public static function has_free_access(string $capability = ''): bool {
        return $capability === '' ? true : self::can($capability);
    }

    public static function has_pro_access(): bool {
        return in_array(self::plan(), ['pro', 'agency'], true);
    }

    public static function has_agency_access(): bool {
        return self::plan() === 'agency';
    }

    public static function has_active_paid_license(): bool {
        if (self::is_trial()) {
            return false;
        }
        $fs = self::freemius();
        if ($fs && method_exists($fs, 'is_paying')) {
            return (bool)$fs->is_paying();
        }
        return self::has_pro_access();
    }

    public static function has_expired_trial(): bool {
        return !self::is_trial() && self::has_used_trial() && self::plan() === 'free';
    }

    public static function required_tier(string $capability): string {
        $capability = self::$legacy_aliases[$capability] ?? $capability;
        return self::$capabilities[$capability] ?? 'pro';
    }

    public static function registry(): array {
        return self::$capabilities;
    }

    public static function is_trial(): bool {
        $fs = self::freemius();
        return $fs && method_exists($fs, 'is_trial') && (bool)$fs->is_trial();
    }

    public static function trial_days_remaining(): int {
        if (!self::is_trial()) {
            return 0;
        }
        $ends = self::trial_ends_at();
        return $ends > 0 ? max(0, (int)ceil(($ends - time()) / DAY_IN_SECONDS)) : 0;
    }

    public static function trial_ends_at(): int {
        $fs = self::freemius();
        if (!$fs || !method_exists($fs, 'get_site')) {
            return 0;
        }
        $site = $fs->get_site();
        $ends = is_object($site) && !empty($site->trial_ends) ? strtotime((string)$site->trial_ends) : false;
        return $ends ? (int)$ends : 0;
    }

    public static function trial_url(): string {
        $fs = self::freemius();
        if ($fs && method_exists($fs, 'get_trial_url')) {
            $url = $fs->get_trial_url();
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }
        return pbggl_pricing_url();
    }

    public static function has_used_trial(): bool {
        $fs = self::freemius();
        return $fs && method_exists($fs, 'is_trial_utilized') && (bool)$fs->is_trial_utilized();
    }

    public static function licensed_site_quota(): int {
        $fs = self::freemius();
        if (!$fs || !method_exists($fs, 'get_site')) {
            return 0;
        }
        $site = $fs->get_site();
        if (is_object($site) && isset($site->license) && is_object($site->license) && isset($site->license->quota)) {
            return max(0, (int)$site->license->quota);
        }
        return 0;
    }

    private static function freemius() {
        if (!function_exists('pbggl_fs')) {
            return null;
        }
        $fs = pbggl_fs();
        return is_object($fs) ? $fs : null;
    }
}

final class Plan_Limits {
    private static $limits = [
        'free' => [
            'product_feed_max_feeds' => 1,
            'product_feed_max_products' => 0,
            'feed_refresh' => 'daily',
            'audience_max_segments' => 1,
            'audience_max_customers' => 0,
            'audience_generation' => 'daily',
            'custom_event_rules_max' => 1,
            'event_history_max' => 25,
            'local_event_log_max' => 50,
            'attribution_dashboard_order_limit' => 50,
            'server_side_tracking' => 'setup_test_only',
            'gtm_template' => 'complete_free_template',
            'log_retention_days' => 7,
        ],
        'pro' => [
            'product_feed_max_feeds' => 0,
            'product_feed_max_products' => 0,
            'feed_refresh' => 'scheduled',
            'audience_max_segments' => 0,
            'audience_max_customers' => 0,
            'audience_generation' => 'scheduled',
            'log_retention_days' => 90,
        ],
        'agency' => [
            'product_feed_max_feeds' => 0,
            'product_feed_max_products' => 0,
            'feed_refresh' => 'scheduled',
            'audience_max_segments' => 0,
            'audience_max_customers' => 0,
            'audience_generation' => 'scheduled',
            'log_retention_days' => 365,
        ],
    ];

    public static function get(string $key, $default = null) {
        $plan = Entitlements::plan();
        return self::$limits[$plan][$key] ?? self::$limits['free'][$key] ?? $default;
    }

    public static function free(string $key, $default = null) {
        return self::$limits['free'][$key] ?? $default;
    }
}

/**
 * Backward-compatible facade for existing premium modules.
 */
final class Capabilities {
    public const FREE_PRODUCT_FEED_MAX_FEEDS = 1;
    public const FREE_PRODUCT_FEED_MAX_PRODUCTS = 0;
    public const FREE_AUDIENCE_MAX_SEGMENTS = 1;
    public const FREE_AUDIENCE_MAX_CUSTOMERS = 0;
    public const FREE_CUSTOM_EVENT_RULES_MAX = 1;
    public const FREE_EVENT_HISTORY_MAX = 25;
    public const FREE_LOCAL_EVENT_LOG_MAX = 50;
    public const FREE_ATTRIBUTION_DASHBOARD_ORDER_LIMIT = 50;
    public const FREE_FEED_REFRESH = 'daily';
    public const FREE_AUDIENCE_GENERATION = 'daily';
    public const FREE_SERVER_SIDE_TRACKING = 'setup_test_only';
    public const FREE_GTM_TEMPLATE = 'complete_free_template';
    public const FREE_LOG_RETENTION_DAYS = 7;

    public static function can_use(string $capability): bool {
        return Entitlements::can($capability);
    }

    public static function can(string $capability): bool {
        return Entitlements::can($capability);
    }

    public static function required_tier(string $capability): string {
        return Entitlements::required_tier($capability);
    }

    public static function free_limit(string $key) {
        return Plan_Limits::free($key);
    }
}

if (!function_exists('pbggl_get_plan')) {
    function pbggl_get_plan(): string { return Entitlements::plan(); }
}
if (!function_exists('pbggl_is_free')) {
    function pbggl_is_free(): bool { return 'free' === Entitlements::plan(); }
}
if (!function_exists('pbggl_is_pro')) {
    function pbggl_is_pro(): bool { return in_array(Entitlements::plan(), ['pro', 'agency'], true); }
}
if (!function_exists('pbggl_is_agency')) {
    function pbggl_is_agency(): bool { return 'agency' === Entitlements::plan(); }
}
if (!function_exists('pbggl_can_use')) {
    function pbggl_can_use(string $capability): bool { return Entitlements::can($capability); }
}
if (!function_exists('pbggl_can')) {
    function pbggl_can(string $capability): bool { return Entitlements::can($capability); }
}
if (!function_exists('pbggl_required_tier')) {
    function pbggl_required_tier(string $capability): string { return Entitlements::required_tier($capability); }
}
if (!function_exists('pbggl_get_free_limit')) {
    function pbggl_get_free_limit(string $key) { return Plan_Limits::free($key); }
}
if (!function_exists('pbggl_free_limit')) {
    function pbggl_free_limit(string $key) { return Plan_Limits::free($key); }
}
if (!function_exists('pbggl_plan')) {
    function pbggl_plan(): string { return Entitlements::plan(); }
}
if (!function_exists('pbggl_has_pro')) {
    function pbggl_has_pro(): bool { return pbggl_is_pro(); }
}
if (!function_exists('pbggl_pricing_url')) {
    function pbggl_pricing_url(): string {
        if (function_exists('pbggl_fs')) {
            $fs = pbggl_fs();
            if (is_object($fs)) {
                foreach (['checkout_url', 'get_upgrade_url'] as $method) {
                    if (method_exists($fs, $method)) {
                        $url = $fs->{$method}();
                        if (is_string($url) && $url !== '') {
                            return $url;
                        }
                    }
                }
            }
        }
        return 'https://www.pluginbros.com/ggl-suite/';
    }
}
