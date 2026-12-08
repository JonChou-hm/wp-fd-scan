<?php
/**
 * Inboxy WooCommerce Integration
 *
 * Handles WooCommerce API key management
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/** Local credentials have no WordPress identity or WooCommerce API key row. */
class Inboxy_WooCommerce {

	/** Legacy connector description. */
	const KEY_DESCRIPTION = 'Inboxy WooCommerce Connector';

	/** Local, non-autoloaded credential verifier. */
	const ACCESS = 'inboxy_connector_access';

	/**
	 * Retire only the native key identified by this installation. The stored
	 * consumer key is already a WooCommerce digest, even on paused stores.
	 *
	 * @return bool Whether the old key was retired.
	 */
	public static function migrate_legacy_key() {
		$id = (int) Inboxy_Options::get( 'inboxy2_api_key_id' );
		if ( ! $id ) {
			return true;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_api_keys';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT CASE WHEN LEFT(consumer_key, 7) = 'paused:' THEN LOWER(HEX(FROM_BASE64(SUBSTRING(consumer_key, 8)))) ELSE consumer_key END AS consumer_key, consumer_secret, truncated_key FROM %i WHERE key_id = %d AND description = %s", $table, $id, self::KEY_DESCRIPTION ) );
		if ( $wpdb->last_error ) {
			return false;
		}
		if ( $row ) {
			$digest = $row->consumer_key;
			if ( Inboxy_Options::get( 'inboxy2_connected' ) && preg_match( '/^[a-f0-9]{64}$/D', $digest ) ) {
				add_option( self::ACCESS, self::verifier( $digest, $row->consumer_secret, $row->truncated_key ), '', false );
			}
			if ( false === $wpdb->delete(
				$table,
				array(
					'key_id'      => $id,
					'description' => self::KEY_DESCRIPTION,
				),
				array( '%d', '%s' )
			) ) {
				return false;
			}
		}
		Inboxy_Options::delete( 'inboxy2_api_key_id' );
		return true;
	}

	/**
	 * Derive a one-way verifier without retaining either credential.
	 *
	 * @param string $digest WooCommerce consumer key digest.
	 * @param string $secret Random connector secret.
	 * @param string $tail Display suffix.
	 * @return array
	 */
	private static function verifier( $digest, $secret, $tail ) {
		return array(
			'hash' => hash( 'sha256', $digest . ':' . $secret ),
			'tail' => $tail,
		);
	}

	/**
	 * Issue a pair compatible with the Inboxy client's HTTPS Basic transport.
	 *
	 * @return array|WP_Error
	 */
	public function create_api_keys() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::migrate_legacy_key() ) {
			return new WP_Error( 'inboxy_no_access', __( 'Cannot authorize the store connection.', 'inboxy-for-woocommerce' ) );
		}
		$key    = 'ck_' . wc_rand_hash();
		$secret = 'cs_' . wc_rand_hash();
		if ( ! update_option( self::ACCESS, self::verifier( wc_api_hash( $key ), $secret, substr( $key, -7 ) ), false ) ) {
			return new WP_Error( 'inboxy_key_creation_failed', __( 'Could not save the store connection.', 'inboxy-for-woocommerce' ) );
		}
		return array(
			'consumer_key'    => $key,
			'consumer_secret' => $secret,
		);
	}

	/** Revoke local access immediately. */
	public function delete_api_keys() {
		self::migrate_legacy_key();
		delete_option( self::ACCESS );
	}

	/** Whether a local verifier exists. */
	public function has_api_keys() {
		return (bool) get_option( self::ACCESS );
	}

	/** Display only the credential suffix and its scope. */
	public function get_api_key_info() {
		$access = get_option( self::ACCESS );
		return $access ? array(
			'permissions'   => __( 'Selected records only', 'inboxy-for-woocommerce' ),
			'truncated_key' => 'ck_....' . $access['tail'],
		) : null;
	}

	/**
	 * Verify WooCommerce REST API is enabled
	 */
	public function is_rest_api_enabled() {
		// Check if WooCommerce REST API is available.
		return class_exists( 'WC_REST_Controller' );
	}

	/**
	 * Get store URL for API calls.
	 */
	public function get_store_url() {
		$site_url = get_site_url();

		// Ensure HTTPS if available.
		if ( is_ssl() ) {
			$site_url = str_replace( 'http://', 'https://', $site_url );
		}

		return trailingslashit( $site_url );
	}

	/**
	 * Test WooCommerce API access.
	 */
	public function test_api_access() {
		// Try to access a basic WooCommerce endpoint.
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wc/v3/system_status' ) );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return 200 === $response->get_status();
	}
}
