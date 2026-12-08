<?php
/**
 * Event tag taxonomy.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-term-image-fields.php';

/**
 * Event tag taxonomy.
 */
class Event_Tag {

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

		add_action( 'zozo_event_tag_add_form_fields', [ $this, 'zozo_add_term_icon_image_fields' ] );
		add_action( 'zozo_event_tag_edit_form_fields', [ $this, 'zozo_edit_term_icon_image_fields' ] );
		add_action( 'created_zozo_event_tag', [ $this, 'zozo_save_term_icon_image_fields' ] );
		add_action( 'edited_zozo_event_tag', [ $this, 'zozo_save_term_icon_image_fields' ] );

		add_action( 'update_option_zozo_eventcalendar', [ $this, 'zozo_flush_rewrite_rules_on_settings_update' ], 10, 3 );
	}

	/**
	 * Register taxonomy.
	 *
	 * @return void
	 */
	public function register_taxonomy() {
 
	$settings = get_option( 'zozo_eventcalendar', array() );

		$tag_slug = ! empty( $settings['zozo_tags_rewrite_slug'] )
			? sanitize_title( $settings['zozo_tags_rewrite_slug'] )
			: 'event-tag';

		register_taxonomy(
			'zozo_event_tag',
			'zozo_event',
			[
				'labels'            => [
					'name'          => __( 'Tags', 'zeventra' ),
					'singular_name' => __( 'Event Tag', 'zeventra' ),
					'menu_name'     => __( 'Tags', 'zeventra' ),
					'search_items'  => __( 'Search Tags', 'zeventra' ),
					'all_items'     => __( 'All Tags', 'zeventra' ),
					'edit_item'     => __( 'Edit Tag', 'zeventra' ),
					'update_item'   => __( 'Update Tag', 'zeventra' ),
					'add_new_item'  => __( 'Add Tag', 'zeventra' ),
					'new_item_name' => __( 'New Tag Name', 'zeventra' ),
					'not_found'     => __( 'No tags found.', 'zeventra' ),
				],
				'hierarchical'      => true,
				'show_admin_column' => true,
				'show_ui'           => true,
				'rewrite' => array(
					'slug'       => $tag_slug,
					'with_front' => false,
				),
				'capabilities'      => [
					'manage_terms' => 'publish_tags',
					'edit_terms'   => 'edit_event_tags',
					'delete_terms' => 'delete_event_tags',
					'assign_terms' => 'spectate_tags',
				],
			]
		);
	}

	public function zozo_flush_rewrite_rules_on_settings_update( $option, $old_value, $value ) {

		if ( 'zozo_eventcalendar' !== $option ) {
			return;
		}

		$old_slug = ! empty( $old_value['zozo_tags_rewrite_slug'] )
			? sanitize_title( $old_value['zozo_tags_rewrite_slug'] )
			: 'event-tag';

		$new_slug = ! empty( $value['zozo_tags_rewrite_slug'] )
			? sanitize_title( $value['zozo_tags_rewrite_slug'] )
			: 'event-tag';

		if ( $old_slug !== $new_slug ) {
			flush_rewrite_rules();
		}
	}

}

Event_Tag::init();
