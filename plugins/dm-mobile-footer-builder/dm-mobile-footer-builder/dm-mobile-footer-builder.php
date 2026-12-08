<?php
/**
 * Plugin Name:       Design Matra Mobile Footer Builder
 * Plugin URI:        https://designmatra.com/plugins/mobile-footer-builder/
 * Description:       Create a responsive, mobile-only fixed bottom navigation bar without modifying your WordPress theme.
 * Version:           1.4.2
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Design Matra
 * Author URI:        https://designmatra.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dm-mobile-footer-builder
 * Domain Path:       /languages
 */

// Exit if accessed directly.
defined('ABSPATH') || exit;

/**
 * Core Plugin Constants.
 */
define('DESIGNMATRA_MOBILE_FOOTER_BUILDER_VERSION', '1.4.2');
define('DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_PHP_VERSION', '8.1');
define('DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_WP_VERSION', '6.2');
define('DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_FILE', __FILE__);
define('DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Verify PHP and WordPress version compatibility before booting.
 *
 * @return bool True if environment meets requirements, false otherwise.
 */
function designmatra_mobile_footer_builder_check_environment(): bool {
    global $wp_version;

    $php_compatible = version_compare(PHP_VERSION, DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_PHP_VERSION, '>=');
    $wp_compatible  = version_compare($wp_version, DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_WP_VERSION, '>=');

    if (! $php_compatible || ! $wp_compatible) {
        add_action('admin_notices', 'designmatra_mobile_footer_builder_compatibility_notice');
        return false;
    }

    return true;
}

/**
 * Display admin notice if environment requirements are not met.
 *
 * @return void
 */
function designmatra_mobile_footer_builder_compatibility_notice(): void {
    global $wp_version;

    $message = sprintf(
        /* translators: 1: Required PHP version, 2: Current PHP version, 3: Required WP version, 4: Current WP version */
        esc_html__('Design Matra Mobile Footer Builder requires PHP %1$s+ (running %2$s) and WordPress %3$s+ (running %4$s). The plugin has been suspended to prevent fatal errors.', 'dm-mobile-footer-builder'),
        DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_PHP_VERSION,
        PHP_VERSION,
        DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_WP_VERSION,
        $wp_version
    );

    printf(
        '<div class="notice notice-error"><p><strong>%s:</strong> %s</p></div>',
        esc_html__('Compatibility Error', 'dm-mobile-footer-builder'),
        esc_html($message)
    );
}

// Abort initialization if requirements are not met.
if (! designmatra_mobile_footer_builder_check_environment()) {
    return;
}

/**
 * Load core plugin class dependencies.
 */
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-loader.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-i18n.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-actions.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/admin/class-dmfb-sanitizer.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-presets.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-settings.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/dmfb-helpers.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/integrations/class-dmfb-icons.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/integrations/class-dmfb-woocommerce.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-migration.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-activator.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-deactivator.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/admin/class-dmfb-admin.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/frontend/class-dmfb-renderer.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/frontend/class-dmfb-frontend.php';
require_once DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'includes/class-dmfb-plugin.php';

/**
 * Register activation hook.
 */
register_activation_hook(__FILE__, ['DesignMatra_Mobile_Footer_Builder_Activator', 'activate']);

/**
 * Register deactivation hook.
 */
register_deactivation_hook(__FILE__, ['DesignMatra_Mobile_Footer_Builder_Deactivator', 'deactivate']);

/**
 * Plugin entry point on 'plugins_loaded'.
 *
 * @return void
 */
function designmatra_mobile_footer_builder_init_plugin(): void {
    $plugin = DesignMatra_Mobile_Footer_Builder_Plugin::get_instance();
    $plugin->run();
}
add_action('plugins_loaded', 'designmatra_mobile_footer_builder_init_plugin');

