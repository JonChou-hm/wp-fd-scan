<?php

/**
 * Plugin Name: CookieDesk CMP
 * Description: Cookie consent banner from CookieDesk: connect in one click, hold analytics and ads until consent, Google Consent Mode v2.
 * Version: 0.5.5
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: CookieDesk
 * Author URI: https://cookiedesk.am/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cookiedesk-cmp
 */
declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

use CookieDesk\WordPress\Admin;
use CookieDesk\WordPress\Configuration;
use CookieDesk\WordPress\ConsentInterop;
use CookieDesk\WordPress\Lifecycle;
use CookieDesk\WordPress\Pairing;
use CookieDesk\WordPress\Plugin;
use CookieDesk\WordPress\ResourceRules;
use CookieDesk\WordPress\Settings;

if (! defined('ABSPATH') || class_exists(Plugin::class, false)) {
    return;
}

require_once __DIR__.'/src/Configuration.php';
require_once __DIR__.'/src/CommerceInterop.php';
require_once __DIR__.'/src/CacheInterop.php';
require_once __DIR__.'/src/ResourceRules.php';
require_once __DIR__.'/src/TagAdapter.php';
require_once __DIR__.'/src/Plugin.php';
require_once __DIR__.'/src/InstallerHealth.php';
require_once __DIR__.'/src/Pairing.php';
require_once __DIR__.'/src/Settings.php';
require_once __DIR__.'/src/ConsentInterop.php';
require_once __DIR__.'/src/Admin.php';
require_once __DIR__.'/src/Lifecycle.php';

register_activation_hook(__FILE__, [Lifecycle::class, 'activate']);
register_deactivation_hook(__FILE__, [Lifecycle::class, 'deactivate']);
add_action('upgrader_process_complete', [Lifecycle::class, 'updated'], 10, 2);
(new Admin)->register();
(new Pairing)->register();
(new ConsentInterop)->register();

add_action('update_option_'.Configuration::OPTION_NAME, static function (): void {
    do_action('cookiedesk_cmp_lifecycle_changed', 'settings_changed', get_current_blog_id(), false);
});

add_action('wp', static function (): void {
    static $started = false;

    if ($started || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    $started = true;
    $stored = get_option(Configuration::OPTION_NAME, Settings::defaults());
    $rawRules = get_option('cookiedesk_cmp_resource_rules', ResourceRules::defaults());
    $enabled = Settings::resourceControlEnabled($stored);
    $configuration = null;
    try {
        $settings = Settings::fromStorage($stored, $rawRules);
        $configuration = $settings->configuration;
        $rules = $settings->rules;
    } catch (InvalidArgumentException) {
        /** Invalid enabled settings retain fail-closed controls for known optional resources. */
        $rules = Settings::fallbackResourceRules($stored, $rawRules);
    }
    (new Plugin($configuration, $rules, plugins_url('assets/health.js', __FILE__), $enabled))->register();
}, -1000000);
