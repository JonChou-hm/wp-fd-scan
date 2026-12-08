<?php
/**
 * Final, atomic first-run setup submission.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Setup uses a single transaction across plugin tables and options; caches are cleared after rollback.

/**
 * REST route that saves the whole setup wizard in one transaction.
 */
final class accurateorbitab_Setup_REST {
	/**
	 * Register the route on rest_api_init.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) ); }

	/**
	 * Register POST /setup/finish.
	 *
	 * @return void
	 */
	public function accurateorbitab_routes(): void {
		register_rest_route(
			'accurateorbitab/v1',
			'/setup/finish',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_permission' ),
				'callback'            => array( $this, 'accurateorbitab_finish' ),
			)
		);
	}
	/**
	 * Admin check: the plugin management capability and a valid wp_rest nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return bool|WP_Error Permission.
	 */
	public function accurateorbitab_permission( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_REST::accurateorbitab_can_manage( $accurateorbitab_request ); }
	/**
	 * Commit drafts only after Finish setup; any failure rolls back every draft.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request with the setup drafts.
	 * @return array|WP_Error Saved setup, or the first error.
	 */
	public function accurateorbitab_finish( WP_REST_Request $accurateorbitab_request ) {
		global $wpdb;
		$accurateorbitab_body = $accurateorbitab_request->get_json_params();
		if ( ! is_array( $accurateorbitab_body ) || ! is_array( $accurateorbitab_body['accurateorbitab_business'] ?? null ) || ! is_array( $accurateorbitab_body['accurateorbitab_categories'] ?? null ) || ! is_array( $accurateorbitab_body['accurateorbitab_services'] ?? null ) || ( isset( $accurateorbitab_body['accurateorbitab_staff'] ) && ! is_array( $accurateorbitab_body['accurateorbitab_staff'] ) ) || ! is_array( $accurateorbitab_body['accurateorbitab_shifts'] ?? null ) || count( $accurateorbitab_body['accurateorbitab_categories'] ) > 100 || count( $accurateorbitab_body['accurateorbitab_services'] ) > 100 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Invalid setup draft.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_rest = new accurateorbitab_REST();
		$wpdb->query( 'START TRANSACTION' );
		try {
			// Serialize Finish retries so a lost response cannot create duplicate services.
			$wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s FOR UPDATE', $wpdb->options, 'ACCURATEORBITAB_settings' ) );
			wp_cache_delete( 'ACCURATEORBITAB_settings', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			if ( ! empty( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_setup_complete'] ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'accurateorbitab_setup_finished', __( 'Setup has already been completed. Reload the page to continue.', 'accurateorbit-appointment-booking' ), array( 'status' => 409 ) );
			}
			$accurateorbitab_settings_request = new WP_REST_Request( 'PUT' );
			$accurateorbitab_settings_request->set_header( 'Content-Type', 'application/json' );
			$accurateorbitab_settings_request->set_body( wp_json_encode( array_merge( $accurateorbitab_body['accurateorbitab_business'], array( 'accurateorbitab_setup_complete' => true ) ) ) );
			$accurateorbitab_result = $accurateorbitab_rest->accurateorbitab_setup_save( $accurateorbitab_settings_request, false );
			if ( is_wp_error( $accurateorbitab_result ) ) {
				return $accurateorbitab_result; }
			$accurateorbitab_map = array();
			foreach ( $accurateorbitab_body['accurateorbitab_categories'] as $accurateorbitab_index => $accurateorbitab_category ) {
				if ( ! is_array( $accurateorbitab_category ) ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Invalid category.', 'accurateorbit-appointment-booking' ) ); }
				$accurateorbitab_result = accurateorbitab_Service_Repository::accurateorbitab_category_save( $accurateorbitab_category );
				if ( is_wp_error( $accurateorbitab_result ) ) {
					return $accurateorbitab_result; }
				$accurateorbitab_map[ $accurateorbitab_index ] = (int) $accurateorbitab_result['accurateorbitab_id'];
			}
			$accurateorbitab_service_ids = array();
			foreach ( $accurateorbitab_body['accurateorbitab_services'] as $accurateorbitab_service ) {
				if ( ! is_array( $accurateorbitab_service ) ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Invalid service.', 'accurateorbit-appointment-booking' ) ); }
				$accurateorbitab_index = $accurateorbitab_service['accurateorbitab_category_draft'] ?? -1;
				unset( $accurateorbitab_service['accurateorbitab_category_draft'] );
				if ( ! is_int( $accurateorbitab_index ) || ( -1 !== $accurateorbitab_index && ! isset( $accurateorbitab_map[ $accurateorbitab_index ] ) ) ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Select an existing category.', 'accurateorbit-appointment-booking' ) ); }
				$accurateorbitab_service['accurateorbitab_category_id'] = $accurateorbitab_map[ $accurateorbitab_index ] ?? accurateorbitab_Service_Repository::accurateorbitab_default_category();
				$accurateorbitab_result                                 = accurateorbitab_Service_Repository::accurateorbitab_save( $accurateorbitab_service, 0, false );
				if ( is_wp_error( $accurateorbitab_result ) ) {
					return $accurateorbitab_result; }
				$accurateorbitab_service_ids[] = (int) $accurateorbitab_result['accurateorbitab_id'];
			}
			// Staff are only created when the Staff addon is on; otherwise bookings run per service.
			if ( accurateorbitab_Addons::accurateorbitab_staff_enabled() && is_array( $accurateorbitab_body['accurateorbitab_staff'] ?? null ) ) {
				$accurateorbitab_result = $accurateorbitab_rest->accurateorbitab_setup_staff( $accurateorbitab_body['accurateorbitab_staff'], $accurateorbitab_service_ids );
				if ( is_wp_error( $accurateorbitab_result ) ) {
					return $accurateorbitab_result; }
			}
			$accurateorbitab_result = accurateorbitab_Shifts::accurateorbitab_save( $accurateorbitab_body['accurateorbitab_shifts'] );
			if ( is_wp_error( $accurateorbitab_result ) ) {
				return $accurateorbitab_result; }
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error(); }
			$accurateorbitab_committed = true;
			return $accurateorbitab_rest->accurateorbitab_setup_get();
		} finally {
			if ( empty( $accurateorbitab_committed ) ) {
				$wpdb->query( 'ROLLBACK' );
				foreach ( array( 'ACCURATEORBITAB_settings', 'ACCURATEORBITAB_staff_shifts', 'alloptions', 'notoptions' ) as $accurateorbitab_key ) {
					wp_cache_delete( $accurateorbitab_key, 'options' ); }
			}
		}
	}
}
