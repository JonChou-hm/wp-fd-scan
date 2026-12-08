<?php
/**
 * Plugin Name: Formelya
 * Description: Créez des questionnaires professionnels, multi-étapes et personnalisables directement sur votre site internet.
 * Version: 1.0.10
 * Author: Syntia Evangelisti
 * Text Domain: formelya
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

define('FORMELYA_VERSION', '1.0.10');
define('FORMELYA_DB_VERSION', '1.0.1');
define('FORMELYA_FILE', __FILE__);
define('FORMELYA_DIR', plugin_dir_path(__FILE__));
define('FORMELYA_URL', plugin_dir_url(__FILE__));

require_once FORMELYA_DIR . 'includes/class-formelya-install.php';
require_once FORMELYA_DIR . 'includes/class-formelya-core.php';
require_once FORMELYA_DIR . 'includes/class-formelya-admin.php';
require_once FORMELYA_DIR . 'includes/class-formelya-frontend.php';
require_once FORMELYA_DIR . 'includes/class-formelya-ajax.php';
require_once FORMELYA_DIR . 'includes/class-formelya-email.php';
require_once FORMELYA_DIR . 'includes/class-formelya-privacy.php';

register_activation_hook(__FILE__, ['Formelya_Install', 'activate']);
register_deactivation_hook(__FILE__, ['Formelya_Install', 'deactivate']);

add_action('plugins_loaded', function () {
    Formelya_Install::maybe_upgrade();
    Formelya_Core::init();
    Formelya_Admin::init();
    Formelya_Frontend::init();
    Formelya_Ajax::init();
    Formelya_Email::init();
    Formelya_Privacy::init();
});
