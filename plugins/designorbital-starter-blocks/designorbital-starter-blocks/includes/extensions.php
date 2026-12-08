<?php
/**
 * Loads the extensions that add options to core blocks.
 *
 * Every extension is self-contained: includes/extensions/{slug}.php and
 * build/extensions/{slug}/, or another `folder` below includes/ and build/
 * when one is given. Switched off on the admin page, none of it loads and
 * core blocks behave as if the plugin were not there.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the available extensions.
 *
 * @return array[] Titles and descriptions, keyed by slug.
 */
function dosb_get_extensions() {
	$extensions = array(
		'nav-breakpoint'     => array(
			'title'       => __( 'Navigation Breakpoint', 'designorbital-starter-blocks' ),
			'description' => __( 'Choose the screen width where the Navigation block shows its full menu.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Navigation', 'designorbital-starter-blocks' ),
		),
		'nav-style'          => array(
			'title'       => __( 'Navigation Style', 'designorbital-starter-blocks' ),
			'description' => __( 'Give the Navigation block a polished dropdown and overlay menu, in light or dark, with or without divider lines.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Navigation', 'designorbital-starter-blocks' ),
		),
		'aspect-ratio'       => array(
			'title'       => __( 'Responsive Aspect Ratio', 'designorbital-starter-blocks' ),
			'description' => __( 'Set a different aspect ratio at each screen size on Image and Post Featured Image blocks.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Layout', 'designorbital-starter-blocks' ),
		),
		'responsive-order'   => array(
			'title'       => __( 'Responsive Order', 'designorbital-starter-blocks' ),
			'description' => __( 'Change the order of a Group inside a Row at each screen size.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Layout', 'designorbital-starter-blocks' ),
		),
		'responsive-columns' => array(
			'title'       => __( 'Responsive Columns', 'designorbital-starter-blocks' ),
			'description' => __( 'Choose how many columns sit in each row, reverse their order and set each Column\'s width, at each screen size.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Layout', 'designorbital-starter-blocks' ),
		),
		'fill-height'        => array(
			'title'       => __( 'Fill Height', 'designorbital-starter-blocks' ),
			'description' => __( 'Let a Query Loop and its posts fill the height of a grid or column cell next to taller content.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Layout', 'designorbital-starter-blocks' ),
		),
		'reading-time-text'  => array(
			'title'       => __( 'Reading Time Text', 'designorbital-starter-blocks' ),
			'description' => __( 'Write your own reading time text on the Time to Read block, like "3 min read".', 'designorbital-starter-blocks' ),
			'group'       => __( 'Post', 'designorbital-starter-blocks' ),
		),
		'todays-date'        => array(
			'title'       => __( 'Today\'s Date', 'designorbital-starter-blocks' ),
			'description' => __( 'Show the current date with WordPress\'s Date block, for example in a header\'s top bar.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Post', 'designorbital-starter-blocks' ),
		),
		'z-index'            => array(
			'title'       => __( 'Z-Index', 'designorbital-starter-blocks' ),
			'description' => __( 'Choose which block appears on top when blocks overlap.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Layout', 'designorbital-starter-blocks' ),
		),
	);

	/**
	 * Filters the available extensions. An extension added here can name its
	 * own `folder` below includes/ and build/.
	 *
	 * @param array[] $extensions Titles and descriptions, keyed by slug.
	 */
	return (array) apply_filters( 'dosb_extensions', $extensions );
}

/**
 * Returns the folder an extension's files sit in, below includes/ and build/.
 *
 * @param string $slug Extension slug.
 * @return string Relative folder, with a trailing slash.
 */
function dosb_get_extension_folder( $slug ) {
	$extensions = dosb_get_extensions();

	return empty( $extensions[ $slug ]['folder'] ) ? 'extensions/' : trailingslashit( $extensions[ $slug ]['folder'] );
}

/**
 * Returns the slugs of the extensions switched off on the admin page.
 *
 * @return string[] Extension slugs.
 */
function dosb_get_disabled_extensions() {
	return dosb_get_list_option( 'dosb_disabled_extensions' );
}

/**
 * Returns the slugs of the extensions that are switched on.
 *
 * @return string[] Extension slugs.
 */
function dosb_get_enabled_extensions() {
	return array_diff( array_keys( dosb_get_extensions() ), dosb_get_disabled_extensions() );
}

/**
 * Loads the PHP of every enabled extension.
 *
 * Runs on `init`, because the extension titles are translated, and before
 * core registers its blocks so extensions can add block attributes.
 */
function dosb_load_extensions() {
	foreach ( dosb_get_enabled_extensions() as $slug ) {
		require_once DOSB_DIR . 'includes/' . dosb_get_extension_folder( $slug ) . $slug . '.php';
	}
}
add_action( 'init', 'dosb_load_extensions', 5 );

/**
 * Enqueues the editor script of every enabled extension.
 */
function dosb_enqueue_extension_scripts() {
	foreach ( dosb_get_enabled_extensions() as $slug ) {
		$folder     = 'build/' . dosb_get_extension_folder( $slug ) . $slug . '/';
		$asset_file = DOSB_DIR . $folder . 'index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			continue;
		}

		$asset  = require $asset_file;
		$handle = 'dosb-extension-' . $slug;

		wp_enqueue_script(
			$handle,
			plugin_dir_url( DOSB_FILE ) . $folder . 'index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		// The editor-only styles of the extension, when it has any.
		if ( file_exists( DOSB_DIR . $folder . 'index.css' ) ) {
			wp_enqueue_style(
				$handle,
				plugin_dir_url( DOSB_FILE ) . $folder . 'index.css',
				array(),
				$asset['version']
			);
		}

		wp_set_script_translations( $handle, 'designorbital-starter-blocks' );
	}
}
add_action( 'enqueue_block_editor_assets', 'dosb_enqueue_extension_scripts' );

/**
 * Returns the extension cards shown on the admin page.
 *
 * @return array[] Card data.
 */
function dosb_get_extension_cards() {
	$disabled   = dosb_get_disabled_extensions();
	$extensions = dosb_get_extensions();
	$cards      = array();

	foreach ( $extensions as $slug => $extension ) {
		$cards[] = array(
			'slug'        => $slug,
			'title'       => $extension['title'],
			'description' => $extension['description'],
			'group'       => isset( $extension['group'] ) ? $extension['group'] : __( 'General', 'designorbital-starter-blocks' ),
			'enabled'     => ! in_array( $slug, $disabled, true ),
			'links'       => dosb_get_card_links( $slug ),
		);
	}

	return array_merge( $cards, dosb_get_locked_cards( dosb_get_promo_extensions(), 'slug', array_keys( $extensions ) ) );
}
