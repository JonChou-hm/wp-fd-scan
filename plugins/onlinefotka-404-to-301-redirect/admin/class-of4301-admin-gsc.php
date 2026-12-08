<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Admin_GSC {

	public static function render(): void {
		// Save GSC credentials.
		if ( isset( $_POST['of4301_gsc_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['of4301_gsc_nonce'] ) ), 'of4301_save_gsc' ) ) {
			update_option( 'of4301_gsc_client_id',     sanitize_text_field( wp_unslash( $_POST['of4301_gsc_client_id'] ?? '' ) ) );
			update_option( 'of4301_gsc_client_secret', sanitize_text_field( wp_unslash( $_POST['of4301_gsc_client_secret'] ?? '' ) ) );
			update_option( 'of4301_gsc_site_url',      esc_url_raw( wp_unslash( $_POST['of4301_gsc_site_url'] ?? '' ) ) );
		}

		$is_configured = OF4301_GSC::is_configured();
		$is_connected  = OF4301_GSC::is_connected();
		$auth_url      = $is_configured ? OF4301_GSC::get_auth_url() : '';
		$callback_url  = OF4301_GSC::callback_url();
		$connected_msg = get_transient( 'of4301_gsc_connected' );
		$error_msg     = get_transient( 'of4301_gsc_error' );
		$index_count   = OF4301_Suggestions::index_count();

		include OF4301_PATH . 'admin/views/gsc.php';
	}
}
