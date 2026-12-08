<?php
/**
 * Tasks: one list of everything worth doing on this site, and who does it.
 *
 * The service builds the list from every source (open issues, waiting fixes
 * and links, Search Console, the AI answers, an Improve run). This class puts
 * it into words in the admin's language, links each task to the screen where
 * it is done, and counts the waiting fixes and links exactly as the Fixes and
 * Links screens list them, so the three can never disagree.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Tasks {

	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		$manage = array( 'SMSEO_Rest', 'can_manage' );
		register_rest_route( SMSEO_Rest::NAMESPACE, '/tasks', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'list_tasks' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( SMSEO_Rest::NAMESPACE, '/tasks/state', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'set_state' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( SMSEO_Rest::NAMESPACE, '/tasks/find-sources', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'find_sources' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( SMSEO_Rest::NAMESPACE, '/tasks/write-fixes', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'write_fixes' ),
			'permission_callback' => $manage,
		) );
	}

	private static function api() {
		return SMSEO_Plugin::get_instance()->api;
	}

	public static function list_tasks() {
		// A REST request is answered in the site's language; the screen is in
		// the admin's (a Persian admin on an English site saw English tasks).
		$switched = function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( get_current_user_id() );
		$data     = self::fetch();
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return rest_ensure_response( $data );
	}

	public static function set_state( WP_REST_Request $request ) {
		$status = (string) $request->get_param( 'status' );
		$result = self::api()->post(
			'/plugin/tasks/state',
			array(
				'key'        => (string) $request->get_param( 'key' ),
				'status'     => in_array( $status, array( 'done', 'dismissed', 'open' ), true ) ? $status : 'open',
				'wp_user_id' => get_current_user_id(),
			)
		);
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => $result['status'] >= 400 ? $result['status'] : 502 ) );
		}
		return rest_ensure_response( $result['data'] );
	}

	/**
	 * Start the search for a source to cite on up to three pages. From a click
	 * on a task only: each page uses one rewrite, which the
	 * task says before the click. The suggestions arrive in Fixes.
	 */
	public static function find_sources() {
		$result = self::api()->post( '/plugin/sources/suggest', array( 'max_pages' => 3 ), array( 'timeout' => 20 ) );
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => $result['status'] >= 400 ? $result['status'] : 502 ) );
		}
		return rest_ensure_response( $result['data'] );
	}

	/**
	 * Write the fixes for the open findings. On the Free plan this is the only
	 * way they get written (no auto_fixes), so the owner chooses when the
	 * month's rewrites are spent; the task says how many are left first.
	 */
	public static function write_fixes() {
		$result = self::api()->post( '/plugin/apply/propose', array(), array( 'timeout' => 20 ) );
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => $result['status'] >= 400 ? $result['status'] : 502 ) );
		}
		return rest_ensure_response( $result['data'] );
	}

	/** Rewrites left this month, from the cached usage; null when not known. */
	private static function rewrites_left() {
		$quota = SMSEO_Plugin::get_instance()->license->quota( false, false );
		$r     = $quota['usage']['rewrites'] ?? null;
		return is_array( $r ) ? max( 0, (int) $r['limit'] - (int) $r['used'] ) : null;
	}

	/**
	 * Work the plugin can do by itself once a display switch is on: the
	 * author's name on articles, a title and description on category pages.
	 * Until then it is the site owner's to switch on, or to do in the theme.
	 *
	 * @param array $task One task as the service built it.
	 * @return array The task, with its owner and `setup` set where this applies.
	 */
	private static function with_setup( array $task ) {
		if ( 'issue' !== ( $task['kind'] ?? '' ) || 'you' !== ( $task['owner'] ?? '' ) ) {
			return $task;
		}
		$code = (string) ( $task['code'] ?? '' );
		// Only the author: the byline shows the author, and the published date
		// only when the article was changed later, so it does not answer
		// "articles without a date".
		// With the switch on the plugin is doing it already, and the finding is
		// from an audit before that: say so, until the next check closes it.
		if ( 'author_missing' === $code ) {
			$task['owner'] = 'plugin';
			$task['data']  = array_merge( (array) ( $task['data'] ?? array() ), array( 'setup' => get_option( SMSEO_Display::OPTION_BYLINE, 0 ) ? 'byline_on' : 'byline' ) );
		}
		if ( 'h1_missing' === $code && ! empty( $task['data']['archives'] ) ) {
			$task['owner'] = 'plugin';
			$task['data']  = array_merge( (array) ( $task['data'] ?? array() ), array( 'setup' => get_option( SMSEO_Display::OPTION_ARCHIVE, 0 ) ? 'archive_on' : 'archive' ) );
		}
		return $task;
	}

	/**
	 * The list, described. Also used by the Dashboard's "Next" card.
	 *
	 * @param array|null $waiting self::waiting(), when the caller already has it.
	 * @return array|WP_Error { tasks: [...], summary: {...} }
	 */
	public static function fetch( $waiting = null ) {
		$result = self::api()->get( '/plugin/tasks', array( 'locale' => get_user_locale() ) );
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => $result['status'] >= 400 ? $result['status'] : 502 ) );
		}
		$tasks   = (array) ( $result['data']['tasks'] ?? array() );
		$waiting = is_array( $waiting ) ? $waiting : self::waiting();
		$out     = array();
		foreach ( $tasks as $task ) {
			// Counted the way the Fixes and Links screens list them. A fix the
			// plugin cannot apply here (a heading a page builder owns) is not
			// waiting for anyone, so a task for it would lead to an empty screen.
			if ( 'fixes_ready' === $task['kind'] ) {
				if ( $waiting['fixes'] < 1 ) {
					continue;
				}
				$task['count'] = $waiting['fixes'];
			}
			if ( 'links_ready' === $task['kind'] ) {
				if ( $waiting['links'] < 1 ) {
					continue;
				}
				$task['count'] = $waiting['links'];
			}
			$task  = self::with_setup( $task );
			$out[] = array_merge( $task, self::describe( $task ) );
		}
		return array(
			'tasks'   => $out,
			'summary' => self::summary( $out ),
		);
	}

	/** Open tasks per owner, after the local counts above. */
	private static function summary( array $tasks ) {
		$s = array( 'plugin' => 0, 'you' => 0, 'outside' => 0, 'ready' => 0, 'done' => 0, 'dismissed' => 0 );
		foreach ( $tasks as $t ) {
			if ( 'open' !== $t['status'] ) {
				++$s[ 'done' === $t['status'] ? 'done' : 'dismissed' ];
				continue;
			}
			++$s[ $t['owner'] ];
			if ( ! empty( $t['ready'] ) ) {
				++$s['ready'];
			}
		}
		return $s;
	}

	/**
	 * Fixes and link suggestions waiting for a yes, as their screens list
	 * them. The Dashboard counted these the same way; it calls this now.
	 *
	 * @return array{fixes:int,links:int}
	 */
	public static function waiting() {
		$api    = self::api();
		$drafts = $api->get( '/plugin/apply/drafts' );
		$shown  = $drafts['ok'] ? SMSEO_Rest::prepare_drafts( (array) ( $drafts['data']['drafts'] ?? array() ) ) : array();
		$fixes  = count(
			array_filter(
				$shown,
				static function ( $d ) {
					return empty( $d['not_applicable'] );
				}
			)
		);
		// The Links screen only lists suggestions whose source page is a post.
		$links = $api->get( '/plugin/links/suggestions' );
		$count = $links['ok'] ? count(
			array_filter(
				(array) ( $links['data']['suggestions'] ?? array() ),
				static function ( $l ) {
					return ! empty( $l['from_wp_post_id'] );
				}
			)
		) : 0;
		return array( 'fixes' => $fixes, 'links' => $count );
	}

	private static function tab_url( $tab ) {
		return admin_url( 'admin.php?page=' . SMSEO_Admin::MENU_SLUG . '&tab=' . $tab );
	}

	/**
	 * Words and a link for one task: title, why, how, the count to show and
	 * the button. Text is written here rather than by the service so it is in
	 * the admin's language with the rest of the screen.
	 *
	 * @param array $task One task as the service built it.
	 * @return array{title:string,why:string,how:string,count_label:string,action_label:string,action_url:string,external:bool}
	 */
	public static function describe( array $task ) {
		$n    = (int) ( $task['count'] ?? 0 );
		$data = (array) ( $task['data'] ?? array() );
		$num  = number_format_i18n( $n );
		$out  = array(
			'title'        => '',
			'why'          => '',
			'how'          => '',
			'count_label'  => '',
			'action_label' => '',
			'action_url'   => '',
			'external'     => false,
		);

		switch ( $task['kind'] ) {
			case 'fixes_ready':
				$out['title']        = __( 'Fixes written, waiting for your OK', 'studiometa-seo-audit-fix' );
				$out['why']          = __( 'New titles, search descriptions and openings the plugin wrote. Nothing changes on the site until you apply them, and each one can be undone.', 'studiometa-seo-audit-fix' );
				/* translators: %s: number of fixes */
				$out['count_label']  = sprintf( _n( '%s fix', '%s fixes', $n, 'studiometa-seo-audit-fix' ), $num );
				$out['action_label'] = __( 'Review the fixes', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'fixes' );
				break;

			case 'links_ready':
				$out['title']        = __( 'Internal links found, waiting for your OK', 'studiometa-seo-audit-fix' );
				$out['why']          = __( 'Each one names the words to link and the paragraph they are in. Apply the ones you like.', 'studiometa-seo-audit-fix' );
				/* translators: %s: number of link suggestions */
				$out['count_label']  = sprintf( _n( '%s link', '%s links', $n, 'studiometa-seo-audit-fix' ), $num );
				$out['action_label'] = __( 'Review the links', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'links' );
				break;

			case 'improve_open':
				if ( ! empty( $data['empty'] ) ) {
					$out['title'] = __( 'The improvement run wrote nothing', 'studiometa-seo-audit-fix' );
					$out['why']   = __( 'Open Improve to see why. Nothing on your site was changed; start a new run to try again.', 'studiometa-seo-audit-fix' );
				} elseif ( ! empty( $task['ready'] ) ) {
					$out['title'] = __( 'The improvement run is ready for your review', 'studiometa-seo-audit-fix' );
					$out['why']   = __( 'The new content is written. Submit it all, or review it first. Nothing is on the site yet.', 'studiometa-seo-audit-fix' );
				} else {
					$out['title'] = __( 'The improvement run is waiting for you', 'studiometa-seo-audit-fix' );
					$out['why']   = __( 'It is in manual mode and stopped after a step. Choose what it does next.', 'studiometa-seo-audit-fix' );
				}
				$out['action_label'] = __( 'Open Improve', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'improve' );
				break;

			case 'regression':
				$out['title']        = __( 'A change made a page do worse in Google', 'studiometa-seo-audit-fix' );
				$out['why']          = __( 'Search Console shows fewer clicks since the change. Undo it, or keep it if you know why.', 'studiometa-seo-audit-fix' );
				$out['action_label'] = __( 'Undo or keep', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'fixes' );
				break;

			case 'search_close':
				/* translators: %s: a search people type into Google */
				$out['title']        = sprintf( __( 'Win the search “%s”', 'studiometa-seo-audit-fix' ), (string) ( $data['query'] ?? '' ) );
				$out['why']          = __( 'Your page is close to the top for it. Improve outlines what a complete page for this search covers and writes what yours is missing.', 'studiometa-seo-audit-fix' );
				$out['count_label']  = sprintf(
					/* translators: 1: average position on Google, 2: how many times it was shown */
					__( 'position %1$s, shown %2$s times', 'studiometa-seo-audit-fix' ),
					number_format_i18n( (float) ( $data['position'] ?? 0 ), 1 ),
					number_format_i18n( (int) ( $data['impressions'] ?? 0 ) )
				);
				$out['action_label'] = __( 'Open Improve', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'improve' );
				break;

			case 'cannibalization':
				/* translators: %s: a search people type into Google */
				$out['title']        = sprintf( __( 'Your pages compete for “%s”', 'studiometa-seo-audit-fix' ), (string) ( $data['query'] ?? '' ) );
				$out['why']          = __( 'Several of your pages show up for the same search, so Google splits them and none ranks well. Choose the main page and point the others to it.', 'studiometa-seo-audit-fix' );
				/* translators: %s: number of pages */
				$out['count_label']  = sprintf( _n( '%s page', '%s pages', $n, 'studiometa-seo-audit-fix' ), $num );
				$out['action_label'] = __( 'See the pages', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'links' );
				break;

			case 'connect_gsc':
				$out['title']        = __( 'Connect Search Console', 'studiometa-seo-audit-fix' );
				$out['why']          = __( 'Without it the plugin cannot see which searches you nearly win, or whether a change it made helped.', 'studiometa-seo-audit-fix' );
				$out['action_label'] = __( 'Connect', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'settings' );
				break;

			case 'ai_questions':
				$out['title']        = __( 'Track the questions your customers ask AI', 'studiometa-seo-audit-fix' );
				$out['why']          = sprintf(
					/* translators: 1: questions tracked now, 2: the fewest worth acting on */
					__( '%1$s tracked now. From %2$s on, the share of answers that cite you is worth acting on. Write them the way a customer would ask.', 'studiometa-seo-audit-fix' ),
					$num,
					number_format_i18n( (int) ( $data['min'] ?? 5 ) )
				);
				$out['action_label'] = __( 'Add questions', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'aeo' );
				break;

			case 'ai_recheck':
				$out['title'] = __( 'Ask the AI engines your questions again', 'studiometa-seo-audit-fix' );
				$out['why']   = null === ( $data['days'] ?? null )
					? __( 'They have not been asked yet. Each check uses your monthly AI searches; the screen shows how many first.', 'studiometa-seo-audit-fix' )
					: sprintf(
						/* translators: %s: number of days */
						__( 'Last asked %s days ago. Each check uses your monthly AI searches; the screen shows how many first.', 'studiometa-seo-audit-fix' ),
						number_format_i18n( (int) $data['days'] )
					);
				$out['action_label'] = __( 'Open AI Visibility', 'studiometa-seo-audit-fix' );
				$out['action_url']   = self::tab_url( 'aeo' );
				break;

			case 'ai_source':
				$host                = (string) ( $data['host'] ?? '' );
				/* translators: %s: a website, e.g. wordpress.org */
				$out['title']        = sprintf( __( 'AI answers cite %s instead of you', 'studiometa-seo-audit-fix' ), $host );
				$out['why']          = (string) ( $data['advice'] ?? '' );
				/* translators: %s: number of times an AI answer cited it */
				$out['count_label']  = sprintf( _n( 'cited %s time', 'cited %s times', $n, 'studiometa-seo-audit-fix' ), $num );
				if ( 'plugin' === $task['owner'] ) {
					$out['action_label'] = __( 'Write a page', 'studiometa-seo-audit-fix' );
					$out['action_url']   = self::tab_url( 'aeo' );
				} else {
					/* translators: %s: a website, e.g. wordpress.org */
					$question = (string) ( $data['question'] ?? '' );
					$search   = '';
					if ( 'video' === ( $data['kind'] ?? '' ) && '' !== $question ) {
						$search = preg_match( '/vimeo\.com$/i', $host )
							? 'https://vimeo.com/search?q=' . rawurlencode( $question )
							: 'https://www.youtube.com/results?search_query=' . rawurlencode( $question );
					}
					if ( '' !== $search ) {
						/* translators: %s: a website, e.g. youtube.com */
						$out['action_label'] = sprintf( __( 'Search %s for this question', 'studiometa-seo-audit-fix' ), $host );
						$out['action_url']   = $search;
						/* translators: %s: a question a customer asks */
						$out['why']         .= ' ' . sprintf( __( 'The question: “%s”', 'studiometa-seo-audit-fix' ), $question );
					} else {
						/* translators: %s: a website, e.g. wordpress.org */
						$out['action_label'] = sprintf( __( 'Open %s', 'studiometa-seo-audit-fix' ), $host );
						$out['action_url']   = 'https://' . $host . '/';
					}
					$out['external']     = true;
				}
				break;

			case 'issue':
				$out = array_merge( $out, self::describe_issue( $task ) );
				break;
		}

		return $out;
	}

	/** An open issue on one or more pages: what it is, and how it gets fixed. */
	private static function describe_issue( array $task ) {
		$code  = (string) ( $task['code'] ?? '' );
		$n     = (int) ( $task['count'] ?? 0 );
		$data  = (array) ( $task['data'] ?? array() );
		$owner = (string) $task['owner'];

		$titles = array(
			'title_missing'         => __( 'Pages without a title', 'studiometa-seo-audit-fix' ),
			'title_too_long'        => __( 'Titles too long for the search results', 'studiometa-seo-audit-fix' ),
			'title_too_short'       => __( 'Titles too short to say what the page is', 'studiometa-seo-audit-fix' ),
			'title_duplicate'       => __( 'Pages sharing one title', 'studiometa-seo-audit-fix' ),
			'title_no_keyword'      => __( 'Titles without the search they should win', 'studiometa-seo-audit-fix' ),
			'meta_missing'          => __( 'Pages without a search description', 'studiometa-seo-audit-fix' ),
			'meta_too_long'         => __( 'Search descriptions too long', 'studiometa-seo-audit-fix' ),
			'meta_too_short'        => __( 'Search descriptions too short', 'studiometa-seo-audit-fix' ),
			'meta_duplicate'        => __( 'Pages sharing one search description', 'studiometa-seo-audit-fix' ),
			'h1_missing'            => __( 'Pages without a main heading (H1)', 'studiometa-seo-audit-fix' ),
			'h1_multiple'           => __( 'Pages with more than one main heading', 'studiometa-seo-audit-fix' ),
			'intro_weak'            => __( 'Openings that do not get to the point', 'studiometa-seo-audit-fix' ),
			'no_direct_answer'      => __( 'Pages that do not answer their question up front', 'studiometa-seo-audit-fix' ),
			'image_alt_missing'     => __( 'Images without a description', 'studiometa-seo-audit-fix' ),
			'orphan_page'           => __( 'Pages no other page links to', 'studiometa-seo-audit-fix' ),
			'few_internal_links'    => __( 'Pages with too few links from your other pages', 'studiometa-seo-audit-fix' ),
			'author_missing'        => __( 'Articles without a named author', 'studiometa-seo-audit-fix' ),
			'date_missing'          => __( 'Articles without a date', 'studiometa-seo-audit-fix' ),
			'no_outbound_citations' => __( 'Pages that cite no sources', 'studiometa-seo-audit-fix' ),
			'thin_content'          => __( 'Pages with too little text', 'studiometa-seo-audit-fix' ),
			'faq_opportunity'       => __( 'Questions worth answering on the page', 'studiometa-seo-audit-fix' ),
			'entity_coverage_low'   => __( 'Pages that leave out key terms of their topic', 'studiometa-seo-audit-fix' ),
			'not_quotable'          => __( 'Pages with nothing short enough to quote', 'studiometa-seo-audit-fix' ),
			'no_structured_blocks'  => __( 'Pages with no lists or tables', 'studiometa-seo-audit-fix' ),
			'readability_hard'      => __( 'Text that is hard to read', 'studiometa-seo-audit-fix' ),
			'schema_missing'        => __( 'Pages without structured data', 'studiometa-seo-audit-fix' ),
			'schema_invalid'        => __( 'Pages with broken structured data', 'studiometa-seo-audit-fix' ),
			'schema_incomplete'     => __( 'Pages with incomplete structured data', 'studiometa-seo-audit-fix' ),
			'broken_internal_link'  => __( 'Links to pages that do not exist', 'studiometa-seo-audit-fix' ),
			'noindex_unexpected'    => __( 'Pages hidden from search by mistake', 'studiometa-seo-audit-fix' ),
			'soft_404'              => __( 'Error pages that search engines can index', 'studiometa-seo-audit-fix' ),
			'canonical_mismatch'    => __( 'Pages that point search engines to another page', 'studiometa-seo-audit-fix' ),
			'llms_txt_missing'      => __( 'No llms.txt file', 'studiometa-seo-audit-fix' ),
			'traffic_decay'         => __( 'Pages losing search traffic', 'studiometa-seo-audit-fix' ),
			'decay_meta'            => __( 'Pages losing search traffic', 'studiometa-seo-audit-fix' ),
			'decay_intro'           => __( 'Pages losing search traffic', 'studiometa-seo-audit-fix' ),
			'title_multiple'        => __( 'Pages with more than one title tag', 'studiometa-seo-audit-fix' ),
			'heading_skip'          => __( 'Headings that skip a level', 'studiometa-seo-audit-fix' ),
			'canonical_missing'     => __( 'Pages without a canonical address', 'studiometa-seo-audit-fix' ),
			'canonical_insecure'    => __( 'Pages whose canonical address is not https', 'studiometa-seo-audit-fix' ),
			'default_archive_indexed' => __( 'The "Uncategorized" archive is in search', 'studiometa-seo-audit-fix' ),
			'broken_output'         => __( 'Pages showing a broken block to visitors', 'studiometa-seo-audit-fix' ),
			'keyword_absent'        => __( 'Pages that never use the search they should win', 'studiometa-seo-audit-fix' ),
			'keyword_stuffed'       => __( 'Pages repeating one phrase too often', 'studiometa-seo-audit-fix' ),
			'outdated_content'      => __( 'Pages that look out of date', 'studiometa-seo-audit-fix' ),
			'duplicate_content'     => __( 'Pages with the same text as another page', 'studiometa-seo-audit-fix' ),
			'generic_ai_phrasing'   => __( 'Text that reads like generic AI writing', 'studiometa-seo-audit-fix' ),
			'html_lang_missing'     => __( 'Pages that do not declare their language', 'studiometa-seo-audit-fix' ),
			'html_lang_mismatch'    => __( 'Pages declaring the wrong language', 'studiometa-seo-audit-fix' ),
			'hreflang_missing'      => __( 'Pages without links to their other languages', 'studiometa-seo-audit-fix' ),
			'hreflang_no_return'    => __( 'Language links that do not point back', 'studiometa-seo-audit-fix' ),
			'hreflang_invalid_code' => __( 'Language links with a wrong language code', 'studiometa-seo-audit-fix' ),
			'translation_missing'   => __( 'Pages missing in one of your languages', 'studiometa-seo-audit-fix' ),
			'translation_thin'      => __( 'Translations much shorter than the original', 'studiometa-seo-audit-fix' ),
			'french_quality_low'    => __( 'French that reads like a machine translation', 'studiometa-seo-audit-fix' ),
			'french_typography'     => __( 'French punctuation that does not follow Québec rules', 'studiometa-seo-audit-fix' ),
			'anglicism_overuse'     => __( 'French with too many English words', 'studiometa-seo-audit-fix' ),
			'rtl_formatting_broken' => __( 'Right-to-left text displayed wrongly', 'studiometa-seo-audit-fix' ),
			'cannibalization'       => __( 'Pages competing with a longer page on the same topic', 'studiometa-seo-audit-fix' ),
		);

		if ( ! empty( $data['setup'] ) ) {
			return self::describe_setup( $task, $n );
		}
		if ( 'no_outbound_citations' === $code && 'plugin' === $owner ) {
			return array(
				'title'        => __( 'Pages that cite no sources', 'studiometa-seo-audit-fix' ),
				'why'          => __( 'A long page with no outbound references. Citing sources is one of the clearest signals of first-hand expertise.', 'studiometa-seo-audit-fix' ),
				'how'          => __( 'For up to three pages the plugin picks the one statement a reader would most want a source for and the words to link, and suggests a search to find a trusted source. You choose the source and paste its address in Fixes; nothing goes live until you apply it. Each page uses one rewrite.', 'studiometa-seo-audit-fix' ),
				/* translators: %s: number of pages */
				'count_label'  => sprintf( _n( '%s page', '%s pages', $n, 'studiometa-seo-audit-fix' ), number_format_i18n( $n ) ),
				'action_label' => __( 'Find sources', 'studiometa-seo-audit-fix' ),
				'action_url'   => self::tab_url( 'fixes' ),
				'action_api'   => 'find_sources',
			);
		}
		$group = self::issue_group( $code, $owner );
		$hows  = array(
			'fix'         => __( 'The plugin writes a new one for each page from the page itself. You see each one before it goes live.', 'studiometa-seo-audit-fix' ),
			'heading'     => __( 'On each page in Audit, one click makes the page\'s main heading the H1, or adds the page title as one.', 'studiometa-seo-audit-fix' ),
			'theme'       => __( 'Your theme shows these archive pages without one. Add the archive title as an H1 in the theme\'s archive template, or ask whoever built the theme.', 'studiometa-seo-audit-fix' ),
			'links'       => __( 'The plugin finds words in your other pages to link from, and you approve each link.', 'studiometa-seo-audit-fix' ),
			'alt'         => __( 'The plugin describes each image from what it shows, and you approve each description.', 'studiometa-seo-audit-fix' ),
			'llms'        => __( 'The plugin publishes it from AI Visibility.', 'studiometa-seo-audit-fix' ),
			'author'      => __( 'Show the author\'s name and the date on each article: most themes have a setting for it, or add an author box. Search engines and AI answers trust a page with a named person behind it.', 'studiometa-seo-audit-fix' ),
			'sources'     => __( 'Where a page states a fact or a number, link the source it comes from. One or two trusted sources per page is enough.', 'studiometa-seo-audit-fix' ),
			'content'     => __( 'Edit the page: each finding says what is missing. Improve can also write new sections for a page from your own facts.', 'studiometa-seo-audit-fix' ),
			'manual'      => __( 'The plugin cannot write to these pages, so change it where each page is made: a category\'s description under Posts, Categories; a page drawn by your theme or a page builder, there.', 'studiometa-seo-audit-fix' ),
			'schema'      => SMSEO_Schema::prints_jsonld()
				? __( 'SEO Audit & Fix now adds it to every page itself. The next check of the site (the weekly one, or Run audit) closes this task.', 'studiometa-seo-audit-fix' )
				: ( '' === SMSEO_Content_Source::detect_seo_plugin()
					? __( 'Turn on "Add structured data to pages and posts" in Settings: SEO Audit & Fix then adds it to every page.', 'studiometa-seo-audit-fix' )
					: __( 'Structured data comes from your SEO plugin: check its settings for these pages.', 'studiometa-seo-audit-fix' ) ),
			'technical'   => __( 'Check these pages in WordPress: each finding names the setting that is wrong.', 'studiometa-seo-audit-fix' ),
			'languages'   => __( 'Check these pages in your translation plugin: each finding names what is missing.', 'studiometa-seo-audit-fix' ),
		);

		$actions = array(
			'fix'       => array( __( 'Write the fixes', 'studiometa-seo-audit-fix' ), 'audit' ),
			'heading'   => array( __( 'Open Audit', 'studiometa-seo-audit-fix' ), 'audit' ),
			'links'     => array( __( 'Find links', 'studiometa-seo-audit-fix' ), 'links' ),
			'alt'       => array( __( 'Review the fixes', 'studiometa-seo-audit-fix' ), 'fixes' ),
			'llms'      => array( __( 'Open AI Visibility', 'studiometa-seo-audit-fix' ), 'aeo' ),
			'content'   => array( __( 'See the pages', 'studiometa-seo-audit-fix' ), 'audit' ),
		);
		$action = $actions[ $group ] ?? array( __( 'See the pages', 'studiometa-seo-audit-fix' ), 'audit' );

		$message = (string) ( $data['message'] ?? '' );
		// Free: nothing is written until the owner asks, and asking spends rewrites.
		if ( 'fix' === $group && ! SMSEO_License::service_writes_fixes() ) {
			$left = self::rewrites_left();
			return array(
				'title'        => $titles[ $code ] ?? $message,
				'why'          => isset( $titles[ $code ] ) ? $message : '',
				'how'          => null === $left
					? __( 'The plugin writes a new one for each page when you ask. Each one uses one of your rewrites, and you see it before it goes live.', 'studiometa-seo-audit-fix' )
					: sprintf(
						/* translators: %s: rewrites left this month */
						__( 'The plugin writes a new one for each page when you ask. Each one uses one of your rewrites (%s left this month), and you see it before it goes live.', 'studiometa-seo-audit-fix' ),
						number_format_i18n( $left )
					),
				/* translators: %s: number of pages */
				'count_label'  => sprintf( _n( '%s page', '%s pages', $n, 'studiometa-seo-audit-fix' ), number_format_i18n( $n ) ),
				// None left: the fixes already written are what there is to do.
				'action_label' => 0 === $left ? __( 'Review the fixes', 'studiometa-seo-audit-fix' ) : __( 'Write the fixes', 'studiometa-seo-audit-fix' ),
				'action_url'   => self::tab_url( 'fixes' ),
				'action_api'   => 0 === $left ? '' : 'write_fixes',
			);
		}
		return array(
			'title'        => $titles[ $code ] ?? $message,
			// The finding itself, from the audit, when the title is ours.
			'why'          => isset( $titles[ $code ] ) ? $message : '',
			'how'          => $hows[ $group ] ?? '',
			/* translators: %s: number of pages */
			'count_label'  => sprintf( _n( '%s page', '%s pages', $n, 'studiometa-seo-audit-fix' ), number_format_i18n( $n ) ),
			'action_label' => $action[0],
			'action_url'   => self::tab_url( $action[1] ),
		);
	}

	/** A task the plugin does once a display switch in Settings is on. */
	private static function describe_setup( array $task, $n ) {
		$setup = (string) $task['data']['setup'];
		$out   = array(
			/* translators: %s: number of pages */
			'count_label'  => sprintf( _n( '%s page', '%s pages', $n, 'studiometa-seo-audit-fix' ), number_format_i18n( $n ) ),
			'action_label' => __( 'Open the setting', 'studiometa-seo-audit-fix' ),
			'action_url'   => admin_url( 'admin.php?page=' . SMSEO_Admin::MENU_SLUG . '&tab=settings#smseo-display' ),
		);
		if ( in_array( $setup, array( 'byline_on', 'archive_on' ), true ) ) {
			$on = 'byline_on' === $setup;
			$out['title']        = $on ? __( 'Articles without a named author', 'studiometa-seo-audit-fix' ) : __( 'Category pages without a main heading', 'studiometa-seo-audit-fix' );
			$out['why']          = __( 'Found by the last check of the site, before this was switched on.', 'studiometa-seo-audit-fix' );
			$out['how']          = $on
				? __( 'It is switched on: the plugin now shows "By {name}" on your articles, as long as each article has an author in WordPress. The next check of the site (the weekly one, or Run audit) closes this task.', 'studiometa-seo-audit-fix' )
				: __( 'It is switched on: the plugin now shows the category name as the main heading, and its description when it has one. The next check of the site (the weekly one, or Run audit) closes this task.', 'studiometa-seo-audit-fix' );
			$out['action_label'] = '';
			$out['action_url']   = '';
			return $out;
		}
		if ( 'byline' === $setup ) {
			$out['title'] = __( 'Articles without a named author', 'studiometa-seo-audit-fix' );
			$out['why']   = __( 'Search engines and AI answers trust a page with a named person behind it, and these articles show none.', 'studiometa-seo-audit-fix' );
			$out['how']   = __( 'Turn on "Show the author\'s name at the top of each article" in Settings. The plugin adds "By {name}", from the WordPress user who wrote each article. The next check of the site confirms it.', 'studiometa-seo-audit-fix' );
		} else {
			$out['title'] = __( 'Category pages without a main heading', 'studiometa-seo-audit-fix' );
			$out['why']   = __( 'Your theme shows these pages without a title or a description.', 'studiometa-seo-audit-fix' );
			$out['how']   = __( 'Turn on "Show the title and description at the top of category and tag pages" in Settings. The plugin shows the category name as the main heading and its description below. It can also write the descriptions: see Fixes.', 'studiometa-seo-audit-fix' );
		}
		return $out;
	}

	private static function issue_group( $code, $owner ) {
		if ( 'h1_missing' === $code ) {
			return 'plugin' === $owner ? 'heading' : 'theme';
		}
		if ( 'you' === $owner && preg_match( '/^(title_(missing|too_long|too_short|duplicate|no_keyword)|meta_|intro_weak|no_direct_answer|h1_multiple)/', $code ) ) {
			// A field the plugin writes, on a page it cannot write to.
			return 'manual';
		}
		if ( 'plugin' === $owner ) {
			if ( in_array( $code, array( 'orphan_page', 'few_internal_links' ), true ) ) {
				return 'links';
			}
			if ( 'image_alt_missing' === $code ) {
				return 'alt';
			}
			if ( 'llms_txt_missing' === $code ) {
				return 'llms';
			}
			return 'fix';
		}
		if ( in_array( $code, array( 'author_missing', 'date_missing' ), true ) ) {
			return 'author';
		}
		if ( 'no_outbound_citations' === $code ) {
			return 'sources';
		}
		if ( 0 === strpos( $code, 'schema_' ) ) {
			return 'schema';
		}
		if ( preg_match( '/^(hreflang_|translation_|french_|anglicism|rtl_|html_lang)/', $code ) ) {
			return 'languages';
		}
		if ( preg_match( '/^(canonical_|noindex_|soft_404|default_archive|broken_|heading_skip|title_multiple)/', $code ) ) {
			return 'technical';
		}
		return 'content';
	}
}
