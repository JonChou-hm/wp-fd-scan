<?php
/**
 * The whole-site AI audit (docs/05 §3.2): reads every published post of the chosen types from the
 * database, renders it through the_content, and scores it with GetReport_Analyzer. A small sample
 * is also fetched through the site's own address, to see what crawlers really get (no JavaScript)
 * and whether the theme shows a date and an author. Nothing leaves the site.
 *
 * Runs in batches of 20: from WP-Cron in the background, and faster while the audit page is open.
 *
 * @package GetReport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Audit runner, storage and queries.
 */
class GetReport_Audit {

	const QUEUE = 'getreport_audit_queue';
	const FACTS = 'getreport_site_facts';
	const HOOK  = 'getreport_audit_batch';
	const BATCH = 20;

	/** The AI search and answer-time bots whose access decides "robots.txt blocks AI search bots". */
	const SEARCH_TOKENS = array( 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User', 'Claude-SearchBot', 'Claude-User' );

	/** Hooks the batch event and the re-audit of a post when it is saved. */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'run_batch' ) );
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 20, 2 );
	}

	/**
	 * Re-audits a published post when it is saved (local and quick: no loopback fetch).
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post Post.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $post->post_status ) {
			if ( 'publish' !== $post->post_status ) {
				self::forget( $post_id );
			}
			return;
		}
		if ( in_array( $post->post_type, GetReport_Plugin::post_types(), true ) && get_option( self::FACTS ) ) {
			self::audit_post( $post, self::site_facts(), false );
		}
	}

	/**
	 * Removes a post from the audit table.
	 *
	 * @param int $post_id Post id.
	 */
	public static function forget( $post_id ) {
		global $wpdb;
		$wpdb->delete( GetReport_Db::table( 'audit' ), array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	// ---- Running ----

	/**
	 * Starts a full audit: queues every published post of the chosen types.
	 *
	 * @return int Posts queued.
	 */
	public static function start() {
		$ids = get_posts(
			array(
				'post_type'        => GetReport_Plugin::post_types(),
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		$ids = array_map( 'intval', $ids );
		// Loopback sample: 5 % of the posts, at least 3 and at most 20 (spread across the list).
		$n      = min( 20, max( 3, (int) ceil( count( $ids ) * 0.05 ) ) );
		$sample = array();
		if ( $ids ) {
			$all  = count( $ids );
			$step = max( 1, (int) floor( $all / $n ) );
			for ( $i = 0; $i < $all; $i += $step ) {
				$sample[] = $ids[ $i ];
				if ( count( $sample ) >= $n ) {
					break;
				}
			}
		}
		update_option(
			self::QUEUE,
			array(
				'ids'     => $ids,
				'sample'  => $sample,
				'pending' => $sample,
				'obs'     => array(
					'date'   => array(),
					'author' => array(),
					'nojs'   => array(),
				),
				'total'   => count( $ids ),
				'done'    => 0,
				'started' => time(),
			),
			false
		);
		delete_option( self::FACTS );
		self::site_facts();
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::HOOK );
		}
		return count( $ids );
	}

	/** Progress: total, done, running. */
	public static function progress() {
		$q = get_option( self::QUEUE );
		if ( ! is_array( $q ) ) {
			return array(
				'total'   => 0,
				'done'    => 0,
				'running' => false,
			);
		}
		return array(
			'total'   => (int) $q['total'],
			'done'    => (int) $q['done'],
			'running' => ! empty( $q['ids'] ) || ! empty( $q['pending'] ),
		);
	}

	/**
	 * Does the next step: first the loopback sample (3 pages per step: what crawlers get, and
	 * whether the theme shows a date and an author), then batches of 20 posts. Returns the
	 * progress, and schedules the next step while work remains.
	 *
	 * @return array{total:int, done:int, running:bool}
	 */
	public static function run_batch() {
		$q = get_option( self::QUEUE );
		if ( ! is_array( $q ) || ( empty( $q['ids'] ) && empty( $q['pending'] ) ) ) {
			return self::progress();
		}
		// A lock, so the cron run and the page's own loop don't do the same step twice.
		if ( get_transient( 'getreport_audit_lock' ) ) {
			return self::progress();
		}
		set_transient( 'getreport_audit_lock', 1, 2 * MINUTE_IN_SECONDS );
		if ( ! empty( $q['pending'] ) ) {
			foreach ( array_splice( $q['pending'], 0, 3 ) as $id ) {
				$post = get_post( $id );
				$raw  = $post ? self::loopback( $post ) : null;
				if ( null === $raw ) {
					continue;
				}
				$q['obs']['date'][]      = self::page_shows_date( $post, $raw );
				$q['obs']['author'][]    = self::page_shows_author( $post, $raw );
				$q['obs']['nojs'][ $id ] = self::missing_share( self::rendered( $post ), $raw );
			}
			if ( ! $q['pending'] ) {
				delete_option( self::FACTS );
				self::site_facts( $q['obs'] );
			}
		} else {
			$facts = self::site_facts();
			foreach ( array_splice( $q['ids'], 0, self::BATCH ) as $id ) {
				$post = get_post( $id );
				if ( $post && 'publish' === $post->post_status ) {
					$nojs = array_key_exists( $id, $q['obs']['nojs'] ) ? $q['obs']['nojs'][ $id ] : false;
					self::audit_post( $post, $facts, $nojs );
				}
				++$q['done'];
			}
		}
		update_option( self::QUEUE, $q, false );
		delete_transient( 'getreport_audit_lock' );
		if ( $q['ids'] || $q['pending'] ) {
			wp_schedule_single_event( time() + 5, self::HOOK );
		} else {
			update_option( 'getreport_audit_finished', time(), false );
		}
		return self::progress();
	}

	/**
	 * Fetches a post the way a crawler does (no JavaScript), through the site's public address.
	 *
	 * @param WP_Post $post Post.
	 * @return string|null Raw HTML, or null when the fetch failed.
	 */
	public static function loopback( $post ) {
		$res = wp_safe_remote_get(
			get_permalink( $post ),
			array(
				'timeout'    => 10,
				'user-agent' => 'Mozilla/5.0 (compatible; getReport-WordPress/' . GETREPORT_VERSION . '; +https://getreport.app/wordpress)',
				'sslverify'  => false,
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		return (string) wp_remote_retrieve_body( $res );
	}

	/**
	 * Share of the post's words that are missing from the HTML a crawler gets.
	 *
	 * @param string $rendered Content rendered by WordPress.
	 * @param string $raw Page HTML fetched without JavaScript.
	 */
	public static function missing_share( $rendered, $raw ) {
		$want = array_unique( array_map( 'mb_strtolower', GetReport_Analyzer::words( GetReport_Analyzer::text( $rendered ) ) ) );
		if ( count( $want ) < 20 ) {
			return null;
		}
		$have = array_flip( array_map( 'mb_strtolower', GetReport_Analyzer::words( GetReport_Analyzer::text( $raw ) ) ) );
		$miss = 0;
		foreach ( $want as $w ) {
			if ( ! isset( $have[ $w ] ) ) {
				++$miss;
			}
		}
		return $miss / count( $want );
	}

	// ---- Site-level facts ----

	/**
	 * Facts about the whole site the checks need, computed once per audit and cached. What the
	 * theme shows (a date, an author) comes from the loopback sample and is kept between audits;
	 * when it is unknown, those checks don't run rather than guess.
	 *
	 * @param array|null $obs Loopback observations from this audit (date[], author[]), or null.
	 * @return array
	 */
	public static function site_facts( $obs = null ) {
		$cached = get_option( self::FACTS );
		if ( is_array( $cached ) && null === $obs ) {
			return $cached;
		}
		list( $robots ) = GetReport_Bots::robots_txt();
		$facts          = GetReport_Plugin::setting( 'facts' );
		$out            = array(
			'host'          => strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ),
			'robots'        => $robots,
			'about_contact' => self::has_about_or_contact(),
			'same_as'       => '' !== trim( (string) ( $facts['same_as'] ?? '' ) ) || self::seo_plugin_profiles(),
			'schema'        => ! GetReport_Fixes::no_seo_plugin() || GetReport_Fixes::is_on( 'organization-schema' ),
			'llms_txt'      => is_readable( ABSPATH . 'llms.txt' ) || GetReport_Fixes::is_on( 'llms-txt' ),
			'checked_at'    => time(),
		);
		$seen           = get_option( 'getreport_site_observed', array() );
		$seen           = is_array( $seen ) ? $seen : array();
		if ( is_array( $obs ) ) {
			foreach ( array( 'date', 'author' ) as $k ) {
				if ( ! empty( $obs[ $k ] ) ) {
					$seen[ $k ] = count( array_filter( $obs[ $k ] ) ) * 2 >= count( $obs[ $k ] );
				}
			}
			update_option( 'getreport_site_observed', $seen, false );
		}
		if ( GetReport_Fixes::is_on( 'show-modified-date' ) || isset( $seen['date'] ) ) {
			$out['shows_date'] = GetReport_Fixes::is_on( 'show-modified-date' ) || ! empty( $seen['date'] );
		}
		if ( GetReport_Fixes::is_on( 'author-box' ) || isset( $seen['author'] ) ) {
			$out['shows_author'] = GetReport_Fixes::is_on( 'author-box' ) || ! empty( $seen['author'] );
		}
		update_option( self::FACTS, $out, false );
		return $out;
	}

	/**
	 * Whether a fetched page shows the post's date (published or modified) as text, or marks it up.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $raw HTML.
	 */
	public static function page_shows_date( $post, $raw ) {
		$body = preg_replace( '/<(script|style|head)\b[^>]*>.*?<\/\1>/is', ' ', $raw );
		$text = GetReport_Analyzer::text( $body );
		foreach ( array( $post->post_date, $post->post_modified ) as $d ) {
			$ts = strtotime( $d );
			foreach ( array( get_option( 'date_format' ), 'j. n. Y.', 'F j, Y', 'j F Y', 'd.m.Y', 'Y-m-d' ) as $f ) {
				if ( false !== stripos( $text, wp_date( $f, $ts ) ) ) {
					return true;
				}
			}
			if ( false !== strpos( $body, 'datetime="' . gmdate( 'Y-m-d', $ts ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a fetched page names the post's author (byline, rel=author or a Person).
	 *
	 * @param WP_Post $post Post.
	 * @param string  $raw HTML.
	 */
	public static function page_shows_author( $post, $raw ) {
		if ( preg_match( '/rel=["\']author["\']|class=["\'][^"\']*(byline|author-name|entry-author|post-author)/i', $raw ) ) {
			return true;
		}
		$name = get_the_author_meta( 'display_name', (int) $post->post_author );
		$body = GetReport_Analyzer::text( preg_replace( '/<(script|style|head)\b[^>]*>.*?<\/\1>/is', ' ', $raw ) );
		return '' !== $name && 'admin' !== strtolower( $name ) && false !== stripos( $body, $name );
	}

	/** A published about or contact page exists (common slugs in en, hr, de). */
	public static function has_about_or_contact() {
		foreach ( array( 'about', 'about-us', 'about-me', 'o-nama', 'onama', 'o-meni', 'ueber-uns', 'uber-uns', 'contact', 'contact-us', 'kontakt', 'kontaktirajte-nas', 'impressum' ) as $slug ) {
			$p = get_page_by_path( $slug, OBJECT, 'page' );
			if ( $p && 'publish' === $p->post_status ) {
				return true;
			}
		}
		return false;
	}

	/** An SEO plugin already lists the site's social profiles (Yoast). */
	private static function seo_plugin_profiles() {
		$yoast = get_option( 'wpseo_social' );
		return is_array( $yoast ) && ( ! empty( $yoast['facebook_site'] ) || ! empty( $yoast['other_social_urls'] ) || ! empty( $yoast['twitter_site'] ) );
	}

	/**
	 * Whether the search engines are asked not to index a post (site setting or an SEO plugin).
	 *
	 * @param int $id Post id.
	 */
	public static function post_noindex( $id ) {
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			return true;
		}
		if ( '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rm = get_post_meta( $id, 'rank_math_robots', true );
		if ( is_array( $rm ) && in_array( 'noindex', $rm, true ) ) {
			return true;
		}
		return 'yes' === get_post_meta( $id, '_seopress_robots_index', true );
	}

	/**
	 * The post's language as a locale (WPML, Polylang, else the site's).
	 *
	 * @param int $id Post id.
	 */
	public static function post_locale( $id ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$l = pll_get_post_language( $id, 'locale' );
			if ( $l ) {
				return $l;
			}
		}
		$wpml = apply_filters( 'wpml_post_language_details', null, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter
		if ( is_array( $wpml ) && ! empty( $wpml['locale'] ) ) {
			return $wpml['locale'];
		}
		return get_locale();
	}

	/**
	 * The robots.txt verdict for a path: which AI search bots are disallowed.
	 *
	 * @param string $robots robots.txt.
	 * @param string $path Path.
	 * @return string[] Blocked tokens.
	 */
	public static function robots_blocked( $robots, $path ) {
		$out = array();
		foreach ( self::SEARCH_TOKENS as $t ) {
			if ( ! GetReport_Bots::robots_allows( $robots, $t, $path ) ) {
				$out[] = $t;
			}
		}
		return $out;
	}

	/**
	 * A post's content rendered as on the front end, so shortcodes and blocks give real HTML.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function rendered( $post ) {
		$saved           = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below
		setup_postdata( $post );
		$html            = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter
		$GLOBALS['post'] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( $saved ) {
			setup_postdata( $saved );
		} else {
			wp_reset_postdata();
		}
		return $html;
	}

	/**
	 * The analysis input for a post.
	 *
	 * @param WP_Post         $post Post.
	 * @param array           $facts Site facts.
	 * @param float|null|bool $nojs Share of words missing without JavaScript (sampled posts), null when unknown.
	 * @return array
	 */
	public static function doc( $post, $facts, $nojs = null ) {
		$html    = self::rendered( $post );
		$path    = (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
		$blocked = self::robots_blocked( (string) ( $facts['robots'] ?? '' ), '' === $path ? '/' : $path );
		$site    = $facts;
		unset( $site['robots'] );
		$site['robots_blocked'] = (bool) $blocked;
		$site['robots_detail']  = implode( ', ', $blocked );
		if ( ! in_array( $post->post_type, (array) GetReport_Plugin::setting( 'author_types' ), true ) ) {
			unset( $site['shows_author'] );
		}
		return array(
			'html'         => $html,
			'title'        => get_the_title( $post ),
			'slug'         => $post->post_name,
			'question'     => (string) get_post_meta( $post->ID, '_gr_question', true ),
			'lang'         => self::post_locale( $post->ID ),
			'post_type'    => $post->post_type,
			'modified'     => strtotime( $post->post_modified_gmt . ' UTC' ),
			'now'          => time(),
			'stale_months' => (int) GetReport_Plugin::setting( 'stale_months' ),
			'noindex'      => self::post_noindex( $post->ID ),
			'nojs_missing' => is_float( $nojs ) ? $nojs : null,
			'site'         => $site,
		);
	}

	/**
	 * Audits one post and stores the result.
	 *
	 * @param WP_Post         $post Post.
	 * @param array           $facts Site facts.
	 * @param float|null|bool $nojs Loopback result for a sampled post (float, or null if unknown); false when not sampled.
	 * @return array Analysis.
	 */
	public static function audit_post( $post, $facts, $nojs ) {
		global $wpdb;
		$doc = self::doc( $post, $facts, $nojs );
		$r   = GetReport_Analyzer::analyze( $doc );
		// Not sampled this time: keep what an earlier loopback found.
		if ( false === $nojs ) {
			$old = self::row( $post->ID );
			if ( $old && in_array( 'nojs-main-content-missing', $old['fails'], true ) ) {
				$r['fails'][] = 'nojs-main-content-missing';
			}
		}
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			GetReport_Db::table( 'audit' ),
			array(
				'post_id'    => $post->ID,
				'lang'       => substr( (string) $doc['lang'], 0, 12 ),
				'score'      => $r['score'],
				'subs'       => wp_json_encode( $r['subs'] ),
				'check_ids'  => wp_json_encode(
					array(
						'f' => array_values( array_unique( $r['fails'] ) ),
						'd' => $r['details'],
						'q' => $r['quotability'],
					)
				),
				'words'      => $r['words'],
				'audited_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%d', '%s' )
		);
		return $r;
	}

	// ---- Queries ----

	/**
	 * Decodes a stored row.
	 *
	 * @param array $r Row.
	 */
	private static function decode( $r ) {
		$c            = json_decode( (string) $r['check_ids'], true );
		$r['subs']    = json_decode( (string) $r['subs'], true );
		$r['fails']   = is_array( $c ) ? ( $c['f'] ?? array() ) : array();
		$r['details'] = is_array( $c ) ? ( $c['d'] ?? array() ) : array();
		$r['quote']   = is_array( $c ) ? (int) ( $c['q'] ?? 0 ) : 0;
		$r['score']   = (int) $r['score'];
		$r['post_id'] = (int) $r['post_id'];
		return $r;
	}

	/**
	 * One post's stored result, or null.
	 *
	 * @param int $post_id Post id.
	 */
	public static function row( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', GetReport_Db::table( 'audit' ), $post_id ), ARRAY_A );
		return $r ? self::decode( $r ) : null;
	}

	/**
	 * Audited posts for the results table.
	 *
	 * @param string $filter worst | stale | nojs | answer | all.
	 * @param int    $page 1-based page.
	 * @param int    $per Rows per page.
	 * @return array{rows:array, total:int}
	 */
	public static function rows( $filter, $page = 1, $per = 25 ) {
		global $wpdb;
		$t    = GetReport_Db::table( 'audit' );
		$map  = array(
			'stale'  => 'stale-content',
			'nojs'   => 'nojs-main-content-missing',
			'answer' => 'answer-not-first-third',
		);
		$like = isset( $map[ $filter ] ) ? '%' . $wpdb->esc_like( '"' . $map[ $filter ] . '"' ) . '%' : '%';
		$off  = max( 0, $page - 1 ) * $per;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i a JOIN %i p ON p.ID = a.post_id WHERE a.check_ids LIKE %s AND p.post_status = 'publish'", $t, $wpdb->posts, $like ) );
		if ( 'all' === $filter ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.post_title, p.post_type, p.post_modified FROM %i a JOIN %i p ON p.ID = a.post_id WHERE a.check_ids LIKE %s AND p.post_status = 'publish' ORDER BY p.post_modified DESC LIMIT %d OFFSET %d", $t, $wpdb->posts, $like, $per, $off ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.post_title, p.post_type, p.post_modified FROM %i a JOIN %i p ON p.ID = a.post_id WHERE a.check_ids LIKE %s AND p.post_status = 'publish' ORDER BY a.score ASC, p.post_modified ASC LIMIT %d OFFSET %d", $t, $wpdb->posts, $like, $per, $off ), ARRAY_A );
		}
		// phpcs:enable
		return array(
			'rows'  => array_map( array( __CLASS__, 'decode' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Site summary: mean score and sub-scores, posts audited, and how many posts fail each check.
	 *
	 * @return array{posts:int, score:int|null, subs:array<string, int|null>, fails:array<string, int>, quote:int|null}
	 */
	public static function summary() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.score, a.subs, a.check_ids FROM %i a JOIN %i p ON p.ID = a.post_id WHERE p.post_status = 'publish'", GetReport_Db::table( 'audit' ), $wpdb->posts ), ARRAY_A );
		$n    = count( (array) $rows );
		if ( ! $n ) {
			return array(
				'posts' => 0,
				'score' => null,
				'subs'  => array(),
				'fails' => array(),
				'quote' => null,
			);
		}
		$score = 0;
		$quote = 0;
		$subs  = array();
		$cnt   = array();
		$fails = array();
		foreach ( $rows as $r ) {
			$d      = self::decode( $r + array( 'post_id' => 0 ) );
			$score += $d['score'];
			$quote += $d['quote'];
			foreach ( (array) $d['subs'] as $k => $v ) {
				if ( null !== $v ) {
					$subs[ $k ] = ( $subs[ $k ] ?? 0 ) + $v;
					$cnt[ $k ]  = ( $cnt[ $k ] ?? 0 ) + 1;
				}
			}
			foreach ( $d['fails'] as $id ) {
				$fails[ $id ] = ( $fails[ $id ] ?? 0 ) + 1;
			}
		}
		$avg = array();
		foreach ( GetReport_Registry::subscores() as $k => $unused ) {
			$avg[ $k ] = isset( $subs[ $k ] ) ? (int) round( $subs[ $k ] / $cnt[ $k ] ) : null;
		}
		arsort( $fails );
		return array(
			'posts' => $n,
			'score' => (int) round( $score / $n ),
			'subs'  => $avg,
			'fails' => $fails,
			'quote' => (int) round( $quote / $n ),
		);
	}
}
