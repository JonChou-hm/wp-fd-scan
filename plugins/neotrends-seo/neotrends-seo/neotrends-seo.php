<?php
/**
 * Plugin Name:       NeoTrends SEO
 * Description:       Lightweight, modern all-in-one SEO suite with real-time Gutenberg SEO & AI/GEO analysis, Google Discover Dual-Title & image checks, Schema.org JSON-LD, FAQ HTML accordion, XML sitemaps, internal link injection, and local WebP optimization.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            C Software Studio
 * Author URI:        https://getneotiler.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       neotrends-seo
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NEOTRENDS_SEO_VERSION', '1.0.0' );
define( 'NEOTRENDS_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEOTRENDS_SEO_URL', plugin_dir_url( __FILE__ ) );

// Load plugin modules.
require_once NEOTRENDS_SEO_DIR . 'includes/class-neotrends-seo-meta.php';
require_once NEOTRENDS_SEO_DIR . 'includes/class-neotrends-seo-schema.php';
require_once NEOTRENDS_SEO_DIR . 'includes/class-neotrends-seo-sitemap.php';
require_once NEOTRENDS_SEO_DIR . 'includes/class-neotrends-seo-internal-links.php';
require_once NEOTRENDS_SEO_DIR . 'includes/class-neotrends-seo-webp.php';
require_once NEOTRENDS_SEO_DIR . 'includes/class-neotrends-seo-dashboard.php';

/**
 * Enqueue block editor assets for the NeoTrends SEO Gutenberg Sidebar.
 */
function neotrends_seo_enqueue_block_editor_assets() {
	$asset_file = NEOTRENDS_SEO_DIR . 'build/index.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$assets = include $asset_file;

	wp_enqueue_script(
		'neotrends-seo-sidebar',
		NEOTRENDS_SEO_URL . 'build/index.js',
		isset( $assets['dependencies'] ) ? $assets['dependencies'] : array(),
		isset( $assets['version'] ) ? $assets['version'] : NEOTRENDS_SEO_VERSION,
		true
	);

	if ( file_exists( NEOTRENDS_SEO_DIR . 'build/index.css' ) ) {
		wp_enqueue_style(
			'neotrends-seo-sidebar-css',
			NEOTRENDS_SEO_URL . 'build/index.css',
			array( 'wp-components' ),
			isset( $assets['version'] ) ? $assets['version'] : NEOTRENDS_SEO_VERSION
		);
	}

	wp_localize_script(
		'neotrends-seo-sidebar',
		'neotrendsSeoData',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'neotrends_seo_nonce' ),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'neotrends_seo_enqueue_block_editor_assets' );

/**
 * Plugin activation hook: register sitemap rewrite rules and flush.
 */
function neotrends_seo_activate() {
	NeoTrends_SEO_Sitemap::activate();
}
register_activation_hook( __FILE__, 'neotrends_seo_activate' );

/**
 * Plugin deactivation hook: flush rewrite rules cleanly.
 */
function neotrends_seo_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'neotrends_seo_deactivate' );
