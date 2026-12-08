<?php
/**
 * Customer panel authentication and account endpoints.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sign-in, password reset and profile endpoints for the My Bookings page.
 */
final class accurateorbitab_Customer_Panel {

	/**
	 * Register the AJAX actions and REST routes.
	 */
	public function __construct() {
		foreach ( array( 'session', 'login', 'forgot' ) as $accurateorbitab_action ) {
			add_action( 'wp_ajax_accurateorbitab_panel_' . $accurateorbitab_action, array( $this, 'accurateorbitab_' . $accurateorbitab_action ) );
			add_action( 'wp_ajax_nopriv_accurateorbitab_panel_' . $accurateorbitab_action, array( $this, 'accurateorbitab_' . $accurateorbitab_action ) );
		}
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) );
	}

	/**
	 * Register the signed-in customer's profile and password routes.
	 *
	 * @return void
	 */
	public function accurateorbitab_routes(): void {
		foreach ( array(
			'/public/profile'  => array( 'GET', 'PUT' ),
			'/public/password' => array( 'POST' ),
		) as $accurateorbitab_path => $accurateorbitab_methods ) {
			foreach ( $accurateorbitab_methods as $accurateorbitab_method ) {
				register_rest_route(
					'accurateorbitab/v1',
					$accurateorbitab_path,
					array(
						'methods'             => $accurateorbitab_method,
						'permission_callback' => array( $this, 'accurateorbitab_customer_permission' ),
						'callback'            => array( $this, '/public/password' === $accurateorbitab_path ? 'accurateorbitab_password' : ( 'GET' === $accurateorbitab_method ? 'accurateorbitab_profile' : 'accurateorbitab_save_profile' ) ),
					)
				);
			}
		}
	}

	/**
	 * Permission for the signed-in customer's profile and password routes: logged in plus a valid wp_rest nonce.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return bool|WP_Error Permission.
	 */
	public function accurateorbitab_customer_permission( WP_REST_Request $accurateorbitab_request ) {
		return accurateorbitab_Frontend::accurateorbitab_customer_permission( $accurateorbitab_request );
	}

	/** Session data bypasses page caches; cookies never leave WordPress. */
	public function accurateorbitab_session(): void {
		nocache_headers();
		wp_send_json_success(
			array(
				'logged_in'  => is_user_logged_in(),
				'auth_nonce' => wp_create_nonce( 'accurateorbitab_panel_auth' ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'profile'    => is_user_logged_in() ? $this->accurateorbitab_profile() : null,
			)
		);
	}

	/**
	 * Limit sign-in and reset attempts to ten per address every ten minutes.
	 *
	 * @return void
	 */
	private function accurateorbitab_auth_guard(): void {
		$accurateorbitab_address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		$accurateorbitab_key     = 'accurateorbitab_panel_auth_' . hash_hmac( 'sha256', $accurateorbitab_address, wp_salt() );
		$accurateorbitab_count   = (int) get_transient( $accurateorbitab_key );
		if ( $accurateorbitab_count >= 10 ) {
			wp_send_json_error( array( 'message' => __( 'Too many attempts. Try again in ten minutes.', 'accurateorbit-appointment-booking' ) ), 429 ); }
		set_transient( $accurateorbitab_key, $accurateorbitab_count + 1, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Sign a customer in (AJAX).
	 *
	 * @return void
	 */
	public function accurateorbitab_login(): void {
		if ( ! check_ajax_referer( 'accurateorbitab_panel_auth', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Refresh the page and try again.', 'accurateorbit-appointment-booking' ) ), 403 );
		}
		$this->accurateorbitab_auth_guard();
		$accurateorbitab_login = sanitize_text_field( wp_unslash( $_POST['username'] ?? '' ) );
		// Passwords must retain their exact characters; WordPress verifies the unslashed value.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitizing passwords changes valid credentials.
		$accurateorbitab_password = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : '';
		if ( '' === $accurateorbitab_login || '' === $accurateorbitab_password ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your username and password.', 'accurateorbit-appointment-booking' ) ), 400 ); }
		$accurateorbitab_user = wp_signon(
			array(
				'user_login'    => $accurateorbitab_login,
				'user_password' => $accurateorbitab_password,
				'remember'      => ! empty( $_POST['remember'] ),
			),
			is_ssl()
		);
		if ( is_wp_error( $accurateorbitab_user ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid username or password.', 'accurateorbit-appointment-booking' ) ), 401 ); }
		wp_set_current_user( $accurateorbitab_user->ID );
		wp_send_json_success(
			array(
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'profile' => $this->accurateorbitab_profile(),
			)
		);
	}

	/**
	 * Email a password reset link without revealing whether the account exists (AJAX).
	 *
	 * @return void
	 */
	public function accurateorbitab_forgot(): void {
		if ( ! check_ajax_referer( 'accurateorbitab_panel_auth', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Refresh the page and try again.', 'accurateorbit-appointment-booking' ) ), 403 );
		}
		$this->accurateorbitab_auth_guard();
		$accurateorbitab_login = sanitize_text_field( wp_unslash( $_POST['username'] ?? '' ) );
		if ( '' === $accurateorbitab_login ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your username or email address.', 'accurateorbit-appointment-booking' ) ), 400 ); }
		$accurateorbitab_user = get_user_by( is_email( $accurateorbitab_login ) ? 'email' : 'login', $accurateorbitab_login );
		if ( $accurateorbitab_user ) {
			// Password Reset email; falls back to the WordPress reset email when it cannot be sent.
			accurateorbitab_Notification_Repository::accurateorbitab_password_reset( $accurateorbitab_user ); }
		// Do not disclose whether a supplied account exists.
		wp_send_json_success( array( 'message' => __( 'If an account matches, a password reset link has been emailed to you.', 'accurateorbit-appointment-booking' ) ) );
	}

	/**
	 * The signed-in customer's profile.
	 *
	 * @return array Profile fields.
	 */
	public function accurateorbitab_profile(): array {
		global $wpdb;
		$accurateorbitab_user = get_userdata( get_current_user_id() );
		// Read the current private profile from the plugin table so customer edits are immediately visible.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- No WordPress storage API exists for the custom customer table; do not cache private profile responses.
		$accurateorbitab_customer = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_name, accurateorbitab_phone FROM %i WHERE accurateorbitab_email = %s', accurateorbitab_Database::accurateorbitab_table( 'customers' ), $accurateorbitab_user->user_email ), ARRAY_A );
		$accurateorbitab_name     = $accurateorbitab_customer['accurateorbitab_name'] ?? $accurateorbitab_user->display_name;
		$accurateorbitab_names    = preg_split( '/\s+/', trim( $accurateorbitab_name ), 2 );
		return array(
			'first_name'   => '' !== $accurateorbitab_user->first_name ? $accurateorbitab_user->first_name : ( $accurateorbitab_names[0] ?? '' ),
			'last_name'    => '' !== $accurateorbitab_user->last_name ? $accurateorbitab_user->last_name : ( $accurateorbitab_names[1] ?? '' ),
			'display_name' => $accurateorbitab_name,
			'email'        => $accurateorbitab_user->user_email,
			'phone'        => $accurateorbitab_customer['accurateorbitab_phone'] ?? '',
		);
	}

	/**
	 * Save the signed-in customer's name and phone.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error Updated profile.
	 */
	public function accurateorbitab_save_profile( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_first = sanitize_text_field( (string) $accurateorbitab_request->get_param( 'first_name' ) );
		$accurateorbitab_last  = sanitize_text_field( (string) $accurateorbitab_request->get_param( 'last_name' ) );
		$accurateorbitab_phone = sanitize_text_field( (string) $accurateorbitab_request->get_param( 'phone' ) );
		if ( '' === $accurateorbitab_first || strlen( $accurateorbitab_first ) > 80 || strlen( $accurateorbitab_last ) > 80 || strlen( $accurateorbitab_phone ) > 40 || ( '' !== $accurateorbitab_phone && ! preg_match( '/^[+0-9() .-]+$/', $accurateorbitab_phone ) ) ) {
			return new WP_Error( 'accurateorbitab_profile_invalid', __( 'Enter a first name and valid contact details.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) );
		}
		$accurateorbitab_user    = wp_get_current_user();
		$accurateorbitab_name    = trim( $accurateorbitab_first . ' ' . $accurateorbitab_last );
		$accurateorbitab_updated = wp_update_user(
			array(
				'ID'           => $accurateorbitab_user->ID,
				'first_name'   => $accurateorbitab_first,
				'last_name'    => $accurateorbitab_last,
				'display_name' => $accurateorbitab_name,
			)
		);
		if ( is_wp_error( $accurateorbitab_updated ) ) {
			return $accurateorbitab_updated; }
		$accurateorbitab_customer = accurateorbitab_Customer_Repository::accurateorbitab_upsert( $accurateorbitab_name, $accurateorbitab_user->user_email, $accurateorbitab_phone );
		if ( is_wp_error( $accurateorbitab_customer ) ) {
			return $accurateorbitab_customer; }
		return array( 'profile' => $this->accurateorbitab_profile() );
	}

	/**
	 * Change the signed-in customer's password.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error New REST nonce.
	 */
	public function accurateorbitab_password( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_current = (string) $accurateorbitab_request->get_param( 'current_password' );
		$accurateorbitab_new     = (string) $accurateorbitab_request->get_param( 'new_password' );
		$accurateorbitab_confirm = (string) $accurateorbitab_request->get_param( 'confirm_password' );
		$accurateorbitab_user    = wp_get_current_user();
		if ( strlen( $accurateorbitab_new ) < 8 || strlen( $accurateorbitab_new ) > 4096 ) {
			return new WP_Error( 'accurateorbitab_password_length', __( 'New password must be at least 8 characters.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) ); }
		if ( $accurateorbitab_new !== $accurateorbitab_confirm ) {
			return new WP_Error( 'accurateorbitab_password_match', __( 'Passwords do not match.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) ); }
		if ( ! wp_check_password( $accurateorbitab_current, $accurateorbitab_user->user_pass, $accurateorbitab_user->ID ) ) {
			return new WP_Error( 'accurateorbitab_password_current', __( 'Current password is incorrect.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) ); }
		wp_set_password( $accurateorbitab_new, $accurateorbitab_user->ID );
		wp_set_auth_cookie( $accurateorbitab_user->ID, false, is_ssl() );
		return array( 'nonce' => wp_create_nonce( 'wp_rest' ) );
	}
}
