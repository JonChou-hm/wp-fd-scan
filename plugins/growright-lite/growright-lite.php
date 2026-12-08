<?php
/**
 * Plugin Name: GroWright Lite
 * Plugin URI: https://wrighthost.com/product/growright-lite/
 * Description: Free nursery operations plugin for customers, products, inventory, and orders.
 * Version: 1.0.4
 * Author: Wright Holdings, Inc.
 * Author URI: https://wrightholdingsinc.com/
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * Text Domain: growright-lite
 */

defined( 'ABSPATH' ) || exit;

define( 'GROWRIGHT_LITE_VERSION', '1.0.4' );
define( 'GROWRIGHT_LITE_ASSET_VERSION', '1.0.4' );
define( 'GROWRIGHT_LITE_FILE', __FILE__ );
define( 'GROWRIGHT_LITE_DIR', plugin_dir_path( __FILE__ ) );
define( 'GROWRIGHT_LITE_URL', plugin_dir_url( __FILE__ ) );

require_once GROWRIGHT_LITE_DIR . 'includes/class-growright-lite-db.php';
require_once GROWRIGHT_LITE_DIR . 'includes/class-growright-lite-admin.php';
require_once GROWRIGHT_LITE_DIR . 'includes/class-growright-lite-api.php';
require_once GROWRIGHT_LITE_DIR . 'includes/class-growright-lite-portal.php';
require_once GROWRIGHT_LITE_DIR . 'includes/class-growright-lite-blocks.php';

register_activation_hook( __FILE__, array( 'GroWright_Lite_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GroWright_Lite_DB', 'deactivate' ) );

final class GroWright_Lite {
    private static ?GroWright_Lite $instance = null;

    public static function instance(): GroWright_Lite {
        return self::$instance ??= new self();
    }

    private function __construct() {
        add_action( 'plugins_loaded', array( $this, 'boot' ) );
    }

    public function boot(): void {
        GroWright_Lite_DB::maybe_upgrade();
        add_action( 'init', array( 'GroWright_Lite_DB', 'ensure_frontend_pages' ), 20 );
        add_filter( 'cron_schedules', array( 'GroWright_Lite_DB', 'cron_schedules' ) );
        add_action( 'growright_lite_expire_carts', array( 'GroWright_Lite_DB', 'expire_carts' ) );
        GroWright_Lite_DB::ensure_cart_cron();
        new GroWright_Lite_Admin();
        new GroWright_Lite_API();
        new GroWright_Lite_Portal();
        new GroWright_Lite_Blocks();
    }
}

GroWright_Lite::instance();
