<?php
/**
 * Tweaks module — remove unnecessary WordPress front-end bloat.
 *
 * Each tweak is individually toggleable: disable emojis, embeds, dashicons,
 * query strings on static assets, XML-RPC, pingbacks, and head meta; plus
 * DNS-prefetch / preconnect resource hints.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Tweaks;

use Optimazz\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

class TweaksModule extends AbstractModule {

	public function id() {
		return 'tweaks';
	}

	public function name() {
		return __( 'Tweaks', 'optimazz' );
	}

	/**
	 * @return void
	 */
	public function register() {
		if ( $this->option( 'disable_emojis', false ) ) {
			$this->disable_emojis();
		}
		if ( $this->option( 'disable_embeds', false ) ) {
			$this->disable_embeds();
		}
		if ( $this->option( 'disable_dashicons', false ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'disable_dashicons' ), 100 );
		}
		if ( $this->option( 'remove_query_strings', false ) ) {
			add_filter( 'script_loader_src', array( $this, 'strip_query_string' ), 15 );
			add_filter( 'style_loader_src', array( $this, 'strip_query_string' ), 15 );
		}
		if ( $this->option( 'disable_xmlrpc', false ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
		}
		if ( $this->option( 'disable_pingback', false ) ) {
			add_action( 'pre_ping', array( $this, 'no_self_ping' ) );
		}
		if ( $this->option( 'remove_meta', false ) ) {
			$this->remove_head_meta();
		}

		add_filter( 'wp_resource_hints', array( $this, 'resource_hints' ), 10, 2 );
	}

	/**
	 * Remove the emoji detection script and styles.
	 *
	 * @return void
	 */
	private function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'tiny_mce_plugins', function ( $plugins ) {
			return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : $plugins;
		} );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * Disable the WordPress oEmbed/embed feature.
	 *
	 * @return void
	 */
	private function disable_embeds() {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_action( 'wp_footer', function () {
			wp_dequeue_script( 'wp-embed' );
		} );
		add_filter( 'embed_oembed_discover', '__return_false' );
	}

	/**
	 * Dequeue the dashicons stylesheet on the front-end for anonymous users.
	 *
	 * @return void
	 */
	public function disable_dashicons() {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_style( 'dashicons' );
			wp_deregister_style( 'dashicons' );
		}
	}

	/**
	 * Strip the ?ver= query string from a static asset URL.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function strip_query_string( $src ) {
		if ( $src && false !== strpos( $src, '?ver=' ) ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	}

	/**
	 * Remove the X-Pingback header.
	 *
	 * @param array $headers Headers.
	 * @return array
	 */
	public function remove_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Cancel self-pingbacks.
	 *
	 * @param array $links Links being pinged.
	 * @return void
	 */
	public function no_self_ping( &$links ) {
		$home = home_url();
		foreach ( $links as $i => $link ) {
			if ( 0 === strpos( $link, $home ) ) {
				unset( $links[ $i ] );
			}
		}
	}

	/**
	 * Remove generator, RSD, WLW manifest, shortlink, and feed links from <head>.
	 *
	 * @return void
	 */
	private function remove_head_meta() {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		remove_action( 'wp_head', 'rest_output_link_wp_head' );
		add_filter( 'the_generator', '__return_empty_string' );
	}

	/**
	 * Add configured DNS-prefetch / preconnect resource hints.
	 *
	 * @param array  $hints         Existing hints.
	 * @param string $relation_type Hint type.
	 * @return array
	 */
	public function resource_hints( $hints, $relation_type ) {
		if ( 'dns-prefetch' === $relation_type ) {
			foreach ( (array) $this->option( 'dns_prefetch', array() ) as $url ) {
				if ( $url ) {
					$hints[] = $url;
				}
			}
		}
		if ( 'preconnect' === $relation_type ) {
			foreach ( (array) $this->option( 'preconnect', array() ) as $url ) {
				if ( $url ) {
					$hints[] = array(
						'href'        => $url,
						'crossorigin' => 'anonymous',
					);
				}
			}
		}
		return $hints;
	}
}
