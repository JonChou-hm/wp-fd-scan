<?php
/**
 * Plugin Name: Sendigram Mail
 * Description: Official WordPress integration for the Sendigram email marketing platform, by Sendigram Pty Ltd (contacts, campaigns, forms).
 * Version: 1.2.6
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Sendigram Pty Ltd
 * Author URI: https://sendigram.com
 * Text Domain: sendigram-mail
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package SendigramMail
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('SENDIGRAM_MAIL_VERSION', '1.2.6');
define('SENDIGRAM_MAIL_DB_VERSION', '2');
define('SENDIGRAM_MAIL_MIN_PHP', '7.4');
define('SENDIGRAM_MAIL_MIN_WP', '6.2');
define('SENDIGRAM_MAIL_FILE', __FILE__);
define('SENDIGRAM_MAIL_PATH', plugin_dir_path(__FILE__));
define('SENDIGRAM_MAIL_URL', plugin_dir_url(__FILE__));
define('SENDIGRAM_MAIL_API_BASE', 'https://ems.sendigram.com/open-api/v1');

require_once SENDIGRAM_MAIL_PATH . 'src/Autoloader.php';
(new SendigramMail\Autoloader(SENDIGRAM_MAIL_PATH . 'src'))->register();

register_activation_hook(__FILE__, ['SendigramMail\\Lifecycle\\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['SendigramMail\\Lifecycle\\Deactivator', 'deactivate']);

add_action('plugins_loaded', ['SendigramMail\\Plugin', 'instance']);
