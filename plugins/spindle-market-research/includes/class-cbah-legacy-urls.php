<?php
/**
 * Public URL slugs for the research content types, plus compatibility with the
 * slugs used before 1.8.5.
 *
 * Earlier builds used a client-specific "capital-" prefix (for example
 * /capital-equity/). Slugs are now generic ("research-equity"). Old links keep
 * working: the old rules still resolve, and visitors are redirected (301) to the
 * current address.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CBAH_Legacy_Urls {

	/**
	 * Bump when any public slug changes so rewrite rules are rebuilt once.
	 */
	const REWRITE_REVISION = '2';

	const REVISION_OPTION = 'cbah_rewrite_rev';

	public function __construct() {
		add_action( 'init', array( $this, 'register_legacy_rules' ), 20 );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );
		add_action( 'template_redirect', array( $this, 'redirect_legacy_requests' ), 1 );
	}

	/**
	 * Current public slug for a content type.
	 *
	 * @param string $post_type Post type key, e.g. cbah_fixed_income.
	 * @return string e.g. research-fixed-income.
	 */
	public static function get_slug( $post_type ) {
		return 'research-' . str_replace( '_', '-', preg_replace( '/^cbah_/', '', (string) $post_type ) );
	}

	/**
	 * Slug used before 1.8.5 for a content type.
	 *
	 * @param string $post_type Post type key.
	 * @return string e.g. capital-fixed_income.
	 */
	public static function get_legacy_slug( $post_type ) {
		return 'capital-' . preg_replace( '/^cbah_/', '', (string) $post_type );
	}

	/**
	 * @return string[] Post type keys that have public URLs.
	 */
	private function get_post_types() {
		return CBAH_Admin_Dashboard_Data::get_content_types();
	}

	/**
	 * Keeps old single and archive URLs resolvable.
	 */
	public function register_legacy_rules() {
		foreach ( $this->get_post_types() as $post_type ) {
			$legacy = preg_quote( self::get_legacy_slug( $post_type ), '#' );
			add_rewrite_rule( '^' . $legacy . '/page/([0-9]{1,})/?$', 'index.php?post_type=' . $post_type . '&paged=$matches[1]', 'top' );
			add_rewrite_rule( '^' . $legacy . '/([^/]+)/?$', 'index.php?post_type=' . $post_type . '&name=$matches[1]', 'top' );
			add_rewrite_rule( '^' . $legacy . '/?$', 'index.php?post_type=' . $post_type, 'top' );
		}
	}

	/**
	 * Rebuilds rewrite rules once after the slugs changed.
	 */
	public function maybe_flush_rewrite_rules() {
		if ( get_option( self::REVISION_OPTION ) === self::REWRITE_REVISION ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::REVISION_OPTION, self::REWRITE_REVISION, false );
	}

	/**
	 * Sends visitors of an old address to the current one.
	 */
	public function redirect_legacy_requests() {
		if ( is_admin() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = ltrim( substr( $path, strlen( $home ) ), '/' );
		if ( '' === $path ) {
			return;
		}

		$first = strtok( $path, '/' );
		foreach ( $this->get_post_types() as $post_type ) {
			if ( self::get_legacy_slug( $post_type ) !== $first ) {
				continue;
			}

			$target = '';
			if ( is_singular( $post_type ) ) {
				$target = get_permalink( get_queried_object_id() );
			} elseif ( is_post_type_archive( $post_type ) ) {
				$target = get_post_type_archive_link( $post_type );
			}

			if ( $target ) {
				wp_safe_redirect( $target, 301 );
				exit;
			}
			return;
		}
	}
}
