<?php
/**
 * Plugin Name: PegasusCo 3D Previews for WooCommerce
 * Description: Self-hosted 3D previews, per-variation models and optional wall/floor AR.
 * Version: 0.3.2
 * Requires at least: 6.8
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * License: GPL-3.0-or-later
 * Text Domain: pegasusco-3d-previews-for-woocommerce
 */
defined( 'ABSPATH' ) || exit;
define( 'WALLVIEW_VERSION', '0.3.2' );
define( 'WALLVIEW_URL', plugin_dir_url( __FILE__ ) );
require_once __DIR__ . '/includes/class-wallview.php';
require_once __DIR__ . '/includes/class-wallview-features.php';
require_once __DIR__ . '/includes/class-wallview-sharing.php';
require_once __DIR__ . '/includes/class-wallview-store.php';
add_action( 'plugins_loaded', static function () {
 if ( class_exists( 'WooCommerce' ) ) { WallView::init(); WallView_Features::init(); WallView_Store::init(); }
 else { add_action( 'admin_notices', static function () { echo '<div class="notice notice-warning"><p>' . esc_html__( 'PegasusCo 3D Previews for WooCommerce requires WooCommerce to be active.', 'pegasusco-3d-previews-for-woocommerce' ) . '</p></div>'; } ); }
} );
