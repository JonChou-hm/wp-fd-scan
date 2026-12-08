<?php
/**
 * Checks links to the site's own address inside WordPress, without an HTTP request.
 *
 * @package Linkastra\BrokenLinkScanner
 */

namespace Linkastra\BrokenLinkScanner\Http;

use Linkastra\BrokenLinkScanner\Support\Ascii;
use Linkastra\BrokenLinkScanner\Support\UrlParts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves an own-site URL the way WordPress routes a request, but read-only:
 *
 * - existing files under the site, wp-content or uploads;
 * - the rewrite rules WordPress itself matches (url_to_postid() logic, incl. verbose page rules);
 * - the resulting query: posts/pages/attachments/custom post types (by ID, slug or page path),
 *   categories, tags and custom taxonomy terms, authors, post type archives, search and feeds.
 *
 * Published, viewable content is OK. Content that exists but is not published (draft, pending,
 * private, scheduled, trash) or does not exist is broken, as visitors get a 404. A post's old slug
 * is a redirect to its current address, as wp_old_slug_redirect() does. Anything this cannot judge
 * (plugin endpoints, REST routes, date archives, unknown query variables) returns null so the caller
 * falls back to an HTTP check. Nothing is rendered and no main query runs, so other plugins' code
 * (pre_get_posts, template_redirect, ...) is never executed (ADR-004, ADR-036).
 */
final class InternalResolver {

	// Fits checked_method varchar(4) (HEAD, GET).
	const METHOD = 'WP';

	/**
	 * Query variables this resolver understands. Any other non-empty variable makes the URL inconclusive.
	 */
	const KNOWN_VARS = array( 'p', 'page_id', 'attachment_id', 'name', 'pagename', 'attachment', 'post_type', 'category_name', 'cat', 'tag', 'tag_id', 'author_name', 'author', 'feed', 's', 'paged', 'page', 'cpage', 'embed', 'withcomments', 'withoutcomments', 'taxonomy', 'term', 'sitemap', 'sitemap-subtype', 'sitemap-stylesheet', 'preview', 'tb' );

	/**
	 * Query variables whose presence alone needs more than a lookup (date archives).
	 */
	const DATE_VARS = array( 'year', 'monthnum', 'day', 'hour', 'minute', 'second', 'm', 'w' );

	/**
	 * Own origins (host => ports); null until first needed.
	 *
	 * @var array<string, int[]>|null
	 */
	private $origins;

	/**
	 * Constructor.
	 *
	 * @param array<string, int[]>|null $origins Own origins; null = UrlSafetyGuard::site_origins().
	 */
	public function __construct( $origins = null ) {
		$this->origins = $origins;
	}

	/**
	 * Whether the URL points to this site (Site Address / WordPress Address host and port).
	 *
	 * @param string $url Normalised URL.
	 * @return bool
	 */
	public function is_own( $url ) {
		$p = $this->parts( $url );

		if ( null === $p ) {
			return false;
		}

		if ( null === $this->origins ) {
			$this->origins = UrlSafetyGuard::site_origins();
		}

		return isset( $this->origins[ $p['host'] ] ) && in_array( $p['port'], array_map( 'intval', $this->origins[ $p['host'] ] ), true );
	}

	/**
	 * Check an own-site URL.
	 *
	 * @param string $url Normalised own-site URL.
	 * @return CheckResult|null Null = cannot judge here; check over HTTP.
	 */
	public function check( $url ) {
		$p = $this->parts( $url );

		if ( null === $p || ! $this->is_own( $url ) ) {
			return null;
		}

		$path = rawurldecode( $p['path'] );

		if ( false !== strpos( $path, "\0" ) || preg_match( '#(^|/)\.\.(/|$)#', $path ) ) {
			return null;
			// Never resolve traversal-looking paths.
		}

		$file = $this->file_result( $path );

		if ( null !== $file ) {
			return $file;
		}

		$home = $this->path_of( home_url( '/' ) );

		if ( 0 !== strpos( $path, $home ) ) {
			return null;
			// Outside the WordPress front end (another application on the same host).
		}

		$site_path = $this->path_of( site_url( '/' ) );
		$core      = 0 === strpos( $path, $site_path ) ? (string) substr( $path, strlen( $site_path ) ) : '';

		if ( 'wp-admin' === rtrim( $core, '/' ) || 0 === strpos( $core, 'wp-admin/' ) ) {
			return self::ok();
			// The admin exists; visitors are sent to the login page.
		}

		if ( 'wp-json' === rtrim( $core, '/' ) ) {
			return self::ok();
		}

		if ( 0 === strpos( $core, 'wp-json/' ) ) {
			return null;
			// REST routes are registered at runtime.
		}

		$request = trim( (string) substr( $path, strlen( $home ) ), '/' );

		if ( 0 === strpos( $request, 'index.php' ) ) {
			$request = trim( (string) substr( $request, 9 ), '/' );
			// PATHINFO permalinks.
		}

		$get = array();
		if ( '' !== $p['query'] ) {
			parse_str( $p['query'], $get );
		}

		$vars = array();
		foreach ( array_merge( self::KNOWN_VARS, self::DATE_VARS, $this->post_type_vars(), $this->taxonomy_vars() ) as $key ) {
			if ( isset( $get[ $key ] ) && is_scalar( $get[ $key ] ) && '' !== (string) $get[ $key ] ) {
				$vars[ $key ] = (string) $get[ $key ];
			}
		}

		if ( '' === $request ) {
			return array() === $vars ? self::ok() : $this->evaluate( $vars );
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return null;
			// Plain permalinks: a pretty path is not routed by WordPress; let HTTP decide.
		}

		$matched = $this->match_rules( $request );

		if ( null === $matched ) {
			return self::broken( 'internal_missing' );
			// No rewrite rule matches: WordPress answers 404.
		}

		return $this->evaluate( array_merge( $matched, $vars ) );
	}

	/**
	 * Match the request against WordPress's rewrite rules (as url_to_postid() and WP::parse_request() do).
	 *
	 * @param string $request Path relative to the home path, no slashes at the ends.
	 * @return array<string, string>|null Query variables, or null when no rule matches.
	 */
	private function match_rules( $request ) {
		global $wp_rewrite;

		if ( ! $wp_rewrite instanceof \WP_Rewrite ) {
			return null;
		}

		$rules = $wp_rewrite->wp_rewrite_rules();

		if ( ! is_array( $rules ) || array() === $rules ) {
			return null;
		}

		$candidates = array_unique( array( $request, rawurldecode( $request ) ) );

		foreach ( $rules as $match => $query ) {
			foreach ( $candidates as $candidate ) {
				if ( ! preg_match( '#^' . $match . '#', $candidate, $matches ) ) {
					continue;
				}

				// Verbose page rules: a pagename rule only applies if that page exists (WP::parse_request()).
				if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[([0-9]+)\]/', $query, $vm ) ) {
					$page = get_page_by_path( isset( $matches[ (int) $vm[1] ] ) ? $matches[ (int) $vm[1] ] : '' );

					if ( ! $page ) {
						continue 2;
					}
				}

				$query = (string) preg_replace( '!^.+\?!', '', $query );
				$query = \WP_MatchesMapRegex::apply( $query, $matches );
				$vars  = array();
				parse_str( (string) $query, $vars );

				$out = array();
				foreach ( $vars as $key => $value ) {
					if ( is_scalar( $value ) && '' !== (string) $value ) {
						$out[ (string) $key ] = (string) $value;
					}
				}

				return $out;
			}//end foreach
		}//end foreach

		return null;
	}

	/**
	 * Decide from the query variables.
	 *
	 * @param array<string, string> $vars Query variables.
	 * @return CheckResult|null
	 */
	private function evaluate( array $vars ) {
		$post_type_vars = $this->post_type_vars();
		$taxonomy_vars  = $this->taxonomy_vars();
		$known          = array_merge( self::KNOWN_VARS, self::DATE_VARS, array_keys( $post_type_vars ), array_keys( $taxonomy_vars ) );

		foreach ( array_keys( $vars ) as $key ) {
			if ( ! in_array( $key, $known, true ) ) {
				return null;
				// A plugin's own endpoint or variable: cannot judge.
			}
		}

		// Single content by ID.
		foreach ( array( 'p', 'page_id', 'attachment_id' ) as $key ) {
			if ( isset( $vars[ $key ] ) ) {
				return Ascii::is_digits( $vars[ $key ] ) ? $this->post_result( get_post( (int) $vars[ $key ] ) ) : self::broken( 'internal_missing' );
			}
		}

		// Single content by slug or path.
		foreach ( $post_type_vars as $var => $type ) {
			if ( isset( $vars[ $var ] ) ) {
				return $this->by_slug( $vars[ $var ], array( $type ) );
			}
		}

		if ( isset( $vars['pagename'] ) ) {
			$page = get_page_by_path( $vars['pagename'] );
			return $page ? $this->post_result( $page ) : self::broken( 'internal_missing' );
		}

		if ( isset( $vars['attachment'] ) ) {
			return $this->by_slug( $vars['attachment'], array( 'attachment' ) );
		}

		if ( isset( $vars['name'] ) ) {
			$types = isset( $vars['post_type'] ) ? array( $vars['post_type'] ) : array( 'post' );
			return $this->by_slug( $vars['name'], $types );
		}

		// Archives.
		if ( isset( $vars['category_name'] ) ) {
			$slugs = explode( '/', trim( $vars['category_name'], '/' ) );
			return $this->term_result( get_term_by( 'slug', (string) end( $slugs ), 'category' ) );
		}

		if ( isset( $vars['cat'] ) ) {
			return Ascii::is_digits( $vars['cat'] ) ? $this->term_result( get_term( (int) $vars['cat'], 'category' ) ) : null;
		}

		if ( isset( $vars['tag'] ) ) {
			return $this->term_result( get_term_by( 'slug', $vars['tag'], 'post_tag' ) );
		}

		if ( isset( $vars['tag_id'] ) ) {
			return Ascii::is_digits( $vars['tag_id'] ) ? $this->term_result( get_term( (int) $vars['tag_id'], 'post_tag' ) ) : null;
		}

		foreach ( $taxonomy_vars as $var => $taxonomy ) {
			if ( isset( $vars[ $var ] ) ) {
				$slugs = explode( '/', trim( $vars[ $var ], '/' ) );
				return $this->term_result( get_term_by( 'slug', (string) end( $slugs ), $taxonomy ) );
			}
		}

		if ( isset( $vars['taxonomy'], $vars['term'] ) ) {
			return taxonomy_exists( $vars['taxonomy'] ) ? $this->term_result( get_term_by( 'slug', $vars['term'], $vars['taxonomy'] ) ) : self::broken( 'internal_missing' );
		}

		if ( isset( $vars['author_name'] ) ) {
			return get_user_by( 'slug', $vars['author_name'] ) ? self::ok() : self::broken( 'internal_missing' );
		}

		if ( isset( $vars['author'] ) ) {
			return Ascii::is_digits( $vars['author'] ) && get_userdata( (int) $vars['author'] ) ? self::ok() : self::broken( 'internal_missing' );
		}

		if ( isset( $vars['post_type'] ) ) {
			$type = get_post_type_object( $vars['post_type'] );
			return $type && $type->has_archive ? self::ok() : self::broken( 'internal_missing' );
		}

		foreach ( self::DATE_VARS as $key ) {
			if ( isset( $vars[ $key ] ) ) {
				return null;
				// A date archive is a 404 when it has no posts; leave it to HTTP.
			}
		}

		if ( isset( $vars['s'] ) || isset( $vars['feed'] ) || isset( $vars['sitemap'] ) || isset( $vars['sitemap-stylesheet'] ) ) {
			return self::ok();
		}

		return null;
	}

	/**
	 * Find content by slug among post types; fall back to WordPress's old-slug redirect.
	 *
	 * @param string   $slug  Slug as it appears in the URL.
	 * @param string[] $types Post types.
	 * @return CheckResult
	 */
	private function by_slug( $slug, array $types ) {
		global $wpdb;

		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
		$slug  = trim( $slug, '/' );

		if ( array() === $types || '' === $slug ) {
			return self::broken( 'internal_missing' );
		}

		// Hierarchical types use a path (parent/child).
		$type_obj = get_post_type_object( $types[0] );
		if ( $type_obj && $type_obj->hierarchical && false !== strpos( $slug, '/' ) ) {
			$post = get_page_by_path( $slug, OBJECT, $types );
			return $post ? $this->post_result( $post ) : self::broken( 'internal_missing' );
		}

		$slug = (string) substr( $slug, (int) strrpos( '/' . $slug, '/' ) );
		// post_name stores lowercase percent-encoding.
		$name = Ascii::lower( rawurlencode( rawurldecode( $slug ) ) );
		$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $in is one placeholder per type; one indexed lookup (type_status_date / post_name).
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name IN ( %s, %s ) AND post_type IN ( {$in} ) ORDER BY post_status = 'publish' DESC, ID DESC LIMIT 1", array_merge( array( $name, $slug ), $types ) ) );

		if ( $id ) {
			return $this->post_result( get_post( (int) $id ) );
		}

		// wp_old_slug_redirect(): a renamed post's old slug redirects to its current address.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Same lookup core performs.
		$old = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_old_slug' AND meta_value IN ( %s, %s ) ORDER BY post_id DESC LIMIT 1", $name, $slug ) );

		if ( $old ) {
			$post = get_post( (int) $old );

			if ( $post && 'publish' === $post->post_status && in_array( $post->post_type, $types, true ) ) {
				$result            = new CheckResult( CheckResult::REDIRECT_OK, 301 );
				$result->final_url = (string) get_permalink( $post );
				$result->method    = self::METHOD;
				return $result;
			}
		}

		return self::broken( 'internal_missing' );
	}

	/**
	 * Result for a post object.
	 *
	 * @param \WP_Post|null|array $post Post.
	 * @return CheckResult
	 */
	private function post_result( $post ) {
		if ( ! $post instanceof \WP_Post ) {
			return self::broken( 'internal_missing' );
		}

		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return self::broken( 'internal_missing' );
		}

		$status = $post->post_status;

		if ( 'attachment' === $post->post_type && 'inherit' === $status ) {
			$parent = $post->post_parent ? get_post( (int) $post->post_parent ) : null;
			$status = $parent ? $parent->post_status : 'publish';
		}

		if ( 'publish' === $status ) {
			return self::ok();
		}

		return self::broken( 'internal_unpublished' );
		// Draft, pending, private, scheduled or trash: visitors get a 404.
	}

	/**
	 * Result for a term lookup.
	 *
	 * @param mixed $term Term or false/WP_Error/null.
	 * @return CheckResult
	 */
	private function term_result( $term ) {
		return $term instanceof \WP_Term ? self::ok() : self::broken( 'internal_missing' );
	}

	/**
	 * Existing (or definitely missing) static files under the site.
	 *
	 * @param string $path Decoded URL path.
	 * @return CheckResult|null
	 */
	private function file_result( $path ) {
		$roots = array();

		if ( function_exists( 'content_url' ) && defined( 'WP_CONTENT_DIR' ) ) {
			$roots[ $this->path_of( content_url( '/' ) ) ] = array( WP_CONTENT_DIR, true );
		}

		$roots[ $this->path_of( site_url( '/' ) ) ] = array( ABSPATH, false );

		// Longest URL prefix first.
		uksort(
			$roots,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		foreach ( $roots as $prefix => $root ) {
			if ( 0 !== strpos( $path, $prefix ) ) {
				continue;
			}

			$relative = (string) substr( $path, strlen( $prefix ) );

			if ( '' === $relative || '/' === substr( $relative, -1 ) ) {
				return null;
			}

			$dir  = realpath( $root[0] );
			$real = realpath( rtrim( $root[0], '/' ) . '/' . $relative );

			if ( false !== $dir && false !== $real && 0 === strpos( $real, $dir . DIRECTORY_SEPARATOR ) && is_file( $real ) ) {
				return self::ok();
			}

			// A missing file inside wp-content (uploads, themes, plugins) is a 404.
			if ( $root[1] && preg_match( '/\.[A-Za-z0-9]{1,8}$/', $relative ) ) {
				return self::broken( 'internal_file_missing' );
			}

			return null;
		}//end foreach

		return null;
	}

	/**
	 * Registered public post types' query variables (var => post type).
	 *
	 * @return array<string, string>
	 */
	private function post_type_vars() {
		$out = array();
		foreach ( get_post_types( array( 'publicly_queryable' => true ), 'objects' ) as $type ) {
			if ( ! empty( $type->query_var ) && ! in_array( $type->query_var, self::KNOWN_VARS, true ) ) {
				$out[ (string) $type->query_var ] = (string) $type->name;
			}
		}
		return $out;
	}

	/**
	 * Registered public taxonomies' query variables (var => taxonomy), core ones excluded.
	 *
	 * @return array<string, string>
	 */
	private function taxonomy_vars() {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			if ( ! empty( $tax->query_var ) && ! in_array( $tax->query_var, self::KNOWN_VARS, true ) && ! in_array( $tax->name, array( 'category', 'post_tag' ), true ) ) {
				$out[ (string) $tax->query_var ] = (string) $tax->name;
			}
		}
		return $out;
	}

	/**
	 * Host, port, path and query of a URL.
	 *
	 * @param string $url URL.
	 * @return array{host:string, port:int, path:string, query:string}|null
	 */
	private function parts( $url ) {
		$p = UrlParts::parse( (string) $url );

		if ( ! is_array( $p ) || empty( $p['host'] ) || empty( $p['scheme'] ) ) {
			return null;
		}

		$scheme = Ascii::lower( $p['scheme'] );

		return array(
			'host'  => rtrim( Ascii::lower( $p['host'] ), '.' ),
			'port'  => isset( $p['port'] ) ? (int) $p['port'] : ( 'https' === $scheme ? 443 : 80 ),
			'path'  => isset( $p['path'] ) && '' !== $p['path'] ? $p['path'] : '/',
			'query' => isset( $p['query'] ) ? (string) $p['query'] : '',
		);
	}

	/**
	 * Path of a URL, always ending with a slash.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function path_of( $url ) {
		$p    = UrlParts::parse( (string) $url );
		$path = is_array( $p ) && isset( $p['path'] ) && '' !== $p['path'] ? $p['path'] : '/';

		return rtrim( $path, '/' ) . '/';
	}

	/**
	 * OK result checked inside WordPress.
	 *
	 * @return CheckResult
	 */
	private static function ok() {
		$r         = new CheckResult( CheckResult::OK, 200 );
		$r->method = self::METHOD;
		return $r;
	}

	/**
	 * Broken result checked inside WordPress.
	 *
	 * @param string $reason internal_missing|internal_unpublished|internal_file_missing.
	 * @return CheckResult
	 */
	private static function broken( $reason ) {
		$r         = new CheckResult( CheckResult::BROKEN, 404, $reason );
		$r->method = self::METHOD;
		return $r;
	}
}
