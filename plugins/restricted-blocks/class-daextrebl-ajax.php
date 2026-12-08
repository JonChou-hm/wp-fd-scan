<?php
/**
 * File used to include ajax actions.
 *
 * @package restricted-blocks
 */

/**
 * This class should be used to include ajax actions.
 */
class Daextrebl_Ajax {

	/**
	 * The single instance of the class.
	 *
	 * @var null
	 */
	protected static $instance = null;

	/**
	 * The single instance of the shared class.
	 *
	 * @var Daln_Shared|null
	 */
	private $shared = null;

	/**
	 * Constructor.
	 */
	private function __construct() {

		// Assign an instance of the plugin info.
		$this->shared = Daextrebl_Shared::get_instance();

		// Ajax requests for logged-in users --------------------------------------------------------------------------.
		add_action( 'wp_ajax_daextrebl_verify_password', array( $this, 'verify_password' ) );
		add_action( 'wp_ajax_nopriv_daextrebl_verify_password', array( $this, 'verify_password' ) );
	}

	/**
	 * Return an instance of this class.
	 *
	 * @return self|null
	 */
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Verifies the password submitted by the user from a restricted block of type "Password".
	 */
	public function verify_password() {

		// Check the referer.
		check_ajax_referer( 'daextrebl', 'security' );

		// Init.
		$response = array();

		// Sanitization.
		$restriction_id = isset( $_POST['restriction_id'] ) ? intval( $_POST['restriction_id'], 10 ) : '';
		$password       = isset( $_POST['password'] ) ? sanitize_text_field( wp_unslash( $_POST['password'] ) ) : '';

		// Get the record in the database associated with the provided restriction id.
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$restriction_obj = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}daextrebl_restriction WHERE restriction_id = %d ", $restriction_id )
		);

		// Verify the password.
		if ( isset( $restriction_obj->password ) && $restriction_obj->password === $password ) {

			// The password is valid.
			$response['valid']        = '1';
			$response['cookie_value'] = hash( 'sha512', wp_json_encode( $restriction_obj->restriction_id . $restriction_obj->password ) );

		} else {

			// The password is not valid.
			$response['valid']        = '0';
			$response['cookie_value'] = '';

		}

		echo wp_json_encode( $response );
		die();
	}
}
