<?php
/**
 * Plugin Name: u0life AI Assistant
 * Plugin URI: https://u0life.com/integrations/cms/wordpress/
 * Description: Connects WordPress to u0life through restricted content, taxonomy, media and settings actions.
 * Version: 0.4.4
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: u0life
 * Author URI: https://u0life.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: u0life-ai-assistant
 */

if (!defined('ABSPATH')) {
    exit;
}

define('U0LIFE_WP_STORE_VERSION', '0.4.4');
define('U0LIFE_WP_STORE_FILE', __FILE__);
define('U0LIFE_WP_STORE_DIR', plugin_dir_path(__FILE__));

require_once U0LIFE_WP_STORE_DIR . 'includes/class-u0life-wordpress-action-engine.php';
require_once U0LIFE_WP_STORE_DIR . 'includes/class-u0life-wordpress-store.php';

register_activation_hook(__FILE__, array('U0life_WordPress_Store', 'activate'));
U0life_WordPress_Store::instance();
