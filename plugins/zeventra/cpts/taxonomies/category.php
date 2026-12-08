<?php
/**
 * Event category taxonomy.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-term-image-fields.php';

/**
 * Event category taxonomy.
 */
class Event_Category {

	use Term_Image_Fields;

	/**
	 * Bootstrap.
	 *
	 * @return void
	 */
	public static function init() {
		new self();
	}

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_taxonomy' ] );

		add_action( 'zozo_event_category_add_form_fields', [ $this, 'zozo_add_term_icon_image_fields' ] );
		add_action( 'zozo_event_category_edit_form_fields', [ $this, 'zozo_edit_term_icon_image_fields' ] );
		add_action( 'created_zozo_event_category', [ $this, 'zozo_save_term_icon_image_fields' ] );
		add_action( 'edited_zozo_event_category', [ $this, 'zozo_save_term_icon_image_fields' ] );

		add_action( 'update_option_zozo_eventcalendar', [ $this, 'zozo_flush_rewrite_rules_on_settings_update' ], 10, 3 );
	}

	/**
	 * Register taxonomy.
	 *
	 * @return void
	 */
	public function register_taxonomy() {
 
	$settings = get_option( 'zozo_eventcalendar', array() );

		$category_slug = ! empty( $settings['zozo_categories_rewrite_slug'] )
			? sanitize_title( $settings['zozo_categories_rewrite_slug'] )
			: 'event-category';

		register_taxonomy(
			'zozo_event_category',
			'zozo_event',
			[
				'labels'            => [
					'name'          => __( 'Categories', 'zeventra' ),
					'singular_name' => __( 'Event Category', 'zeventra' ),
					'menu_name'     => __( 'Categories', 'zeventra' ),
					'search_items'  => __( 'Search Categories', 'zeventra' ),
					'all_items'     => __( 'All Categories', 'zeventra' ),
					'edit_item'     => __( 'Edit Category', 'zeventra' ),
					'update_item'   => __( 'Update Category', 'zeventra' ),
					'add_new_item'  => __( 'Add Category', 'zeventra' ),
					'new_item_name' => __( 'New Category Name', 'zeventra' ),
					'not_found'     => __( 'No categories found.', 'zeventra' ),
				],
				'hierarchical'      => true,
				'show_admin_column' => true,
				'show_ui'           => true,
				'rewrite' => array(
					'slug'       => $category_slug,
					'with_front' => false,
				),
				'capabilities'      => [
					'manage_terms' => 'publish_categories',
					'edit_terms'   => 'edit_event_categories',
					'delete_terms' => 'delete_event_categories',
					'assign_terms' => 'spectate_categories',
				],
			]
		);
	}

	public function zozo_flush_rewrite_rules_on_settings_update( $option, $old_value, $value ) {

		if ( 'zozo_eventcalendar' !== $option ) {
			return;
		}

		$old_slug = ! empty( $old_value['zozo_categories_rewrite_slug'] )
			? sanitize_title( $old_value['zozo_categories_rewrite_slug'] )
			: 'event-category';

		$new_slug = ! empty( $value['zozo_categories_rewrite_slug'] )
			? sanitize_title( $value['zozo_categories_rewrite_slug'] )
			: 'event-category';

		if ( $old_slug !== $new_slug ) {
			flush_rewrite_rules();
		}
	}

}

Event_Category::init();
