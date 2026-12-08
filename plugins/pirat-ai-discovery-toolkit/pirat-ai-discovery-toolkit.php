<?php
/*
Plugin Name: P-I-R-@-T™ Tools – AI Discovery Toolkit
Description: FREE AI discovery files, LLMS, sitemaps, crawler access, submissions and basic diagnostics for WordPress.
Requires at least: 6.4
Version: 6.19.10
Author: Ilja Hynek, P-I-R-@-T™ Tools
Author URI: https://profiles.wordpress.org/reklamniagent/
Text Domain: pirat-ai-discovery-toolkit
Requires PHP: 8.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™

if (!defined('ABSPATH')) {
    exit;
}


/*
 * Canonical WordPress.org slug migration guard.
 *
 * Private builds historically used ai-seo-toolkit/ai-seo-toolkit.php. WordPress
 * treats pirat-ai-discovery-toolkit/pirat-ai-discovery-toolkit.php as a separate
 * plugin. The canonical package must not change another plugin's activation
 * state, so an active legacy copy is handled as a user-resolved collision.
 *
 * While the legacy FREE entry is active (site-wide or network-wide), canonical
 * FREE stops before defining AIST constants/classes and shows an administrator
 * notice asking for manual legacy deactivation. Settings, retained data, storage
 * identifiers and both plugin file trees are left untouched. On the next request
 * after manual deactivation, canonical FREE boots normally and the existing
 * idempotent upgrade path synchronizes version/build metadata and defaults.
 */
$aist_legacy_free_entry = 'ai-seo-toolkit/ai-seo-toolkit.php';
$aist_active_plugins = (array) get_option('active_plugins', []);
$aist_network_active_plugins = is_multisite()
    ? (array) get_site_option('active_sitewide_plugins', [])
    : [];
$aist_legacy_marked_active = in_array($aist_legacy_free_entry, $aist_active_plugins, true)
    || isset($aist_network_active_plugins[$aist_legacy_free_entry]);
$aist_loaded_free_file = defined('AIST_PLUGIN_FILE')
    ? wp_normalize_path((string) AIST_PLUGIN_FILE)
    : '';
$aist_legacy_runtime_loaded = $aist_loaded_free_file !== ''
    && str_ends_with($aist_loaded_free_file, '/ai-seo-toolkit/ai-seo-toolkit.php');

if ($aist_legacy_marked_active || $aist_legacy_runtime_loaded) {
    $aist_legacy_collision_notice = static function (): void {
        if (!current_user_can('activate_plugins') && !current_user_can('manage_network_plugins')) {
            return;
        }

        $aist_plugins_url = is_network_admin()
            ? network_admin_url('plugins.php')
            : admin_url('plugins.php');

        echo '<div class="notice notice-warning"><p>'
            . esc_html__(
                'AI Discovery Toolkit FREE detected the older ai-seo-toolkit plugin still active. To prevent duplicate runtime loading, the canonical plugin is paused. Deactivate the older plugin manually; settings and retained data are not deleted. Then reload this page.',
                'pirat-ai-discovery-toolkit'
            )
            . ' <a href="' . esc_url($aist_plugins_url) . '">'
            . esc_html__('Open Plugins', 'pirat-ai-discovery-toolkit')
            . '</a></p></div>';
    };

    add_action('admin_notices', $aist_legacy_collision_notice);
    add_action('network_admin_notices', $aist_legacy_collision_notice);
    return;
}

/*
 * AIST constants already owned by another loaded copy must never be redefined.
 * Unknown collisions fail closed instead of emitting PHP warnings or partially
 * booting a duplicate runtime.
 */
if (defined('AIST_VERSION')) {
    return;
}

define('AIST_VERSION', '6.19.10');
define('AIST_CORE_API_VERSION', '1.0.0');
define('AIST_RELEASE_STATUS', 'FREE 6.19.10 – STABLE');
define('AIST_BUILD', '2026.12-free42-dev204-a8');
if (!defined('PIRAT_BUILD_FINGERPRINT')) { define('PIRAT_BUILD_FINGERPRINT', 'bbd2316d4bdbb60c34df263cc7078d6cb3120a7ef13e5505e523f8515b795724'); }
define('AIST_BUILD_FINGERPRINT', 'bbd2316d4bdbb60c34df263cc7078d6cb3120a7ef13e5505e523f8515b795724');
/* PIRAT-CANARY-DEV192-FREE-BOOTSTRAP-6F9A2C1E */
define('AIST_RELEASE_DATE', '2026-12-03');
define('AIST_EDITION', 'free');
define('AIST_PLUGIN_FILE', __FILE__);
define('AIST_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('AIST_PLUGIN_URL', plugin_dir_url(__FILE__));
define('AIST_CRON_HOOK', 'aist_generate_all_files_event');
define('AIST_LOCK_KEY', 'aist_generation_lock');

require_once AIST_PLUGIN_DIR . 'includes/autoload.php';

use AIST\Core\Activator;
use AIST\Core\Plugin;

register_activation_hook(__FILE__, [Activator::class, 'activate']);
register_deactivation_hook(__FILE__, [Activator::class, 'deactivate']);

add_action('plugins_loaded', static function (): void {
    \AIST\Integrity\RuntimeVerifier::register();
    Plugin::instance()->boot();
});
