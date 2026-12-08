<?php
/*
Plugin Name: WP Secure Content
Plugin URI: http://androidbubble.com/blog/wordpress/plugins/wp-sc
Description: Control who can see your posts, pages and WooCommerce products: make them members-only, role-restricted or password-protected, with optional copy protection.
Version: 2.0.1
Author: Fahad Mahmood
Author URI: http://www.androidbubbles.com
Text Domain: wp-secure
Domain Path: /languages
License: GPL2
*/
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'WPSC_VERSION', '2.0.1' );
define( 'WPSC_FILE', __FILE__ );
define( 'WPSC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPSC_URL', plugin_dir_url( __FILE__ ) );

require_once WPSC_DIR . 'inc/core.php';
require_once WPSC_DIR . 'inc/access.php';
require_once WPSC_DIR . 'inc/frontend.php';

// Pro features load only when the pro/ directory exists.
if ( wpsc_is_pro() ) {
	require_once WPSC_DIR . 'pro/pro.php';
}

if ( is_admin() ) {
	require_once WPSC_DIR . 'inc/admin.php';
}

add_action( 'plugins_loaded', 'wpsc_maybe_migrate' );
