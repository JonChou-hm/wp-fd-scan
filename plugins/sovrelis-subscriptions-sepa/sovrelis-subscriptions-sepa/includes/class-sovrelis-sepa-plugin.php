<?php
/**
 * Main orchestrator for Sovrelis Subscriptions & SEPA.
 *
 * @package Sovrelis_Subscriptions_Sepa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sovrelis_Sepa_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Sovrelis_Sepa_Plugin|null
	 */
	private static ?Sovrelis_Sepa_Plugin $instance = null;

	/**
	 * Returns the single plugin instance.
	 */
	public static function instance(): Sovrelis_Sepa_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor: loads modules and registers global hooks.
	 */
	private function __construct() {
		$this->includes();
		$this->init_hooks();

		/**
		 * Extensibility hook for companion add-ons.
		 */
		do_action( 'sovrelis_sepa_loaded', $this );
	}

	/**
	 * Loads core classes outside WooCommerce settings pages.
	 */
	private function includes(): void {
		$files = array(
			'includes/class-cart-guard.php',
			'includes/class-gateway-filter.php',
			'includes/class-mandate-display.php',
			'includes/class-renewal-scheduler.php',
			'includes/class-my-account.php',
			'admin/class-product-metabox.php',
			'admin/class-subscriptions-table.php',
		);

		foreach ( $files as $relative_path ) {
			$full_path = SOVRELIS_SEPA_PATH . $relative_path;
			if ( file_exists( $full_path ) ) {
				require_once $full_path;
			}
		}
	}

	/**
	 * Registers global hooks (DB migration, rewrite flush, WC settings, plugin action links).
	 */
	private function init_hooks(): void {
		add_action( 'init', array( $this, 'check_db_version' ), 5 );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'register_settings_page' ) );
		add_filter( 'plugin_action_links_' . SOVRELIS_SEPA_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Runs database schema upgrades when DB version changes.
	 */
	public function check_db_version(): void {
		if ( get_option( 'sovrelis_sepa_db_version' ) !== SOVRELIS_SEPA_DB_VERSION ) {
			Sovrelis_Sepa_Installer::activate();
		}
	}

	/**
	 * Flushes rewrite rules once after registering the My Account endpoint.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( get_option( 'sovrelis_sepa_rewrite_version' ) !== SOVRELIS_SEPA_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'sovrelis_sepa_rewrite_version', SOVRELIS_SEPA_VERSION );
		}
	}

	/**
	 * Lazy-loads the WooCommerce settings page when WC_Settings_Page is available.
	 *
	 * @param array<int, WC_Settings_Page> $settings Existing settings pages.
	 * @return array<int, WC_Settings_Page>
	 */
	public function register_settings_page( array $settings ): array {
		if ( ! class_exists( 'WC_Settings_Page' ) && defined( 'WC_ABSPATH' ) ) {
			$wc_settings_page = WC_ABSPATH . 'includes/admin/settings/class-wc-settings-page.php';
			if ( file_exists( $wc_settings_page ) ) {
				require_once $wc_settings_page;
			}
		}

		$settings_file = SOVRELIS_SEPA_PATH . 'admin/class-admin-settings.php';
		if ( class_exists( 'WC_Settings_Page' ) && file_exists( $settings_file ) ) {
			require_once $settings_file;
			$settings[] = new Sovrelis_Sepa_Admin_Settings();
		}

		return $settings;
	}

	/**
	 * Adds the Settings shortcut link in the WordPress Plugins list.
	 *
	 * @param array<string, string> $links Existing action links.
	 * @return array<string, string>
	 */
	public function plugin_action_links( array $links ): array {
		$settings_url  = admin_url( 'admin.php?page=wc-settings&tab=sovrelis_sepa' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'sovrelis-subscriptions-sepa' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}