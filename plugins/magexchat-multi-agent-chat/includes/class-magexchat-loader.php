<?php
/**
 * The core plugin loader class.
 *
 * This class is responsible for loading all dependencies and
 * initializing hooks for the plugin.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core plugin loader class.
 *
 * Loads all dependencies and initializes hooks.
 *
 * @since 1.0.0
 */
class Magexchat_Loader {

	/**
	 * Initialize the loader and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->load_dependencies();
	}

	/**
	 * Load all required plugin dependencies.
	 *
	 * Includes all necessary files and instantiates classes
	 * needed for plugin functionality.
	 *
	 * @since 1.0.0
	 */
	private function load_dependencies() {
		require_once MAGEXCHAT_PLUGIN_DIR . 'includes/post-type/class-magexchat-agent-manager.php';
		require_once MAGEXCHAT_PLUGIN_DIR . 'includes/class-magexchat-agent-timing.php';
		require_once MAGEXCHAT_PLUGIN_DIR . 'includes/class-magexchat-front-floating-widget.php';
		require_once MAGEXCHAT_PLUGIN_DIR . 'includes/class-magexchat-woocommerce.php';
		require_once MAGEXCHAT_PLUGIN_DIR . 'includes/class-magexchat-shortcode.php';
		require_once MAGEXCHAT_PLUGIN_DIR . 'blocks/chat-button/class-magexchat-wp-chat-button-block.php';

		new Magexchat_Agent_Timing();
		new Magexchat_Front_Floating_Widget();
		new Magexchat_Woocommerce();
		new Magexchat_Shortcode();
		new Magexchat_WP_Chat_Button_Block();

		if ( is_admin() ) {
			require_once MAGEXCHAT_PLUGIN_DIR . 'includes/post-type/class-magexchat-agent-meta.php';
			require_once MAGEXCHAT_PLUGIN_DIR . 'includes/post-type/class-magexchat-admin-columns.php';
			require_once MAGEXCHAT_PLUGIN_DIR . 'includes/class-magexchat-general.php';
			require_once MAGEXCHAT_PLUGIN_DIR . 'admin/class-magexchat-floating-widget-settings.php';
			require_once MAGEXCHAT_PLUGIN_DIR . 'admin/class-magexchat-settings.php';

			new Magexchat_Agent_Meta();
			new Magexchat_Admin_Columns();
			$floating_widget_page  = new Magexchat_Floating_Widget_Settings();
			$general_settings_page = new Magexchat_Settings();
			new Magexchat_General( $floating_widget_page, $general_settings_page );
		}

		/**
		 * Fires after all Magexchat plugin dependencies have been loaded.
		 *
		 * This hook allows you to add or override functionality once all core classes and files
		 * are included and instantiated, but before the plugin continues initialization.
		 *
		 * @since 1.0.0
		 */

		do_action( 'magexchat_dependencies_loaded' );
	}

	
	/**
	 * Initialize WordPress hooks.
	 *
	 * Registers the custom post type for agents if it doesn't
	 * already exist (to avoid conflicts with free version).
	 *
	 * @since 1.0.0
	 */
	public function init_hooks() {
		add_action(
			'init',
			function () {

				$post_type = 'magex-wa-account';

				if ( post_type_exists( $post_type ) ) {
					return;
				}

				Magexchat_Agent_Manager::magexchat_register_agent_post_type();
			},
			5
		);
	}

	/**
	 * Activation hook callback.
	 *
	 * Ensures the custom post type exists and flushes rewrite rules
	 * to register the post type permalinks.
	 *
	 * @since 1.0.0
	 */
	public static function activate() {

		if ( ! post_type_exists( 'magex-wa-account' ) ) {
			Magexchat_Agent_Manager::magexchat_register_agent_post_type();
		}

		flush_rewrite_rules();
	}

	/**
	 * Deactivation hook callback.
	 *
	 * Flushes rewrite rules to clean up permalinks.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Run the plugin.
	 *
	 * This method is called to start the plugin logic.
	 * Currently a placeholder for future functionality.
	 *
	 * @since 1.0.0
	 */
	public function run() {
		$this->init_hooks();
	}
}
