<?php
/**
 * Living side by side with WP Show Posts.
 *
 * WordPress loads plugins in alphabetical order, so PostShelf's main file runs
 * BEFORE wp-show-posts.php. That is why nothing is decided at load time: every
 * check below runs on a hook that fires after all plugins are loaded.
 *
 * - Original active   -> it keeps owning the `wp_show_posts` post type, the
 *                        `[wp_show_posts]` shortcode, its widget and its edit
 *                        screen. PostShelf only adds `[postshelf]` and the block.
 * - Original inactive -> PostShelf registers the same post type, shortcode and
 *                        widget base ID, so old content renders unchanged.
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is the original WP Show Posts plugin active and loaded?
 *
 * Reliable from `plugins_loaded` onwards.
 *
 * @return bool
 */
function postshelf_original_active() {
	return function_exists( 'wpsp_shortcode_function' ) || defined( 'WPSP_VERSION' );
}

/**
 * Should PostShelf fire the legacy `wpsp_*` actions while rendering?
 *
 * Only when the original is NOT active: the original hooks its own meta,
 * image and CSS output onto those actions, which would print things twice.
 *
 * @return bool
 */
function postshelf_legacy_hooks_enabled() {
	return ! postshelf_original_active();
}

add_action( 'wp', 'postshelf_load_legacy_functions' );
/**
 * Provide the old `wpsp_display()` template function while WP Show Posts is inactive.
 *
 * Done on the front-end `wp` hook on purpose: plugin activation (Plugins
 * screen, REST, WP-CLI) never reaches it, so activating WP Show Posts again
 * can never hit a "cannot redeclare wpsp_display()" fatal error.
 */
function postshelf_load_legacy_functions() {
	if ( is_admin() || postshelf_original_active() || function_exists( 'wpsp_display' ) ) {
		return;
	}
	require_once POSTSHELF_DIR . 'includes/legacy.php';
}

add_action( 'init', 'postshelf_register_post_type', 5 );
/**
 * Register the `wp_show_posts` post type if the original did not (it uses init priority 0).
 */
function postshelf_register_post_type() {
	if ( post_type_exists( 'wp_show_posts' ) ) {
		return;
	}

	$labels = array(
		'name'               => _x( 'Post Lists', 'post type general name', 'postshelf' ),
		'singular_name'      => _x( 'Post List', 'post type singular name', 'postshelf' ),
		'menu_name'          => __( 'PostShelf', 'postshelf' ),
		'all_items'          => __( 'All Lists', 'postshelf' ),
		'add_new'            => __( 'Add New', 'postshelf' ),
		'add_new_item'       => __( 'Add New List', 'postshelf' ),
		'new_item'           => __( 'New List', 'postshelf' ),
		'edit_item'          => __( 'Edit List', 'postshelf' ),
		'view_item'          => __( 'View List', 'postshelf' ),
		'search_items'       => __( 'Search Lists', 'postshelf' ),
		'not_found'          => __( 'Not found', 'postshelf' ),
		'not_found_in_trash' => __( 'Not found in Trash', 'postshelf' ),
	);

	// Same arguments as the original so capabilities and visibility do not change.
	register_post_type(
		'wp_show_posts',
		array(
			'label'               => __( 'Post List', 'postshelf' ),
			'labels'              => $labels,
			'supports'            => array( 'title' ),
			'hierarchical'        => false,
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 5,
			'menu_icon'           => 'dashicons-grid-view',
			'show_in_admin_bar'   => false,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => false,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'capability_type'     => 'page',
		)
	);
}

add_action( 'init', 'postshelf_register_shortcodes', 20 );
/**
 * Register `[postshelf]` always, and `[wp_show_posts]` only if nobody else owns it.
 */
function postshelf_register_shortcodes() {
	add_shortcode( 'postshelf', 'postshelf_shortcode' );

	if ( ! shortcode_exists( 'wp_show_posts' ) && ! postshelf_original_active() ) {
		add_shortcode( 'wp_show_posts', 'postshelf_shortcode' );
	}
}

/**
 * Shortcode handler for `[postshelf]` and the legacy `[wp_show_posts]`.
 *
 * Supports the original attributes: `id`, `name` (list title) and `settings`.
 *
 * @param array|string $atts Shortcode attributes.
 * @param string       $content Unused.
 * @param string       $tag Shortcode tag used.
 * @return string HTML.
 */
function postshelf_shortcode( $atts, $content = '', $tag = 'postshelf' ) {
	$atts = shortcode_atts(
		array(
			'id'       => '',
			'name'     => '',
			'settings' => '',
		),
		$atts,
		$tag
	);

	$list_id = absint( $atts['id'] );

	if ( ! $list_id && '' !== $atts['name'] ) {
		$list_id = postshelf_find_list_by_title( sanitize_text_field( $atts['name'] ) );
	}

	if ( ! $list_id ) {
		return '';
	}

	return postshelf_render_list( $list_id, (string) $atts['settings'] );
}

/**
 * Find a list ID by its title (replacement for the deprecated get_page_by_title()).
 *
 * @param string $title List title.
 * @return int List ID or 0.
 */
function postshelf_find_list_by_title( $title ) {
	$found = get_posts(
		array(
			'post_type'              => 'wp_show_posts',
			'title'                  => $title,
			'post_status'            => get_post_stati(), // Same lookup as get_page_by_title(): any status, oldest first.
			'orderby'                => 'post_date ID',
			'order'                  => 'ASC',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
		)
	);

	return $found ? (int) $found[0] : 0;
}

/**
 * Template tag for themes: echo a list. The old `wpsp_display()` calls this.
 *
 * @param int          $list_id  List ID.
 * @param array|string $settings Optional overrides.
 */
function postshelf_display( $list_id, $settings = array() ) {
	postshelf_print_list( absint( $list_id ), $settings );
}

/**
 * Get all published lists as ID => title, for selects in the block, widget and tools.
 *
 * @return array
 */
function postshelf_get_lists() {
	$posts = get_posts(
		array(
			'post_type'      => 'wp_show_posts',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);

	$lists = array();
	foreach ( $posts as $post ) {
		/* translators: %d: list ID. */
		$lists[ $post->ID ] = '' !== $post->post_title ? $post->post_title : sprintf( __( 'List #%d', 'postshelf' ), $post->ID );
	}

	return $lists;
}
