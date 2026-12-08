<?php
/*
Plugin Name: Meow Affiliates
Description: A simple affiliate program for your shop: referral links, commissions on Easy Digital Downloads and WooCommerce orders, manual payouts, and one clear dashboard.
Version: 0.1.0
Requires at least: 6.2
Requires PHP: 8.1
Author: Jordy Meow
Author URI: https://meowapps.com
Text Domain: meow-affiliates
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

define( 'MWAFF_VERSION', '0.1.0' );
define( 'MWAFF_PREFIX', 'mwaff' );
define( 'MWAFF_DOMAIN', 'meow-affiliates' );
define( 'MWAFF_ENTRY', __FILE__ );
define( 'MWAFF_PATH', dirname( __FILE__ ) );
define( 'MWAFF_URL', plugin_dir_url( __FILE__ ) );

require_once MWAFF_PATH . '/classes/init.php';
