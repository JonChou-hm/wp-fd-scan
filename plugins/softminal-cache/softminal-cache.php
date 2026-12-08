<?php

/**
 * Plugin Name:       Softminal Cache
 * Plugin URI:        https://softminalcache.com
 * Description:       A 100% free WordPress cache plugin with AI access and everything others sell as Pro: page cache, critical CSS, WebP and AVIF, Redis and more. Free forever, no upsells, no ads.
 * Version:           1.3.2
 * Author:            Softminal
 * Author URI:        https://softminal.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       softminal-cache
 * Domain Path:       /languages
 * Requires at least: 6.2
 * Requires PHP:      7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once plugin_dir_path(__FILE__) . 'config/constants.php';
require_once SOFTMINAL_CACHE_DIR . 'vendor/autoload.php';
require_once SOFTMINAL_CACHE_DIR . 'app/helpers.php';

use SoftminalCache\App\Plugin;
use SoftminalCache\App\Install;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\CriticalCss\CriticalCss;

register_activation_hook(__FILE__, [Install::class, 'activate']);
register_deactivation_hook(__FILE__, [Install::class, 'deactivate']);

// Without the drop-in (wp-config.php not writable, multisite), serve cached
// pages as early as a plugin can, before themes and other plugins load.
PageCache::serveFallback();

// The CSS generator's page loads are shown as a logged-out visitor sees them (see CriticalCss).
CriticalCss::beginGeneration();

// Bundled translations in /languages. WordPress loads an official language pack from
// wp-content/languages/plugins/ first when one exists, so this is only the fallback.
function softminal_cache_load_translations(): void {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Bundled translations ship before the wordpress.org language packs exist; a pack, when present, is loaded first
    load_plugin_textdomain('softminal-cache', false, dirname(plugin_basename(__FILE__)) . '/languages');
}
add_action('init', 'softminal_cache_load_translations', 0);

function softminal_cache_init(): void {
    Plugin::getInstance()->run();
}
add_action('plugins_loaded', 'softminal_cache_init');
