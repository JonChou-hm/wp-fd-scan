<?php
/**
 * Plugin Name: Digital Creatings AVIF WebP Image Optimizer
 * Plugin URI: https://www.digitalcreatings.com/
 * Description: Digital Creatings AVIF WebP Image Optimizer converts media library images into AVIF/WebP variants, serves responsive optimized outputs, and processes heavy work safely in a background queue.
 * Version: 1.1.0
 * Author: Puneet Tiwari
 * Author URI: https://profiles.wordpress.org/puneetbca/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 7.0
 * Text Domain: digital-creatings-avif-webp-image-optimizer
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

if ( defined( 'DCAWIO_THEME_LOADED' ) || defined( 'DCAWIO_PLUGIN_LOADED' ) ) {
    return;
}

define( 'DCAWIO_PLUGIN_LOADED', true );
define( 'DCAWIO_VERSION', '1.1.0' );
define( 'DCAWIO_DIR', plugin_dir_path( __FILE__ ) );
define( 'DCAWIO_URI', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'DCAWIO_CACHE_DIR' ) || ! defined( 'DCAWIO_CACHE_URL' ) ) {
    $dcawio_upload     = wp_upload_dir();
    $dcawio_base_dir   = wp_normalize_path( (string) ( $dcawio_upload['basedir'] ?? '' ) );
    $dcawio_base_url   = (string) ( $dcawio_upload['baseurl'] ?? '' );

    if ( ! defined( 'DCAWIO_CACHE_DIR' ) ) {
        $dcawio_cache_dir = $dcawio_base_dir !== ''
            ? trailingslashit( $dcawio_base_dir ) . 'dcaw-cache/'
            : WP_CONTENT_DIR . '/uploads/dcaw-cache/';
        define( 'DCAWIO_CACHE_DIR', $dcawio_cache_dir );
    }

    if ( ! defined( 'DCAWIO_CACHE_URL' ) ) {
        $dcawio_cache_url = $dcawio_base_url !== ''
            ? trailingslashit( $dcawio_base_url ) . 'dcaw-cache/'
            : content_url( '/uploads/dcaw-cache/' );
        define( 'DCAWIO_CACHE_URL', $dcawio_cache_url );
    }
}

require_once DCAWIO_DIR . 'includes/class-dcawio-migration.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-settings.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-converter.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-queue.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-media-scanner.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-queue-runner.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-cloudflare.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-gravatar.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-html-rewriter.php';
require_once DCAWIO_DIR . 'includes/class-dcawio-css-handler.php';
require_once DCAWIO_DIR . 'admin/class-dcawio-admin.php';

function dcawio_plugin_ensure_cache_dir(): void {
    if ( ! file_exists( DCAWIO_CACHE_DIR ) ) {
        wp_mkdir_p( DCAWIO_CACHE_DIR );
    }

    if ( class_exists( 'Dcawio_Cloudflare', false ) ) {
        Dcawio_Cloudflare::ensure_cache_htaccess();
    }
}

function dcawio_plugin_init(): void {
    Dcawio_Migration::maybe_run();
    dcawio_plugin_ensure_cache_dir();

    $settings = Dcawio_Settings::instance();

    Dcawio_Cloudflare::init();

    $converter = new Dcawio_Converter( $settings );
    $gravatar  = new Dcawio_Gravatar( $settings, $converter );
    $gravatar->init();

    $queue_runner = new Dcawio_Queue_Runner( $settings );
    $queue_runner->init();

    if ( is_admin() ) {
        new Dcawio_Admin( $settings );

        return;
    }

    $html_rewriter = new Dcawio_HTML_Rewriter( $converter, $settings, $gravatar );
    $css_handler   = new Dcawio_CSS_Handler( $converter, $settings );

    $html_rewriter->set_css_handler( $css_handler );
    $html_rewriter->init();
    $css_handler->init();
}

add_action( 'plugins_loaded', 'dcawio_plugin_init', 20 );

register_activation_hook(
    __FILE__,
    static function (): void {
        dcawio_plugin_ensure_cache_dir();
        if ( class_exists( 'Dcawio_Settings', false ) ) {
            Dcawio_Settings::instance()->set_defaults();
        }
    }
);
