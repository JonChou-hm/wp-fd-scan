<?php

defined( 'ABSPATH' ) || exit;

class Checkout_Shop_Connection {

	const OPTION                     = 'checkout_shop_connection';
	const STATE_META                 = 'checkout_shop_connect_state';
	const RESULT_TRANSIENT           = 'checkout_shop_connect_result_';
	const NONCE_ACTION               = 'checkout_shop_connect';
	const ADMIN_POST_ACTION          = 'checkout_shop_connect';
	const DISCONNECT_ACTION          = 'checkout_shop_disconnect';
	const CONFIRM_ARG                = 'checkout_shop_confirm';
	const CONFIRM_DISCONNECT         = 'disconnect';
	const CAPABILITY                 = 'manage_woocommerce';
	const PAGE                       = 'checkout-shop';
	const KEY_DESCRIPTION            = 'Check Out';
	const KEY_PERMISSIONS            = 'read_write';
	const STATE_TTL                  = 1800;
	const RESULT_TTL                 = 300;
	const CONNECT_TIMEOUT            = 45;
	const DISCONNECT_TIMEOUT         = 30;
	const MAX_NAME_LENGTH            = 200;
	const MAX_CODE_LENGTH            = 512;
	const STATE_PATTERN              = '/^[A-Za-z0-9_-]{32,128}$/';
	const DOMAIN_PATTERN             = '/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/';
	const API_CONNECT_PATH           = '/woocommerce/plugin/connect';
	const API_DISCONNECT_PATH        = '/woocommerce/plugin/disconnect';
	const API_HOOK_PATH              = '/webhooks/woocommerce/';
	const COUPON_META_KEY            = '_checkout_shop_coupon';
	const DASHBOARD_CONNECT_PATH     = '/integracao/woocommerce/conectar';
	const DASHBOARD_INTEGRATION_PATH = '/integracao';
	const PRODUCTION_API_URL         = 'https://api.checkout.shop';
	const PRODUCTION_DASHBOARD_URL   = 'https://dashboard.checkout.shop';
	const HTTPS_PORT                 = 443;
	const OPTION_WRITE_ATTEMPTS      = 3;

	const API_REFUSALS = array(
		'attempt_expired',
		'site_mismatch',
		'key_refused',
		'store_unreachable',
		'store_taken',
		'not_https',
		'woocommerce_outdated',
	);

	const DASHBOARD_REFUSALS = array(
		'attempt_expired',
		'site_mismatch',
		'store_taken',
		'not_https',
	);

	const RETURN_ARGS = array( 'page', 'state', 'code', 'error', 'account_domain', 'store_name' );

	private static $warned = array();

	public static function register() {
		add_action( 'admin_post_' . self::ADMIN_POST_ACTION, array( __CLASS__, 'start' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( __CLASS__, 'disconnect_from_admin' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
		add_action( 'template_redirect', array( __CLASS__, 'forward_return_to_admin' ), 1 );
		add_action( 'load-' . Checkout_Shop_Admin_Page::SCREEN_ID, array( __CLASS__, 'record_access' ) );
	}

	public static function start_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ADMIN_POST_ACTION ), self::NONCE_ACTION );
	}

	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function confirm_disconnect_url() {
		return add_query_arg( array( self::CONFIRM_ARG => self::CONFIRM_DISCONNECT ), self::page_url() );
	}

	public static function is_confirming_disconnect() {
		return self::CONFIRM_DISCONNECT === self::query_arg( self::CONFIRM_ARG );
	}

	public static function dashboard_url( $path = '' ) {
		return self::address( CHECKOUT_SHOP_DASHBOARD_URL, self::PRODUCTION_DASHBOARD_URL ) . $path;
	}

	public static function api_url( $path ) {
		return self::address( CHECKOUT_SHOP_API_URL, self::PRODUCTION_API_URL ) . $path;
	}

	public static function address( $configured, $production ) {
		$configured = is_string( $configured ) ? untrailingslashit( trim( $configured ) ) : '';

		if ( 'https' === wp_parse_url( $configured, PHP_URL_SCHEME ) ) {
			return $configured;
		}

		if ( '' !== $configured && 'local' === wp_get_environment_type() ) {
			return $configured;
		}

		if ( ! isset( self::$warned[ $production ] ) ) {
			self::$warned[ $production ] = true;
			self::log(
				sprintf( 'Check Out address without https ignored outside a local environment, using %s', $production ),
				array( 'address' => $production )
			);
		}

		return $production;
	}

	public static function site_url() {
		$home = get_option( 'home' );

		return untrailingslashit( is_string( $home ) && '' !== $home ? $home : home_url() );
	}

	public static function site_domain() {
		$host = wp_parse_url( self::site_url(), PHP_URL_HOST );

		return is_string( $host ) ? strtolower( $host ) : '';
	}

	public static function start() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to connect this store.', 'checkout-shop' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::NONCE_ACTION );

		if ( null !== self::requirement_failure() ) {
			self::finish( null );
		}

		$state = self::issue_state( get_current_user_id() );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirects to the Check Out dashboard, a fixed host from CHECKOUT_SHOP_DASHBOARD_URL.
		wp_redirect( self::dashboard_connect_url( $state ) );
		exit;
	}

	public static function dashboard_connect_url( $state ) {
		return add_query_arg(
			array(
				'site_url'   => rawurlencode( self::site_url() ),
				'state'      => $state,
				'return_url' => rawurlencode( self::page_url() ),
			),
			self::dashboard_url( self::DASHBOARD_CONNECT_PATH )
		);
	}

	public static function issue_state( $user_id ) {
		$state = bin2hex( random_bytes( 32 ) );

		update_user_meta(
			$user_id,
			self::STATE_META,
			array(
				'hash'    => hash( 'sha256', $state ),
				'expires' => time() + self::STATE_TTL,
			)
		);

		return $state;
	}

	public static function consume_state( $user_id, $state ) {
		if ( ! is_string( $state ) || ! preg_match( self::STATE_PATTERN, $state ) ) {
			return false;
		}

		$saved = get_user_meta( $user_id, self::STATE_META, true );

		if ( ! is_array( $saved ) || empty( $saved['hash'] ) || empty( $saved['expires'] ) ) {
			return false;
		}

		if ( (int) $saved['expires'] < time() ) {
			delete_user_meta( $user_id, self::STATE_META );
			return false;
		}

		if ( ! hash_equals( (string) $saved['hash'], hash( 'sha256', $state ) ) ) {
			return false;
		}

		delete_user_meta( $user_id, self::STATE_META );

		return true;
	}

	public static function is_return_request() {
		return is_admin()
			&& self::PAGE === self::query_arg( 'page' )
			&& null !== self::query_arg( 'state' )
			&& ( null !== self::query_arg( 'code' ) || null !== self::query_arg( 'error' ) );
	}

	public static function handle_return() {
		if ( ! self::is_return_request() || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		if ( ! self::consume_state( get_current_user_id(), self::query_arg( 'state' ) ) ) {
			self::finish( array( 'code' => 'attempt_expired' ) );
		}

		$error = self::query_arg( 'error' );

		if ( null !== $error ) {
			self::finish( self::dashboard_refusal( $error ) );
		}

		self::finish( self::connect( self::query_arg( 'code' ) ) );
	}

	public static function forward_return_to_admin() {
		if ( self::PAGE !== self::query_arg( 'page' ) || null === self::query_arg( 'state' ) ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
		$home_admin  = wp_parse_url( home_url( '/wp-admin/admin.php' ), PHP_URL_PATH );
		$admin       = admin_url( 'admin.php' );

		if ( $path !== $home_admin || wp_parse_url( $admin, PHP_URL_PATH ) === $home_admin ) {
			return;
		}

		$args = array();

		foreach ( self::RETURN_ARGS as $name ) {
			$value = self::query_arg( $name );

			if ( null !== $value ) {
				$args[ $name ] = rawurlencode( $value );
			}
		}

		wp_safe_redirect( add_query_arg( $args, $admin ) );
		exit;
	}

	public static function dashboard_refusal( $error ) {
		if ( ! in_array( $error, self::DASHBOARD_REFUSALS, true ) ) {
			return array( 'code' => 'unavailable' );
		}

		$result = array( 'code' => $error );

		if ( 'site_mismatch' !== $error ) {
			return $result;
		}

		$account_domain = strtolower( (string) self::query_arg( 'account_domain' ) );
		$store_name     = self::clean_name( self::query_arg( 'store_name' ) );

		if ( preg_match( self::DOMAIN_PATTERN, $account_domain ) && '' !== $store_name ) {
			$result['account_domain'] = $account_domain;
			$result['store_name']     = $store_name;
		}

		return $result;
	}

	public static function connect( $code ) {
		if ( ! is_string( $code ) || '' === $code || strlen( $code ) > self::MAX_CODE_LENGTH ) {
			return array( 'code' => 'attempt_expired' );
		}

		$blocked = self::requirement_failure();

		if ( null !== $blocked ) {
			return array( 'code' => $blocked );
		}

		$key = self::create_key( get_current_user_id() );

		if ( null === $key ) {
			return array( 'code' => 'unavailable' );
		}

		wc_set_time_limit( self::CONNECT_TIMEOUT + 30 );

		$response = wp_remote_post(
			self::api_url( self::API_CONNECT_PATH ),
			array(
				'timeout'     => self::CONNECT_TIMEOUT,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => wp_json_encode(
					array(
						'code'           => $code,
						'siteUrl'        => self::site_url(),
						'apiKeyId'       => $key['key_id'],
						'consumerKey'    => $key['consumer_key'],
						'consumerSecret' => $key['consumer_secret'],
						'pluginVersion'  => CHECKOUT_SHOP_VERSION,
						'checkoutKind'   => self::checkout_kind(),
					)
				),
			)
		);

		$outcome = self::read_connect_response( $response );

		if ( 'connected' !== $outcome['code'] ) {
			self::delete_key( $key['key_id'] );
			self::log(
				sprintf( 'Check Out connection refused: %s (HTTP %d)', $outcome['code'], $outcome['status'] ),
				array(
					'reason' => $outcome['code'],
					'status' => $outcome['status'],
				)
			);

			return array( 'code' => $outcome['code'] );
		}

		self::save_connection( $key['key_id'], $outcome );

		return array( 'code' => 'connected' );
	}

	public static function read_connect_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return array(
				'code'   => 'unavailable',
				'status' => 0,
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 === $status && is_array( $body ) && isset( $body['connected'] ) && true === $body['connected'] ) {
			return array(
				'code'         => 'connected',
				'status'       => $status,
				'store_name'   => self::clean_name( isset( $body['storeName'] ) ? $body['storeName'] : '' ),
				'account_name' => self::clean_name( isset( $body['accountName'] ) ? $body['accountName'] : '' ),
			);
		}

		$error = is_array( $body ) && isset( $body['error'] ) && is_string( $body['error'] ) ? $body['error'] : '';

		return array(
			'code'   => in_array( $error, self::API_REFUSALS, true ) ? $error : 'unavailable',
			'status' => $status,
		);
	}

	public static function save_connection( $key_id, $outcome ) {
		$saved = maybe_serialize(
			array(
				'key_id'       => (int) $key_id,
				'store_name'   => $outcome['store_name'],
				'account_name' => $outcome['account_name'],
				'connected_at' => time(),
				'site_url'     => self::site_url(),
			)
		);

		for ( $attempt = 0; $attempt < self::OPTION_WRITE_ATTEMPTS; ++$attempt ) {
			$stored  = self::stored_connection();
			$current = self::key_id_of( $stored );

			if ( $current > (int) $key_id && self::key_is_usable( $current ) ) {
				return false;
			}

			if ( self::swap_connection( $stored, $saved ) ) {
				delete_option( Checkout_Shop_Admin_Page::ACTIVATION_OPTION );
				self::delete_older_keys( $key_id );

				return true;
			}
		}

		return false;
	}

	public static function stored_connection() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the connection bypassing the object cache, to see a write from a concurrent request.
		$stored = $wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION )
		);

		return is_string( $stored ) ? $stored : null;
	}

	public static function key_id_of( $stored ) {
		$connection = null === $stored ? null : maybe_unserialize( $stored );

		return is_array( $connection ) && ! empty( $connection['key_id'] ) ? (int) $connection['key_id'] : 0;
	}

	public static function swap_connection( $stored, $saved ) {
		global $wpdb;

		$written = null === $stored
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap of the connection option, which the Options API cannot do.
			? $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
					self::OPTION,
					$saved
				)
			)
			: $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
					$saved,
					self::OPTION,
					$stored
				)
			);

		self::forget_cached_connection();

		return (int) $written > 0;
	}

	public static function forget_connection_of( $key_id, $stored ) {
		global $wpdb;

		for ( $attempt = 0; $attempt < self::OPTION_WRITE_ATTEMPTS && self::key_id_of( $stored ) === (int) $key_id; ++$attempt ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete of the connection option, which the Options API cannot do.
			$deleted = (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
					self::OPTION,
					$stored
				)
			);

			self::forget_cached_connection();

			if ( $deleted > 0 ) {
				return true;
			}

			$stored = self::stored_connection();
		}

		return false;
	}

	public static function forget_cached_connection() {
		wp_cache_delete( self::OPTION, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$options = wp_cache_get( $list, 'options' );

			if ( is_array( $options ) && array_key_exists( self::OPTION, $options ) ) {
				unset( $options[ self::OPTION ] );
				wp_cache_set( $list, $options, 'options' );
			}
		}
	}

	public static function delete_older_keys( $key_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API for REST API keys; it writes this table directly too.
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description = %s AND key_id < %d",
				self::KEY_DESCRIPTION,
				(int) $key_id
			)
		);
	}

	public static function disconnect_from_admin() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to disconnect this store.', 'checkout-shop' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::DISCONNECT_ACTION );

		self::disconnect( 'disconnect' );
		self::finish( null );
	}

	public static function disconnect( $reason ) {
		$stored = self::stored_connection();
		$key_id = self::key_id_of( $stored );

		if ( 0 === $key_id || ! self::api_keys_table_exists() ) {
			delete_option( self::OPTION );
			return;
		}

		self::clean_up_store();

		$secret = self::key_secret( $key_id );

		if ( null !== $secret ) {
			self::notify_disconnect( $key_id, $secret, $reason );
		}

		self::delete_key( $key_id );
		self::forget_connection_of( $key_id, $stored );
	}

	public static function clean_up_store() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		try {
			self::delete_hooks();
			self::end_coupons( time() );
		} catch ( Throwable $error ) {
			self::log(
				sprintf( 'Check Out store cleanup failed: %s', $error->getMessage() ),
				array( 'error' => get_class( $error ) )
			);
		}
	}

	public static function delete_hooks() {
		$prefix  = self::api_url( self::API_HOOK_PATH );
		$deleted = 0;

		foreach ( WC_Data_Store::load( 'webhook' )->search_webhooks( array( 'limit' => -1 ) ) as $hook_id ) {
			$hook = wc_get_webhook( $hook_id );

			if ( is_object( $hook ) && 0 === strpos( (string) $hook->get_delivery_url(), $prefix ) ) {
				$hook->delete( true );
				++$deleted;
			}
		}

		return $deleted;
	}

	public static function end_coupons( $now ) {
		$ended      = 0;
		$coupon_ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once, on disconnect, to find the coupons Check Out created.
				'meta_key'       => self::COUPON_META_KEY,
				'no_found_rows'  => true,
			)
		);

		foreach ( $coupon_ids as $coupon_id ) {
			$coupon  = new WC_Coupon( $coupon_id );
			$expires = $coupon->get_date_expires();

			if ( $expires && $expires->getTimestamp() <= $now ) {
				continue;
			}

			$coupon->set_date_expires( $now );
			$coupon->save();
			++$ended;
		}

		return $ended;
	}

	public static function api_keys_table_exists() {
		global $wpdb;

		$table = $wpdb->prefix . 'woocommerce_api_keys';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks that the WooCommerce REST API keys table exists.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	public static function notify_disconnect( $key_id, $secret, $reason ) {
		$body      = wp_json_encode(
			array(
				'siteUrl'  => self::site_url(),
				'apiKeyId' => (int) $key_id,
				'reason'   => $reason,
			)
		);
		$timestamp = (string) time();

		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( self::DISCONNECT_TIMEOUT + 30 );
		}

		$response = wp_remote_post(
			self::api_url( self::API_DISCONNECT_PATH ),
			array(
				'timeout'     => self::DISCONNECT_TIMEOUT,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'         => 'application/json',
					'Accept'               => 'application/json',
					'X-Checkout-Timestamp' => $timestamp,
					'X-Checkout-Signature' => self::signature( $secret, $timestamp, $body ),
				),
				'body'        => $body,
			)
		);

		$outcome = self::read_disconnect_response( $response );

		if ( ! in_array( $outcome['code'], array( 'disconnected', 'not_connected' ), true ) ) {
			self::log(
				sprintf( 'Check Out disconnection not confirmed: %s (HTTP %d)', $outcome['code'], $outcome['status'] ),
				array(
					'reason' => $outcome['code'],
					'status' => $outcome['status'],
				)
			);
		}

		return $outcome['code'];
	}

	public static function read_disconnect_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return array(
				'code'   => 'unavailable',
				'status' => 0,
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 === $status && is_array( $body ) && isset( $body['disconnected'] ) && true === $body['disconnected'] ) {
			return array(
				'code'   => 'disconnected',
				'status' => $status,
			);
		}

		$error = is_array( $body ) && isset( $body['error'] ) && is_string( $body['error'] ) ? $body['error'] : '';

		return array(
			'code'   => preg_match( '/^[a-z_]{1,40}$/', $error ) ? $error : 'unavailable',
			'status' => $status,
		);
	}

	public static function signature( $secret, $timestamp, $body ) {
		return base64_encode( hash_hmac( 'sha256', $timestamp . '.' . $body, $secret, true ) );
	}

	public static function key_secret( $key_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API for REST API keys; it reads this table directly too.
		$secret = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT consumer_secret FROM {$wpdb->prefix}woocommerce_api_keys WHERE key_id = %d AND description = %s",
				(int) $key_id,
				self::KEY_DESCRIPTION
			)
		);

		return is_string( $secret ) && '' !== $secret ? $secret : null;
	}

	public static function revoke_key( $key_id ) {
		$revoked = self::delete_key( $key_id );

		self::forget_connection_of( $key_id, self::stored_connection() );

		return $revoked;
	}

	public static function connection() {
		$connection = get_option( self::OPTION, array() );

		return is_array( $connection ) ? $connection : array();
	}

	public static function status() {
		$connection = self::connection();

		if ( empty( $connection['key_id'] ) ) {
			return 'not_connected';
		}

		return self::key_is_usable( (int) $connection['key_id'] ) ? 'connected' : 'access_lost';
	}

	public static function record_access() {
		$status     = self::status();
		$connection = self::connection();

		if ( 'access_lost' === $status && empty( $connection['access_lost_at'] ) ) {
			$connection['access_lost_at'] = time();
			update_option( self::OPTION, $connection, false );
		} elseif ( 'connected' === $status && ! empty( $connection['access_lost_at'] ) ) {
			unset( $connection['access_lost_at'] );
			update_option( self::OPTION, $connection, false );
		}

		return $status;
	}

	public static function key_is_usable( $key_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API for REST API keys; it reads this table directly too.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT user_id, permissions FROM {$wpdb->prefix}woocommerce_api_keys WHERE key_id = %d",
				$key_id
			)
		);

		return is_object( $row )
			&& self::KEY_PERMISSIONS === $row->permissions
			&& user_can( (int) $row->user_id, self::CAPABILITY );
	}

	public static function create_key( $user_id ) {
		global $wpdb;

		$consumer_key    = 'ck_' . wc_rand_hash();
		$consumer_secret = 'cs_' . wc_rand_hash();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WooCommerce has no API for REST API keys; it writes this table directly too.
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'woocommerce_api_keys',
			array(
				'user_id'         => (int) $user_id,
				'description'     => self::KEY_DESCRIPTION,
				'permissions'     => self::KEY_PERMISSIONS,
				'consumer_key'    => wc_api_hash( $consumer_key ),
				'consumer_secret' => $consumer_secret,
				'truncated_key'   => substr( $consumer_key, -7 ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return null;
		}

		return array(
			'key_id'          => (int) $wpdb->insert_id,
			'consumer_key'    => $consumer_key,
			'consumer_secret' => $consumer_secret,
		);
	}

	public static function delete_key( $key_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API for REST API keys; it writes this table directly too.
		return (bool) $wpdb->delete(
			$wpdb->prefix . 'woocommerce_api_keys',
			array(
				'key_id'      => (int) $key_id,
				'description' => self::KEY_DESCRIPTION,
			),
			array( '%d', '%s' )
		);
	}

	public static function requirement_failure() {
		$https = self::https_problem();

		if ( 'scheme' === $https ) {
			return 'not_https';
		}

		if ( 'port' === $https ) {
			return 'site_port';
		}

		if ( ! self::woocommerce_is_supported() ) {
			return 'woocommerce_outdated';
		}

		return null;
	}

	public static function site_is_https() {
		return 'https' === wp_parse_url( self::site_url(), PHP_URL_SCHEME );
	}

	public static function site_port() {
		$port = wp_parse_url( self::site_url(), PHP_URL_PORT );

		return null === $port || false === $port ? null : (int) $port;
	}

	public static function https_problem() {
		if ( ! self::site_is_https() ) {
			return 'scheme';
		}

		$port = self::site_port();

		return null === $port || self::HTTPS_PORT === $port ? null : 'port';
	}

	public static function woocommerce_version() {
		$woocommerce = function_exists( 'WC' ) ? WC() : null;

		if ( is_object( $woocommerce ) && ! empty( $woocommerce->version ) ) {
			return (string) $woocommerce->version;
		}

		return defined( 'WC_VERSION' ) ? (string) WC_VERSION : '';
	}

	public static function woocommerce_is_supported() {
		$version = self::woocommerce_version();

		return '' !== $version && version_compare( $version, CHECKOUT_SHOP_MIN_WOOCOMMERCE, '>=' );
	}

	public static function checkout_kind() {
		$page_id = (int) wc_get_page_id( 'checkout' );

		if ( $page_id > 0 && has_block( 'woocommerce/checkout', $page_id ) ) {
			return 'blocks';
		}

		return 'classic';
	}

	public static function take_result( $user_id ) {
		$key    = self::RESULT_TRANSIENT . (int) $user_id;
		$result = get_transient( $key );

		if ( false === $result ) {
			return null;
		}

		delete_transient( $key );

		return is_array( $result ) && isset( $result['code'] ) ? $result : null;
	}

	public static function finish( $result ) {
		if ( is_array( $result ) ) {
			set_transient( self::RESULT_TRANSIENT . get_current_user_id(), $result, self::RESULT_TTL );
		}

		wp_safe_redirect( self::page_url() );
		exit;
	}

	public static function clean_name( $name ) {
		if ( ! is_string( $name ) ) {
			return '';
		}

		$name = trim( sanitize_text_field( $name ) );

		return mb_substr( $name, 0, self::MAX_NAME_LENGTH );
	}

	public static function query_arg( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the query; the connection return is checked against the state the plugin issued for the user.
		if ( ! isset( $_GET[ $name ] ) || ! is_string( $_GET[ $name ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the query; the connection return is checked against the state the plugin issued for the user.
		return sanitize_text_field( wp_unslash( $_GET[ $name ] ) );
	}

	private static function log( $message, $context ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( $message, array( 'source' => 'checkout-shop' ) + $context );
		}
	}
}
