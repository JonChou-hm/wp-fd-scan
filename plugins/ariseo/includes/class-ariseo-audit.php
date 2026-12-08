<?php
/**
 * Site audit: checks every published, indexable page for the problems that cost clicks most
 * often, and gives a score. Runs in batches so large sites never time out; nothing leaves the site.
 *
 * The score is AriSEO's own measure of how well pages are set up. It is not a Google ranking.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Audit.
 */
class AriSEO_Audit {

	/**
	 * Option with the run in progress (not autoloaded).
	 */
	const RUN = 'ariseo_audit_run';

	/**
	 * Option with the last finished result (not autoloaded).
	 */
	const RESULT = 'ariseo_audit_result';

	/**
	 * Pages per batch.
	 */
	const BATCH = 50;

	/**
	 * Limits. Search results cut titles at about 600 pixels and descriptions at about 920,
	 * roughly 60 and 160 characters; under 300 words a page rarely answers a search well.
	 */
	const TITLE_MAX = 60;
	const DESC_MAX  = 160;
	const DESC_MIN  = 50;
	const THIN      = 300;

	/**
	 * Issue weights for the score: the share of pages with an issue costs up to this many points.
	 */
	const WEIGHTS = array(
		'dup_title'  => 20,
		'no_desc'    => 15,
		'thin'       => 15,
		'orphan'     => 15,
		'dup_desc'   => 10,
		'long_title' => 10,
		'long_desc'  => 5,
		'short_desc' => 5,
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_ariseo_audit', array( __CLASS__, 'ajax' ) );
		add_filter( 'posts_where', array( __CLASS__, 'after_id' ), 10, 2 );
	}

	/**
	 * Plain-language names of the issues.
	 *
	 * @return array<string,array{label:string,fix:string}>
	 */
	public static function issues() {
		return array(
			'dup_title'  => array(
				'label' => __( 'Same title as another page', 'ariseo' ),
				'fix'   => __( 'Search engines may show only one of them. Give each page its own SEO title.', 'ariseo' ),
			),
			'no_desc'    => array(
				'label' => __( 'No meta description', 'ariseo' ),
				'fix'   => __( 'Search engines pick text from the page instead. Write one or two sentences that make people want to click.', 'ariseo' ),
			),
			'thin'       => array(
				/* translators: %d: number of words */
				'label' => sprintf( __( 'Fewer than %d words', 'ariseo' ), self::THIN ),
				'fix'   => __( 'Short pages rarely answer a search well. Add useful detail, merge them into another page, or set them to noindex.', 'ariseo' ),
			),
			'orphan'     => array(
				'label' => __( 'No other page links here', 'ariseo' ),
				'fix'   => __( 'Search engines and visitors find pages through links. Link to it from a related page or a menu.', 'ariseo' ),
			),
			'dup_desc'   => array(
				'label' => __( 'Same description as another page', 'ariseo' ),
				'fix'   => __( 'Write a description that fits each page.', 'ariseo' ),
			),
			'long_title' => array(
				/* translators: %d: number of characters */
				'label' => sprintf( __( 'Title longer than about %d characters', 'ariseo' ), self::TITLE_MAX ),
				'fix'   => __( 'The end will be cut off in search results. Put the important words first.', 'ariseo' ),
			),
			'long_desc'  => array(
				/* translators: %d: number of characters */
				'label' => sprintf( __( 'Description longer than about %d characters', 'ariseo' ), self::DESC_MAX ),
				'fix'   => __( 'The end will be cut off in search results.', 'ariseo' ),
			),
			'short_desc' => array(
				/* translators: %d: number of characters */
				'label' => sprintf( __( 'Description shorter than %d characters', 'ariseo' ), self::DESC_MIN ),
				'fix'   => __( 'A longer description gives people a reason to click.', 'ariseo' ),
			),
		);
	}

	/**
	 * Begin a new run.
	 *
	 * @return array Progress.
	 */
	public static function start() {
		$types = AriSEO_Context::indexable_post_types();
		$run   = array(
			'types'   => $types,
			'last_id' => 0,
			'done'    => 0,
			'total'   => self::count_posts( $types ),
			'pages'   => array(),
			'links'   => array(),
			'started' => time(),
		);
		update_option( self::RUN, $run, false );
		return self::progress( $run );
	}

	/**
	 * Published posts to check.
	 *
	 * @param string[] $types Post types.
	 * @return int
	 */
	private static function count_posts( array $types ) {
		if ( ! $types ) {
			return 0;
		}
		$total = 0;
		foreach ( $types as $type ) {
			$counts = wp_count_posts( $type );
			$total += isset( $counts->publish ) ? (int) $counts->publish : 0;
		}
		return $total;
	}

	/**
	 * Check the next batch; finish when nothing is left.
	 *
	 * @return array|WP_Error Progress, with `result` once finished.
	 */
	public static function step() {
		$run = get_option( self::RUN );
		if ( ! is_array( $run ) || ! isset( $run['last_id'] ) ) {
			return new WP_Error( 'ariseo_audit_none', __( 'No audit is running. Start a new one.', 'ariseo' ) );
		}
		$ids = $run['types'] ? get_posts(
			array(
				'post_type'        => $run['types'],
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'posts_per_page'   => self::BATCH,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				// Filters stay on: after_id() narrows the query through posts_where.
				'suppress_filters' => false,
				'lang'             => '', // All languages (Polylang).
				'ariseo_after_id'  => (int) $run['last_id'],
			)
		) : array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post ) {
				self::collect( $post, $run );
			}
			$run['last_id'] = max( (int) $run['last_id'], (int) $id );
		}
		$run['done'] += count( $ids );
		if ( count( $ids ) < self::BATCH ) {
			$result = self::finish( $run );
			update_option( self::RESULT, $result, false );
			delete_option( self::RUN );
			$progress           = self::progress( $run );
			$progress['result'] = $result;
			return $progress;
		}
		update_option( self::RUN, $run, false );
		return self::progress( $run );
	}

	/**
	 * Only posts after the last one checked (keeps batches cheap on big sites).
	 *
	 * @param string   $where SQL.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function after_id( $where, $query ) {
		$after = (int) $query->get( 'ariseo_after_id' );
		if ( $after > 0 ) {
			global $wpdb;
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		}
		return $where;
	}

	/**
	 * Progress for the screen.
	 *
	 * @param array $run Run.
	 * @return array
	 */
	private static function progress( array $run ) {
		return array(
			'done'  => (int) $run['done'],
			'total' => max( (int) $run['total'], (int) $run['done'] ),
		);
	}

	/**
	 * What the audit needs from one page.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $run  Run (pages and links are added).
	 */
	public static function collect( WP_Post $post, array &$run ) {
		$ctx  = AriSEO_Context::for_post( $post, array( 'kind' => 'singular' ) );
		$path = self::path( (string) get_permalink( $post ) );
		$html = AriSEO_Fields::content( $post );
		foreach ( self::link_paths( $html ) as $target ) {
			if ( $target !== $path ) {
				$run['links'][ $target ] = 1;
			}
		}
		if ( ! empty( $ctx['noindex'] ) || post_password_required( $post ) ) {
			return; // Hidden pages still pass on their links, but are not judged.
		}
		$run['pages'][ $post->ID ] = array(
			't' => (string) $ctx['title'],
			'd' => (string) $ctx['desc'],
			'w' => self::word_count( $html ),
			'p' => $path,
		);
	}

	/**
	 * Words of visible text.
	 *
	 * @param string $content Post content.
	 * @return int
	 */
	public static function word_count( $content ) {
		return AriSEO_Fields::word_count( $content );
	}

	/**
	 * Path of an address on this site, for comparing links: lower case, no trailing slash,
	 * no query or fragment (except ?p= and ?page_id= links). Null for other sites.
	 *
	 * @param string $url URL or path.
	 * @return string|null
	 */
	public static function path( $url ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES ) );
		if ( '' === $url || '#' === $url[0] || preg_match( '#^(mailto|tel|javascript|data):#i', $url ) ) {
			return null;
		}
		$home  = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		if ( false === $parts ) {
			return null;
		}
		if ( isset( $parts['host'] ) ) {
			$host = strtolower( preg_replace( '/^www\./i', '', $parts['host'] ) );
			if ( strtolower( preg_replace( '/^www\./i', '', (string) $home['host'] ) ) !== $host ) {
				return null;
			}
		}
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $q );
			foreach ( array( 'p', 'page_id' ) as $var ) {
				if ( ! empty( $q[ $var ] ) && ctype_digit( (string) $q[ $var ] ) ) {
					$id   = (int) $q[ $var ];
					$link = get_permalink( $id );
					if ( ! $link ) {
						return null;
					}
					// With plain permalinks the permalink is itself a ?p= or ?page_id= address:
					// one key per post, instead of resolving the same address again forever.
					return false !== strpos( $link, '?' ) ? '/?p=' . $id : self::path( $link );
				}
			}
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		// Plain permalinks: archives are told apart only by their query (?cat=3, ?author=2).
		if ( ! empty( $parts['query'] ) && '' === (string) get_option( 'permalink_structure' ) && ( '/' === $path || '' === $path || '/index.php' === substr( $path, -10 ) ) ) {
			parse_str( $parts['query'], $q );
			unset( $q['p'], $q['page_id'] );
			if ( $q ) {
				ksort( $q );
				return '/?' . strtolower( http_build_query( $q ) );
			}
		}
		if ( '' === $path || '/' !== $path[0] ) {
			return null; // Relative links without a leading slash are too rare to resolve safely.
		}
		$base = isset( $home['path'] ) ? untrailingslashit( $home['path'] ) : '';
		if ( '' !== $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$path = strtolower( rawurldecode( untrailingslashit( $path ) ) );
		return '' === $path ? '/' : $path;
	}

	/**
	 * Paths of links to this site in some HTML.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function link_paths( $html ) {
		if ( false === stripos( (string) $html, 'href' ) || ! preg_match_all( '/<a\s[^>]*href\s*=\s*(["\'])(.*?)\1/is', (string) $html, $m ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[2] as $href ) {
			$path = self::path( $href );
			if ( null !== $path ) {
				$out[ $path ] = true;
			}
		}
		return array_keys( $out );
	}

	/**
	 * Paths linked from navigation menus.
	 *
	 * @return string[]
	 */
	private static function menu_paths() {
		$out = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
				$path = isset( $item->url ) ? self::path( $item->url ) : null;
				if ( null !== $path ) {
					$out[] = $path;
				}
			}
		}
		// Block themes keep navigation in wp_navigation posts.
		foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 20 ) ) as $nav ) {
			if ( preg_match_all( '/"url"\s*:\s*"([^"]+)"/', $nav->post_content, $m ) ) {
				foreach ( $m[1] as $url ) {
					$path = self::path( stripslashes( $url ) );
					if ( null !== $path ) {
						$out[] = $path;
					}
				}
			}
			$out = array_merge( $out, self::link_paths( $nav->post_content ) );
		}
		return $out;
	}

	/**
	 * Group duplicates of one field.
	 *
	 * @param array  $pages Pages.
	 * @param string $field t or d.
	 * @return int[] IDs that share a non-empty value with another page.
	 */
	private static function duplicates( array $pages, $field ) {
		$groups = array();
		foreach ( $pages as $id => $page ) {
			$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $page[ $field ] ) ) : strtolower( trim( $page[ $field ] ) );
			if ( '' !== $key ) {
				$groups[ $key ][] = (int) $id;
			}
		}
		$out = array();
		foreach ( $groups as $ids ) {
			if ( count( $ids ) > 1 ) {
				$out = array_merge( $out, $ids );
			}
		}
		return $out;
	}

	/**
	 * Turn collected data into issues and a score.
	 *
	 * @param array $run Run.
	 * @return array Result: time, pages, score, issues (key => post IDs).
	 */
	public static function finish( array $run ) {
		$pages = $run['pages'];
		$len   = function ( $text ) {
			return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		};
		$issues = array_fill_keys( array_keys( self::WEIGHTS ), array() );

		$issues['dup_title'] = self::duplicates( $pages, 't' );
		$issues['dup_desc']  = self::duplicates( $pages, 'd' );

		$linked = array_fill_keys( array_keys( $run['links'] ), true );
		foreach ( self::menu_paths() as $path ) {
			$linked[ $path ] = true;
		}
		$linked['/'] = true;
		foreach ( array( 'page_on_front', 'page_for_posts' ) as $option ) {
			$special = (int) get_option( $option );
			if ( $special ) {
				$linked[ (string) self::path( (string) get_permalink( $special ) ) ] = true;
			}
		}

		foreach ( $pages as $id => $page ) {
			$t = $len( $page['t'] );
			$d = $len( trim( $page['d'] ) );
			if ( 0 === $d ) {
				$issues['no_desc'][] = (int) $id;
			} elseif ( $d > self::DESC_MAX ) {
				$issues['long_desc'][] = (int) $id;
			} elseif ( $d < self::DESC_MIN ) {
				$issues['short_desc'][] = (int) $id;
			}
			if ( $t > self::TITLE_MAX ) {
				$issues['long_title'][] = (int) $id;
			}
			if ( $page['w'] < self::THIN ) {
				$issues['thin'][] = (int) $id;
			}
			if ( ! isset( $linked[ $page['p'] ] ) ) {
				$issues['orphan'][] = (int) $id;
			}
		}

		return array(
			'time'   => time(),
			'pages'  => count( $pages ),
			'score'  => self::score( $issues, count( $pages ) ),
			'issues' => $issues,
		);
	}

	/**
	 * 100 minus, for each issue, its weight times the share of pages that have it.
	 *
	 * @param array $issues Issue => IDs.
	 * @param int   $pages  Pages checked.
	 * @return int|null Null when there was nothing to check.
	 */
	public static function score( array $issues, $pages ) {
		if ( $pages < 1 ) {
			return null;
		}
		$lost = 0.0;
		foreach ( self::WEIGHTS as $key => $weight ) {
			$lost += $weight * min( 1, count( isset( $issues[ $key ] ) ? $issues[ $key ] : array() ) / $pages );
		}
		return (int) max( 0, round( 100 - $lost ) );
	}

	/**
	 * Last finished result, or null.
	 *
	 * @return array|null
	 */
	public static function result() {
		$result = get_option( self::RESULT );
		return is_array( $result ) && isset( $result['issues'] ) ? $result : null;
	}

	/**
	 * AJAX: start or continue.
	 */
	public static function ajax() {
		check_ajax_referer( 'ariseo_audit', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to run the audit.', 'ariseo' ) ), 403 );
		}
		$out = isset( $_POST['start'] ) && '1' === $_POST['start'] ? self::start() : self::step();
		if ( is_wp_error( $out ) ) {
			wp_send_json_error( array( 'message' => $out->get_error_message() ), 409 );
		}
		if ( isset( $out['result'] ) ) {
			unset( $out['result'] ); // The screen reloads to show it.
			$out['finished'] = true;
		}
		wp_send_json_success( $out );
	}
}
