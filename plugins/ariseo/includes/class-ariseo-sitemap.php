<?php
/**
 * XML sitemaps: /sitemap_index.xml and one sitemap per post type, taxonomy and authors.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sitemaps.
 */
class AriSEO_Sitemap {

	const VERSION_OPTION = 'ariseo_sitemap_version';

	/**
	 * Most links on one sitemap page. Each page is built in one request with its images.
	 */
	const MAX_PER_PAGE = 2000;

	/**
	 * Set when any sitemap query fails while a sitemap is built.
	 *
	 * @var bool
	 */
	private static $db_failed = false;

	/**
	 * Record a failed query. Called right after each query, because the next
	 * successful query clears $wpdb->last_error.
	 */
	private static function check_db() {
		global $wpdb;
		if ( '' !== $wpdb->last_error ) {
			self::$db_failed = true;
		}
	}

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite_rules' ), 5 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_trailing_slash' ), 10, 2 );

		// Content changes make cached sitemaps stale.
		add_action( 'transition_post_status', array( __CLASS__, 'bump_post' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'bump_deleted' ), 10, 2 );
		add_action( 'edited_term', array( __CLASS__, 'bump' ) );
		add_action( 'created_term', array( __CLASS__, 'bump' ) );
		add_action( 'delete_term', array( __CLASS__, 'bump' ) );
		add_action( 'update_option_' . AriSEO_Options::OPTION, array( __CLASS__, 'bump' ) );

		// Checked when WordPress asks, so a theme's ariseo_output_enabled filter is respected.
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'core_sitemaps_enabled' ), 20 );
	}

	/**
	 * Turn the WordPress core sitemaps off while AriSEO's are on.
	 *
	 * @param bool $enabled Enabled.
	 * @return bool
	 */
	public static function core_sitemaps_enabled( $enabled ) {
		return self::enabled() ? false : $enabled;
	}

	/**
	 * Whether AriSEO sitemaps are on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) AriSEO_Options::get( 'sitemap_enabled' ) && AriSEO_Compat::output_enabled();
	}

	/**
	 * Rewrite rules.
	 */
	public static function rewrite_rules() {
		// No rules while AriSEO is paused or the sitemap is off: another SEO plugin, or WordPress
		// core, then answers these addresses instead of a 404 from AriSEO.
		if ( ! self::enabled() ) {
			return;
		}
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?ariseo_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?ariseo_sitemap=redirect', 'top' );
		add_rewrite_rule( '^wp-sitemap\.xml$', 'index.php?ariseo_sitemap=redirect', 'top' );
		// SEOPress used /sitemaps.xml.
		add_rewrite_rule( '^sitemaps\.xml$', 'index.php?ariseo_sitemap=redirect', 'top' );
		add_rewrite_rule( '^ariseo-sitemap\.xsl$', 'index.php?ariseo_sitemap=xsl', 'top' );
		add_rewrite_rule( '^([a-z0-9_\-]+)-sitemap([0-9]*)\.xml$', 'index.php?ariseo_sitemap=$matches[1]&ariseo_sitemap_page=$matches[2]', 'top' );
	}

	/**
	 * Public query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'ariseo_sitemap';
		$vars[] = 'ariseo_sitemap_page';
		return $vars;
	}

	/**
	 * Stop WordPress adding a trailing slash to sitemap URLs.
	 *
	 * @param string $redirect  Redirect URL.
	 * @param string $requested Requested URL.
	 * @return string|false
	 */
	public static function no_trailing_slash( $redirect, $requested ) {
		if ( get_query_var( 'ariseo_sitemap' ) ) {
			return false;
		}
		return $redirect;
	}

	/**
	 * Mark sitemaps stale when published content in a sitemap post type changes.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function bump_post( $new, $old, $post ) {
		if ( ! $post instanceof WP_Post || ( 'publish' !== $new && 'publish' !== $old && 'inherit' !== $new ) ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}
		self::bump();
	}

	/**
	 * Mark sitemaps stale when a sitemap post is deleted.
	 *
	 * @param int          $id   Post ID.
	 * @param WP_Post|null $post Post.
	 */
	public static function bump_deleted( $id, $post = null ) {
		if ( $post instanceof WP_Post && in_array( $post->post_type, self::post_types(), true ) ) {
			self::bump();
		}
	}

	/**
	 * Mark cached sitemaps as stale.
	 *
	 * @param int          $id   Object ID.
	 * @param WP_Post|null $post Post on save_post.
	 */
	public static function bump( $id = 0, $post = null ) {
		if ( $post instanceof WP_Post && ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || 'auto-draft' === $post->post_status ) ) {
			return;
		}
		update_option( self::VERSION_OPTION, (string) microtime( true ), false );
	}

	/**
	 * URL of a sitemap.
	 *
	 * @param string $name Name (index, post, category…).
	 * @param int    $page Page.
	 * @return string
	 */
	public static function url( $name = 'index', $page = 1 ) {
		global $wp_rewrite;
		$pretty = $wp_rewrite && $wp_rewrite->using_permalinks();
		if ( 'index' === $name ) {
			return $pretty ? home_url( '/sitemap_index.xml' ) : add_query_arg( 'ariseo_sitemap', 'index', home_url( '/' ) );
		}
		if ( $pretty ) {
			return home_url( '/' . $name . '-sitemap' . ( $page > 1 ? $page : '' ) . '.xml' );
		}
		$args = array( 'ariseo_sitemap' => $name );
		if ( $page > 1 ) {
			$args['ariseo_sitemap_page'] = $page;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Serve a sitemap request.
	 *
	 * @param WP $wp Request.
	 */
	public static function serve( $wp ) {
		if ( empty( $wp->query_vars['ariseo_sitemap'] ) ) {
			// Old links to the WordPress core sitemaps (/wp-sitemap*.xml) go to AriSEO's index.
			if ( ! empty( $wp->query_vars['sitemap'] ) && self::enabled() ) {
				wp_safe_redirect( self::url( 'index' ), 301, 'AriSEO' );
				exit;
			}
			return;
		}
		$name = sanitize_key( $wp->query_vars['ariseo_sitemap'] );
		$raw  = isset( $wp->query_vars['ariseo_sitemap_page'] ) ? (string) $wp->query_vars['ariseo_sitemap_page'] : '';
		$page = '' === $raw ? 1 : (int) $raw;
		if ( '' !== $raw && $page < 2 ) {
			// Page 1 has no number in its URL; "-sitemap0.xml" and "-sitemap1.xml" are not real pages.
			$wp->query_vars = array( 'error' => '404' );
			return;
		}

		if ( ! self::enabled() ) {
			// Hand /wp-sitemap.xml back to core and give 404 for the rest.
			if ( 'redirect' === $name && isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 'wp-sitemap' ) ) {
				$wp->query_vars = array( 'sitemap' => 'index' );
				return;
			}
			$wp->query_vars = array( 'error' => '404' );
			return;
		}

		if ( 'redirect' === $name ) {
			wp_safe_redirect( self::url( 'index' ), 301, 'AriSEO' );
			exit;
		}

		if ( 'xsl' === $name ) {
			self::headers( 'text/xsl' );
			echo self::stylesheet(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static XSL with escaped strings.
			exit;
		}

		// Buffer anything printed while building (debug notices, database error output),
		// so it cannot corrupt the XML or stop the status header from being sent.
		ob_start();
		$xml = self::get( $name, $page );
		ob_end_clean();
		if ( false === $xml ) {
			if ( ! headers_sent() ) {
				status_header( 503 );
				header( 'Retry-After: 300' );
				header( 'Content-Type: text/plain; charset=UTF-8' );
			}
			echo 'Sitemap temporarily unavailable.';
			exit;
		}
		if ( null === $xml ) {
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		self::headers( 'application/xml' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built with escaped values.
		exit;
	}

	/**
	 * Send headers.
	 *
	 * @param string $type Content type.
	 */
	private static function headers( $type ) {
		if ( headers_sent() ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: ' . $type . '; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
	}

	/**
	 * Cached XML of one sitemap.
	 *
	 * @param string $name Name.
	 * @param int    $page Page.
	 * @return string|null|false Null for unknown sitemaps, false when the database failed.
	 */
	public static function get( $name, $page = 1 ) {
		$version = (string) get_option( self::VERSION_OPTION, '0' ) . '|' . ARISEO_VERSION;
		// One key per sitemap page; a new version overwrites the old copy instead of orphaning it.
		$key = 'ariseo_sm_' . md5( $name . '|' . $page . '|' . home_url() );
		/**
		 * Whether to cache sitemaps (12 hours, cleared when content changes).
		 *
		 * @param bool $cache Cache.
		 */
		$use_cache = apply_filters( 'ariseo_sitemap_cache', true );
		if ( $use_cache ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) && isset( $cached['v'], $cached['xml'] ) && $cached['v'] === $version ) {
				return $cached['xml'];
			}
		}
		self::$db_failed = false;
		$xml             = 'index' === $name ? self::build_index() : self::build( $name, $page );
		if ( self::$db_failed ) {
			// A database error must not be served, or cached, as a real (empty) sitemap.
			return false;
		}
		if ( null !== $xml && $use_cache ) {
			set_transient(
				$key,
				array(
					'v'   => $version,
					'xml' => $xml,
				),
				12 * HOUR_IN_SECONDS
			);
		}
		return $xml;
	}

	/**
	 * Entries per sitemap.
	 *
	 * @return int
	 */
	private static function per_page() {
		return min( self::MAX_PER_PAGE, max( 10, (int) AriSEO_Options::get( 'sitemap_per_page' ) ) );
	}

	/**
	 * Post types in the sitemap.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$out = array();
		foreach ( AriSEO_Options::post_types() as $name => $obj ) {
			if ( AriSEO_Options::get( 'pt_' . $name . '_sitemap' ) && ! AriSEO_Options::get( 'pt_' . $name . '_noindex' ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Taxonomies in the sitemap.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		$out = array();
		foreach ( AriSEO_Options::taxonomies() as $name => $obj ) {
			if ( AriSEO_Options::get( 'tax_' . $name . '_sitemap' ) && ! AriSEO_Options::get( 'tax_' . $name . '_noindex' ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Whether the author sitemap is on.
	 *
	 * @return bool
	 */
	private static function authors_enabled() {
		return AriSEO_Options::get( 'author_sitemap' ) && ! AriSEO_Options::get( 'author_noindex' ) && ! AriSEO_Options::get( 'author_disable' );
	}

	/**
	 * Excluded post IDs from settings.
	 *
	 * @return int[]
	 */
	private static function excluded_ids() {
		$ids = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) AriSEO_Options::get( 'sitemap_exclude_ids' ) ) ) );
		/**
		 * Filter post IDs left out of the sitemap.
		 *
		 * @param int[] $ids Post IDs.
		 */
		return array_map( 'absint', (array) apply_filters( 'ariseo_sitemap_exclude_ids', $ids ) );
	}

	/**
	 * SQL WHERE clause shared by the post sitemap queries.
	 *
	 * @param string $post_type Post type.
	 * @return string Prepared SQL (FROM … WHERE …).
	 */
	private static function post_sql( $post_type ) {
		global $wpdb;
		$status  = 'attachment' === $post_type ? 'inherit' : 'publish';
		$exclude = self::excluded_ids();
		$front   = self::front_page_id();
		if ( $front ) {
			// The front page is listed once, as the home URL, at the top of the page sitemap.
			$exclude[] = $front;
		}
		$not_in = $exclude ? ' AND p.ID NOT IN (' . implode( ',', array_map( 'absint', $exclude ) ) . ')' : '';
		return $wpdb->prepare(
			"FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m ON ( m.post_id = p.ID AND m.meta_key = '_ariseo_noindex' )
			WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = ''
			AND ( m.meta_value IS NULL OR m.meta_value <> '1' )",
			$post_type,
			$status
		) . $not_in;
	}

	/**
	 * Static front page ID when it should be listed, otherwise 0.
	 *
	 * @return int
	 */
	private static function front_page_id() {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return 0;
		}
		$id   = (int) get_option( 'page_on_front' );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || '1' === AriSEO_Meta::post( $id, 'noindex' ) ) {
			return 0;
		}
		return $id;
	}

	/**
	 * Whether the page sitemap starts with a home URL entry.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function has_home_row( $post_type ) {
		return 'page' === $post_type && ( 'posts' === get_option( 'show_on_front' ) || self::front_page_id() );
	}

	/**
	 * How many sitemap entries the home row becomes: one per language when the front page
	 * lists the latest posts (a static front page has its translations as ordinary pages).
	 *
	 * @param string $post_type Post type.
	 * @return int
	 */
	private static function home_entries( $post_type ) {
		if ( ! self::has_home_row( $post_type ) ) {
			return 0;
		}
		return self::front_page_id() ? 1 : max( 1, count( AriSEO_Multilingual::home_urls() ) );
	}

	/**
	 * Number of entries in a post type sitemap (including the home entry).
	 *
	 * @param string $post_type Post type.
	 * @return int
	 */
	private static function post_count( $post_type ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared in post_sql(); result cached with the sitemap.
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) ' . self::post_sql( $post_type ) );
		self::check_db();
		return $count + self::home_entries( $post_type );
	}

	/**
	 * Rows (ID, modified) for one sitemap page, oldest ID first. ID 0 is the home entry.
	 *
	 * @param string $post_type Post type.
	 * @param int    $page      Page.
	 * @return array[]
	 */
	private static function post_page_rows( $post_type, $page ) {
		global $wpdb;
		$per    = self::per_page();
		$start  = ( $page - 1 ) * $per;
		$home   = self::home_entries( $post_type );
		$rows   = array();
		$limit  = $per;
		$offset = $start;
		if ( $home ) {
			if ( 1 === $page ) {
				$front  = self::front_page_id();
				$rows[] = array(
					'ID'       => $front,
					'modified' => $front ? get_post_field( 'post_modified_gmt', $front ) : self::last_post_modified(),
				);
				$limit = max( 1, $limit - $home );
			} else {
				$offset -= $home;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared in post_sql(); result cached with the sitemap.
		$found = $wpdb->get_results( 'SELECT p.ID, p.post_modified_gmt AS modified ' . self::post_sql( $post_type ) . $wpdb->prepare( ' ORDER BY p.ID ASC LIMIT %d OFFSET %d', $limit, $offset ), ARRAY_A );
		self::check_db();
		return array_merge( $rows, (array) $found );
	}

	/**
	 * Latest modified date within one sitemap page.
	 *
	 * @param string $post_type Post type.
	 * @param int    $page      Page.
	 * @return string
	 */
	private static function post_page_lastmod( $post_type, $page ) {
		global $wpdb;
		$per    = self::per_page();
		$home   = self::home_entries( $post_type );
		$offset = max( 0, ( $page - 1 ) * $per - ( $page > 1 ? $home : 0 ) );
		$limit  = max( 1, $per - ( 1 === $page ? $home : 0 ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared in post_sql(); result cached with the sitemap.
		$max = (string) $wpdb->get_var( 'SELECT MAX(modified) FROM ( SELECT p.post_modified_gmt AS modified ' . self::post_sql( $post_type ) . $wpdb->prepare( ' ORDER BY p.ID ASC LIMIT %d OFFSET %d', $limit, $offset ) . ' ) AS chunk' );
		self::check_db();
		if ( 1 === $page && self::has_home_row( $post_type ) ) {
			$front = self::front_page_id();
			$home  = $front ? (string) get_post_field( 'post_modified_gmt', $front ) : self::last_post_modified();
			$max   = $home > $max ? $home : $max;
		}
		return $max;
	}

	/**
	 * Build the index.
	 *
	 * @return string
	 */
	private static function build_index() {
		$per     = self::per_page();
		$entries = array();

		foreach ( self::post_types() as $type ) {
			$pages = (int) ceil( self::post_count( $type ) / $per );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$entries[] = array(
					'loc'     => self::url( $type, $i ),
					'lastmod' => self::post_page_lastmod( $type, $i ),
				);
			}
		}

		foreach ( self::taxonomies() as $tax ) {
			$terms = self::term_rows( $tax );
			foreach ( array_chunk( $terms, $per ) as $i => $chunk ) {
				$entries[] = array(
					'loc'     => self::url( $tax, $i + 1 ),
					'lastmod' => max( wp_list_pluck( $chunk, 'modified' ) ),
				);
			}
		}

		if ( self::authors_enabled() ) {
			$authors = self::author_rows();
			foreach ( array_chunk( $authors, $per ) as $i => $chunk ) {
				$entries[] = array(
					'loc'     => self::url( 'author', $i + 1 ),
					'lastmod' => max( wp_list_pluck( $chunk, 'modified' ) ),
				);
			}
		}

		/**
		 * Filter sitemap index entries (loc, lastmod).
		 *
		 * @param array[] $entries Entries.
		 */
		$entries = apply_filters( 'ariseo_sitemap_index_entries', $entries );

		$xml  = self::head();
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $entries as $entry ) {
			$xml .= "\t<sitemap>\n\t\t<loc>" . self::esc( $entry['loc'] ) . "</loc>\n";
			if ( ! empty( $entry['lastmod'] ) ) {
				$xml .= "\t\t<lastmod>" . self::date( $entry['lastmod'] ) . "</lastmod>\n";
			}
			$xml .= "\t</sitemap>\n";
		}
		$xml .= "</sitemapindex>\n<!-- " . self::credit() . " -->\n";
		return $xml;
	}

	/**
	 * Build one sitemap page.
	 *
	 * @param string $name Post type, taxonomy or "author".
	 * @param int    $page Page.
	 * @return string|null
	 */
	private static function build( $name, $page ) {
		$per = self::per_page();
		$urls = array();

		if ( in_array( $name, self::post_types(), true ) ) {
			// Cheap count first, so made-up page numbers never run the full query.
			if ( $page > (int) ceil( self::post_count( $name ) / $per ) ) {
				return null;
			}
			$chunk = self::post_page_rows( $name, $page );
			if ( ! $chunk ) {
				return null;
			}
			$urls = self::post_urls( $chunk );
		} elseif ( in_array( $name, self::taxonomies(), true ) ) {
			$rows  = self::term_rows( $name );
			$chunk = array_slice( $rows, ( $page - 1 ) * $per, $per );
			if ( ! $chunk ) {
				return null;
			}
			foreach ( $chunk as $row ) {
				$term = get_term( (int) $row['term_id'], $name );
				if ( ! $term instanceof WP_Term ) {
					continue;
				}
				$canonical = AriSEO_Meta::term( $term->term_id, 'canonical' );
				$link      = get_term_link( $term );
				if ( is_wp_error( $link ) || ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $link ) ) ) {
					continue;
				}
				$urls[] = array(
					'loc'     => $link,
					'lastmod' => $row['modified'],
				);
			}
		} elseif ( 'author' === $name && self::authors_enabled() ) {
			$rows  = self::author_rows();
			$chunk = array_slice( $rows, ( $page - 1 ) * $per, $per );
			if ( ! $chunk ) {
				return null;
			}
			foreach ( $chunk as $row ) {
				$urls[] = array(
					'loc'     => get_author_posts_url( (int) $row['user_id'] ),
					'lastmod' => $row['modified'],
				);
			}
		} else {
			return null;
		}

		/**
		 * Filter the URLs of one sitemap page.
		 *
		 * Each entry has loc, lastmod and optionally images (list of URLs).
		 *
		 * @param array[] $urls Entries.
		 * @param string  $name Sitemap name.
		 * @param int     $page Page.
		 */
		$urls = apply_filters( 'ariseo_sitemap_entries', $urls, $name, $page );

		$with_images = (bool) AriSEO_Options::get( 'sitemap_images' );
		$xml         = self::head();
		$xml        .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $with_images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . '>' . "\n";
		foreach ( $urls as $url ) {
			$xml .= "\t<url>\n\t\t<loc>" . self::esc( $url['loc'] ) . "</loc>\n";
			if ( ! empty( $url['lastmod'] ) ) {
				$xml .= "\t\t<lastmod>" . self::date( $url['lastmod'] ) . "</lastmod>\n";
			}
			if ( $with_images && ! empty( $url['images'] ) ) {
				foreach ( $url['images'] as $image ) {
					$xml .= "\t\t<image:image>\n\t\t\t<image:loc>" . self::esc( $image ) . "</image:loc>\n\t\t</image:image>\n";
				}
			}
			$xml .= "\t</url>\n";
		}
		$xml .= "</urlset>\n<!-- " . self::credit() . " -->\n";
		return $xml;
	}

	/**
	 * Entries for a list of post rows.
	 *
	 * @param array[] $rows Rows (ID, modified).
	 * @return array[]
	 */
	private static function post_urls( array $rows ) {
		$urls = array();
		// 250 posts at a time: a 2,000-link page never holds 2,000 full posts (with content) in memory.
		foreach ( array_chunk( $rows, 250 ) as $chunk ) {
			$urls = array_merge( $urls, self::post_urls_chunk( $chunk ) );
		}
		return $urls;
	}

	/**
	 * Entries for up to 250 post rows. Posts this request loaded are released afterwards;
	 * posts that were already cached stay cached.
	 *
	 * @param array[] $rows Rows (ID, modified).
	 * @return array[]
	 */
	private static function post_urls_chunk( array $rows ) {
		$ids   = array_values( array_filter( array_map( 'intval', wp_list_pluck( $rows, 'ID' ) ) ) );
		$fresh = array();
		foreach ( $ids as $id ) {
			if ( false === wp_cache_get( $id, 'posts' ) ) {
				$fresh[] = $id;
			}
		}
		if ( $fresh ) {
			// One query for these posts in every language (it bypasses Polylang's and WPML's query filters),
			// plus their terms and meta, needed for links and canonicals.
			_prime_post_caches( $fresh, true, true );
		}
		$images = (bool) AriSEO_Options::get( 'sitemap_images' );
		if ( $images && $ids ) {
			self::prime_images( $ids );
		}
		$front  = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$urls   = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['ID'];
			if ( 0 === $id ) {
				// Latest posts on the front page: one home page per language.
				foreach ( AriSEO_Multilingual::home_urls() as $home ) {
					$urls[] = array(
						'loc'     => $home,
						'lastmod' => $row['modified'],
					);
				}
				continue;
			}
			if ( $id === $front ) {
				$link  = get_permalink( $id );
				$entry = array(
					'loc'     => $link ? $link : home_url( '/' ),
					'lastmod' => $row['modified'],
				);
				if ( $images ) {
					$entry['images'] = self::post_images( get_post( $id ) );
				}
				$urls[] = $entry;
				continue;
			}
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$link = get_permalink( $post );
			if ( ! $link ) {
				continue;
			}
			// Posts whose canonical points elsewhere do not belong in the sitemap.
			$canonical = AriSEO_Meta::post( $id, 'canonical' );
			if ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $link ) ) {
				continue;
			}
			$entry = array(
				'loc'     => $link,
				'lastmod' => $row['modified'],
			);
			if ( $images ) {
				$entry['images'] = self::post_images( $post );
			}
			$urls[] = $entry;
		}
		foreach ( $fresh as $id ) {
			wp_cache_delete( $id, 'posts' );
		}
		return $urls;
	}

	/**
	 * Load every attachment the posts use in one query, so image lookups hit the cache.
	 *
	 * @param int[] $ids Post IDs (already in the object cache).
	 */
	private static function prime_images( array $ids ) {
		$attachments = array();
		foreach ( $ids as $id ) {
			$thumb = (int) get_post_meta( $id, '_thumbnail_id', true );
			if ( $thumb ) {
				$attachments[] = $thumb;
			}
			$content = (string) get_post_field( 'post_content', $id );
			if ( false !== strpos( $content, 'wp-image-' ) && preg_match_all( '/wp-image-(\d+)/', $content, $m ) ) {
				$attachments = array_merge( $attachments, array_map( 'intval', array_slice( $m[1], 0, 20 ) ) );
			}
		}
		$attachments = array_values( array_unique( array_filter( $attachments ) ) );
		if ( ! $attachments ) {
			return;
		}
		new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post__in'               => $attachments,
				'posts_per_page'         => count( $attachments ),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- images of posts already chosen: a language or query filter must not drop any.
				'ignore_sticky_posts'    => true,
			)
		);
	}

	/**
	 * Image URLs of a post (featured image plus images in the content).
	 *
	 * @param WP_Post|null $post Post.
	 * @return string[]
	 */
	private static function post_images( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return array();
		}
		$urls = array();
		if ( 'attachment' === $post->post_type ) {
			$src = wp_get_attachment_url( $post->ID );
			return $src && wp_attachment_is_image( $post ) ? array( $src ) : array();
		}
		$thumb = (int) get_post_thumbnail_id( $post );
		if ( $thumb ) {
			$src = wp_get_attachment_image_url( $thumb, 'full' );
			if ( $src ) {
				$urls[] = $src;
			}
		}
		foreach ( AriSEO_Context::content_images( $post->post_content, 20 ) as $img ) {
			$urls[] = $img['url'];
		}
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = array();
		foreach ( array_unique( $urls ) as $url ) {
			$host = wp_parse_url( $url, PHP_URL_HOST );
			/**
			 * Whether to list an image hosted on another domain (for example a CDN).
			 *
			 * @param bool   $allow Allow. Defaults to true only for the site's own host.
			 * @param string $url   Image URL.
			 */
			if ( $host === $home || apply_filters( 'ariseo_sitemap_external_image', false, $url ) ) {
				$out[] = $url;
			}
		}
		return array_slice( $out, 0, 20 );
	}

	/**
	 * Terms with posts, with the latest modified date of their posts.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array[] Rows with term_id and modified.
	 */
	private static function term_rows( $taxonomy ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- result is cached as part of the sitemap.
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, MAX(p.post_modified_gmt) AS modified
				FROM {$wpdb->term_taxonomy} tt
				INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				LEFT JOIN {$wpdb->termmeta} tm ON ( tm.term_id = tt.term_id AND tm.meta_key = '_ariseo_noindex' )
				WHERE tt.taxonomy = %s AND tt.count > 0 AND p.post_status = 'publish' AND p.post_password = ''
				AND ( tm.meta_value IS NULL OR tm.meta_value <> '1' )
				GROUP BY tt.term_id
				ORDER BY tt.term_id ASC",
				$taxonomy
			),
			ARRAY_A
		);
		self::check_db();
		$rows = (array) $rows;
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			// A parent archive lists its children's posts too, even when it has none of its own.
			$by_id = array();
			foreach ( $rows as $row ) {
				$by_id[ (int) $row['term_id'] ] = $row['modified'];
			}
			foreach ( $rows as $row ) {
				foreach ( get_ancestors( (int) $row['term_id'], $taxonomy, 'taxonomy' ) as $parent ) {
					if ( '1' === AriSEO_Meta::term( $parent, 'noindex' ) ) {
						continue;
					}
					if ( ! isset( $by_id[ $parent ] ) || $by_id[ $parent ] < $row['modified'] ) {
						$by_id[ $parent ] = $row['modified'];
					}
				}
			}
			ksort( $by_id );
			$rows = array();
			foreach ( $by_id as $id => $modified ) {
				$rows[] = array(
					'term_id'  => $id,
					'modified' => $modified,
				);
			}
		}
		return $rows;
	}

	/**
	 * Authors with indexable posts.
	 *
	 * @return array[] Rows with user_id and modified.
	 */
	private static function author_rows() {
		global $wpdb;
		$types = AriSEO_Context::indexable_post_types();
		$types = array_values( array_diff( $types, array( 'page' ) ) );
		if ( ! $types ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above; cached as part of the sitemap.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_author AS user_id, MAX(post_modified_gmt) AS modified FROM {$wpdb->posts}
				WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($in)
				GROUP BY post_author ORDER BY post_author ASC",
				$types
			),
			ARRAY_A
		);
		// phpcs:enable
		self::check_db();
		return array_values(
			array_filter(
				(array) $rows,
				function ( $row ) {
					return (int) $row['user_id'] > 0 && get_userdata( (int) $row['user_id'] );
				}
			)
		);
	}

	/**
	 * Latest modified date of any post (home page entry).
	 *
	 * @return string
	 */
	private static function last_post_modified() {
		$date = get_lastpostmodified( 'gmt' );
		return $date ? $date : '';
	}

	/**
	 * XML header with stylesheet.
	 *
	 * @return string
	 */
	private static function head() {
		global $wp_rewrite;
		if ( ! $wp_rewrite || ! $wp_rewrite->using_permalinks() ) {
			$xsl = add_query_arg( 'ariseo_sitemap', 'xsl', home_url( '/' ) );
		} else {
			$xsl = home_url( '/ariseo-sitemap.xsl' );
		}
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . self::esc( set_url_scheme( $xsl, 'relative' ) ) . '"?>' . "\n";
	}

	/**
	 * Credit comment.
	 *
	 * @return string
	 */
	private static function credit() {
		return 'Generated by AriSEO ' . ARISEO_VERSION . ' on ' . gmdate( 'c' );
	}

	/**
	 * Escape for XML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function esc( $text ) {
		return htmlspecialchars( (string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * W3C date from a GMT MySQL date.
	 *
	 * @param string $gmt Date.
	 * @return string
	 */
	private static function date( $gmt ) {
		$ts = strtotime( $gmt . ' UTC' );
		return $ts ? gmdate( 'c', $ts ) : '';
	}

	/**
	 * Human-readable stylesheet.
	 *
	 * @return string
	 */
	private static function stylesheet() {
		ob_start();
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" exclude-result-prefixes="s image">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html lang="en" style="color-scheme:light"><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width, initial-scale=1"/><meta name="robots" content="noindex, follow"/>
<title><?php esc_html_e( 'XML Sitemap', 'ariseo' ); ?></title>
</head><body style="margin:0;background:#fafaf9;color:#1c1917;font:15px/1.5 system-ui,-apple-system,'Segoe UI',sans-serif"><main style="max-width:1100px;margin:0 auto;padding:40px 16px">
<h1 style="font-size:24px;margin:0 0 6px"><?php esc_html_e( 'XML Sitemap', 'ariseo' ); ?></h1><p style="color:#78716c;margin:0 0 20px"><?php esc_html_e( 'This sitemap helps search engines find every page on this site. It is made by AriSEO and is updated automatically.', 'ariseo' ); ?></p>
<xsl:choose>
<xsl:when test="s:sitemapindex">
<p style="color:#78716c;margin:0 0 20px"><span style="font-weight:600;color:#1c1917"><xsl:value-of select="count(s:sitemapindex/s:sitemap)"/></span> <?php esc_html_e( 'sitemaps', 'ariseo' ); ?></p>
<div style="background:#fff;border:1px solid #e7e5e4;border-radius:12px;overflow:auto"><table style="border-collapse:collapse;width:100%"><tr><th style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#78716c;font-weight:600"><?php esc_html_e( 'URL', 'ariseo' ); ?></th><th style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#78716c;font-weight:600"><?php esc_html_e( 'Last modified', 'ariseo' ); ?></th></tr>
<xsl:for-each select="s:sitemapindex/s:sitemap"><tr><td style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;vertical-align:top"><a style="color:#4f46e5;text-decoration:none;word-break:break-all" href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;vertical-align:top;white-space:nowrap;color:#78716c;font-variant-numeric:tabular-nums"><xsl:value-of select="concat(substring(s:lastmod,1,10),' ',substring(s:lastmod,12,5))"/></td></tr></xsl:for-each>
</table></div>
</xsl:when>
<xsl:otherwise>
<p style="color:#78716c;margin:0 0 20px"><a style="color:#4f46e5;text-decoration:none;word-break:break-all" href="<?php echo esc_url( self::url( 'index' ) ); ?>">← <?php esc_html_e( 'All sitemaps', 'ariseo' ); ?></a> · <span style="font-weight:600;color:#1c1917"><xsl:value-of select="count(s:urlset/s:url)"/></span> <?php esc_html_e( 'URLs', 'ariseo' ); ?></p>
<div style="background:#fff;border:1px solid #e7e5e4;border-radius:12px;overflow:auto"><table style="border-collapse:collapse;width:100%"><tr><th style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#78716c;font-weight:600"><?php esc_html_e( 'URL', 'ariseo' ); ?></th><th style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#78716c;font-weight:600"><?php esc_html_e( 'Images', 'ariseo' ); ?></th><th style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#78716c;font-weight:600"><?php esc_html_e( 'Last modified', 'ariseo' ); ?></th></tr>
<xsl:for-each select="s:urlset/s:url"><tr><td style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;vertical-align:top"><a style="color:#4f46e5;text-decoration:none;word-break:break-all" href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;vertical-align:top;white-space:nowrap;color:#78716c;font-variant-numeric:tabular-nums"><xsl:value-of select="count(image:image)"/></td><td style="text-align:left;padding:10px 14px;border-bottom:1px solid #e7e5e4;vertical-align:top;white-space:nowrap;color:#78716c;font-variant-numeric:tabular-nums"><xsl:value-of select="concat(substring(s:lastmod,1,10),' ',substring(s:lastmod,12,5))"/></td></tr></xsl:for-each>
</table></div>
</xsl:otherwise>
</xsl:choose>
</main></body></html>
</xsl:template>
</xsl:stylesheet><?php
		return (string) ob_get_clean();
	}
}
