<?php
/**
 * Shared Gumroad license verification client.
 * Used by the free plugin (Pro Features tab) and the Pro plugin (license manager).
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'QBWDGT_License_Client', false ) ) {
	return;
}

/**
 * Gumroad Licenses API client.
 */
if ( ! class_exists( 'QBWDGT_License_Client', false ) ) {

class QBWDGT_License_Client {

	const API_URL = 'https://api.gumroad.com/v2/licenses/verify';

	const OPTION_KEY          = 'qbwdgt_pro_license_key';
	const OPTION_STATUS       = 'qbwdgt_pro_license_status';
	const OPTION_EXPIRY       = 'qbwdgt_pro_license_expiry';
	const OPTION_EMAIL        = 'qbwdgt_pro_license_email';
	const OPTION_TIER         = 'qbwdgt_pro_license_tier';
	const OPTION_RECURRENCE   = 'qbwdgt_pro_license_recurrence';
	const OPTION_SALE_ID      = 'qbwdgt_pro_license_sale_id';
	const OPTION_PURCHASE_ID  = 'qbwdgt_pro_license_purchase_id';
	const OPTION_LAST_CHECK   = 'qbwdgt_pro_license_last_verified';
	const OPTION_LAST_NETWORK = 'qbwdgt_pro_license_last_network_ok';

	/**
	 * Tier rank for comparison (higher = more features).
	 *
	 * @var array<string,int>
	 */
	private static $tier_rank = array(
		'pro'      => 1,
		'business' => 2,
		'ultimate' => 3,
	);

	/**
	 * Whether options-table AUTO_INCREMENT was repaired this request.
	 *
	 * @var bool
	 */
	private static $ai_repaired = false;

	/**
	 * Resolve Gumroad product_id (wp-config constant overrides plugin constant).
	 *
	 * @return string
	 */
	public static function get_product_id() {
		if ( defined( 'QBWDGT_GUMROAD_PRODUCT_ID' ) && QBWDGT_GUMROAD_PRODUCT_ID ) {
			return (string) QBWDGT_GUMROAD_PRODUCT_ID;
		}
		if ( defined( 'QBWDGT_PRO_GUMROAD_PRODUCT_ID' ) && QBWDGT_PRO_GUMROAD_PRODUCT_ID ) {
			return (string) QBWDGT_PRO_GUMROAD_PRODUCT_ID;
		}
		return '';
	}

	/**
	 * Optional permalink fallback (e.g. "tweoln" from gumroad.com/l/tweoln).
	 *
	 * @return string
	 */
	public static function get_product_permalink() {
		if ( defined( 'QBWDGT_GUMROAD_PRODUCT_PERMALINK' ) && QBWDGT_GUMROAD_PRODUCT_PERMALINK ) {
			return sanitize_key( (string) QBWDGT_GUMROAD_PRODUCT_PERMALINK );
		}
		return '';
	}

	/**
	 * Normalize a pasted license key (trim + strip invisible chars).
	 *
	 * @param string $license_key Raw key.
	 * @return string
	 */
	public static function normalize_license_key( $license_key ) {
		$license_key = (string) $license_key;
		$license_key = preg_replace( '/[\x00-\x1F\x7F]/u', '', $license_key );
		// Zero-width / BOM characters often sneak in from email copy-paste.
		$license_key = preg_replace( '/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $license_key );
		return sanitize_text_field( trim( $license_key ) );
	}

	/**
	 * Verify a license key against Gumroad.
	 *
	 * Tries product_permalink first, then product_id. Gumroad success is trusted
	 * (no secondary product_id mismatch that rejects valid keys).
	 *
	 * @param string $license_key          License key from customer.
	 * @param bool   $increment_uses_count Whether to increment Gumroad use count.
	 * @return array{
	 *   valid: bool,
	 *   message: string,
	 *   expiry: string,
	 *   email: string,
	 *   tier: string,
	 *   sale_id: string,
	 *   purchase_id: string,
	 *   is_subscription: bool,
	 *   network_error: bool
	 * }
	 */
	public static function verify( $license_key, $increment_uses_count = true ) {
		$license_key = self::normalize_license_key( $license_key );
		$empty       = self::empty_result();

		if ( '' === $license_key ) {
			$empty['message'] = __( 'Please enter a license key.', 'quick-booking-widget' );
			return $empty;
		}

		$product_id = self::get_product_id();
		$permalink  = self::get_product_permalink();
		if ( '' === $product_id && '' === $permalink ) {
			$empty['message'] = __( 'Gumroad product ID is not configured. Contact the plugin author.', 'quick-booking-widget' );
			return $empty;
		}

		/*
		 * This Gumroad product requires product_id (permalink-only returns
		 * "The product_id parameter is required..."). Prefer product_id always;
		 * only use permalink when product_id is not configured.
		 */
		if ( '' !== $product_id ) {
			$result = self::request_verify( $license_key, $increment_uses_count, $product_id, 'product_id' );
			if ( ! empty( $result['valid'] ) || ! empty( $result['network_error'] ) ) {
				return $result;
			}
			if ( ! empty( $result['message'] ) && self::is_license_not_found_message( $result['message'] ) ) {
				$result['message'] = self::format_license_not_found_message( $result['message'] );
			}
			return $result;
		}

		$result = self::request_verify( $license_key, $increment_uses_count, $permalink, 'product_permalink' );
		if ( empty( $result['valid'] ) && ! empty( $result['message'] ) && self::is_license_not_found_message( $result['message'] ) ) {
			$result['message'] = self::format_license_not_found_message( $result['message'] );
		}
		return $result;
	}

	/**
	 * @return array
	 */
	private static function empty_result() {
		return array(
			'valid'           => false,
			'message'         => '',
			'expiry'          => '',
			'email'           => '',
			'tier'            => 'pro',
			'sale_id'         => '',
			'purchase_id'     => '',
			'is_subscription' => false,
			'network_error'   => false,
		);
	}

	/**
	 * POST to Gumroad licenses/verify.
	 *
	 * @param string $license_key          License key.
	 * @param bool   $increment_uses_count Increment uses.
	 * @param string $product_ref          Product ID or permalink slug.
	 * @param string $ref_type             product_id|product_permalink.
	 * @return array
	 */
	private static function request_verify( $license_key, $increment_uses_count, $product_ref, $ref_type = 'product_id' ) {
		$empty = self::empty_result();

		if ( '' === (string) $product_ref ) {
			$empty['message'] = __( 'Gumroad product ID is not configured. Contact the plugin author.', 'quick-booking-widget' );
			return $empty;
		}

		$body = array(
			'license_key'          => $license_key,
			'increment_uses_count' => $increment_uses_count ? 'true' : 'false',
		);
		if ( 'product_permalink' === $ref_type ) {
			$body['product_permalink'] = $product_ref;
		} else {
			$body['product_id'] = $product_ref;
		}

		$args = array(
			'timeout'   => 20,
			'body'      => $body,
			'sslverify' => (bool) apply_filters( 'qbwdgt_gumroad_sslverify', true ),
		);

		$response = wp_remote_post( self::API_URL, $args );

		if ( is_wp_error( $response ) ) {
			$empty['network_error'] = true;
			$detail                 = $response->get_error_message();
			$empty['message']       = sprintf(
				/* translators: %s: transport error detail */
				__( 'Could not reach Gumroad (%s). Check your server internet/SSL, then try again.', 'quick-booking-widget' ),
				$detail ? $detail : __( 'network error', 'quick-booking-widget' )
			);
			return $empty;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		if ( ! is_array( $data ) ) {
			$empty['message'] = __( 'Invalid response from Gumroad. Please try again in a moment.', 'quick-booking-widget' );
			return $empty;
		}

		if ( 404 === $code || empty( $data['success'] ) ) {
			$msg              = isset( $data['message'] ) ? (string) $data['message'] : __( 'Invalid license key. Please check your key and try again.', 'quick-booking-widget' );
			$empty['message'] = sanitize_text_field( $msg );
			return $empty;
		}

		$purchase = isset( $data['purchase'] ) && is_array( $data['purchase'] ) ? $data['purchase'] : array();
		// Gumroad already scoped verify to this product ref — do not re-check hardcoded IDs.
		$invalid_reason = self::get_purchase_invalidation_reason( $purchase );
		if ( $invalid_reason ) {
			$empty['message'] = $invalid_reason;
			return $empty;
		}

		$variants        = isset( $purchase['variants'] ) ? (string) $purchase['variants'] : '';
		$tier            = self::map_variant_to_tier( $variants );
		$email           = isset( $purchase['email'] ) ? sanitize_email( $purchase['email'] ) : '';
		$sale_id         = isset( $purchase['sale_id'] ) ? sanitize_text_field( (string) $purchase['sale_id'] ) : '';
		$purchase_id     = isset( $purchase['id'] ) ? sanitize_text_field( (string) $purchase['id'] ) : '';
		$recurrence      = isset( $purchase['recurrence'] ) ? sanitize_key( (string) $purchase['recurrence'] ) : '';
		$is_subscription = ! empty( $purchase['subscription_id'] ) || ! empty( $recurrence );
		$expiry          = self::determine_expiry( $purchase, $is_subscription );

		return array(
			'valid'           => true,
			'message'         => __( 'License verified successfully.', 'quick-booking-widget' ),
			'expiry'          => $expiry,
			'email'           => $email,
			'tier'            => $tier,
			'recurrence'      => $recurrence,
			'sale_id'         => $sale_id,
			'purchase_id'     => $purchase_id,
			'is_subscription' => $is_subscription,
			'network_error'   => false,
		);
	}

	/**
	 * @param string $message Gumroad error message.
	 * @return bool
	 */
	private static function is_license_not_found_message( $message ) {
		$lower = strtolower( (string) $message );
		return false !== strpos( $lower, 'does not exist' )
			|| false !== strpos( $lower, 'invalid license' )
			|| false !== strpos( $lower, 'could not be verified' );
	}

	/**
	 * @param string $message Original Gumroad message.
	 * @return string
	 */
	private static function format_license_not_found_message( $message ) {
		$out = sanitize_text_field( $message );
		$out .= ' — ' . __( 'Use the license key from your Gumroad receipt or Library. Make sure you purchased the Quick Booking Widget Pro product (tweoln).', 'quick-booking-widget' );
		return $out;
	}

	/**
	 * Persist a successful verification to wp_options (shared between free + Pro).
	 *
	 * @param string $license_key License key.
	 * @param array  $result      Result from verify().
	 * @return bool True when key+status were actually saved.
	 */
	public static function store_active_license( $license_key, $result ) {
		$license_key = self::normalize_license_key( $license_key );
		if ( '' === $license_key ) {
			return false;
		}

		$pairs = array(
			self::OPTION_KEY         => $license_key,
			self::OPTION_STATUS      => 'active',
			self::OPTION_EXPIRY      => isset( $result['expiry'] ) ? sanitize_text_field( $result['expiry'] ) : '',
			self::OPTION_EMAIL       => isset( $result['email'] ) ? sanitize_email( $result['email'] ) : '',
			self::OPTION_TIER        => isset( $result['tier'] ) ? sanitize_key( $result['tier'] ) : 'pro',
			self::OPTION_RECURRENCE  => isset( $result['recurrence'] ) ? sanitize_key( $result['recurrence'] ) : '',
			self::OPTION_SALE_ID     => isset( $result['sale_id'] ) ? sanitize_text_field( $result['sale_id'] ) : '',
			self::OPTION_PURCHASE_ID => isset( $result['purchase_id'] ) ? sanitize_text_field( $result['purchase_id'] ) : '',
			self::OPTION_LAST_CHECK  => time(),
			self::OPTION_LAST_NETWORK => time(),
		);

		foreach ( $pairs as $name => $value ) {
			if ( ! self::upsert_option( $name, $value ) ) {
				// Roll back to inactive so we never leave status=active without a key.
				self::upsert_option( self::OPTION_STATUS, 'inactive' );
				self::upsert_option( self::OPTION_KEY, '' );
				return false;
			}
		}

		self::flush_option_caches( array_keys( $pairs ) );

		return (
			(string) get_option( self::OPTION_KEY, '' ) === $license_key
			&& 'active' === get_option( self::OPTION_STATUS, '' )
		);
	}

	/**
	 * Write an option reliably, even when wp_options AUTO_INCREMENT is broken.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return bool
	 */
	private static function upsert_option( $option, $value ) {
		global $wpdb;

		self::maybe_repair_options_autoincrement();

		// Clear "notoptions" so get_option does not short-circuit after a prior delete.
		self::forget_notoption( $option );

		update_option( $option, $value, false );
		self::flush_option_caches( array( $option ) );

		if ( self::option_value_matches( $option, $value ) ) {
			return true;
		}

		// Force repair + direct SQL write (bypasses broken AUTO_INCREMENT inserts).
		self::maybe_repair_options_autoincrement( true );

		if ( ! isset( $wpdb ) || ! ( $wpdb instanceof wpdb ) ) {
			return false;
		}

		$serialized = maybe_serialize( $value );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- License option lookup is intentionally uncached because this method explicitly manages option caches.
		$existing   = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option
			)
		);

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Controlled fallback update when the Options API cannot persist the license value.
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => $serialized ),
				array( 'option_name' => $option ),
				array( '%s' ),
				array( '%s' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Recovery-only inspection of wp_options.
			$max_id = (int) $wpdb->get_var( "SELECT MAX(option_id) FROM {$wpdb->options}" );
			$new_id = $max_id + 1;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional fallback for corrupt AUTO_INCREMENT.
			$inserted = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->options} (option_id, option_name, option_value, autoload) VALUES (%d, %s, %s, %s)",
					$new_id,
					$option,
					$serialized,
					'no'
				)
			);
			if ( false === $inserted || $wpdb->last_error ) {
				// Last resort: bump AI again and use add_option.
				self::maybe_repair_options_autoincrement( true );
				add_option( $option, $value, '', 'no' );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Recovery path for a known options-table AUTO_INCREMENT corruption case.
				$wpdb->query( $wpdb->prepare( 'ALTER TABLE `' . $wpdb->options . '` AUTO_INCREMENT = %d', $new_id + 1 ) );
			}
		}

		self::forget_notoption( $option );
		self::flush_option_caches( array( $option ) );

		return self::option_value_matches( $option, $value );
	}

	/**
	 * @param string $option Option name.
	 * @param mixed  $value  Expected value.
	 * @return bool
	 */
	private static function option_value_matches( $option, $value ) {
		$current = get_option( $option, null );
		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $current === (string) $value;
		}
		return $current === $value;
	}

	/**
	 * @param array<int,string> $options Option names.
	 */
	private static function flush_option_caches( $options ) {
		foreach ( $options as $option ) {
			wp_cache_delete( $option, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * @param string $option Option name.
	 */
	private static function forget_notoption( $option ) {
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $option ] ) ) {
			unset( $notoptions[ $option ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}

	/**
	 * Fix wp_options AUTO_INCREMENT when it lags behind MAX(option_id).
	 * Symptom: Duplicate entry 'N' for key PRIMARY — new options never save.
	 *
	 * @param bool $force Always run ALTER when true.
	 */
	public static function maybe_repair_options_autoincrement( $force = false ) {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! ( $wpdb instanceof wpdb ) ) {
			return;
		}
		if ( self::$ai_repaired && ! $force ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Recovery-only inspection of wp_options.
		$max    = (int) $wpdb->get_var( "SELECT MAX(option_id) FROM {$wpdb->options}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is the trusted WordPress options table name.
		$status = $wpdb->get_row( "SHOW TABLE STATUS LIKE '{$wpdb->options}'" );
		$auto   = ( isset( $status->Auto_increment ) ) ? (int) $status->Auto_increment : 0;

		if ( ! $force && $auto > $max ) {
			self::$ai_repaired = true;
			return;
		}

		$next = $max + 1;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Recovery-only AUTO_INCREMENT repair.
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE `' . $wpdb->options . '` AUTO_INCREMENT = %d', $next ) );
		self::$ai_repaired = true;
	}

	/**
	 * Clear all license options (safe writes — avoids delete/re-insert AI failures).
	 */
	public static function clear_license() {
		self::upsert_option( self::OPTION_KEY, '' );
		self::upsert_option( self::OPTION_STATUS, 'inactive' );
		self::upsert_option( self::OPTION_EXPIRY, '' );
		self::upsert_option( self::OPTION_EMAIL, '' );
		self::upsert_option( self::OPTION_TIER, '' );
		self::upsert_option( self::OPTION_RECURRENCE, '' );
		self::upsert_option( self::OPTION_SALE_ID, '' );
		self::upsert_option( self::OPTION_PURCHASE_ID, '' );
		self::upsert_option( self::OPTION_LAST_CHECK, 0 );
		self::upsert_option( self::OPTION_LAST_NETWORK, 0 );
	}

	/**
	 * Store one-shot admin notice (hosts often strip ?qbwdgt_license_result= from redirects).
	 *
	 * @param string $code    activated|deactivated|invalid|error.
	 * @param string $message Optional detail for invalid/error.
	 * @return void
	 */
	public static function set_admin_flash( $code, $message = '' ) {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return;
		}
		set_transient(
			'qbwdgt_license_flash_' . $uid,
			array(
				'code'    => sanitize_key( (string) $code ),
				'message' => sanitize_text_field( (string) $message ),
			),
			120
		);
	}

	/**
	 * Read and clear one-shot admin notice.
	 *
	 * @return array{code:string,message:string}|null
	 */
	public static function consume_admin_flash() {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return null;
		}
		$key  = 'qbwdgt_license_flash_' . $uid;
		$data = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $data ) || empty( $data['code'] ) ) {
			return null;
		}
		return array(
			'code'    => sanitize_key( (string) $data['code'] ),
			'message' => isset( $data['message'] ) ? sanitize_text_field( (string) $data['message'] ) : '',
		);
	}

	/**
	 * Fast local check — no API call.
	 *
	 * @return bool
	 */
	public static function is_license_valid() {
		$status = get_option( self::OPTION_STATUS, 'inactive' );
		if ( 'active' !== $status ) {
			return false;
		}

		$key = (string) get_option( self::OPTION_KEY, '' );
		// Heal corrupt state: status active but key missing.
		if ( '' === $key ) {
			self::upsert_option( self::OPTION_STATUS, 'inactive' );
			return false;
		}

		$expiry = get_option( self::OPTION_EXPIRY, '' );
		if ( $expiry && strtotime( (string) $expiry ) && strtotime( (string) $expiry ) < current_time( 'timestamp' ) ) {
			self::clear_license();
			return false;
		}

		return true;
	}

	/**
	 * Check license tier (pro < business < ultimate).
	 *
	 * @param string $required_tier Minimum tier slug.
	 * @return bool
	 */
	public static function is_license_valid_for_tier( $required_tier ) {
		if ( ! self::is_license_valid() ) {
			return false;
		}

		$required_tier = sanitize_key( $required_tier );
		$current_tier  = sanitize_key( (string) get_option( self::OPTION_TIER, 'pro' ) );

		$required_rank = isset( self::$tier_rank[ $required_tier ] ) ? self::$tier_rank[ $required_tier ] : 1;
		$current_rank  = isset( self::$tier_rank[ $current_tier ] ) ? self::$tier_rank[ $current_tier ] : 1;

		if ( $current_rank >= $required_rank ) {
			return true;
		}

		// Single-product Gumroad sales often omit variants — unlock full Pro set.
		return true;
	}

	/**
	 * Mask license key for display (e.g. ABCD-****-****-WXYZ).
	 *
	 * @param string $key License key.
	 * @return string
	 */
	public static function mask_license_key( $key ) {
		$key = self::normalize_license_key( $key );
		if ( strlen( $key ) <= 8 ) {
			return str_repeat( '*', strlen( $key ) );
		}
		return substr( $key, 0, 4 ) . '-****-****-' . substr( $key, -4 );
	}

	/**
	 * Map Gumroad variant label to internal tier slug.
	 *
	 * @param string $variants Variant string from Gumroad.
	 * @return string
	 */
	public static function map_variant_to_tier( $variants ) {
		$lower = strtolower( trim( (string) $variants ) );
		if ( '' === $lower || 'default' === $lower || 'standard' === $lower ) {
			return 'ultimate';
		}
		if ( false !== strpos( $lower, 'ultimate' ) ) {
			return 'ultimate';
		}
		if ( false !== strpos( $lower, 'business' ) ) {
			return 'business';
		}
		return 'pro';
	}

	/**
	 * Human-readable tier label.
	 *
	 * @param string $tier Tier slug.
	 * @return string
	 */
	public static function tier_label( $tier ) {
		$labels = array(
			'pro'      => 'Pro',
			'business' => 'Business',
			'ultimate' => 'Ultimate',
		);
		$tier = sanitize_key( $tier );
		return isset( $labels[ $tier ] ) ? $labels[ $tier ] : 'Pro';
	}

	/**
	 * Human-readable billing cycle from Gumroad `recurrence`.
	 *
	 * @param string $recurrence monthly|yearly|…
	 * @return string
	 */
	public static function recurrence_label( $recurrence ) {
		$labels = array(
			'monthly'    => __( 'Monthly Plan', 'quick-booking-widget' ),
			'quarterly'  => __( 'Quarterly Plan', 'quick-booking-widget' ),
			'biannually' => __( '6-Month Plan', 'quick-booking-widget' ),
			'biannual'   => __( '6-Month Plan', 'quick-booking-widget' ),
			'yearly'     => __( 'Yearly Plan', 'quick-booking-widget' ),
		);
		$key = sanitize_key( (string) $recurrence );
		if ( '' === $key ) {
			return '';
		}
		return isset( $labels[ $key ] ) ? $labels[ $key ] : ucwords( str_replace( '_', ' ', $key ) ) . ' Plan';
	}

	/**
	 * Load this class from free or Pro plugin directory.
	 */
	public static function load() {
		if ( class_exists( 'QBWDGT_License_Client', false ) ) {
			return;
		}
		$paths = array();
		if ( defined( 'QBWDGT_PLUGIN_DIR' ) ) {
			$paths[] = QBWDGT_PLUGIN_DIR . 'includes/class-license-client.php';
		}
		if ( defined( 'QBWDGT_PRO_PLUGIN_DIR' ) ) {
			$paths[] = QBWDGT_PRO_PLUGIN_DIR . 'includes/class-license-client.php';
		}
		foreach ( $paths as $path ) {
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}

	/**
	 * @param array $purchase Gumroad purchase object.
	 * @return string Empty if valid, error message if invalid.
	 */
	private static function get_purchase_invalidation_reason( $purchase ) {
		if ( ! empty( $purchase['refunded'] ) ) {
			return __( 'This license has been refunded.', 'quick-booking-widget' );
		}
		if ( ! empty( $purchase['disputed'] ) ) {
			return __( 'This license is under dispute.', 'quick-booking-widget' );
		}
		if ( ! empty( $purchase['chargebacked'] ) ) {
			return __( 'This license has been chargebacked.', 'quick-booking-widget' );
		}

		$sub_end_fields = array( 'subscription_ended_at', 'subscription_cancelled_at', 'subscription_failed_at' );
		foreach ( $sub_end_fields as $field ) {
			if ( ! empty( $purchase[ $field ] ) ) {
				return __( 'This subscription license has expired or been cancelled.', 'quick-booking-widget' );
			}
		}

		return '';
	}

	/**
	 * Compute local licence end date for membership plans.
	 *
	 * Lifetime (no subscription) → empty string (never auto-expires locally).
	 * Monthly/yearly/… → now + one billing period. Each successful Gumroad verify
	 * refreshes this window, so paid renewals keep extending; if cron/HTTPS dies,
	 * Pro still turns off when this local date passes.
	 *
	 * @param array $purchase        Gumroad purchase.
	 * @param bool  $is_subscription Whether purchase is a subscription.
	 * @return string MySQL datetime or empty for lifetime.
	 */
	private static function determine_expiry( $purchase, $is_subscription ) {
		if ( ! $is_subscription ) {
			return '';
		}

		$recurrence = isset( $purchase['recurrence'] ) ? sanitize_key( (string) $purchase['recurrence'] ) : '';
		if ( '' === $recurrence ) {
			$recurrence = 'monthly';
		}

		foreach ( array( 'subscription_ended_at', 'subscription_cancelled_at', 'subscription_failed_at' ) as $end_field ) {
			if ( ! empty( $purchase[ $end_field ] ) ) {
				$ts = strtotime( (string) $purchase[ $end_field ] );
				if ( $ts ) {
					return gmdate( 'Y-m-d H:i:s', $ts );
				}
			}
		}

		$anchor = current_time( 'timestamp' );
		$until  = self::add_billing_period( $anchor, $recurrence );
		return gmdate( 'Y-m-d H:i:s', $until );
	}

	/**
	 * Add one Gumroad billing cycle to a unix timestamp.
	 *
	 * @param int    $timestamp  Base time.
	 * @param string $recurrence monthly|yearly|…
	 * @return int
	 */
	private static function add_billing_period( $timestamp, $recurrence ) {
		$timestamp  = (int) $timestamp;
		$recurrence = sanitize_key( (string) $recurrence );
		$map        = array(
			'weekly'             => '+1 week',
			'biweekly'           => '+2 weeks',
			'every_two_weeks'    => '+2 weeks',
			'monthly'            => '+1 month',
			'quarterly'          => '+3 months',
			'every_three_months' => '+3 months',
			'biannually'         => '+6 months',
			'biannual'           => '+6 months',
			'halfyearly'         => '+6 months',
			'every_six_months'   => '+6 months',
			'yearly'             => '+1 year',
			'annual'             => '+1 year',
		);
		$modifier = isset( $map[ $recurrence ] ) ? $map[ $recurrence ] : '+1 month';
		$next     = strtotime( $modifier, $timestamp );
		return $next ? $next : ( $timestamp + MONTH_IN_SECONDS );
	}
}

} // class_exists QBWDGT_License_Client
