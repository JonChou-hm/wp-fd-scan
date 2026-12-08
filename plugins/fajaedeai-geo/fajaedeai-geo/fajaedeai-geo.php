<?php
/**
 * Plugin Name:       FajaedeAI Geo
 * Description:       Gutenberg sidebar for entity mapping, Schema.org JSON-LD, a local GEO audit and LLM-ready content exports.
 * Version:           0.2.1
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            Fajaede
 * Author URI:        https://www.fajaede.nl/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fajaedeai-geo
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

define('FAJAEDEAI_GEO_VERSION', '0.2.1');
define('FAJAEDEAI_GEO_PATH', plugin_dir_path(__FILE__));
define('FAJAEDEAI_GEO_URL', plugin_dir_url(__FILE__));

/**
 * Other SEO plugins that print their own JSON-LD (name => active). One list for PHP and the editor sidebar.
 */
function fajaedeai_geo_active_seo_plugins(): array {
    return [
        'Yoast SEO' => defined('WPSEO_VERSION'),
        'Rank Math' => defined('RANK_MATH_VERSION'),
        'AIOSEO'    => defined('AIOSEO_VERSION'),
        'SEOPress'  => defined('SEOPRESS_VERSION'),
        'FajaedeSEO' => defined('FAJAEDESEO_VERSION') && get_option('fajaedeseo_disable_schema', '0') !== '1',   // unless its schema output is switched off
    ];
}

/**
 * Polite policy: only print schema when no other SEO plugin does. Developers can override it with
 * add_filter('fajaedeai_geo_should_output_jsonld', '__return_true');
 */
function fajaedeai_geo_can_output_schema(): bool {
    $should_output = !in_array(true, fajaedeai_geo_active_seo_plugins(), true);
    return (bool) apply_filters('fajaedeai_geo_should_output_jsonld', $should_output);
}

require_once FAJAEDEAI_GEO_PATH . 'src/php/bootstrap.php';
