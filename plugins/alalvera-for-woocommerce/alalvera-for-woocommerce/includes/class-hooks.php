<?php
/**
 * Hooks are hints. They only put an id in the dirty set (written once, at the
 * end of the request) and never call out. Correctness never depends on a hook
 * firing: the check and full runs find what hooks miss.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Hooks {

	/**
	 * Product ids collected during this request.
	 *
	 * @var int[]
	 */
	private static $ids = array();

	/**
	 * Whether the shutdown writer is registered.
	 *
	 * @var bool
	 */
	private static $armed = false;

	/**
	 * Register the hooks. On a store that is not connected they cost nothing.
	 */
	public static function init() {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'on_product' ), 10, 1 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_product' ), 10, 1 );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'on_variation' ), 10, 1 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'on_variation' ), 10, 1 );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'on_product' ), 10, 1 );
		add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'on_variation' ), 10, 1 );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'untrashed_post', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'save_post_page', array( __CLASS__, 'on_page' ), 10, 1 );
		// A store setting that changes what a price means: a full run.
		foreach ( array( 'woocommerce_currency', 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_tax_display_shop', 'woocommerce_default_customer_address', 'woocommerce_hide_out_of_stock_items' ) as $name ) {
			add_action( 'update_option_' . $name, array( __CLASS__, 'on_setting' ) );
		}
	}

	/**
	 * A product was saved.
	 *
	 * @param int $id Product id.
	 */
	public static function on_product( $id ) {
		self::mark( (int) $id );
	}

	/**
	 * A variation was saved: its parent is what we re-read.
	 *
	 * @param int $id Variation id.
	 */
	public static function on_variation( $id ) {
		$parent = function_exists( 'wp_get_post_parent_id' ) ? (int) wp_get_post_parent_id( (int) $id ) : 0;
		self::mark( $parent );
	}

	/**
	 * A post was trashed, restored or deleted.
	 *
	 * @param int $id Post id.
	 */
	public static function on_post( $id ) {
		self::from_post( (int) $id );
	}

	/**
	 * A post changed status.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 * @param object $post       Post.
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && is_object( $post ) && isset( $post->ID ) ) {
			self::from_post( (int) $post->ID );
		}
	}

	/**
	 * A page was saved: if it is one we named, a check run soon.
	 *
	 * @param int $id Page id.
	 */
	public static function on_page( $id ) {
		if ( ! Alalvera_WC_Options::connected() ) {
			return;
		}
		$values = Alalvera_WC_Settings::values();
		if ( in_array( (int) $id, array_map( 'intval', $values['pages'] ), true ) ) {
			Alalvera_WC_Sync::request_check_soon();
		}
	}

	/**
	 * A setting that changes what a price means.
	 */
	public static function on_setting() {
		if ( Alalvera_WC_Options::connected() ) {
			Alalvera_WC_Sync::request_full();
		}
	}

	/**
	 * Map a post id to the product it concerns.
	 *
	 * @param int $id Post id.
	 */
	private static function from_post( $id ) {
		if ( ! function_exists( 'get_post_type' ) ) {
			return;
		}
		$type = get_post_type( $id );
		if ( 'product' === $type ) {
			self::mark( $id );
		} elseif ( 'product_variation' === $type ) {
			self::mark( (int) wp_get_post_parent_id( $id ) );
		}
	}

	/**
	 * Remember an id; write once at shutdown. No outside call is made here.
	 *
	 * @param int $id Product id.
	 */
	private static function mark( $id ) {
		if ( $id <= 0 || '1' !== (string) get_option( Alalvera_WC_Options::CONNECTED, '0' ) ) {
			return;
		}
		self::$ids[ $id ] = $id;
		if ( ! self::$armed ) {
			self::$armed = true;
			add_action( 'shutdown', array( __CLASS__, 'flush' ) );
		}
	}

	/**
	 * Write the collected ids to the dirty set.
	 */
	public static function flush() {
		if ( empty( self::$ids ) ) {
			return;
		}
		$ids        = array_values( self::$ids );
		self::$ids  = array();
		self::$armed = false;
		Alalvera_WC_Sync::add_dirty( $ids );
	}
}
