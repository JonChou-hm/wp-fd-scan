<?php
/**
 * Plugin Name:       Global AI Gallery
 * Plugin URI:        https://globalai.software/plugin-global-ai-gallery
 * Description:       Image and video galleries and albums with a premium PhotoSwipe lightbox and a native Elementor widget.
 * Version:           1.3.8
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Global AI LLC
 * Author URI:        https://globalai.software/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       global-ai-gallery
 * Domain Path:       /languages
 *
 * @package GrowthAIWPGallery
 */

if (!defined('ABSPATH')) {
    exit;
}

// ── Legacy-copy guard ────────────────────────────────────────────────
// The plugin shipped as "growth-ai-gallery" before the WordPress.org
// rename. Both copies define the same GAWPG_* constants and register the
// same post types, so they must never run side by side: if the legacy
// copy somehow loaded first, let it run alone for this request instead
// of fataling on duplicate constants.
if (defined('GAWPG_VERSION')) {
    return;
}

define('GAWPG_VERSION', '1.3.8');
define('GAWPG_PLUGIN_FILE', __FILE__);
define('GAWPG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GAWPG_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GAWPG_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Retire the pre-rename copy if it is still active alongside this one.
// Galleries/albums live in shared gawpg_* post types and meta, so
// deactivating the legacy plugin loses no data.
add_action('admin_init', static function () {
    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $gawpg_legacy = 'growth-ai-gallery/growth-ai-gallery.php';
    if (is_plugin_active($gawpg_legacy)) {
        deactivate_plugins($gawpg_legacy, false, is_plugin_active_for_network($gawpg_legacy));
        set_transient('gawpg_legacy_deactivated_notice', 1, 5 * MINUTE_IN_SECONDS);
    }
});

add_action('admin_notices', static function () {
    if (!get_transient('gawpg_legacy_deactivated_notice')) {
        return;
    }
    echo '<div class="notice notice-warning is-dismissible"><p>'
       . esc_html__('Global AI Gallery: a cópia antiga "Growth AI Gallery" foi desativada automaticamente — as duas edições não podem estar ativas em simultâneo. As tuas galerias e álbuns mantêm-se intactos. Podes apagar o plugin antigo em segurança.', 'global-ai-gallery')
       . '</p></div>';
});

// Composer autoload (if present)
$gawpg_autoload = GAWPG_PLUGIN_DIR . 'vendor/autoload.php';
if (file_exists($gawpg_autoload)) {
    require_once $gawpg_autoload;
}

require_once GAWPG_PLUGIN_DIR . 'includes/class-plugin.php';

// Preload Activator/Deactivator so register_*_hook callbacks resolve during
// WordPress's sandbox-activation phase (before plugins_loaded fires).
require_once GAWPG_PLUGIN_DIR . 'includes/class-activator.php';
require_once GAWPG_PLUGIN_DIR . 'includes/class-deactivator.php';

register_activation_hook(__FILE__, ['GrowthAIWPGallery\\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['GrowthAIWPGallery\\Deactivator', 'deactivate']);

add_action('plugins_loaded', static function () {
    \GrowthAIWPGallery\Plugin::instance()->boot();
});
