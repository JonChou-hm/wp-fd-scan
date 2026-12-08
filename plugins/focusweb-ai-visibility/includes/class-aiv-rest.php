<?php
/**
 * Read-only agent endpoints (REST) + registration with the official
 * WordPress Abilities API when available (WP 6.9+), so the WordPress MCP
 * Adapter and other bridges can discover and run the same capability.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Rest {

	const NS = 'focusweb-ai-visibility/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );

		// WordPress 6.9+ fires wp_abilities_api_categories_init, then
		// wp_abilities_api_init; abilities must be registered inside that
		// action. abilities_api_init is the name pre-release builds used —
		// kept as a fallback, harmless where it never fires.
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		add_action( 'abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/** Slug of the Abilities API category this plugin's abilities belong to. */
	const ABILITY_CATEGORY = 'focusweb-ai-visibility';

	/** Whether the ability has been registered already (both hook names may fire). */
	private static $ability_registered = false;

	public static function register_routes() {
		// The agent endpoints publish content to AI agents, so they exist only
		// in Full optimization mode. /referral is an analytics beacon and stays.
		if ( FOCUAIVI_Mode::is_full() ) {
			register_rest_route(
				self::NS,
				'/site-info',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'site_info' ),
					'permission_callback' => '__return_true',
				)
			);

			register_rest_route(
				self::NS,
				'/ask',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'ask' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'q'     => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'limit' => array(
							'required'          => false,
							'type'              => 'integer',
							'default'           => 5,
							'sanitize_callback' => 'absint',
						),
					),
				)
			);
		}

		register_rest_route(
			self::NS,
			'/referral',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'referral' ),
				'permission_callback' => array( __CLASS__, 'referral_permission' ),
				'args'                => array(
					'source'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'medium'   => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'ai_chat',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'campaign' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'url'      => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
	}

	/**
	 * Register this plugin's Abilities API category (WordPress 6.9+). A
	 * category is required: an ability without a registered one is rejected.
	 */
	public static function register_ability_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		call_user_func(
			'wp_register_ability_category',
			self::ABILITY_CATEGORY,
			array(
				'label'       => __( 'FocusWeb AI Visibility', 'focusweb-ai-visibility' ),
				'description' => __( 'Read-only access to a site\'s published content for AI agents.', 'focusweb-ai-visibility' ),
			)
		);
	}

	/**
	 * Register the content-search capability as an Ability (official core
	 * API, WordPress 6.9+), which the WordPress MCP Adapter and other bridges
	 * can expose to MCP clients. Runs once even though two hook names are
	 * attached; does nothing on WordPress versions without the Abilities API.
	 */
	public static function register_abilities() {
		if ( self::$ability_registered || FOCUAIVI_Mode::is_monitor() || ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		self::$ability_registered = true;

		// Called dynamically: the Abilities API ships with WP 6.9+, while this
		// plugin supports 6.4+. The function_exists guard above ensures safety.
		call_user_func(
			'wp_register_ability',
			self::ABILITY_CATEGORY . '/search-content',
			array(
				'label'               => __( 'Search site content', 'focusweb-ai-visibility' ),
				'description'         => __( 'Read-only search over published content. Returns titles, URLs and excerpts.', 'focusweb-ai-visibility' ),
				'category'            => self::ABILITY_CATEGORY,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'q'     => array( 'type' => 'string' ),
						'limit' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'q' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'query'   => array( 'type' => 'string' ),
						'count'   => array( 'type' => 'integer' ),
						'results' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'title'   => array( 'type' => 'string' ),
									'url'     => array( 'type' => 'string' ),
									'type'    => array( 'type' => 'string' ),
									'date'    => array( 'type' => 'string' ),
									'excerpt' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
				'execute_callback'    => function ( $input ) {
					$request = new WP_REST_Request( 'GET', '/' . self::NS . '/ask' );
					$request->set_param( 'q', isset( $input['q'] ) ? $input['q'] : '' );
					$request->set_param( 'limit', isset( $input['limit'] ) ? (int) $input['limit'] : 5 );
					$response = self::ask( $request );
					return $response->get_data();
				},
				'permission_callback' => '__return_true',
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array(
						'public' => true,
					),
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	public static function site_info( WP_REST_Request $request ) {
		$counts = wp_count_posts();
		$llms   = FOCUAIVI_Llms_Txt::entries_for_api();

		$data = array(
			'name'        => get_bloginfo( 'name' ),
			'description' => get_bloginfo( 'description' ),
			'url'         => home_url( '/' ),
			'language'    => get_bloginfo( 'language' ),
			// Languages in use, and per-page language + translation links for
			// the pages listed in llms.txt (same detection rules as llms.txt).
			'languages'   => $llms['languages'],
			'entries'     => $llms['entries'],
			'llms_txt'    => home_url( '/llms.txt' ),
			'content'     => array(
				'posts' => isset( $counts->publish ) ? (int) $counts->publish : 0,
				'pages' => (int) wp_count_posts( 'page' )->publish,
			),
			'capabilities' => array(
				array(
					'id'          => 'search-content',
					'method'      => 'GET',
					'endpoint'    => rest_url( self::NS . '/ask' ),
					'description' => 'Read-only content search. Params: q (string, required), limit (int, max 20).',
				),
			),
			'generator'   => 'AI Visibility ' . FOCUAIVI_VERSION,
		);

		/**
		 * Filter agent-facing site info.
		 * Pro adds: WooCommerce catalog summary, inventory capability, booking actions.
		 */
		$data = apply_filters( 'focuaivi_site_info', $data );

		return rest_ensure_response( $data );
	}

	/**
	 * Requires the standard wp_rest nonce that the plugin's own front-end
	 * script obtains via wp_localize_script() (see FOCUAIVI_GA::inject()). This
	 * doesn't gate the endpoint behind a login — it's a public analytics
	 * beacon by design — but it does mean a request has to come from a
	 * page that actually loaded the site, rather than an arbitrary
	 * cross-origin POST forging analytics rows.
	 */
	public static function referral_permission( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( is_string( $nonce ) && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}
		return new WP_Error( 'focuaivi_rest_forbidden', __( 'Missing or invalid nonce.', 'focusweb-ai-visibility' ), array( 'status' => 403 ) );
	}

	/**
	 * Internal beacon: mirrors GA ai_referral events into the plugin log so
	 * the admin can see what was fired (GA events happen client-side).
	 */
	public static function referral( WP_REST_Request $request ) {
		$source   = substr( (string) $request->get_param( 'source' ), 0, 64 );
		$medium   = substr( (string) $request->get_param( 'medium' ), 0, 64 );
		$campaign = substr( (string) $request->get_param( 'campaign' ), 0, 128 );
		$url      = (string) $request->get_param( 'url' );

		$details = 'medium=' . $medium;
		if ( '' !== $campaign ) {
			$details .= '; campaign=' . $campaign;
		}

		FOCUAIVI_Agent_Log::log( 'referral', $source, $url, $details );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function ask( WP_REST_Request $request ) {
		$q     = (string) $request->get_param( 'q' );
		$limit = min( 20, max( 1, (int) $request->get_param( 'limit' ) ) );

		// Analytics: log the agent "conversation" — every question asked.
		$bot = FOCUAIVI_Agent_Log::current_bot();
		FOCUAIVI_Agent_Log::log( 'ask', '' !== $bot ? $bot : 'other', '/wp-json/' . self::NS . '/ask', $q );

		$query = new WP_Query(
			array(
				's'              => $q,
				'post_type'      => apply_filters( 'focuaivi_ask_post_types', array( 'post', 'page' ) ),
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
			)
		);

		$results = array();
		foreach ( $query->posts as $post ) {
			$results[] = array(
				'title'    => wp_strip_all_tags( get_the_title( $post ) ),
				'url'      => get_permalink( $post ),
				'type'     => $post->post_type,
				'date'     => get_the_date( 'c', $post ),
				'excerpt'  => wp_strip_all_tags( wp_trim_words( get_the_excerpt( $post ), 40 ) ),
			);
		}

		return rest_ensure_response(
			array(
				'query'   => $q,
				'count'   => count( $results ),
				'results' => $results,
			)
		);
	}
}
