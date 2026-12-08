<?php
/**
 * Plugin Name: EMIANO SEO
 * Description: Control titles, social sharing, sitemaps, structured data, breadcrumbs, and indexing with one lightweight SEO plugin.
 * Version: 1.0.0
 * Author: Litty
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: emiano-seo
 * Domain Path: /languages
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EMIANO_SEO_VERSION', '1.0.0' );
define( 'EMIANO_SEO_PLUGIN_FILE', __FILE__ );
define( 'EMIANO_SEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EMIANO_SEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Future Freemius SDK integration belongs here.

/** Register bundled translations for lazy loading on supported WordPress versions. */
function emiano_seo_register_translation_path() {
	global $wp_textdomain_registry, $l10n;
	$wp_textdomain_registry->set_custom_path( 'emiano-seo', EMIANO_SEO_PLUGIN_DIR . 'languages' );
	// Allow lazy loading to retry if an earlier lookup had no translations.
	if ( isset( $l10n['emiano-seo'] ) && $l10n['emiano-seo'] instanceof NOOP_Translations ) {
		unset( $l10n['emiano-seo'] );
	}
	// Prioritize the language pack and supplement missing strings with bundled translations.
	$locale = determine_locale();
	$file = 'emiano-seo-' . $locale . '.mo';
	load_textdomain( 'emiano-seo', WP_LANG_DIR . '/plugins/' . $file, $locale );
	load_textdomain( 'emiano-seo', EMIANO_SEO_PLUGIN_DIR . 'languages/' . $file, $locale );
}
add_action( 'init', 'emiano_seo_register_translation_path', 0 );

require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-settings.php';
require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-variables.php';
require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-frontend.php';
require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-metabox.php';
require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-admin.php';
require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-sitemap.php';

new EMIANO_SEO_Admin();

new EMIANO_SEO_Frontend();
new EMIANO_SEO_Metabox();

new EMIANO_SEO_Sitemap();

require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-schema.php';
new EMIANO_SEO_Schema();

require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-breadcrumbs.php';
add_action( 'init', array( 'EMIANO_SEO_Breadcrumbs', 'register' ) );

if ( file_exists( EMIANO_SEO_PLUGIN_DIR . 'includes/class-authors.php' ) ) {
	require_once EMIANO_SEO_PLUGIN_DIR . 'includes/class-authors.php';
	new EMIANO_SEO_Authors();
	register_activation_hook( __FILE__, array( 'EMIANO_SEO_Authors', 'register_article_author_role' ) );
}
