<?php
/**
 * The two post types: reports, and the templates they're made from. Neither is public.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post types.
 */
final class RecapKit_Post_Types {

	const REPORT   = 'recapkit_report';
	const TEMPLATE = 'recapkit_template';

	/** Hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/** Registers both post types. */
	public static function register() {
		register_post_type(
			self::REPORT,
			array(
				'labels'              => array(
					'name'               => __( 'Reports', 'recapkit' ),
					'singular_name'      => __( 'Report', 'recapkit' ),
					'menu_name'          => __( 'Reports', 'recapkit' ),
					'all_items'          => __( 'All reports', 'recapkit' ),
					'add_new'            => __( 'Add report', 'recapkit' ),
					'add_new_item'       => __( 'Add report', 'recapkit' ),
					'edit_item'          => __( 'Edit report', 'recapkit' ),
					'new_item'           => __( 'New report', 'recapkit' ),
					'search_items'       => __( 'Search reports', 'recapkit' ),
					'not_found'          => __( 'No reports yet.', 'recapkit' ),
					'not_found_in_trash' => __( 'No reports in the Trash.', 'recapkit' ),
					'item_updated'       => __( 'Report saved.', 'recapkit' ),
					'item_published'     => __( 'Report saved.', 'recapkit' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false, // the classic edit screen with the report's own fields
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'query_var'           => false,
				'rewrite'             => false,
				'has_archive'         => false,
				'menu_icon'           => 'dashicons-media-document',
				'menu_position'       => 26,
				'supports'            => array( 'title', 'author', 'revisions' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);

		register_post_type(
			self::TEMPLATE,
			array(
				'labels'              => array(
					'name'          => __( 'Templates', 'recapkit' ),
					'singular_name' => __( 'Template', 'recapkit' ),
				),
				'public'              => false,
				'show_ui'             => false, // edited in Reports › Templates
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'query_var'           => false,
				'rewrite'             => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'page',
				'capabilities'        => array( 'create_posts' => 'manage_options' ),
				'map_meta_cap'        => true,
			)
		);
	}
}
