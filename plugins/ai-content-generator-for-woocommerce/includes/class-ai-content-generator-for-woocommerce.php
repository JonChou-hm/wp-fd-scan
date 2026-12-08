<?php
/**
 * The core plugin class.
 *
 * Orchestrates loading of all dependencies, admin hooks, public hooks,
 * chatbot modules, and the WP Abilities / MCP integration.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AI_Content_Generator_For_WooCommerce {

    /** @var AI_Content_Generator_For_WooCommerce_Loader */
    protected $loader;

    public function __construct() {
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->define_abilities_hooks();
    }

    /**
     * Dependencies
     * @return void
     */
    private function load_dependencies() {
        // Core utilities.
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce-loader.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce-i18n.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce-helper.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce-abilities.php';

        // Admin & public.
        require_once WTOFE_AI_PLUGIN_DIR . 'admin/class-ai-content-generator-for-woocommerce-admin.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'public/class-ai-content-generator-for-woocommerce-public.php';

        // ── Chatbot core ──────────────────────────────────────────────────────
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/chatbot/class-ai-content-generator-chatbot-db.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/chatbot/class-ai-content-generator-chatbot-api.php';

        // ── Chatbot modules ───────────────────────────────────────────────────
        // Import module — registers its own wp_ajax_ hook via ::register().
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/chatbot/modules/import/class-chatbot-module-import.php';
        WTOFE_Chatbot_Module_Import::register();

        // BOGO module — loaded unconditionally; guards itself with is_active().
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/chatbot/modules/bogo/class-chatbot-module-bogo.php';

        // Print module — loaded unconditionally; guards itself with is_active().
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/chatbot/modules/print/class-chatbot-module-print.php';

        // ── Chatbot UI ────────────────────────────────────────────────────────
        require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/chatbot/class-chatbot-admin.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'public/modules/chatbot/class-chatbot-public.php';

        // ── Review Summary module ─────────────────────────────────────────────
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/review-summary/class-review-summary-generator.php';
        WTOFE_Review_Summary_Generator::register_hooks();

        require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/review-summary/class-review-summary-admin.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'public/modules/review-summary/class-review-summary-public.php';

        // ── AI SEO Meta module ─────────────────────────────────────────────────
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/seo-meta/interface-seo-meta-provider.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/seo-meta/class-seo-meta-provider-registry.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/seo-meta/class-seo-meta-generator.php';

        require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/seo-meta/class-seo-meta-admin.php';
        require_once WTOFE_AI_PLUGIN_DIR . 'public/modules/seo-meta/class-seo-meta-public.php';

        // ── AI Bulk Actions module ────────────────────────────────────────────
        // Jobs run from WP-Cron / Action Scheduler, so the runner registers
        // its hook on every request, not just in admin.
        require_once WTOFE_AI_PLUGIN_DIR . 'includes/bulk-actions/class-bulk-actions-runner.php';
        WTOFE_Bulk_Actions_Runner::register_hooks();

        require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/bulk-actions/class-bulk-actions-admin.php';

        // ── Setup wizard ──────────────────────────────────────────────────────
        require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/setup-wizard/class-setup-wizard.php';

        // ── Settings screen (React app) ───────────────────────────────────────
        require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/settings-app/class-settings-app.php';

        $this->loader = new AI_Content_Generator_For_WooCommerce_Loader();
    }

    /**
     * Admin hooks
     * @return void
     */
    private function define_admin_hooks() {
        $plugin_admin = new AI_Content_Generator_For_WooCommerce_Admin();

        $this->loader->add_action( 'admin_menu',            $plugin_admin, 'add_admin_menu' );
        $this->loader->add_action( 'admin_init',            $plugin_admin, 'maybe_redirect_after_activation' );
        $this->loader->add_action( 'admin_init',            $plugin_admin, 'register_settings' );
        $this->loader->add_action( 'add_meta_boxes',        $plugin_admin, 'add_meta_boxes' );
        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
        $this->loader->add_action( 'admin_footer',          $plugin_admin, 'add_description_generator_button' );
        $this->loader->add_action( 'admin_notices',         $plugin_admin, 'maybe_render_connector_notice' );
        $this->loader->add_action( 'admin_notices',         $plugin_admin, 'maybe_render_plugin_link_on_connectors_page' );

        $ajax_actions = array(
            'generate_product_image',
            'attach_generated_image',
            'generate_product_description',
            'generate_product_short_description',
            'generate_product_title',
            'get_product_gallery',
            'generate_product_brands',
            'generate_product_tags',
            'create_product_brand_term',
            'create_product_tag_term',
            'apply_product_brands',
            'apply_product_tags',
        );

        foreach ( $ajax_actions as $action ) {
            $this->loader->add_action( 'wp_ajax_' . $action, $plugin_admin, 'ajax_' . $action );
        }

        $this->loader->add_action( 'wp_ajax_wtofe_mark_ai_generated',   $plugin_admin, 'ajax_mark_ai_generated' );
        $this->loader->add_action( 'wp_ajax_wtofe_unmark_ai_generated', $plugin_admin, 'ajax_unmark_ai_generated' );
        $this->loader->add_action( 'wp_ajax_wtofe_remove_api_key',      $plugin_admin, 'ajax_remove_api_key' );
        $this->loader->add_action( 'wp_ajax_wtofe_validate_api_key',    $plugin_admin, 'ajax_validate_api_key' );
        $this->loader->add_action( 'wp_ajax_wtofe_save_api_key',        $plugin_admin, 'ajax_save_api_key' );
        $this->loader->add_action( 'wp_ajax_wtofe_list_connection_tests', $plugin_admin, 'ajax_list_connection_tests' );
        $this->loader->add_action( 'wp_ajax_wtofe_run_connection_test',   $plugin_admin, 'ajax_run_connection_test' );

        // Review Summary admin module (self-contained; registers its own hooks).
        WTOFE_Review_Summary_Admin::register_hooks();

        // AI SEO Meta admin module (self-contained; registers its own hooks).
        WTOFE_SEO_Meta_Admin::register_hooks();

        // AI Bulk Actions admin module (self-contained; registers its own hooks).
        WTOFE_Bulk_Actions_Admin::register_hooks();

        // Setup wizard (self-contained; registers its own hooks).
        WTOFE_Setup_Wizard::register_hooks();

        // Settings screen (self-contained; registers its own hooks).
        WTOFE_Settings_App::register_hooks();
    }

    /**
     * Public hooks
     * @return void
     */
    private function define_public_hooks() {
        $plugin_public = new AI_Content_Generator_For_WooCommerce_Public();
        $this->loader->add_filter( 'woocommerce_short_description',             $plugin_public, 'maybe_append_ai_badge', 20 );
        $this->loader->add_filter( 'the_content',                               $plugin_public, 'maybe_append_ai_badge_to_description', 20 );
        $this->loader->add_action( 'wp_enqueue_scripts',                        $plugin_public, 'enqueue_styles' );

        // Chatbot public module.
        new AI_Content_Generator_Chatbot_Public();

        // Review Summary public module.
        WTOFE_Review_Summary_Public::register_hooks();

        // AI SEO Meta public module.
        WTOFE_SEO_Meta_Public::register_hooks();
    }


    /**
     * Abilities / chatbot / MCP hooks
     * @return void
     */
    private function define_abilities_hooks() {
        // Ensure chatbot DB table exists.
        add_action( 'admin_init', array( 'AI_Content_Generator_Chatbot_DB', 'maybe_create_table' ) );

        // Register chatbot REST routes.
        $chatbot_api = new AI_Content_Generator_Chatbot_API();
        add_action( 'rest_api_init', array( $chatbot_api, 'register_routes' ) );

        // Chatbot admin settings module.
        new AI_Content_Generator_Chatbot_Admin();

        // Admin bubble (chat on WC admin pages for shop managers / admins).
        require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/chatbot/class-chatbot-admin-bubble.php';
        new AI_Content_Generator_Chatbot_Admin_Bubble();

        // Daily cron: clean up old chat history.
        if ( ! wp_next_scheduled( 'wtofe_chatbot_cleanup_cron' ) ) {
            wp_schedule_event( time(), 'daily', 'wtofe_chatbot_cleanup_cron' );
        }
        add_action( 'wtofe_chatbot_cleanup_cron', array( $this, 'cleanup_old_chat_history' ) );

        // WP Abilities API (WP 6.9+).
        if ( ! class_exists( 'WP_Ability' ) ) {
            return;
        }
        $abilities = new AI_Content_Generator_For_WooCommerce_Abilities();
        $this->loader->add_action( 'wp_abilities_api_categories_init', $abilities, 'register_category_hook' );
        $this->loader->add_action( 'wp_abilities_api_init',            $abilities, 'register_abilities_hook' );

        // MCP Adapter (provided by the MCP Adapter plugin from WordPress.org; WooCommerce
        // 11.3+ no longer bundles it). We still boot the adapter
        // instance here if present so registration can proceed during adapter
        // initialization.
        add_action( 'plugins_loaded', static function () {
            if ( ! class_exists( 'WP\\MCP\\Core\\McpAdapter' ) ) {
                return;
            }
            \WP\MCP\Core\McpAdapter::instance();
        });
    }

    /**
     * Deletes chat history older than the admin-configured number of days.
     */
    public function cleanup_old_chat_history() {
        $days = absint( get_option( 'wtofe_chatbot_max_history_days', 90 ) );
        if ( $days < 1 ) {
            return;
        }
        $before = ( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) )
            ->modify( "-{$days} days" )
            ->format( 'Y-m-d' );
        AI_Content_Generator_Chatbot_DB::clear_history_before( 0, $before );
    }

    public function run() {
        $this->loader->run();
    }
}