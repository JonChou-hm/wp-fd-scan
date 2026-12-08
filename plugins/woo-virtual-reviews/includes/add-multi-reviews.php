<?php
/**
 * Created by PhpStorm.
 * User: Administrator
 * Date: 08/11/2018
 * Time: 10:15 SA
 */

namespace WooVR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Add_Multi_Reviews {

	protected static $instance = null;

	public function __construct() {
		add_filter( 'manage_edit-product_columns', array( $this, 'change_columns_filter' ), 20 );
		add_action( 'manage_posts_custom_column', array( $this, 'show_virtual_review_count' ), 10, 2 );
		add_filter( 'manage_edit-product_sortable_columns', array( $this, 'my_sortable_cake_column' ) );
		add_action( 'pre_get_posts', array( $this, 'my_slice_orderby' ) );
	}

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function change_columns_filter( $columns ) {
		$columns['wvr_rating'] = esc_html__( 'Rating', 'woo-virtual-reviews' );

		return $columns;
	}

	public function show_virtual_review_count( $column_name, $pid ) {
		if ( 'wvr_rating' !== $column_name ) {
			return;
		}

		echo esc_html( get_post_meta( absint( $pid ), '_wc_average_rating', true ) );
	}

	public function my_sortable_cake_column( $columns ) {
		$columns['wvr_rating'] = 'wvr_rating';

		return $columns;
	}

	public function my_slice_orderby( $query ) {
		if ( ! is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return;
		}

		if ( 'wvr_rating' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_wc_average_rating' );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}
}
