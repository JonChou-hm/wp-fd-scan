<?php
/**
 * Plugin Name:       Nearmark Local SEO
 * Plugin URI:        https://michaelferrari.net/plugins/nearmark-local-seo/
 * Description:       Local SEO for small-business sites, managed from Appearance → Customize: business details and local business schema, homepage title and heading, FAQ with FAQ schema, AI-search settings (llms.txt, AI crawlers) and a health check.
 * Version:           2.0.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Michael Ferrari
 * Author URI:        https://michaelferrari.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nearmark-local-seo
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'NEARMARK_VERSION', '2.0.2' );
define( 'NEARMARK_FILE', __FILE__ );
define( 'NEARMARK_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEARMARK_URL', plugin_dir_url( __FILE__ ) );

require NEARMARK_DIR . 'includes/options.php';
require NEARMARK_DIR . 'includes/data.php';
require NEARMARK_DIR . 'includes/head.php';
require NEARMARK_DIR . 'includes/schema.php';
require NEARMARK_DIR . 'includes/frontend.php';
require NEARMARK_DIR . 'includes/ai.php';
require NEARMARK_DIR . 'includes/health.php';
require NEARMARK_DIR . 'includes/customizer.php';
require NEARMARK_DIR . 'includes/metabox.php';
require NEARMARK_DIR . 'includes/admin.php';
require NEARMARK_DIR . 'includes/upgrade.php';
require NEARMARK_DIR . 'includes/pro-offer.php';

register_activation_hook( __FILE__, 'nearmark_activate' );

/**
 * Create the settings option and bring over settings from Findable Local SEO (the
 * plugin's earlier name), if that was used on this site.
 */
function nearmark_activate() {
	if ( false === get_option( 'nearmark_options' ) ) {
		add_option( 'nearmark_options', array(), '', true );
	}
	nearmark_import_findable();
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'nearmark_action_links' );

/**
 * Links under the plugin name on the Plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function nearmark_action_links( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( admin_url( 'customize.php?autofocus[panel]=nearmark_panel' ) ) . '">' . esc_html__( 'Customize', 'nearmark-local-seo' ) . '</a>',
		'<a href="' . esc_url( admin_url( 'tools.php?page=nearmark-seo' ) ) . '">' . esc_html__( 'Health check', 'nearmark-local-seo' ) . '</a>'
	);
	return $links;
}

/**
 * Is Nearmark Local SEO Pro active?
 *
 * @return bool
 */
function nearmark_has_pro() {
	return defined( 'NEARMARK_PRO_VERSION' );
}
