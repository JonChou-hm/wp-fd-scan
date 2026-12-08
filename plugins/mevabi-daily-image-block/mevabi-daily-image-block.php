<?php
/**
 * Plugin Name:       Mevabi Daily Image Block - One Day, One Image
 * Description:       Displays a daily image with optional title and description via shortcode and Gutenberg block.
 * Version:           1.0.0
 * Author:            Mevabi Labs
 * Author URI:        https://mevabilabs.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mevabi-daily-image-block
 * Requires at least: 6.0
 * Requires PHP:      7.4
 *
 * @package ODOI_Daily_Image_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ODOI_PLUGIN_VERSION', '1.0.0' );
define( 'ODOI_PLUGIN_FILE', __FILE__ );
define( 'ODOI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ODOI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once ODOI_PLUGIN_DIR . 'includes/class-odoi-daily-image-data.php';
require_once ODOI_PLUGIN_DIR . 'admin/class-odoi-admin.php';
require_once ODOI_PLUGIN_DIR . 'includes/class-odoi-widget.php';
require_once ODOI_PLUGIN_DIR . 'includes/class-odoi-plugin.php';

function odoi_bootstrap_plugin() {
	ODOI_Plugin::get_instance();
}

odoi_bootstrap_plugin();
