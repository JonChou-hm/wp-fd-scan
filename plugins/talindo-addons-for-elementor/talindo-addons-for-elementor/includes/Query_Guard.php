<?php
namespace Xtra\Addons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Limits for post queries built from widget settings or from the public AJAX request.
 * Neither source is trusted: only publicly viewable post types and taxonomies are ever queried.
 */
final class Query_Guard {

	const MAX_PER_PAGE = 48;

	/** Registered as public, but not content for visitors. */
	const BLOCKED_TYPES = array( 'attachment', 'elementor_library', 'e-floating-buttons' );

	const ORDERBY = array( 'date', 'title', 'modified', 'comment_count', 'rand', 'menu_order', 'ID', 'author', 'name' );

	/**
	 * A publicly viewable post type; `post` when the requested one is not.
	 *
	 * @param mixed $type Requested post type.
	 */
	public static function post_type( $type ): string {
		$type = is_string( $type ) ? sanitize_key( $type ) : '';

		if ( '' === $type || in_array( $type, self::BLOCKED_TYPES, true ) || ! post_type_exists( $type ) || ! is_post_type_viewable( $type ) ) {
			return 'post';
		}

		return $type;
	}

	/**
	 * A publicly viewable taxonomy of that post type, or an empty string.
	 *
	 * @param mixed  $taxonomy  Requested taxonomy.
	 * @param string $post_type Already validated post type.
	 */
	public static function taxonomy( $taxonomy, string $post_type ): string {
		$taxonomy = is_string( $taxonomy ) ? sanitize_key( $taxonomy ) : '';

		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) || ! is_taxonomy_viewable( $taxonomy ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
			return '';
		}

		return $taxonomy;
	}

	/**
	 * Posts per page between 1 and MAX_PER_PAGE.
	 *
	 * @param mixed $number   Requested number.
	 * @param int   $fallback Used when nothing valid was requested.
	 */
	public static function per_page( $number, int $fallback = 6 ): int {
		$number = is_scalar( $number ) ? (int) $number : 0;

		return $number < 1 ? $fallback : min( $number, self::MAX_PER_PAGE );
	}

	/**
	 * An allowed `orderby` value.
	 *
	 * @param mixed $orderby Requested value.
	 */
	public static function orderby( $orderby ): string {
		return is_string( $orderby ) && in_array( $orderby, self::ORDERBY, true ) ? $orderby : 'date';
	}

	/**
	 * `ASC` or `DESC`.
	 *
	 * @param mixed $order Requested value.
	 */
	public static function order( $order ): string {
		return is_string( $order ) && 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';
	}
}
