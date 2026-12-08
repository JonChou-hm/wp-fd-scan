<?php
/**
 * Plugin Name: AnchorWeft Internal Links
 * Description: Add internal links to selected posts and pages. Preview matching content, apply your rule, and undo eligible changes.
 * Version: 2.1.5
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: SoftForWP
 * Author URI: https://softforwp.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: anchorweft-internal-links
 *
 * @package SoftForWPAnchorWeft
 */

namespace SoftForWP\AnchorWeft\Directory;

if ( ! defined( 'ABSPATH' ) ) {
 exit;
}

require_once __DIR__ . '/includes/class-link-inserter.php';
require_once __DIR__ . '/includes/class-plugin.php';

Plugin::register();

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( Plugin::class, 'plugin_links' ) );
