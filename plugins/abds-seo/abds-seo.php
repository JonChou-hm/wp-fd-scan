<?php
/**
 * Plugin Name:       ABDS SEO
 * Plugin URI:        https://abds-seo.com
 * Description:       Technical and content SEO with block-level recommendations in Gutenberg (and a Classic Editor fallback). BYOK AI, no vendor proxy server.
 * Version:           0.15.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            ABDS SEO
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       abds-seo
 * Domain Path:       /languages
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABDS_SEO_VERSION', '0.15.0' );
define( 'ABDS_SEO_DB_VERSION', '1.5.0' );
define( 'ABDS_SEO_PLUGIN_FILE', __FILE__ );
define( 'ABDS_SEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ABDS_SEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ABDS_SEO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Composer autoload (класи Action Scheduler та інші майбутні залежності).
 */
if ( file_exists( ABDS_SEO_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once ABDS_SEO_PLUGIN_DIR . 'vendor/autoload.php';
}

/**
 * Action Scheduler потрібно підключати напряму, не лише через composer
 * autoload: саме цей файл визначає глобальні хелпери as_*() і підвішує
 * власний рантайм-бутстрап (data store, міграції) на хуки WP. Без цього
 * as_schedule_single_action() ніколи не з'явиться і фонове сканування
 * мовчки не запуститься. Той самий підхід — vendor/action-scheduler
 * підключається напряму, а не лише через vendor/autoload.php — використовує
 * і сам WooCommerce.
 */
if ( file_exists( ABDS_SEO_PLUGIN_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php' ) ) {
	require_once ABDS_SEO_PLUGIN_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
}

require_once ABDS_SEO_PLUGIN_DIR . 'includes/class-abds-seo-loader.php';
require_once ABDS_SEO_PLUGIN_DIR . 'includes/class-abds-seo-i18n.php';
require_once ABDS_SEO_PLUGIN_DIR . 'includes/class-abds-seo-db-installer.php';
require_once ABDS_SEO_PLUGIN_DIR . 'includes/class-abds-seo-activator.php';
require_once ABDS_SEO_PLUGIN_DIR . 'includes/class-abds-seo-deactivator.php';
require_once ABDS_SEO_PLUGIN_DIR . 'includes/class-abds-seo-core.php';

register_activation_hook( __FILE__, array( 'ABDS_SEO_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ABDS_SEO_Deactivator', 'deactivate' ) );

/**
 * Bootstraps the plugin and starts all registered hooks.
 *
 * @return void
 */
function abds_seo_run() {
	$plugin = new ABDS_SEO_Core();
	$plugin->run();
}
abds_seo_run();
