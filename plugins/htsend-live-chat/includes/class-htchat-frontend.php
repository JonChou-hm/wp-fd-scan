<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the HTchat widget once per page through the WordPress script API.
 * Only the public widget key is printed. No remote requests, no database writes.
 */
class HTchat_Frontend {
	const HANDLE = 'htchat-widget';

	public static function init() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), 10, 3 );
		add_filter( 'wp_resource_hints', array( __CLASS__, 'hints' ), 10, 2 );
	}

	/** Every page rule lives in HTchat (Settings → Widget) and is applied by the widget itself. */
	public static function should_load() {
		try {
			$s = HTchat_Settings::get();
			if ( empty( $s['mode'] ) || empty( $s['enabled'] ) || ! HTchat_Settings::is_valid_widget_key( $s['widget_key'] ) ) {
				return false;
			}
			if ( is_feed() || is_embed() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
				return false;
			}
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public static function enqueue() {
		if ( ! self::should_load() ) {
			return;
		}
		$s   = HTchat_Settings::get();
		$src = add_query_arg( 'key', rawurlencode( $s['widget_key'] ), HTchat_API::app_url( '/widget.js' ) );
		wp_enqueue_script( self::HANDLE, $src, array(), HTCHAT_VERSION, array( 'in_footer' => true, 'strategy' => 'async' ) );
		wp_add_inline_script( self::HANDLE, 'window.__htchatKey=' . wp_json_encode( $s['widget_key'] ) . ';', 'before' );
	}

	public static function hints( $urls, $type ) {
		if ( 'preconnect' === $type && self::should_load() ) {
			$urls[] = array( 'href' => HTchat_API::app_url(), 'crossorigin' );
		}
		return $urls;
	}

	/** Adds identifying and optimizer-exclusion attributes (Rocket Loader, WP Rocket, LiteSpeed, Autoptimize) to the enqueued tags. */
	public static function tag( $tag, $handle, $src ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$s     = HTchat_Settings::get();
		$attrs = ' data-htchat="' . esc_attr( $s['widget_key'] ) . '" data-htchat-source="wordpress" data-cfasync="false" data-no-optimize="1" data-no-defer="1" data-no-minify="1"';
		return str_replace( '<script ', '<script' . $attrs . ' ', $tag );
	}
}
