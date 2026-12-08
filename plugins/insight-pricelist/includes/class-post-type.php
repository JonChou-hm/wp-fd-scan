<?php
/**
 * Price list post type.
 *
 * @package InsightPricelist
 */

namespace InsightPricelist;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Post_Type {
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'use_classic_editor' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	public static function register() {
		register_post_type(
			Data::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Price lists', 'insight-pricelist' ),
					'singular_name'      => __( 'Price list', 'insight-pricelist' ),
					'menu_name'          => __( 'Insight Pricelist', 'insight-pricelist' ),
					'add_new'            => __( 'Add new', 'insight-pricelist' ),
					'add_new_item'       => __( 'Add price list', 'insight-pricelist' ),
					'edit_item'          => __( 'Edit price list', 'insight-pricelist' ),
					'new_item'           => __( 'New price list', 'insight-pricelist' ),
					'search_items'       => __( 'Search price lists', 'insight-pricelist' ),
					'not_found'          => __( 'No price lists found.', 'insight-pricelist' ),
					'not_found_in_trash' => __( 'No price lists found in Trash.', 'insight-pricelist' ),
					'all_items'          => __( 'All price lists', 'insight-pricelist' ),
					'item_published'     => __( 'Price list published.', 'insight-pricelist' ),
					'item_updated'       => __( 'Price list updated.', 'insight-pricelist' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'menu_icon'           => 'dashicons-list-view',
				'menu_position'       => 26,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'supports'            => array( 'title' ),
			)
		);
	}

	public static function use_classic_editor( $use, $post_type ) {
		if ( Data::POST_TYPE === $post_type ) {
			return false;
		}
		return $use;
	}

	public static function title_placeholder( $text, $post ) {
		if ( $post instanceof \WP_Post && Data::POST_TYPE === $post->post_type ) {
			return __( 'List name', 'insight-pricelist' );
		}
		return $text;
	}
}
