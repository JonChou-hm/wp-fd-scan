<?php
/**
 * Admin-only glue: action links, assets.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */

namespace AppWizards\OrdersToGoogleSheets;

defined( 'ABSPATH' ) || exit;

/**
 * Admin integration.
 */
class Admin {

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_filter( 'plugin_action_links_' . OTGS_BASENAME, array( $this, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'current_screen', array( $this, 'name_account_screen' ) );
	}

	/**
	 * Give the opt-in and licence screen a title. It is deliberately not in the menu, so WordPress
	 * has no title for it and logs a deprecation notice on PHP 8.1 and newer when it builds the page.
	 */
	public function name_account_screen() {
		global $title;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares the page being viewed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( empty( $title ) && OTGS_SLUG === $page ) {
			$title = __( 'Orders to Google Sheets', 'app-wizards-order-sync' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads the page title from this global.
		}
	}

	/**
	 * Where the Pro version is sold.
	 *
	 * @param string $from Which link was used, for our own site statistics.
	 * @return string
	 */
	public static function pro_url( $from ) {
		return 'https://pluginwizards.com/plugins/orders-to-google-sheets/?utm_source=plugin&utm_medium=' . rawurlencode( $from );
	}

	/**
	 * Record when the plugin was first activated.
	 * Registered from the main plugin file; see register_activation_hook there.
	 */
	public static function on_activate() {
		if ( ! get_option( OTGS_PREFIX . 'activated_at' ) ) {
			add_option( OTGS_PREFIX . 'activated_at', time() );
		}
	}

	/**
	 * Settings URL for this plugin's tab.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'admin.php?page=' . AdminPage::PAGE );
	}

	/**
	 * Add Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'app-wizards-order-sync' ) . '</a>' );
		if ( ! otgs_is_pro() ) {
			$links[] = '<a href="' . esc_url( self::pro_url( 'action-link' ) ) . '" style="font-weight:600">' . esc_html__( 'Get Pro', 'app-wizards-order-sync' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Load admin CSS and JS only on our settings tab and the plugins screen.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		$on_settings = false !== strpos( (string) $hook, AdminPage::PAGE );
		if ( ! $on_settings && 'plugins.php' !== $hook && 'index.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'app-wizards-order-sync-admin', OTGS_URL . 'assets/css/admin.css', array(), OTGS_VERSION );
		wp_enqueue_script( 'app-wizards-order-sync-admin', OTGS_URL . 'assets/js/admin.js', array( 'jquery' ), OTGS_VERSION, true );
		wp_localize_script(
			'app-wizards-order-sync-admin',
			'otgsAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'otgs_dismiss_review' ),
			)
		);
	}
}
