<?php
/**
 * Plugin Name: Dashboard Widget
 * Plugin URI: https://fiolet.website
 * Description: Very simple plugin to add sidebar with custom widget to your dashboard. You can add a sidebar which is only available to authors.  
 * Author: Blase
 * Version: 1.3.2
 * Author URI: https://www.facebook.com/profile.php?id=100020891392719
 * License: GPL2+
 * Text Domain: dashboard-wiget
 * Domain Path: /languages
 * Requires at least: 5.6
 * Requires PHP: 7.0
 *
 * @package Dashboard Widget
 */

//DEFINE

define( 'DASHINFO__MINIMUM_WP_VERSION', '5.6' );
define( 'DASHINFO__MINIMUM_PHP_VERSION', '7.0' );
define( 'DASHINFO__VERSION', '1.1' );
define( 'DASHINFO_MASTER_USER', true );
define( 'DASHINFO__API_VERSION', 1 );
define( 'DASHINFO__PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DASHINFO__PLUGIN_FILE', __FILE__ );

//Requires

require_once '_inc/dw-sidebar.php';
require_once '_inc/dw-widget.php';

//Activaction and deactivation hook

register_activation_hook( __FILE__, array( 'Dashboardwidget', 'plugin_activation' ) );
register_deactivation_hook( __FILE__, array( 'Dashboardwidget', 'plugin_deactivation' ) );

// Register Style

wp_register_style( '_inc/asset/style.css', plugin_dir_url( __FILE__ ) . '_inc/asset/style.css', false, '1.0' );

wp_enqueue_style( '_inc/asset/style.css');

?>