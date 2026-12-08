<?php
/**
 * Plugin Name: Job Monetizer
 * Plugin URI:  https://artha.link/job-monetizer-wordpress-plugin/
 * Description: Display job listings on your WordPress site and earn revenue per click (RPC) and per application (RPA). Powered by the Artha.Link network. Supports shortcodes, Gutenberg blocks, and widgets.
 * Version:     1.0.4
 * Requires at least: 6.0
 * Tested up to: 7.1.3
 * Requires PHP: 8.0
 * Author:      Artha Link
 * Author URI:  https://artha.link/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: job-monetizer
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'JOBMO_VERSION', '1.0.4' );
define( 'JOBMO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JOBMO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'JOBMO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Support links — update these once the forms are created.
define( 'JOBMO_BUG_REPORT_URL', 'https://docs.google.com/forms/d/e/1FAIpQLSfbNDnP8_uzvja3lYBhgAPRX8WG3tLMNlXmp8fNTWpcVAMg5g/viewform?usp=pp_url&entry.1562354972=Job+Monetizer' );
define( 'JOBMO_FEATURE_REQUEST_URL', 'https://docs.google.com/forms/d/e/1FAIpQLSdgBYSZFDF0JkOyYZ-OcoA78WhnYzFWMYaxvD2P0WtljROqrw/viewform?usp=pp_url&entry.685420761=Job+Monetizer' );

require_once JOBMO_PLUGIN_DIR . 'includes/Core/Plugin.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Core/Activator.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Core/Deactivator.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Core/Admin.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Core/Assets.php';
require_once JOBMO_PLUGIN_DIR . 'includes/API/Client.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Jobs/JobService.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Earnings/EarningsPage.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Settings/SettingsPage.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Shortcodes/JobFeedShortcode.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Tracking/TrackingService.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Widgets/JobWidget.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Widgets/WidgetShortcodes.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/VirtualPage/JobDetailPage.php';
require_once JOBMO_PLUGIN_DIR . 'includes/Modules/Blocks/BlockRegistrar.php';

register_activation_hook( __FILE__, [ \JobMonetizer\Core\Activator::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \JobMonetizer\Core\Deactivator::class, 'deactivate' ] );

( new \JobMonetizer\Core\Plugin() )->init();
