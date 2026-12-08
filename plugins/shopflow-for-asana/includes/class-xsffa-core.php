<?php
/**
 * ShopFlow core.
 *
 * @package shopflow-for-asana
 */

/**
 * Class XSFFA_Core
 *
 * Main plugin class for synchronizing WooCommerce orders to Asana tasks.
 *
 * @package shopflow-for-asana
 */
class XSFFA_Core {
	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	public string $version = '1.0.0';

	/**
	 * The single instance of the class.
	 *
	 * @var XSFFA_Core
	 */
	private static $instance;

	/**
	 * The plugin settings.
	 *
	 * @var \XSFFA_Settings The plugin settings.
	 */
	public XSFFA_Settings $settings;

	/**
	 * The plugin handler.
	 *
	 * @var \XSFFA_Handler The plugin handler.
	 */
	public XSFFA_Handler $handler;

	/**
	 * The plugin Asana API.
	 *
	 * @var \XSFFA_Asana_Api The plugin Asana API.
	 */
	public XSFFA_Asana_Api $asana_api;

	/**
	 * Is the current page is plugin page.
	 *
	 * @var bool
	 */
	public bool $is_plugin_page;

	/**
	 * Retrieves the singleton instance of the plugin.
	 *
	 * Ensures only one instance of the plugin is loaded.
	 *
	 * @return XSFFA_Core The plugin instance.
	 */
	public static function instance(): XSFFA_Core {
		if ( ! isset( self::$instance ) && ! ( self::$instance instanceof self ) ) {
			self::$instance = new XSFFA_Core();
		}

		return self::$instance;
	}

	/**
	 * Constructor - Initializes the plugin.
	 *
	 * Registers activation hooks and loads core components.
	 */
	public function __construct() {
		register_activation_hook( __FILE__, array( $this, 'activation' ) );

		$this->settings  = new XSFFA_Settings();
		$this->handler   = new XSFFA_Handler();
		$this->asana_api = new XSFFA_Asana_Api();
	}

	/**
	 * Runs on plugin activation.
	 *
	 * Sets default options if not already configured.
	 *
	 * @return void
	 */
	public function activation() {
		if ( ! get_option( 'xsffa_settings' ) ) {
			update_option( 'xsffa_settings', XSFFA_Settings::DEFAULT_OPTIONS );
		}
	}

	/**
	 * Is the current page is plugin page?
	 *
	 * @return bool True if the current page is plugin page, false otherwise.
	 */
	public function is_plugin_page(): bool {
		$page = ! empty( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; //phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return 'shopflow-for-asana' === $page;
	}
}
