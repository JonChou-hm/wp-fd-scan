<?php
/**
 * Runs when PostShelf is deleted from the Plugins screen.
 *
 * Removes ONLY PostShelf's own options. Lists (`wp_show_posts` posts), their
 * `wpsp_` settings and widgets are left untouched on purpose: they belong to
 * the site and are shared with WP Show Posts.
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'postshelf_version' );
delete_option( 'postshelf_notice_dismissed' );
