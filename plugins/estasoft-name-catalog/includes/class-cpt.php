<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the "Name" custom post type.
 */
class WPNED_CPT {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * The plugin's own icon, as the base64 data: URI WordPress admin menu icons expect - read from
	 * the actual asset file (rather than a hard-coded blob here) so the two can never drift apart,
	 * and read once per request since register_post_type() only ever runs once per page load anyway.
	 *
	 * @return string A 'dashicons-*' fallback if the file is ever missing, never a broken image.
	 */
	private static function menu_icon() {
		$path = defined( 'WPNED_PLUGIN_DIR' ) ? WPNED_PLUGIN_DIR . 'assets/images/icon.svg' : '';
		if ( '' === $path || ! is_readable( $path ) ) {
			return 'dashicons-book-alt';
		}
		$svg = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- this is an image data URI, not obfuscation.
	}

	public static function register_post_type() {

		$labels = array(
			'name'                  => _x( 'Names', 'Post type general name', 'estasoft-name-catalog' ),
			'singular_name'         => _x( 'Name', 'Post type singular name', 'estasoft-name-catalog' ),
			'menu_name'             => _x( 'Estasoft Name Catalog', 'Admin Menu text', 'estasoft-name-catalog' ),
			'name_admin_bar'        => _x( 'Name', 'Add New on Toolbar', 'estasoft-name-catalog' ),
			'add_new'               => __( 'Add New', 'estasoft-name-catalog' ),
			'add_new_item'          => __( 'Add New Name', 'estasoft-name-catalog' ),
			'new_item'              => __( 'New Name', 'estasoft-name-catalog' ),
			'edit_item'             => __( 'Edit Name', 'estasoft-name-catalog' ),
			'view_item'             => __( 'View Name', 'estasoft-name-catalog' ),
			'all_items'             => __( 'All Names', 'estasoft-name-catalog' ),
			'search_items'          => __( 'Search Names', 'estasoft-name-catalog' ),
			'not_found'             => __( 'No names found.', 'estasoft-name-catalog' ),
			'not_found_in_trash'    => __( 'No names found in Trash.', 'estasoft-name-catalog' ),
			'archives'              => __( 'Name Archives', 'estasoft-name-catalog' ),
			'insert_into_item'      => __( 'Insert into name', 'estasoft-name-catalog' ),
			'uploaded_to_this_item' => __( 'Uploaded to this name', 'estasoft-name-catalog' ),
			'filter_items_list'     => __( 'Filter names list', 'estasoft-name-catalog' ),
			'items_list_navigation' => __( 'Names list navigation', 'estasoft-name-catalog' ),
			'items_list'            => __( 'Names list', 'estasoft-name-catalog' ),
		);

		$args = array(
			'labels'             => $labels,
			'description'        => __( 'A single directory entry: a name with its gender, origin, meaning and pronunciation.', 'estasoft-name-catalog' ),
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_admin_bar'  => true,
			'show_in_nav_menus'  => true,
			'show_in_rest'       => true,
			'rest_base'          => 'names',
			'query_var'          => true,
			'rewrite'            => array(
				'slug'       => 'name',
				'with_front' => false,
			),
			'capability_type'    => 'post',
			'has_archive'        => 'names',
			'hierarchical'       => false,
			'menu_position'      => 20,
			'menu_icon'          => self::menu_icon(),
			'supports'           => array( 'title', 'editor', 'revisions' ),
		);

		register_post_type( 'wpned_name', $args );
	}
}
