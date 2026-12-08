<?php
/**
 * Plugin Name:       TopoSEO Importer for Substack
 * Plugin URI:        https://www.toposeo.com/tools/substack-to-wordpress-importer/
 * Description:        Bulk-import your Substack back-catalogue into WordPress from a Substack export .zip — every published post, photos copied into the Media Library, Substack widgets stripped out, and configurable filing rules that sort posts into your categories.
 * Version:           1.2.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            TopoSEO
 * Author URI:        https://www.toposeo.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       toposeo-importer-for-substack
 * Domain Path:       /languages
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TOPOSUB_VERSION', '1.2.4' );
define( 'TOPOSUB_PLUGIN_FILE', __FILE__ );
define( 'TOPOSUB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TOPOSUB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once TOPOSUB_PLUGIN_DIR . 'includes/helpers.php';
require_once TOPOSUB_PLUGIN_DIR . 'includes/admin-ui.php';
require_once TOPOSUB_PLUGIN_DIR . 'includes/filing.php';
require_once TOPOSUB_PLUGIN_DIR . 'includes/pro.php';
require_once TOPOSUB_PLUGIN_DIR . 'includes/settings.php';
require_once TOPOSUB_PLUGIN_DIR . 'includes/canonical.php';
require_once TOPOSUB_PLUGIN_DIR . 'includes/import.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once TOPOSUB_PLUGIN_DIR . 'includes/cli.php';
}

