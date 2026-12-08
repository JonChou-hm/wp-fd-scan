<?php
/**
 * Plugin Name:       PostShelf – Post Grid and List Shortcode
 * Description:       Show lists of posts from any post type with a shortcode, block or widget. Drop-in successor to WP Show Posts: your existing lists keep working.
 * Version:           0.1.10
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            PostShelf contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       postshelf
 *
 * PostShelf is a fork of WP Show Posts 1.1.6 by Tom Usborne (GeneratePress),
 * https://wordpress.org/plugins/wp-show-posts/ , released under GPLv2 or later.
 *
 * WP Show Posts: Copyright Tom Usborne and the WP Show Posts contributors.
 * Copyright PostShelf contributors.
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation; either version 2 of the License, or (at your option)
 * any later version. This program is distributed WITHOUT ANY WARRANTY; see
 * the GNU General Public License for more details.
 */

defined( 'ABSPATH' ) || exit;

define( 'POSTSHELF_VERSION', '0.1.10' );
define( 'POSTSHELF_FILE', __FILE__ );
define( 'POSTSHELF_DIR', plugin_dir_path( __FILE__ ) );
define( 'POSTSHELF_URL', plugin_dir_url( __FILE__ ) );

require_once POSTSHELF_DIR . 'includes/settings.php';
require_once POSTSHELF_DIR . 'includes/compat.php';
require_once POSTSHELF_DIR . 'includes/render.php';
require_once POSTSHELF_DIR . 'includes/widget.php';
require_once POSTSHELF_DIR . 'includes/block.php';

if ( is_admin() ) {
	require_once POSTSHELF_DIR . 'admin/metaboxes.php';
	require_once POSTSHELF_DIR . 'admin/tools.php';
}

register_activation_hook( __FILE__, 'postshelf_activate' );

/**
 * Runs once when the plugin is activated. Only stores PostShelf's own version.
 * Nothing belonging to WP Show Posts is created, changed or deleted.
 */
function postshelf_activate() {
	update_option( 'postshelf_version', POSTSHELF_VERSION, false );
}
