<?php
/**
 * Plugin Name:       AriSEO
 * Plugin URI:        https://www.arihub.com/ariseo/
 * Description:       Meta tags, social previews, schema, XML sitemaps and breadcrumbs in one fast plugin. Includes content analysis and a one-click import from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework and five more.
 * Version:           0.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            AriHub
 * Author URI:        https://www.arihub.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ariseo
 * Domain Path:       /languages
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'ARISEO_VERSION', '0.3.0' );
define( 'ARISEO_FILE', __FILE__ );
define( 'ARISEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'ARISEO_URL', plugin_dir_url( __FILE__ ) );

require_once ARISEO_DIR . 'includes/class-ariseo-options.php';
require_once ARISEO_DIR . 'includes/class-ariseo-meta.php';
require_once ARISEO_DIR . 'includes/class-ariseo-compat.php';
require_once ARISEO_DIR . 'includes/class-ariseo-multilingual.php';
require_once ARISEO_DIR . 'includes/class-ariseo-vars.php';
require_once ARISEO_DIR . 'includes/class-ariseo-context.php';
require_once ARISEO_DIR . 'includes/class-ariseo-head.php';
require_once ARISEO_DIR . 'includes/class-ariseo-schema.php';
require_once ARISEO_DIR . 'includes/class-ariseo-breadcrumbs.php';
require_once ARISEO_DIR . 'includes/class-ariseo-blocks.php';
require_once ARISEO_DIR . 'includes/class-ariseo-woocommerce.php';
require_once ARISEO_DIR . 'includes/class-ariseo-rich.php';
require_once ARISEO_DIR . 'includes/class-ariseo-permalinks.php';
require_once ARISEO_DIR . 'includes/class-ariseo-legacy.php';
require_once ARISEO_DIR . 'includes/class-ariseo-abilities.php';
require_once ARISEO_DIR . 'includes/class-ariseo-modules.php';
require_once ARISEO_DIR . 'includes/class-ariseo-roles.php';
require_once ARISEO_DIR . 'includes/class-ariseo-headless.php';
require_once ARISEO_DIR . 'includes/class-ariseo-fields.php';
require_once ARISEO_DIR . 'includes/class-ariseo-audit.php';
require_once ARISEO_DIR . 'includes/class-ariseo-protect.php';
require_once ARISEO_DIR . 'includes/class-ariseo-sitemap.php';
require_once ARISEO_DIR . 'includes/class-ariseo-robots.php';
require_once ARISEO_DIR . 'includes/class-ariseo-indexnow.php';
require_once ARISEO_DIR . 'includes/class-ariseo-import.php';
require_once ARISEO_DIR . 'includes/class-ariseo-redirects.php';
require_once ARISEO_DIR . 'includes/class-ariseo-images.php';
require_once ARISEO_DIR . 'includes/class-ariseo-plugin.php';

if ( is_admin() ) {
	require_once ARISEO_DIR . 'admin/class-ariseo-admin.php';
	require_once ARISEO_DIR . 'admin/class-ariseo-editor.php';
	require_once ARISEO_DIR . 'admin/class-ariseo-terms.php';
	require_once ARISEO_DIR . 'admin/class-ariseo-columns.php';
	require_once ARISEO_DIR . 'admin/class-ariseo-redirects-admin.php';
	require_once ARISEO_DIR . 'admin/class-ariseo-media.php';
	require_once ARISEO_DIR . 'admin/class-ariseo-bulk.php';
}

register_activation_hook( __FILE__, array( 'AriSEO_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AriSEO_Plugin', 'deactivate' ) );

AriSEO_Plugin::instance();

/**
 * Print the breadcrumb trail. Themes can call this in a template.
 *
 * @param bool $echo Print (true) or return (false).
 * @return string
 */
function ariseo_breadcrumbs( $echo = true ) {
	$html = AriSEO_Breadcrumbs::render();
	if ( $echo ) {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
	}
	return $html;
}
