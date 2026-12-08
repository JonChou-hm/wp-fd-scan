<?php
/**
 * Plugin Name:       Mevabi – Daily Word Puzzle
 * Plugin URI:        https://wordpress.org/plugins/mevabi-daily-word-puzzle/
 * Description:       Add customisable daily word puzzle games to any post or page via shortcode or Gutenberg block.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Mevabi Labs
 * Author URI:        https://mevabilabs.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mevabi-daily-word-puzzle
 * Domain Path:       /languages
 *
 * @package MevabiDWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MEVABI_DWP_VERSION',     '1.1.0' );
define( 'MEVABI_DWP_DIR',         plugin_dir_path( __FILE__ ) );
define( 'MEVABI_DWP_URL',         plugin_dir_url( __FILE__ ) );
define( 'MEVABI_DWP_MAX_LETTERS', 5 );
define( 'MEVABI_DWP_MAX_TRIES',   6 );

/* -------------------------------------------------------------------------
 * Bootstrap
 * ---------------------------------------------------------------------- */
add_action( 'plugins_loaded', 'mevabi_dwp_bootstrap' );

function mevabi_dwp_bootstrap() {
	// load_plugin_textdomain() not needed since WP 4.6 when hosted on WP.org.

	require_once MEVABI_DWP_DIR . 'includes/class-mevabi-dwp-admin.php';
	require_once MEVABI_DWP_DIR . 'includes/class-mevabi-dwp-shortcode.php';
	require_once MEVABI_DWP_DIR . 'includes/class-mevabi-dwp-block.php';

	new Mevabi_DWP_Admin();
	$shortcode = new Mevabi_DWP_Shortcode();
	new Mevabi_DWP_Block( $shortcode );
}