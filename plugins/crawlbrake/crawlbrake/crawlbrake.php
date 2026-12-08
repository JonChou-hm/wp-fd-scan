<?php

/**
 * Plugin Name:       CrawlBrake
 * Plugin URI:        https://crawlbrake.thedigitalpeeps.com/
 * Description:       See how much server work AI crawlers and bots cost you, then stop them from hammering expensive URLs (add-to-cart, filters, search) — without hurting Google or AI search visibility.
 * Version:           1.0.4
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            The Digital Peeps
 * Author URI:        https://thedigitalpeeps.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       crawlbrake
 * Domain Path:       /languages
 *
 * @package CrawlBrake
 */
defined( 'ABSPATH' ) || exit;
define( 'CRAWLBRAKE_VERSION', '1.0.4' );
define( 'CRAWLBRAKE_FILE', __FILE__ );
define( 'CRAWLBRAKE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRAWLBRAKE_URL', plugin_dir_url( __FILE__ ) );
define( 'CRAWLBRAKE_DB_VERSION', '1' );
/*
 * ---------------------------------------------------------------------------
 * Freemius (licensing, subscriptions, checkout, updates for Pro).
 *
 * Product 47115 in the Freemius Developer Dashboard. The SDK ships in /vendor/freemius.
 * Upload this full codebase to Freemius as the *premium* version. Freemius
 *    automatically generates the free WordPress.org build by stripping every
 *    `__premium_only` block and file.
 * ---------------------------------------------------------------------------
 */
define( 'CRAWLBRAKE_FS_ID', '47115' );
define( 'CRAWLBRAKE_FS_PUBLIC_KEY', 'pk_89cc042c5fd8478ae0927e60990cc' );
if ( !function_exists( 'crawlbrake_fs' ) && '00000' !== CRAWLBRAKE_FS_ID && file_exists( CRAWLBRAKE_DIR . 'vendor/freemius/start.php' ) ) {
    /**
     * Freemius instance.
     *
     * @return Freemius
     */
    function crawlbrake_fs() {
        global $crawlbrake_fs;
        if ( !isset( $crawlbrake_fs ) ) {
            require_once CRAWLBRAKE_DIR . 'vendor/freemius/start.php';
            $crawlbrake_fs = fs_dynamic_init( array(
                'id'               => CRAWLBRAKE_FS_ID,
                'slug'             => 'crawlbrake',
                'premium_slug'     => 'crawlbrake-pro',
                'type'             => 'plugin',
                'public_key'       => CRAWLBRAKE_FS_PUBLIC_KEY,
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'trial'            => array(
                    'days'               => 14,
                    'is_require_payment' => false,
                ),
                'menu'             => array(
                    'slug'    => 'crawlbrake',
                    'support' => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $crawlbrake_fs;
    }

    crawlbrake_fs();
    do_action( 'crawlbrake_fs_loaded' );
}
/**
 * Remove all CrawlBrake data when the plugin is deleted.
 *
 * Runs from Freemius' after_uninstall hook so Freemius can record the
 * uninstall (and show its feedback form) first. Without Freemius it falls
 * back to WordPress' own uninstall hook.
 */
function crawlbrake_uninstall_cleanup() {
    require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-stats.php';
    CrawlBrake_Stats::uninstall();
}

if ( function_exists( 'crawlbrake_fs' ) ) {
    crawlbrake_fs()->add_action( 'after_uninstall', 'crawlbrake_uninstall_cleanup' );
} else {
    register_uninstall_hook( __FILE__, 'crawlbrake_uninstall_cleanup' );
}
/**
 * Whether Pro features are unlocked.
 *
 * In the free WordPress.org build Freemius removes the premium-only block, so
 * this always returns false there.
 *
 * @return bool
 */
function crawlbrake_is_pro() {
    if ( function_exists( 'crawlbrake_fs' ) ) {
    }
    return false;
}

/**
 * Upgrade URL (Freemius pricing page inside wp-admin when available).
 *
 * @return string
 */
function crawlbrake_upgrade_url() {
    if ( function_exists( 'crawlbrake_fs' ) ) {
        return crawlbrake_fs()->get_upgrade_url();
    }
    // No website needed: without Freemius, point to the plugin's WordPress.org page.
    return 'https://wordpress.org/plugins/crawlbrake/';
}

require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-settings.php';
require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-bots.php';
require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-request.php';
require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-stats.php';
require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-gate.php';
require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-robots.php';
require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-plugin.php';
if ( is_admin() ) {
    require_once CRAWLBRAKE_DIR . 'includes/class-crawlbrake-admin.php';
}
// Pro modules. Freemius strips these files from the free build.
if ( file_exists( CRAWLBRAKE_DIR . 'includes/pro/class-crawlbrake-pro__premium_only.php' ) ) {
    require_once CRAWLBRAKE_DIR . 'includes/pro/class-crawlbrake-pro__premium_only.php';
}
register_activation_hook( __FILE__, array('CrawlBrake_Plugin', 'activate') );
register_deactivation_hook( __FILE__, array('CrawlBrake_Plugin', 'deactivate') );
CrawlBrake_Plugin::instance()->boot();