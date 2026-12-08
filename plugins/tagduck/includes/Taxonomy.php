<?php
/**
 * The "Image keywords" taxonomy.
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * Registered on `init` always (also without an API key, and for people who may not use TagDuck): the terms are
 * site content, so the Media Library column and the term screens keep working. When the plugin is deactivated
 * the taxonomy is simply not registered; terms and relationships stay in the database.
 */
final class Taxonomy {

	public const SLUG = 'tagduck_image_keyword';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_taxonomy' ) );
	}

	/**
	 * Registers the taxonomy for attachments.
	 *
	 * @return void
	 */
	public function register_taxonomy(): void {
		register_taxonomy( self::SLUG, array( 'attachment' ), self::args() );
	}

	/**
	 * The `register_taxonomy()` arguments.
	 *
	 * - Not public: no archive, no sitemap entry, no rewrite rules. The goal is organising the Media Library.
	 * - `update_count_callback`: attachments are in the "inherit" status. The default callback for post-type
	 *   taxonomies (`_update_post_term_count`) counts an "inherit" attachment only when it has a published
	 *   parent, so unattached images would show 0 in Media → Image keywords. `_update_generic_term_count`
	 *   counts every relationship.
	 * - `query_var` true: WordPress registers the query var in wp-admin (`is_admin()`) even for a non-public
	 *   taxonomy and forces it to false on the front end, so the term links in the Media Library column
	 *   (`upload.php?tagduck_image_keyword=slug`) filter the list and nothing becomes queryable publicly.
	 * - Capabilities: anyone who may upload files may attach terms; creating, renaming and deleting terms
	 *   needs `manage_categories`.
	 *
	 * @return array<string,mixed>
	 */
	public static function args(): array {
		return array(
			'labels'                => array(
				'name'                       => _x( 'Image keywords', 'taxonomy general name', 'tagduck' ),
				'singular_name'              => _x( 'Image keyword', 'taxonomy singular name', 'tagduck' ),
				'menu_name'                  => __( 'Image keywords', 'tagduck' ),
				'all_items'                  => __( 'All image keywords', 'tagduck' ),
				'edit_item'                  => __( 'Edit image keyword', 'tagduck' ),
				'view_item'                  => __( 'View image keyword', 'tagduck' ),
				'update_item'                => __( 'Update image keyword', 'tagduck' ),
				'add_new_item'               => __( 'Add new image keyword', 'tagduck' ),
				'new_item_name'              => __( 'New image keyword name', 'tagduck' ),
				'search_items'               => __( 'Search image keywords', 'tagduck' ),
				'popular_items'              => __( 'Popular image keywords', 'tagduck' ),
				'separate_items_with_commas' => __( 'Separate image keywords with commas', 'tagduck' ),
				'add_or_remove_items'        => __( 'Add or remove image keywords', 'tagduck' ),
				'choose_from_most_used'      => __( 'Choose from the most used image keywords', 'tagduck' ),
				'not_found'                  => __( 'No image keywords found.', 'tagduck' ),
				'no_terms'                   => __( 'No image keywords', 'tagduck' ),
				'back_to_items'              => __( '&larr; Go to image keywords', 'tagduck' ),
			),
			'hierarchical'          => false,
			'public'                => false,
			'publicly_queryable'    => false,
			'rewrite'               => false,
			'query_var'             => true,
			'show_ui'               => true,
			'show_in_menu'          => true,
			'show_admin_column'     => true,
			'show_in_nav_menus'     => false,
			'show_tagcloud'         => false,
			'show_in_quick_edit'    => false,
			'show_in_rest'          => false,
			'update_count_callback' => '_update_generic_term_count',
			'capabilities'          => array(
				'manage_terms' => 'manage_categories',
				'edit_terms'   => 'manage_categories',
				'delete_terms' => 'manage_categories',
				'assign_terms' => 'upload_files',
			),
		);
	}
}
