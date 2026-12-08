<?php
/**
 * Plugin Name:       Turnquill Flipbook
 * Description:       Turn PDFs and image sets into responsive, brandable flipbooks. Embed them with a block, a shortcode or an iframe.
 * Version:           0.3.1
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            The Concrete Protector
 * Author URI:        https://theconcreteprotector.com/
 * License:           GPL-3.0-only
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       turnquill
 *
 * Turnquill source is licensed under GPL-2.0-or-later. The distribution
 * combining Turnquill with Apache-2.0 PDF.js uses GPL version 3.
 * See LICENSE and LICENSE-GPL-3.0 for the terms.
 *
 * @package Turnquill
 */

declare( strict_types=1 );

namespace Turnquill;

defined( 'ABSPATH' ) || exit;

const VERSION   = '0.3.1';
const POST_TYPE = 'turnquill_book';
const META_KEY  = '_turnquill_config';
const OPTION    = 'turnquill_settings';

define( 'TURNQUILL_FILE', __FILE__ );

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/books.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/render.php';
require_once __DIR__ . '/includes/features.php';

add_action( 'init', __NAMESPACE__ . '\\install_capabilities', 5 );
add_action( 'init', __NAMESPACE__ . '\\register_post_type' );
add_action( 'init', __NAMESPACE__ . '\\register_embeds' );
add_action( 'admin_notices', __NAMESPACE__ . '\\missing_file_notice' );
add_action( 'admin_init', __NAMESPACE__ . '\\register_settings' );
add_action( 'admin_init', __NAMESPACE__ . '\\privacy_policy_content' );
add_action( 'admin_menu', __NAMESPACE__ . '\\add_settings_page' );
add_action( 'add_meta_boxes_' . POST_TYPE, __NAMESPACE__ . '\\add_meta_boxes' );
add_action( 'save_post_' . POST_TYPE, __NAMESPACE__ . '\\save_book', 10, 2 );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\admin_assets' );
add_filter( 'manage_' . POST_TYPE . '_posts_columns', __NAMESPACE__ . '\\list_columns' );
add_action( 'manage_' . POST_TYPE . '_posts_custom_column', __NAMESPACE__ . '\\list_column', 10, 2 );
add_filter( 'the_content', __NAMESPACE__ . '\\book_page_content' );
add_filter( 'query_vars', __NAMESPACE__ . '\\query_vars' );
add_action( 'template_redirect', __NAMESPACE__ . '\\maybe_render_embed' );
add_action( 'wp_head', __NAMESPACE__ . '\\share_image' );
add_action( 'wp_ajax_turnquill_view', __NAMESPACE__ . '\\record_view' );
add_action( 'wp_ajax_nopriv_turnquill_view', __NAMESPACE__ . '\\record_view' );
// The book's source and display controls are classic meta boxes.
add_filter( 'use_block_editor_for_post_type', __NAMESPACE__ . '\\use_classic_editor', 10, 2 );

register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/**
 * Registers the post type before flushing, so flipbook addresses work straight away.
 */
function activate(): void {
	install_capabilities();
	register_post_type();
	flush_rewrite_rules();
}

/**
 * Keeps flipbooks out of the block editor.
 *
 * @param bool   $use_block_editor Whether the post type uses the block editor.
 * @param string $post_type        Post type name.
 */
function use_classic_editor( $use_block_editor, $post_type ) {
	return POST_TYPE === $post_type ? false : $use_block_editor;
}
