<?php
/**
 * @package   mvam-animate
 */
/*
 @wordpress-plugin
 Plugin Name:       Ani-Mate Animation Extension
 Plugin URI:        https://wordpress.org/plugins/ani-mate-animation-extension/
 Description:       Adds Animate On Scroll (AOS) controls to core Gutenberg blocks.
 Version:           1.2.0
 Timestamp:         2026.10.09
 Author:            Brent Patroch
 Author URI:        https://modevmedia.com
 License:           GPLv2 or later
 License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 Text Domain:       mvam-animate
 Requires at least: 6.6
 Requires PHP:      7.4
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MVAM_ANIMATE_VERSION', '1.2.0' );
define( 'MVAM_ANIMATE_AOS_VERSION', '2.3.4' );
define( 'MVAM_ANIMATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'MVAM_ANIMATE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Block editor extension (editor only).
 *
 * This must stay on `enqueue_block_editor_assets`. Versions before 1.2.0 used
 * `enqueue_block_assets`, which also fires on the front end and pulled the entire
 * block-editor script stack (several MB of JavaScript) into every public page.
 */
function mvam_extend_blocks() {
	$asset_file = MVAM_ANIMATE_DIR . 'build/index.asset.php';
	$asset      = file_exists( $asset_file ) ? require $asset_file : array();

	$dependencies = ( isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) )
		? $asset['dependencies']
		: array( 'wp-blocks', 'wp-i18n', 'wp-element', 'wp-block-editor', 'wp-compose', 'wp-components', 'wp-hooks' );

	wp_enqueue_script(
		'mvam-animate-editor',
		MVAM_ANIMATE_URL . 'build/index.js',
		$dependencies,
		isset( $asset['version'] ) ? $asset['version'] : MVAM_ANIMATE_VERSION,
		true
	);
}
add_action( 'enqueue_block_editor_assets', 'mvam_extend_blocks' );

/**
 * Front-end AOS library + init.
 *
 * Loads on every front-end request by default (animated blocks can live in template
 * parts, widgets and synced patterns, not just post content). To load it conditionally:
 *
 *   add_filter( 'mvam_animate_enqueue_frontend', function ( $load ) {
 *       return is_singular();
 *   } );
 */
function mvam_animate_enqueues() {
	/**
	 * Filters whether the AOS library is loaded on the current front-end request.
	 *
	 * @since 1.2.0
	 * @param bool $load Default true.
	 */
	if ( ! apply_filters( 'mvam_animate_enqueue_frontend', true ) ) {
		return;
	}

	wp_enqueue_style( 'mvam-animate', MVAM_ANIMATE_URL . 'css/aos.css', array(), MVAM_ANIMATE_AOS_VERSION );

	wp_register_script( 'mvam-aos-js', MVAM_ANIMATE_URL . 'js/aos.js', array(), MVAM_ANIMATE_AOS_VERSION, true );
	wp_enqueue_script( 'mvam-aos-js' );

	/**
	 * Filters the options passed to AOS.init().
	 * See https://github.com/michalsnik/aos/tree/v2#1-initialize-aos
	 *
	 * @since 1.2.0
	 * @param array $options Default empty (AOS defaults).
	 */
	$options = apply_filters( 'mvam_animate_aos_options', array() );

	wp_register_script( 'mvam-aos-init-js', MVAM_ANIMATE_URL . 'js/init.js', array( 'mvam-aos-js' ), MVAM_ANIMATE_VERSION, true );
	wp_add_inline_script(
		'mvam-aos-init-js',
		'window.mvamAnimate = ' . wp_json_encode( array( 'options' => (object) $options ) ) . ';',
		'before'
	);
	wp_enqueue_script( 'mvam-aos-init-js' );
}
add_action( 'wp_enqueue_scripts', 'mvam_animate_enqueues', 91 );
