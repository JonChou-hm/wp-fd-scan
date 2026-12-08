<?php
namespace PBGGL;

defined('ABSPATH') || exit;

require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-entitlements.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-database.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-server-event-queue.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-observations.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-health-checker.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-catalog-health.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-setup-assistant.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-trial-manager.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-cost-source.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-settings.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-logger.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-tracking.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-woocommerce.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-container-template.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-rest.php';
require_once PBGGL_PLUGIN_DIR . 'includes/pluginbros-support-sdk/class-pluginbros-support-crypto.php';
require_once PBGGL_PLUGIN_DIR . 'includes/pluginbros-support-sdk/class-pluginbros-support-store.php';
require_once PBGGL_PLUGIN_DIR . 'includes/pluginbros-support-sdk/class-pluginbros-support-client.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-support-diagnostics.php';
require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-support.php';

$pbggl_premium_files = glob(PBGGL_PLUGIN_DIR . 'includes/*' . '__premium' . '_only.php');
if (is_array($pbggl_premium_files)) {
    sort($pbggl_premium_files);
    foreach ($pbggl_premium_files as $pbggl_premium_file) {
        $pbggl_premium_component = basename($pbggl_premium_file);
        if (
            ($pbggl_premium_component === 'class-pbggl-feed__premium_only.php' && !Entitlements::can('feed.multiple'))
            || ($pbggl_premium_component === 'class-pbggl-audience__premium_only.php' && !Entitlements::can('audience.multiple'))
            || ($pbggl_premium_component === 'class-pbggl-local-scripts__premium_only.php' && !Entitlements::can('track.local_gtm_cache'))
        ) {
            continue;
        }
        require_once $pbggl_premium_file;
    }
}

if (!class_exists(__NAMESPACE__ . '\\Local_Scripts')) {
    require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-local-scripts.php';
}
if (!class_exists(__NAMESPACE__ . '\\Audience_Engine')) {
    require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-audience.php';
}
if (!class_exists(__NAMESPACE__ . '\\Feed_Engine')) {
    require_once PBGGL_PLUGIN_DIR . 'includes/class-pbggl-feed.php';
}

final class Plugin {
    private static $instance = null;

    /** @var Settings */
    public $settings;

    /** @var Tracking */
    public $tracking;

    /** @var Woocommerce */
    public $woocommerce;

    /** @var Rest */
    public $rest;

    /** @var Local_Scripts */
    public $local_scripts;

    /** @var Audience_Engine */
    public $audience;

    /** @var Feed_Engine */
    public $feed;

    /** @var Logger */
    public $logger;

    /** @var Support */
    public $support;

    /** @var Database */
    public $database;

    /** @var Server_Event_Queue */
    public $server_events;

    /** @var Observations */
    public $observations;

    /** @var Health_Checker */
    public $health;

    /** @var Catalog_Health */
    public $catalog_health;

    /** @var Setup_Assistant */
    public $setup_assistant;

    /** @var Trial_Manager */
    public $trial;

    /** @var Cost_Source */
    public $cost_source;

    public static function instance(): Plugin {
        if (null === self::$instance) {
            self::$instance = new self();
            self::$instance->boot();
        }
        return self::$instance;
    }

    private function __construct() {}

    private function boot(): void {
        $this->database    = new Database();
        $this->database->maybe_upgrade();
        $this->server_events = new Server_Event_Queue($this->database);
        $this->settings    = new Settings();
        $this->settings->maybe_migrate_options();
        $this->observations = new Observations($this->database);
        $this->health      = new Health_Checker($this->settings, $this->observations);
        $this->catalog_health = new Catalog_Health($this->settings, $this->database);
        $this->setup_assistant = new Setup_Assistant($this->settings, $this->health);
        $this->trial       = new Trial_Manager();
        $this->cost_source = new Cost_Source($this->settings);
        $this->logger      = new Logger($this->settings);
        $this->local_scripts = new Local_Scripts($this->settings);
        $this->tracking    = new Tracking($this->settings);
        $this->woocommerce = new Woocommerce($this->settings, $this->logger, $this->observations);
        $this->rest        = new Rest($this->settings);
        $this->audience    = new Audience_Engine($this->settings);
        $this->feed        = new Feed_Engine($this->settings);
        $this->support     = new Support($this->settings);
        $this->support->register_hooks();
        $this->health->register_hooks();
        $this->catalog_health->register_hooks();
        $this->setup_assistant->register_hooks();
        $this->trial->register_hooks();

        add_action('init', [$this, 'init']);
        add_action('init', [$this->tracking, 'register_shortcodes']);
        add_action('init', [$this->local_scripts, 'register_rewrite']);
        add_action('init', [$this->audience, 'register_rewrite']);
        add_action('init', [$this->feed, 'register_rewrite']);
        add_action('init', [$this, 'maybe_flush_rewrite_rules'], 99);
        add_action('template_redirect', [$this->local_scripts, 'maybe_serve_local_script']);
        add_action('template_redirect', [$this->audience, 'maybe_serve_audience_file']);
        add_action('template_redirect', [$this->feed, 'maybe_serve_feed']);
        add_action('pbggl_refresh_scripts', [$this->local_scripts, 'cron_refresh']);
        add_action('pbggl_health_check', [$this->woocommerce, 'cron_health_check']);
        add_action('pbggl_health_check', [$this->health, 'run_scheduled'], 20);
        add_action('pbggl_audience_cron', [$this->audience, 'cron']);
        add_action('pbggl_feed_cron', [$this->feed, 'cron']);
        add_action('pbggl_purge_logs', [$this->logger, 'purge_old']);
        add_action('pbggl_purge_logs', [$this, 'purge_operational_data'], 20);
        add_filter('cron_schedules', [$this->local_scripts, 'register_cron_schedule']);
        add_action('admin_menu', [$this->settings, 'register_menu']);
        add_action('admin_init', [$this->settings, 'register_settings']);
        add_action('admin_init', [$this, 'maybe_install_logger']);
        add_action('admin_notices', [$this, 'maybe_show_woocommerce_notice']);
        add_action('admin_enqueue_scripts', [$this->settings, 'enqueue_admin_assets']);
        add_action('admin_post_pbggl_export_logs', [$this->settings, 'handle_export_logs']);
        add_action('admin_post_pbggl_clear_logs', [$this->settings, 'handle_clear_logs']);
        add_action('admin_post_pbggl_purge_logs', [$this->settings, 'handle_purge_logs']);
        add_action('admin_post_pbggl_export_settings', [$this->settings, 'handle_export_settings']);
        add_action('admin_post_pbggl_test_server_container', [$this->settings, 'handle_test_server_container']);
        add_action('admin_post_pbggl_export_gtm_container', [$this->settings, 'handle_export_gtm_container']);
        add_action('admin_post_pbggl_dismiss_upgrade_notice', [$this->settings, 'handle_dismiss_upgrade_notice']);
        add_action('wp_ajax_pbggl_conflict_report', [$this->settings, 'handle_conflict_report']);
        add_action('wp_ajax_pbggl_browser_observation', [$this->tracking, 'handle_browser_observation']);

        // Frontend: GTM + helpers.
        add_action('wp_enqueue_scripts', [$this->tracking, 'enqueue_frontend_assets']);
        add_action('wp_head', [$this->tracking, 'render_head_snippets'], 1);
        add_action('wp_body_open', [$this->tracking, 'render_body_snippets'], 1);
        add_action('wp_footer', [$this->tracking, 'render_page_context'], 5);
        add_action('user_register', [$this->tracking, 'mark_user_registered'], 10, 1);
        add_action('wp_login', [$this->tracking, 'mark_user_login'], 10, 2);

        // WooCommerce events/dataLayer.
        add_action('wp_enqueue_scripts', [$this->woocommerce, 'enqueue_assets']);
        add_action('wp_footer', [$this->woocommerce, 'render_page_events'], 20);
        add_filter('woocommerce_cart_item_remove_link', [$this->woocommerce, 'filter_cart_remove_link'], 10, 2);

        // REST.
        add_action('rest_api_init', [$this->rest, 'register_routes']);

        do_action('pbggl_plugin_booted', $this);
    }

    public function maybe_install_logger(): void {
        if (!$this->settings->is_plugin_admin_request()) {
            return;
        }

        $this->logger->maybe_install();
    }

    public function purge_operational_data(): void {
        $days = max(90, (int)Plan_Limits::get('log_retention_days', 90));
        $this->database->purge_operational_data($days, 90, 30);
        $this->server_events->purge(30);
    }

    public function init(): void {
        // WordPress.org loads plugin translations from translate.wordpress.org.
    }

    public function maybe_flush_rewrite_rules(): void {
        $version = '3';
        if ((string)get_option('pbggl_rewrite_version', '') === $version) {
            return;
        }

        flush_rewrite_rules(false);
        update_option('pbggl_rewrite_version', $version, false);
    }

    public function maybe_show_woocommerce_notice(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (class_exists('WooCommerce') && function_exists('WC')) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html__('GGL Suite is active. WooCommerce is not active, so ecommerce tracking, attribution, and order reports are unavailable until WooCommerce is installed and activated.', 'ggl-suite') . '</p></div>';
    }
}
