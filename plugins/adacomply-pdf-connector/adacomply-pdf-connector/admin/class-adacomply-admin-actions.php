<?php
/**
 * Handles the admin forms: connect, disconnect, restore.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every handler checks capability and nonce, then redirects back.
 */
final class ADAComply_Admin_Actions {

	/**
	 * Hook the admin-post handlers.
	 */
	public static function init() {
		add_action( 'admin_post_adacomply_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_adacomply_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_adacomply_restore', array( __CLASS__, 'restore' ) );
	}

	/**
	 * Connect with an API key. The key is not stored.
	 */
	public static function connect() {
		self::guard( 'adacomply_connect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$key = isset( $_POST['adacomply_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['adacomply_api_key'] ) ) : '';
		if ( '' === $key ) {
			ADAComply_Admin_Notice::set( 'error', __( 'Please enter your ADAComply API key.', 'adacomply-pdf-connector' ) );
			self::back();
		}
		$result = ADAComply_Connect_Client::connect( $key );
		unset( $key );
		if ( is_wp_error( $result ) ) {
			ADAComply_Admin_Notice::set( 'error', $result->get_error_message() );
			self::back();
		}
		ADAComply_Settings::save_connection( $result['client_id'], $result['secret'], $result['dashboard_url'] );
		// Restores made while disconnected can be reported now.
		ADAComply_Restore_Reporter::schedule( 0 );
		ADAComply_Logger::info( sprintf( 'Connected to ADAComply dashboard %d (crawl: %s)', $result['client_id'], $result['crawl'] ) );
		// The connected view already says "Connected", so a notice only adds news.
		if ( 'no_url' === $result['crawl'] ) {
			ADAComply_Admin_Notice::set( 'warning', __( 'The dashboard has no site address to collect PDFs from yet. Please check the site address in your dashboard.', 'adacomply-pdf-connector' ) );
		}
		self::back();
	}

	/**
	 * Forget the secret. Deliveries then fail with 401, so the dashboard stops.
	 */
	public static function disconnect() {
		self::guard( 'adacomply_disconnect' );
		ADAComply_Settings::delete_all();
		ADAComply_Logger::info( 'Disconnected from ADAComply (local secret deleted)' );
		ADAComply_Admin_Notice::set( 'success', __( 'Disconnected. Replaced PDFs and their backups are kept.', 'adacomply-pdf-connector' ) );
		self::back();
	}

	/**
	 * Put one original PDF back.
	 */
	public static function restore() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce name needs the ID; checked in guard().
		$id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		self::guard( 'adacomply_restore_' . $id );
		$result = ADAComply_Restorer::restore( $id );
		if ( is_wp_error( $result ) ) {
			ADAComply_Admin_Notice::set( 'error', $result->get_error_message() );
		} else {
			/* translators: %s: PDF title. */
			ADAComply_Admin_Notice::set( 'success', sprintf( __( 'Original restored: %s', 'adacomply-pdf-connector' ), get_the_title( $id ) ) );
		}
		self::back();
	}

	/**
	 * Stop unless the user may manage options and the nonce is good.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'adacomply-pdf-connector' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect to the plugin page and stop.
	 */
	private static function back() {
		wp_safe_redirect( ADAComply_Admin_Page::url() );
		exit;
	}
}
