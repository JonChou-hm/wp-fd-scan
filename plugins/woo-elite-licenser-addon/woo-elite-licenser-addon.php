<?php
/**
 * Plugin Name: Elite Licenser addon-lite for WooCommerce
 * Plugin URI: https://appsbd.com/elite-licenser/
 * Description: It's an Elite Licenser Addon for WooCommerce.
 * Version: 2.2.2
 * Author: appsbd
 * Author URI: https://appsbd.com
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Elite_Woo_addon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once 'vendor/autoload.php';


use elite_woo_addon\Core\Elite_Woo_addon;






$oelite_woo_addon = new Elite_Woo_addon( __FILE__ );
$oelite_woo_addon->start_plugin();
