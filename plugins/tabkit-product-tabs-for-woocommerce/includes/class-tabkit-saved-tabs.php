<?php
/**
 * Saved (reusable) tabs stored as a private custom post type.
 *
 * @package TabKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the saved tab post type.
 */
class TabKit_Saved_Tabs {

	const POST_TYPE = 'tabkit_saved_tab';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the post type (shown under Products menu).
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Saved Tabs', 'tabkit-product-tabs-for-woocommerce' ),
					'singular_name' => __( 'Saved Tab', 'tabkit-product-tabs-for-woocommerce' ),
					'menu_name'     => __( 'Saved Tabs', 'tabkit-product-tabs-for-woocommerce' ),
					'add_new'       => __( 'Add saved tab', 'tabkit-product-tabs-for-woocommerce' ),
					'add_new_item'  => __( 'Add saved tab', 'tabkit-product-tabs-for-woocommerce' ),
					'edit_item'     => __( 'Edit saved tab', 'tabkit-product-tabs-for-woocommerce' ),
					'not_found'     => __( 'No saved tabs yet.', 'tabkit-product-tabs-for-woocommerce' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=product',
				'show_in_rest'    => false,
				'supports'        => array( 'title', 'editor' ),
				'capability_type' => 'product',
				'map_meta_cap'    => true,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * List published saved tabs (id => title).
	 *
	 * @return array
	 */
	public static function get_choices() {
		$posts   = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$choices = array();
		foreach ( $posts as $post ) {
			$choices[ $post->ID ] = $post->post_title ? $post->post_title : __( '(no title)', 'tabkit-product-tabs-for-woocommerce' );
		}
		return $choices;
	}
}
