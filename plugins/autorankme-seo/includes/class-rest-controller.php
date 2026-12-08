<?php
/**
 * REST API endpoints under /wp-json/autorankme/v1/
 *
 * AutoRankMe SaaS calls these to read site state and (eventually) push content.
 * Phase 1 ships ping + snapshot only — publishing comes in Phase 2.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_REST_Controller {

	const NAMESPACE_BASE = 'autorankme/v1';

	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_BASE,
			'/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_ping' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_BASE,
			'/snapshot',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_snapshot' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Publisher: create or update a post via the active page builder
		register_rest_route(
			self::NAMESPACE_BASE,
			'/posts',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_create_post' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_BASE,
			'/posts/(?P<id>\d+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( __CLASS__, 'handle_update_post' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Render: returns the rendered HTML of a post for in-app preview
		register_rest_route(
			self::NAMESPACE_BASE,
			'/posts/(?P<id>\d+)/render',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_render_post' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Surgical fixer
		register_rest_route(
			self::NAMESPACE_BASE,
			'/fix',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_fix' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_BASE,
			'/fix/bulk',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_fix_bulk' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Active link scan: sitemap + internal links (legacy synchronous)
		register_rest_route(
			self::NAMESPACE_BASE,
			'/scan/links',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_scan_links' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 5: Optimization status (schema, featured image, links per post)
		register_rest_route(
			self::NAMESPACE_BASE,
			'/optimization-status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_optimization_status' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 5: Internal link candidates
		register_rest_route(
			self::NAMESPACE_BASE,
			'/internal-link-candidates',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_internal_link_candidates' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 5: Underlinked pages (pages with fewer than N internal links)
		register_rest_route(
			self::NAMESPACE_BASE,
			'/internal-link-candidates/underlinked',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_underlinked_pages' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 5: Auto-generate OG image for a post
		register_rest_route(
			self::NAMESPACE_BASE,
			'/og-image/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_og_image' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 5: Flush cache for a post
		register_rest_route(
			self::NAMESPACE_BASE,
			'/cache/flush/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_cache_flush_post' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 5: Flush entire site cache
		register_rest_route(
			self::NAMESPACE_BASE,
			'/cache/flush-all',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_cache_flush_all' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 5: Detect caching plugin
		register_rest_route(
			self::NAMESPACE_BASE,
			'/cache/detect',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_cache_detect' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		// Phase 6A: Render-time scanner
		register_rest_route( self::NAMESPACE_BASE, '/render-scan/start', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'handle_render_scan_start' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/render-scan/status', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_render_scan_status' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/render-scan/tick', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'handle_render_scan_tick' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/render-scan/results', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_render_scan_results' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/render-scan/cancel', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'handle_render_scan_cancel' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );

		// Phase 6B: CWV optimizer settings
		register_rest_route( self::NAMESPACE_BASE, '/cwv/settings', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_cwv_get_settings' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/cwv/settings', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'handle_cwv_update_settings' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );

		// Phase 6C: Heartbeat
		register_rest_route( self::NAMESPACE_BASE, '/heartbeat/run', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'handle_heartbeat_run' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/heartbeat/last', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_heartbeat_last' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );

		// Phase 6D: Auto-redirects
		register_rest_route( self::NAMESPACE_BASE, '/redirects/candidates', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_redirect_candidates' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/redirects/apply', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'handle_redirect_apply' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );
		register_rest_route( self::NAMESPACE_BASE, '/redirects', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_redirect_list' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );

		// Phase 6E: Staleness monitor
		register_rest_route( self::NAMESPACE_BASE, '/staleness/scan', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'handle_staleness_scan' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );

		// Phase 6E: Content refresh — append paragraph + update date
		register_rest_route( self::NAMESPACE_BASE, '/refresh/(?P<id>\d+)', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'handle_refresh' ),
			'permission_callback' => array( __CLASS__, 'check_token' ),
		) );

		// Background scanner: chunked, persistent, scales to large sites
		register_rest_route(
			self::NAMESPACE_BASE,
			'/scan/start',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_scan_start' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);
		register_rest_route(
			self::NAMESPACE_BASE,
			'/scan/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_scan_status' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);
		register_rest_route(
			self::NAMESPACE_BASE,
			'/scan/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_scan_cancel' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);
		register_rest_route(
			self::NAMESPACE_BASE,
			'/scan/tick',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_scan_tick' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);
	}

	/**
	 * Permission check: callers must present the same token the user pasted
	 * into the plugin settings page.
	 */
	public static function check_token( WP_REST_Request $request ) {
		$token  = Autorankme_Plugin::get_token();
		$header = $request->get_header( 'authorization' );

		if ( empty( $token ) ) {
			return new WP_Error( 'autorankme_not_connected', 'Plugin not connected.', array( 'status' => 401 ) );
		}
		if ( empty( $header ) || stripos( $header, 'Bearer ' ) !== 0 ) {
			return new WP_Error( 'autorankme_no_auth', 'Missing bearer token.', array( 'status' => 401 ) );
		}
		$presented = trim( substr( $header, 7 ) );
		if ( ! hash_equals( $token, $presented ) ) {
			return new WP_Error( 'autorankme_bad_token', 'Invalid token.', array( 'status' => 403 ) );
		}
		return true;
	}

	public static function handle_ping( WP_REST_Request $request ) {
		return rest_ensure_response(
			array(
				'ok'             => true,
				'plugin_version' => AUTORANKME_VERSION,
				'wp_version'     => get_bloginfo( 'version' ),
				'site_id'        => Autorankme_Plugin::get_site_id(),
			)
		);
	}

	public static function handle_snapshot( WP_REST_Request $request ) {
		return rest_ensure_response( Autorankme_Page_Builder_Detector::site_inventory() );
	}

	public static function handle_create_post( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-publisher.php';
		$payload = $request->get_json_params();
		$result  = Autorankme_Publisher::create_or_update( (array) $payload );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				array( 'error' => $result->get_error_message() ),
				400
			);
		}

		// Phase 5: Auto-flush cache after publish + generate OG image if missing
		if ( ! empty( $result['post_id'] ) ) {
			require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
			Autorankme_Cache_Flusher::flush_post( $result['post_id'] );

			// Generate OG image if no featured image was provided
			if ( empty( $result['featured_media'] ) ) {
				require_once AUTORANKME_PLUGIN_DIR . 'includes/class-og-image-generator.php';
				$og_result = Autorankme_OG_Image_Generator::maybe_generate( $result['post_id'] );
				if ( $og_result['generated'] ) {
					$result['og_image_generated'] = true;
					$result['og_image_url'] = $og_result['url'] ?? '';
				}
			}
		}

		return rest_ensure_response( $result );
	}

	public static function handle_render_post( WP_REST_Request $request ) {
		$post_id = absint( $request['id'] );
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return new WP_REST_Response( array( 'error' => 'Post not found' ), 404 );
		}
		// Render via the_content filter so shortcodes/blocks are expanded
		$rendered = apply_filters( 'the_content', $post->post_content );
		$featured_url = '';
		$thumb_id = get_post_thumbnail_id( $post_id );
		if ( $thumb_id ) {
			$featured_url = wp_get_attachment_image_url( $thumb_id, 'large' ) ?: '';
		}
		return rest_ensure_response(
			array(
				'post_id'      => $post_id,
				'title'        => get_the_title( $post ),
				'rendered'     => $rendered,
				'featured_url' => $featured_url,
				'public_url'   => get_permalink( $post_id ),
				'edit_url'     => admin_url( "post.php?post={$post_id}&action=edit" ),
				'status'       => $post->post_status,
			)
		);
	}

	public static function handle_fix( WP_REST_Request $request ) {
		$payload = (array) $request->get_json_params();
		$post_id = absint( $payload['post_id'] ?? 0 );
		$type    = sanitize_key( $payload['fix_type'] ?? '' );
		$data    = (array) ( $payload['payload'] ?? array() );
		$page_url = isset( $payload['page_url'] ) ? esc_url_raw( $payload['page_url'] ) : '';

		// post_id is the cheap path — but ARM doesn't always have it
		// (plugin-only sites store the page_url on the issue row, not
		// the WP-side post id). Fall back to a slug-based lookup so
		// ARM can apply fixes without a separate "find post" round-trip.
		if ( ! $post_id && $page_url !== '' ) {
			$post_id = self::resolve_post_id_from_url( $page_url );
		}

		if ( ! $post_id || ! $type ) {
			return new WP_REST_Response(
				array(
					'error' => 'fix_type required, plus post_id OR a page_url that resolves to a post on this site',
					'page_url_received' => $page_url,
				),
				400
			);
		}
		$result = Autorankme_Fixer::apply( $post_id, $type, $data );

		// Phase 5: Auto-flush cache after successful fix
		if ( ! empty( $result['success'] ) ) {
			require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
			$flush = Autorankme_Cache_Flusher::flush_post( $post_id );
			$result['cache_flushed'] = $flush['flushed'];
			$result['cache_plugin']  = $flush['plugin'];
		}

		return rest_ensure_response( $result );
	}

	public static function handle_scan_links( WP_REST_Request $request ) {
		$payload = (array) $request->get_json_params();
		$mode = sanitize_key( $payload['mode'] ?? 'sitemap' );
		$sitemap_limit  = absint( $payload['sitemap_limit'] ?? 200 );
		$post_limit     = absint( $payload['post_limit'] ?? 30 );
		$time_budget    = absint( $payload['time_budget'] ?? 50 );

		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-link-scanner.php';

		// Bump PHP execution time so HEAD checks don't get killed mid-batch
		@set_time_limit( $time_budget + 30 );

		$out = array(
			'sitemap_dead'    => array(),
			'sitemap_checked' => 0,
			'sitemap_total'   => 0,
			'broken_inlinks'  => array(),
			'posts_scanned'   => 0,
			'links_checked'   => 0,
			'truncated'       => false,
			'mode'            => $mode,
		);
		if ( $mode === 'sitemap' || $mode === 'both' ) {
			$r = Autorankme_Link_Scanner::scan_sitemap( $sitemap_limit, $time_budget );
			$out['sitemap_dead']    = $r['dead'];
			$out['sitemap_checked'] = $r['checked'];
			$out['sitemap_total']   = $r['total'];
			$out['truncated']       = $out['truncated'] || $r['truncated'];
		}
		if ( $mode === 'internal' || $mode === 'both' ) {
			$r = Autorankme_Link_Scanner::scan_internal_links( $post_limit, $time_budget );
			$out['broken_inlinks'] = $r['broken'];
			$out['posts_scanned']  = $r['posts_scanned'];
			$out['links_checked']  = $r['links_checked'];
			$out['truncated']      = $out['truncated'] || $r['truncated'];
		}
		return rest_ensure_response( $out );
	}

	public static function handle_scan_start( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-background-scanner.php';
		$payload = (array) $request->get_json_params();
		return rest_ensure_response( Autorankme_Background_Scanner::start( $payload ) );
	}

	public static function handle_scan_status( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-background-scanner.php';
		return rest_ensure_response( Autorankme_Background_Scanner::status() );
	}

	public static function handle_scan_cancel( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-background-scanner.php';
		return rest_ensure_response( Autorankme_Background_Scanner::cancel() );
	}

	public static function handle_scan_tick( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-background-scanner.php';
		Autorankme_Background_Scanner::tick();
		return rest_ensure_response( Autorankme_Background_Scanner::status() );
	}

	public static function handle_fix_bulk( WP_REST_Request $request ) {
		$payload = (array) $request->get_json_params();
		$fixes = (array) ( $payload['fixes'] ?? array() );
		$results = array();
		foreach ( $fixes as $fix ) {
			$pid = absint( $fix['post_id'] ?? 0 );
			$type = sanitize_key( $fix['fix_type'] ?? '' );
			$data = (array) ( $fix['payload'] ?? array() );
			if ( ! $pid || ! $type ) {
				$results[] = array( 'success' => false, 'message' => 'invalid fix' );
				continue;
			}
			$results[] = Autorankme_Fixer::apply( $pid, $type, $data );
		}
		return rest_ensure_response( array( 'results' => $results ) );
	}

	public static function handle_update_post( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-publisher.php';
		$payload = (array) $request->get_json_params();
		$payload['existing_post_id'] = absint( $request['id'] );
		$result = Autorankme_Publisher::create_or_update( $payload );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				array( 'error' => $result->get_error_message() ),
				400
			);
		}
		return rest_ensure_response( $result );
	}

	// ── Phase 5: Optimization Status ──

	public static function handle_optimization_status( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-internal-links.php';
		$limit = absint( $request->get_param( 'limit' ) ?? 500 );
		return rest_ensure_response( Autorankme_Post_Meta::get_optimization_status( $limit ) );
	}

	// ── Phase 5: Internal Link Candidates ──

	public static function handle_internal_link_candidates( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-internal-links.php';
		$opts = array(
			'post_type'       => $request->get_param( 'post_type' ) ?? 'post,page',
			'limit'           => absint( $request->get_param( 'limit' ) ?? 500 ),
			'include_content' => (bool) ( $request->get_param( 'include_content' ) ?? true ),
		);
		return rest_ensure_response( Autorankme_Internal_Links::get_candidates( $opts ) );
	}

	public static function handle_underlinked_pages( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-internal-links.php';
		$threshold = absint( $request->get_param( 'threshold' ) ?? 3 );
		$limit     = absint( $request->get_param( 'limit' ) ?? 50 );
		return rest_ensure_response( Autorankme_Internal_Links::get_underlinked_pages( $threshold, $limit ) );
	}

	// ── Phase 5: OG Image Generator ──

	public static function handle_og_image( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-og-image-generator.php';
		$post_id = absint( $request['id'] );
		$payload = (array) $request->get_json_params();
		$force = (bool) ( $payload['force'] ?? false );
		$result = Autorankme_OG_Image_Generator::maybe_generate( $post_id, $force );

		// Flush cache if image was generated
		if ( $result['generated'] ) {
			require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
			Autorankme_Cache_Flusher::flush_post( $post_id );
		}

		return rest_ensure_response( $result );
	}

	// ── Phase 6A: Render Scanner ──

	public static function handle_render_scan_start( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-render-scanner.php';
		return rest_ensure_response( Autorankme_Render_Scanner::start() );
	}

	public static function handle_render_scan_status( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-render-scanner.php';
		return rest_ensure_response( Autorankme_Render_Scanner::status() );
	}

	public static function handle_render_scan_tick( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-render-scanner.php';
		Autorankme_Render_Scanner::tick();
		return rest_ensure_response( Autorankme_Render_Scanner::status() );
	}

	public static function handle_render_scan_results( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-render-scanner.php';
		$results = Autorankme_Render_Scanner::results();
		$issues_count = 0;
		foreach ( $results as $r ) {
			$issues_count += count( $r['issues'] ?? array() );
		}
		return rest_ensure_response( array(
			'pages'  => $results,
			'total'  => count( $results ),
			'issues' => $issues_count,
		) );
	}

	public static function handle_render_scan_cancel( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-render-scanner.php';
		return rest_ensure_response( Autorankme_Render_Scanner::cancel() );
	}

	// ── Phase 6B: CWV Optimizer ──

	public static function handle_cwv_get_settings( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cwv-optimizer.php';
		return rest_ensure_response( Autorankme_CWV_Optimizer::get_settings() );
	}

	public static function handle_cwv_update_settings( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cwv-optimizer.php';
		$payload = (array) $request->get_json_params();
		return rest_ensure_response( Autorankme_CWV_Optimizer::update_settings( $payload ) );
	}

	// ── Phase 6C: Heartbeat ──

	public static function handle_heartbeat_run( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-heartbeat.php';
		Autorankme_Heartbeat::run();
		return rest_ensure_response( array( 'success' => true, 'message' => 'Heartbeat sent' ) );
	}

	public static function handle_heartbeat_last( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-heartbeat.php';
		return rest_ensure_response( Autorankme_Heartbeat::get_last() );
	}

	// ── Phase 6D: Auto-Redirects ──

	public static function handle_redirect_candidates( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-auto-redirect.php';
		return rest_ensure_response( Autorankme_Auto_Redirect::find_candidates() );
	}

	public static function handle_redirect_apply( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-auto-redirect.php';
		$payload = (array) $request->get_json_params();
		$from = $payload['from'] ?? '';
		$to = $payload['to'] ?? '';
		if ( ! $from || ! $to ) {
			return new WP_REST_Response( array( 'error' => 'from and to required' ), 400 );
		}
		return rest_ensure_response( Autorankme_Auto_Redirect::apply_redirect( $from, $to ) );
	}

	public static function handle_redirect_list( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-auto-redirect.php';
		return rest_ensure_response( Autorankme_Auto_Redirect::get_redirects() );
	}

	// ── Phase 6E: Staleness Monitor ──

	public static function handle_staleness_scan( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-staleness-monitor.php';
		$threshold = absint( $request->get_param( 'threshold_days' ) ?? 90 );
		return rest_ensure_response( Autorankme_Staleness_Monitor::scan( $threshold ) );
	}

	// ── Phase 6E: Content Refresh ──

	public static function handle_refresh( WP_REST_Request $request ) {
		$post_id = absint( $request['id'] );
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_REST_Response( array( 'success' => false, 'message' => 'Post not found' ), 404 );
		}

		$payload = (array) $request->get_json_params();
		$paragraph = $payload['paragraph'] ?? '';
		if ( empty( $paragraph ) ) {
			return new WP_REST_Response( array( 'success' => false, 'message' => 'paragraph required' ), 400 );
		}

		// Append paragraph to post content
		$content = $post->post_content;
		$content .= "\n\n" . $paragraph;

		// Update post content + modified date
		$result = wp_update_post( array(
			'ID'                => $post_id,
			'post_content'      => $content,
			'post_modified'     => current_time( 'mysql' ),
			'post_modified_gmt' => current_time( 'mysql', true ),
		) );

		if ( is_wp_error( $result ) ) {
			return rest_ensure_response( array(
				'success' => false,
				'message' => $result->get_error_message(),
			) );
		}

		// Flush cache so the update is visible immediately
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
		Autorankme_Cache_Flusher::flush_post( $post_id );

		return rest_ensure_response( array(
			'success'  => true,
			'post_id'  => $post_id,
			'message'  => 'Content refreshed and date updated',
		) );
	}

	// ── Phase 5: Cache Flushing ──

	public static function handle_cache_flush_post( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
		$post_id = absint( $request['id'] );
		return rest_ensure_response( Autorankme_Cache_Flusher::flush_post( $post_id ) );
	}

	public static function handle_cache_flush_all( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
		return rest_ensure_response( Autorankme_Cache_Flusher::flush_all() );
	}

	public static function handle_cache_detect( WP_REST_Request $request ) {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
		return rest_ensure_response( Autorankme_Cache_Flusher::detect() );
	}

	/**
	 * Resolve a WP post_id from a page URL. Used by /fix when ARM only
	 * has the page_url (plugin-only sites where ARM never had a chance
	 * to capture the post id).
	 *
	 * Strategy:
	 *   1. Try url_to_postid() — WP core, fast, handles permalinks.
	 *   2. Fall back to slug match against post types {post, page} —
	 *      catches custom permalink structures where url_to_postid
	 *      returns 0 (e.g. category-prefixed URLs that core doesn't
	 *      always parse).
	 * Returns 0 if no match.
	 */
	private static function resolve_post_id_from_url( string $url ): int {
		// Strip query/fragment for cleanliness
		$url = strtok( $url, '?#' );

		$pid = (int) url_to_postid( $url );
		if ( $pid > 0 ) {
			return $pid;
		}

		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( $path === '' ) {
			// Homepage — return the static front page id if configured.
			$front = (int) get_option( 'page_on_front' );
			return $front > 0 ? $front : 0;
		}
		$parts = explode( '/', $path );
		$slug = sanitize_title( end( $parts ) );
		if ( $slug === '' ) {
			return 0;
		}

		// Slug fallback across ALL public post types — vegaspennyslots and
		// similar sites use custom types ('online_casinos', 'review', etc.)
		// that the v0.8.3 fallback (post + page only) couldn't resolve, so
		// every fix on a custom-type URL bounced with HTTP 400.
		$public_types = get_post_types( array( 'public' => true ), 'names' );
		if ( ! empty( $public_types ) ) {
			$found = get_page_by_path( $slug, OBJECT, array_values( $public_types ) );
			if ( $found && ! is_wp_error( $found ) ) {
				return (int) $found->ID;
			}
		}

		return 0;
	}
}
