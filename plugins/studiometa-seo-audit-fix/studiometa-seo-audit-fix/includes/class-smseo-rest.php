<?php
/**
 * Internal REST API.
 *
 * The Preact islands and the editor sidebar talk to WordPress, and WordPress
 * talks to the backend. Nothing in the browser ever holds the site credential.
 *
 * WP REST rather than admin-ajax, unlike the voice plugin's forty
 * wp_ajax_smva_* handlers. Three reasons: wp.apiFetch sends the nonce and
 * handles errors without per-call plumbing, permission_callback is a declared
 * property of each route rather than the first line of each handler (where it
 * can be forgotten), and argument schemas are validated before a handler runs.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Rest {

	const NAMESPACE = 'smseo/v1';

	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		$manage = array( __CLASS__, 'can_manage' );
		$edit   = array( __CLASS__, 'can_edit' );

		register_rest_route( self::NAMESPACE, '/license/free', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'license_free' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/license/activate', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'license_activate' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/license/deactivate', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'license_deactivate' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/billing/checkout', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'billing_checkout' ),
			'permission_callback' => $manage,
			'args'                => array(
				'plan' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'seo_starter', 'seo_pro', 'seo_agency' ) ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/billing/portal', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'billing_portal' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/noindex', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'set_noindex' ),
			'permission_callback' => $edit,
			'args'                => array(
				'post_id'  => array( 'type' => 'integer', 'required' => false ),
				'term_id'  => array( 'type' => 'integer', 'required' => false ),
				'taxonomy' => array( 'type' => 'string', 'required' => false ),
				'on'       => array( 'type' => 'boolean', 'required' => true ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/canonical', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'set_canonical' ),
			'permission_callback' => $edit,
			'args'                => array(
				'post_id' => array( 'type' => 'integer', 'required' => true ),
				'url'     => array( 'type' => 'string', 'required' => false ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/heading', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'set_main_heading' ),
			'permission_callback' => $edit,
			'args'                => array(
				'post_id' => array( 'type' => 'integer', 'required' => true ),
				'mode'    => array( 'type' => 'string', 'required' => true, 'enum' => array( 'promote', 'insert', 'demote', 'unwrap', 'undo' ) ),
				'text'    => array( 'type' => 'string', 'required' => false ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/i18n/override', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'save_i18n_override' ),
			'permission_callback' => $edit,
			'args'                => array(
				'post_id' => array( 'type' => 'integer', 'required' => true ),
				'lang'    => array( 'type' => 'string', 'required' => true ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/settings', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'save_settings' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/i18n/bill96', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'build_bill96' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/aeo/prompts/(?P<id>[a-f0-9-]+)/delete', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'aeo_delete_prompt' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/aeo/prompts/(?P<id>[a-f0-9-]+)/page', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'aeo_create_page' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/status', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'get_status' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/audit/start', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'start_audit' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/audit/status', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'audit_status' ),
			'permission_callback' => $manage,
			'args'                => array(
				'job_id' => array( 'type' => 'string', 'required' => true ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/audit/pages', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'audit_pages' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/audit/page/(?P<id>[a-f0-9-]+)', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'audit_page' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/audit/resolve-post-ids', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'resolve_post_ids' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/draft', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'create_draft' ),
			'permission_callback' => $manage,
			'args'                => array(
				'issue_id' => array( 'type' => 'string', 'required' => true ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/drafts', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'list_drafts' ),
			'permission_callback' => $manage,
		) );

		// Connecting Search Console grants read access to the site's search
		// data, a site-owner decision: manage_options, like license changes.
		register_rest_route( self::NAMESPACE, '/gsc/start', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'gsc_start' ),
			'permission_callback' => $manage,
		) );

		foreach ( array( 'connect', 'disconnect', 'sitemap' ) as $action ) {
			register_rest_route( self::NAMESPACE, '/bing/' . $action, array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'bing_' . $action ),
				'permission_callback' => $manage,
			) );
		}
		register_rest_route( self::NAMESPACE, '/bing/oauth-start', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'bing_oauth_start' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( self::NAMESPACE, '/bing/oauth-finish', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'bing_oauth_finish' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/regressions', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'list_regressions' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/regressions/(?P<id>[a-f0-9-]+)/(?P<action>undo|keep)', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'answer_regression' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/report/send', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'send_report' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/gsc/disconnect', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'gsc_disconnect' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/draft/(?P<id>[a-f0-9-]+)/reject', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'reject_draft' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/draft/(?P<id>[a-f0-9-]+)/source-link', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'set_source_link' ),
			'permission_callback' => $manage,
			'args'                => array(
				'url' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'esc_url_raw',
				),
			),
		) );

		register_rest_route( self::NAMESPACE, '/apply', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'apply_draft' ),
			// edit_posts, not manage_options: applying a suggestion is an
			// editorial act, and the per-post capability is re-checked inside
			// SMSEO_Apply anyway.
			'permission_callback' => $edit,
			'args'                => array(
				'draft_id' => array( 'type' => 'string', 'required' => true ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/links/suggestions', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'list_link_suggestions' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/links/suggestion/(?P<id>[a-f0-9-]+)/apply', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'apply_link_suggestion' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/links/suggestion/(?P<id>[a-f0-9-]+)/reject', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'reject_link_suggestion' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/links/generate', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'generate_link_suggestions' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/rollback', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rollback' ),
			'permission_callback' => $edit,
			'args'                => array(
				'applied_id' => array( 'type' => 'integer', 'required' => true ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/gate/score', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'gate_score' ),
			'permission_callback' => $edit,
			'args'                => array(
				'post_id' => array( 'type' => 'integer', 'required' => true ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/aeo/overview', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'aeo_overview' ),
			'permission_callback' => $manage,
		) );

		register_rest_route( self::NAMESPACE, '/aeo/prompts', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'aeo_prompts' ),
				'permission_callback' => $manage,
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'aeo_add_prompt' ),
				'permission_callback' => $manage,
				'args'                => array(
					'prompt' => array( 'type' => 'string', 'required' => true ),
				),
			),
		) );

		register_rest_route( self::NAMESPACE, '/aeo/run', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'aeo_run' ),
			'permission_callback' => $manage,
		) );
	}

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	// ── Handlers ─────────────────────────────────────────────────────────

	public static function get_status() {
		$plugin = SMSEO_Plugin::get_instance();
		return rest_ensure_response(
			array(
				'connected'   => SMSEO_License::is_connected(),
				'plan'        => SMSEO_License::plan(),
				'quota'       => $plugin->license->quota( false, true ),
				'seo_plugin'  => SMSEO_Content_Source::detect_seo_plugin(),
				'i18n_plugin' => SMSEO_I18n::detect_plugin(),
				'locales'     => SMSEO_I18n::site_locales(),
			)
		);
	}

	public static function start_audit() {
		$plugin = SMSEO_Plugin::get_instance();
		$plugin->api->put( '/plugin/i18n/locales', array( 'locales' => SMSEO_I18n::site_locales() ) );
		$result = $plugin->api->post( '/plugin/audit/start', array( 'trigger' => 'manual' ), array( 'timeout' => 20 ) );
		// For the hourly run: when the screen that started the audit is closed
		// before it ends, nothing else maps its pages. On aarenocare.ca the
		// first audit's six pages stayed unmapped, so every fix was "yours".
		if ( ! empty( $result['ok'] ) && ! empty( $result['data']['job_id'] ) ) {
			update_option( 'smseo_manual_job_id', sanitize_text_field( $result['data']['job_id'] ), false );
		}
		return self::respond( $result );
	}

	public static function audit_status( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$job_id = (string) $request->get_param( 'job_id' );
		$result = $plugin->api->get( '/plugin/audit/status', array( 'job_id' => $job_id ) );
		if ( ! empty( $result['ok'] ) && ! empty( $result['data']['status'] ) ) {
			self::map_after_audit( $job_id, $result['data'] );
		}
		return self::respond( $result );
	}

	/**
	 * Map pages to WordPress posts once, as soon as an audit is seen to finish.
	 *
	 * This used to run only from the Audit page's JavaScript, so closing the
	 * tab, or a scheduled audit, left every page unmapped and propose_fixes
	 * found no candidates. Doing it here makes it independent of the browser.
	 * The job is claimed before the work so two pollers cannot both run it.
	 *
	 * @param string $job_id Audit job id.
	 * @param array  $job    The /audit/status payload.
	 */
	public static function map_after_audit( $job_id, $job ) {
		if ( '' === $job_id || 'audit_site' !== ( $job['type'] ?? '' ) || 'succeeded' !== ( $job['status'] ?? '' ) ) {
			return;
		}
		if ( get_option( 'smseo_mapped_job' ) === $job_id ) {
			return;
		}
		update_option( 'smseo_mapped_job', $job_id, false );
		ignore_user_abort( true );

		$response = self::resolve_post_ids();
		$failed   = is_wp_error( $response ) || ( $response instanceof WP_REST_Response && $response->get_status() >= 400 );
		if ( $failed ) {
			// Let the next poll or the hourly run try again.
			delete_option( 'smseo_mapped_job' );
		}
	}

	public static function audit_pages( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$query  = array();
		foreach ( array( 'limit', 'offset', 'locale', 'max_score', 'q' ) as $key ) {
			$value = $request->get_param( $key );
			if ( null !== $value && '' !== $value ) {
				$query[ $key ] = (string) $value;
			}
		}
		return self::respond( $plugin->api->get( '/plugin/audit/pages', $query ) );
	}

	public static function audit_page( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->api->get( '/plugin/audit/page/' . rawurlencode( $request->get_param( 'id' ) ) );
		if ( ! empty( $result['ok'] ) && ! empty( $result['data']['drafts'] ) && is_array( $result['data']['drafts'] ) ) {
			$post_id = (int) ( $result['data']['page']['wp_post_id'] ?? 0 );
			foreach ( $result['data']['drafts'] as $i => $draft ) {
				$note = SMSEO_I18n::translation_note( $draft + array( 'wp_post_id' => $post_id ) );
				if ( '' !== $note ) {
					$result['data']['drafts'][ $i ]['translation_note'] = $note;
				}
			}
		}
		return self::respond( $result );
	}

	/**
	 * Match every crawled URL against a real WordPress post.
	 *
	 * The crawler only ever sees rendered HTML over HTTP — it has no idea
	 * which URLs are WordPress posts or what their post ID is, so every page
	 * comes back from a crawl with wp_post_id NULL. Apply refuses on a NULL
	 * wp_post_id (`not_a_wp_post`), which meant it refused on every page,
	 * every time, on every site: nothing has ever actually been applied. The
	 * mapping only exists here, inside WordPress, via url_to_postid() — the
	 * same function core uses to route an incoming request to a post.
	 *
	 * Called once per completed audit rather than per page view: a page open
	 * happens on every click, and url_to_postid() runs a database query.
	 */
	/**
	 * The URL WordPress can route, and whether this view is the original language.
	 *
	 * TranslatePress serves every language under a path prefix (the default one
	 * too, when "force language in original URL" is on), and url_to_postid()
	 * knows nothing of it: with the prefix on, not one page of a site resolved.
	 * A prefix for a non-default language marks a translated view of the same post.
	 *
	 * @return array{0:string,1:bool} URL without the language prefix; true when it is the original language.
	 */
	private static function original_language_url( $url ) {
		$settings = get_option( 'trp_settings', array() );
		if ( ! class_exists( 'TRP_Translate_Press' ) || empty( $settings['url-slugs'] ) ) {
			return array( $url, true );
		}
		$default = isset( $settings['default-language'] ) ? $settings['default-language'] : '';
		$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
		$first   = strtolower( (string) strtok( trim( $path, '/' ), '/' ) );
		if ( '' === $first ) {
			return array( $url, true );
		}
		foreach ( (array) $settings['url-slugs'] as $lang => $slug ) {
			if ( strtolower( (string) $slug ) === $first ) {
				$rest = (string) substr( ltrim( $path, '/' ), strlen( $first ) );
				return array( home_url( '' === $rest ? '/' : $rest ), $lang === $default );
			}
		}
		return array( $url, true );
	}

	/** Two URLs are the same page if they differ only in scheme, www or a trailing slash. */
	private static function same_url( $a, $b ) {
		$norm = function ( $u ) {
			$u = strtolower( preg_replace( '#^https?://(www\.)?#i', '', (string) $u ) );
			return rtrim( strtok( $u, '?#' ), '/' );
		};
		return '' !== $norm( $a ) && $norm( $a ) === $norm( $b );
	}

	/**
	 * The category, tag or other public term whose archive is at this URL.
	 *
	 * Built once per resolve as a map of every public term's archive link, so
	 * a site with many pages does not ask WordPress for each one. Capped: a
	 * site with tens of thousands of tags is not going to have all of them in
	 * one audit, and the map must not exhaust memory.
	 *
	 * @return array{term_id:int,taxonomy:string}|null
	 */
	private static function term_for_url( $url, &$term_links ) {
		if ( null === $term_links ) {
			$term_links = array();
			$terms      = get_terms(
				array(
					'taxonomy'   => get_taxonomies( array( 'public' => true ) ),
					'hide_empty' => false,
					'number'     => 5000,
				)
			);
			foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
				$link = get_term_link( $t );
				if ( ! is_wp_error( $link ) ) {
					$key                = strtolower( rtrim( preg_replace( '#^https?://(www\.)?#i', '', $link ), '/' ) );
					$term_links[ $key ] = array( 'term_id' => (int) $t->term_id, 'taxonomy' => $t->taxonomy );
				}
			}
		}
		$key = strtolower( rtrim( strtok( preg_replace( '#^https?://(www\.)?#i', '', (string) $url ), '?#' ), '/' ) );
		return isset( $term_links[ $key ] ) ? $term_links[ $key ] : null;
	}

	public static function resolve_post_ids() {
		$plugin   = SMSEO_Plugin::get_instance();
		$mappings   = array();
		$offset     = 0;
		$limit      = 200;
		$posts_page = (int) get_option( 'page_for_posts' );
		$front_page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$term_links = null;

		do {
			$page = $plugin->api->get( '/plugin/audit/pages', array(
				'limit'  => (string) $limit,
				'offset' => (string) $offset,
			) );
			if ( ! $page['ok'] ) {
				return self::respond( $page );
			}

			foreach ( $page['data']['pages'] as $row ) {
				list( $lookup_url, $is_original ) = self::original_language_url( $row['url'] );
				// A translated view is not a post of its own, so it must not
				// map to the original post: Apply would write its text there.
				$post_id = $is_original ? url_to_postid( $lookup_url ) : 0;
				// url_to_postid() does not know the "posts page" (Settings >
				// Reading): it is routed as the blog index, not as its page.
				if ( ! $post_id && $is_original && $posts_page && self::same_url( $lookup_url, get_permalink( $posts_page ) ) ) {
					$post_id = $posts_page;
				}
				// Nor does it know a static front page, served at the site root.
				if ( ! $post_id && $is_original && $front_page && self::same_url( $lookup_url, home_url( '/' ) ) ) {
					$post_id = $front_page;
				}
				$term       = ( $post_id || ! $is_original ) ? null : self::term_for_url( $lookup_url, $term_links );
				$mappings[] = array(
					'page_id'      => $row['id'],
					// 0 clears a stale ID from a page that was a post and no
					// longer is, rather than leaving Apply pointed at it.
					'wp_post_id'   => $post_id,
					'wp_post_type' => $post_id ? get_post_type( $post_id ) : null,
					'wp_term_id'   => $term ? $term['term_id'] : 0,
					'wp_taxonomy'  => $term ? $term['taxonomy'] : null,
				);
			}

			$total   = (int) $page['data']['total'];
			$offset += $limit;
		} while ( $offset < $total );

		if ( empty( $mappings ) ) {
			return rest_ensure_response( array( 'resolved' => 0, 'total' => 0 ) );
		}

		$saved = $plugin->api->put( '/plugin/audit/resolve-post-ids', array( 'mappings' => $mappings ) );
		if ( ! $saved['ok'] ) {
			return self::respond( $saved );
		}

		$matched = count( array_filter( $mappings, static function ( $m ) {
			return ! empty( $m['wp_post_id'] ) || ! empty( $m['wp_term_id'] );
		} ) );

		return rest_ensure_response( array( 'resolved' => $matched, 'total' => count( $mappings ) ) );
	}

	public static function create_draft( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond(
			$plugin->api->post(
				'/plugin/audit/draft',
				array(
					'issue_id'       => $request->get_param( 'issue_id' ),
					'field'          => $request->get_param( 'field' ),
					'target_keyword' => $request->get_param( 'target_keyword' ),
				),
				array( 'timeout' => 60 )
			)
		);
	}

	public static function list_drafts() {
		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->api->get( '/plugin/apply/drafts' );
		if ( ! empty( $result['ok'] ) && ! empty( $result['data']['drafts'] ) && is_array( $result['data']['drafts'] ) ) {
			$result['data']['drafts'] = self::prepare_drafts( $result['data']['drafts'] );
		}
		return self::respond( $result );
	}

	/**
	 * The drafts the Fixes queue shows, in the state it shows them.
	 *
	 * Shared with the Dashboard so its "N changes ready" counts the same cards
	 * the queue lists; it used to count every proposed draft, including ones
	 * the queue hides, and said "3 ready" over a queue with nothing to apply.
	 *
	 * @param array $drafts Drafts from /plugin/apply/drafts.
	 * @return array
	 */
	public static function prepare_drafts( array $drafts ) {
		$plugin = SMSEO_Plugin::get_instance();
		// Mark what Apply is bound to refuse, so the queue can say why up
		// front instead of after a click.
		foreach ( $drafts as $i => $draft ) {
			// A description that is already on the image (an earlier Apply, or
			// the same logo placed twice) leaves nothing to do. Retiring it here
			// stops a finished suggestion from sitting in the queue and
			// refusing every click.
			if ( $plugin->apply->alt_already_present( $draft ) ) {
				if ( ! empty( $draft['id'] ) ) {
					$plugin->api->post( '/plugin/apply/drafts/' . rawurlencode( (string) $draft['id'] ) . '/reject' );
				}
				unset( $drafts[ $i ] );
				continue;
			}
			// Already says what the suggestion proposes: done, not stale.
			// Rewriting it would only propose the same change again.
			if ( $plugin->apply->already_done( $draft ) ) {
				if ( ! empty( $draft['id'] ) ) {
					$plugin->api->post( '/plugin/apply/drafts/' . rawurlencode( (string) $draft['id'] ) . '/reject' );
				}
				unset( $drafts[ $i ] );
				continue;
			}
			// A card whose Apply is bound to refuse is never shown. The
			// service rewrites it once; if the rewrite does not fit either,
			// the mismatch is structural and the suggestion is retired.
			if ( $plugin->apply->is_stale( $draft ) ) {
				if ( ! empty( $draft['id'] ) ) {
					$plugin->api->post( '/plugin/apply/drafts/' . rawurlencode( (string) $draft['id'] ) . '/stale' );
				}
				unset( $drafts[ $i ] );
				continue;
			}
			// A change that would orphan a translation needs a person.
			$note = SMSEO_I18n::translation_note( $draft );
			if ( '' !== $note ) {
				$drafts[ $i ]['translation_note'] = $note;
				$drafts[ $i ]['risk']             = 'high';
			}
			$reason = $plugin->apply->inapplicable_reason( $draft );
			if ( '' !== $reason ) {
				$drafts[ $i ]['not_applicable'] = $reason;
			}
		}
		return array_values( $drafts );
	}

	public static function bing_connect( WP_REST_Request $request ) {
		$r = SMSEO_Bing::connect( (string) $request->get_param( 'api_key' ) );
		if ( ! $r['ok'] ) {
			return new WP_Error( 'bing_connect_failed', $r['message'], array( 'status' => 400 ) );
		}
		// Submitting the sitemap right away is the first thing anyone connecting
		// Bing wants; a failure here is shown on the card, not as a failed connect.
		SMSEO_Bing::submit_sitemap();
		return rest_ensure_response( array( 'connected' => true ) );
	}

	/** The Microsoft sign-in address, from the service. */
	public static function bing_oauth_start() {
		return self::respond( SMSEO_Plugin::get_instance()->license->post_with_proof( '/oauth/bing/start' ) );
	}

	/** After the owner signed in: find this site in their account and keep it. */
	public static function bing_oauth_finish() {
		$r = SMSEO_Bing::connect_oauth();
		if ( ! $r['ok'] ) {
			return new WP_Error( 'bing_connect_failed', $r['message'], array( 'status' => 400 ) );
		}
		SMSEO_Bing::submit_sitemap();
		return rest_ensure_response( array( 'connected' => true ) );
	}

	public static function bing_disconnect() {
		SMSEO_Bing::disconnect();
		return rest_ensure_response( array( 'connected' => false ) );
	}

	public static function bing_sitemap() {
		$r = SMSEO_Bing::submit_sitemap();
		if ( ! $r['ok'] ) {
			return new WP_Error( 'bing_sitemap_failed', $r['message'], array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'submitted' => true ) );
	}

	/**
	 * Link suggestions the plugin can actually place.
	 *
	 * The backend suggests from the rendered page, but a link can only go in
	 * text that is in the post's own content. On studiometa.io the posts page
	 * (/blog/) intro comes from the theme template, so a suggestion there was
	 * offered, then refused on Apply. Anything whose paragraph is not in the
	 * post is hidden, and declined with the backend so it is not proposed
	 * again.
	 */
	public static function list_link_suggestions() {
		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->api->get( '/plugin/links/suggestions' );
		if ( ! $result['ok'] ) {
			return self::respond( $result );
		}

		$keep = array();
		foreach ( (array) ( $result['data']['suggestions'] ?? array() ) as $row ) {
			$post = empty( $row['from_wp_post_id'] ) ? null : get_post( (int) $row['from_wp_post_id'] );
			$ok   = $post
				&& '' !== SMSEO_Content_Source::get_paragraph_text( $post, (string) ( $row['context_before'] ?? '' ) );
			if ( $ok ) {
				$keep[] = $row;
			} elseif ( ! empty( $row['id'] ) ) {
				$plugin->api->post( '/plugin/links/suggestions/' . rawurlencode( $row['id'] ) . '/reject' );
			}
		}
		$result['data']['suggestions'] = $keep;
		return self::respond( $result );
	}

	public static function list_regressions() {
		return self::respond( SMSEO_Plugin::get_instance()->api->get( '/plugin/apply/regressions' ) );
	}

	/**
	 * Undo a change that hurt, or keep it.
	 *
	 * Undo goes through the same rollback as the history screen, found by the
	 * backend's id in the local ledger, so it restores from WordPress's own
	 * record of the page and re-checks edit permission on it.
	 */
	public static function answer_regression( WP_REST_Request $request ) {
		$remote_id = (string) $request->get_param( 'id' );
		$plugin    = SMSEO_Plugin::get_instance();

		if ( 'keep' === $request->get_param( 'action' ) ) {
			return self::respond( $plugin->api->post( '/plugin/apply/regressions/' . rawurlencode( $remote_id ) . '/keep' ) );
		}

		global $wpdb;
		$table = SMSEO_DB::table( 'applied' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
		$local = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE remote_id = %s AND rolled_back_at IS NULL ORDER BY id DESC LIMIT 1', $table, $remote_id ) );
		if ( ! $local ) {
			return new WP_Error( 'not_found', __( 'This change is not in this site\'s record, so it cannot be undone from here.', 'studiometa-seo-audit-fix' ), array( 'status' => 404 ) );
		}
		$result = $plugin->apply->rollback( $local, 'regressed_user_confirmed' );
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	/** Send the weekly report now, to the configured address. */
	public static function send_report() {
		$to = SMSEO_Report::recipient();
		$r  = SMSEO_Report::send( $to );
		if ( ! $r['ok'] ) {
			return new WP_Error( 'report_failed', $r['message'], array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'sent' => true, 'to' => $to ) );
	}

	public static function gsc_start() {
		return self::respond( SMSEO_Plugin::get_instance()->license->post_with_proof( '/oauth/google/start' ) );
	}

	public static function gsc_disconnect( WP_REST_Request $request ) {
		return self::respond(
			SMSEO_Plugin::get_instance()->api->post(
				'/oauth/google/disconnect',
				array( 'connection_id' => (string) $request->get_param( 'connection_id' ) )
			)
		);
	}

	public static function reject_draft( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond(
			$plugin->api->post( '/plugin/apply/drafts/' . rawurlencode( $request->get_param( 'id' ) ) . '/reject' )
		);
	}

	/**
	 * The address of a source the site owner chose, for a source suggestion.
	 * The service only checks it is an https address on another site; neither
	 * it nor this plugin opens it.
	 */
	public static function set_source_link( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond(
			$plugin->api->post(
				'/plugin/sources/' . rawurlencode( $request->get_param( 'id' ) ) . '/link',
				array( 'url' => (string) $request->get_param( 'url' ) )
			)
		);
	}

	public static function apply_draft( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->apply->apply_draft( (string) $request->get_param( 'draft_id' ) );

		if ( ! $result['ok'] ) {
			// 409 for a concurrency refusal so the client can tell it apart
			// from a permission problem and offer to regenerate.
			$status = ( 'content_changed' === $result['code'] ) ? 409 : ( 'forbidden' === $result['code'] ? 403 : 400 );
			return new WP_Error( $result['code'], $result['message'], array( 'status' => $status ) );
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Accept a proposed internal link and write it.
	 *
	 * Two steps, deliberately kept separate on the backend:
	 *
	 *   1. accept  — the backend re-validates the suggestion against the
	 *                current page and turns it into an ordinary draft. It can
	 *                refuse here: the paragraph may have been edited, the
	 *                destination unpublished, the anchor reworded.
	 *   2. apply   — the existing draft path, which is where the capability
	 *                check, the before_hash check and the WordPress revision
	 *                happen.
	 *
	 * Going through the draft path rather than writing directly is what makes
	 * a link undoable and measurable in Search Console exactly like a title.
	 */
	public static function apply_link_suggestion( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$id     = (string) $request->get_param( 'id' );

		$accepted = $plugin->api->post( '/plugin/links/suggestions/' . rawurlencode( $id ) . '/accept' );
		if ( ! $accepted['ok'] ) {
			// 409 for "the page moved on", which the UI offers to re-scan for,
			// as distinct from a permission or connection problem.
			$status = in_array(
				$accepted['code'],
				array( 'paragraph_changed', 'anchor_not_in_paragraph', 'target_unavailable', 'suggestion_not_applicable' ),
				true
			) ? 409 : 400;
			return new WP_Error( $accepted['code'], $accepted['message'], array( 'status' => $status ) );
		}

		$draft_id = isset( $accepted['data']['draft_id'] ) ? (string) $accepted['data']['draft_id'] : '';
		if ( ! $draft_id ) {
			return new WP_Error(
				'no_draft',
				__( 'The link could not be prepared for this page.', 'studiometa-seo-audit-fix' ),
				array( 'status' => 500 )
			);
		}

		$result = $plugin->apply->apply_draft( $draft_id );
		if ( ! $result['ok'] ) {
			$status = ( 'content_changed' === $result['code'] ) ? 409 : ( 'forbidden' === $result['code'] ? 403 : 400 );
			return new WP_Error( $result['code'], $result['message'], array( 'status' => $status ) );
		}
		return rest_ensure_response( $result );
	}

	public static function reject_link_suggestion( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$id     = (string) $request->get_param( 'id' );
		$result = $plugin->api->post( '/plugin/links/suggestions/' . rawurlencode( $id ) . '/reject' );
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/** Ask the backend for a fresh set of suggestions. Runs as a job there. */
	public static function generate_link_suggestions( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->api->post( '/plugin/links/suggestions/generate' );
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result['data'] );
	}

	public static function rollback( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->apply->rollback( (int) $request->get_param( 'applied_id' ) );
		if ( ! $result['ok'] ) {
			return new WP_Error( $result['code'], $result['message'], array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	public static function gate_score( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'Not allowed.', 'studiometa-seo-audit-fix' ), array( 'status' => 403 ) );
		}

		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->gate->score(
			$post_id,
			(string) $request->get_param( 'title' ),
			(string) $request->get_param( 'meta_description' ),
			(string) $request->get_param( 'content' ),
			$request->get_param( 'locale' ),
			rest_sanitize_boolean( $request->get_param( 'ai' ) )
		);
		return rest_ensure_response( $result );
	}

	public static function aeo_overview() {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond( $plugin->api->get( '/plugin/aeo/overview' ) );
	}

	public static function aeo_prompts() {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond( $plugin->api->get( '/plugin/aeo/prompts' ) );
	}

	/**
	 * "Check now" on the AI Visibility tab.
	 *
	 * The route this called never existed — the island has posted to
	 * `/aeo/run` since it was written, and every click failed with a REST
	 * "no route" error. The backend endpoint it forwards to
	 * (`/plugin/aeo/run`) already existed and enqueues the same job type the
	 * scheduled check runs; only the WordPress-side wrapper was missing.
	 */
	public static function aeo_run() {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond( $plugin->api->post( '/plugin/aeo/run' ) );
	}

	public static function aeo_add_prompt( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond(
			$plugin->api->post(
				'/plugin/aeo/prompts',
				array(
					'prompt' => (string) $request->get_param( 'prompt' ),
					'locale' => $request->get_param( 'locale' ),
				)
			)
		);
	}

	// ── License, settings, reports ───────────────────────────────────────

	public static function license_free() {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond( $plugin->license->start_free() );
	}

	public static function license_activate( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$key    = (string) $request->get_param( 'license_key' );

		// An empty key with confirm_replace is the Reactivate button: it reuses
		// the key already stored rather than asking the customer to paste it
		// again from an email they may no longer have.
		if ( '' === $key ) {
			$key = get_option( 'smseo_license_key', '' );
		}
		if ( '' === $key ) {
			return new WP_Error(
				'missing_key',
				__( 'Enter your license key.', 'studiometa-seo-audit-fix' ),
				array( 'status' => 400 )
			);
		}

		$result = $plugin->license->activate( $key, (bool) $request->get_param( 'confirm_replace' ) );

		// needs_confirmation is a successful response carrying a question, not
		// an error: the license is at its site limit and the UI asks whether to
		// release the oldest site.
		if ( $result['ok'] && ! empty( $result['data']['needs_confirmation'] ) ) {
			return rest_ensure_response( $result['data'] );
		}
		return self::respond( $result );
	}

	/** Keep a page out of search (a soft 404), or undo that. */
	public static function set_noindex( WP_REST_Request $request ) {
		$term_id = (int) $request->get_param( 'term_id' );
		if ( $term_id ) {
			$taxonomy = sanitize_key( (string) $request->get_param( 'taxonomy' ) );
			if ( ! taxonomy_exists( $taxonomy ) || ! term_exists( $term_id, $taxonomy ) || ! current_user_can( 'edit_term', $term_id ) ) {
				return new WP_Error( 'forbidden', __( 'You are not allowed to change this page.', 'studiometa-seo-audit-fix' ), array( 'status' => 403 ) );
			}
			$result = SMSEO_Content_Source::set_term_noindex( $term_id, $taxonomy, (bool) $request->get_param( 'on' ) );
			if ( is_wp_error( $result ) ) {
				return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
			}
			return rest_ensure_response( array( 'noindex' => (bool) $request->get_param( 'on' ) ) );
		}
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to change this page.', 'studiometa-seo-audit-fix' ), array( 'status' => 403 ) );
		}
		$on     = (bool) $request->get_param( 'on' );
		$result = SMSEO_Content_Source::set_noindex( $post_id, $on );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}
		// Search engines learn of the change on their next visit; IndexNow asks now.
		SMSEO_IndexNow::ping_post( $post_id );
		return rest_ensure_response( array( 'noindex' => $on ) );
	}

	/** Point a page at the main page on the same topic (rel=canonical), or undo. */
	public static function set_canonical( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to change this page.', 'studiometa-seo-audit-fix' ), array( 'status' => 403 ) );
		}
		$url = trim( (string) $request->get_param( 'url' ) );
		// Only a page of this site: a canonical to another domain hands this
		// page's standing to it.
		if ( '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return new WP_Error( 'bad_url', __( 'The main page must be on this site.', 'studiometa-seo-audit-fix' ), array( 'status' => 400 ) );
		}
		// The audit names pages without their trailing slash; a canonical must be
		// the address the page is really served at, so the site's own setting
		// decides.
		if ( '' !== $url && ! wp_parse_url( $url, PHP_URL_QUERY ) && ! preg_match( '/\.[a-z0-9]{2,5}$/i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			$url = user_trailingslashit( untrailingslashit( $url ) );
		}
		$result = SMSEO_Content_Source::set_canonical( $post_id, '' === $url ? null : $url );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}
		SMSEO_IndexNow::ping_post( $post_id );
		return rest_ensure_response( array( 'canonical' => '' === $url ? null : $url ) );
	}

	/** Give a page its main heading (promote its H2, or add its title), or undo. */
	public static function set_main_heading( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to change this page.', 'studiometa-seo-audit-fix' ), array( 'status' => 403 ) );
		}
		$result = SMSEO_Content_Source::set_main_heading( $post_id, (string) $request->get_param( 'mode' ), (string) $request->get_param( 'text' ) );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}
		SMSEO_IndexNow::ping_post( $post_id );
		return rest_ensure_response( array( 'done' => true ) );
	}

	/** The search title and description a translated page shows. */
	public static function save_i18n_override( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to change this page.', 'studiometa-seo-audit-fix' ), array( 'status' => 403 ) );
		}
		$lang     = (string) $request->get_param( 'lang' );
		$settings = get_option( 'trp_settings', array() );
		if ( ! in_array( $lang, (array) ( $settings['translation-languages'] ?? array() ), true ) || $lang === ( $settings['default-language'] ?? '' ) ) {
			return new WP_Error( 'bad_language', __( 'This language is not one of the site\'s translations.', 'studiometa-seo-audit-fix' ), array( 'status' => 400 ) );
		}
		SMSEO_I18n::set_override( $post_id, $lang, $request->get_param( 'title' ), $request->get_param( 'meta_description' ) );
		if ( 'yoast' === SMSEO_Content_Source::detect_seo_plugin() ) {
			wp_update_post( array( 'ID' => $post_id ) ); // Yoast's cached head.
		}
		return rest_ensure_response( array( 'saved' => SMSEO_I18n::overrides( $post_id )[ $lang ] ?? array() ) );
	}

	/** The post behind a crawled address (language prefix stripped), or 0. */
	public static function post_id_for_url( $url ) {
		list( $lookup, ) = self::original_language_url( (string) $url );
		$id = url_to_postid( $lookup );
		if ( ! $id && 'page' === get_option( 'show_on_front' ) && self::same_url( $lookup, home_url( '/' ) ) ) {
			$id = (int) get_option( 'page_on_front' );
		}
		return (int) $id;
	}

	public static function license_deactivate() {
		SMSEO_Plugin::get_instance()->license->deactivate();
		return rest_ensure_response( array( 'disconnected' => true ) );
	}

	/**
	 * Pay for a plan from inside the plugin.
	 *
	 * The checkout carries this site's license, so paying upgrades the license
	 * already here (a Free one included) instead of issuing a second key the
	 * customer would have to find and paste. Upgrade buttons used to open the
	 * public pricing page, which does exactly that.
	 */
	public static function billing_checkout( WP_REST_Request $request ) {
		$back   = SMSEO_Admin::upgrade_url( false );
		$result = SMSEO_Plugin::get_instance()->api->post(
			'/stripe/checkout',
			array(
				'plan'        => (string) $request->get_param( 'plan' ),
				'success_url' => add_query_arg( 'checkout', 'done', $back ),
				'cancel_url'  => $back,
			),
			array( 'timeout' => 20 )
		);
		return self::respond( $result );
	}

	/** Stripe's own page for the card, invoices, plan changes and cancelling. */
	public static function billing_portal() {
		$result = SMSEO_Plugin::get_instance()->api->post(
			'/stripe/portal',
			array( 'return_url' => SMSEO_Admin::upgrade_url( false ) ),
			array( 'timeout' => 20 )
		);
		return self::respond( $result );
	}

	/**
	 * Save settings.
	 *
	 * An explicit allow-list with a cast per option. Looping over the request
	 * body and calling update_option on whatever it names would let any
	 * administrator-level request write any WordPress option — including ones
	 * belonging to other plugins.
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$booleans = array(
			'smseo_gate_enabled',
			'smseo_gate_block_publish',
			'smseo_llms_txt_enabled',
			'smseo_indexnow',
			'smseo_weekly_report',
			'smseo_show_byline',
			'smseo_archive_header',
		);

		foreach ( $booleans as $key ) {
			if ( null === $request->get_param( $key ) ) {
				continue;
			}
			update_option( $key, (int) ( (bool) $request->get_param( $key ) ) );
		}

		// Shown as "on" in Settings, kept as "off" so a site that never saved
		// Settings gets structured data.
		if ( null !== $request->get_param( 'smseo_schema_on' ) ) {
			update_option( SMSEO_Schema::OFF_OPTION, (int) ! (bool) $request->get_param( 'smseo_schema_on' ) );
		}

		// Settings the service holds, sent only for the fields this save touched.
		$remote = array();

		// Pages to leave out of audits: one address or pattern per line. Kept as
		// typed here and sent to the service, which does the matching.
		$previous_paths = (string) get_option( 'smseo_excluded_paths', '' );
		$paths_param    = $request->get_param( 'smseo_excluded_paths' );
		if ( null !== $paths_param ) {
			$lines = array_map( 'sanitize_text_field', array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $paths_param ) ) );
			$lines = array_slice( array_values( array_unique( array_filter( $lines, 'strlen' ) ) ), 0, 100 );
			update_option( 'smseo_excluded_paths', implode( "\n", $lines ) );
			$remote['excluded_paths'] = $lines;
		}

		// The autopilot and its budget live with the service, which runs it
		// and clamps the numbers to the plan; nothing is kept here.
		if ( null !== $request->get_param( 'smseo_autopilot' ) ) {
			$remote['autopilot'] = array(
				'enabled'  => (bool) $request->get_param( 'smseo_autopilot' ),
				'rewrites' => max( 0, (int) $request->get_param( 'smseo_autopilot_rewrites' ) ),
				'searches' => max( 0, (int) $request->get_param( 'smseo_autopilot_searches' ) ),
			);
		}
		if ( $remote && SMSEO_License::is_connected() ) {
			$synced = SMSEO_Plugin::get_instance()->api->put( '/plugin/license/site-settings', $remote );
			if ( empty( $synced['ok'] ) ) {
				// The list shown must be the list the service holds.
				if ( isset( $remote['excluded_paths'] ) ) {
					update_option( 'smseo_excluded_paths', $previous_paths );
				}
				return new WP_Error( 'sync_failed', __( 'Could not save these settings with the service. The page list was left as it was; please try again.', 'studiometa-seo-audit-fix' ), array( 'status' => 502 ) );
			}
			SMSEO_Plugin::get_instance()->license->quota( true, true );
		}

		$report_email = $request->get_param( 'smseo_report_email' );
		if ( null !== $report_email ) {
			// Empty means "the site admin email"; anything else must be a valid address.
			$clean = sanitize_email( (string) $report_email );
			update_option( 'smseo_report_email', $clean );
		}
		if ( null !== $request->get_param( 'smseo_weekly_report' ) ) {
			SMSEO_Report::schedule();
		}

		$schedule = $request->get_param( 'smseo_schedule' );
		if ( null !== $schedule ) {
			$allowed = array( 'off', 'daily', 'weekly', 'monthly' );
			update_option( 'smseo_schedule', in_array( $schedule, $allowed, true ) ? $schedule : 'weekly' );
			SMSEO_Cron::reschedule();
		}

		// Rewrite rules only change when the llms.txt setting does, and
		// flushing them is expensive enough not to do on every save.
		if ( null !== $request->get_param( 'smseo_llms_txt_enabled' ) ) {
			SMSEO_Schema::flush_rewrites();
			if ( get_option( 'smseo_llms_txt_enabled', 0 ) ) {
				SMSEO_Schema::refresh_llms_txt( SMSEO_Plugin::get_instance()->api );
			}
		}

		return rest_ensure_response( array( 'saved' => true ) );
	}

	public static function build_bill96( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		$locale = $request->get_param( 'locale' );
		return self::respond(
			$plugin->api->post( '/plugin/i18n/bill96', array( 'locale' => $locale ? $locale : 'fr-CA' ) )
		);
	}

	public static function aeo_delete_prompt( WP_REST_Request $request ) {
		$plugin = SMSEO_Plugin::get_instance();
		return self::respond(
			$plugin->api->delete( '/plugin/aeo/prompts/' . rawurlencode( $request->get_param( 'id' ) ) )
		);
	}

	/**
	 * Write a first draft of a page that answers a tracked question, and save it
	 * as an UNPUBLISHED post. Nothing goes live: the owner opens it, fills the
	 * [ADD: ...] placeholders, edits and publishes it themselves.
	 */
	public static function aeo_create_page( WP_REST_Request $request ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to create posts.', 'studiometa-seo-audit-fix' ), array( 'status' => 403 ) );
		}

		$plugin = SMSEO_Plugin::get_instance();
		$result = $plugin->api->post(
			'/plugin/aeo/prompts/' . rawurlencode( $request->get_param( 'id' ) ) . '/page',
			array(),
			array( 'timeout' => 90 )
		);
		if ( ! $result['ok'] ) {
			return self::respond( $result );
		}

		$page = isset( $result['data']['page'] ) ? $result['data']['page'] : array();
		if ( empty( $page['title'] ) || empty( $page['blocks'] ) || ! is_array( $page['blocks'] ) ) {
			return new WP_Error( 'bad_response', __( 'The service returned a page we could not use.', 'studiometa-seo-audit-fix' ), array( 'status' => 502 ) );
		}

		// Plain text in, block markup out: every string is escaped, so nothing the
		// model wrote can become markup or script. Links to the site's own pages
		// come from the service's inventory, and only addresses on this host.
		$content = SMSEO_Improve::blocks_markup( $page['blocks'] )
			. SMSEO_Improve::related_markup( isset( $page['related'] ) ? $page['related'] : array() );

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => sanitize_text_field( $page['title'] ),
					'post_content' => $content,
					'post_status'  => 'draft',
					'post_type'    => 'post',
					'post_author'  => get_current_user_id(),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$meta_saved = false;
		if ( ! empty( $page['meta_description'] ) ) {
			$meta_saved = true === SMSEO_Content_Source::set_meta_description( $post_id, sanitize_text_field( $page['meta_description'] ) );
		}

		return rest_ensure_response(
			array(
				'post_id'      => (int) $post_id,
				'edit_url'     => get_edit_post_link( $post_id, 'raw' ),
				'title'        => get_the_title( $post_id ),
				'placeholders' => isset( $page['placeholders'] ) ? (int) $page['placeholders'] : 0,
				'notes'        => isset( $page['notes'] ) && is_array( $page['notes'] ) ? array_map( 'sanitize_text_field', $page['notes'] ) : array(),
				'words'        => isset( $page['words'] ) ? (int) $page['words'] : 0,
				'meta_saved'   => $meta_saved,
			)
		);
	}

	/** Map an API client result onto a REST response. */
	private static function respond( array $result ) {
		if ( $result['ok'] ) {
			return rest_ensure_response( $result['data'] );
		}
		$status = $result['status'] >= 400 ? $result['status'] : 502;
		return new WP_Error( $result['code'], $result['message'], array( 'status' => $status ) );
	}
}
