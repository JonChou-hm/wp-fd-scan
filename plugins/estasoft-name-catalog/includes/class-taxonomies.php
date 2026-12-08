<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Gender and Origin taxonomies for the "Name" post type.
 */
class WPNED_Taxonomies {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( __CLASS__, 'register_taxonomies' ) );
	}

	public static function register_taxonomies() {

		register_taxonomy(
			'wpned_gender',
			'wpned_name',
			array(
				'labels'            => array(
					'name'          => __( 'Genders', 'estasoft-name-catalog' ),
					'singular_name' => __( 'Gender', 'estasoft-name-catalog' ),
					'search_items'  => __( 'Search Genders', 'estasoft-name-catalog' ),
					'all_items'     => __( 'All Genders', 'estasoft-name-catalog' ),
					'edit_item'     => __( 'Edit Gender', 'estasoft-name-catalog' ),
					'update_item'   => __( 'Update Gender', 'estasoft-name-catalog' ),
					'add_new_item'  => __( 'Add New Gender', 'estasoft-name-catalog' ),
					'new_item_name' => __( 'New Gender Name', 'estasoft-name-catalog' ),
					'menu_name'     => __( 'Gender', 'estasoft-name-catalog' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'gender' ),
			)
		);

		register_taxonomy(
			'wpned_origin',
			'wpned_name',
			array(
				'labels'            => array(
					'name'          => __( 'Origins', 'estasoft-name-catalog' ),
					'singular_name' => __( 'Origin', 'estasoft-name-catalog' ),
					'search_items'  => __( 'Search Origins', 'estasoft-name-catalog' ),
					'all_items'     => __( 'All Origins', 'estasoft-name-catalog' ),
					'edit_item'     => __( 'Edit Origin', 'estasoft-name-catalog' ),
					'update_item'   => __( 'Update Origin', 'estasoft-name-catalog' ),
					'add_new_item'  => __( 'Add New Origin', 'estasoft-name-catalog' ),
					'new_item_name' => __( 'New Origin Name', 'estasoft-name-catalog' ),
					'menu_name'     => __( 'Origin', 'estasoft-name-catalog' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'origin' ),
			)
		);

		// Roots are tag-like rather than hierarchical: a compound name
		// (e.g. "Rojda" = "Roj" + "Da") can carry several roots at once,
		// and roots have no parent/child relationship to each other.
		register_taxonomy(
			'wpned_root',
			'wpned_name',
			array(
				'labels'            => array(
					'name'                       => __( 'Roots', 'estasoft-name-catalog' ),
					'singular_name'              => __( 'Root', 'estasoft-name-catalog' ),
					'search_items'               => __( 'Search Roots', 'estasoft-name-catalog' ),
					'popular_items'              => __( 'Popular Roots', 'estasoft-name-catalog' ),
					'all_items'                  => __( 'All Roots', 'estasoft-name-catalog' ),
					'edit_item'                  => __( 'Edit Root', 'estasoft-name-catalog' ),
					'update_item'                => __( 'Update Root', 'estasoft-name-catalog' ),
					'add_new_item'               => __( 'Add New Root', 'estasoft-name-catalog' ),
					'new_item_name'              => __( 'New Root Name', 'estasoft-name-catalog' ),
					'separate_items_with_commas' => __( 'Separate roots with commas', 'estasoft-name-catalog' ),
					'add_or_remove_items'        => __( 'Add or remove roots', 'estasoft-name-catalog' ),
					'choose_from_most_used'      => __( 'Choose from the most used roots', 'estasoft-name-catalog' ),
					'menu_name'                  => __( 'Root', 'estasoft-name-catalog' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'root' ),
			)
		);
	}

	/**
	 * The single source of truth for "which of this plugin's taxonomies
	 * are browsable archives" - used anywhere code needs to ask "is this
	 * one of our taxonomy pages?" (templates, query filters, SEO,
	 * sitemap safeguard, popularity sorting). Adding a taxonomy here
	 * adds it everywhere, instead of needing to remember to update a
	 * hardcoded list in six separate files.
	 *
	 * @return string[]
	 */
	public static function browse_taxonomies() {
		return array( 'wpned_gender', 'wpned_origin', 'wpned_root' );
	}
}
