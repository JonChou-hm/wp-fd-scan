<?php
/**
 * Plugin Name:       Benchnote
 * Plugin URI:        https://wordpress.org/plugins/benchnote/
 * Description:       A home for your projects: a Projects post type with period and "Ongoing", status, role, tools and links, a project log, and related projects, plus blocks to show them.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Fabio Huwyler
 * Author URI:        https://profiles.wordpress.org/fabiohuwyler/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       benchnote
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BENCHNOTE_VERSION', '1.0.0' );
define( 'BENCHNOTE_FILE', __FILE__ );
define( 'BENCHNOTE_DIR', plugin_dir_path( __FILE__ ) );
define( 'BENCHNOTE_URL', plugin_dir_url( __FILE__ ) );
define( 'BENCHNOTE_POST_TYPE', 'benchnote_project' );

require_once BENCHNOTE_DIR . 'includes/post-type.php';
require_once BENCHNOTE_DIR . 'includes/fields.php';
require_once BENCHNOTE_DIR . 'includes/period.php';
require_once BENCHNOTE_DIR . 'includes/blocks.php';
require_once BENCHNOTE_DIR . 'includes/templates.php';
require_once BENCHNOTE_DIR . 'includes/editor.php';
require_once BENCHNOTE_DIR . 'includes/import.php';
require_once BENCHNOTE_DIR . 'includes/compat.php';

register_activation_hook( __FILE__, 'benchnote_activate' );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/**
 * Register the post type and refresh the permalinks once, on activation.
 */
function benchnote_activate() {
	benchnote_register_post_type();
	flush_rewrite_rules();
}
