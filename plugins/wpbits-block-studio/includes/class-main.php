<?php

/**
 * Main Plugin Class
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Main plugin class
 */
final class Main {
    use Traits\Singleton;
    /**
     * Plugin initialization
     *
     * @since 1.0.0
     * @return void
     */
    private function __construct() {
        if ( !$this->check_requirements() ) {
            return;
        }
        $this->define_constants();
        $this->init_hooks();
    }

    /**
     * Check plugin requirements
     *
     * @since 1.0.0
     * @return bool True when requirements are met, false otherwise.
     */
    private function check_requirements() {
        // Check PHP version.
        if ( version_compare( PHP_VERSION, WPBS_MIN_PHP_VERSION, '<' ) ) {
            add_action( 'admin_notices', array($this, 'php_version_notice') );
            return false;
        }
        // Check WordPress version.
        global $wp_version;
        if ( version_compare( $wp_version, WPBS_MIN_WP_VERSION, '<' ) ) {
            add_action( 'admin_notices', array($this, 'wp_version_notice') );
            return false;
        }
        return true;
    }

    /**
     * Define additional constants
     *
     * @since 1.0.0
     * @return void
     */
    private function define_constants() {
        define( 'WPBS_TEMPLATES_DIR', WPBS_PLUGIN_DIR . 'templates/' );
        define( 'WPBS_BUILD_DIR', WPBS_PLUGIN_DIR . 'build/' );
        define( 'WPBS_ASSETS_DIR', WPBS_PLUGIN_DIR . 'assets/' );
        define( 'WPBS_INCLUDES_DIR', WPBS_PLUGIN_DIR . 'includes/' );
    }

    /**
     * Initialize WordPress hooks
     *
     * @since 1.0.0
     * @return void
     */
    private function init_hooks() {
        register_activation_hook( WPBS_PLUGIN_FILE, array($this, 'activate') );
        register_deactivation_hook( WPBS_PLUGIN_FILE, array($this, 'deactivate') );
        add_action( 'plugins_loaded', array($this, 'init_components'), 5 );
        add_action( 'admin_enqueue_scripts', array($this, 'enqueue_admin_assets') );
    }

    /**
     * Plugin activation
     *
     * @since 1.0.0
     * @return void
     */
    public function activate() {
        // Set default options.
        if ( !\get_option( 'wpbs_settings' ) ) {
            \add_option( 'wpbs_settings', array(
                'auto_compile_scss'   => true,
                'enable_live_preview' => true,
                'default_namespace'   => 'custom',
            ) );
        }
        // Register the default administrator Manage Blocks capability.
        Role_Manager::instance()->register_capabilities();
        // Create security violations table.
        $violation_logger = Twig_Violation_Logger::instance();
        $violation_logger->create_table();
        // Schedule cleanup task for old violations.
        if ( !\wp_next_scheduled( 'wpbs_cleanup_old_violations' ) ) {
            \wp_schedule_event( time(), 'daily', 'wpbs_cleanup_old_violations' );
        }
        // Flush rewrite rules.
        \flush_rewrite_rules();
        // Log activation.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        \do_action( 'wpbs_plugin_activated' );
    }

    /**
     * Plugin deactivation
     *
     * @since 1.0.0
     * @return void
     */
    public function deactivate() {
        // Clean up temporary files from uploads.
        $temp_dir = wpbs_get_temp_dir();
        $fs = Filesystem_Helper::instance();
        if ( $fs->exists( $temp_dir ) ) {
            $fs->delete_directory( $temp_dir );
        }
        // Remove custom capabilities from all roles.
        $role_manager = Role_Manager::instance();
        $role_manager->remove_all_capabilities();
        // Clear scheduled cleanup task.
        $timestamp = \wp_next_scheduled( 'wpbs_cleanup_old_violations' );
        if ( $timestamp ) {
            \wp_unschedule_event( $timestamp, 'wpbs_cleanup_old_violations' );
        }
        // Flush rewrite rules.
        \flush_rewrite_rules();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        \do_action( 'wpbs_plugin_deactivated' );
    }

    /**
     * Initialize plugin components
     *
     * @since 1.0.0
     * @return void
     */
    public function init_components() {
        // Initialize performance optimization components.
        Request_Cache::instance();
        Schema_Cache_Manager::instance();
        // Initialize core classes.
        Role_Manager::instance();
        PluginLoader::instance();
        AdminUI::instance();
        Block_Manager::instance();
        Block_Generator::instance();
        JSON_Handler::instance();
        API_Endpoints::instance();
        Asset_Loader::instance();
        Template_Manager::instance();
        Sync_Manager::instance();
        if ( class_exists( Auto_Sync_Manager::class ) ) {
            Auto_Sync_Manager::instance();
        }
        File_Parser::instance();
        // Initialize Twig-related components.
        Timber_Integration::instance();
        Twig_Template_Manager::instance();
        Twig_Render_Engine::instance();
        Twig_Admin_Notices::instance();
        // Initialize security components.
        Twig_Security_Manager::instance();
        Twig_Path_Validator::instance();
        Twig_Violation_Logger::instance();
        // Register scheduled cleanup task.
        add_action( 'wpbs_cleanup_old_violations', array($this, 'cleanup_old_violations') );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        \do_action( 'wpbs_components_loaded' );
    }

    /**
     * Enqueue admin assets
     *
     * @since 1.0.0
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function enqueue_admin_assets( $hook ) {
        // Only load on our admin pages.
        if ( strpos( $hook, 'wpbits-block-studio' ) === false ) {
            return;
        }
        // Enqueue hook registrations before the React admin bundle.
        $asset_file = (include WPBS_BUILD_DIR . 'admin-asset.php');
        $dependencies = $asset_file['dependencies'] ?? array('wp-element', 'wp-components', 'wp-i18n');
        \wp_enqueue_code_editor( array(
            'type' => 'application/json',
        ) );
        \wp_enqueue_script(
            'wpbs-admin',
            WPBS_PLUGIN_URL . 'build/admin.js',
            array_values( array_unique( $dependencies ) ),
            $asset_file['version'] ?? WPBS_VERSION,
            true
        );
        \wp_enqueue_style(
            'wpbs-admin',
            WPBS_PLUGIN_URL . 'build/admin.css',
            array('wp-components'),
            WPBS_VERSION
        );
        // Get role manager for capabilities.
        $role_manager = Role_Manager::instance();
        $localized_settings = array(
            'apiUrl'       => \rest_url( 'wpbs/v1/' ),
            'nonce'        => \wp_create_nonce( 'wp_rest' ),
            'pluginUrl'    => WPBS_PLUGIN_URL,
            'settings'     => \get_option( 'wpbs_settings', array() ),
            'capabilities' => array(
                'manageBlocks' => $role_manager->current_user_can( 'manage_blocks' ),
            ),
        );
        $upload_dir = \wp_upload_dir();
        if ( empty( $upload_dir['error'] ) && !empty( $upload_dir['basedir'] ) ) {
            $localized_settings['defaultOutputPath'] = \wpbs_get_relative_path( \trailingslashit( $upload_dir['basedir'] . '/wpbits-block-studio/blocks' ) );
        }
        // Localize script with settings.
        \wp_localize_script( 'wpbs-admin', 'wpbsSettings', $localized_settings );
        \wp_set_script_translations( 'wpbs-admin', 'wpbits-block-studio', plugin_dir_path( __DIR__ ) . 'languages' );
    }

    /**
     * PHP version notice
     *
     * @since 1.0.0
     * @return void
     */
    public function php_version_notice() {
        ?>
		<div class="notice notice-error">
			<p>
			<?php 
        printf( 
            /* translators: 1: Minimum required PHP version, 2: Current PHP version */
            \esc_html__( 'WPBitsBlockStudio requires PHP version %1$s or higher. You are running version %2$s.', 'wpbits-block-studio' ),
            \esc_html( WPBS_MIN_PHP_VERSION ),
            \esc_html( PHP_VERSION )
         );
        ?>
			</p>
		</div>
		<?php 
    }

    /**
     * WordPress version notice
     *
     * @since 1.0.0
     * @return void
     */
    public function wp_version_notice() {
        ?>
		<div class="notice notice-error">
			<p>
			<?php 
        printf( 
            /* translators: %1$s: Minimum required WordPress version */
            \esc_html__( 'WPBitsBlockStudio requires WordPress version %1$s or higher.', 'wpbits-block-studio' ),
            \esc_html( WPBS_MIN_WP_VERSION )
         );
        ?>
			</p>
		</div>
		<?php 
    }

    /**
     * Cleanup old security violations
     *
     * Scheduled task to remove violations older than 90 days.
     *
     * @since 1.0.0
     * @return void
     */
    public function cleanup_old_violations() {
        $violation_logger = Twig_Violation_Logger::instance();
        $deleted = $violation_logger->cleanup_old_violations( 90 );
        // Log cleanup action.
        if ( $deleted > 0 ) {
            Debug_Logger::log( sprintf( 'WPBS: Cleaned up %d old security violations', $deleted ), true );
        }
    }

}
