<?php
/**
 * Settings page: Settings → AutoRankMe SEO
 *
 * Single-screen flow: paste API token → click Connect → plugin handshakes
 * with the AutoRankMe SaaS, sends a site snapshot, gets back a site_id.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Settings_Page {

	const PAGE_SLUG = 'autorankme-seo';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_autorankme_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_autorankme_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_connect_notice' ) );
	}

	public static function add_menu() {
		// Top-level menu so users can find it easily
		add_menu_page(
			__( 'AutoRankMe SEO', 'autorankme-seo' ),
			__( 'AutoRankMe SEO', 'autorankme-seo' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-line',
			81
		);
		// Also keep a Settings → submenu for users who look there
		add_options_page(
			__( 'AutoRankMe SEO', 'autorankme-seo' ),
			__( 'AutoRankMe SEO', 'autorankme-seo' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Show a dismissible notice on every admin page until the plugin is
	 * connected, with a direct link to the settings page.
	 */
	public static function maybe_show_connect_notice() {
		if ( Autorankme_Plugin::is_connected() ) {
			return;
		}
		$url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		printf(
			'<div class="notice notice-info is-dismissible"><p><strong>%s</strong> %s <a href="%s" class="button button-primary" style="margin-left:8px;">%s</a></p></div>',
			esc_html__( 'AutoRankMe SEO is installed but not connected.', 'autorankme-seo' ),
			esc_html__( 'Connect it to start publishing from AutoRankMe.', 'autorankme-seo' ),
			esc_url( $url ),
			esc_html__( 'Connect Now', 'autorankme-seo' )
		);
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$connected = Autorankme_Plugin::is_connected();
		$site_id   = Autorankme_Plugin::get_site_id();
		$builder   = Autorankme_Page_Builder_Detector::detect();

		include AUTORANKME_PLUGIN_DIR . 'admin/views/settings.php';
	}

	/**
	 * Handle the Connect form submission. Sends the user's token + site
	 * snapshot to AutoRankMe → stores the returned site_id.
	 */
	public static function handle_connect() {
		check_admin_referer( 'autorankme_connect' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'autorankme-seo' ) );
		}

		$token = isset( $_POST['autorankme_token'] ) ? sanitize_text_field( wp_unslash( $_POST['autorankme_token'] ) ) : '';
		if ( empty( $token ) ) {
			self::redirect_with( 'error', __( 'Please paste an API token.', 'autorankme-seo' ) );
		}

		update_option( 'autorankme_api_token', $token );

		$snapshot = Autorankme_Page_Builder_Detector::site_inventory();
		$response = Autorankme_API_Client::post( '/api/plugins/register', $snapshot );

		if ( is_wp_error( $response ) ) {
			delete_option( 'autorankme_api_token' );
			self::redirect_with( 'error', $response->get_error_message() );
		}

		if ( ! empty( $response['site_id'] ) ) {
			update_option( 'autorankme_site_id', $response['site_id'] );
			update_option( 'autorankme_connected_at', current_time( 'mysql' ) );
			// Capture the admin who connected — used as default post_author
			// for plugin-created posts so they don't show empty in the admin
			// posts list (token auth doesn't carry a WP user identity).
			$installer_id = get_current_user_id();
			if ( $installer_id > 0 ) {
				update_option( 'autorankme_installer_user_id', $installer_id, false );
				update_option( 'autorankme_publish_author', $installer_id, false );
			}
			self::redirect_with( 'success', __( 'Connected to AutoRankMe.', 'autorankme-seo' ) );
		}

		delete_option( 'autorankme_api_token' );
		self::redirect_with( 'error', __( 'Unexpected response from AutoRankMe API.', 'autorankme-seo' ) );
	}

	public static function handle_disconnect() {
		check_admin_referer( 'autorankme_disconnect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'autorankme-seo' ) );
		}
		delete_option( 'autorankme_api_token' );
		delete_option( 'autorankme_site_id' );
		delete_option( 'autorankme_connected_at' );
		self::redirect_with( 'success', __( 'Disconnected.', 'autorankme-seo' ) );
	}

	private static function redirect_with( $type, $message ) {
		$url = add_query_arg(
			array(
				'page'                  => self::PAGE_SLUG,
				'autorankme_notice'     => $type,
				'autorankme_message'    => rawurlencode( $message ),
			),
			admin_url( 'options-general.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
