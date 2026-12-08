<?php
/**
 * Category links without the /category/ base, as Rank Math, Yoast and SEOPress offered.
 *
 * Sites that used that setting have /news/ style links indexed. Without it, switching plugins
 * would turn every category link back into /category/news/ and the indexed links into 404s.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Permalinks.
 */
class AriSEO_Permalinks {

	/**
	 * Query var used to send old /category/… links to the new address.
	 */
	const REDIRECT_VAR = 'ariseo_category_redirect';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! self::strip_category_base() ) {
			return;
		}
		add_filter( 'category_rewrite_rules', array( __CLASS__, 'category_rules' ) );
		add_filter( 'term_link', array( __CLASS__, 'term_link' ), 10, 3 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'request', array( __CLASS__, 'request' ) );
		foreach ( array( 'created_category', 'edited_category', 'delete_category' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'schedule_flush' ) );
		}
	}

	/**
	 * Whether the setting is on and the site uses pretty permalinks.
	 *
	 * @return bool
	 */
	public static function strip_category_base() {
		return (bool) AriSEO_Options::get( 'strip_category_base' ) && '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * New categories need their own rewrite rules.
	 */
	public static function schedule_flush() {
		update_option( 'ariseo_flush_rules', 1, false );
	}

	/**
	 * The base that is removed, such as "category" or a custom base from Settings > Permalinks.
	 *
	 * @return string Without slashes.
	 */
	public static function base() {
		$base = trim( (string) get_option( 'category_base' ), '/' );
		if ( '' === $base ) {
			global $wp_rewrite;
			$base = $wp_rewrite ? trim( str_replace( '%category%', '', (string) $wp_rewrite->get_category_permastruct() ), '/' ) : 'category';
		}
		return '' !== $base ? $base : 'category';
	}

	/**
	 * Prefix the main site of a subfolder network puts before archive links.
	 *
	 * @return string
	 */
	private static function blog_prefix() {
		return is_multisite() && ! is_subdomain_install() && is_main_site() && 0 === strpos( (string) get_option( 'permalink_structure' ), '/blog/' ) ? 'blog/' : '';
	}

	/**
	 * Category link without the base.
	 *
	 * @param string $link     Link.
	 * @param object $term     Term.
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	public static function term_link( $link, $term, $taxonomy ) {
		if ( 'category' !== $taxonomy ) {
			return $link;
		}
		$base = self::base() . '/';
		$home = trailingslashit( home_url() );
		if ( 0 !== strpos( $link, $home ) ) {
			return $link;
		}
		$path = substr( $link, strlen( $home ) );
		$pre  = self::blog_prefix();
		if ( '' !== $pre && 0 === strpos( $path, $pre ) ) {
			$path = substr( $path, strlen( $pre ) );
		}
		if ( 0 !== strpos( $path, $base ) ) {
			return $link;
		}
		return $home . $pre . substr( $path, strlen( $base ) );
	}

	/**
	 * Rewrite rules for every category at its address without the base, plus a rule that sends
	 * the old address on.
	 *
	 * @return array
	 */
	public static function category_rules() {
		global $wp_rewrite;
		$rules  = array();
		$prefix = self::blog_prefix();
		$paging = $wp_rewrite ? $wp_rewrite->pagination_base : 'page';
		foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) {
			$path = self::path( $cat );
			foreach ( array_unique( array( $path, self::upper_encoding( $path ) ) ) as $p ) {
				$q                                            = preg_quote( $p, '#' );
				$rules[ $prefix . '(' . $q . ')/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
				$rules[ $prefix . '(' . $q . ')/' . $paging . '/?([0-9]{1,})/?$' ]       = 'index.php?category_name=$matches[1]&paged=$matches[2]';
				$rules[ $prefix . '(' . $q . ')/?$' ]                                     = 'index.php?category_name=$matches[1]';
			}
		}
		$rules[ $prefix . preg_quote( self::base(), '#' ) . '/(.+)$' ] = 'index.php?' . self::REDIRECT_VAR . '=$matches[1]';
		return $rules;
	}

	/**
	 * Category path with parents, such as news/local.
	 *
	 * @param WP_Term $cat Category.
	 * @return string
	 */
	public static function path( $cat ) {
		$parents = '';
		if ( (int) $cat->parent > 0 && (int) $cat->parent !== (int) $cat->term_id ) {
			$chain   = get_category_parents( (int) $cat->parent, false, '/', true );
			$parents = is_wp_error( $chain ) ? '' : $chain;
		}
		return $parents . $cat->slug;
	}

	/**
	 * Percent-encoded slugs also match in upper case (%c3%a6 and %C3%A6).
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function upper_encoding( $path ) {
		return preg_replace_callback(
			'/%[0-9a-f]{2}/i',
			function ( $m ) {
				return strtoupper( $m[0] );
			},
			$path
		);
	}

	/**
	 * Register the redirect query var.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::REDIRECT_VAR;
		return $vars;
	}

	/**
	 * Where an old /category/… address should go, or null.
	 *
	 * @param array $query_vars Parsed request.
	 * @return string|null
	 */
	public static function redirect_target( $query_vars ) {
		if ( empty( $query_vars[ self::REDIRECT_VAR ] ) ) {
			return null;
		}
		$rest = trim( (string) $query_vars[ self::REDIRECT_VAR ], '/' );
		// Paged and feed addresses keep their tail; the category is what comes before it.
		return trailingslashit( home_url() ) . self::blog_prefix() . user_trailingslashit( $rest, 'category' );
	}

	/**
	 * Send /category/news/ to /news/ with a 301.
	 *
	 * @param array $query_vars Parsed request.
	 * @return array
	 */
	public static function request( $query_vars ) {
		$target = self::redirect_target( $query_vars );
		if ( null !== $target && wp_safe_redirect( $target, 301, 'AriSEO' ) ) {
			exit;
		}
		// A refused redirect falls through to WordPress, which shows its 404 page rather than a blank one.
		unset( $query_vars[ self::REDIRECT_VAR ] );
		return $query_vars;
	}
}
