<?php
/**
 * Fired during plugin activation.
 *
 * Handles all tasks that must run exactly once when the plugin is activated:
 * creating database tables, setting default options, and scheduling cron events.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes
 * @since 1.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_Content_Generator_For_WooCommerce_Activator
 */
class AI_Content_Generator_For_WooCommerce_Activator {

	/**
	 * Runs all activation tasks.
	 *
	 * Called via register_activation_hook() in the main plugin file.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_chatbot_table();
		self::set_default_options();
		self::flag_activation_redirect();
	}

	/**
	 * Flags that the next admin request should redirect to the setup wizard (or the settings page).
	 * Consumed by AI_Content_Generator_For_WooCommerce_Admin::maybe_redirect_after_activation().
	 *
	 * @return void
	 */
	private static function flag_activation_redirect() {
		set_transient( 'wtofe_ai_activation_redirect', 1, 30 );
	}

	/**
	 * Creates (or upgrades) the chatbot history database table.
	 *
	 * @return void
	 */
	private static function create_chatbot_table() {
		require_once WTOFE_AI_PLUGIN_DIR . 'includes/chatbot/class-ai-content-generator-chatbot-db.php';
		AI_Content_Generator_Chatbot_DB::maybe_create_table();
	}

	/**
	 * Seeds default option values that must exist before the plugin runs.
	 * Uses add_option() so existing values are never overwritten.
	 *
	 * @return void
	 */
	private static function set_default_options() {
		$shop_page_id = function_exists( 'wc_get_page_id' )
			? wc_get_page_id( 'shop' )
			: 0;

		$default_pages = array( 'product', $shop_page_id );

		// add_option does nothing if the option already exists — safe to call repeatedly.
		add_option( 'wtofe_chatbot_pages', $default_pages );
	}
}
