<?php
/**
 * Junk query URLs and internal-search spam.
 *
 * Junk URLs: WordPress answers addresses like /?p=abc or /?year=x with the home page or blog,
 * creating copies of real pages at made-up addresses. They are marked noindex, nofollow, with
 * no canonical and no schema. The idea follows The SEO Framework's query protection; the checks
 * that would also flag multilingual (Polylang) home pages are left out.
 *
 * Search spam: links to /?s=buy-something-example.xyz get spam text into titles. Searches that
 * contain a web address or domain, or are very long, answer 404 instead.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Protection.
 */
class AriSEO_Protect {

	/**
	 * Query vars that must be a number when present (WordPress itself handles `page`).
	 */
	const NUMERIC = array( 'page_id', 'attachment_id', 'year', 'monthnum', 'day', 'w', 'm', 'p', 'paged', 'hour', 'minute', 'second', 'subpost_id' );

	/**
	 * Query vars that must be one positive whole number with pretty permalinks.
	 */
	const SINGLE_ID = array( 'cat', 'author' );

	/**
	 * Maximum characters in a real search.
	 */
	const SEARCH_MAX = 100;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'ariseo_context', array( __CLASS__, 'context' ), 20 );
		add_filter( 'ariseo_schema_graph', array( __CLASS__, 'schema' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'search_spam' ), 0 );
	}

	/**
	 * Whether this request is a made-up variant of a real page.
	 *
	 * @param WP_Query|null $query Main query (default: the global one).
	 * @return bool
	 */
	public static function exploited( $query = null ) {
		if ( ! AriSEO_Options::get( 'query_protection' ) ) {
			return false;
		}
		$query = $query instanceof WP_Query ? $query : ( isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null );
		if ( ! $query instanceof WP_Query || empty( $query->query ) || ! is_array( $query->query ) ) {
			return false;
		}
		// A request that found a real post, page or term is fine whatever else it carries.
		if ( $query->get_queried_object_id() ) {
			return false;
		}
		$vars = $query->query;
		foreach ( self::NUMERIC as $var ) {
			if ( isset( $vars[ $var ] ) && ( ! is_scalar( $vars[ $var ] ) || '0' === (string) $vars[ $var ] || ! is_numeric( $vars[ $var ] ) ) ) {
				return true;
			}
		}
		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			foreach ( self::SINGLE_ID as $var ) {
				if ( isset( $vars[ $var ] ) && ( ! is_scalar( $vars[ $var ] ) || ! preg_match( '/^[1-9]\d*$/', (string) $vars[ $var ] ) ) ) {
					return true;
				}
			}
		}
		// `sentence` only means something with a search.
		if ( isset( $vars['sentence'] ) && ! isset( $vars['s'] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Junk URLs: noindex, nofollow, no canonical.
	 *
	 * @param array $ctx Context.
	 * @return array
	 */
	public static function context( $ctx ) {
		if ( is_array( $ctx ) && ! is_admin() && self::exploited() ) {
			$ctx['noindex']   = true;
			$ctx['nofollow']  = true;
			$ctx['canonical'] = '';
		}
		return $ctx;
	}

	/**
	 * Junk URLs: no schema, so nothing describes a page that does not exist.
	 *
	 * @param array $graph Nodes.
	 * @return array
	 */
	public static function schema( $graph ) {
		return ! is_admin() && self::exploited() ? array() : $graph;
	}

	/**
	 * Whether a search looks like spam: it holds a web address or domain, or is very long.
	 *
	 * @param string $search Search text.
	 * @return bool
	 */
	public static function is_spam_search( $search ) {
		$search = trim( (string) $search );
		$spam   = false;
		if ( '' !== $search ) {
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $search ) : strlen( $search );
			$spam   = $length > self::SEARCH_MAX
				|| (bool) preg_match( '#(?:https?:|//|\bwww\.|\b(?:t|wa)\.me/)#i', $search )
				// A word, a dot and a top-level domain spammers use: example.com, shop-now.xyz.
				// .net, .io, .co, .me, .pro and .app are left out: asp.net and socket.io are real searches.
				|| (bool) preg_match( '/(?:^|[^\p{L}\p{N}.])[\p{L}\p{N}][\p{L}\p{N}-]*\.(?:com|org|info|biz|xyz|top|ru|cn|cc|online|site|shop|store|click|link|live|vip|club|win|bet|casino|icu|buzz|monster|sbs|cfd)(?:$|[^\p{L}\p{N}])/iu', $search );
		}
		/**
		 * Filter whether a search is treated as spam (answered with a 404).
		 *
		 * @param bool   $spam   Spam.
		 * @param string $search Search text.
		 */
		return (bool) apply_filters( 'ariseo_search_is_spam', $spam, $search );
	}

	/**
	 * Answer spam searches with a 404, before any template is chosen.
	 */
	public static function search_spam() {
		global $wp_query;
		if ( ! AriSEO_Options::get( 'search_spam' ) || ! $wp_query instanceof WP_Query || ! $wp_query->is_main_query() || ! $wp_query->is_search() || is_admin() ) {
			return;
		}
		if ( self::is_spam_search( get_search_query( false ) ) ) {
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}
}
