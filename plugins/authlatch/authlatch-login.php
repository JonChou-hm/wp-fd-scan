<?php
/**
 * Plugin Name: AuthLatch
 * Plugin URI: https://github.com/RayhanSysMin/authlatch
 * Description: Passwordless login with magic links, passkeys, single-session control, admin-scoped access links, and built-in SMTP delivery.
 * Version: 1.0.2
 * Author: Rayhan Sardar
 * Author URI: https://github.com/RayhanSysMin
 * Text Domain: authlatch
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.4
 * Tested up to: 7.1
 * Requires PHP: 8.0
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('MAGIC_LOGIN_VERSION', '1.0.2');
define('MAGIC_LOGIN_FILE', __FILE__);
define('MAGIC_LOGIN_DIR', plugin_dir_path(__FILE__));
define('MAGIC_LOGIN_URL', plugin_dir_url(__FILE__));

$magic_login_autoload = MAGIC_LOGIN_DIR . 'vendor/autoload.php';
if (is_readable($magic_login_autoload)) {
    require_once $magic_login_autoload;
}

require_once MAGIC_LOGIN_DIR . 'includes/helpers.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-activator.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-settings.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-token-store.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-email.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-smtp.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-session-guard.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-magic-link.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-login-page.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-passkeys.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-account.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-admin.php';
require_once MAGIC_LOGIN_DIR . 'includes/class-plugin.php';

register_activation_hook(__FILE__, ['MagicLogin\\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['MagicLogin\\Activator', 'deactivate']);

add_action('plugins_loaded', static function (): void {
    MagicLogin\Plugin::instance()->boot();
});
