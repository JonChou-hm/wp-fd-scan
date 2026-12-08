<?php
/**
 * Plugin Name: PyCoreWeb AI Meta Generator
 * Description: AI-powered SEO meta titles, descriptions, Open Graph tags, JSON-LD schema & image alt text — one click per post.
 * Version:     1.1.0
 * Author:      pirajki
 * Author URI:  https://profiles.wordpress.org/pirajki/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pycoreweb-ai-meta-generator
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'PYCOREWEB_AI_META_VERSION',  '1.1.0' );
define( 'PYCOREWEB_AI_META_FILE',     __FILE__ );
define( 'PYCOREWEB_AI_META_PATH',     plugin_dir_path( __FILE__ ) );
define( 'PYCOREWEB_AI_META_URL',      plugin_dir_url( __FILE__ ) );
define( 'PYCOREWEB_AI_META_BASENAME', plugin_basename( __FILE__ ) );

// API server address, set on the Settings page.
define( 'PYCOREWEB_AI_META_API_BASE', (string) get_option( 'aiseometa_api_base', '' ) );

require_once PYCOREWEB_AI_META_PATH . 'includes/class-api-client.php';
require_once PYCOREWEB_AI_META_PATH . 'includes/class-integrations.php';
require_once PYCOREWEB_AI_META_PATH . 'includes/class-migration.php';
require_once PYCOREWEB_AI_META_PATH . 'includes/class-generator.php';
require_once PYCOREWEB_AI_META_PATH . 'includes/class-head-output.php';
require_once PYCOREWEB_AI_META_PATH . 'admin/class-admin.php';
require_once PYCOREWEB_AI_META_PATH . 'admin/class-settings.php';
require_once PYCOREWEB_AI_META_PATH . 'admin/class-bulk.php';

function pycoreweb_ai_meta_init() {
    // Move settings/data over from WP SmartMeta (this plugin's former name).
    PyCoreWeb_AI_Meta_Migration::maybe_run();
    add_action( 'admin_notices', [ 'PyCoreWeb_AI_Meta_Migration', 'admin_notice' ] );

    new PyCoreWeb_AI_Meta_Admin();
    new PyCoreWeb_AI_Meta_Settings();
    new PyCoreWeb_AI_Meta_Generator();
    new PyCoreWeb_AI_Meta_Head_Output();
    new PyCoreWeb_AI_Meta_Bulk();
}
add_action( 'plugins_loaded', 'pycoreweb_ai_meta_init' );

register_activation_hook( __FILE__, function () {
    add_option( 'aiseometa_api_key',       '' );
    add_option( 'aiseometa_api_base',      '' );
    add_option( 'aiseometa_auto_generate', '0' );
    add_option( 'aiseometa_post_types',    [ 'post', 'page' ] );
    add_option( 'aiseometa_compat_yoast',  '0' );
    add_option( 'aiseometa_compat_aioseo', '0' );
    add_option( 'aiseometa_compat_rank',   '0' );
    add_option( 'aiseometa_compat_pirajki', '0' );
    PyCoreWeb_AI_Meta_Migration::maybe_run();
});

register_deactivation_hook( __FILE__, function () {
    wp_clear_scheduled_hook( 'aiseometa_async_generate' );
});
