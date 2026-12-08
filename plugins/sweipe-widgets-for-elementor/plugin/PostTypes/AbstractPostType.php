<?php
/**
 * Abstract Post Type
 *
 * Base class for custom post types in Sweipe Plugin.
 *
 * @package MobiusStudio\SweipeWidgets\PostTypes
 */

namespace MobiusStudio\SweipeWidgets\PostTypes;

/**
 * Abstract class for defining custom post types.
 */
abstract class AbstractPostType {

	/**
	 * Post type key (max 20 characters, lowercase, no spaces).
	 *
	 * @var string
	 */
	protected string $post_type;

	/**
	 * Associated taxonomy key.
	 *
	 * @var string
	 */
	protected string $taxonomy;

	/**
	 * Whether the post type is hidden from site search by default.
	 *
	 * @var bool
	 */
	protected bool $exclude_from_search = true;

	/**
	 * Whether the post type gets public single/archive URLs by default.
	 *
	 * @var bool
	 */
	protected bool $publicly_queryable = true;

	/**
	 * Get the post type key.
	 *
	 * @return string Post type key.
	 */
	public function get_post_type(): string {
		return $this->post_type;
	}

	/**
	 * Get the taxonomy key.
	 *
	 * @return string Taxonomy key.
	 */
	public function get_taxonomy(): string {
		return $this->taxonomy;
	}

	/**
	 * Get the human-readable label for admin UI.
	 *
	 * @return string Label for the post type.
	 */
	abstract public function get_label(): string;

	/**
	 * Get the description for this post type.
	 *
	 * @return string Description.
	 */
	abstract public function get_description(): string;

	/**
	 * Get the unique identifier for settings.
	 *
	 * @return string Unique ID.
	 */
	abstract public function get_id(): string;

	/**
	 * Register the post type and taxonomy.
	 *
	 * @return void
	 */
	abstract public function register(): void;

	/**
	 * Get post type labels.
	 *
	 * @param string $singular Singular name, already translated by the caller.
	 * @param string $plural   Plural name, already translated by the caller.
	 * @return array<string, string> Array of labels.
	 */
	protected function get_post_type_labels( string $singular, string $plural ): array {
		return array(
			'name'                  => $plural,
			'singular_name'         => $singular,
			'menu_name'             => $plural,
			'name_admin_bar'        => $singular,
			/* translators: %s: singular post type name. */
			'parent_item_colon'     => sprintf( __( 'Parent %s:', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: plural post type name. */
			'all_items'             => sprintf( __( 'All %s', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: singular post type name. */
			'add_new_item'          => sprintf( __( 'Add New %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular post type name. */
			'add_new'               => sprintf( __( 'New %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular post type name. */
			'new_item'              => sprintf( __( 'New %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular post type name. */
			'edit_item'             => sprintf( __( 'Edit %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular post type name. */
			'update_item'           => sprintf( __( 'Update %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular post type name. */
			'view_item'             => sprintf( __( 'View %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: plural post type name. */
			'search_items'          => sprintf( __( 'Search %s', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: plural post type name. */
			'not_found'             => sprintf( __( 'No %s found', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: plural post type name. */
			'not_found_in_trash'    => sprintf( __( 'No %s found in Trash', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: plural post type name. */
			'items_list'            => sprintf( __( '%s list', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: plural post type name. */
			'items_list_navigation' => sprintf( __( '%s list navigation', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: plural post type name. */
			'filter_items_list'     => sprintf( __( 'Filter %s list', 'sweipe-widgets-for-elementor' ), $plural ),
		);
	}

	/**
	 * Get taxonomy labels.
	 *
	 * @param string $singular Singular name, already translated by the caller.
	 * @param string $plural   Plural name, already translated by the caller.
	 * @return array<string, string> Array of labels.
	 */
	protected function get_taxonomy_labels( string $singular, string $plural ): array {
		return array(
			'name'              => $plural,
			'singular_name'     => $singular,
			/* translators: %s: plural taxonomy name. */
			'search_items'      => sprintf( __( 'Search %s', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: plural taxonomy name. */
			'all_items'         => sprintf( __( 'All %s', 'sweipe-widgets-for-elementor' ), $plural ),
			/* translators: %s: singular taxonomy name. */
			'parent_item'       => sprintf( __( 'Parent %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular taxonomy name. */
			'parent_item_colon' => sprintf( __( 'Parent %s:', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular taxonomy name. */
			'edit_item'         => sprintf( __( 'Edit %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular taxonomy name. */
			'update_item'       => sprintf( __( 'Update %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular taxonomy name. */
			'add_new_item'      => sprintf( __( 'Add New %s', 'sweipe-widgets-for-elementor' ), $singular ),
			/* translators: %s: singular taxonomy name. */
			'new_item_name'     => sprintf( __( 'New %s Name', 'sweipe-widgets-for-elementor' ), $singular ),
			'menu_name'         => $plural,
		);
	}

	/**
	 * Get default post type arguments.
	 *
	 * @param array<string, string> $labels Post type labels.
	 * @return array<string, mixed> Post type arguments.
	 */
	protected function get_default_post_type_args( array $labels ): array {
		return array(
			'labels'              => $labels,
			'hierarchical'        => false,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 5,
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => true,
			'can_export'          => true,
			/**
			 * Filter whether this post type gets a public archive.
			 *
			 * The default now comes from the `sweipe_post_types` option (see
			 * PostTypes\PostTypeSettings), which the admin Post Types screen writes and
			 * a demo spec can set directly:
			 *   update_option( 'sweipe_post_types', array( 'portfolio' => array( 'archive' => false ) ) );
			 * With that option untouched it is still true, i.e. unchanged behaviour.
			 * The filter remains the last word for code that needs to override it:
			 *   add_filter( 'sweipe_post_type_has_archive', fn( $on, $t ) => 'portfolio' !== $t, 10, 2 );
			 *
			 * @since 5.1
			 * @param bool   $has_archive Whether to register an archive.
			 * @param string $post_type   Post type key.
			 */
			'has_archive'         => (bool) apply_filters( 'sweipe_post_type_has_archive', PostTypeSettings::has_archive( $this->get_id() ), $this->post_type ),
			/**
			 * Filter whether this post type is hidden from site search.
			 *
			 * CPT results used to out-rank real content on blog search pages
			 * (a testimonial as the only hit for "design"), so the default is
			 * now "hidden". Opt a post type back in with:
			 *   add_filter( 'sweipe_post_type_exclude_from_search', fn( $off, $t ) => 'portfolio' !== $t, 10, 2 );
			 *
			 * @since 5.1
			 * @param bool   $exclude   Whether to exclude from search.
			 * @param string $post_type Post type key.
			 */
			'exclude_from_search' => (bool) apply_filters( 'sweipe_post_type_exclude_from_search', $this->exclude_from_search, $this->post_type ),
			/**
			 * Filter whether this post type has public single/archive URLs.
			 *
			 * @since 5.1
			 * @param bool   $queryable Whether the post type is publicly queryable.
			 * @param string $post_type Post type key.
			 */
			'publicly_queryable'  => (bool) apply_filters( 'sweipe_post_type_publicly_queryable', $this->publicly_queryable, $this->post_type ),
			/**
			 * Round 5 (#135): the archive/single URL segment. Empty in the option means
			 * the post type key, i.e. the historical `/portfolio/`. A demo that wants
			 * `/work/` sets `sweipe_post_types['portfolio']['slug'] = 'work'` — the
			 * option write re-flushes rewrites, so it takes effect immediately.
			 */
			'rewrite'             => array(
				'slug'       => PostTypeSettings::slug( $this->get_id() ),
				'with_front' => true,
			),
			'capability_type'     => 'post',
			'show_in_rest'        => true, // Enable Gutenberg support.
		);
	}

	/**
	 * Get default taxonomy arguments.
	 *
	 * @param array<string, string> $labels Taxonomy labels.
	 * @return array<string, mixed> Taxonomy arguments.
	 */
	protected function get_default_taxonomy_args( array $labels ): array {
		return array(
			'hierarchical'      => true,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => true,
			'query_var'         => true,
			'show_in_rest'      => true, // Enable Gutenberg support.
		);
	}
}
