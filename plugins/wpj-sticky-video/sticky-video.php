<?php
/**
 * Plugin Name: WPJ Sticky Video
 * Plugin URI: https://wpjohnny.com/
 * Description: Display video embeds (e.g. YouTube/Vimeo) in a "sticky" floating video player, fixed to page corner during scroll. Allowing visitors to watch/listen to videos while scrolling down the page. 
 * Version:1.0.11
 * Author: treeflips
 * Author URI: https://wpjohnny.com
 * Text Domain: wpj-sticky-video
 * License:      GPL v2 or later
 * License URI:  https://www.gnu.org/licenses/gpl-2.0.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WPJSV_STICKY_VIDEO_VERSION' ) ) {
	define( 'WPJSV_STICKY_VIDEO_VERSION', '1.0.11' );
}

if ( ! defined( 'WPJSV_STICKY_VIDEO_PATH' ) ) {
	define( 'WPJSV_STICKY_VIDEO_PATH', plugin_dir_path( __FILE__ ) );
}

require_once WPJSV_STICKY_VIDEO_PATH . 'includes/wpjsv-functions.php';

// Load public-facing functionality
require WPJSV_STICKY_VIDEO_PATH . 'public/public.php';

// Load admin settings
require WPJSV_STICKY_VIDEO_PATH . 'admin/admin.php';
