<?php
/**
 * Connecting the store to Kairopop (docs/baglanti-sozlesmesi.md §3, §7).
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connection state and the connect / disconnect flows.
 */
class Kairopop_Connection {

	const OPTION_SITE_ID    = 'kairopop_site_id';
	const OPTION_STORE_ID   = 'kairopop_store_id';
	const OPTION_SECRET     = 'kairopop_site_secret';
	const OPTION_WC_KEY_ID  = 'kairopop_wc_key_id';
	const OPTION_CONNECTED  = 'kairopop_connected_at';
	const PENDING_TRANSIENT = 'kairopop_pending_connect';
	const KEY_DESCRIPTION   = 'Kairopop';

	/**
	 * This site's id; created once and kept until the plugin is deleted.
	 *
	 * @return string
	 */
	public static function site_id() {
		$site_id = get_option( self::OPTION_SITE_ID );
		if ( ! $site_id ) {
			$site_id = wp_generate_uuid4();
			update_option( self::OPTION_SITE_ID, $site_id, false );
		}
		return $site_id;
	}

	/**
	 * Store id the API gave this site.
	 *
	 * @return string
	 */
	public static function store_id() {
		return (string) get_option( self::OPTION_STORE_ID, '' );
	}

	/**
	 * Secret that signs requests between the plugin and the API.
	 *
	 * @return string
	 */
	public static function site_secret() {
		return (string) get_option( self::OPTION_SECRET, '' );
	}

	/**
	 * Whether the store is connected.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::store_id() && '' !== self::site_secret();
	}

	/**
	 * What the API needs to know about the site.
	 *
	 * @return array
	 */
	public static function site_info() {
		global $wp_version;

		return array(
			'site_id'  => self::site_id(),
			'home_url' => home_url(),
			'rest_url' => rest_url(),
			'name'     => get_bloginfo( 'name' ),
			'locale'   => get_locale(),
			'currency' => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : null,
			'timezone' => wp_timezone_string(),
			'versions' => array(
				'plugin' => KAIROPOP_VERSION,
				'wp'     => $wp_version,
				'wc'     => defined( 'WC_VERSION' ) ? WC_VERSION : null,
				'php'    => PHP_VERSION,
			),
		);
	}

	/**
	 * Connects the store for the current user (manage_woocommerce is checked by the caller).
	 *
	 * @return true|WP_Error
	 */
	public static function connect() {
		$started = Kairopop_Api_Client::call( 'POST', 'wordpress/connect/start', array( 'body' => self::site_info(), 'signed' => false ) );
		if ( is_wp_error( $started ) ) {
			return $started;
		}

		set_transient(
			self::PENDING_TRANSIENT,
			array(
				'connect_id' => (string) $started['connect_id'],
				'token'      => (string) $started['token'],
			),
			(int) $started['expires_in']
		);

		// The API calls verify() on this site before it answers.
		$completed = Kairopop_Api_Client::call(
			'POST',
			'wordpress/connect/complete',
			array(
				'body'    => array( 'connect_id' => $started['connect_id'] ),
				'signed'  => false,
				'timeout' => 30,
			)
		);
		delete_transient( self::PENDING_TRANSIENT );
		if ( is_wp_error( $completed ) ) {
			return $completed;
		}

		update_option( self::OPTION_STORE_ID, (string) $completed['store_id'], false );
		update_option( self::OPTION_SECRET, (string) $completed['site_secret'], false );

		$key = self::create_wc_key( get_current_user_id() );
		if ( is_wp_error( $key ) ) {
			self::forget();
			return $key;
		}

		$saved = Kairopop_Api_Client::call(
			'POST',
			'wordpress/connect/credentials',
			array(
				'body'    => $key,
				'timeout' => 30,
			)
		);
		if ( is_wp_error( $saved ) ) {
			self::delete_wc_key();
			self::forget();
			return $saved;
		}

		$hooks = Kairopop_Webhooks::register( get_current_user_id() );
		if ( is_wp_error( $hooks ) ) {
			self::disconnect();
			return $hooks;
		}

		update_option( self::OPTION_CONNECTED, time(), false );
		return true;
	}

	/**
	 * Tells the API the plugin is going away and removes what connecting created.
	 *
	 * @return void
	 */
	public static function disconnect() {
		if ( self::is_connected() ) {
			// Best effort: the local cleanup happens even when the API is unreachable.
			Kairopop_Api_Client::call( 'POST', 'wordpress/disconnect', array( 'timeout' => 5 ) );
		}
		Kairopop_Webhooks::delete_all();
		self::delete_wc_key();
		self::forget();
	}

	/**
	 * GET /wp-json/kairopop/v1/connect/verify: proves to the API that this site started the connect.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function verify( WP_REST_Request $request ) {
		$pending    = get_transient( self::PENDING_TRANSIENT );
		$connect_id = (string) $request->get_param( 'connect_id' );

		if ( ! is_array( $pending ) || '' === $connect_id || ! hash_equals( $pending['connect_id'], $connect_id ) ) {
			return new WP_Error( 'kairopop_no_pending_connect', 'No pending connection.', array( 'status' => 404 ) );
		}

		$site_id = self::site_id();
		return new WP_REST_Response(
			array(
				'site_id' => $site_id,
				'proof'   => hash_hmac( 'sha256', $connect_id . "\n" . $site_id, $pending['token'] ),
			)
		);
	}

	/**
	 * Creates the WooCommerce REST key the API uses, the way WooCommerce's own auth flow does.
	 *
	 * @param int $user_id Owner of the key.
	 * @return array|WP_Error key_id, consumer_key, consumer_secret, permissions.
	 */
	private static function create_wc_key( $user_id ) {
		global $wpdb;

		self::delete_wc_key();

		$consumer_key    = 'ck_' . wc_rand_hash();
		$consumer_secret = 'cs_' . wc_rand_hash();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WooCommerce has no API for creating keys.
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'woocommerce_api_keys',
			array(
				'user_id'         => $user_id,
				'description'     => self::KEY_DESCRIPTION,
				'permissions'     => 'read_write',
				'consumer_key'    => wc_api_hash( $consumer_key ),
				'consumer_secret' => $consumer_secret,
				'truncated_key'   => substr( $consumer_key, -7 ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $inserted ) {
			return new WP_Error( 'kairopop_key_failed', __( 'Could not create the WooCommerce REST API key.', 'kairopop' ) );
		}

		// Read before update_option(), which runs its own insert.
		$key_id = (int) $wpdb->insert_id;
		update_option( self::OPTION_WC_KEY_ID, $key_id, false );
		return array(
			'key_id'          => $key_id,
			'consumer_key'    => $consumer_key,
			'consumer_secret' => $consumer_secret,
			'permissions'     => 'read_write',
		);
	}

	/**
	 * Deletes the key created by create_wc_key(), if any.
	 *
	 * @return void
	 */
	private static function delete_wc_key() {
		global $wpdb;

		$key_id = (int) get_option( self::OPTION_WC_KEY_ID, 0 );
		if ( $key_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API for deleting keys.
			$wpdb->delete( $wpdb->prefix . 'woocommerce_api_keys', array( 'key_id' => $key_id ), array( '%d' ) );
		}
		delete_option( self::OPTION_WC_KEY_ID );
	}

	/**
	 * Forgets the connection; the site id stays.
	 *
	 * @return void
	 */
	private static function forget() {
		delete_option( self::OPTION_STORE_ID );
		delete_option( self::OPTION_SECRET );
		delete_option( self::OPTION_CONNECTED );
	}
}
