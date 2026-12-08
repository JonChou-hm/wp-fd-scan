<?php
/**
 * Plugin Name: Scinorx Click Tracker
 * Plugin URI: https://scinorx.com/tools/click-tracker-by-scinorx/
 * Description: Track phone, email, and call-to-action clicks from your WordPress website.
 * Version: 1.0.2
 * Author: Scinorx Technologies
 * Author URI: https://scinorx.com/
 * Text Domain: scinorx-click-tracker
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package ClickTrackerByScinorx
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SCXCT_VERSION', '1.0.2');
define('SCXCT_DB_VERSION', '2');
define('SCXCT_PLUGIN_FILE', __FILE__);
define('SCXCT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SCXCT_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once SCXCT_PLUGIN_DIR . 'includes/class-scxct-helpers.php';
require_once SCXCT_PLUGIN_DIR . 'includes/class-scxct-activator.php';
require_once SCXCT_PLUGIN_DIR . 'includes/class-scxct-public.php';
require_once SCXCT_PLUGIN_DIR . 'includes/class-scxct-admin.php';

register_activation_hook(__FILE__, array('SCXCT_Activator', 'activate'));

add_action(
    'plugins_loaded',
    static function () {
        if (get_option('scxct_db_version') !== SCXCT_DB_VERSION) {
            SCXCT_Activator::activate();
        }

        new SCXCT_Public();
        new SCXCT_Admin();
    }
);
