<?php
/**
 * Plugin Name:       jsonyo — JSON Toolkit
 * Plugin URI:        https://voiddo.com/wordpress/jsonyo/
 * Description:       Format, validate, query, inspect stats, diff, and minify JSON inside wp-admin. Zero data leaves your browser. Free forever.
 * Version:           1.0.0
 * Author:            vøiddo
 * Author URI:        https://voiddo.com
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       jsonyo-json-toolkit
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('JSONYO_VERSION', '1.0.0');
define('JSONYO_PLUGIN_FILE', __FILE__);
define('JSONYO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('JSONYO_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once JSONYO_PLUGIN_DIR . 'includes/class-jsonyo-admin.php';

add_action('plugins_loaded', function () {
    new Jsonyo_Admin();
});
