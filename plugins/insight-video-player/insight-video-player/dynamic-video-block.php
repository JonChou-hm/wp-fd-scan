<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Plugin Name:       Insight Video Player
 * Plugin URI:        https://wpinsight.eu/dynamic-video-player-block-plugin/
 * Description:       Insight Video Player - play videos from direct URLs (MP4, WebM, oEmbed) with optional poster and popup. Includes a standalone block that avoids theme conflicts.
 * Version:           4.1.36
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            WPinsight.eu - Bas Buis
 * Author URI:        https://wpinsight.eu/
 * License:           GPL-2.0-or-later
 * Text Domain:       insight-video-player
 */

if ( ! defined( 'DVPLY_FREE_PLUGIN_FILE' ) ) {
	define( 'DVPLY_FREE_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'DVPLY_PLUGIN_FILE' ) ) {
	define( 'DVPLY_PLUGIN_FILE', __FILE__ );
}

/**
 * Required plugin files for a complete install.
 *
 * @return string[]
 */
if ( ! function_exists( 'dvply_get_required_files_for_activation' ) ) {
function dvply_get_required_files_for_activation() {
	return array(
		'embed-meta-field.php',
		'includes/class-dvb-admin.php',
		'blocks/dynamic-video/block.json',
		'blocks/dynamic-video/render.php',
	);
}
}

/**
 * @return string[]
 */
if ( ! function_exists( 'dvply_get_missing_required_files_for_activation' ) ) {
function dvply_get_missing_required_files_for_activation() {
	$plugin_dir = plugin_dir_path( DVPLY_PLUGIN_FILE );
	$missing    = array();

	foreach ( dvply_get_required_files_for_activation() as $relative_path ) {
		if ( ! is_readable( $plugin_dir . $relative_path ) ) {
			$missing[] = $relative_path;
		}
	}

	return $missing;
}
}

/**
 * Activation: stop this plugin if required files are missing.
 *
 * @return void
 */
if ( ! function_exists( 'dvply_on_activate_plugin' ) ) {
function dvply_on_activate_plugin() {
	if ( ! function_exists( 'deactivate_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$missing = dvply_get_missing_required_files_for_activation();

	if ( ! empty( $missing ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ), true, is_network_admin() );

		wp_die(
			esc_html(
				sprintf(
					/* translators: %s: comma-separated relative file paths */
					__( 'Insight Video Player could not be activated. The install is incomplete. Missing file(s): %s', 'insight-video-player' ),
					implode( ', ', $missing )
				)
			),
			esc_html__( 'Plugin Activation Error', 'insight-video-player' ),
			array(
				'back_link' => true,
				'response'  => 500,
			)
		);
	}

}
}

if ( function_exists( 'dvply_on_activate_plugin' ) ) {
	register_activation_hook( __FILE__, 'dvply_on_activate_plugin' );
}

/**
 * Keep the inserter category even when another copy defined the shared helper.
 *
 * @param mixed $categories Block categories.
 * @return mixed
 */
if ( ! function_exists( 'dvply_free_register_block_category' ) ) {
function dvply_free_register_block_category( $categories ) {
	if ( ! is_array( $categories ) ) {
		return $categories;
	}

	foreach ( $categories as $category ) {
		if ( is_array( $category ) && isset( $category['slug'] ) && 'wpinsight' === $category['slug'] ) {
			return $categories;
		}
	}

	array_unshift(
		$categories,
		array(
			'slug'  => 'wpinsight',
			'title' => 'WPInsight',
			'icon'  => null,
		)
	);

	return $categories;
}
}
add_filter( 'block_categories_all', 'dvply_free_register_block_category', 5 );

/**
 * Register dynamic-video-block/player from this folder when nothing else has.
 *
 * @return void
 */
if ( ! function_exists( 'dvply_free_ensure_player_block' ) ) {
function dvply_free_ensure_player_block() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}

	if ( class_exists( 'WP_Block_Type_Registry', false ) && WP_Block_Type_Registry::get_instance()->is_registered( 'dynamic-video-block/player' ) ) {
		return;
	}

	$base = plugin_dir_path( DVPLY_FREE_PLUGIN_FILE );
	$url  = plugin_dir_url( DVPLY_FREE_PLUGIN_FILE );
	$ver  = defined( 'DVPLY_VERSION' ) ? DVPLY_VERSION : '4.1.36';

	wp_register_style(
		'dynamic-video-block-editor',
		$url . 'assets/editor.css',
		array(),
		$ver
	);

	wp_register_script(
		'dynamic-video-block-player-editor',
		$url . 'assets/block-editor.js',
		array(
			'wp-blocks',
			'wp-element',
			'wp-components',
			'wp-block-editor',
			'wp-i18n',
			'wp-data',
			'wp-hooks',
			'wp-api-fetch',
		),
		$ver,
		true
	);

	register_block_type( $base . 'blocks/dynamic-video' );
}
}
add_action( 'init', 'dvply_free_ensure_player_block', 20 );

require_once __DIR__ . '/embed-meta-field.php';
