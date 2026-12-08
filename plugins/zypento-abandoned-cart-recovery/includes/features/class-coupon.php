<?php
/**
 * The file that defines the core plugin class
 *
 * @link       http://zypento.com
 * @since      1.0.0
 *
 * @package    zypento
 * @subpackage zypento/includes
 */

namespace Zypento_Abandoned_Cart\Features;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * @since      1.0.0
 * @package    zypento
 * @subpackage zypento/includes
 * @author     Zypento <dev@zypento.com>
 */
class Coupon {


	/**
	 * Stores the coupon code for zypento.
	 *
	 * @var string
	 */
	private $zypento_ac_coupon_code;

	/**
	 * The name of the coupon database table.
	 *
	 * @var string
	 */
	private static $table;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {

		global $wpdb;
		self::$table = $wpdb->prefix . 'zypento_ac_coupon';

		$this->zypento_ac_coupon_code = 'zypento_ac_coupon';

		add_action( 'init', array( $this, 'log_discount' ) );
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'apply_discount' ) );

	}

	/**
	 * Create database tables for storing locations.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public static function create_db_tables() {

		global $wpdb;
		$table_name = self::$table;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Check if the zypento_ac_coupon table already exists.
		$table_exists = wp_cache_get( 'zypento_ac_coupon_table_exists' );

		if ( false === $table_exists ) {
			$table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
			wp_cache_set( 'zypento_ac_coupon_table_exists', $table_exists );
		}

		if ( ! $table_exists ) {

			$charset_collate = $wpdb->get_charset_collate();

			$sql = "CREATE TABLE $table_name (
                id INT AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(32) NOT NULL,
                coupon_type VARCHAR(16) NOT NULL,
                fixed VARCHAR(32) DEFAULT NULL,
                coupon_percentage VARCHAR(3) DEFAULT NULL,
                cart_min VARCHAR(32) DEFAULT NULL,
                cart_max VARCHAR(32) DEFAULT NULL,
                percentage_max VARCHAR(32) DEFAULT NULL,
                UNIQUE KEY code (code)
            ) $charset_collate;";

			dbDelta( $sql );

		}

	}


	/**
	 * Adds a new coupon to the database.
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Reference to the data array for response.
	 * @param mixed $value Coupon details and configuration.
	 * @return bool|void Returns false on error, nothing on success.
	 */
	public function add( &$data, $value ) {

		global $wpdb, $zypento_ac_objects;
		$table_name = self::$table;

		if ( ! is_array( $value ) || ! array_key_exists( 'coupon', $value ) || ! array_key_exists( 'details', $value['coupon'] ) || ! array_key_exists( 'type', $value['coupon'] ) || ! in_array( $value['coupon']['type'], array( 'fixed', 'percentage' ), true ) ) {

			$data['data']['error'][] = esc_html__( 'Line#93', 'zypento-abandoned-cart-recovery' );
			return false;

		}

		$code              = sanitize_text_field( $zypento_ac_objects['utilities']->random_key( 32 ) );
		$coupon_type       = sanitize_text_field( $value['coupon']['type'] );
		$fixed             = '';
		$coupon_percentage = '';
		$cart_min          = '';
		$cart_max          = '';
		$percentage_max    = '';

		if ( 'fixed' === $value['coupon']['type'] && ( ! array_key_exists( 'details', $value['coupon'] ) || '' === $value['coupon']['details'] ) ) {

			$data['data']['error'][] = esc_html__( 'Line#108', 'zypento-abandoned-cart-recovery' );
			return false;

		}

		if ( 'percentage' === $value['coupon']['type'] && ( ! array_key_exists( 'details', $value['coupon'] ) || ! is_array( $value['coupon']['details'] ) || ! array_key_exists( 'rate', $value['coupon']['details'] ) || ! array_key_exists( 'max', $value['coupon']['details'] ) ) ) {

			$data['data']['error'][] = esc_html__( 'Line#115', 'zypento-abandoned-cart-recovery' );
			return false;

		}

		if ( 'fixed' === $value['coupon']['type'] ) {
			$fixed = sanitize_text_field( $value['coupon']['details'] );
		}

		if ( 'percentage' === $value['coupon']['type'] ) {
			$coupon_percentage = sanitize_text_field( $value['coupon']['details']['rate'] );
			$percentage_max    = sanitize_text_field( $value['coupon']['details']['max'] );
		}

		if ( array_key_exists( 'cart', $value ) && array_key_exists( 'min', $value['cart'] ) && array_key_exists( 'min', $value['cart'] ) ) {

			$cart_min = sanitize_text_field( $value['cart']['min'] );

		}

		if ( array_key_exists( 'cart', $value ) && array_key_exists( 'max', $value['cart'] ) && array_key_exists( 'max', $value['cart'] ) ) {

			$cart_max = sanitize_text_field( $value['cart']['max'] );

		}

		$coupon_data = array(
			'code'              => $code,
			'coupon_type'       => $coupon_type,
			'fixed'             => $fixed,
			'coupon_percentage' => $coupon_percentage,
			'cart_min'          => $cart_min,
			'cart_max'          => $cart_max,
			'percentage_max'    => $percentage_max,
		);

		// Define the format for each column.
		$format = array(
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
		);

		// Insert the data.
		$wpdb->insert( $table_name, $coupon_data, $format );

		if ( ! $wpdb->last_error ) {

			$data['data']['data']['coupon'] = $code;
			$data['data']['reason']         = '';
			$data['result']                 = true;

		} else {

			$data['data']['error']['reason'] = esc_html( $wpdb->last_error );

		}

	}



	/**
	 * Logs the discount code from the request into a cookie.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function log_discount() {

		$site_path = wp_parse_url( site_url(), PHP_URL_PATH );
		if ( ! $site_path ) {
			$site_path = '/';
		}

		$cookie_name = $this->zypento_ac_coupon_code;

		if ( ! isset( $_REQUEST['zypento_ac_code'] ) ) {
			return;
		}

		$cookie_value = sanitize_text_field( wp_unslash( $_REQUEST['zypento_ac_code'] ) );
		setcookie( $cookie_name, $cookie_value, time() + ( 30 * DAY_IN_SECONDS ), $site_path );

		// Recovery-link click. Ping Zypento so the Reports tab timeline
		// shows the click as an event. The platform looks the token
		// up in recovery_message_links to identify which specific
		// email was clicked (works cross-device — no session cookie
		// required because the token is self-identifying). The
		// session_id cookie (if present) is forwarded as a fallback
		// hint for legacy emails that don't yet carry a token.
		//
		// Fire-and-forget — failure must not break the customer's
		// landing flow.
		global $zypento_ac_objects;

		$token = isset( $_REQUEST['zypento_ac_t'] )
			? sanitize_text_field( wp_unslash( $_REQUEST['zypento_ac_t'] ) )
			: '';

		$session_id = isset( $_COOKIE['zypento_ac_session_id'] )
			? sanitize_text_field( wp_unslash( $_COOKIE['zypento_ac_session_id'] ) )
			: '';

		// Only ping when we have a token to identify the email. The
		// cart-wide cookie-driven stamp path is retired — old emails
		// without a token will silently miss click tracking, which is
		// fine since nothing in flight needs the old semantics.
		if ( '' !== $token && isset( $zypento_ac_objects['zypento'] ) ) {
			$zypento_ac_objects['zypento']->link_clicked( $token, $session_id, $cookie_value );
		}

	}

	/**
	 * Applies a custom discount to the WooCommerce cart.
	 *
	 * @since 1.0.0
	 * @param WC_Cart $cart The WooCommerce cart object.
	 * @return void
	 */
	public function apply_discount( $cart ) {

		$cookie_name = $this->zypento_ac_coupon_code;
		$code        = '';
		$subtotal    = $cart->get_cart_contents_total();

		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		if ( ! isset( $_REQUEST['zypento_ac_code'] ) || ! isset( $_COOKIE[ $cookie_name ] ) ) {
			return;
		}

		if ( isset( $_COOKIE[ $cookie_name ] ) ) {

			$code = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );

		}

		if ( isset( $_REQUEST['zypento_ac_code'] ) ) {
			$code = sanitize_text_field( wp_unslash( $_REQUEST['zypento_ac_code'] ) );
		}

		$coupon_details = $this->fetch_code_details( $code );

		if ( ! $coupon_details ) {
			return;
		}

		$discount = $this->calculate_discount( $subtotal, $coupon_details );

		if ( ! $discount ) {
			return;
		}

		if ( $discount > 0 ) {
			$cart->add_fee( __( 'Custom Discount', 'zypento-abandoned-cart-recovery' ), -$discount );
		}

	}


	/**
	 * Fetches coupon details from the database by code.
	 *
	 * @since 1.0.0
	 * @param string $code The coupon code to look up.
	 * @return array|false Associative array of coupon details if found, false otherwise.
	 */
	private function fetch_code_details( $code ) {

		global $wpdb;
		$table_name = self::$table;

		if ( empty( $code ) ) {
			return false;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . esc_sql( $table_name ) . ' WHERE code = %s',
				$code
			),
			ARRAY_A
		);

		// Example: Accessing the row data.
		if ( $row ) {
			return $row;
		}

		return false;

	}


	/**
	 * Calculates the discount amount based on the subtotal and coupon details.
	 *
	 * @since 1.0.0
	 * @param float $subtotal The cart subtotal.
	 * @param array $coupon_details The details of the coupon.
	 * @return float|false The discount amount or false on failure.
	 */
	private function calculate_discount( $subtotal, $coupon_details ) {

		if ( ! is_array( $coupon_details ) ) {
			return false;
		}

		$required = array(
			'code',
			'coupon_type',
			'fixed',
			'coupon_percentage',
			'cart_min',
			'cart_max',
			'percentage_max',
		);

		$missing = array_diff_key(
			array_flip( $required ),
			$coupon_details
		);

		if ( ! empty( $missing ) ) {
			return false;
		}

		if ( $coupon_details['cart_min'] > $subtotal ) {
			return false;
		}

		if ( 'fixed' === $coupon_details['coupon_type'] ) {
			return (float) $coupon_details['fixed'];
		}

		$percentage = (float) $coupon_details['coupon_percentage'];

		if ( ! $percentage ) {
			return false;
		}

		$percentage_amount = ( $subtotal * $percentage ) / 100;

		$percentage_max = (float) $coupon_details['percentage_max'];

		if ( ! $percentage_max ) {
			return $percentage_amount;
		}

		if ( $percentage_max < $percentage_amount ) {
			return $percentage_max;
		}

		return $percentage_amount;

	}

}
