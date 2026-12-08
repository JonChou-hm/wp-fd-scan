<?php
/**
 * Plugin Name: Insight Pricelist
 * Description: Price lists featuring sections, a slogan, products, and descriptions. Place a list on a page using the <code>insight_pricelist</code> shortcode.
 * Version: 1.0.27
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: WPinsight.eu - Bas Buis
 * Author URI: https://wpinsight.eu
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: insight-pricelist
 *
 * @package InsightPricelist
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'IPLST_FILE' ) ) {
	return;
}

define( 'IPLST_VERSION', '1.0.27' );
define( 'IPLST_PRO_URL', 'https://wpinsight.eu/insight-pricelist/' );
define( 'IPLST_FILE', __FILE__ );
define( 'IPLST_DIR', plugin_dir_path( __FILE__ ) );
define( 'IPLST_URL', plugin_dir_url( __FILE__ ) );

/**
 * @param string $relative File under includes/.
 * @return void
 */
function iplst_require( $relative ) {
	require_once IPLST_DIR . 'includes/' . ltrim( (string) $relative, '/' );
}

/**
 * Editor and post type. Not used on a public request.
 *
 * @return void
 */
function iplst_load_admin() {
	iplst_require( 'class-data.php' );
	iplst_require( 'class-fonts.php' );
	iplst_require( 'class-post-type.php' );
	iplst_require( 'class-admin.php' );
	iplst_require( 'class-plugin.php' );
	\InsightPricelist\Plugin::boot();
	require_once IPLST_DIR . 'includes/class-wpinsight-plugin-list.php';
	WPinsight_Plugin_List::register( __FILE__, 'insight-pricelist', '' );
}

/**
 * Render stack. Called only after the shortcode is actually being rendered.
 *
 * @return void
 */
function iplst_load_front() {
	static $loaded = false;
	if ( $loaded ) {
		return;
	}
	$loaded = true;
	iplst_require( 'class-data.php' );
	iplst_require( 'class-post-type.php' );
	iplst_require( 'class-shortcode.php' );
	if ( ! post_type_exists( \InsightPricelist\Data::POST_TYPE ) ) {
		\InsightPricelist\Post_Type::register();
	}
}

/**
 * WordPress calls this only when a price list shortcode is in the content being rendered.
 *
 * @param array<string, string>|string $atts Shortcode attributes.
 * @return string
 */
function iplst_render_shortcode( $atts ) {
	iplst_load_front();
	return \InsightPricelist\Shortcode::render( $atts );
}

add_shortcode( 'insight_pricelist', 'iplst_render_shortcode' );

if ( is_admin() ) {
	iplst_load_admin();
}
