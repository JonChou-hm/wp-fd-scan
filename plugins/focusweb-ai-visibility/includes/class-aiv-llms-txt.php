<?php
/**
 * Dynamic /llms.txt generation.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Llms_Txt {

	const QUERY_VAR         = 'focuaivi_llms_txt';
	const TRANSIENT         = 'focuaivi_llms_txt_cache';
	const ENTRIES_TRANSIENT = 'focuaivi_llms_entries_cache';
	const LANGUAGES_OPTION  = 'focuaivi_llms_languages';
	const META_LANGUAGE     = '_focuaivi_language';
	const NONCE             = 'focuaivi_llms_language';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ) );
		add_filter( 'redirect_canonical', array( __CLASS__, 'skip_canonical_redirect' ), 10, 2 );

		// Invalidate cache when content changes.
		add_action( 'save_post', array( __CLASS__, 'flush_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_cache' ) );

		// SEO plugins and REST/MCP tools often write noindex/description meta
		// without firing save_post, so also watch the meta itself, and
		// visibility changes (password / status) made without a full save.
		add_action( 'added_post_meta', array( __CLASS__, 'maybe_flush_on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'maybe_flush_on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'maybe_flush_on_meta' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'maybe_flush_on_visibility_change' ), 10, 3 );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_language_metabox' ) );
			add_action( 'save_post', array( __CLASS__, 'save_language_metabox' ), 10, 2 );
		}
	}

	/**
	 * Post meta keys that change what llms.txt lists or says about a post.
	 *
	 * @return string[]
	 */
	private static function watched_meta_keys() {
		return array(
			'_yoast_wpseo_meta-robots-noindex',
			'_yoast_wpseo_metadesc',
			'_yoast_wpseo_title',
			'rank_math_robots',
			'rank_math_description',
			'rank_math_title',
			'_aioseo_description',
			'_aioseo_title',
			'_seopress_robots_index',
			self::META_LANGUAGE,
		);
	}

	/**
	 * Flush the cache when a watched SEO meta key is added/updated/deleted.
	 *
	 * @param int|int[] $meta_id  Meta ID(s) (unused).
	 * @param int       $post_id  Post ID (unused).
	 * @param string    $meta_key Meta key.
	 */
	public static function maybe_flush_on_meta( $meta_id, $post_id, $meta_key ) {
		if ( in_array( $meta_key, self::watched_meta_keys(), true ) ) {
			self::flush_cache();
		}
	}

	/**
	 * Flush the cache when a post's password or status changes.
	 *
	 * @param int     $post_id     Post ID (unused).
	 * @param WP_Post $post_after  Post after the update.
	 * @param WP_Post $post_before Post before the update.
	 */
	public static function maybe_flush_on_visibility_change( $post_id, $post_after, $post_before ) {
		if ( $post_after->post_password !== $post_before->post_password || $post_after->post_status !== $post_before->post_status ) {
			self::flush_cache();
		}
	}

	public static function add_rewrite_rule() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public static function register_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Keep /llms.txt at exactly /llms.txt. WordPress's canonical-redirect
	 * logic would otherwise 301 it to /llms.txt/ (adding a trailing slash on
	 * sites whose permalinks use one), but the llms.txt convention — and
	 * crawlers that don't follow redirects — expect the slash-less URL.
	 *
	 * @param string|false $redirect_url  Proposed redirect URL.
	 * @param string       $requested_url Requested URL (unused).
	 * @return string|false False to cancel the redirect for llms.txt requests.
	 */
	public static function skip_canonical_redirect( $redirect_url, $requested_url = '' ) {
		if ( '1' === get_query_var( self::QUERY_VAR ) ) {
			return false;
		}
		return $redirect_url;
	}

	public static function flush_cache() {
		delete_transient( self::TRANSIENT );
		delete_transient( self::ENTRIES_TRANSIENT );
	}

	/**
	 * Rebuild llms.txt right now and refresh the cache with the result —
	 * for the admin "Regenerate" button, so site changes show up immediately
	 * instead of when the 12-hour cache next expires.
	 *
	 * The rebuild is triggered through a real front-end request to /llms.txt
	 * where possible: page builders (Elementor etc.) only render their
	 * content on the front end, so building inside wp-admin could describe
	 * the same page differently. If that request can't be made (loopback
	 * blocked), it falls back to building in-process.
	 *
	 * @return string The freshly built llms.txt body.
	 */
	public static function regenerate() {
		self::flush_cache();

		wp_remote_get(
			add_query_arg( 'focuaivi_regen', wp_rand( 1000, 999999 ), home_url( '/llms.txt' ) ),
			array(
				'timeout'    => 30,
				'sslverify'  => false,
				'user-agent' => 'FOCUAIVI-Regenerate/' . FOCUAIVI_VERSION,
			)
		);

		$output = get_transient( self::TRANSIENT );
		if ( false === $output ) {
			$output = self::build();
			set_transient( self::TRANSIENT, $output, 12 * HOUR_IN_SECONDS );
		}
		return $output;
	}

	public static function maybe_render() {
		if ( '1' !== get_query_var( self::QUERY_VAR ) ) {
			return;
		}

		// Analytics: log every llms.txt read (known AI bot, or 'other') — but
		// not the plugin's own "Regenerate" request.
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( 0 !== strpos( $user_agent, 'FOCUAIVI-Regenerate/' ) ) {
			$bot = FOCUAIVI_Agent_Log::current_bot();
			FOCUAIVI_Agent_Log::log( 'llms', '' !== $bot ? $bot : 'other', '/llms.txt' );
		}

		// Monitor only: the request is recorded above, but the file is not
		// published — answer like a site without llms.txt.
		if ( FOCUAIVI_Mode::is_monitor() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		$output = get_transient( self::TRANSIENT );
		if ( false === $output ) {
			$output = self::build();
			set_transient( self::TRANSIENT, $output, 12 * HOUR_IN_SECONDS );
		}

		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		// An explicit, short lifetime: without it some hosts and CDNs add a
		// 30-day max-age to .txt responses, so crawlers would keep a stale copy
		// long after the file was regenerated.
		$max_age = (int) apply_filters( 'focuaivi_llms_txt_max_age', HOUR_IN_SECONDS );
		header( 'Cache-Control: public, max-age=' . max( 0, $max_age ) );
		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text, self-generated.
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * llms.txt settings, parsed.
	 *
	 * @return array{strip_site_suffix:bool,suffix_map:array<string,string>,pair_map:array<string,string>}
	 */
	public static function settings() {
		$s = get_option( FOCUAIVI_Schema::OPTION, array() );
		return array(
			'strip_site_suffix' => ! isset( $s['llms_strip_site_suffix'] ) || ! empty( $s['llms_strip_site_suffix'] ),
			'suffix_map'        => self::parse_map( isset( $s['llms_lang_suffixes'] ) ? $s['llms_lang_suffixes'] : '', true ),
			'pair_map'          => self::parse_map( isset( $s['llms_slug_pairs'] ) ? $s['llms_slug_pairs'] : '', false ),
		);
	}

	/**
	 * Parse "left=right" lines (blank lines and # comments ignored).
	 *
	 * @param string $text          Multi-line text.
	 * @param bool   $right_is_lang Whether the right-hand side must be a language code.
	 * @return array<string,string> Lower-cased left => right.
	 */
	public static function parse_map( $text, $right_is_lang ) {
		$map = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] || false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $left, $right ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( $right_is_lang ) {
				$right = self::normalize_language_code( $right );
				$left  = strtolower( $left );
			} else {
				$left  = strtolower( trim( $left, '/ ' ) );
				$right = strtolower( trim( $right, '/ ' ) );
			}
			if ( '' === $left || '' === $right || preg_match( '/\s/', $left . $right ) ) {
				continue;
			}
			$map[ $left ] = $right;
		}
		return $map;
	}

	/**
	 * Re-serialise a settings textarea to only its valid "left=right" lines.
	 *
	 * @param string $text          Raw textarea text.
	 * @param bool   $right_is_lang See parse_map().
	 * @return string
	 */
	public static function sanitize_map_text( $text, $right_is_lang ) {
		$lines = array();
		foreach ( self::parse_map( $text, $right_is_lang ) as $left => $right ) {
			$lines[] = $left . '=' . $right;
		}
		return implode( "\n", $lines );
	}

	/* ------------------------------------------------------------------ */
	/* Build                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Build the llms.txt body (markdown, per the llms.txt convention).
	 *
	 * @return string
	 */
	private static function build() {
		$data = self::gather( true );
		set_transient( self::ENTRIES_TRANSIENT, $data, 12 * HOUR_IN_SECONDS );
		update_option( self::LANGUAGES_OPTION, array_values( $data['languages'] ), false );

		$languages = $data['languages'];

		$lines   = array();
		$lines[] = '# ' . get_bloginfo( 'name' );
		$lines[] = '';

		$description = get_bloginfo( 'description' );
		if ( $description ) {
			$lines[] = '> ' . $description;
			$lines[] = '';
		}

		if ( count( $languages ) > 1 ) {
			$labels = array();
			foreach ( $languages as $language ) {
				$labels[] = sprintf( '%s (%s)', $language['name'], $language['code'] );
			}
			$lines[] = 'Site languages: ' . implode( ', ', $labels );
		} else {
			$lines[] = sprintf( 'Site language: %s', get_bloginfo( 'language' ) );
		}
		$lines[] = sprintf( 'Agent endpoint (read-only JSON): %s', esc_url_raw( rest_url( 'focusweb-ai-visibility/v1/site-info' ) ) );
		$lines[] = '';

		$lines = array_merge(
			$lines,
			self::section_lines( 'Key pages', $data['pages'], $languages ),
			self::section_lines( 'Recent content', $data['posts'], $languages )
		);

		/**
		 * Filter the generated llms.txt lines.
		 * Pro adds: WooCommerce catalog sections, custom post types.
		 *
		 * @param string[] $lines
		 */
		$lines = apply_filters( 'focuaivi_llms_txt_lines', $lines );

		// wpdb refuses to store invalid UTF-8, which would leave the cache empty
		// and make every request rebuild the file; strip any stray bytes.
		return wp_check_invalid_utf8( implode( "\n", $lines ) . "\n", true );
	}

	/**
	 * What the settings page needs to show and to give relevant examples:
	 * the languages found the last time llms.txt was built, and an example
	 * suffix/code drawn from the first non-default one (a generic French
	 * example until something has been detected).
	 *
	 * @return array{languages:array<int,array{code:string,name:string,default:bool}>,suffix:string,code:string}
	 */
	public static function settings_examples() {
		$languages = get_option( self::LANGUAGES_OPTION, array() );
		$languages = is_array( $languages ) ? $languages : array();

		$code = 'fr';
		foreach ( $languages as $language ) {
			if ( empty( $language['default'] ) && ! empty( $language['code'] ) ) {
				$code = $language['code'];
				break;
			}
		}

		return array(
			'languages' => $languages,
			'suffix'    => '-' . self::language_key( $code ),
			'code'      => self::language_key( $code ),
		);
	}

	/**
	 * Structured entries (and languages) behind llms.txt, for the REST
	 * endpoint: from the cache when llms.txt has been built, otherwise
	 * computed without descriptions (they need page-builder rendering,
	 * which only works on a front-end request, and the endpoint doesn't
	 * expose them anyway).
	 *
	 * @return array{languages:array,pages:array,posts:array}
	 */
	public static function get_entries() {
		$data = get_transient( self::ENTRIES_TRANSIENT );
		if ( is_array( $data ) && isset( $data['languages'], $data['pages'], $data['posts'] ) ) {
			return $data;
		}
		return self::gather( false );
	}

	/**
	 * Per-page language and translation data for the agent JSON endpoint.
	 *
	 * @return array{languages:array,entries:array}
	 */
	public static function entries_for_api() {
		$data    = self::get_entries();
		$entries = array();
		foreach ( array( 'page' => $data['pages'], 'post' => $data['posts'] ) as $type => $list ) {
			foreach ( $list as $entry ) {
				$entries[] = array(
					'id'           => $entry['id'],
					'type'         => $type,
					'url'          => $entry['url'],
					'title'        => $entry['title'],
					'language'     => $entry['language'],
					'translations' => $entry['translations'],
				);
			}
		}
		return array(
			'languages' => array_values( $data['languages'] ),
			'entries'   => $entries,
		);
	}

	/**
	 * Select the pages/posts to list and compute everything llms.txt says
	 * about them.
	 *
	 * @param bool $with_descriptions Whether to compute descriptions (can render page-builder content).
	 * @return array{languages:array<string,array>,pages:array,posts:array}
	 */
	private static function gather( $with_descriptions ) {
		$cfg = self::settings();

		// Key pages. get_pages() has no server-side exclusion, so fetch the
		// full ordered list and take the first 20 that aren't excluded —
		// that way excluding pages doesn't shrink the list below 20.
		$pages = array();
		foreach ( get_pages(
			array(
				'sort_column' => 'menu_order',
				'post_status' => 'publish',
			)
		) as $candidate ) {
			if ( self::is_excluded( $candidate ) ) {
				continue;
			}
			$pages[] = $candidate;
			if ( count( $pages ) >= 20 ) {
				break;
			}
		}

		// Recent posts: page through results until 30 non-excluded posts are
		// found (capped, so a site with mostly-noindexed posts can't make
		// this loop unbounded).
		$posts  = array();
		$offset = 0;
		$batch  = 30;
		while ( count( $posts ) < 30 && $offset < 300 ) {
			$candidates = get_posts(
				array(
					'numberposts'  => $batch,
					'offset'       => $offset,
					'post_status'  => 'publish',
					'has_password' => false,
				)
			);
			if ( empty( $candidates ) ) {
				break;
			}
			foreach ( $candidates as $candidate ) {
				if ( self::is_excluded( $candidate ) ) {
					continue;
				}
				$posts[] = $candidate;
				if ( count( $posts ) >= 30 ) {
					break;
				}
			}
			if ( count( $candidates ) < $batch ) {
				break;
			}
			$offset += $batch;
		}

		// Detect every entry's language first: the set of languages in use
		// decides what else we can infer below.
		$all       = array_merge( $pages, $posts );
		$detected  = array();
		foreach ( $all as $candidate ) {
			$detected[ $candidate->ID ] = self::detect_language( $candidate, $cfg );
		}

		// Languages in use: the site's own first, then in order of appearance.
		$default   = self::site_language();
		$languages = array(
			self::language_key( $default ) => array(
				'code'    => $default,
				'name'    => self::language_name( $default ),
				'default' => true,
			),
		);
		foreach ( $detected as $code ) {
			$key = self::language_key( $code );
			if ( ! isset( $languages[ $key ] ) ) {
				$languages[ $key ] = array(
					'code'    => $code,
					'name'    => self::language_name( $code ),
					'default' => false,
				);
			}
		}

		// Every non-default language also acts as a slug suffix ("-fr"), so
		// about / about-hy are paired and "HOME-hy" is titled "Home" even
		// when no suffix rule was configured. Configured rules win.
		foreach ( $languages as $key => $language ) {
			if ( ! $language['default'] && ! isset( $cfg['suffix_map'][ '-' . $key ] ) ) {
				$cfg['suffix_map'][ '-' . $key ] = $language['code'];
			}
		}

		$page_entries = array();
		foreach ( $pages as $page ) {
			$page_entries[] = self::make_entry( $page, $cfg, $with_descriptions, $detected[ $page->ID ] );
		}
		$post_entries = array();
		foreach ( $posts as $post ) {
			$post_entries[] = self::make_entry( $post, $cfg, $with_descriptions, $detected[ $post->ID ] );
		}

		return array(
			'languages' => $languages,
			'pages'     => $page_entries,
			'posts'     => $post_entries,
		);
	}

	/**
	 * Everything llms.txt (and the REST endpoint) reports about one post.
	 *
	 * @param WP_Post $post              Post.
	 * @param array   $cfg               From self::settings(), plus implicit language suffixes.
	 * @param bool    $with_descriptions Whether to compute the description.
	 * @param string  $language          The post's detected language code.
	 * @return array
	 */
	private static function make_entry( $post, $cfg, $with_descriptions, $language ) {
		return array(
			'id'           => (int) $post->ID,
			'title'        => self::entry_title( $post, $cfg ),
			'url'          => get_permalink( $post ),
			'description'  => $with_descriptions ? self::entry_description( $post, $language ) : '',
			'language'     => $language,
			'translations' => self::find_translations( $post, $cfg, $language ),
		);
	}

	/**
	 * Markdown lines for one list (Key pages / Recent content), split into
	 * one section per language when the list contains more than one.
	 *
	 * @param string $heading   Section heading.
	 * @param array  $entries   Entries from gather().
	 * @param array  $languages Languages from gather(), keyed by language key.
	 * @return string[]
	 */
	private static function section_lines( $heading, $entries, $languages ) {
		if ( empty( $entries ) ) {
			return array();
		}

		$groups = array();
		foreach ( $entries as $entry ) {
			$groups[ self::language_key( $entry['language'] ) ][] = $entry;
		}

		$ordered = array();
		foreach ( $languages as $key => $language ) {
			if ( isset( $groups[ $key ] ) ) {
				$ordered[ $key ] = $groups[ $key ];
			}
		}

		$split = count( $ordered ) > 1;
		$lines = array();
		foreach ( $ordered as $key => $group ) {
			$lines[] = $split ? sprintf( '## %s (%s)', $heading, $languages[ $key ]['name'] ) : '## ' . $heading;
			$lines[] = '';
			foreach ( $group as $entry ) {
				$lines[] = self::entry_line( $entry );
			}
			$lines[] = '';
		}
		return $lines;
	}

	/**
	 * One list line: "- [Title](url): description · Other language: url".
	 *
	 * @param array $entry Entry from make_entry().
	 * @return string
	 */
	private static function entry_line( $entry ) {
		$line = sprintf( '- [%s](%s)', self::clean( $entry['title'] ), $entry['url'] );
		if ( '' !== $entry['description'] ) {
			$line .= ': ' . $entry['description'];
		}
		if ( ! empty( $entry['translations'] ) ) {
			$urls  = array_column( $entry['translations'], 'url' );
			$line .= ( 1 === count( $urls ) ? ' · Other language: ' : ' · Other languages: ' ) . implode( ', ', $urls );
		}
		return $line;
	}

	private static function clean( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		return str_replace( array( "\r", "\n", '[', ']' ), array( ' ', ' ', '(', ')' ), $text );
	}

	/* ------------------------------------------------------------------ */
	/* Descriptions                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Kept for callers outside this class (the Insights export); the word
	 * budget it used to take no longer applies — see entry_description().
	 *
	 * @param WP_Post $post  Post.
	 * @param int     $words Unused.
	 * @return string
	 */
	public static function description_for( $post, $words = 25 ) {
		return self::entry_description( $post );
	}

	/**
	 * One description per entry, from the first source that has one — never
	 * combined:
	 *   1. the SEO plugin's meta description (Yoast, else Rank Math, else
	 *      AIOSEO), with its template variables resolved;
	 *   2. else the post's manual excerpt;
	 *   3. else an auto excerpt (~160 characters) from the rendered content.
	 * A meta description in a different script from the page's language
	 * (e.g. an English description copied onto a French page) is skipped,
	 * so the page falls through to its own excerpt.
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $language Language code of the post ('' = detect).
	 * @return string
	 */
	public static function entry_description( $post, $language = '' ) {
		if ( '' !== (string) $post->post_password ) {
			return '';
		}
		if ( '' === $language ) {
			$language = self::detect_language( $post, self::settings() );
		}

		$meta = self::seo_text( $post, 'description' );
		if ( '' !== $meta && ! self::script_mismatch( $meta, $post, $language ) ) {
			return self::clean( $meta );
		}

		if ( '' !== trim( (string) $post->post_excerpt ) ) {
			$excerpt = self::plain_text( $post->post_excerpt );
			if ( '' !== $excerpt ) {
				return self::clean( self::truncate_chars( $excerpt, 500 ) );
			}
		}

		return self::clean( self::auto_excerpt( $post ) );
	}

	/**
	 * ~160-character excerpt from the post's rendered content, falling back
	 * to its raw content when rendering yields no text.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function auto_excerpt( $post ) {
		$text = self::plain_text( self::render_content( $post ) );
		if ( '' === $text ) {
			$text = self::plain_text( $post->post_content );
		}
		return self::truncate_chars( $text, 160 );
	}

	/**
	 * The post's content passed through the the_content filters (shortcodes,
	 * blocks, page builders), as it would be on the front end.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function render_content( $post ) {
		$previous = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;

		try {
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below; the_content filters rely on it.
			setup_postdata( $post );
			$html = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter, applied on purpose to render the page as visitors see it.
		} catch ( \Throwable $e ) {
			$html = '';
		}

		$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the original.
		if ( is_object( $previous ) ) {
			setup_postdata( $previous );
		}

		return $html;
	}

	/**
	 * An SEO plugin's title or description for a post, with template
	 * variables (%%sitename%% etc.) resolved. First of Yoast, Rank Math,
	 * AIOSEO that has a usable value.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $what 'title' | 'description'.
	 * @return string '' when none.
	 */
	private static function seo_text( $post, $what ) {
		$keys = ( 'title' === $what )
			? array(
				'yoast'     => '_yoast_wpseo_title',
				'rank_math' => 'rank_math_title',
				'aioseo'    => '_aioseo_title',
			)
			: array(
				'yoast'     => '_yoast_wpseo_metadesc',
				'rank_math' => 'rank_math_description',
				'aioseo'    => '_aioseo_description',
			);

		foreach ( $keys as $engine => $key ) {
			$raw = get_post_meta( $post->ID, $key, true );
			$raw = is_string( $raw ) ? trim( $raw ) : '';
			if ( '' === $raw ) {
				continue;
			}

			if ( 'yoast' === $engine && function_exists( 'wpseo_replace_vars' ) ) {
				$raw = wpseo_replace_vars( $raw, $post );
			} elseif ( 'rank_math' === $engine && class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'replace_vars' ) ) {
				$raw = \RankMath\Helper::replace_vars( $raw, $post );
			}

			$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $raw ), ENT_QUOTES, 'UTF-8' ) ) );

			// Template variables that couldn't be resolved (e.g. the SEO plugin
			// that owns them isn't loaded) make the value unusable.
			if ( '' === $text || preg_match( '/%%[a-z_0-9()\-]+%%|%[a-z_]+%(?![\p{L}\p{N}])/iu', $text ) ) {
				continue;
			}
			return $text;
		}

		return '';
	}

	/**
	 * Whether a meta description is in a different writing system from the
	 * page it describes (e.g. an English description copied onto a French
	 * page). Judged against the page's own text; only when that text is
	 * unavailable is a non-default language's usual script used — never for
	 * pages in the site's own language, so a description is never discarded
	 * on a guess.
	 *
	 * @param string  $meta     Meta description.
	 * @param WP_Post $post     Post.
	 * @param string  $language The post's language code.
	 * @return bool
	 */
	private static function script_mismatch( $meta, $post, $language ) {
		$meta_script = self::dominant_script( $meta );
		if ( '' === $meta_script ) {
			return false;
		}

		$page_script = self::dominant_script( self::reference_text( $post ) );
		if ( '' === $page_script && self::language_key( $language ) !== self::language_key( self::site_language() ) ) {
			$page_script = self::language_script( $language );
		}

		return '' !== $page_script && $page_script !== $meta_script;
	}

	/* ------------------------------------------------------------------ */
	/* Titles                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Title for an entry: the SEO plugin's title if set (optionally minus a
	 * trailing " - Site Name"), else a cleaned version of the post title
	 * (entities decoded, language suffix removed, ALL-CAPS → Title Case).
	 *
	 * @param WP_Post    $post Post.
	 * @param array|null $cfg  From self::settings(), or null to load.
	 * @return string
	 */
	public static function entry_title( $post, $cfg = null ) {
		if ( null === $cfg ) {
			$cfg = self::settings();
		}

		$seo = self::seo_text( $post, 'title' );
		if ( '' !== $seo ) {
			if ( $cfg['strip_site_suffix'] ) {
				$seo = self::strip_site_suffix( $seo );
			}
			if ( '' !== $seo ) {
				return self::shorten_title( $seo, $post, $cfg );
			}
		}

		return self::clean_post_title( $post->post_title, $cfg );
	}

	/**
	 * Keep an SEO title short enough to be a useful link label. SEO titles are
	 * often stuffed with keywords ("CRM | Customer management - CRM | Zoho CRM
	 * | …"). Over the limit, prefer the page's own title when that is shorter;
	 * otherwise cut at the last separator that still leaves a meaningful label.
	 *
	 * @param string  $title SEO title (site suffix already removed).
	 * @param WP_Post $post  Post.
	 * @param array   $cfg   From self::settings().
	 * @return string
	 */
	private static function shorten_title( $title, $post, $cfg ) {
		$limit = (int) apply_filters( 'focuaivi_llms_title_max_chars', 70 );
		if ( $limit < 20 || mb_strlen( $title ) <= $limit ) {
			return $title;
		}

		$own = self::clean_post_title( $post->post_title, $cfg );
		if ( '' !== $own && mb_strlen( $own ) < mb_strlen( $title ) ) {
			return $own;
		}

		$head = mb_substr( $title, 0, $limit + 1 );
		if ( preg_match( '/^(.{15,})\s+[|\-\x{2013}\x{2014}\x{00B7}\x{2022}]\s+/us', $head, $m ) ) {
			return trim( $m[1] );
		}

		return $title;
	}

	/**
	 * Remove a trailing separator + site name ("About - My Site" → "About").
	 * A title that is only the site name is left alone.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function strip_site_suffix( $title ) {
		$site = trim( html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $site ) {
			return $title;
		}
		$stripped = preg_replace( '/\s*[-\x{2013}\x{2014}|\x{00B7}\x{2022}:\/]\s*' . preg_quote( $site, '/' ) . '\s*$/iu', '', $title );
		return ( null !== $stripped && '' !== trim( $stripped ) ) ? trim( $stripped ) : $title;
	}

	/**
	 * Clean an internal post title for display.
	 *
	 * @param string $title Raw post_title.
	 * @param array  $cfg   From self::settings().
	 * @return string
	 */
	private static function clean_post_title( $title, $cfg ) {
		$title = html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' );
		$title = trim( (string) preg_replace( '/\s+/u', ' ', $title ) );

		// Trailing language suffix: "-fr", " fr", " (fr)".
		$tokens = array();
		foreach ( $cfg['suffix_map'] as $suffix => $code ) {
			$tokens[] = trim( $suffix, '-_ ' );
			$tokens[] = self::language_key( $code );
		}
		$tokens = array_filter( array_unique( $tokens ) );
		if ( $tokens ) {
			$pattern = '/(?:[\s\-\x{2013}\x{2014}_]+|\s*\()(?:' . implode( '|', array_map( 'preg_quote', $tokens, array_fill( 0, count( $tokens ), '/' ) ) ) . ')\)?$/iu';
			$without = preg_replace( $pattern, '', $title );
			if ( null !== $without && '' !== trim( $without ) ) {
				$title = trim( $without );
			}
		}

		// ALL-CAPS (whole title) → Title Case; short acronyms are left alone.
		if ( preg_match_all( '/\p{L}/u', $title ) >= 4 && self::upper( $title ) === $title && self::lower( $title ) !== $title ) {
			$title = self::title_case( self::lower( $title ) );
		}

		return $title;
	}

	/* ------------------------------------------------------------------ */
	/* Languages                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Normalise a language/locale code to "xx" or "xx-YY"; '' if invalid.
	 *
	 * @param string $code Code such as hy, he_IL, en-gb.
	 * @return string
	 */
	public static function normalize_language_code( $code ) {
		$code = str_replace( '_', '-', trim( (string) $code ) );
		if ( ! preg_match( '/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/', $code ) ) {
			return '';
		}
		$parts    = explode( '-', $code );
		$parts[0] = strtolower( $parts[0] );
		if ( isset( $parts[1] ) && 2 === strlen( $parts[1] ) ) {
			$parts[1] = strtoupper( $parts[1] );
		}
		return implode( '-', $parts );
	}

	/**
	 * Base language of a code ("en-GB" → "en"), used to group entries.
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	private static function language_key( $code ) {
		$parts = explode( '-', strtolower( str_replace( '_', '-', (string) $code ) ) );
		return $parts[0];
	}

	private static function site_language() {
		$language = self::normalize_language_code( get_bloginfo( 'language' ) );
		return '' !== $language ? $language : 'en';
	}

	/**
	 * Language of a post, in priority order: Polylang / WPML, the per-post
	 * override, the slug-suffix map from settings, the site language.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $cfg  From self::settings().
	 * @return string Language code.
	 */
	public static function detect_language( $post, $cfg ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$code = self::normalize_language_code( (string) pll_get_post_language( $post->ID, 'locale' ) );
			if ( '' !== $code ) {
				return $code;
			}
		}

		$wpml = apply_filters( 'wpml_post_language_details', null, $post->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API filter.
		if ( is_array( $wpml ) ) {
			$code = self::normalize_language_code( isset( $wpml['locale'] ) ? $wpml['locale'] : ( isset( $wpml['language_code'] ) ? $wpml['language_code'] : '' ) );
			if ( '' !== $code ) {
				return $code;
			}
		}

		$code = self::normalize_language_code( (string) get_post_meta( $post->ID, self::META_LANGUAGE, true ) );
		if ( '' !== $code ) {
			return $code;
		}

		$slug = strtolower( (string) $post->post_name );
		foreach ( $cfg['suffix_map'] as $suffix => $language ) {
			$length = strlen( $suffix );
			if ( strlen( $slug ) > $length && substr( $slug, -$length ) === $suffix ) {
				return $language;
			}
		}

		$inferred = self::infer_language_from_slug( $post );
		if ( '' === $inferred ) {
			$inferred = self::infer_language_from_script( $post );
		}
		if ( '' !== $inferred ) {
			return $inferred;
		}

		return self::site_language();
	}

	/**
	 * Language implied by a slug that ends in a language code ("about-fr",
	 * "kontakt-de", "news-ru"), for any language — but only with evidence,
	 * so ordinary slugs that merely end in two letters ("what-is-it") aren't
	 * misread. Evidence: the page's text is in that language's writing
	 * system (non-Latin languages), or a page exists whose slug is this one
	 * minus the suffix (its other-language counterpart).
	 *
	 * @param WP_Post $post Post.
	 * @return string Language code, or '' when there's no suffix or no evidence.
	 */
	private static function infer_language_from_slug( $post ) {
		if ( ! preg_match( '/^(.+)-([a-z]{2})$/', strtolower( (string) $post->post_name ), $match ) ) {
			return '';
		}
		list( , $base, $code ) = $match;

		if ( ! isset( self::language_names()[ $code ] ) || self::language_key( self::site_language() ) === $code ) {
			return '';
		}

		$expected = self::language_script( $code );
		if ( '' !== $expected && 'latin' !== $expected && self::dominant_script( self::reference_text( $post ) ) === $expected ) {
			return $code;
		}

		return self::lookup_by_slug( $base ) ? $code : '';
	}

	/**
	 * Language implied by the writing system of the page's own text, for
	 * scripts used by essentially one language (Armenian, Hebrew, Greek,
	 * Georgian, Thai), when it differs from the site's language. Lets a site
	 * with Armenian or Hebrew pages on an English-locale install group them correctly
	 * without any configuration. Ambiguous scripts (Cyrillic, Arabic, CJK,
	 * Indic) are not guessed.
	 *
	 * @param WP_Post $post Post.
	 * @return string Language code, or '' when it can't be told.
	 */
	private static function infer_language_from_script( $post ) {
		$by_script = array(
			'armenian' => 'hy',
			'hebrew'   => 'he',
			'greek'    => 'el',
			'georgian' => 'ka',
			'thai'     => 'th',
		);
		$script    = self::dominant_script( self::reference_text( $post ) );
		if ( ! isset( $by_script[ $script ] ) || self::language_key( self::site_language() ) === $by_script[ $script ] ) {
			return '';
		}
		return $by_script[ $script ];
	}

	/**
	 * The page's own text, cheaply: its SEO title, manual excerpt and the
	 * start of its raw content. Used only to tell which writing system the
	 * page is in; empty for pages whose text only exists once a page builder
	 * renders them.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function reference_text( $post ) {
		$parts = array(
			self::seo_text( $post, 'title' ),
			(string) $post->post_excerpt,
			self::plain_text( mb_substr( (string) $post->post_content, 0, 4000 ) ),
		);
		return trim( implode( ' ', array_filter( $parts ) ) );
	}

	/**
	 * English name for a language code (llms.txt is machine-facing, so
	 * these are deliberately not translated).
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	private static function language_name( $code ) {
		$names = self::language_names();
		$key   = self::language_key( $code );
		return isset( $names[ $key ] ) ? $names[ $key ] : strtoupper( $key );
	}

	/**
	 * Known two-letter language codes and their English names.
	 *
	 * @return array<string,string>
	 */
	private static function language_names() {
		return array(
			'en' => 'English',
			'he' => 'Hebrew',
			'ar' => 'Arabic',
			'hy' => 'Armenian',
			'ru' => 'Russian',
			'uk' => 'Ukrainian',
			'fr' => 'French',
			'de' => 'German',
			'es' => 'Spanish',
			'it' => 'Italian',
			'pt' => 'Portuguese',
			'nl' => 'Dutch',
			'sv' => 'Swedish',
			'nb' => 'Norwegian',
			'nn' => 'Norwegian',
			'no' => 'Norwegian',
			'da' => 'Danish',
			'fi' => 'Finnish',
			'pl' => 'Polish',
			'cs' => 'Czech',
			'sk' => 'Slovak',
			'hu' => 'Hungarian',
			'ro' => 'Romanian',
			'bg' => 'Bulgarian',
			'el' => 'Greek',
			'tr' => 'Turkish',
			'fa' => 'Persian',
			'hi' => 'Hindi',
			'bn' => 'Bengali',
			'ur' => 'Urdu',
			'th' => 'Thai',
			'vi' => 'Vietnamese',
			'id' => 'Indonesian',
			'ms' => 'Malay',
			'zh' => 'Chinese',
			'ja' => 'Japanese',
			'ko' => 'Korean',
			'ka' => 'Georgian',
			'az' => 'Azerbaijani',
			'kk' => 'Kazakh',
			'et' => 'Estonian',
			'lv' => 'Latvian',
			'lt' => 'Lithuanian',
			'sr' => 'Serbian',
			'hr' => 'Croatian',
			'sl' => 'Slovenian',
			'ca' => 'Catalan',
		);
	}

	/**
	 * Writing system a language is normally written in ('' = unknown).
	 *
	 * @param string $code Language code.
	 * @return string One of the names dominant_script() returns, or ''.
	 */
	private static function language_script( $code ) {
		$scripts = array(
			'hy' => 'armenian',
			'he' => 'hebrew',
			'ru' => 'cyrillic',
			'uk' => 'cyrillic',
			'bg' => 'cyrillic',
			'kk' => 'cyrillic',
			'ar' => 'arabic',
			'fa' => 'arabic',
			'ur' => 'arabic',
			'el' => 'greek',
			'ka' => 'georgian',
			'th' => 'thai',
			'zh' => 'cjk',
			'ja' => 'cjk',
			'ko' => 'cjk',
			'hi' => 'indic',
			'bn' => 'indic',
		);
		foreach ( array( 'en', 'fr', 'de', 'es', 'it', 'pt', 'nl', 'sv', 'nb', 'nn', 'no', 'da', 'fi', 'pl', 'cs', 'sk', 'hu', 'ro', 'tr', 'vi', 'id', 'ms', 'et', 'lv', 'lt', 'hr', 'sl', 'ca', 'az' ) as $latin ) {
			$scripts[ $latin ] = 'latin';
		}
		$key = self::language_key( $code );
		return isset( $scripts[ $key ] ) ? $scripts[ $key ] : '';
	}

	/**
	 * Equivalent pages in other languages: Polylang / WPML translations, the
	 * same slug with or without a configured language suffix, and the slug
	 * pairs from settings. Only published, non-excluded pages in a different
	 * language count.
	 *
	 * @param WP_Post $post     Post.
	 * @param array   $cfg      From self::settings().
	 * @param string  $language This post's language code.
	 * @return array<int,array{language:string,url:string}>
	 */
	private static function find_translations( $post, $cfg, $language ) {
		$found = array();
		$seen  = array( get_permalink( $post ) => true );
		$key   = self::language_key( $language );

		$add = function ( $other ) use ( &$found, &$seen, $post, $cfg, $key ) {
			if ( ! $other || (int) $other->ID === (int) $post->ID || 'publish' !== $other->post_status || self::is_excluded( $other ) ) {
				return;
			}
			$url = get_permalink( $other );
			if ( isset( $seen[ $url ] ) ) {
				return;
			}
			$other_language = self::detect_language( $other, $cfg );
			if ( self::language_key( $other_language ) === $key ) {
				return;
			}
			$seen[ $url ] = true;
			$found[]      = array(
				'language' => $other_language,
				'url'      => $url,
			);
		};

		if ( function_exists( 'pll_get_post_translations' ) ) {
			foreach ( (array) pll_get_post_translations( $post->ID ) as $translation_id ) {
				$add( get_post( $translation_id ) );
			}
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			foreach ( array_keys( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) ) as $code ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API filter.
				$translation_id = apply_filters( 'wpml_object_id', $post->ID, $post->post_type, false, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API filter.
				if ( $translation_id && (int) $translation_id !== (int) $post->ID ) {
					$add( get_post( $translation_id ) );
				}
			}
		}

		$slug = strtolower( (string) $post->post_name );
		foreach ( array_keys( $cfg['suffix_map'] ) as $suffix ) {
			$length = strlen( $suffix );
			if ( strlen( $slug ) > $length && substr( $slug, -$length ) === $suffix ) {
				$add( self::lookup_by_slug( substr( $slug, 0, -$length ) ) );
			} else {
				$add( self::lookup_by_slug( $slug . $suffix ) );
			}
		}

		$tokens = array( $slug );
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			$tokens[] = 'front';
		}
		foreach ( $cfg['pair_map'] as $a => $b ) {
			if ( in_array( $a, $tokens, true ) ) {
				$add( self::lookup_by_slug( $b ) );
			} elseif ( in_array( $b, $tokens, true ) ) {
				$add( self::lookup_by_slug( $a ) );
			}
		}

		return $found;
	}

	/**
	 * A published page/post by slug; the slug "front" means the static
	 * front page.
	 *
	 * @param string $slug Slug.
	 * @return WP_Post|null
	 */
	private static function lookup_by_slug( $slug ) {
		if ( 'front' === $slug ) {
			$front = ( 'page' === get_option( 'show_on_front' ) ) ? (int) get_option( 'page_on_front' ) : 0;
			return $front ? get_post( $front ) : null;
		}

		$found = get_posts(
			array(
				'name'         => $slug,
				'post_type'    => array( 'page', 'post' ),
				'post_status'  => 'publish',
				'numberposts'  => 1,
				'has_password' => false,
			)
		);
		return $found ? $found[0] : null;
	}

	/* ------------------------------------------------------------------ */
	/* Language meta box                                                   */
	/* ------------------------------------------------------------------ */

	public static function add_language_metabox() {
		foreach ( apply_filters( 'focuaivi_schema_editor_post_types', array( 'post', 'page' ) ) as $type ) {
			add_meta_box(
				'focuaivi-llms-language',
				__( 'AI Visibility — Language', 'focusweb-ai-visibility' ),
				array( __CLASS__, 'render_language_metabox' ),
				$type,
				'side',
				'default'
			);
		}
	}

	public static function render_language_metabox( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$value = (string) get_post_meta( $post->ID, self::META_LANGUAGE, true );
		?>
		<p>
			<label for="focuaivi_language"><?php esc_html_e( 'Language code (optional)', 'focusweb-ai-visibility' ); ?></label>
			<input type="text" id="focuaivi_language" name="focuaivi_language" value="<?php echo esc_attr( $value ); ?>" placeholder="hy" dir="ltr" class="widefat" />
		</p>
		<p class="description">
			<?php esc_html_e( 'Overrides automatic language detection for this page in llms.txt, e.g. hy, he, en-GB. Leave empty to detect it automatically.', 'focusweb-ai-visibility' ); ?>
		</p>
		<?php
	}

	public static function save_language_metabox( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$code = isset( $_POST['focuaivi_language'] ) ? self::normalize_language_code( sanitize_text_field( wp_unslash( $_POST['focuaivi_language'] ) ) ) : '';
		if ( '' === $code ) {
			delete_post_meta( $post_id, self::META_LANGUAGE );
		} else {
			update_post_meta( $post_id, self::META_LANGUAGE, $code );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Exclusions                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Whether a page/post should be left out of llms.txt: password-protected,
	 * or marked noindex by the site's SEO plugin. Filterable so sites can add
	 * their own rules.
	 *
	 * @param WP_Post|int $post Post object or ID.
	 * @return bool
	 */
	public static function is_excluded( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return true;
		}

		$excluded = ( '' !== (string) $post->post_password ) || self::is_noindexed( $post );

		/**
		 * Filter whether a post is excluded from llms.txt.
		 *
		 * @param bool    $excluded Whether the post is excluded.
		 * @param WP_Post $post     The post.
		 */
		return (bool) apply_filters( 'focuaivi_llms_exclude_post', $excluded, $post );
	}

	/**
	 * Whether the active SEO plugin marks this post noindex. Reads only post
	 * meta (plus Yoast's per-post-type default), so it stays cheap in a loop.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function is_noindexed( $post ) {
		// Yoast: per-post '1' = noindex, '2' = index, ''/'0' = use the
		// post-type default from Yoast's settings.
		$yoast = (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
		if ( '1' === $yoast ) {
			return true;
		}
		if ( in_array( $yoast, array( '', '0' ), true ) && class_exists( 'WPSEO_Options' ) && WPSEO_Options::get( 'noindex-' . $post->post_type, false ) ) {
			return true;
		}

		// Rank Math: array of robots directives (or occasionally a string).
		$rank_math = get_post_meta( $post->ID, 'rank_math_robots', true );
		if ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) ) {
			return true;
		}
		if ( is_string( $rank_math ) && false !== stripos( $rank_math, 'noindex' ) ) {
			return true;
		}

		// SEOPress: 'yes' means the "noindex" box is ticked.
		if ( 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true ) ) {
			return true;
		}

		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Text helpers                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Reduce rendered HTML (or raw content) to clean single-spaced plain
	 * text: <style>/<script>/<noscript>/<svg>/<template> blocks removed WITH
	 * their contents, shortcodes and tags stripped, entities decoded, CSS
	 * that leaked in as text removed, runs of repeated UI words dropped
	 * ("Close Close Close"), stray leading separators trimmed.
	 *
	 * @param string $text HTML or plain text.
	 * @return string
	 */
	private static function plain_text( $text ) {
		// Bound the work on very large pages.
		$text = mb_substr( (string) $text, 0, 500000 );

		// Whole blocks first, contents included (builders inline their CSS).
		$text = preg_replace( '@<(script|style|noscript|svg|template)\b[^>]*>.*?</\1\s*>@is', ' ', $text );
		// A block cut off by the length cap above (no closing tag).
		$text = preg_replace( '@<(script|style|noscript|svg|template)\b[^>]*>.*$@is', ' ', $text );

		$text = strip_shortcodes( $text );
		// Shortcodes whose plugin is inactive aren't stripped above.
		$text = preg_replace( '/\[\/?[a-z_][\w\-]*(?:\s[^\]]*)?\]/i', ' ', $text );

		// Tag boundaries become spaces: adjacent elements often have no
		// whitespace between them, which would otherwise glue words together.
		$text = preg_replace( '/<[^>]*>/', ' ', $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', mb_substr( $text, 0, 20000 ) ) );

		$text = self::strip_css_fragments( $text );
		$text = self::drop_repeated_runs( $text );
		return (string) preg_replace( '/^[\s\/\\\\|\x{00B7}\x{2022}\x{2013}\x{2014}:;,.\-]+/u', '', $text );
	}

	/**
	 * Remove CSS rules that ended up as visible text
	 * (".elementor-12 .x{--display:flex;…}", "@media (…){ … }").
	 *
	 * @param string $text Single-spaced text.
	 * @return string
	 */
	private static function strip_css_fragments( $text ) {
		// A selector is a run of selector-like tokens (".cls", "#id", ":root",
		// "div.cls", "a:hover", "@media", "(max-width:1px)", combinators) —
		// never plain words, so ordinary sentences before a rule are safe —
		// followed by a { declarations } block.
		$token    = '(?:[.#:\[][^\s{}]+|[\w\-]+[.#:\[][\w\-\\\\\[][^\s{}]*|@[\w\-]+|\([^(){}]*\)|[>+~,*]|and|only|screen|print|all|not)';
		$selector = '(?<![\p{L}\p{N}])' . $token . '(?:\s+' . $token . '){0,40}';
		$rule     = '/' . $selector . '\s*(?:\{[^{}]*:[^{}]*\}|\{\s*\})/u';

		// Innermost rules first, so repeat until nothing changes (an emptied
		// @media wrapper is removed on the next pass).
		for ( $i = 0; $i < 5; $i++ ) {
			$new = preg_replace( $rule, ' ', $text );
			if ( null === $new || $new === $text ) {
				break;
			}
			$text = $new;
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Remove any word or short phrase (up to 4 words) that repeats three or
	 * more times in a row — page-builder UI noise such as "Close Close Close
	 * Close" or "Read more Read more Read more".
	 *
	 * @param string $text Text with single-space whitespace.
	 * @return string
	 */
	private static function drop_repeated_runs( $text ) {
		for ( $i = 0; $i < 3; $i++ ) {
			$new = preg_replace( '/(?<![\p{L}\p{N}])(\S+(?:\s+\S+){0,3}?)(?:\s+\1(?![\p{L}\p{N}])){2,}/u', ' ', $text );
			if ( null === $new || $new === $text ) {
				break;
			}
			$text = trim( (string) preg_replace( '/\s+/u', ' ', $new ) );
		}
		return $text;
	}

	/**
	 * Lower-case a string. WordPress polyfills only mb_substr() and
	 * mb_strlen(), so the other mb_* functions are used only when the mbstring
	 * extension is loaded; otherwise this falls back to ASCII-only handling,
	 * which leaves non-Latin letters untouched instead of failing.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Upper-case a string (see lower()).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function upper( $text ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
	}

	/**
	 * Capitalise the first letter of each word (see lower()).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function title_case( $text ) {
		return function_exists( 'mb_convert_case' ) ? mb_convert_case( $text, MB_CASE_TITLE, 'UTF-8' ) : ucwords( $text );
	}

	/**
	 * Cut text to about $max characters at a word boundary, adding "…".
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum characters before the ellipsis.
	 * @return string
	 */
	private static function truncate_chars( $text, $max ) {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max );
		// Last space, counted in characters (mb_strrpos() is not polyfilled by
		// WordPress, so it would be a fatal error on hosts without mbstring).
		if ( preg_match( '/^(.*) /us', $cut, $m ) ) {
			$pos = mb_strlen( $m[1] );
			if ( $pos > (int) ( $max * 0.5 ) ) {
				$cut = mb_substr( $cut, 0, $pos );
			}
		}
		// Trim trailing punctuation by character, not byte: rtrim()'s character
		// list is bytes, and 0x93/0x94 (from the dash characters) are also the
		// last byte of Hebrew ד/ה, 0x80 of Armenian ր and Cyrillic р — so a
		// byte-wise rtrim() cut those letters in half and produced invalid UTF-8.
		$trimmed = preg_replace( '/[\s,.;:\-\x{2013}\x{2014}]+$/u', '', $cut );
		return ( null === $trimmed ? $cut : $trimmed ) . '…';
	}

	/**
	 * The writing system most of a text's letters belong to, or '' when
	 * there are too few letters to tell.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function dominant_script( $text ) {
		$scripts = array(
			'latin'    => '\p{Latin}',
			'armenian' => '\p{Armenian}',
			'hebrew'   => '\p{Hebrew}',
			'cyrillic' => '\p{Cyrillic}',
			'arabic'   => '\p{Arabic}',
			'greek'    => '\p{Greek}',
			'georgian' => '\p{Georgian}',
			'cjk'      => '[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]',
			'thai'     => '\p{Thai}',
			'indic'    => '[\p{Devanagari}\p{Bengali}\p{Tamil}]',
		);

		$best   = '';
		$best_n = 0;
		foreach ( $scripts as $name => $class ) {
			$n = (int) preg_match_all( '/' . $class . '/u', $text );
			if ( $n > $best_n ) {
				$best   = $name;
				$best_n = $n;
			}
		}

		return $best_n >= 5 ? $best : '';
	}
}
