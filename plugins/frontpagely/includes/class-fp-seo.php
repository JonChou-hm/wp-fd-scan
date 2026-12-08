<?php
/**
 * On-site SEO edits (§6): llms.txt / llms-full.txt, sitemap lastmod augmentation,
 * managed 301/302 redirects, per-page meta / canonical / OpenGraph, and IndexNow.
 *
 * Each feature is independently toggleable (default OFF) and coexists with
 * Yoast / Rank Math — the plugin defers where they own a field, augments where
 * they don't. Every write is reversible and logged.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_SEO {

	/**
	 * Create / migrate the redirects table (§6).
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = frontpagely_table( 'redirects' );
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			from_path VARCHAR(191) NOT NULL,
			to_url TEXT NOT NULL,
			code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
			hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
			enabled TINYINT(1) NOT NULL DEFAULT 1,
			created_at BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY from_path (from_path)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Register runtime hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'handle_virtual_routes' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'render_meta' ), 1 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ), 20 );
		add_filter( 'wp_sitemaps_posts_entry', array( __CLASS__, 'sitemap_lastmod' ), 10, 2 );
		add_filter( 'robots_txt', array( __CLASS__, 'filter_robots' ), 20, 2 );
	}

	/**
	 * Rewrite hook stub — virtual routes (llms.txt, IndexNow key, redirects) are
	 * served in `template_redirect` so they need no rewrite rules. Kept so the
	 * bootstrap's activation/save flush has a stable entry point.
	 */
	public static function register_rewrites() {
		// Intentionally empty: see handle_virtual_routes().
	}

	// ------------------------------------------------------- virtual routes

	/**
	 * Serve llms.txt / llms-full.txt / the IndexNow key file, and apply managed
	 * redirects. Runs before the main template so a match short-circuits WP.
	 */
	public static function handle_virtual_routes() {
		$path = (string) wp_parse_url( self::request_uri(), PHP_URL_PATH );
		$path = '/' . ltrim( $path, '/' );

		if ( FRONTPAGELY_Settings::feature_enabled( 'llms_txt' ) ) {
			if ( '/llms.txt' === $path ) {
				self::serve_text( self::build_llms_txt() );
			}
			if ( FRONTPAGELY_Settings::feature_enabled( 'llms_full' ) && '/llms-full.txt' === $path ) {
				self::serve_text( self::build_llms_full() );
			}
		}

		// Stable compatibility alias used by Frontpagely's verification crawler.
		if ( FRONTPAGELY_Settings::feature_enabled( 'sitemap' ) && '/sitemap.xml' === $path ) {
			$destination = null === self::detect_seo_plugin() ? self::core_sitemap_url() : home_url( '/sitemap_index.xml' );
			wp_safe_redirect( $destination, 301 );
			exit;
		}

		$indexnow_key = (string) FRONTPAGELY_Settings::get( 'indexnow_key', '' );
		if ( '' !== $indexnow_key ) {
			// Match the same path we advertise as keyLocation (home_url path prefix +
			// key), so it is consistent on subdirectory installs.
			$home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
			if ( ( $home_path . '/' . $indexnow_key . '.txt' ) === $path ) {
				self::serve_text( $indexnow_key );
			}
		}

		if ( FRONTPAGELY_Settings::feature_enabled( 'redirects' ) ) {
			self::apply_redirect( $path );
		}
	}

	/**
	 * @param string $body
	 */
	private static function serve_text( $body ) {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text route.
		exit;
	}

	// --------------------------------------------------------------- llms.txt

	/**
	 * Compact llms.txt: site identity + a curated map of managed published pages.
	 *
	 * @return string
	 */
	public static function build_llms_txt() {
		$lines   = array();
		$lines[] = '# ' . self::plain( get_bloginfo( 'name' ) );
		$desc    = self::plain( get_bloginfo( 'description' ) );
		if ( '' !== $desc ) {
			$lines[] = '> ' . $desc;
		}
		$lines[] = '';
		$lines[] = '## Pages';

		foreach ( self::managed_published() as $post ) {
			$url   = get_permalink( $post );
			$title = self::plain( get_the_title( $post ) );
			$md    = self::plain( (string) get_post_meta( $post->ID, FRONTPAGELY_META_META_DESC, true ) );
			$line  = '- [' . $title . '](' . $url . ')';
			if ( '' !== $md ) {
				$line .= ': ' . $md;
			}
			$lines[] = $line;
		}

		foreach ( (array) FRONTPAGELY_Settings::get( 'llms_entries', array() ) as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['url'] ) ) {
				continue;
			}
			$title = self::plain( $entry['title'] ?? $entry['url'] );
			$line  = '- [' . $title . '](' . esc_url_raw( $entry['url'] ) . ')';
			$desc  = self::plain( $entry['description'] ?? '' );
			if ( '' !== $desc ) {
				$line .= ': ' . $desc;
			}
			if ( ! in_array( $line, $lines, true ) ) {
				$lines[] = $line;
			}
		}

		$lines[] = '';
		$lines[] = '## About';
		$lines[] = '- [' . self::plain( get_bloginfo( 'name' ) ) . '](' . untrailingslashit( home_url() ) . ')';

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * llms-full.txt: same map plus each page's full text body.
	 *
	 * @return string
	 */
	public static function build_llms_full() {
		$out = self::build_llms_txt() . "\n\n# Full content\n";
		foreach ( self::managed_published() as $post ) {
			$out .= "\n\n## " . self::plain( get_the_title( $post ) ) . "\n";
			$out .= self::plain( wp_strip_all_tags( (string) $post->post_content ) ) . "\n";
		}
		return $out;
	}

	/**
	 * @return WP_Post[]
	 */
	private static function managed_published() {
		$q = new WP_Query(
			array(
				'post_type'      => get_post_types( array( 'public' => true ), 'names' ),
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'meta_key'       => FRONTPAGELY_META_MANAGED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1',             // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'no_found_rows'  => true,
			)
		);
		return $q->posts;
	}

	/**
	 * Regenerate llms.txt artifacts. Virtual routes are computed on request, so
	 * this is a hook point (physical-file writing / cache busting can attach here).
	 */
	public static function regenerate_llms() {
		do_action( 'frontpagely_llms_regenerated' );
	}

	// ------------------------------------------------------------ on publish

	/**
	 * Publish side effects: refresh llms.txt + ping IndexNow (both guarded).
	 *
	 * @param int    $post_id
	 * @param string $url Canonical URL.
	 */
	public static function on_publish( $post_id, $url ) {
		self::regenerate_llms();

		if ( FRONTPAGELY_Settings::feature_enabled( 'sitemap' ) && '' !== $url ) {
			self::index_now( array( $url ) );
		}
	}

	// --------------------------------------------------------------- IndexNow

	/**
	 * Submit changed URLs to IndexNow (§6). No-op without a configured key.
	 *
	 * @param array<int,string> $urls
	 * @return bool
	 */
	public static function index_now( array $urls ) {
		$key = (string) FRONTPAGELY_Settings::get( 'indexnow_key', '' );
		if ( '' === $key || empty( $urls ) ) {
			return false;
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$body = array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => untrailingslashit( home_url() ) . '/' . $key . '.txt',
			'urlList'     => array_values( array_map( 'esc_url_raw', $urls ) ),
		);

		$res = wp_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => wp_json_encode( $body ),
			)
		);

		$ok = ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) < 400;
		FRONTPAGELY_Logger::log( 'seo.indexnow', array( 'object_type' => 'seo', 'detail' => array( 'urls' => $urls, 'ok' => $ok ) ) );
		return $ok;
	}

	// -------------------------------------------------------------- redirects

	/**
	 * Add or update a managed redirect with loop / self guards (§6).
	 *
	 * @param string $from Path (or URL on this host).
	 * @param string $to   Destination URL or path.
	 * @param int    $code 301|302|307|308.
	 * @return array|WP_Error
	 */
	public static function add_redirect( $from, $to, $code = 301 ) {
		global $wpdb;

		$prepared = self::prepare_redirect( $from, $to, $code, false );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		$from = $prepared['from'];
		$to   = $prepared['to'];
		$code = $prepared['code'];

		$table = frontpagely_table( 'redirects' );
		$prior = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM %i WHERE from_path = %s', $table, $from ), ARRAY_A );

		if ( $prior ) {
			$wpdb->update(
				$table,
				array( 'to_url' => $to, 'code' => $code, 'enabled' => 1 ),
				array( 'id' => (int) $prior['id'] ),
				array( '%s', '%d', '%d' ),
				array( '%d' )
			);
			$id = (int) $prior['id'];
		} else {
			$wpdb->insert(
				$table,
				array( 'from_path' => $from, 'to_url' => $to, 'code' => $code, 'hits' => 0, 'enabled' => 1, 'created_at' => time() ),
				array( '%s', '%s', '%d', '%d', '%d', '%d' )
			);
			$id = (int) $wpdb->insert_id;
		}

		FRONTPAGELY_Logger::log( 'redirect.add', array( 'object_type' => 'redirect', 'object_id' => (string) $id, 'actor' => 'generator', 'detail' => array( 'from' => $from, 'to' => $to, 'code' => $code ) ) );

		return array( 'id' => $id, 'from' => $from, 'to' => $to, 'code' => $code );
	}

	/**
	 * Validate and normalize a redirect without mutating the database. When
	 * requested, collapse the target through the existing managed chain.
	 *
	 * @param string $from
	 * @param string $to
	 * @param int    $code
	 * @param bool   $resolve_chain
	 * @return array|WP_Error
	 */
	public static function prepare_redirect( $from, $to, $code = 301, $resolve_chain = false ) {
		$from = self::normalize_path( $from );
		$to   = self::normalize_target( $to );
		$code = in_array( (int) $code, array( 301, 302, 307, 308 ), true ) ? (int) $code : 301;

		if ( '' === $from || '' === $to ) {
			return new WP_Error( 'invalid_redirect', __( 'Both from and to are required.', 'frontpagely' ) );
		}
		if ( preg_match( '#^https?://#i', $to ) && ! self::is_allowed_target_host( $to ) ) {
			return new WP_Error( 'external_host', __( 'Redirect target host is not allowed.', 'frontpagely' ) );
		}
		if ( $resolve_chain ) {
			$seen = array();
			for ( $i = 0; $i < 10; $i++ ) {
				$path = self::normalize_path( $to );
				if ( isset( $seen[ $path ] ) ) {
					return new WP_Error( 'loop_redirect', __( 'The existing redirect chain contains a loop.', 'frontpagely' ) );
				}
				$seen[ $path ] = true;
				$next = self::find_redirect( $path );
				if ( ! $next || empty( $next['enabled'] ) ) {
					break;
				}
				$to = $next['to'];
			}
		}
		if ( $from === self::normalize_path( $to ) ) {
			return new WP_Error( 'self_redirect', __( 'A redirect cannot point to itself.', 'frontpagely' ) );
		}
		if ( self::chain_returns_to( self::normalize_path( $to ), $from, 15 ) ) {
			return new WP_Error( 'loop_redirect', __( 'That would create a redirect loop.', 'frontpagely' ) );
		}
		return array( 'from' => $from, 'to' => $to, 'code' => $code );
	}

	/**
	 * Current managed redirect for a path, including rollback fields.
	 *
	 * @param string $path
	 * @return array|null
	 */
	public static function get_redirect( $path ) {
		$row = self::find_redirect( $path );
		if ( ! $row ) {
			return null;
		}
		return $row;
	}

	/**
	 * Restore an exact redirect snapshot, or remove the path when the prior
	 * snapshot was absent.
	 *
	 * @param string     $path
	 * @param array|null $snapshot
	 * @return bool
	 */
	public static function restore_redirect( $path, $snapshot ) {
		global $wpdb;
		$path = self::normalize_path( $path );
		if ( ! is_array( $snapshot ) ) {
			return false !== $wpdb->delete( frontpagely_table( 'redirects' ), array( 'from_path' => $path ), array( '%s' ) );
		}
		$existing = self::find_redirect( $path );
		$data = array(
			'from_path' => self::normalize_path( $snapshot['from'] ?? $path ),
			'to_url'    => self::normalize_target( $snapshot['to'] ?? '' ),
			'code'      => (int) ( $snapshot['code'] ?? 301 ),
			'hits'      => (int) ( $snapshot['hits'] ?? 0 ),
			'enabled'   => ! empty( $snapshot['enabled'] ) ? 1 : 0,
			'created_at'=> (int) ( $snapshot['created_at'] ?? time() ),
		);
		if ( $existing ) {
			return false !== $wpdb->update( frontpagely_table( 'redirects' ), $data, array( 'id' => (int) $existing['id'] ) );
		}
		return (bool) $wpdb->insert( frontpagely_table( 'redirects' ), $data );
	}

	/**
	 * @return array<int,array>
	 */
	public static function list_redirects() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 500', frontpagely_table( 'redirects' ) ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array(
				'id'      => (int) $r['id'],
				'from'    => $r['from_path'],
				'to'      => $r['to_url'],
				'code'    => (int) $r['code'],
				'hits'    => (int) $r['hits'],
				'enabled' => (bool) $r['enabled'],
			);
		}
		return $out;
	}

	/**
	 * @param int $id
	 * @return bool
	 */
	public static function delete_redirect( $id ) {
		global $wpdb;
		$ok = $wpdb->delete( frontpagely_table( 'redirects' ), array( 'id' => (int) $id ), array( '%d' ) );
		if ( $ok ) {
			FRONTPAGELY_Logger::log( 'redirect.delete', array( 'object_type' => 'redirect', 'object_id' => (string) $id, 'actor' => 'operator', 'reverted' => true ) );
		}
		return (bool) $ok;
	}

	/**
	 * Apply a matching redirect for the current request path.
	 *
	 * @param string $path
	 */
	private static function apply_redirect( $path ) {
		$row = self::find_redirect( $path );
		if ( ! $row || empty( $row['enabled'] ) ) {
			return;
		}

		// Resolve the redirect chain to its final destination, aborting on a cycle
		// or an over-long chain so a misconfiguration degrades to serving the page
		// rather than looping the browser (ERR_TOO_MANY_REDIRECTS).
		$seen   = array( $path => true );
		$code   = (int) $row['code'];
		$target = $row['to'];
		$hops   = 0;
		while ( true ) {
			$tpath = self::normalize_path( $target );
			if ( isset( $seen[ $tpath ] ) || $hops >= 10 ) {
				FRONTPAGELY_Logger::log( 'redirect.loop_blocked', array( 'object_type' => 'redirect', 'object_id' => (string) $row['id'], 'detail' => array( 'from' => $path ) ) );
				return;
			}
			$next = self::find_redirect( $tpath );
			if ( ! $next || empty( $next['enabled'] ) ) {
				break; // $target is the final destination.
			}
			$seen[ $tpath ] = true;
			$target         = $next['to'];
			++$hops;
		}

		if ( self::normalize_path( $target ) === $path ) {
			return; // never self-redirect at request time.
		}

		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1 WHERE id = %d', frontpagely_table( 'redirects' ), (int) $row['id'] ) );

		wp_redirect( self::absolute_target( $target ), $code ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- target host allow-listed at add time.
		exit;
	}

	/**
	 * Whether following the redirect chain starting at $path ever reaches $target
	 * (i.e. adding $target->$path would close a loop). Also true on any pre-existing
	 * cycle or an over-long chain, so the add is rejected conservatively.
	 *
	 * @param string $path   Normalized start path.
	 * @param string $target Normalized path we must not reach.
	 * @param int    $max    Hop cap.
	 * @return bool
	 */
	private static function chain_returns_to( $path, $target, $max ) {
		$seen = array();
		for ( $i = 0; $i < $max; $i++ ) {
			if ( $path === $target ) {
				return true;
			}
			if ( isset( $seen[ $path ] ) ) {
				return true;
			}
			$seen[ $path ] = true;
			$row = self::find_redirect( $path );
			if ( ! $row || empty( $row['enabled'] ) ) {
				return false;
			}
			$path = self::normalize_path( $row['to'] );
		}
		return true; // exceeded the hop cap — treat as a loop.
	}

	/**
	 * Allow-list a redirect's absolute-URL host. Same-host only by default;
	 * operators opt into external destinations via the `frontpagely_allowed_redirect_hosts`
	 * filter. Prevents the authed /redirects endpoint from becoming an open redirect.
	 *
	 * @param string $url
	 * @return bool
	 */
	private static function is_allowed_target_host( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		$allowed = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		/** @var array $allowed */
		$allowed = array_filter( array_map( 'strtolower', (array) apply_filters( 'frontpagely_allowed_redirect_hosts', $allowed ) ) );
		return in_array( $host, $allowed, true );
	}

	/**
	 * @param string $path
	 * @return array|null
	 */
	private static function find_redirect( $path ) {
		global $wpdb;
		$path = self::normalize_path( $path );
		$row  = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE from_path = %s', frontpagely_table( 'redirects' ), $path ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		return array(
			'id'      => (int) $row['id'],
			'from'    => $row['from_path'],
			'to'      => $row['to_url'],
			'code'    => (int) $row['code'],
			'hits'    => (int) $row['hits'],
			'enabled' => (bool) $row['enabled'],
			'created_at' => (int) $row['created_at'],
		);
	}

	// ------------------------------------------------------------------ meta

	/**
	 * Return an exact remediated document title when Frontpagely owns the tag.
	 * Yoast and Rank Math read their own keys, so we do not compete with them.
	 *
	 * @param string $title Existing short-circuit title.
	 * @return string
	 */
	public static function document_title( $title ) {
		if ( '' !== (string) $title || null !== self::detect_seo_plugin() || ! FRONTPAGELY_Settings::feature_enabled( 'meta' ) || ! is_singular() ) {
			return $title;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || ! FRONTPAGELY_Content::is_tracked( $post_id ) ) {
			return $title;
		}
		$stored = (string) get_post_meta( $post_id, FRONTPAGELY_META_TITLE, true );
		return '' !== $stored ? $stored : $title;
	}

	/**
	 * Emit meta description / canonical / OpenGraph for singular managed content,
	 * deferring entirely to an active SEO plugin (§6 coexistence).
	 */
	public static function render_meta() {
		if ( ! FRONTPAGELY_Settings::feature_enabled( 'meta' ) ) {
			return;
		}
		if ( null !== self::detect_seo_plugin() ) {
			return; // Yoast / Rank Math own meta — don't double-emit.
		}
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || ! FRONTPAGELY_Content::is_tracked( $post_id ) ) {
			return;
		}

		$desc = (string) get_post_meta( $post_id, FRONTPAGELY_META_META_DESC, true );
		if ( '' === $desc ) {
			$desc = wp_trim_words( wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) ), 40, '' );
		}
		$canonical = (string) get_post_meta( $post_id, FRONTPAGELY_META_CANONICAL, true );
		if ( '' === $canonical ) {
			$canonical = (string) get_permalink( $post_id );
		}
		$title    = (string) get_post_meta( $post_id, FRONTPAGELY_META_TITLE, true );
		$title    = '' !== $title ? $title : get_the_title( $post_id );
		$og_title = (string) get_post_meta( $post_id, FRONTPAGELY_META_OG_TITLE, true );
		$og_desc  = (string) get_post_meta( $post_id, FRONTPAGELY_META_OG_DESC, true );
		$og_title = '' !== $og_title ? $og_title : $title;
		$og_desc  = '' !== $og_desc ? $og_desc : $desc;

		// We emit our own canonical — suppress core's to avoid a duplicate tag.
		remove_action( 'wp_head', 'rel_canonical' );

		$tags   = array();
		$tags[] = sprintf( '<link rel="canonical" href="%s" />', esc_url( $canonical ) );
		if ( '' !== $desc ) {
			$tags[] = sprintf( '<meta name="description" content="%s" />', esc_attr( $desc ) );
		}
		if ( '' !== $og_desc ) {
			$tags[] = sprintf( '<meta property="og:description" content="%s" />', esc_attr( $og_desc ) );
		}
		$tags[] = sprintf( '<meta property="og:title" content="%s" />', esc_attr( $og_title ) );
		$tags[] = sprintf( '<meta property="og:url" content="%s" />', esc_url( $canonical ) );
		$tags[] = sprintf( '<meta property="og:type" content="%s" />', 'article' );
		$thumb  = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $thumb ) {
			$tags[] = sprintf( '<meta property="og:image" content="%s" />', esc_url( $thumb ) );
		}

		echo "\n" . implode( "\n", $tags ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each tag pre-escaped above.
	}

	/**
	 * Add lastmod to core-sitemap entries for managed posts (§6 augmentation).
	 *
	 * @param array   $entry
	 * @param WP_Post $post
	 * @return array
	 */
	public static function sitemap_lastmod( $entry, $post ) {
		if ( ! FRONTPAGELY_Settings::feature_enabled( 'sitemap' ) ) {
			return $entry;
		}
		if ( $post instanceof WP_Post && '1' === (string) get_post_meta( $post->ID, FRONTPAGELY_META_MANAGED, true ) ) {
			$entry['lastmod'] = gmdate( 'c', (int) get_post_timestamp( $post, 'modified' ) );
		}
		return $entry;
	}

	// ------------------------------------------------------------- robots.txt

	/**
	 * Apply the stored, additive robots.txt remediation. It only appends a
	 * sitemap reference and removes exact paths the operator explicitly allowed.
	 *
	 * @param string $output
	 * @param bool   $public
	 * @return string
	 */
	public static function filter_robots( $output, $public ) {
		return self::patch_robots(
			(string) $output,
			(bool) FRONTPAGELY_Settings::get( 'robots_sitemap_ref', false ),
			(array) FRONTPAGELY_Settings::get( 'robots_unblock_paths', array() )
		);
	}

	/**
	 * Pure robots.txt patcher used by dry-run and the runtime filter.
	 *
	 * @param string $output
	 * @param bool   $ensure_sitemap
	 * @param array  $unblock_paths
	 * @return string
	 */
	public static function patch_robots( $output, $ensure_sitemap, array $unblock_paths = array() ) {
		$lines = preg_split( '/\r?\n/', trim( (string) $output ) );
		$lines = is_array( $lines ) ? $lines : array();
		$unblock = array_map( array( __CLASS__, 'normalize_path' ), $unblock_paths );
		$kept = array();
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\s*Disallow\s*:\s*(\S+)\s*$/i', $line, $m ) && in_array( self::normalize_path( $m[1] ), $unblock, true ) ) {
				continue;
			}
			$kept[] = rtrim( $line );
		}
		if ( $ensure_sitemap ) {
			$sitemap = self::core_sitemap_url();
			$has = false;
			foreach ( $kept as $line ) {
				if ( 0 === strcasecmp( trim( $line ), 'Sitemap: ' . $sitemap ) ) {
					$has = true;
					break;
				}
			}
			if ( ! $has ) {
				$kept[] = 'Sitemap: ' . $sitemap;
			}
		}
		return trim( implode( "\n", $kept ) ) . "\n";
	}

	// ------------------------------------------------------------- detection

	/**
	 * @return string|null 'yoast' | 'rankmath' | null.
	 */
	public static function detect_seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		return null;
	}

	// --------------------------------------------------------------- helpers

	/**
	 * Core sitemap index URL, correct under plain permalinks too.
	 *
	 * @return string
	 */
	private static function core_sitemap_url() {
		$url = function_exists( 'get_sitemap_url' ) ? get_sitemap_url( 'index' ) : false;
		return $url ? (string) $url : home_url( '/wp-sitemap.xml' );
	}

	/**
	 * @return string
	 */
	private static function request_uri() {
		// esc_url_raw() keeps %-escapes (sanitize_text_field() would strip them and
		// break percent-encoded redirect sources) while dropping unsafe characters.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return '' === $uri ? '/' : $uri;
	}

	/**
	 * Reduce a URL or path to a site-relative path with a single leading slash.
	 *
	 * @param string $value
	 * @return string
	 */
	private static function normalize_path( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$parsed = wp_parse_url( $value );
		$path   = isset( $parsed['path'] ) ? $parsed['path'] : $value;
		$path   = '/' . ltrim( $path, '/' );
		// Collapse a trailing slash except for root.
		if ( '/' !== $path ) {
			$path = untrailingslashit( $path );
		}
		return $path;
	}

	/**
	 * Validate a redirect target (relative path or same-scheme absolute URL).
	 *
	 * @param string $value
	 * @return string
	 */
	private static function normalize_target( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $value ) ) {
			return esc_url_raw( $value );
		}
		return self::normalize_path( $value );
	}

	/**
	 * @param string $target
	 * @return string Absolute URL suitable for wp_redirect().
	 */
	private static function absolute_target( $target ) {
		if ( preg_match( '#^https?://#i', $target ) ) {
			return $target;
		}
		return untrailingslashit( home_url() ) . '/' . ltrim( $target, '/' );
	}

	/**
	 * @param string $s
	 * @return string One-line, entity-safe plain text.
	 */
	private static function plain( $s ) {
		$s = wp_strip_all_tags( (string) $s );
		$s = preg_replace( '/\s+/', ' ', $s );
		return trim( html_entity_decode( $s, ENT_QUOTES, 'UTF-8' ) );
	}
}
