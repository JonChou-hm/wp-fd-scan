<?php

/**
 * Keyideas Universal Filter & Search
 *
 * @package       KeyideasUniversalFilterSearch
 * @author        Keyideas Infotech Pvt. Ltd.
 * @version       0.2.5
 *
 * @wordpress-plugin
 * Plugin Name:       Keyideas Universal Filter & Search
 * Description:       Creates configurable filter and search experiences from existing WordPress and WooCommerce data.
 * Version:           0.2.5
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Keyideas
 * Author URI:        https://www.keyideasinfotech.com/
 * Requires Plugins: woocommerce
 * Text Domain:       keyideas-universal-filter-search
 * License: 		  GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 */

defined('ABSPATH') || exit;

define('KUFS_VERSION', '0.2.5');
define('KUFS_DB_VERSION', '0.3.4');
define('KUFS_PLUGIN_FILE', __FILE__);
define('KUFS_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('KUFS_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('KUFS_PLUGIN_URL', plugin_dir_url(__FILE__));
require_once KUFS_PLUGIN_PATH . 'includes/build.php';

spl_autoload_register(
    static function ($class_name) {
        $prefix = 'KeyideasUniversalFilterSearch\\';

        if (0 !== strpos($class_name, $prefix)) {
            return;
        }

        $relative_class = substr($class_name, strlen($prefix));
        $file           = KUFS_PLUGIN_PATH . 'includes/' . str_replace('\\', '/', $relative_class) . '.php';

        if (file_exists($file)) {
            require_once $file;
        }
    }
);

require_once KUFS_PLUGIN_PATH . 'includes/functions.php';
require_once KUFS_PLUGIN_PATH . 'includes/hooks.php';
