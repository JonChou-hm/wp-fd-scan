<?php
/**
 * Feature: disable emojis.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the emoji detection script, styles, filters and TinyMCE plugin on the front end and in the admin.
 *
 * @since 0.5.0
 */
final class DisableEmojis implements FeatureInterface {

	/**
	 * Removes the emoji hooks and registers the filters.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
		remove_action( 'enqueue_embed_scripts', 'wp_enqueue_emoji_styles' );

		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

		add_action( 'admin_init', array( $this, 'remove_admin_hooks' ) );

		add_filter( 'tiny_mce_plugins', array( $this, 'filter_tinymce_plugins' ) );
		add_filter( 'wp_resource_hints', array( $this, 'filter_resource_hints' ), 10, 2 );
	}

	/**
	 * Removes the emoji hooks of the admin.
	 *
	 * Core adds them in wp-admin/includes/admin-filters.php, which loads
	 * after plugins_loaded, so the removal is deferred to admin_init. The
	 * stylesheet is enqueued by wp_enqueue_emoji_styles() on
	 * admin_enqueue_scripts; Core keeps the admin_print_scripts and
	 * admin_print_styles pair for backward compatibility.
	 *
	 * @since 0.7.0
	 */
	public function remove_admin_hooks() {
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	}

	/**
	 * Removes the emoji plugin from TinyMCE.
	 *
	 * @since 0.5.0
	 *
	 * @param array $plugins TinyMCE plugin names.
	 * @return array Filtered plugin names.
	 */
	public function filter_tinymce_plugins( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
	}

	/**
	 * Removes the emoji CDN host from the DNS prefetch hints.
	 *
	 * @since 0.5.0
	 *
	 * @param array  $urls          URLs or resource attribute arrays to print.
	 * @param string $relation_type Relation type the URLs are printed for.
	 * @return array Filtered URLs.
	 */
	public function filter_resource_hints( $urls, $relation_type ) {

		if ( 'dns-prefetch' !== $relation_type ) {
			return $urls;
		}

		foreach ( $urls as $key => $url ) {
			$host = wp_parse_url( is_array( $url ) ? ( $url['href'] ?? '' ) : $url, PHP_URL_HOST );

			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- A host name to compare with, nothing is loaded from it.
			if ( 's.w.org' === $host ) {
				unset( $urls[ $key ] );
			}
		}

		return $urls;
	}
}
