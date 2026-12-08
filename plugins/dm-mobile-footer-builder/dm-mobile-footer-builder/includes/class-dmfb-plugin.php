<?php
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Plugin {

    /**
     * Singleton instance of the class.
     *
     * @var self|null
     */
    protected static ?self $instance = null;

    /**
     * The loader that's responsible for maintaining and registering all hooks.
     *
     * @var DesignMatra_Mobile_Footer_Builder_Loader
     */
    protected DesignMatra_Mobile_Footer_Builder_Loader $loader;

    /**
     * The unique identifier of this plugin.
     *
     * @var string
     */
    protected string $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @var string
     */
    protected string $version;

    /**
     * Get the singleton instance of the class.
     *
     * @return self
     */
    public static function get_instance(): self {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Define the core functionality of the plugin.
     */
    public function __construct() {
        $this->version     = defined('DESIGNMATRA_MOBILE_FOOTER_BUILDER_VERSION') ? DESIGNMATRA_MOBILE_FOOTER_BUILDER_VERSION : '1.0.0';
        $this->plugin_name = 'dm-mobile-footer-builder';

        $this->loader = new DesignMatra_Mobile_Footer_Builder_Loader();

        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_frontend_hooks();
        $this->define_integration_hooks();
    }

    /**
     * Define third-party integration hooks (WooCommerce, etc.).
     *
     * @return void
     */
    private function define_integration_hooks(): void {
        $plugin_wc = new DesignMatra_Mobile_Footer_Builder_WooCommerce();
        $plugin_wc->init_hooks($this->loader);
    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * @return void
     */
    private function set_locale(): void {
        $plugin_i18n = new DesignMatra_Mobile_Footer_Builder_i18n();
        $this->loader->add_action('init', $plugin_i18n, 'load_plugin_textdomain');
    }

    /**
     * Register all of the hooks related to the admin area functionality.
     *
     * @return void
     */
    private function define_admin_hooks(): void {
        if (! is_admin()) {
            return;
        }

        $plugin_admin = new DesignMatra_Mobile_Footer_Builder_Admin($this->get_plugin_name(), $this->get_version());

        $this->loader->add_action('admin_init', 'DesignMatra_Mobile_Footer_Builder_Migration', 'check_and_run');
        $this->loader->add_action('admin_init', $plugin_admin, 'register_settings');
        $this->loader->add_action('admin_init', $plugin_admin, 'handle_actions');
        $this->loader->add_action('admin_menu', $plugin_admin, 'add_admin_menu');
        $this->loader->add_filter(
            'plugin_action_links_' . DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_BASENAME,
            $plugin_admin,
            'add_action_links'
        );
    }

    /**
     * Register all of the hooks related to the public-facing functionality.
     *
     * @return void
     */
    private function define_frontend_hooks(): void {
        $plugin_frontend = new DesignMatra_Mobile_Footer_Builder_Frontend($this->get_plugin_name(), $this->get_version());

        $this->loader->add_action('wp_enqueue_scripts', $plugin_frontend, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_frontend, 'enqueue_scripts');
        $this->loader->add_action('wp_footer', $plugin_frontend, 'render_footer', 999);
    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @return void
     */
    public function run(): void {
        $this->loader->run();
    }

    /**
     * The name of the plugin used to uniquely identify it.
     *
     * @return string
     */
    public function get_plugin_name(): string {
        return $this->plugin_name;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @return string
     */
    public function get_version(): string {
        return $this->version;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @return DesignMatra_Mobile_Footer_Builder_Loader
     */
    public function get_loader(): DesignMatra_Mobile_Footer_Builder_Loader {
        return $this->loader;
    }
}
