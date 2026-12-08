<?php
/**
 * Plugin Name: Webnalytics — Privacy-Friendly On-site Analytics
 * Description: Privacy-friendly on-site analytics dashboard for WordPress and WooCommerce: pages, referrers, devices, geographic, search terms, funnels, real-time, and heatmaps. No external service required.
 * Version: 4.0
 * Author: Webnalytics
 * Author URI: https://webanalytics.ai/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 7.0
 * Text Domain: webnalytics
 * Domain Path: /languages

 * This plugin is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or (at your option) any later version.
 *
 * This plugin is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this plugin. If not, see https://www.gnu.org/licenses/gpl-2.0.html.
 */

if (!defined('ABSPATH')) exit;

// Prevent double-loading if multiple copies of the plugin are installed/active.
if (defined('WEBNALYTICS_V3_BOOTSTRAPPED')) {
  return;
}
define('WEBNALYTICS_V3_BOOTSTRAPPED', true);

define('WEBNALYTICS_V3_VER', '4.0');
define('WEBNALYTICS_VERSION','4.0');
define('WEBNALYTICS_V3_DIR', plugin_dir_path(__FILE__));
define('WEBNALYTICS_V3_URL', plugin_dir_url(__FILE__));
define('WEBNALYTICS_URL', WEBNALYTICS_V3_URL);

require_once WEBNALYTICS_V3_DIR . 'includes/class-webnalytics-v3-db.php';
require_once WEBNALYTICS_V3_DIR . 'includes/class-webnalytics-v3-tracker.php';
require_once WEBNALYTICS_V3_DIR . 'includes/class-webnalytics-v3-admin.php';
require_once WEBNALYTICS_V3_DIR . 'includes/class-webnalytics-v3-api.php';
require_once WEBNALYTICS_V3_DIR . 'includes/class-webnalytics-v3-flow.php';

register_activation_hook(__FILE__, ['Webnalytics_V3_DB', 'activate']);
register_activation_hook(__FILE__, ['Webnalytics_V3_Flow', 'activate']);
register_deactivation_hook(__FILE__, ['Webnalytics_V3_Flow', 'deactivate']);

add_action('plugins_loaded', function () {
  // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Standard WP i18n loading.
  load_plugin_textdomain( 'webnalytics', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

  // Lightweight upgrade routine on version change (runs on update as well as activation).
  $stored = get_option('webnalytics_v3_version', '');
  if ($stored !== WEBNALYTICS_V3_VER) {
    // Ensure DB schema is up to date (dbDelta is safe to re-run).
    if (class_exists('Webnalytics_V3_DB')) {
      Webnalytics_V3_DB::activate();
    }
    if (class_exists('Webnalytics_V3_Flow')) {
      Webnalytics_V3_Flow::activate();
    }
    update_option('webnalytics_v3_version', WEBNALYTICS_V3_VER);
  }


  // Clean preview mode (Heatmap iframe) - only when webnalytics_preview=1 is present.
  


add_action('init', function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview toggle.
    $preview = isset($_GET['webnalytics_preview']) ? absint( wp_unslash( $_GET['webnalytics_preview'] ) ) : 0;
     $preview = ( 1 === $preview );
    if ($preview) {
      // Hide admin bar inside iframe preview to avoid duplicate bars/menus.
      add_filter('show_admin_bar', '__return_false', 100);
    }
  });

  add_action('wp_enqueue_scripts', function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview toggle.
    $preview = isset($_GET['webnalytics_preview']) ? absint( wp_unslash( $_GET['webnalytics_preview'] ) ) : 0;
     $preview = ( 1 === $preview );
    if (!$preview) return;
    wp_enqueue_style('webnalytics-preview', WEBNALYTICS_URL . 'assets/css/preview.css', [], WEBNALYTICS_VERSION);
    wp_enqueue_script('webnalytics-preview', WEBNALYTICS_URL . 'assets/js/preview.js', [], WEBNALYTICS_VERSION, true);
  }, 20);


  Webnalytics_V3_DB::maybe_upgrade();

  new Webnalytics_V3_Tracker();
  new Webnalytics_V3_API();
  new Webnalytics_V3_Admin();
  Webnalytics_V3_Flow::init();
});
