<?php
/**
 * Plugin Name:       MrNiche Autoblogger AI
 * Plugin URI:        https://wpaiautoblogger.com
 * Description:       AI-powered blog post generator for WordPress. Use your own OpenAI API key to write SEO-friendly articles, single-pass, with optional AI-generated featured images. The free version of MrNiche Autoblogger Pro.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Tested up to:      7.0
 * Author:            AI Autoblogger LLC
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mrniche-autoblogger-ai
 *
 * @copyright 2025 AI Autoblogger LLC — wpaiautoblogger.com
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

// ── Constants ─────────────────────────────────────────────────────────────────
define( 'OAIB_VERSION',    '1.1.0' );
define( 'OAIB_FILE',       __FILE__ );
define( 'OAIB_DIR',        plugin_dir_path( __FILE__ ) );
define( 'OAIB_URL',        plugin_dir_url( __FILE__ ) );
define( 'OAIB_IS_LITE',    true );
define( 'OAIB_PRO_URL',    'https://wpaiautoblogger.com/pricing/?utm_source=lite_plugin' );

// ── Load core files ────────────────────────────────────────────────────────────
require_once OAIB_DIR . 'includes/class-logger.php';
require_once OAIB_DIR . 'includes/class-counter.php';
require_once OAIB_DIR . 'includes/class-activator.php';
require_once OAIB_DIR . 'includes/class-api.php';
require_once OAIB_DIR . 'includes/class-images.php';
require_once OAIB_DIR . 'includes/class-seo.php';
require_once OAIB_DIR . 'includes/class-generator.php';

// ── Load admin ─────────────────────────────────────────────────────────────────
if ( is_admin() ) {
    require_once OAIB_DIR . 'admin/class-admin.php';
}

// ── Activation / Deactivation hooks ───────────────────────────────────────────
register_activation_hook(   OAIB_FILE, [ 'OAIB_Activator', 'activate'   ] );
register_deactivation_hook( OAIB_FILE, [ 'OAIB_Activator', 'deactivate' ] );

// ── Boot ───────────────────────────────────────────────────────────────────────
add_action( 'plugins_loaded', function () {
    if ( is_admin() ) {
        OAIB_Admin::init();
    }
} );
