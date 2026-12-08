<?php
/**
 * Plugin Name:       Vivicon – Icon & Button Animations for Any Page Builder
 * Plugin URI:        https://exzalted.com/vivicon/
 * Description:       Bring icons and buttons to life with lightweight hover, scroll, click and attention animations. Works with Elementor, Gutenberg, Divi, Beaver Builder, Bricks, Oxygen, Kadence and any theme.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            ExZalted
 * Author URI:        https://exzalted.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vivicon
 *
 * @package Vivicon
 */

defined( 'ABSPATH' ) || exit;

define( 'VIVICON_VERSION', '1.0.0' );
define( 'VIVICON_FILE', __FILE__ );
define( 'VIVICON_PATH', plugin_dir_path( __FILE__ ) );
define( 'VIVICON_URL', plugin_dir_url( __FILE__ ) );

require_once VIVICON_PATH . 'includes/class-vivicon.php';

if ( is_admin() ) {
	require_once VIVICON_PATH . 'includes/class-vivicon-admin.php';
}

register_activation_hook( __FILE__, array( 'Vivicon', 'activate' ) );

add_action( 'plugins_loaded', array( 'Vivicon', 'init' ) );
