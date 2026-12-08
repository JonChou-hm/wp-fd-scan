<?php
/**
 * Plugin Name: The I.T. Bear Guardian
 * Description: Stops hackers and AI bots that rush the site. You choose how firm. wp-admin stays open. Available directly on WordPress.org.
 * Version: 1.0.3
 * Author: The I.T. Bear
 * Author URI: https://www.theitbear.nz/
 * Plugin URI: https://www.theitbear.nz/plugins-and-software/bear-guardian/
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: the-i-t-bear-guardian
 */

if (!defined('ABSPATH')) {
    exit;
}

define('TIB_ORG_VERSION', '1.0.3');
define('TIB_ORG_FILE', __FILE__);
define('TIB_ORG_DIR', plugin_dir_path(__FILE__));

require_once TIB_ORG_DIR . 'includes/class-store.php';
require_once TIB_ORG_DIR . 'includes/class-mail.php';
require_once TIB_ORG_DIR . 'includes/class-gate.php';
require_once TIB_ORG_DIR . 'includes/class-admin.php';
require_once TIB_ORG_DIR . 'includes/class-protect.php';
require_once TIB_ORG_DIR . 'includes/class-plugin.php';

register_activation_hook(__FILE__, array('TIB_Org_Plugin', 'activate'));
register_deactivation_hook(__FILE__, array('TIB_Org_Plugin', 'deactivate'));
add_action('plugins_loaded', array('TIB_Org_Plugin', 'init'));
