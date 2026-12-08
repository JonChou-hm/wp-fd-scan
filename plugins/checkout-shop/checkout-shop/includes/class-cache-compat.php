<?php

defined( 'ABSPATH' ) || exit;

class Checkout_Shop_Cache_Compat {

	const PATH_FILTERS = array(
		'rocket_delay_js_exclusions',
		'rocket_exclude_js',
		'rocket_exclude_defer_js',
		'litespeed_optimize_js_excludes',
		'litespeed_optm_js_defer_exc',
		'litespeed_optm_gm_js_exc',
	);

	const HANDLE_FILTERS = array(
		'sgo_js_minify_exclude',
		'sgo_javascript_combine_exclude',
		'sgo_js_async_exclude',
	);

	const TAG_ATTRIBUTES = ' data-no-optimize="1" data-no-defer="1" data-cfasync="false"';

	public static function register() {
		foreach ( self::PATH_FILTERS as $filter ) {
			add_filter( $filter, array( __CLASS__, 'exclude_path' ) );
		}

		foreach ( self::HANDLE_FILTERS as $filter ) {
			add_filter( $filter, array( __CLASS__, 'exclude_handle' ) );
		}

		add_filter( 'autoptimize_filter_js_exclude', array( __CLASS__, 'exclude_from_autoptimize' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'mark_tag' ), 10, 2 );
	}

	public static function script_path() {
		return dirname( plugin_basename( CHECKOUT_SHOP_FILE ) ) . '/assets/click.js';
	}

	public static function exclude_path( $excluded ) {
		$excluded   = is_array( $excluded ) ? $excluded : array();
		$excluded[] = self::script_path();

		return $excluded;
	}

	public static function exclude_handle( $excluded ) {
		$excluded   = is_array( $excluded ) ? $excluded : array();
		$excluded[] = Checkout_Shop_Click::SCRIPT_HANDLE;

		return $excluded;
	}

	public static function exclude_from_autoptimize( $excluded ) {
		$excluded = is_string( $excluded ) ? trim( $excluded ) : '';

		return '' === $excluded ? self::script_path() : $excluded . ', ' . self::script_path();
	}

	public static function mark_tag( $tag, $handle ) {
		if ( Checkout_Shop_Click::SCRIPT_HANDLE !== $handle || ! is_string( $tag ) || false !== strpos( $tag, 'data-no-optimize' ) ) {
			return $tag;
		}

		return preg_replace( '/<script\b/', '<script' . self::TAG_ATTRIBUTES, $tag, 1 );
	}

	public static function active_plugins() {
		$active = array();

		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$active[] = 'wp-rocket';
		}

		if ( defined( 'LSCWP_V' ) ) {
			$active[] = 'litespeed-cache';
		}

		if ( defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) ) {
			$active[] = 'autoptimize';
		}

		if ( defined( 'SiteGround_Optimizer\VERSION' ) ) {
			$active[] = 'sg-cachepress';
		}

		return $active;
	}
}
