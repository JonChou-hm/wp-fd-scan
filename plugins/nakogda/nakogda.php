<?php
/**
 * Plugin Name: НаКогда (NaKogda) — онлайн-запись и чат
 * Description: Подключение онлайн-записи и чата НаКогда через блок, короткий код и настройки сайта.
 * Version: 1.0.0
 * Requires at least: 6.3
 * Requires PHP: 8.2
 * Author: НаКогда
 * Author URI: https://nakogda.ru/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nakogda
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

define('NAKOGDA_PLUGIN_FILE', __FILE__);
define('NAKOGDA_PLUGIN_VERSION', '1.0.0');

require_once __DIR__ . '/includes/class-embed-parser.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-assets.php';
require_once __DIR__ . '/includes/class-booking-renderer.php';
require_once __DIR__ . '/includes/class-plugin.php';

register_activation_hook(__FILE__, array('Nakogda\\Plugin', 'activate'));
\Nakogda\Plugin::boot();
