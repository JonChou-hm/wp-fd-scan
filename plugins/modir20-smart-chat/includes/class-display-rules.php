<?php
/**
 * Display rules: decide whether the widget may load on the current request.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Display_Rules
 */
class Modir20_SC_Display_Rules {

	/**
	 * Cached verdict for the current request.
	 *
	 * @var bool|null
	 */
	private static $verdict = null;

	/**
	 * Should the widget be rendered on the current page?
	 *
	 * @return bool
	 */
	public static function should_display() {
		if ( null !== self::$verdict ) {
			return self::$verdict;
		}

		self::$verdict = false;

		if ( ! Modir20_SC_Settings::is_enabled() ) {
			return false;
		}

		// Never load inside the admin, feeds, embeds, robots or AJAX endpoints.
		if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		// Do not render inside the Elementor editor/preview or the block editor preview.
		if ( self::is_editor_context() ) {
			return false;
		}

		$path = self::current_path();

		// Hard exclusions always win.
		if ( self::path_matches( $path, (string) Modir20_SC_Settings::get( 'display', 'exclude_paths', '' ) ) ) {
			return false;
		}

		$queried_id = self::queried_id();
		$exclude_ids = self::id_list( (string) Modir20_SC_Settings::get( 'display', 'exclude_ids', '' ) );

		if ( $queried_id && in_array( $queried_id, $exclude_ids, true ) ) {
			return false;
		}

		$mode = (string) Modir20_SC_Settings::get( 'display', 'mode', 'all' );

		if ( 'include' === $mode ) {
			$include_ids = self::id_list( (string) Modir20_SC_Settings::get( 'display', 'include_ids', '' ) );

			$included = ( $queried_id && in_array( $queried_id, $include_ids, true ) )
				|| self::path_matches( $path, (string) Modir20_SC_Settings::get( 'display', 'include_paths', '' ) );

			/** This filter is documented below. */
			self::$verdict = (bool) apply_filters( 'm20sc_should_display', $included, $path, $queried_id );

			return self::$verdict;
		}

		// "all" mode still respects the post-type allow list on singular views.
		if ( self::is_singular_view() ) {
			$post_types = (array) Modir20_SC_Settings::get( 'display', 'post_types', array() );
			$post_type  = self::current_post_type();

			if ( ! empty( $post_types ) && $post_type && ! in_array( $post_type, $post_types, true ) ) {
				self::$verdict = false;
				return self::$verdict;
			}
		}

		/**
		 * Filter the final display verdict.
		 *
		 * @param bool   $display     Verdict.
		 * @param string $path        Current path.
		 * @param int    $queried_id  Queried object id.
		 */
		self::$verdict = (bool) apply_filters( 'm20sc_should_display', true, $path, $queried_id );

		return self::$verdict;
	}

	/**
	 * Reset the cached verdict (used by tests and CLI contexts).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$verdict = null;
	}

	/**
	 * Is the current request a singular view?
	 *
	 * @return bool
	 */
	private static function is_singular_view() {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return true;
		}

		return is_singular();
	}

	/**
	 * Current post type for singular views (WooCommerce aware).
	 *
	 * @return string
	 */
	private static function current_post_type() {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return 'product';
		}

		$post_type = get_post_type();

		return is_string( $post_type ) ? $post_type : '';
	}

	/**
	 * Queried object id, including the WooCommerce shop page and the blog page.
	 *
	 * @return int
	 */
	private static function queried_id() {
		if ( function_exists( 'is_shop' ) && is_shop() && function_exists( 'wc_get_page_id' ) ) {
			return (int) wc_get_page_id( 'shop' );
		}

		if ( is_home() && ! is_front_page() ) {
			$page_for_posts = (int) get_option( 'page_for_posts' );
			return $page_for_posts > 0 ? $page_for_posts : 0;
		}

		if ( is_front_page() && 'page' === get_option( 'show_on_front' ) ) {
			return (int) get_option( 'page_on_front' );
		}

		$id = get_queried_object_id();

		return $id ? (int) $id : 0;
	}

	/**
	 * Normalised current path relative to the site root.
	 *
	 * @return string
	 */
	private static function current_path() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home_path && '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}

		$path = ltrim( $path, '/' );

		return '' === $path ? '' : rawurldecode( $path );
	}

	/**
	 * Match a path against newline separated wildcard rules.
	 *
	 * @param string $path  Current path.
	 * @param string $rules Newline separated rules.
	 * @return bool
	 */
	public static function path_matches( $path, $rules ) {
		$path  = ltrim( (string) $path, '/' );
		$lines = preg_split( '/\r\n|\r|\n/', (string) $rules );

		foreach ( (array) $lines as $rule ) {
			$rule = trim( $rule );
			if ( '' === $rule ) {
				continue;
			}
			$rule = ltrim( $rule, '/' );

			if ( $rule === $path ) {
				return true;
			}

			if ( false === strpos( $rule, '*' ) ) {
				// Prefix match so "checkout" also covers "checkout/order-received".
				if ( '' !== $path && 0 === strpos( $path, rtrim( $rule, '/' ) . '/' ) ) {
					return true;
				}
				continue;
			}

			$pattern = '#^' . str_replace( '\*', '.*', preg_quote( $rule, '#' ) ) . '$#i';
			if ( preg_match( $pattern, $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Parse "1,2,3" into integers.
	 *
	 * @param string $value Raw list.
	 * @return array
	 */
	private static function id_list( $value ) {
		$parts = preg_split( '/[\s,;]+/', (string) $value );
		$ids   = array();

		foreach ( (array) $parts as $part ) {
			$id = absint( $part );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Detect page builders' editing contexts.
	 *
	 * @return bool
	 */
	private static function is_editor_context() {
		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		if ( isset( $_GET['action'] ) && 'elementor' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		if ( function_exists( 'is_preview' ) && is_preview() && current_user_can( 'edit_posts' ) ) {
			return true;
		}

		return false;
	}
}
