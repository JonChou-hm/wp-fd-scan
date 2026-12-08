<?php
/**
 * MCP tools: offers AI Visibility data and actions to AI agents through an MCP
 * gateway plugin — "FocusWeb MCP" (successor) or the older "AI Site Manager" —
 * when that gateway is active and the site owner has switched this capability
 * on (Settings & Status → MCP).
 *
 * The gateway owns everything security-relevant — transport (JSON-RPC over
 * HTTP), authentication (scoped API keys / OAuth), enforcing the capability
 * policy of the WordPress user each key is bound to, per-tool ON/OFF, approvals
 * and the audit log. This class only contributes tool definitions through the
 * gateway's tool filter, and every tool carries its own capability check. It
 * never calls an AI service itself.
 *
 * The two gateways are the same code under different names: FocusWeb MCP uses
 * the class FOCUMCP_Tool and the filter `focumcp_tools`; AI Site Manager uses
 * MCP_Tool and `wpmcp_tools`. Each filter only ever receives tool objects of
 * its own gateway's class.
 *
 * Note: the gateways need PHP 8; this plugin supports 7.4, so nothing here may
 * run unless a gateway's tool class exists (and the syntax stays 7.4-safe).
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_MCP {

	const SETTING = 'mcp_enabled';

	/**
	 * Names of the tools this class offers (also shown on the settings page,
	 * where the gateway may not be loaded). Kept in step with definitions().
	 */
	const TOOL_NAMES = array(
		'aivis_status',
		'aivis_llms_get',
		'aivis_llms_regenerate',
		'aivis_bot_activity',
		'aivis_page_fetches',
		'aivis_schema_get',
		'aivis_schema_set',
		'aivis_insights_data',
		'aivis_insights_instructions',
	);

	const CLASS_FOCUMCP = 'FOCUMCP_Tool';
	const CLASS_WPMCP   = 'MCP_Tool';

	public static function init() {
		add_filter( 'focumcp_tools', array( __CLASS__, 'register_focumcp_tools' ) );
		add_filter( 'wpmcp_tools', array( __CLASS__, 'register_tools' ) );
	}

	/**
	 * Whether the site owner switched the capability on (default: off).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = get_option( FOCUAIVI_Schema::OPTION, array() );
		return ! empty( $settings[ self::SETTING ] );
	}

	/**
	 * Which gateway tool class to build tools with: FocusWeb MCP's if it is
	 * loaded, else AI Site Manager's, else '' (no gateway).
	 *
	 * @return string
	 */
	public static function gateway_class() {
		if ( class_exists( self::CLASS_FOCUMCP ) ) {
			return self::CLASS_FOCUMCP;
		}
		if ( class_exists( self::CLASS_WPMCP ) ) {
			return self::CLASS_WPMCP;
		}
		return '';
	}

	/**
	 * Whether an MCP gateway (FocusWeb MCP or AI Site Manager) is loaded on this request.
	 *
	 * @return bool
	 */
	public static function gateway_active() {
		return '' !== self::gateway_class();
	}

	/**
	 * The gateways loaded on this request, for the settings page.
	 *
	 * @return array<int,array{name:string,version:string}>
	 */
	public static function gateways() {
		$found = array();
		if ( class_exists( self::CLASS_FOCUMCP ) ) {
			$found[] = array( 'name' => 'FocusWeb MCP', 'version' => defined( 'FOCUMCP_VERSION' ) ? (string) FOCUMCP_VERSION : '' );
		}
		if ( class_exists( self::CLASS_WPMCP ) ) {
			$found[] = array( 'name' => 'AI Site Manager', 'version' => defined( 'WPMCP_VERSION' ) ? (string) WPMCP_VERSION : '' );
		}
		return $found;
	}

	/**
	 * `focumcp_tools` filter (FocusWeb MCP): add our tools to its tool map.
	 *
	 * @param array<string,FOCUMCP_Tool> $tools Tool map keyed by tool name.
	 * @return array<string,FOCUMCP_Tool>
	 */
	public static function register_focumcp_tools( $tools ) {
		return self::add_to( $tools, self::CLASS_FOCUMCP );
	}

	/**
	 * `wpmcp_tools` filter (AI Site Manager): add our tools to its tool map.
	 *
	 * @param array<string,MCP_Tool> $tools Tool map keyed by tool name.
	 * @return array<string,MCP_Tool>
	 */
	public static function register_tools( $tools ) {
		return self::add_to( $tools, self::CLASS_WPMCP );
	}

	/**
	 * Add the tools, built with the given gateway's own class, to its tool map.
	 * Does nothing when the switch is off or that gateway is not loaded, so a
	 * map never receives objects of another gateway's class.
	 *
	 * @param array  $tools Tool map (anything that is not an array is returned untouched).
	 * @param string $class Gateway tool class.
	 * @return array
	 */
	private static function add_to( $tools, $class ) {
		if ( ! is_array( $tools ) || ! self::is_enabled() || ! class_exists( $class ) ) {
			return $tools;
		}
		foreach ( self::definitions( $class ) as $tool ) {
			$tools[ $tool->name ] = $tool;
		}
		return $tools;
	}

	/**
	 * The tool definitions.
	 *
	 * @param string|null $class Gateway tool class to build them with; null picks the loaded one.
	 * @return object[] Tool objects of that class (none when no gateway is loaded).
	 */
	public static function definitions( $class = null ) {
		if ( null === $class ) {
			$class = self::gateway_class();
		}
		if ( '' === $class || ! class_exists( $class ) ) {
			return array();
		}
		$admin = function () {
			return current_user_can( 'manage_options' );
		};
		$read  = array( 'readOnlyHint' => true );
		$id    = array(
			'type'        => 'integer',
			'description' => 'Post or page ID.',
		);

		$presets = array_keys( self::insights_presets() );
		$insight_props = array(
			'preset'    => array(
				'type'        => 'string',
				'enum'        => $presets,
				'description' => 'Which pages to cover: top10/top25/top50 = pages with the most AI bot activity; recent30/recent90 = pages modified in the last 30/90 days; all = all published content. Default top25.',
			),
			'questions' => array(
				'type'        => 'boolean',
				'description' => 'Include the real questions AI agents asked through the agent endpoint. Default true.',
			),
			'schema'    => array(
				'type'        => 'boolean',
				'description' => 'Include per-page schema status. Default true.',
			),
			'visits'    => array(
				'type'        => 'boolean',
				'description' => 'Include every individual AI bot fetch with its timestamp. Default true.',
			),
		);

		return array(
			new $class(
				'aivis_status',
				'AI Visibility status',
				'Overview of the FocusWeb AI Visibility plugin: version, llms.txt URL and whether it is cached, languages detected, last-7-days AI activity totals (bot page visits, llms.txt reads, agent questions, AI referrals), Content Signals settings and whether Google Analytics reporting is on.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				function ( $args ) {
					return self::run_status();
				},
				$admin,
				false,
				$read
			),
			new $class(
				'aivis_llms_get',
				'Get llms.txt',
				'Return the current llms.txt as AI crawlers receive it (the cached copy). If it is not cached yet, say so — call aivis_llms_regenerate to build it.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				function ( $args ) {
					if ( FOCUAIVI_Mode::is_monitor() ) {
						return array(
							'url'     => home_url( '/llms.txt' ),
							'cached'  => false,
							'content' => null,
							'note'    => 'Monitor only mode is on: llms.txt is not published. Switch to Full optimization in the plugin settings to publish it.',
						);
					}
					$cached = get_transient( FOCUAIVI_Llms_Txt::TRANSIENT );
					return array(
						'url'     => home_url( '/llms.txt' ),
						'cached'  => is_string( $cached ),
						'content' => is_string( $cached ) ? $cached : null,
						'note'    => is_string( $cached ) ? '' : 'llms.txt is not cached right now; call aivis_llms_regenerate to build it.',
					);
				},
				$admin,
				false,
				$read
			),
			new $class(
				'aivis_llms_regenerate',
				'Regenerate llms.txt',
				'Rebuild llms.txt immediately, bypassing its 12-hour cache — use after changing SEO descriptions, noindex or password protection, or page content. Returns the number of entries listed and the languages detected.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				function ( $args ) {
					return self::run_regenerate();
				},
				$admin,
				false,
				array(
					'readOnlyHint'   => false,
					'idempotentHint' => true,
				)
			),
			new $class(
				'aivis_bot_activity',
				'AI bot activity',
				'AI crawler analytics for the last N days: page visits per AI bot, llms.txt reads per bot, the most-fetched pages, AI referral sources (visitors arriving from AI chats) and recent questions agents asked. History is limited by the plugin\'s retention window.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => array(
						'days'  => array(
							'type'        => 'integer',
							'description' => 'Days back, 1-90. Default 7.',
						),
						'limit' => array(
							'type'        => 'integer',
							'description' => 'Max rows for the top-pages and questions lists, 1-50. Default 10.',
						),
					),
				),
				function ( $args ) {
					return self::run_bot_activity( $args );
				},
				$admin,
				false,
				$read
			),
			new $class(
				'aivis_page_fetches',
				'AI bot fetches for a page',
				'Which AI bots fetched one page, how many times each, and the most recent individual fetches with timestamps.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => array(
						'id'    => $id,
						'days'  => array(
							'type'        => 'integer',
							'description' => 'Days back, 1-90. Default 7.',
						),
						'limit' => array(
							'type'        => 'integer',
							'description' => 'Max individual fetches to list, 1-200. Default 50.',
						),
					),
					'required'   => array( 'id' ),
				),
				function ( $args ) {
					return self::run_page_fetches( $args );
				},
				$admin,
				false,
				$read
			),
			new $class(
				'aivis_schema_get',
				'Get page schema (JSON-LD)',
				'The JSON-LD schema a page outputs: its mode (auto = generated by the plugin or your SEO plugin, custom = an override), the generated schema, the custom override if any, and the schema types found.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => array( 'id' => $id ),
					'required'   => array( 'id' ),
				),
				function ( $args ) {
					return self::run_schema_get( (int) $args['id'] );
				},
				function ( $args ) {
					return self::can_edit( (int) ( isset( $args['id'] ) ? $args['id'] : 0 ) );
				},
				false,
				$read
			),
			new $class(
				'aivis_schema_set',
				'Set page schema (JSON-LD override)',
				'Switch a page between automatic schema (mode "auto") and a custom JSON-LD override (mode "custom" plus a "json" string). A custom override REPLACES all other schema on that page, including your SEO plugin\'s. Invalid JSON is rejected. Use aivis_schema_get first.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => array(
						'id'   => $id,
						'mode' => array(
							'type'        => 'string',
							'enum'        => array( 'auto', 'custom' ),
							'description' => '"auto" or "custom".',
						),
						'json' => array(
							'type'        => 'string',
							'description' => 'The JSON-LD document, as a JSON string. Required for mode "custom"; ignored for "auto" (any saved override is kept for later).',
						),
					),
					'required'   => array( 'id', 'mode' ),
				),
				function ( $args ) {
					return self::run_schema_set( $args );
				},
				function ( $args ) {
					return self::can_edit( (int) ( isset( $args['id'] ) ? $args['id'] : 0 ) );
				},
				false,
				array(
					'readOnlyHint'   => false,
					'idempotentHint' => true,
				)
			),
			new $class(
				'aivis_insights_data',
				'AI Visibility insights data log',
				'The full evidence file the AI Insights Export produces, as Markdown: real questions AI agents asked, per-page schema status and every individual AI bot fetch with timestamps. Read it together with aivis_insights_instructions to analyse the site and recommend content, FAQ and schema improvements. Large output is truncated (see max_chars).',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => array_merge(
						$insight_props,
						array(
							'max_chars' => array(
								'type'        => 'integer',
								'description' => 'Maximum characters returned, 1000-200000. Default 60000.',
							),
						)
					),
				),
				function ( $args ) {
					return self::run_insights( $args, true );
				},
				$admin,
				false,
				$read
			),
			new $class(
				'aivis_insights_instructions',
				'AI Visibility analysis instructions',
				'The analysis prompt that goes with aivis_insights_data: what to analyse, over which date range, for which domain, and the format of the recommendations. Pass the same preset/sections you pass to aivis_insights_data.',
				'ai-visibility',
				array(
					'type'       => 'object',
					'properties' => $insight_props,
				),
				function ( $args ) {
					return self::run_insights( $args, false );
				},
				$admin,
				false,
				$read
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Tool implementations                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Clamp an optional integer argument to a range.
	 *
	 * @param array  $args    Tool arguments.
	 * @param string $key     Argument name.
	 * @param int    $default Default when absent.
	 * @param int    $min     Minimum.
	 * @param int    $max     Maximum.
	 * @return int
	 */
	private static function int_arg( $args, $key, $default, $min, $max ) {
		$value = isset( $args[ $key ] ) ? (int) $args[ $key ] : $default;
		return max( $min, min( $max, $value ) );
	}

	/**
	 * Whether the current user may edit a post (missing posts fall through to
	 * the tool's own "not found" error).
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	private static function can_edit( $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return true;
		}
		$type = get_post_type_object( $post->post_type );
		return $type ? current_user_can( $type->cap->edit_post, $id ) : false;
	}

	private static function get_post_or_fail( $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			throw new RuntimeException( 'Item not found.' );
		}
		return $post;
	}

	private static function run_status() {
		$window    = defined( 'FOCUAIVI_FREE_LOG_RETENTION_DAYS' ) ? (int) FOCUAIVI_FREE_LOG_RETENTION_DAYS : 7;
		$languages = get_option( FOCUAIVI_Llms_Txt::LANGUAGES_OPTION, array() );
		$cached    = get_transient( FOCUAIVI_Llms_Txt::TRANSIENT );
		$signals   = FOCUAIVI_Content_Signals::settings();
		$ga        = FOCUAIVI_GA::settings();

		$page_visits = 0;
		foreach ( (array) FOCUAIVI_Agent_Log::summary( $window ) as $row ) {
			$page_visits += (int) $row['visits'];
		}

		return array(
			'plugin_version'          => FOCUAIVI_VERSION,
			'operating_mode'          => FOCUAIVI_Mode::current(),
			'llms_txt_url'            => home_url( '/llms.txt' ),
			'llms_txt_cached'         => is_string( $cached ),
			'languages'               => is_array( $languages ) ? array_values( $languages ) : array(),
			'analytics_window_days'   => $window,
			'activity'                => array(
				'ai_bot_page_visits' => $page_visits,
				'llms_txt_reads'     => (int) FOCUAIVI_Agent_Log::count_event( 'llms', $window ),
				'agent_questions'    => (int) FOCUAIVI_Agent_Log::count_event( 'ask', $window ),
				'ai_referrals'       => (int) FOCUAIVI_Agent_Log::count_event( 'referral', $window ),
			),
			'content_signals'         => array(
				'enabled'   => (bool) $signals['enabled'],
				'directive' => FOCUAIVI_Content_Signals::directive_line( $signals ),
			),
			'google_analytics_events' => (bool) $ga['enabled'],
		);
	}

	private static function require_full_mode() {
		if ( FOCUAIVI_Mode::is_monitor() ) {
			throw new RuntimeException( 'Monitor only mode is on, so the plugin publishes nothing. Switch to Full optimization in the plugin settings first.' );
		}
	}

	private static function run_regenerate() {
		self::require_full_mode();
		$output  = FOCUAIVI_Llms_Txt::regenerate();
		$entries = (int) preg_match_all( '/^- \[/m', $output );
		$data    = FOCUAIVI_Llms_Txt::get_entries();

		return array(
			'regenerated' => true,
			'url'         => home_url( '/llms.txt' ),
			'entries'     => $entries,
			'languages'   => array_values( $data['languages'] ),
		);
	}

	private static function run_bot_activity( $args ) {
		$days  = self::int_arg( $args, 'days', 7, 1, 90 );
		$limit = self::int_arg( $args, 'limit', 10, 1, 50 );

		return array(
			'days'               => $days,
			'page_visits_by_bot' => FOCUAIVI_Agent_Log::summary( $days ),
			'llms_reads_by_bot'  => FOCUAIVI_Agent_Log::summary_for_event( 'llms', $days ),
			'top_pages'          => FOCUAIVI_Agent_Log::top_urls( $days, $limit ),
			'ai_referrals'       => FOCUAIVI_Agent_Log::summary_for_event( 'referral', $days ),
			'recent_questions'   => FOCUAIVI_Agent_Log::recent_questions( $days, $limit ),
		);
	}

	private static function run_page_fetches( $args ) {
		$post  = self::get_post_or_fail( (int) $args['id'] );
		$days  = self::int_arg( $args, 'days', 7, 1, 90 );
		$limit = self::int_arg( $args, 'limit', 50, 1, 200 );
		$url   = get_permalink( $post );
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );

		return array(
			'id'     => (int) $post->ID,
			'url'    => $url,
			'path'   => $path,
			'days'   => $days,
			'by_bot' => FOCUAIVI_Agent_Log::visits_for_path_by_bot( $path, $days ),
			'recent' => FOCUAIVI_Agent_Log::recent_visits_for_path( $path, $days, $limit ),
		);
	}

	private static function run_schema_get( $id ) {
		$post      = self::get_post_or_fail( $id );
		$mode      = ( 'custom' === get_post_meta( $id, FOCUAIVI_Schema::META_MODE, true ) ) ? 'custom' : 'auto';
		$raw       = (string) get_post_meta( $id, FOCUAIVI_Schema::META_JSON, true );
		$custom    = '' !== trim( $raw ) ? json_decode( $raw, true ) : null;
		$generated = FOCUAIVI_Schema::build( $post );

		return array(
			'id'             => $id,
			'url'            => get_permalink( $post ),
			'mode'           => $mode,
			'generated'      => $generated,
			'types'          => array_values( (array) FOCUAIVI_Schema::extract_types( $generated ) ),
			'custom'         => $custom,
			'custom_invalid' => ( 'custom' === $mode && '' !== trim( $raw ) && null === $custom ),
		);
	}

	private static function run_schema_set( $args ) {
		self::require_full_mode();
		$id   = (int) $args['id'];
		$mode = (string) $args['mode'];
		self::get_post_or_fail( $id );

		$raw = null;
		if ( array_key_exists( 'json', $args ) ) {
			$raw = (string) $args['json'];
			if ( 'custom' === $mode && '' !== trim( $raw ) && null === json_decode( $raw, true ) ) {
				throw new InvalidArgumentException( 'json is not valid JSON.' );
			}
		}
		if ( 'custom' === $mode && ( null === $raw || '' === trim( $raw ) ) && '' === trim( (string) get_post_meta( $id, FOCUAIVI_Schema::META_JSON, true ) ) ) {
			throw new InvalidArgumentException( 'mode "custom" needs a json document.' );
		}

		// Same writer as the page editor and the Schema Browser, so validation is identical.
		FOCUAIVI_Schema_Editor::save_fields( $id, $mode, $raw );

		return array(
			'id'   => $id,
			'mode' => $mode,
			'url'  => get_permalink( $id ),
		);
	}

	/**
	 * Page scopes for the insights tools: preset => [ scope, param ].
	 *
	 * @return array<string,array{0:string,1:int}>
	 */
	private static function insights_presets() {
		return array(
			'top10'    => array( 'top_bots', 10 ),
			'top25'    => array( 'top_bots', 25 ),
			'top50'    => array( 'top_bots', 50 ),
			'recent30' => array( 'recent', 30 ),
			'recent90' => array( 'recent', 90 ),
			'all'      => array( 'all', 0 ),
		);
	}

	private static function run_insights( $args, $with_data ) {
		$presets = self::insights_presets();
		$preset  = ( isset( $args['preset'] ) && isset( $presets[ $args['preset'] ] ) ) ? $args['preset'] : 'top25';
		list( $scope, $param ) = $presets[ $preset ];

		$sections = array(
			'questions' => ! isset( $args['questions'] ) || ! empty( $args['questions'] ),
			'schema'    => ! isset( $args['schema'] ) || ! empty( $args['schema'] ),
			'visits'    => ! isset( $args['visits'] ) || ! empty( $args['visits'] ),
		);

		if ( ! $with_data ) {
			return array(
				'preset'       => $preset,
				'instructions' => FOCUAIVI_Insights::build_instructions( $scope, $param, $sections ),
			);
		}

		$max      = self::int_arg( $args, 'max_chars', 60000, 1000, 200000 );
		$markdown = FOCUAIVI_Insights::build_data_log( $scope, $param, $sections );
		$total    = function_exists( 'mb_strlen' ) ? mb_strlen( $markdown ) : strlen( $markdown );
		$cut      = $total > $max;
		if ( $cut ) {
			$markdown = ( function_exists( 'mb_substr' ) ? mb_substr( $markdown, 0, $max ) : substr( $markdown, 0, $max ) )
				. "\n\n[Truncated: " . $total . ' characters in total. Ask for a smaller preset, switch off "visits", or raise max_chars.]';
		}

		return array(
			'preset'      => $preset,
			'truncated'   => $cut,
			'total_chars' => $total,
			'markdown'    => $markdown,
		);
	}
}
