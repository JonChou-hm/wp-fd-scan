<?php
/**
 * Inboxy OTP User Login
 *
 * Handles WordPress user find/create/login with international phone support.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves a verified phone number to a WordPress user (or creates one),
 * logs them in under WP-SEC-002's role gate, and keeps the
 * "this plugin verified this number" marker honest against edits to
 * billing_phone (WP-SEC-003).
 */
class Inboxy_OTP_User_Login {

	/**
	 * Roles allowed to log in via phone-only OTP (WP-SEC-002).
	 * Anything else (administrator, shop_manager, editor, ...) is refused.
	 */
	const ALLOWED_ROLES = array( 'customer', 'subscriber' );

	/**
	 * Usermeta key holding a phone number this plugin itself verified.
	 *
	 * WP-SEC-003: this is the ONLY meta key the OTP flow is allowed to trust.
	 * It is written only after enrolment proves ownership through a successful
	 * OTP verification for that exact number — and cleared the moment the user
	 * changes their billing phone.
	 */
	const META_VERIFIED_PHONE = '_inboxy_otp_bound_phone';

	/** Old releases could assign this key from editable billing information. */
	const LEGACY_VERIFIED_PHONE = 'inboxy_verified_phone';

	/**
	 * Register the hooks that keep META_VERIFIED_PHONE honest.
	 *
	 * Called once from the main plugin file. Safe to call more than once.
	 */
	public static function init_hooks() {
		add_action( 'added_user_meta', array( __CLASS__, 'on_user_meta_changed' ), 10, 4 );
		add_action( 'updated_user_meta', array( __CLASS__, 'on_user_meta_changed' ), 10, 4 );
		add_action( 'deleted_user_meta', array( __CLASS__, 'on_user_meta_deleted' ), 10, 3 );
	}

	/**
	 * Drop the verified-phone marker whenever billing_phone changes to
	 * something else.
	 *
	 * WP-SEC-003: billing_phone is user-editable from WooCommerce My Account.
	 * A verified marker that survived an edit would be a claim about a number
	 * the user may no longer control — and, worse, could be pointed at someone
	 * else's number. Editing the billing phone therefore always costs the
	 * marker; the next OTP for the new number re-earns it.
	 *
	 * @param int    $meta_id    ID of the row in wp_usermeta that changed; unused, required only to match the added_user_meta/updated_user_meta signature.
	 * @param int    $user_id    ID of the user whose meta changed.
	 * @param string $meta_key   Meta key that changed; only 'billing_phone' is acted on.
	 * @param mixed  $meta_value New value of the meta key.
	 */
	public static function on_user_meta_changed( $meta_id, $user_id, $meta_key, $meta_value ) {
		if ( 'billing_phone' !== $meta_key ) {
			return;
		}

		$verified = get_user_meta( $user_id, self::META_VERIFIED_PHONE, true );
		if ( '' === $verified || null === $verified ) {
			return;
		}

		$new_digits      = preg_replace( '/\D/', '', (string) $meta_value );
		$parts           = explode( ':', (string) $verified );
		$verified_digits = preg_replace( '/\D/', '', end( $parts ) );

		if ( $new_digits !== $verified_digits ) {
			delete_user_meta( $user_id, self::META_VERIFIED_PHONE );
		}
	}

	/**
	 * Deleting billing_phone also drops the marker.
	 *
	 * @param array  $meta_ids IDs of the deleted wp_usermeta rows; unused, required only to match the deleted_user_meta signature.
	 * @param int    $user_id  ID of the user whose meta was deleted.
	 * @param string $meta_key Meta key that was deleted; only 'billing_phone' is acted on.
	 */
	public static function on_user_meta_deleted( $meta_ids, $user_id, $meta_key ) {
		if ( 'billing_phone' !== $meta_key ) {
			return;
		}
		delete_user_meta( $user_id, self::META_VERIFIED_PHONE );
	}

	/**
	 * Multisite users share a usermeta table. A binding belongs to the store
	 * that actually verified the number.
	 *
	 * @param string $phone International phone spelling.
	 * @return string Local or site-qualified binding.
	 */
	public static function bound_value( $phone ) {
		return is_multisite() ? get_current_blog_id() . ':' . $phone : $phone;
	}

	/** Guest registration follows the store and, when applicable, network policy. */
	public static function registration_allowed() {
		if ( 'yes' !== get_option( 'woocommerce_enable_myaccount_registration' ) ) {
			return false;
		}
		return ! is_multisite() || (
			1 === count(
				get_networks(
					array(
						'fields' => 'ids',
						'number' => 2,
					)
				)
			) &&
			in_array( get_site_option( 'registration' ), array( 'user', 'all' ), true )
		);
	}

	/**
	 * Find an existing WP user by phone number.
	 *
	 * WP-SEC-002: matching is EXACT on the normalized number. The verified
	 * phone arrives in full international digits (e.g. 201012345678); the
	 * plugin stores it as '+<digits>'. Only those two exact spellings of the
	 * same number are matched — no last-10/last-9/leading-zero fuzzing.
	 *
	 * Only a binding made after proving both account and phone ownership can
	 * identify an account. A legacy claim requires standard account sign-in.
	 *
	 * @param string $phone Phone number to resolve, international format, e.g. 201012345678.
	 * @return WP_User|WP_Error|null A safely bound user, an error for a legacy or ambiguous match, or null for a new number.
	 */
	public function find_user_by_phone( $phone ) {
		$digits = preg_replace( '/\D/', '', $phone );

		if ( '' === $digits ) {
			return null;
		}

		$variants = array( $digits, '+' . $digits );

		$verified_ids = $this->user_ids_by_meta( self::META_VERIFIED_PHONE, array_map( array( __CLASS__, 'bound_value' ), $variants ) );
		if ( count( $verified_ids ) === 1 ) {
			return get_user_by( 'ID', $verified_ids[0] );
		}
		if ( count( $verified_ids ) > 1 ) {
			// Should be unreachable — only this plugin writes the key, and it
			// writes one number per user. Fail closed rather than guess.
			return new WP_Error(
				'inboxy_otp_ambiguous_phone',
				'Multiple accounts carry this verified phone number.'
			);
		}

		if ( $this->user_ids_by_meta( self::LEGACY_VERIFIED_PHONE, $variants ) || $this->user_ids_by_meta( 'billing_phone', $variants ) ) {
			return new WP_Error( 'inboxy_otp_account_signin_required' );
		}

		return null;
	}

	/**
	 * Whether a matched user is eligible for phone-only OTP login.
	 *
	 * WP-SEC-002 role gate: every role the user holds must be in the
	 * allowlist. A user with zero roles, or any role/capability beyond
	 * customer/subscriber, is refused — fail closed.
	 *
	 * @param WP_User $user Candidate matched by find_user_by_phone().
	 * @return bool True if every role the user holds is in self::ALLOWED_ROLES.
	 */
	public function user_can_otp_login( $user ) {
		if ( ! ( $user instanceof WP_User ) || empty( $user->roles ) ) {
			return false;
		}

		foreach ( (array) $user->roles as $role ) {
			if ( ! in_array( $role, self::ALLOWED_ROLES, true ) ) {
				return false;
			}
		}

		if ( ! empty( $user->spam ) || ! empty( $user->deleted ) ) {
			return false;
		}
		if ( is_multisite() ) {
			// WordPress sessions are shared across the network. Use standard
			// sign-in for multi-store users and network administrators.
			$sites = get_blogs_of_user( $user->ID, true );
			if ( 1 !== count( $sites ) || ! isset( $sites[ get_current_blog_id() ] ) || is_super_admin( $user->ID )
				|| 1 !== count(
					get_networks(
						array(
							'fields' => 'ids',
							'number' => 2,
						)
					)
				) ) {
				return false;
			}
		}

		$allowed = array_merge( self::ALLOWED_ROLES, array( 'read', 'level_0' ) );
		return ! array_diff( array_keys( array_filter( $user->allcaps ) ), $allowed );
	}

	/**
	 * Serialize signup and linking for one phone across sites sharing usermeta.
	 *
	 * @param string  $digits Verified international phone.
	 * @param string  $name Shopper's name for guest registration.
	 * @param WP_User $account Authenticated account for explicit linking, or null for signup.
	 * @return WP_User|WP_Error Account or failure.
	 */
	public function enrol_verified_phone( $digits, $name, $account = null ) {
		global $wpdb;

		$lock = 'inboxy_otp_' . substr( hash( 'sha256', $wpdb->usermeta . ':' . $digits ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) {
			return new WP_Error( 'inboxy_otp_busy' );
		}

		try {
			if ( null !== $account ) {
				$owners = $this->user_ids_by_meta( self::META_VERIFIED_PHONE, array( self::bound_value( '+' . $digits ), self::bound_value( $digits ) ) );
				if ( ! $this->user_can_otp_login( $account ) || array_diff( $owners, array( $account->ID ) ) ) {
					return new WP_Error( 'inboxy_otp_cannot_link' );
				}
				$expected = self::bound_value( '+' . $digits );
				update_user_meta( $account->ID, self::META_VERIFIED_PHONE, $expected );
				return get_user_meta( $account->ID, self::META_VERIFIED_PHONE, true ) === $expected ? $account : new WP_Error( 'inboxy_otp_cannot_link' );
			}

			if ( ! self::registration_allowed() || null !== $this->find_user_by_phone( $digits ) ) {
				return new WP_Error( 'inboxy_otp_account_signin_required' );
			}

			return $this->create_customer_with_name( $digits, $name );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Create a new WooCommerce customer with phone and name.
	 *
	 * @param string $phone Verified phone number, international digits, e.g. 201012345678.
	 * @param string $name  Shopper-supplied full name, split on the first space into first/last.
	 * @return WP_User|WP_Error The newly created customer or an error.
	 */
	private function create_customer_with_name( $phone, $name ) {
		$digits = preg_replace( '/\D/', '', $phone );

		// Use international format for storage.
		$display_phone = '+' . $digits;

		// Split name into first/last.
		$name_parts = explode( ' ', trim( $name ), 2 );
		$first_name = $name_parts[0];
		$last_name  = isset( $name_parts[1] ) ? $name_parts[1] : '';

		// No invented email address for a phone-only account. The customer
		// can add a real recovery address in their WooCommerce account.
		$user_id = wp_insert_user(
			array(
				'user_login'   => 'customer_' . wp_generate_uuid4(),
				'user_pass'    => wp_generate_password( 32 ),
				'role'         => 'customer',
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => trim( $name ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		// Bind before adding billing data. If storage fails, roll back only
		// the customer created by this request while still holding the lock.
		$expected = self::bound_value( $display_phone );
		update_user_meta( $user_id, self::META_VERIFIED_PHONE, $expected );
		if ( get_user_meta( $user_id, self::META_VERIFIED_PHONE, true ) !== $expected ) {
			if ( is_multisite() ) {
				wpmu_delete_user( $user_id );
			} else {
				if ( ! function_exists( 'wp_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/user.php';
				}
				wp_delete_user( $user_id );
			}
			return new WP_Error( 'inboxy_otp_cannot_link' );
		}
		update_user_meta( $user_id, 'billing_phone', $display_phone );
		update_user_meta( $user_id, 'billing_first_name', $first_name );
		update_user_meta( $user_id, 'billing_last_name', $last_name );
		return get_userdata( $user_id );
	}

	/**
	 * Log in an eligible customer whose phone binding has been verified.
	 *
	 * WP-SEC-002: refuses any user outside the role allowlist, and issues a
	 * session cookie only ($remember = false) — phone-only auth must never
	 * produce a long-lived 14-day cookie.
	 *
	 * @param WP_User $user Candidate matched by find_user_by_phone(), already checked by user_can_otp_login() internally.
	 * @return bool True if logged in, false if refused by the role gate.
	 */
	public function login_user( $user ) {
		if ( ! $this->user_can_otp_login( $user ) ) {
			return false;
		}

		/**
		 * Let the store's core WordPress account checks reject phone login.
		 *
		 * @since 2.1.2
		 */
		$checked = apply_filters( 'wp_authenticate_user', $user, '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core authentication hook.
		if ( headers_sent() || ! ( $checked instanceof WP_User ) || $user->ID !== $checked->ID ) {
			return false;
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false );
		/**
		 * This fires WordPress' own core `wp_login` action so other plugins
		 * (analytics, welcome emails, login-tracking) see an OTP login the
		 * same way they would see a password login; it does not declare a
		 * new hook.
		 *
		 * @since 2.0.0
		 */
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- "wp_login" is a WordPress core hook, not one this plugin defines.

		return true;
	}

	/**
	 * All distinct user IDs whose $meta_key exactly equals one of $variants.
	 *
	 * WP-SEC-003: deliberately NOT `LIMIT 1`. The old query took the oldest
	 * match and called it deterministic; determinism is not the property that
	 * matters here — uniqueness is. The caller needs to know a number maps to
	 * more than one account so it can refuse instead of picking a winner.
	 * LIMIT 2 is enough to answer "exactly one?" without scanning a whole
	 * duplicated set.
	 *
	 * @param string $meta_key Usermeta key to match, e.g. self::META_VERIFIED_PHONE or 'billing_phone'.
	 * @param array  $variants Exact meta values to match.
	 * @return int[] Up to 2 distinct user IDs; the cap is enough to answer "exactly one?" without scanning a whole duplicated set.
	 */
	private function user_ids_by_meta( $meta_key, $variants ) {
		global $wpdb;

		$rows = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT user_id FROM %i WHERE meta_key = %s AND meta_value IN (%s,%s) ORDER BY user_id ASC LIMIT 2',
				$wpdb->usermeta,
				$meta_key,
				$variants[0],
				$variants[1]
			)
		);

		return array_map( 'intval', (array) $rows );
	}
}
