<?php
/**
 * Sellers: sign-up from My Account, the store profile, approval.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seller helpers.
 */
class JVMK_Vendor {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_register_form', array( __CLASS__, 'register_fields' ) );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'register_validate' ), 10, 3 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'register_save' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'account_menu' ) );
		add_filter( 'woocommerce_get_endpoint_url', array( __CLASS__, 'account_menu_url' ), 10, 2 );
	}

	/**
	 * Is this user a seller (any status)?
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function is_vendor( $user_id ) {
		$user = get_userdata( (int) $user_id );
		return $user && in_array( JVMK_ROLE, (array) $user->roles, true );
	}

	/**
	 * May this seller sell right now (approved and not disabled)?
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function is_active( $user_id ) {
		return self::is_vendor( $user_id ) && 'active' === self::status( $user_id );
	}

	/**
	 * Status: pending | active | disabled.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function status( $user_id ) {
		$s = get_user_meta( (int) $user_id, 'jvmk_status', true );
		return in_array( $s, array( 'pending', 'active', 'disabled' ), true ) ? $s : 'pending';
	}

	/**
	 * Set the status.
	 *
	 * @param int    $user_id User.
	 * @param string $status  pending | active | disabled.
	 */
	public static function set_status( $user_id, $status ) {
		if ( in_array( $status, array( 'pending', 'active', 'disabled' ), true ) ) {
			$old = (string) get_user_meta( (int) $user_id, 'jvmk_status', true );
			update_user_meta( (int) $user_id, 'jvmk_status', $status );
			if ( $old !== $status ) {
				do_action( 'jvmk_vendor_status', (int) $user_id, $status, $old );
			}
		}
	}

	/**
	 * Store profile.
	 *
	 * @param int $user_id User.
	 * @return array
	 */
	public static function store( $user_id ) {
		$p = get_user_meta( (int) $user_id, 'jvmk_store', true );
		$p = is_array( $p ) ? $p : array();
		return wp_parse_args(
			$p,
			array(
				'name'     => '',
				'slug'     => '',
				'about'    => '',
				'phone'    => '',
				'logo'     => 0,
				'banner'   => 0,
				'policies' => '',
				'vacation' => 0,
				'seo_description' => '',
				'processing_days' => 0,
				'ship_first'      => '',  // seller shipping: first item ('' = use the site's shipping)
				'ship_extra'      => '',  // each extra item
				'free_over'       => '',  // free shipping from this subtotal
				'payout'   => array(
					'method'  => 'bank',
					'details' => '',
				),
			)
		);
	}

	/**
	 * Save the store profile (sanitized).
	 *
	 * @param int   $user_id User.
	 * @param array $in      Raw input.
	 * @return array|WP_Error The saved profile.
	 */
	public static function save_store( $user_id, $in ) {
		$cur  = self::store( $user_id );
		$name = sanitize_text_field( $in['name'] ?? $cur['name'] );
		if ( '' === $name ) {
			return new WP_Error( 'jvmk_name', __( 'Give your store a name.', 'joyvo-marketplace' ) );
		}
		$slug = sanitize_title( ! empty( $in['slug'] ) ? $in['slug'] : ( $cur['slug'] ? $cur['slug'] : $name ) );
		$own  = self::by_slug( $slug );
		if ( $own && (int) $own !== (int) $user_id ) {
			return new WP_Error( 'jvmk_slug', __( 'That store address is taken - try another.', 'joyvo-marketplace' ) );
		}
		$methods = (array) JVMK_Settings::get( 'methods' );
		$method  = sanitize_key( $in['payout_method'] ?? $cur['payout']['method'] );
		$store   = array(
			'name'     => $name,
			'slug'     => $slug,
			'about'    => wp_kses_post( $in['about'] ?? $cur['about'] ),
			'phone'    => sanitize_text_field( $in['phone'] ?? $cur['phone'] ),
			'logo'     => absint( $in['logo'] ?? $cur['logo'] ),
			'banner'   => absint( $in['banner'] ?? $cur['banner'] ),
			'policies' => wp_kses_post( $in['policies'] ?? $cur['policies'] ),
			'vacation' => 0,
			'seo_description' => sanitize_text_field( $in['seo_description'] ?? $cur['seo_description'] ),
			'processing_days' => min( 60, absint( $in['processing_days'] ?? $cur['processing_days'] ) ),
			'ship_first'      => $cur['ship_first'],
			'ship_extra'      => $cur['ship_extra'],
			'free_over'      => $cur['free_over'],
			'payout'   => array(
				'method'  => in_array( $method, $methods, true ) ? $method : ( $methods ? $methods[0] : 'bank' ),
				'details' => sanitize_textarea_field( $in['payout_details'] ?? $cur['payout']['details'] ),
			),
		);
		$store = (array) apply_filters( 'jvmk_store_save', $store, $in, $cur );   // Pro: vacation mode, the seller's shipping rates
		update_user_meta( (int) $user_id, 'jvmk_store', $store );
		update_user_meta( (int) $user_id, 'jvmk_slug', $slug );
		return $store;
	}

	/**
	 * A money field, or '' when left blank.
	 *
	 * @param mixed $v Raw.
	 * @return string
	 */
	private static function money_or_blank( $v ) {
		$v = trim( (string) $v );
		return '' === $v ? '' : (string) max( 0, (float) wc_format_decimal( $v ) );
	}

	/**
	 * Seller id for a store slug.
	 *
	 * @param string $slug Slug.
	 * @return int
	 */
	public static function by_slug( $slug ) {
		$users = get_users(
			array(
				'meta_key'   => 'jvmk_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => sanitize_title( $slug ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		return $users ? (int) $users[0] : 0;
	}

	/**
	 * Public store URL.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function store_url( $user_id ) {
		$s = self::store( $user_id );
		return $s['slug'] ? home_url( '/' . JVMK_Settings::get( 'store_base' ) . '/' . $s['slug'] . '/' ) : '';
	}

	/**
	 * Store name, or the user's display name.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function store_name( $user_id ) {
		$s = self::store( $user_id );
		if ( $s['name'] ) {
			return $s['name'];
		}
		$u = get_userdata( (int) $user_id );
		return $u ? $u->display_name : '';
	}

	/**
	 * Commission rate (percent) for a seller: the marketplace default (Pro: their own).
	 *
	 * @param int $user_id User.
	 * @return float
	 */
	public static function rate( $user_id ) {
		return (float) apply_filters( 'jvmk_seller_rate', (float) JVMK_Settings::get( 'commission' ), (int) $user_id );   // Pro: the seller's own rate
	}

	/**
	 * Make a user a seller.
	 *
	 * @param int    $user_id User.
	 * @param string $store   Store name.
	 */
	public static function make_vendor( $user_id, $store ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user || self::is_vendor( $user_id ) ) {
			return; // an existing seller keeps their status and store - only the marketplace admin changes them
		}
		$user->add_role( JVMK_ROLE );
		self::set_status( $user_id, JVMK_Settings::get( 'require_approval' ) ? 'pending' : 'active' );
		self::save_store( $user_id, array( 'name' => $store ) );
		do_action( 'jvmk_vendor_registered', (int) $user_id );
	}

	/**
	 * "I want to sell" on the WooCommerce registration form.
	 */
	public static function register_fields() {
		?>
		<p class="form-row form-row-wide jvmk-register">
			<label><input type="checkbox" name="jvmk_is_vendor" value="1" <?php checked( ! empty( $_POST['jvmk_is_vendor'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing ?> /> <?php esc_html_e( 'I want to sell on this marketplace', 'joyvo-marketplace' ); ?></label>
		</p>
		<p class="form-row form-row-wide jvmk-register">
			<label for="jvmk_store_name"><?php esc_html_e( 'Store name', 'joyvo-marketplace' ); ?></label>
			<input type="text" class="input-text" name="jvmk_store_name" id="jvmk_store_name" value="<?php echo esc_attr( sanitize_text_field( wp_unslash( $_POST['jvmk_store_name'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing ?>" />
		</p>
		<?php
	}

	/**
	 * A seller needs a store name.
	 *
	 * @param WP_Error $errors   Errors.
	 * @param string   $username Username.
	 * @param string   $email    Email.
	 * @return WP_Error
	 */
	public static function register_validate( $errors, $username, $email ) {
		// WooCommerce verified its own registration nonce before this filter runs.
		if ( ! empty( $_POST['jvmk_is_vendor'] ) && '' === trim( sanitize_text_field( wp_unslash( $_POST['jvmk_store_name'] ?? '' ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$errors->add( 'jvmk_store_name', __( 'Please give your store a name.', 'joyvo-marketplace' ) );
		}
		return $errors;
	}

	/**
	 * Save the seller on registration.
	 *
	 * @param int $customer_id New user.
	 */
	public static function register_save( $customer_id ) {
		if ( ! empty( $_POST['jvmk_is_vendor'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::make_vendor( $customer_id, sanitize_text_field( wp_unslash( $_POST['jvmk_store_name'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	/**
	 * "Seller dashboard" in My Account for sellers.
	 *
	 * @param array $items Menu.
	 * @return array
	 */
	public static function account_menu( $items ) {
		if ( self::is_vendor( get_current_user_id() ) ) {
			$out = array();
			foreach ( $items as $k => $v ) {
				$out[ $k ] = $v;
				if ( 'dashboard' === $k ) {
					$out['jvmk-seller'] = __( 'Seller dashboard', 'joyvo-marketplace' );
				}
			}
			return $out;
		}
		return $items;
	}

	/**
	 * Point the menu item at the dashboard page.
	 *
	 * @param string $url      URL.
	 * @param string $endpoint Endpoint.
	 * @return string
	 */
	public static function account_menu_url( $url, $endpoint ) {
		if ( 'jvmk-seller' === $endpoint ) {
			$page = (int) get_option( 'jvmk_dashboard_page' );
			return $page ? get_permalink( $page ) : $url;
		}
		return $url;
	}
}
