<?php
/**
 * Plugin Name:       Super5 Side Cart
 * Description:       A fast, accessible slide-out cart for WooCommerce: quantity changes, a free-shipping bar and suggestions, with no jQuery and safe behind page caches.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Super5
 * Author URI:        https://super5.bg/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       super5-side-cart
 * WC requires at least: 8.0
 * WC tested up to:   11.2
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

define( 'SUPER5_SIDE_CART_VERSION', '1.0.0' );
define( 'SUPER5_SIDE_CART_FILE', __FILE__ );
define( 'SUPER5_SIDE_CART_DIR', plugin_dir_path( __FILE__ ) );
define( 'SUPER5_SIDE_CART_URL', plugin_dir_url( __FILE__ ) );

require_once SUPER5_SIDE_CART_DIR . 'includes/class-super5-side-cart-settings.php';
require_once SUPER5_SIDE_CART_DIR . 'includes/class-super5-side-cart-cart.php';
require_once SUPER5_SIDE_CART_DIR . 'includes/class-super5-side-cart-renderer.php';
require_once SUPER5_SIDE_CART_DIR . 'includes/class-super5-side-cart-frontend.php';
require_once SUPER5_SIDE_CART_DIR . 'includes/class-super5-side-cart-ajax.php';
require_once SUPER5_SIDE_CART_DIR . 'includes/class-super5-side-cart-admin.php';
require_once SUPER5_SIDE_CART_DIR . 'includes/class-super5-side-cart-plugin.php';

Super5_Side_Cart_Plugin::init();
