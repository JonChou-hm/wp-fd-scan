<?php
/**
 * Custom Post Type for Order Bump Offers.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OfferPostType
 */
class OfferPostType {

	/**
	 * Post type identifier.
	 */
	const POST_TYPE = 'boostbump_offer';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'set_custom_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_custom_columns' ), 10, 2 );
	}

	/**
	 * Register the custom post type.
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => _x( 'Order Bumps', 'Post type general name', 'boostbump-for-woocommerce' ),
			'singular_name'      => _x( 'Order Bump', 'Post type singular name', 'boostbump-for-woocommerce' ),
			'menu_name'          => _x( 'BoostBump', 'Admin Menu text', 'boostbump-for-woocommerce' ),
			'name_admin_bar'     => _x( 'Order Bump', 'Add New on Toolbar', 'boostbump-for-woocommerce' ),
			'add_new'            => __( 'Add New Bump', 'boostbump-for-woocommerce' ),
			'add_new_item'       => __( 'Add New Order Bump', 'boostbump-for-woocommerce' ),
			'new_item'           => __( 'New Order Bump', 'boostbump-for-woocommerce' ),
			'edit_item'          => __( 'Edit Order Bump', 'boostbump-for-woocommerce' ),
			'view_item'          => __( 'View Order Bump', 'boostbump-for-woocommerce' ),
			'all_items'          => __( 'All Offers', 'boostbump-for-woocommerce' ),
			'search_items'       => __( 'Search Offers', 'boostbump-for-woocommerce' ),
			'not_found'          => __( 'No order bumps found.', 'boostbump-for-woocommerce' ),
			'not_found_in_trash' => __( 'No order bumps found in Trash.', 'boostbump-for-woocommerce' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'query_var'          => false,
			'rewrite'            => false,
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => 56, // Just below WooCommerce.
			'menu_icon'          => 'dashicons-money-alt',
			'supports'           => array( 'title' ),
			'show_in_rest'       => false,
		);

		register_post_type( self::POST_TYPE, $args );
	}

	/**
	 * Define custom list table columns.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function set_custom_columns( $columns ) {
		$new_columns = array(
			'cb'       => $columns['cb'],
			'title'    => __( 'Offer Title', 'boostbump-for-woocommerce' ),
			'status'   => __( 'Status', 'boostbump-for-woocommerce' ),
			'product'  => __( 'Target Product', 'boostbump-for-woocommerce' ),
			'discount' => __( 'Discount', 'boostbump-for-woocommerce' ),
			'position' => __( 'Placement', 'boostbump-for-woocommerce' ),
			'date'     => $columns['date'],
		);
		return $new_columns;
	}

	/**
	 * Render custom column content.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function render_custom_columns( $column, $post_id ) {
		switch ( $column ) {
			case 'status':
				$status = get_post_meta( $post_id, '_boostbump_status', true );
				if ( 'active' === $status || empty( $status ) ) {
					echo '<span class="boostbump-badge boostbump-badge-success">' . esc_html__( 'Active', 'boostbump-for-woocommerce' ) . '</span>';
				} else {
					echo '<span class="boostbump-badge boostbump-badge-paused">' . esc_html__( 'Paused', 'boostbump-for-woocommerce' ) . '</span>';
				}
				break;

			case 'product':
				$product_id = absint( get_post_meta( $post_id, '_boostbump_product_id', true ) );
				$product    = $product_id ? wc_get_product( $product_id ) : false;
				if ( $product ) {
					$img = $product->get_image( array( 36, 36 ) );
					echo '<div class="boostbump-product-col">' . wp_kses_post( $img ) . ' <strong>' . esc_html( $product->get_name() ) . '</strong> (' . wp_kses_post( $product->get_price_html() ) . ')</div>';
				} else {
					echo '<span class="boostbump-text-muted">' . esc_html__( 'No product selected', 'boostbump-for-woocommerce' ) . '</span>';
				}
				break;

			case 'discount':
				$type  = get_post_meta( $post_id, '_boostbump_discount_type', true );
				$value = get_post_meta( $post_id, '_boostbump_discount_value', true );

				// A "No discount" offer can still have an old amount saved from before the type was switched.
				if ( 'none' === $type || empty( $value ) || floatval( $value ) <= 0.0 ) {
					echo esc_html__( 'No discount', 'boostbump-for-woocommerce' );
				} elseif ( 'percent' === $type ) {
					echo '<strong>' . esc_html( $value ) . '% ' . esc_html__( 'OFF', 'boostbump-for-woocommerce' ) . '</strong>';
				} else {
					echo '<strong>' . wp_kses_post( wc_price( $value ) ) . ' ' . esc_html__( 'OFF', 'boostbump-for-woocommerce' ) . '</strong>';
				}
				break;

			case 'position':
				$position = get_post_meta( $post_id, '_boostbump_position', true );
				$labels   = array(
					'before_submit'      => __( 'Above "Place Order" Button', 'boostbump-for-woocommerce' ),
					'after_order_review' => __( 'Below Order Summary', 'boostbump-for-woocommerce' ),
					'after_billing'      => __( 'Below Billing Fields', 'boostbump-for-woocommerce' ),
				);
				echo esc_html( isset( $labels[ $position ] ) ? $labels[ $position ] : $labels['before_submit'] );
				break;
		}
	}
}
