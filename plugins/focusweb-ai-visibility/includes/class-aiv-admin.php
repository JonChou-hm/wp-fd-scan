<?php
/**
 * Admin: Dashboard (charts & analytics), Settings, and Schema Browser pages.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Admin {

	const NONCE = 'focuaivi_settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_selftest' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_sample_event' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_reset_referrals' ) );
		add_action( 'admin_init', array( __CLASS__, 'save_schema_browser_row' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_delete_page_visits' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_delete_all_page_visits' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_export_raw_log' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_export_insights_data' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_export_insights_prompt' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_clear_raw_log' ) );
		add_action( 'admin_init', array( __CLASS__, 'run_regenerate_llms' ) );
	}

	/**
	 * "left=right" lines for a settings textarea.
	 *
	 * @param array<string,string> $map Map from FOCUAIVI_Llms_Txt::settings().
	 * @return string
	 */
	private static function map_to_text( $map ) {
		$lines = array();
		foreach ( $map as $left => $right ) {
			$lines[] = $left . '=' . $right;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Rebuild llms.txt immediately (bypassing its 12-hour cache) and refresh
	 * the "LLMS access" status check so both reflect the current site.
	 */
	public static function run_regenerate_llms() {
		if ( ! isset( $_POST['focuaivi_regenerate_llms'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		if ( FOCUAIVI_Mode::is_monitor() ) {
			return;
		}

		$output = FOCUAIVI_Llms_Txt::regenerate();
		delete_transient( 'focuaivi_llms_status' );

		$entries = (int) preg_match_all( '/^- \[/m', $output );

		add_action(
			'admin_notices',
			function () use ( $entries ) {
				echo '<div class="notice notice-success is-dismissible"><p>' .
					/* translators: %d: number of pages and posts listed in the regenerated llms.txt */
					esc_html( sprintf( __( 'llms.txt regenerated. Entries listed: %d.', 'focusweb-ai-visibility' ), $entries ) ) .
					'</p></div>';
			}
		);
	}

	/**
	 * Save handler for the Schema Browser page's inline per-row editor.
	 * Reuses FOCUAIVI_Schema_Editor::save_fields() so both editing surfaces
	 * (this page and the per-post metabox) validate identically.
	 */
	public static function save_schema_browser_row() {
		if ( ! isset( $_POST['focuaivi_schema_browser_save'] ) ) {
			return;
		}
		if ( ! isset( $_POST[ FOCUAIVI_Schema_Editor::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ FOCUAIVI_Schema_Editor::NONCE ] ) ), FOCUAIVI_Schema_Editor::NONCE ) ) {
			return;
		}

		$post_id = isset( $_POST['focuaivi_schema_post_id'] ) ? absint( $_POST['focuaivi_schema_post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$mode = isset( $_POST['focuaivi_schema_mode'] ) ? sanitize_key( wp_unslash( $_POST['focuaivi_schema_mode'] ) ) : 'auto';
		$raw  = isset( $_POST['focuaivi_schema_json'] ) ? (string) wp_unslash( $_POST['focuaivi_schema_json'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded/re-encoded (or tag-stripped) in FOCUAIVI_Schema_Editor::save_fields() before storage.

		$type = isset( $_POST['focuaivi_schema_type'] ) ? sanitize_text_field( wp_unslash( $_POST['focuaivi_schema_type'] ) ) : null;

		FOCUAIVI_Schema_Editor::save_fields( $post_id, $mode, $raw, $type );

		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Schema saved.', 'focusweb-ai-visibility' ) . '</p></div>';
			}
		);
	}

	/**
	 * Fire a simulated visit server-side, directly to GA4 via the
	 * Measurement Protocol (datastream Measurement ID + API Secret):
	 * session_start + page_view + ai_referral sharing one client_id/session_id,
	 * so GA4 recognizes it as a full session (Traffic Acquisition) rather
	 * than an isolated custom event under Events with no session context.
	 */
	public static function run_sample_event() {
		if ( ! isset( $_POST['focuaivi_sample_event'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$known_sources = array_unique( array_values( FOCUAIVI_GA::referrers() ) );
		$source        = isset( $_POST['focuaivi_sample_source'] ) ? sanitize_key( wp_unslash( $_POST['focuaivi_sample_source'] ) ) : 'chatgpt';
		if ( ! in_array( $source, $known_sources, true ) ) {
			$source = 'chatgpt';
		}

		$url = isset( $_POST['focuaivi_sample_url'] ) ? esc_url_raw( wp_unslash( $_POST['focuaivi_sample_url'] ) ) : '';
		if ( '' === $url ) {
			$url = home_url( '/' );
		}

		$title = isset( $_POST['focuaivi_sample_title'] ) ? sanitize_text_field( wp_unslash( $_POST['focuaivi_sample_title'] ) ) : '';
		if ( '' === $title ) {
			$title = get_bloginfo( 'name' );
		}

		$full_visit = ! empty( $_POST['focuaivi_sample_full_visit'] );

		$traffic = array(
			'source'   => $source,
			'medium'   => 'ai_chat',
			'campaign' => 'focuaivi_sample_test',
		);

		$events = array();
		if ( $full_visit ) {
			$events[] = array(
				'name'   => 'session_start',
				'params' => $traffic,
			);
			$events[] = array(
				'name'   => 'page_view',
				'params' => array_merge(
					$traffic,
					array(
						'page_location' => $url,
						'page_title'    => $title,
					)
				),
			);
		}
		$events[] = array(
			'name'   => 'ai_referral',
			'params' => array_merge(
				$traffic,
				array( 'page_location' => $url )
			),
		);

		$result = FOCUAIVI_GA::send_measurement_protocol_events( $events );

		if ( is_wp_error( $result ) ) {
			$type   = 'error';
			$code   = 'mp_error';
			$params = array( 'error' => $result->get_error_message() );
		} elseif ( $full_visit ) {
			$type   = 'success';
			$code   = 'full_visit';
			$params = array(
				'source' => $source,
				'url'    => $url,
			);

			// Mirror into the internal log so it shows in the events table.
			FOCUAIVI_Agent_Log::log( 'referral', $source, $url, 'medium=ai_chat; campaign=focuaivi_sample_test (server-side simulated visit)' );
		} else {
			$type   = 'success';
			$code   = 'single_event';
			$params = array(
				'source' => $source,
				'url'    => $url,
			);

			// Mirror into the internal log so it shows in the events table.
			FOCUAIVI_Agent_Log::log( 'referral', $source, $url, 'medium=ai_chat; campaign=focuaivi_sample_test (server-side sample)' );
		}

		$entry = array(
			'time'   => time(),
			'type'   => $type,
			'code'   => $code,
			'params' => $params,
		);

		set_transient( 'focuaivi_sample_notice_' . get_current_user_id(), $entry, 300 );
		update_option( 'focuaivi_sample_last', $entry, false );
	}

	/**
	 * Translate a stored sample-event result (code + params) into a
	 * human-readable message, computed fresh at render time using the
	 * current locale — rather than storing the rendered string itself,
	 * which would freeze it in whatever locale was active when the test
	 * ran and desync it from the rest of the page after a locale change.
	 *
	 * @param string $code   One of 'mp_error' | 'full_visit' | 'single_event'.
	 * @param array  $params Params for the given code.
	 * @return string
	 */
	private static function ga_sample_message( $code, $params = array() ) {
		switch ( $code ) {
			case 'mp_error':
				/* translators: %s: error message */
				return sprintf( __( 'Sample event failed: %s', 'focusweb-ai-visibility' ), isset( $params['error'] ) ? $params['error'] : '' );
			case 'full_visit':
				/* translators: 1: simulated AI source (e.g. chatgpt), 2: simulated page URL */
				return sprintf( __( 'Simulated visit sent server-side to GA4 (session_start + page_view + ai_referral, source=%1$s, medium=ai_chat, campaign=focuaivi_sample_test, page=%2$s). Check Google Analytics under Reports → Realtime — it should appear as a full session under Traffic Acquisition within about 30 seconds.', 'focusweb-ai-visibility' ), isset( $params['source'] ) ? $params['source'] : '', isset( $params['url'] ) ? $params['url'] : '' );
			case 'single_event':
			default:
				/* translators: 1: simulated AI source (e.g. chatgpt), 2: simulated page URL */
				return sprintf( __( 'Sample event sent server-side to GA4 (event "ai_referral", source=%1$s, medium=ai_chat, campaign=focuaivi_sample_test, page=%2$s). Check Google Analytics under Reports → Realtime — it should appear under Events (not Traffic Acquisition, since no session_start/page_view was sent) within about 30 seconds.', 'focusweb-ai-visibility' ), isset( $params['source'] ) ? $params['source'] : '', isset( $params['url'] ) ? $params['url'] : '' );
		}
	}

	/**
	 * Permanently clear the logged ai_referral events (the counter/table on
	 * the Settings page). Requires an explicit confirmation click (the button
	 * has a JS confirm() prompt) since this deletes analytics history.
	 */
	public static function run_reset_referrals() {
		if ( ! isset( $_POST['focuaivi_reset_referrals'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$deleted = FOCUAIVI_Agent_Log::clear_event( 'referral' );

		add_action(
			'admin_notices',
			function () use ( $deleted ) {
				echo '<div class="notice notice-success is-dismissible"><p>' .
					/* translators: %d: number of referral events deleted */
					esc_html( sprintf( _n( '%d referral event cleared.', '%d referral events cleared.', $deleted, 'focusweb-ai-visibility' ), $deleted ) ) .
					'</p></div>';
			}
		);
	}

	/**
	 * Permanently clear the logged AI bot fetches for one specific page (the
	 * per-row "Delete history" control on the Schema Browser's AI bot fetches
	 * column). Scoped to that page's path only — does not touch the
	 * Dashboard's site-wide agent-visit history or any other page's log.
	 */
	public static function run_delete_page_visits() {
		if ( ! isset( $_POST['focuaivi_delete_page_visits'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$path = isset( $_POST['focuaivi_fetch_path'] ) ? sanitize_text_field( wp_unslash( $_POST['focuaivi_fetch_path'] ) ) : '';
		if ( '' === $path ) {
			return;
		}

		$deleted = FOCUAIVI_Agent_Log::delete_visits_for_path( $path );

		add_action(
			'admin_notices',
			function () use ( $deleted ) {
				echo '<div class="notice notice-success is-dismissible"><p>' .
					/* translators: %d: number of AI bot fetch log entries deleted */
					esc_html( sprintf( _n( '%d AI bot fetch record cleared.', '%d AI bot fetch records cleared.', $deleted, 'focusweb-ai-visibility' ), $deleted ) ) .
					'</p></div>';
			}
		);
	}

	/**
	 * Permanently clear AI bot fetch history for every page at once (the
	 * Schema Browser's site-wide reset, next to the per-page "Delete
	 * history" controls). Clears all 'page' events — the same underlying
	 * log the Dashboard's KPIs, chart, and "Most-fetched URLs" read from.
	 */
	public static function run_delete_all_page_visits() {
		if ( ! isset( $_POST['focuaivi_delete_all_page_visits'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$deleted = FOCUAIVI_Agent_Log::clear_event( 'page' );

		add_action(
			'admin_notices',
			function () use ( $deleted ) {
				echo '<div class="notice notice-success is-dismissible"><p>' .
					/* translators: %d: number of AI bot fetch log entries deleted */
					esc_html( sprintf( _n( '%d AI bot fetch record cleared.', '%d AI bot fetch records cleared.', $deleted, 'focusweb-ai-visibility' ), $deleted ) ) .
					'</p></div>';
			}
		);
	}

	/**
	 * Stream the raw bot access log as a Combined Log Format .log download.
	 * GET-based (a plain link, not a form) since it's a read-only export,
	 * nonce-protected via wp_nonce_url(). Must run before any HTML output —
	 * admin_init fires early enough, same as every other handler here.
	 */
	public static function run_export_raw_log() {
		if ( ! isset( $_GET['focuaivi_export_raw_log'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'focusweb-ai-visibility' ) );
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'focuaivi_export_raw_log' ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again from the Bot Log page.', 'focusweb-ai-visibility' ) );
		}

		$days     = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 0;
		$filename = 'bot-access-log-' . gmdate( 'Y-m-d' ) . '.log';

		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		FOCUAIVI_Raw_Log::export_clf( $days > 0 ? $days : null );
		exit;
	}

	/**
	 * Shared permission/nonce check + scope resolution for both Insights
	 * Export downloads. Returns [ scope, param, sections ] or wp_die()s.
	 *
	 * @return array{0:string,1:int,2:array<string,bool>}
	 */
	private static function insights_request_params() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'focusweb-ai-visibility' ) );
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'focuaivi_export_insights' ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again from the Insights Export page.', 'focusweb-ai-visibility' ) );
		}

		$preset  = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : 'top25';
		$presets = self::insights_presets();
		list( $scope, $param ) = isset( $presets[ $preset ] ) ? $presets[ $preset ] : $presets['top25'];

		$sections = array(
			'questions' => ! empty( $_GET['focuaivi_section_questions'] ),
			'schema'    => ! empty( $_GET['focuaivi_section_schema'] ),
			'visits'    => ! empty( $_GET['focuaivi_section_visits'] ),
		);

		return array( $scope, $param, $sections );
	}

	/**
	 * Stream the AI Insights data-log Markdown download — per-page
	 * content/schema status, real agent questions, and (if selected) a
	 * full per-visit AI bot fetch history. GET-based, nonce-protected,
	 * same pattern as run_export_raw_log().
	 */
	public static function run_export_insights_data() {
		if ( ! isset( $_GET['focuaivi_export_insights_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in insights_request_params() below.
			return;
		}
		list( $scope, $param, $sections ) = self::insights_request_params();

		$filename = 'ai-insights-data-' . gmdate( 'Y-m-d' ) . '.md';

		nocache_headers();
		header( 'Content-Type: text/markdown; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		echo FOCUAIVI_Insights::build_data_log( $scope, $param, $sections ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text Markdown file download, not HTML; escaping would corrupt the data.
		exit;
	}

	/**
	 * Stream the AI Insights instructions-only Markdown download (the
	 * analysis prompt), kept separate from the data log.
	 */
	public static function run_export_insights_prompt() {
		if ( ! isset( $_GET['focuaivi_export_insights_prompt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in insights_request_params() below.
			return;
		}
		list( $scope, $param, $sections ) = self::insights_request_params();

		$filename = 'ai-insights-prompt-' . gmdate( 'Y-m-d' ) . '.md';

		nocache_headers();
		header( 'Content-Type: text/markdown; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		echo FOCUAIVI_Insights::build_instructions( $scope, $param, $sections ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text Markdown file download, not HTML; escaping would corrupt the data.
		exit;
	}

	/**
	 * Radio-button presets for the Insights Export scope selector: preset
	 * key => [ scope, param ]. Shared between the export handler and the
	 * page's radio button labels so they can never drift out of sync.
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

	/**
	 * Permanently clear the entire raw bot access log (manual "Clear log
	 * now" on the Bot Log page, next to the automatic retention-window
	 * rotation).
	 */
	public static function run_clear_raw_log() {
		if ( ! isset( $_POST['focuaivi_clear_raw_log'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$deleted = FOCUAIVI_Raw_Log::delete_all();

		add_action(
			'admin_notices',
			function () use ( $deleted ) {
				echo '<div class="notice notice-success is-dismissible"><p>' .
					/* translators: %d: number of raw bot-log rows deleted */
					esc_html( sprintf( _n( '%d bot-log row cleared.', '%d bot-log rows cleared.', $deleted, 'focusweb-ai-visibility' ), $deleted ) ) .
					'</p></div>';
			}
		);
	}

	public static function menu() {
		add_menu_page(
			__( 'AI Visibility', 'focusweb-ai-visibility' ),
			__( 'AI Visibility', 'focusweb-ai-visibility' ),
			'manage_options',
			'focusweb-ai-visibility',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-visibility',
			58
		);

		add_submenu_page(
			'focusweb-ai-visibility',
			__( 'Dashboard', 'focusweb-ai-visibility' ),
			__( 'Dashboard', 'focusweb-ai-visibility' ),
			'manage_options',
			'focusweb-ai-visibility',
			array( __CLASS__, 'render_dashboard' )
		);

		add_submenu_page(
			'focusweb-ai-visibility',
			__( 'Schema Browser', 'focusweb-ai-visibility' ),
			__( 'Schema Browser', 'focusweb-ai-visibility' ),
			'manage_options',
			'focusweb-ai-visibility-schema',
			array( __CLASS__, 'render_schema_browser' )
		);

		add_submenu_page(
			'focusweb-ai-visibility',
			__( 'Settings & Status', 'focusweb-ai-visibility' ),
			__( 'Settings & Status', 'focusweb-ai-visibility' ),
			'manage_options',
			'focusweb-ai-visibility-settings',
			array( __CLASS__, 'render_settings' )
		);

		add_submenu_page(
			'focusweb-ai-visibility',
			__( 'Bot Log', 'focusweb-ai-visibility' ),
			__( 'Bot Log', 'focusweb-ai-visibility' ),
			'manage_options',
			'focusweb-ai-visibility-rawlog',
			array( __CLASS__, 'render_raw_log' )
		);

		add_submenu_page(
			'focusweb-ai-visibility',
			__( 'Insights Export', 'focusweb-ai-visibility' ),
			__( 'Insights Export', 'focusweb-ai-visibility' ),
			'manage_options',
			'focusweb-ai-visibility-insights',
			array( __CLASS__, 'render_insights' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Handlers                                                            */
	/* ------------------------------------------------------------------ */

	public static function save_settings() {
		if ( ! isset( $_POST['focuaivi_settings_save'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		$settings                 = get_option( FOCUAIVI_Schema::OPTION, array() );
		$settings['force_schema'] = ! empty( $_POST['focuaivi_force_schema'] );

		// Operating mode: only changed by a valid submitted value, so a form
		// that does not carry the field never flips the site's mode.
		$old_mode = FOCUAIVI_Mode::current();
		$new_mode = isset( $_POST['focuaivi_operating_mode'] ) ? FOCUAIVI_Mode::sanitize( sanitize_key( wp_unslash( $_POST['focuaivi_operating_mode'] ) ) ) : null;
		if ( null !== $new_mode ) {
			$settings[ FOCUAIVI_Mode::SETTING ] = $new_mode;
		}

		// Google Analytics integration (default: disabled).
		$settings['ga_enabled'] = ! empty( $_POST['focuaivi_ga_enabled'] );
		$ga_mode                = isset( $_POST['focuaivi_ga_mode'] ) ? sanitize_key( wp_unslash( $_POST['focuaivi_ga_mode'] ) ) : 'auto';
		$settings['ga_mode']    = in_array( $ga_mode, array( 'auto', 'manual' ), true ) ? $ga_mode : 'auto';
		$ga_id                  = isset( $_POST['focuaivi_ga_id'] ) ? sanitize_text_field( wp_unslash( $_POST['focuaivi_ga_id'] ) ) : '';
		$settings['ga_measurement_id'] = strtoupper( trim( $ga_id ) );
		$ga_secret                 = isset( $_POST['focuaivi_ga_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['focuaivi_ga_secret'] ) ) : '';
		$settings['ga_api_secret'] = trim( $ga_secret );

		// Raw bot access-log capture (default: enabled — bot-only, not human PII at scale).
		$settings['raw_log_enabled'] = ! empty( $_POST['focuaivi_raw_log_enabled'] );
		$retention_days              = isset( $_POST['focuaivi_raw_log_retention_days'] ) ? absint( $_POST['focuaivi_raw_log_retention_days'] ) : 30;
		$settings['raw_log_retention_days'] = max( 1, min( 365, $retention_days ) );
		$settings['raw_log_trust_xff']      = ! empty( $_POST['focuaivi_raw_log_trust_xff'] );

		// Content Signals directive in robots.txt (default: search=yes, ai-input=yes, ai-train=no).
		$settings['content_signal_enabled'] = ! empty( $_POST['focuaivi_content_signal_enabled'] );
		$cs_search                          = isset( $_POST['focuaivi_content_signal_search'] ) ? sanitize_key( wp_unslash( $_POST['focuaivi_content_signal_search'] ) ) : 'yes';
		$settings['content_signal_search']  = 'no' === $cs_search ? 'no' : 'yes';
		$cs_ai_input                        = isset( $_POST['focuaivi_content_signal_ai_input'] ) ? sanitize_key( wp_unslash( $_POST['focuaivi_content_signal_ai_input'] ) ) : 'yes';
		$settings['content_signal_ai_input'] = 'no' === $cs_ai_input ? 'no' : 'yes';
		$cs_ai_train                         = isset( $_POST['focuaivi_content_signal_ai_train'] ) ? sanitize_key( wp_unslash( $_POST['focuaivi_content_signal_ai_train'] ) ) : 'no';
		$settings['content_signal_ai_train'] = 'yes' === $cs_ai_train ? 'yes' : 'no';

		// MCP tools for the MCP gateway (FocusWeb MCP or AI Site Manager) (default: off).
		$settings[ FOCUAIVI_MCP::SETTING ] = ! empty( $_POST['focuaivi_mcp_enabled'] );

		// llms.txt titles and languages.
		$settings['llms_strip_site_suffix'] = ! empty( $_POST['focuaivi_llms_strip_site_suffix'] );
		$settings['llms_lang_suffixes']     = FOCUAIVI_Llms_Txt::sanitize_map_text( isset( $_POST['focuaivi_llms_lang_suffixes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['focuaivi_llms_lang_suffixes'] ) ) : '', true );
		$settings['llms_slug_pairs']        = FOCUAIVI_Llms_Txt::sanitize_map_text( isset( $_POST['focuaivi_llms_slug_pairs'] ) ? sanitize_textarea_field( wp_unslash( $_POST['focuaivi_llms_slug_pairs'] ) ) : '', false );

		update_option( FOCUAIVI_Schema::OPTION, $settings );
		delete_transient( 'focuaivi_robots_txt_preview' );
		FOCUAIVI_Llms_Txt::flush_cache();

		$mode_changed = null !== $new_mode && $new_mode !== $old_mode;
		if ( $mode_changed ) {
			FOCUAIVI_Mode::apply_change();
		}

		add_action(
			'admin_notices',
			function () use ( $mode_changed, $new_mode ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'focusweb-ai-visibility' ) . '</p></div>';
				if ( $mode_changed ) {
					$color = FOCUAIVI_Mode::MONITOR === $new_mode ? '#b45309' : '#1a7f37';
					echo '<div class="notice notice-info" style="border-inline-start-color:' . esc_attr( $color ) . '"><p>' . esc_html( FOCUAIVI_Mode::changed_message( $new_mode ) ) . '</p></div>';
				}
			}
		);
	}

	/**
	 * Analytics self-test:
	 * 1. Direct DB write — catches schema/DB problems.
	 * 2. Real HTTP request to llms.txt (cache-busted) — catches cache/CDN layers
	 *    that serve the file without reaching WordPress.
	 */
	public static function run_selftest() {
		if ( ! isset( $_POST['focuaivi_selftest'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );

		// Step 1: direct database write.
		FOCUAIVI_Agent_Log::log( 'selftest', 'selftest', '/focuaivi-selftest' );
		$since  = gmdate( 'Y-m-d H:i:s', time() - 120 );
		$direct = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE event = 'selftest' AND visited_at >= %s", $since ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( 0 === $direct ) {
			$db_error = $wpdb->last_error ? $wpdb->last_error : __( 'unknown database error', 'focusweb-ai-visibility' );
			self::set_selftest_result( 'error', 'db_write_failed', array( 'db_error' => $db_error ), $db_error );
			return;
		}

		// Step 2: real HTTP request to llms.txt with a cache-buster.
		$url      = home_url( '/llms.txt?focuaivi_nocache=' . wp_rand( 1000, 999999 ) );
		$before   = FOCUAIVI_Agent_Log::count_event( 'llms', 1 );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 15,
				'user-agent' => 'FOCUAIVI-SelfTest/' . FOCUAIVI_VERSION,
				'sslverify'  => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			$detail = $response->get_error_code() . ': ' . $response->get_error_message();
			self::set_selftest_result( 'warning', 'llms_fetch_error', array( 'error_message' => $response->get_error_message() ), $detail );
			return;
		}

		$after = FOCUAIVI_Agent_Log::count_event( 'llms', 1 );

		if ( $after > $before ) {
			self::set_selftest_result( 'success', 'ok', array(), '' );
		} else {
			$code_status  = (int) wp_remote_retrieve_response_code( $response );
			$cache_header = wp_remote_retrieve_header( $response, 'x-cache' );
			if ( '' === $cache_header ) {
				$cache_header = wp_remote_retrieve_header( $response, 'cf-cache-status' );
			}
			$detail = sprintf( 'HTTP %d', $code_status );
			if ( '' !== $cache_header ) {
				$detail .= '; cache header: ' . $cache_header;
			}
			self::set_selftest_result( 'warning', 'llms_not_logged', array(), $detail );
		}
	}

	/**
	 * Record a self-test outcome: shown as an admin notice, kept as the
	 * latest snapshot, and appended to a rolling log (capped at 20 entries)
	 * so past failures remain visible, not just the most recent one.
	 *
	 * Stores a code + params rather than a rendered message, so the display
	 * is translated fresh at render time (see self::selftest_message())
	 * instead of being frozen in whatever locale was active when the test
	 * ran — a mismatch that showed up as e.g. an English-locale admin page
	 * displaying a Hebrew self-test result from a past run.
	 *
	 * @param string $type   'success' | 'warning' | 'error'.
	 * @param string $code   'ok' | 'db_write_failed' | 'llms_fetch_error' | 'llms_not_logged'.
	 * @param array  $params Params for the given code.
	 * @param string $detail Raw technical detail (DB error, HTTP status, etc.), '' on success.
	 */
	private static function set_selftest_result( $type, $code, $params = array(), $detail = '' ) {
		$entry = array(
			'time'   => time(),
			'type'   => $type,
			'code'   => $code,
			'params' => $params,
			'detail' => $detail,
		);

		set_transient( 'focuaivi_selftest_' . get_current_user_id(), $entry, 300 );

		// Persistent snapshot of the last test conducted.
		update_option( 'focuaivi_selftest_last', $entry, false );

		// Rolling log of the last 20 tests, most recent first.
		$log = get_option( 'focuaivi_selftest_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, 20 );
		update_option( 'focuaivi_selftest_log', $log, false );
	}

	/**
	 * Translate a stored self-test result (code + params) into a
	 * human-readable message, computed fresh at render time using the
	 * current locale. See set_selftest_result() for why.
	 *
	 * @param string $code   One of 'ok' | 'db_write_failed' | 'llms_fetch_error' | 'llms_not_logged'.
	 * @param array  $params Params for the given code.
	 * @return string
	 */
	private static function selftest_message( $code, $params = array() ) {
		switch ( $code ) {
			case 'db_write_failed':
				/* translators: %s: database error message */
				return sprintf( __( 'Self-test failed: could not write to the log table (%s). Deactivate and reactivate the plugin to rebuild the table.', 'focusweb-ai-visibility' ), isset( $params['db_error'] ) ? $params['db_error'] : '' );
			case 'llms_fetch_error':
				/* translators: %s: HTTP error message */
				return sprintf( __( 'Self-test: database write OK, but the server could not fetch llms.txt (%s). Check that loopback requests are allowed on your host.', 'focusweb-ai-visibility' ), isset( $params['error_message'] ) ? $params['error_message'] : '' );
			case 'llms_not_logged':
				return __( 'Self-test: database write OK, but the llms.txt request was NOT logged — a cache/CDN layer is serving the file without reaching WordPress. Exclude /llms.txt and /wp-json/aiv/* from caching (NitroPack, Cloudflare, etc.).', 'focusweb-ai-visibility' );
			case 'ok':
			default:
				return __( 'Self-test passed: database write OK and the llms.txt request was logged. Analytics is working — if counters stay at 0, no AI agent has actually visited yet.', 'focusweb-ai-visibility' );
		}
	}

	private static function maybe_show_selftest_notice() {
		$selftest = get_transient( 'focuaivi_selftest_' . get_current_user_id() );
		if ( ! $selftest ) {
			return;
		}
		delete_transient( 'focuaivi_selftest_' . get_current_user_id() );
		// isset($selftest['params']) distinguishes new code+params entries from
		// pre-existing entries stored before this fix (which carry a frozen 'message').
		$notice_text = isset( $selftest['params'] ) ? self::selftest_message( $selftest['code'], $selftest['params'] ) : $selftest['message'];
		echo '<div class="notice notice-' . esc_attr( $selftest['type'] ) . ' is-dismissible"><p>' . esc_html( $notice_text ) . '</p></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Page 1: Dashboard                                                   */
	/* ------------------------------------------------------------------ */

	public static function render_dashboard() {
		$days       = FOCUAIVI_FREE_LOG_RETENTION_DAYS;
		$summary    = FOCUAIVI_Agent_Log::summary( $days );
		$top_urls   = FOCUAIVI_Agent_Log::top_urls( $days, 5 );
		$llms_reads = FOCUAIVI_Agent_Log::count_event( 'llms', $days );
		$questions  = FOCUAIVI_Agent_Log::recent_questions( $days, 10 );
		$bots       = FOCUAIVI_Agent_Log::bots();

		// KPI row + score gauge use fixed counts (not affected by the referral
		// section's own day selector further down).
		$total_visits    = array_sum( wp_list_pluck( $summary, 'visits' ) );
		$questions_total = FOCUAIVI_Agent_Log::count_event( 'ask', $days );
		$referral_total  = FOCUAIVI_Agent_Log::count_event( 'referral', $days );

		$llms_status   = FOCUAIVI_Admin_Status::check_llms_txt_status();
		$schema_status = FOCUAIVI_Admin_Status::check_schema_status();
		$has_activity  = ( $total_visits > 0 || $llms_reads > 0 || $referral_total > 0 );

		$score = 0;
		$score += $llms_status['ok'] ? 40 : 0;
		$score += $schema_status['ok'] ? 30 : 0;
		$score += $has_activity ? 30 : 0;

		$schema_settings_url = admin_url( 'admin.php?page=focusweb-ai-visibility-settings#schema-settings' );
		$schema_browser_url  = admin_url( 'admin.php?page=focusweb-ai-visibility-schema' );

		// One plain-language answer to "can AI see my site?", with the single
		// most useful next step, instead of leaving the gauge to be decoded.
		if ( FOCUAIVI_Mode::is_monitor() ) {
			$verdict = array(
				'level' => 'ok',
				'text'  => __( 'Monitor only: the plugin is recording AI activity without changing your site. Switch to Full optimization to prepare your site for AI.', 'focusweb-ai-visibility' ),
				'url'   => FOCUAIVI_Mode::settings_url(),
				'link'  => __( 'Change mode', 'focusweb-ai-visibility' ),
			);
		} elseif ( ! $llms_status['ok'] ) {
			$verdict = array(
				'level' => 'bad',
				'text'  => __( 'AI crawlers cannot read your llms.txt yet — fix this first.', 'focusweb-ai-visibility' ),
				'url'   => admin_url( 'admin.php?page=focusweb-ai-visibility-settings' ),
				'link'  => __( 'See why in Settings & Status', 'focusweb-ai-visibility' ),
			);
		} elseif ( ! $schema_status['ok'] ) {
			$verdict = array(
				'level' => 'bad',
				'text'  => __( 'A custom schema override is invalid, so AI systems may misread that page.', 'focusweb-ai-visibility' ),
				'url'   => $schema_browser_url,
				'link'  => __( 'Review it in the Schema Browser', 'focusweb-ai-visibility' ),
			);
		} elseif ( ! $has_activity ) {
			$verdict = array(
				'level' => 'ok',
				'text'  => __( 'Your site is set up for AI. No AI agent has visited in the last 7 days — normal for a new or low-traffic site; visits appear here as they happen.', 'focusweb-ai-visibility' ),
				'url'   => '',
				'link'  => '',
			);
		} else {
			$verdict = array(
				'level' => 'good',
				'text'  => sprintf(
					/* translators: 1: number of AI agent visits, 2: number of llms.txt reads (both over the last 7 days). */
					__( 'AI systems are reaching your site: %1$s visits and %2$s llms.txt reads in the last 7 days.', 'focusweb-ai-visibility' ),
					number_format_i18n( $total_visits ),
					number_format_i18n( $llms_reads )
				),
				'url'   => '',
				'link'  => '',
			);
		}
		$verdict_colors = array(
			'bad'  => '#b32d2e',
			'ok'   => '#2271b1',
			'good' => '#1a7f37',
		);

		$llms_url            = home_url( '/llms.txt' );
		$agent_url           = rest_url( 'focusweb-ai-visibility/v1/site-info' );
		?>
		<style>
			.focuaivi-kpi-row, .focuaivi-status-cards { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; }
			.focuaivi-kpi-tile { flex: 1 1 150px; background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 14px 16px; }
			.focuaivi-kpi-tile .focuaivi-num { font-size: 26px; font-weight: 700; color: #1d2327; line-height: 1.2; }
			.focuaivi-kpi-tile .focuaivi-label { font-size: 12px; color: #787c82; margin-top: 2px; }
			.focuaivi-status-card { flex: 1 1 220px; background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 14px 16px; }
			.focuaivi-status-card h3 { margin: 0 0 8px; font-size: 12px; text-transform: uppercase; letter-spacing: .02em; color: #787c82; }
			.focuaivi-two-col { display: grid; grid-template-columns: 1.3fr 1fr; gap: 0 28px; align-items: start; }
			@media (max-width: 1100px) { .focuaivi-two-col { grid-template-columns: 1fr; } }
		</style>

		<div class="wrap">
			<h1><?php esc_html_e( 'AI Visibility — Dashboard', 'focusweb-ai-visibility' ); ?><?php echo wp_kses_post( FOCUAIVI_Mode::badge() ); ?></h1>
			<?php echo wp_kses_post( FOCUAIVI_Mode::monitor_notice() ); ?>
			<?php FOCUAIVI_Review_Notice::render_card(); ?>
			<?php self::maybe_show_selftest_notice(); ?>

			<p style="max-width:760px;margin-bottom:4px">
				<?php esc_html_e( 'This dashboard shows how AI systems interact with your site — the traffic layer most analytics tools never show.', 'focusweb-ai-visibility' ); ?>
			</p>
			<details style="max-width:760px;margin-bottom:20px">
				<summary style="cursor:pointer;color:#2271b1"><?php esc_html_e( 'Learn more', 'focusweb-ai-visibility' ); ?></summary>
				<p style="margin-top:8px">
					<?php esc_html_e( 'This dashboard shows how AI systems interact with your site: which AI crawlers and assistants visit, which pages they fetch, how often your llms.txt map is read, and what questions agents ask through the agent endpoint. Every visit here is a machine reading your content — the traffic layer most analytics tools never show.', 'focusweb-ai-visibility' ); ?>
				</p>
			</details>

			<div style="display:flex;gap:24px;flex-wrap:wrap;align-items:center;margin-bottom:8px">
				<?php if ( FOCUAIVI_Mode::is_full() ) : // The score rates the optimization, which Monitor only mode switches off. ?>
				<div style="text-align:center">
					<?php echo FOCUAIVI_Admin_Widgets::render_score_gauge( $score ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping. ?>
					<p style="margin:2px 0 0;font-size:12px;color:#787c82;font-weight:600"><?php esc_html_e( 'AI Visibility Score', 'focusweb-ai-visibility' ); ?></p>
				</div>
				<?php endif; ?>
				<div class="focuaivi-kpi-row" style="flex:1;margin-bottom:0">
					<div class="focuaivi-kpi-tile">
						<div class="focuaivi-num"><?php echo esc_html( number_format_i18n( $total_visits ) ); ?></div>
						<div class="focuaivi-label"><?php esc_html_e( 'AI agent visits', 'focusweb-ai-visibility' ); ?></div>
					</div>
					<div class="focuaivi-kpi-tile">
						<div class="focuaivi-num"><?php echo esc_html( number_format_i18n( $llms_reads ) ); ?></div>
						<div class="focuaivi-label"><?php esc_html_e( 'llms.txt reads', 'focusweb-ai-visibility' ); ?></div>
					</div>
					<div class="focuaivi-kpi-tile">
						<div class="focuaivi-num"><?php echo esc_html( number_format_i18n( $referral_total ) ); ?></div>
						<div class="focuaivi-label"><?php esc_html_e( 'Referral events', 'focusweb-ai-visibility' ); ?></div>
					</div>
					<div class="focuaivi-kpi-tile">
						<div class="focuaivi-num"><?php echo esc_html( number_format_i18n( $questions_total ) ); ?></div>
						<div class="focuaivi-label"><?php esc_html_e( 'Questions asked', 'focusweb-ai-visibility' ); ?></div>
					</div>
				</div>
			</div>

			<p style="max-width:760px;margin:0 0 20px;padding:10px 14px;background:#fff;border:1px solid #dcdcde;border-inline-start:4px solid <?php echo esc_attr( $verdict_colors[ $verdict['level'] ] ); ?>;border-radius:4px">
				<?php echo esc_html( $verdict['text'] ); ?>
				<?php if ( '' !== $verdict['url'] ) : ?>
					<a href="<?php echo esc_url( $verdict['url'] ); ?>"><?php echo esc_html( $verdict['link'] ); ?></a>
				<?php endif; ?>
			</p>

			<div class="focuaivi-status-cards">
				<div class="focuaivi-status-card">
					<h3>llms.txt</h3>
					<p style="margin:0 0 8px">
						<?php echo wp_kses_post( FOCUAIVI_Admin_Widgets::status_badge_for( $llms_status ) ); ?>
					</p>
					<p style="margin:0">
						<?php if ( FOCUAIVI_Mode::is_monitor() ) : ?>
							<?php echo esc_html( $llms_status['message'] ); ?>
						<?php else : ?>
						<a href="<?php echo esc_url( $llms_url ); ?>" target="_blank" title="<?php echo esc_attr( $llms_url ); ?>"><?php esc_html_e( 'Open llms.txt', 'focusweb-ai-visibility' ); ?> ↗</a>
						<button type="button" class="button button-small" style="margin-inline-start:6px" onclick="navigator.clipboard.writeText('<?php echo esc_js( $llms_url ); ?>').then(function(){var b=event.target,t=b.textContent;b.textContent='<?php echo esc_js( __( 'Copied!', 'focusweb-ai-visibility' ) ); ?>';setTimeout(function(){b.textContent=t;},1500);})">
							<?php esc_html_e( 'Copy', 'focusweb-ai-visibility' ); ?>
						</button>
						<?php endif; ?>
					</p>
				</div>
				<div class="focuaivi-status-card">
					<h3><?php esc_html_e( 'Agent endpoint', 'focusweb-ai-visibility' ); ?></h3>
					<?php if ( FOCUAIVI_Mode::is_monitor() ) : ?>
						<p style="margin:0 0 8px"><?php echo wp_kses_post( FOCUAIVI_Admin_Widgets::status_badge_for( $llms_status ) ); ?></p>
						<p style="margin:0"><?php echo esc_html( $llms_status['message'] ); ?></p>
					<?php else : ?>
					<p style="margin:0 0 8px"><span style="color:#1a7f37;font-weight:600">&#10003; <?php esc_html_e( 'Active', 'focusweb-ai-visibility' ); ?></span></p>
					<p style="margin:0">
						<a href="<?php echo esc_url( $agent_url ); ?>" target="_blank" title="<?php echo esc_attr( $agent_url ); ?>"><?php esc_html_e( 'Open endpoint', 'focusweb-ai-visibility' ); ?> ↗</a>
						<button type="button" class="button button-small" style="margin-inline-start:6px" onclick="navigator.clipboard.writeText('<?php echo esc_js( $agent_url ); ?>').then(function(){var b=event.target,t=b.textContent;b.textContent='<?php echo esc_js( __( 'Copied!', 'focusweb-ai-visibility' ) ); ?>';setTimeout(function(){b.textContent=t;},1500);})">
							<?php esc_html_e( 'Copy', 'focusweb-ai-visibility' ); ?>
						</button>
					</p>
					<?php endif; ?>
				</div>
				<div class="focuaivi-status-card">
					<h3><?php esc_html_e( 'Structured data', 'focusweb-ai-visibility' ); ?></h3>
					<p style="margin:0 0 8px">
						<?php echo wp_kses_post( FOCUAIVI_Admin_Widgets::status_badge_for( $schema_status ) ); ?>
					</p>
					<p style="margin:0">
						<?php
						if ( FOCUAIVI_Mode::is_monitor() ) {
							echo esc_html( $schema_status['message'] );
						} elseif ( FOCUAIVI_Schema::force_enabled() ) {
							esc_html_e( 'Active — force mode (plugin schema wins site-wide)', 'focusweb-ai-visibility' );
						} elseif ( FOCUAIVI_Schema::seo_plugin_active() ) {
							esc_html_e( 'Deferred to your SEO plugin (per-page overrides still apply)', 'focusweb-ai-visibility' );
						} else {
							esc_html_e( 'Active (baseline JSON-LD)', 'focusweb-ai-visibility' );
						}
						?>
						— <a href="<?php echo esc_url( $schema_settings_url ); ?>"><?php esc_html_e( 'Manage', 'focusweb-ai-visibility' ); ?></a>
					</p>
				</div>
			</div>

			<div class="focuaivi-two-col" style="margin-bottom:20px">
				<div>
					<h2 style="margin-bottom:4px">
						<?php
						/* translators: %d: number of days of history in the free tier */
						printf( esc_html__( 'AI agent activity — last %d days', 'focusweb-ai-visibility' ), (int) $days );
						?>
					</h2>
					<p style="margin:0 0 8px">
						<a href="<?php echo esc_url( focuaivi_pro_url() ); ?>" style="font-size:12px;color:#787c82"><?php esc_html_e( 'Upgrade for full history →', 'focusweb-ai-visibility' ); ?></a>
					</p>
					<?php FOCUAIVI_Admin_Widgets::render_chart( $days, array( 'page' ), __( 'The chart will appear once agent visits are recorded.', 'focusweb-ai-visibility' ) ); ?>

					<h2>
						<?php
						/* translators: %d: number of days of history in the free tier */
						printf( esc_html__( 'llms.txt reads by agent — last %d days', 'focusweb-ai-visibility' ), (int) $days );
						?>
					</h2>
					<p>
						<strong><?php esc_html_e( 'Total reads', 'focusweb-ai-visibility' ); ?>:</strong>
						<?php echo esc_html( number_format_i18n( $llms_reads ) ); ?>
					</p>
					<?php FOCUAIVI_Admin_Widgets::render_chart( $days, array( 'llms' ), __( 'The chart will appear once llms.txt reads are recorded.', 'focusweb-ai-visibility' ) ); ?>
				</div>

				<div>
					<?php if ( ! empty( $summary ) ) : ?>
						<h2><?php esc_html_e( 'Visits by agent', 'focusweb-ai-visibility' ); ?></h2>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Agent', 'focusweb-ai-visibility' ); ?></th>
									<th><?php esc_html_e( 'Visits', 'focusweb-ai-visibility' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $summary as $row ) : ?>
									<tr>
										<td><?php echo esc_html( FOCUAIVI_Admin_Widgets::bot_label( $row['bot'], $bots ) ); ?></td>
										<td><?php echo esc_html( $row['visits'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>

						<h2><?php esc_html_e( 'Most-fetched URLs', 'focusweb-ai-visibility' ); ?></h2>
						<table class="widefat striped">
							<tbody>
								<?php foreach ( $top_urls as $row ) : ?>
									<tr>
										<td><?php echo esc_html( $row['request_uri'] ); ?></td>
										<td><?php echo esc_html( $row['visits'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php else : ?>
						<h2><?php esc_html_e( 'Visits by agent', 'focusweb-ai-visibility' ); ?></h2>
						<p><?php esc_html_e( 'No AI agent visits recorded yet. Data appears here as soon as a known AI crawler or assistant fetches a page.', 'focusweb-ai-visibility' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<?php
			$ref_days_options = array( 1, 3, 7 );
			$ref_days         = isset( $_GET['focuaivi_ref_days'] ) ? absint( wp_unslash( $_GET['focuaivi_ref_days'] ) ) : $days; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filter, no state change.
			if ( ! in_array( $ref_days, $ref_days_options, true ) ) {
				$ref_days = $days;
			}
			$ref_total  = FOCUAIVI_Agent_Log::count_event( 'referral', $ref_days );
			$ref_by_bot = FOCUAIVI_Agent_Log::summary_for_event( 'referral', $ref_days );
			$referrals  = FOCUAIVI_Agent_Log::recent_events( 'referral', $ref_days, 10 );
			$ref_colors = FOCUAIVI_Admin_Widgets::assign_colors( wp_list_pluck( $ref_by_bot, 'bot' ) );
			?>
			<h2><?php esc_html_e( 'AI referral events fired in Google Analytics', 'focusweb-ai-visibility' ); ?></h2>

			<form method="get" style="margin:8px 0">
				<input type="hidden" name="page" value="<?php echo esc_attr( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'focusweb-ai-visibility' ); ?>" /><?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filter, no state change. ?>
				<label>
					<?php esc_html_e( 'Show the last:', 'focusweb-ai-visibility' ); ?>
					<select name="focuaivi_ref_days" onchange="this.form.submit()">
						<?php foreach ( $ref_days_options as $opt ) : ?>
							<option value="<?php echo esc_attr( $opt ); ?>" <?php selected( $ref_days, $opt ); ?>>
								<?php
								/* translators: %d: number of days */
								echo esc_html( sprintf( _n( '%d day', '%d days', $opt, 'focusweb-ai-visibility' ), $opt ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
				<noscript><button type="submit" class="button"><?php esc_html_e( 'Update', 'focusweb-ai-visibility' ); ?></button></noscript>
				<span class="description" style="margin-inline-start:8px">
					<?php
					/* translators: %d: max retention days in the free tier */
					echo esc_html( sprintf( __( '(free tier keeps %d days of history)', 'focusweb-ai-visibility' ), FOCUAIVI_FREE_LOG_RETENTION_DAYS ) );
					?>
				</span>
			</form>

			<p>
				<strong><?php esc_html_e( 'Total events sent', 'focusweb-ai-visibility' ); ?>:</strong>
				<?php echo esc_html( number_format_i18n( $ref_total ) ); ?>
			</p>

			<?php if ( ! empty( $ref_by_bot ) ) : ?>
				<p style="margin-top:0">
					<?php foreach ( $ref_by_bot as $row ) : ?>
						<span style="display:inline-block;margin-inline-end:16px;white-space:nowrap">
							<span style="display:inline-block;width:12px;height:12px;border-radius:2px;background:<?php echo esc_attr( $ref_colors[ $row['bot'] ] ); ?>;margin-inline-end:5px;vertical-align:middle"></span>
							<strong><?php echo esc_html( $row['bot'] ); ?>:</strong>
							<?php echo esc_html( number_format_i18n( (int) $row['visits'] ) ); ?>
						</span>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>

			<?php FOCUAIVI_Admin_Widgets::render_chart( $ref_days, array( 'referral' ), __( 'The chart will appear once referral events are recorded.', 'focusweb-ai-visibility' ) ); ?>

			<?php if ( empty( $referrals ) ) : ?>
				<p><?php esc_html_e( 'No referral events yet. Events appear here after a visitor arrives from an AI chat while the integration is enabled.', 'focusweb-ai-visibility' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Source', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Details', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Page', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'When', 'focusweb-ai-visibility' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $referrals as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['bot'] ); ?></td>
								<td><?php echo esc_html( $row['query'] ); ?></td>
								<td style="max-width:340px;overflow-wrap:anywhere"><?php echo esc_html( $row['request_uri'] ); ?></td>
								<td><?php echo esc_html( $row['visited_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php if ( $ref_total > 0 ) : ?>
				<form method="post" style="margin-top:12px" onsubmit="return confirm('<?php echo esc_js( __( 'Permanently delete all logged AI referral events? This cannot be undone.', 'focusweb-ai-visibility' ) ); ?>');">
					<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
					<button type="submit" name="focuaivi_reset_referrals" value="1" class="button">
						<?php esc_html_e( 'Reset referral counter', 'focusweb-ai-visibility' ); ?>
					</button>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Recent agent questions', 'focusweb-ai-visibility' ); ?></h2>
			<?php if ( empty( $questions ) ) : ?>
				<p><?php esc_html_e( 'No agent questions yet. Questions asked through the agent endpoint will appear here.', 'focusweb-ai-visibility' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:760px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Question', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Agent', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'When', 'focusweb-ai-visibility' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $questions as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['query'] ); ?></td>
								<td><?php echo esc_html( FOCUAIVI_Admin_Widgets::bot_label( $row['bot'], $bots ) ); ?></td>
								<td><?php echo esc_html( $row['visited_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Page 2: Schema Browser                                              */
	/* ------------------------------------------------------------------ */

	public static function render_schema_browser() {
		$items = get_posts(
			array(
				'post_type'   => apply_filters( 'focuaivi_schema_editor_post_types', array( 'post', 'page' ) ),
				'numberposts' => 50,
				'post_status' => 'publish',
				'orderby'     => 'modified',
				'order'       => 'DESC',
			)
		);

		// Compute everything once per item: the coverage stats above the
		// table and the table rows themselves both read from this, so
		// nothing gets built twice.
		$rows          = array();
		$invalid_count = 0;
		foreach ( $items as $item ) {
			$custom    = FOCUAIVI_Schema::custom_json_for( $item->ID );
			$is_custom = ( '' !== $custom );
			$raw_mode  = get_post_meta( $item->ID, FOCUAIVI_Schema::META_MODE, true );
			$raw_mode  = ( 'custom' === $raw_mode ) ? 'custom' : 'auto';
			$raw_json  = (string) get_post_meta( $item->ID, FOCUAIVI_Schema::META_JSON, true );
			$invalid   = ( 'custom' === $raw_mode && ! $is_custom && '' !== trim( $raw_json ) );

			$data = $is_custom ? json_decode( $custom, true ) : FOCUAIVI_Schema::build( $item );
			$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

			$schema_types   = $invalid ? array() : FOCUAIVI_Schema::extract_types( $data );
			$missing_fields = $invalid ? array() : FOCUAIVI_Schema::missing_recommended_fields( $data );

			if ( $invalid ) {
				++$invalid_count;
			}

			// Known-bot fetches of this exact page, in the free tier's
			// retention window — the closest available proxy for "AI systems
			// actually received this page's schema" (see note above the table).
			// The per-visit log is only fetched when there's at least one hit,
			// to skip a second query for the common all-zero case.
			$path          = (string) wp_parse_url( get_permalink( $item ), PHP_URL_PATH );
			$fetch_total   = FOCUAIVI_Agent_Log::visits_for_path( $path, FOCUAIVI_FREE_LOG_RETENTION_DAYS );
			$recent_visits = $fetch_total > 0 ? FOCUAIVI_Agent_Log::recent_visits_for_path( $path, FOCUAIVI_FREE_LOG_RETENTION_DAYS ) : array();

			// Prefill the editor with whatever is currently in effect: the
			// saved custom draft if one exists (even an invalid one, so the
			// user can fix it), otherwise the current generated schema as a
			// ready-to-edit starting point.
			$editor_content = ( '' !== trim( $raw_json ) ) ? $raw_json : $json;

			$rows[] = array(
				'item'           => $item,
				'is_custom'      => $is_custom,
				'raw_mode'       => $raw_mode,
				'invalid'        => $invalid,
				'json'           => $json,
				'editor_content' => $editor_content,
				'schema_types'   => $schema_types,
				'missing_fields' => $missing_fields,
				'fetch_total'    => $fetch_total,
				'recent_visits'  => $recent_visits,
			);
		}

		$total          = count( $rows );
		$valid_count    = $total - $invalid_count;
		$rich_ready     = 0;
		$fetched_count  = 0;
		foreach ( $rows as $row ) {
			if ( ! $row['invalid'] && empty( $row['missing_fields'] ) ) {
				++$rich_ready;
			}
			if ( $row['fetch_total'] > 0 ) {
				++$fetched_count;
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Visibility — Schema Browser', 'focusweb-ai-visibility' ); ?><?php echo wp_kses_post( FOCUAIVI_Mode::badge() ); ?></h1>
			<?php echo wp_kses_post( FOCUAIVI_Mode::monitor_notice() ); ?>

			<p style="max-width:760px">
				<?php esc_html_e( 'The JSON-LD schema of every page and post, exactly as AI systems and search engines see it. Expand a row to inspect the markup; use Validate to check it against the live page on validator.schema.org, or Edit to change the mode or write a custom override right here.', 'focusweb-ai-visibility' ); ?>
			</p>

			<details style="max-width:760px;margin:0 0 16px;padding:10px 14px;background:#fff;border:1px solid #dcdcde;border-radius:4px">
				<summary style="cursor:pointer;font-weight:600"><?php esc_html_e( 'How schema types, several schemas and duplicates work', 'focusweb-ai-visibility' ); ?></summary>
				<ul style="margin:10px 0 0 18px;list-style:disc">
					<li><?php esc_html_e( 'Automatic: every page gets a type on its own. Pages and the home page are described as WebPage, posts as Article, and the blog index and archives as CollectionPage.', 'focusweb-ai-visibility' ); ?></li>
					<li><?php esc_html_e( 'Choose a type: Edit → Schema type changes what a page is described as (for example AboutPage, Product or Service). A type chosen here replaces your SEO plugin\'s schema on that page.', 'focusweb-ai-visibility' ); ?></li>
					<li><?php esc_html_e( 'Several schemas on one page: Custom JSON-LD can hold many items in one @graph, for example a WebPage together with a FAQPage and a Product. It replaces all other schema on the page, so include everything you want to keep.', 'focusweb-ai-visibility' ); ?></li>
					<li><?php esc_html_e( 'FAQ: open the page, turn on Add a FAQPage in its AI Visibility — Schema box, then press Detect from the live page or write the questions yourself. The FAQPage is added next to the page\'s other schema, whichever plugin outputs it.', 'focusweb-ai-visibility' ); ?></li>
					<li><?php esc_html_e( 'Duplicates: a page should describe itself once — one WebPage, one FAQPage and so on. Duplicates usually appear when an SEO plugin, a page-builder widget and this plugin all output the same thing. Use Check live page to see which source outputs what.', 'focusweb-ai-visibility' ); ?></li>
				</ul>
				<p style="margin:10px 0 4px"><?php esc_html_e( 'Example of a Custom JSON-LD with a WebPage and a FAQPage:', 'focusweb-ai-visibility' ); ?></p>
				<pre dir="ltr" style="margin:0;overflow:auto;background:#f6f7f7;padding:10px;border:1px solid #dcdcde;border-radius:4px;font-size:12px;text-align:left">{
  "@context": "https://schema.org",
  "@graph": [
    { "@type": "WebPage", "@id": "https://example.com/page/#webpage", "name": "Page title" },
    { "@type": "FAQPage", "@id": "https://example.com/page/#faq",
      "isPartOf": { "@id": "https://example.com/page/#webpage" },
      "mainEntity": [
        { "@type": "Question", "name": "A question shown on the page?",
          "acceptedAnswer": { "@type": "Answer", "text": "The same answer, as shown on the page." } }
      ] }
  ]
}</pre>
			</details>

			<?php FOCUAIVI_Schema_Scan::render_panel(); ?>

			<?php if ( $total > 0 ) : ?>
				<?php
				$valid_pct   = round( ( $valid_count / $total ) * 100 );
				$rich_pct    = round( ( $rich_ready / $total ) * 100 );
				$fetched_pct = round( ( $fetched_count / $total ) * 100 );
				?>
				<div style="display:flex;gap:28px;flex-wrap:wrap;align-items:flex-start;max-width:900px;margin:16px 0;padding:16px 20px;background:#fff;border:1px solid #dcdcde;border-radius:4px">
					<div style="text-align:center">
						<?php echo FOCUAIVI_Admin_Widgets::render_mini_gauge( $valid_pct ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr internally. ?>
						<p style="margin:4px 0 0;font-size:12px;color:#1d2327;font-weight:600"><?php esc_html_e( 'Valid schema', 'focusweb-ai-visibility' ); ?></p>
						<p style="margin:0;font-size:11px;color:#787c82"><?php echo esc_html( sprintf( '%1$d / %2$d', $valid_count, $total ) ); ?></p>
					</div>
					<div style="text-align:center">
						<?php echo FOCUAIVI_Admin_Widgets::render_mini_gauge( $rich_pct ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr internally. ?>
						<p style="margin:4px 0 0;font-size:12px;color:#1d2327;font-weight:600"><?php esc_html_e( 'Rich-result ready', 'focusweb-ai-visibility' ); ?></p>
						<p style="margin:0;font-size:11px;color:#787c82"><?php echo esc_html( sprintf( '%1$d / %2$d', $rich_ready, $total ) ); ?></p>
					</div>
					<div style="text-align:center">
						<?php echo FOCUAIVI_Admin_Widgets::render_mini_gauge( $fetched_pct ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr internally. ?>
						<p style="margin:4px 0 0;font-size:12px;color:#1d2327;font-weight:600"><?php esc_html_e( 'AI bot fetch coverage', 'focusweb-ai-visibility' ); ?></p>
						<p style="margin:0;font-size:11px;color:#787c82"><?php echo esc_html( sprintf( '%1$d / %2$d', $fetched_count, $total ) ); ?></p>
					</div>
					<div style="flex:1;min-width:220px;font-size:12px;color:#787c82;padding-top:6px">
						<p style="margin:0 0 6px">
							<?php esc_html_e( '"Rich-result ready" means the fields Google looks for (image, author, logo, etc.) are all present, not just that the JSON is valid.', 'focusweb-ai-visibility' ); ?>
						</p>
						<p style="margin:0 0 8px">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of days of retained log history */
									__( '"AI bot fetch coverage" is the share of pages a known AI crawler (GPTBot, ClaudeBot, PerplexityBot, etc.) actually fetched in the last %d days. A fetch proves that page\'s schema was delivered — not that it was parsed or used.', 'focusweb-ai-visibility' ),
									FOCUAIVI_FREE_LOG_RETENTION_DAYS
								)
							);
							?>
						</p>
						<?php if ( $fetched_count > 0 ) : ?>
							<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Permanently delete the AI bot fetch history for every page? This cannot be undone.', 'focusweb-ai-visibility' ) ); ?>');">
								<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
								<button type="submit" name="focuaivi_delete_all_page_visits" value="1" class="button button-small" style="color:#b32d2e">
									<?php esc_html_e( 'Delete history for all pages', 'focusweb-ai-visibility' ); ?>
								</button>
							</form>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Title', 'focusweb-ai-visibility' ); ?></th>
						<th><?php esc_html_e( 'Type', 'focusweb-ai-visibility' ); ?></th>
						<th><?php esc_html_e( 'Schema Type', 'focusweb-ai-visibility' ); ?></th>
						<th><?php esc_html_e( 'Mode', 'focusweb-ai-visibility' ); ?></th>
						<th><?php esc_html_e( 'Rich results', 'focusweb-ai-visibility' ); ?></th>
						<th>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of days of retained log history */
									__( 'AI bot fetches (last %d days)', 'focusweb-ai-visibility' ),
									FOCUAIVI_FREE_LOG_RETENTION_DAYS
								)
							);
							?>
						</th>
						<th><?php esc_html_e( 'Schema', 'focusweb-ai-visibility' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$item           = $row['item'];
						$is_custom      = $row['is_custom'];
						$raw_mode       = $row['raw_mode'];
						$invalid        = $row['invalid'];
						$json           = $row['json'];
						$editor_content = $row['editor_content'];
						$schema_types   = $row['schema_types'];
						$missing_fields = $row['missing_fields'];
						$fetch_total    = $row['fetch_total'];
						$recent_visits  = $row['recent_visits'];

						$permalink    = get_permalink( $item );
						$validate_url = 'https://validator.schema.org/#url=' . rawurlencode( $permalink );
						?>
						<tr>
							<td><a href="<?php echo esc_url( $permalink ); ?>" target="_blank"><?php echo esc_html( get_the_title( $item ) ); ?></a></td>
							<td><?php echo esc_html( $item->post_type ); ?></td>
							<td><?php echo esc_html( empty( $schema_types ) ? '—' : implode( ', ', $schema_types ) ); ?></td>
							<td>
								<?php
								if ( $invalid ) {
									echo '<span style="color:#b32d2e;font-weight:600">' . esc_html__( 'Custom — invalid JSON (ignored)', 'focusweb-ai-visibility' ) . '</span>';
								} elseif ( $is_custom ) {
									echo '<span style="color:#1a7f37;font-weight:600">' . esc_html__( 'Custom override', 'focusweb-ai-visibility' ) . '</span>';
								} else {
									echo '<span style="color:#2271b1;font-weight:600">' . esc_html__( 'Automatic', 'focusweb-ai-visibility' ) . '</span>';
								}
								?>
							</td>
							<td>
								<?php if ( $invalid ) : ?>
									<span style="color:#787c82">&mdash;</span>
								<?php elseif ( empty( $missing_fields ) ) : ?>
									<span style="color:#1a7f37;font-weight:600"><?php esc_html_e( 'Complete', 'focusweb-ai-visibility' ); ?></span>
								<?php else : ?>
									<span style="color:#b45309;font-weight:600" title="<?php echo esc_attr( implode( ', ', $missing_fields ) ); ?>">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %s: comma-separated list of missing field names */
												__( 'Missing: %s', 'focusweb-ai-visibility' ),
												implode( ', ', $missing_fields )
											)
										);
										?>
									</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $fetch_total > 0 ) : ?>
									<?php $fetch_path = (string) wp_parse_url( $permalink, PHP_URL_PATH ); ?>
									<details>
										<summary style="cursor:pointer;color:#1a7f37;font-weight:600"><?php echo esc_html( $fetch_total ); ?></summary>
										<div style="margin-top:6px;max-height:180px;overflow:auto;min-width:220px">
											<table style="width:100%;border-collapse:collapse;font-size:11px">
												<thead>
													<tr>
														<th style="padding:2px 8px 4px 0;text-align:left;white-space:nowrap"><?php esc_html_e( 'Bot', 'focusweb-ai-visibility' ); ?></th>
														<th style="padding:2px 0 4px;text-align:left;white-space:nowrap"><?php esc_html_e( 'Date/time', 'focusweb-ai-visibility' ); ?></th>
													</tr>
												</thead>
												<tbody>
													<?php foreach ( $recent_visits as $visit ) : ?>
														<tr>
															<td style="padding:2px 8px 2px 0;white-space:nowrap"><?php echo esc_html( FOCUAIVI_Admin_Widgets::bot_label( $visit['bot'], FOCUAIVI_Agent_Log::bots() ) ); ?></td>
															<td style="padding:2px 0;color:#787c82;white-space:nowrap">
																<?php echo esc_html( get_date_from_gmt( $visit['visited_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?>
															</td>
														</tr>
													<?php endforeach; ?>
												</tbody>
											</table>
										</div>
										<form method="post" style="margin-top:6px" onsubmit="return confirm('<?php echo esc_js( __( 'Permanently delete the AI bot fetch history for this page? This cannot be undone.', 'focusweb-ai-visibility' ) ); ?>');">
											<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
											<input type="hidden" name="focuaivi_fetch_path" value="<?php echo esc_attr( $fetch_path ); ?>" />
											<button type="submit" name="focuaivi_delete_page_visits" value="1" class="button button-small" style="color:#b32d2e">
												<?php esc_html_e( 'Delete history', 'focusweb-ai-visibility' ); ?>
											</button>
										</form>
									</details>
								<?php else : ?>
									<span style="color:#787c82">&mdash;</span>
								<?php endif; ?>
							</td>
							<td style="max-width:480px">
								<details>
									<summary style="cursor:pointer"><?php esc_html_e( 'View JSON-LD', 'focusweb-ai-visibility' ); ?></summary>
									<pre dir="ltr" style="max-height:260px;overflow:auto;background:#f6f7f7;padding:10px;border:1px solid #dcdcde;border-radius:4px;font-size:12px;text-align:left"><?php echo esc_html( $json ); ?></pre>
								</details>
							</td>
							<td style="white-space:nowrap">
								<a class="button button-small" href="<?php echo esc_url( $validate_url ); ?>" target="_blank" rel="noopener">
									<?php esc_html_e( 'Validate', 'focusweb-ai-visibility' ); ?>
								</a>
								<details style="display:inline-block;margin-inline-start:4px">
									<summary class="button button-small" style="cursor:pointer;display:inline-block"><?php esc_html_e( 'Edit', 'focusweb-ai-visibility' ); ?></summary>
									<div style="margin-top:8px;min-width:360px;max-width:480px;padding:10px;border:1px solid #dcdcde;border-radius:4px;background:#f6f7f7">
										<form method="post">
											<?php wp_nonce_field( FOCUAIVI_Schema_Editor::NONCE, FOCUAIVI_Schema_Editor::NONCE ); ?>
											<input type="hidden" name="focuaivi_schema_post_id" value="<?php echo esc_attr( $item->ID ); ?>" />
											<p style="margin-top:0">
												<label>
													<input type="radio" name="focuaivi_schema_mode" value="auto" <?php checked( $raw_mode, 'auto' ); ?> />
													<?php esc_html_e( 'Automatic', 'focusweb-ai-visibility' ); ?>
												</label>
												<label style="margin-inline-start:12px">
													<input type="radio" name="focuaivi_schema_mode" value="custom" <?php checked( $raw_mode, 'custom' ); ?> />
													<?php esc_html_e( 'Custom override', 'focusweb-ai-visibility' ); ?>
												</label>
											</p>
											<?php FOCUAIVI_Schema_Editor::render_type_select( $item, 'focuaivi_schema_type' ); ?>
											<textarea name="focuaivi_schema_json" rows="8" dir="ltr" style="width:100%;font-family:monospace;font-size:12px"><?php echo esc_textarea( $editor_content ); ?></textarea>
											<p class="description" style="margin:4px 0 8px"><?php esc_html_e( 'Must be valid JSON to take effect.', 'focusweb-ai-visibility' ); ?></p>
											<button type="submit" name="focuaivi_schema_browser_save" value="1" class="button button-primary button-small">
												<?php esc_html_e( 'Save', 'focusweb-ai-visibility' ); ?>
											</button>
										</form>
									</div>
								</details>
								<?php $edit_link = get_edit_post_link( $item->ID, 'raw' ); ?>
								<?php if ( $edit_link ) : ?>
									<a class="button button-small" style="margin-top:4px" href="<?php echo esc_url( $edit_link . '#focuaivi-schema-editor' ); ?>"><?php esc_html_e( 'Edit FAQ', 'focusweb-ai-visibility' ); ?></a>
								<?php endif; ?>
								<div style="margin-top:8px"><?php FOCUAIVI_Schema_Check::render_control( $item->ID ); ?></div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Page 3: Settings                                                    */
	/* ------------------------------------------------------------------ */

	public static function render_settings() {
		$ga              = FOCUAIVI_GA::settings();
		$content_signals = FOCUAIVI_Content_Signals::settings();
		$llms_cfg        = FOCUAIVI_Llms_Txt::settings();
		$llms_examples   = FOCUAIVI_Llms_Txt::settings_examples();

		$analytics_status = FOCUAIVI_Admin_Status::check_analytics_status();
		$llms_status       = FOCUAIVI_Admin_Status::check_llms_txt_status();
		$schema_status     = FOCUAIVI_Admin_Status::check_schema_status();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Visibility — Settings & Status', 'focusweb-ai-visibility' ); ?><?php echo wp_kses_post( FOCUAIVI_Mode::badge() ); ?></h1>
			<?php self::maybe_show_selftest_notice(); ?>

			<?php FOCUAIVI_Mode::render_settings_section( 'focuaivi-settings-form' ); ?>

			<h2><?php esc_html_e( 'Status', 'focusweb-ai-visibility' ); ?></h2>
			<table class="widefat striped" style="max-width:760px">
				<tbody>
					<tr>
						<td style="width:180px"><strong><?php esc_html_e( 'Analytics', 'focusweb-ai-visibility' ); ?></strong></td>
						<td style="width:120px"><?php echo wp_kses_post( FOCUAIVI_Admin_Widgets::status_badge( $analytics_status['ok'] ) ); ?></td>
						<td><?php echo esc_html( $analytics_status['message'] ); ?></td>
					</tr>
					<tr>
						<td><strong><?php esc_html_e( 'LLMS access', 'focusweb-ai-visibility' ); ?></strong></td>
						<td><?php echo wp_kses_post( FOCUAIVI_Admin_Widgets::status_badge_for( $llms_status ) ); ?></td>
						<td><?php echo esc_html( $llms_status['message'] ); ?></td>
					</tr>
					<tr>
						<td><strong><?php esc_html_e( 'Schema enforcement', 'focusweb-ai-visibility' ); ?></strong></td>
						<td><?php echo wp_kses_post( FOCUAIVI_Admin_Widgets::status_badge_for( $schema_status ) ); ?></td>
						<td><?php echo esc_html( $schema_status['message'] ); ?></td>
					</tr>
				</tbody>
			</table>

			<?php if ( FOCUAIVI_Mode::is_full() ) : ?>
			<form method="post" style="margin:12px 0 0;max-width:760px">
				<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
				<button type="submit" name="focuaivi_regenerate_llms" value="1" class="button">
					<?php esc_html_e( 'Regenerate llms.txt now', 'focusweb-ai-visibility' ); ?>
				</button>
				<span class="description" style="margin-inline-start:8px">
					<?php esc_html_e( 'Rebuilds llms.txt immediately instead of waiting for its 12-hour cache — use it after changing SEO settings, noindexing or password-protecting pages, or editing content with tools that bypass the editor.', 'focusweb-ai-visibility' ); ?>
				</span>
			</form>
			<?php endif; ?>

			<form method="post" id="focuaivi-settings-form">
				<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>

				<h2 id="schema-settings"><?php esc_html_e( 'Schema settings', 'focusweb-ai-visibility' ); ?></h2>
				<?php if ( FOCUAIVI_Mode::is_monitor() ) : ?>
					<p class="description"><?php esc_html_e( 'Not applied while Monitor only mode is on.', 'focusweb-ai-visibility' ); ?></p>
				<?php endif; ?>
				<label>
					<input type="checkbox" name="focuaivi_force_schema" value="1" <?php checked( FOCUAIVI_Schema::force_enabled() ); ?> />
					<?php esc_html_e( 'Force plugin schema site-wide (suppress Yoast / Rank Math / AIOSEO schema output)', 'focusweb-ai-visibility' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'You can also override schema per page: every post and page has an "AI Visibility — Schema" box showing the generated JSON-LD, with an editable custom override.', 'focusweb-ai-visibility' ); ?>
				</p>

				<h2><?php esc_html_e( 'MCP (FocusWeb MCP)', 'focusweb-ai-visibility' ); ?></h2>
				<label>
					<input type="checkbox" name="focuaivi_mcp_enabled" value="1" <?php checked( FOCUAIVI_MCP::is_enabled() ); ?> />
					<?php esc_html_e( 'Offer AI Visibility tools to AI agents through your MCP gateway (default: off)', 'focusweb-ai-visibility' ); ?>
				</label>
				<p class="description" style="max-width:760px">
					<?php esc_html_e( 'Lets AI agents connected to your MCP gateway (FocusWeb MCP or AI Site Manager) read your AI-bot analytics, llms.txt and page schema, regenerate llms.txt, and edit a page\'s schema — always as the WordPress user their API key is bound to, and individually switchable inside the gateway. This plugin never calls an AI service itself.', 'focusweb-ai-visibility' ); ?>
				</p>
				<p class="description" style="max-width:760px">
					<?php
					if ( FOCUAIVI_MCP::gateway_active() ) {
						$found = array();
						foreach ( FOCUAIVI_MCP::gateways() as $gateway ) {
							$found[] = trim( $gateway['name'] . ' ' . $gateway['version'] );
						}
						/* translators: 1: name and version of each MCP gateway found, e.g. "FocusWeb MCP 1.4.1". 2: number of tools. */
						echo esc_html( sprintf( __( 'MCP gateway found: %1$s. %2$d tools are offered to connected agents while this is on.', 'focusweb-ai-visibility' ), implode( ', ', $found ), count( FOCUAIVI_MCP::TOOL_NAMES ) ) );
					} else {
						esc_html_e( 'No MCP gateway found on this site. Install FocusWeb MCP (or AI Site Manager); the tools become available as soon as one is active.', 'focusweb-ai-visibility' );
					}
					?>
				</p>

				<h2><?php esc_html_e( 'llms.txt titles and languages', 'focusweb-ai-visibility' ); ?></h2>
				<?php if ( FOCUAIVI_Mode::is_monitor() ) : ?>
					<p class="description"><?php esc_html_e( 'Not applied while Monitor only mode is on.', 'focusweb-ai-visibility' ); ?></p>
				<?php endif; ?>
				<label>
					<input type="checkbox" name="focuaivi_llms_strip_site_suffix" value="1" <?php checked( $llms_cfg['strip_site_suffix'] ); ?> />
					<?php esc_html_e( 'Remove the site name from SEO titles in llms.txt (for example "About - My Site" becomes "About")', 'focusweb-ai-visibility' ); ?>
				</label>
				<?php if ( $llms_examples['languages'] ) : ?>
					<p class="description" style="max-width:760px;margin-top:12px">
						<strong><?php esc_html_e( 'Languages detected in llms.txt:', 'focusweb-ai-visibility' ); ?></strong>
						<?php
						$detected_labels = array();
						foreach ( $llms_examples['languages'] as $detected ) {
							$detected_labels[] = $detected['name'] . ' (' . $detected['code'] . ')';
						}
						echo esc_html( implode( ', ', $detected_labels ) );
						?>
					</p>
				<?php endif; ?>
				<p style="margin:12px 0 4px">
					<label for="focuaivi_llms_lang_suffixes"><strong><?php esc_html_e( 'Language by page-slug suffix (one per line, suffix=language code):', 'focusweb-ai-visibility' ); ?></strong></label><br />
					<textarea id="focuaivi_llms_lang_suffixes" name="focuaivi_llms_lang_suffixes" rows="3" dir="ltr" style="width:340px;font-family:monospace" placeholder="<?php /* translators: %s: an example setting line such as -fr=fr */ echo esc_attr( sprintf( __( 'e.g. %s', 'focusweb-ai-visibility' ), $llms_examples['suffix'] . '=' . $llms_examples['code'] ) ); ?>"><?php echo esc_textarea( self::map_to_text( $llms_cfg['suffix_map'] ) ); ?></textarea>
				</p>
				<p class="description" style="max-width:760px">
					<?php
					printf(
						/* translators: 1: example slug suffix such as -fr, 2: example language code such as fr */
						esc_html__( 'Languages are detected automatically (Polylang or WPML, a language code at the end of the slug such as %1$s, or the writing system of the page). Use this only to override that — for example %1$s=%2$s marks pages whose slug ends in %1$s as language %2$s. A language set on a page itself (AI Visibility — Language box) takes priority.', 'focusweb-ai-visibility' ),
						'<code dir="ltr">' . esc_html( $llms_examples['suffix'] ) . '</code>',
						'<code dir="ltr">' . esc_html( $llms_examples['code'] ) . '</code>'
					);
					?>
				</p>
				<p style="margin:12px 0 4px">
					<label for="focuaivi_llms_slug_pairs"><strong><?php esc_html_e( 'Translation pairs for pages whose slugs don\'t match (one per line, slug=slug):', 'focusweb-ai-visibility' ); ?></strong></label><br />
					<textarea id="focuaivi_llms_slug_pairs" name="focuaivi_llms_slug_pairs" rows="3" dir="ltr" style="width:340px;font-family:monospace" placeholder="<?php /* translators: %s: an example setting line such as about-fr=about-us */ echo esc_attr( sprintf( __( 'e.g. %s', 'focusweb-ai-visibility' ), 'about' . $llms_examples['suffix'] . '=about-us' ) ); ?>"><?php echo esc_textarea( self::map_to_text( $llms_cfg['pair_map'] ) ); ?></textarea>
				</p>
				<p class="description" style="max-width:760px">
					<?php
					printf(
						/* translators: %s: example slug such as home-fr */
						esc_html__( 'Links two pages as translations of each other in llms.txt. Use the slug "front" for the front page, e.g. %s=front. Pages whose slugs differ only by a language-code suffix are linked automatically.', 'focusweb-ai-visibility' ),
						'<code dir="ltr">home' . esc_html( $llms_examples['suffix'] ) . '</code>'
					);
					?>
				</p>

				<h2><?php esc_html_e( 'Content Signals (robots.txt)', 'focusweb-ai-visibility' ); ?></h2>
				<?php if ( FOCUAIVI_Mode::is_monitor() ) : ?>
					<p class="description"><?php esc_html_e( 'Not applied while Monitor only mode is on.', 'focusweb-ai-visibility' ); ?></p>
				<?php endif; ?>
				<label>
					<input type="checkbox" name="focuaivi_content_signal_enabled" value="1" <?php checked( $content_signals['enabled'] ); ?> />
					<?php esc_html_e( 'Add a Content-Signal directive to robots.txt declaring this site\'s AI-use preferences', 'focusweb-ai-visibility' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'A declared preference (contentsignals.org), separate from crawl access, that some crawlers already read: whether your content may be used for search indexing, cited live in AI answers, or used to train AI models. This is not an access control — it does not block any crawler by itself.', 'focusweb-ai-visibility' ); ?>
				</p>
				<p style="margin-inline-start:24px">
					<label>
						<?php esc_html_e( 'Search indexing:', 'focusweb-ai-visibility' ); ?>
						<select name="focuaivi_content_signal_search">
							<option value="yes" <?php selected( $content_signals['search'], 'yes' ); ?>><?php esc_html_e( 'Allow', 'focusweb-ai-visibility' ); ?></option>
							<option value="no" <?php selected( $content_signals['search'], 'no' ); ?>><?php esc_html_e( 'Disallow', 'focusweb-ai-visibility' ); ?></option>
						</select>
					</label>
					<br />
					<label>
						<?php esc_html_e( 'Live AI-answer use (citations, e.g. Perplexity, ChatGPT browsing):', 'focusweb-ai-visibility' ); ?>
						<select name="focuaivi_content_signal_ai_input">
							<option value="yes" <?php selected( $content_signals['ai_input'], 'yes' ); ?>><?php esc_html_e( 'Allow', 'focusweb-ai-visibility' ); ?></option>
							<option value="no" <?php selected( $content_signals['ai_input'], 'no' ); ?>><?php esc_html_e( 'Disallow', 'focusweb-ai-visibility' ); ?></option>
						</select>
					</label>
					<br />
					<label>
						<?php esc_html_e( 'AI model training:', 'focusweb-ai-visibility' ); ?>
						<select name="focuaivi_content_signal_ai_train">
							<option value="yes" <?php selected( $content_signals['ai_train'], 'yes' ); ?>><?php esc_html_e( 'Allow', 'focusweb-ai-visibility' ); ?></option>
							<option value="no" <?php selected( $content_signals['ai_train'], 'no' ); ?>><?php esc_html_e( 'Disallow', 'focusweb-ai-visibility' ); ?></option>
						</select>
					</label>
				</p>
				<p class="description" style="margin-inline-start:24px">
					<?php
					printf(
						/* translators: %s: the generated Content-Signal robots.txt line, e.g. "Content-Signal: search=yes, ai-input=yes, ai-train=no" */
						esc_html__( 'Current line added to robots.txt: %s', 'focusweb-ai-visibility' ),
						'<code dir="ltr">' . esc_html( FOCUAIVI_Content_Signals::directive_line( $content_signals ) ) . '</code>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above with esc_html.
					);
					?>
				</p>
				<?php
				$robots_preview = FOCUAIVI_Admin_Status::fetch_current_robots_txt();
				?>
				<p style="margin-inline-start:24px">
					<strong><?php esc_html_e( 'Current live robots.txt:', 'focusweb-ai-visibility' ); ?></strong>
					<?php if ( ! $robots_preview['ok'] && '' === $robots_preview['body'] ) : ?>
						<span style="color:#b32d2e"><?php echo esc_html( $robots_preview['message'] ); ?></span>
					<?php else : ?>
						<pre dir="ltr" style="max-width:760px;max-height:260px;overflow:auto;background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:10px 14px;font-size:12px"><?php echo esc_html( $robots_preview['body'] ); ?></pre>
						<?php if ( ! $robots_preview['ok'] ) : ?>
							<span style="color:#b45309"><?php echo esc_html( $robots_preview['message'] ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
				</p>
				<p class="description" style="margin-inline-start:24px">
					<?php esc_html_e( 'Fetched live from your site (cached 5 minutes) — this is exactly what a crawler sees, so you can confirm the Content-Signal line above actually appears. If a physical robots.txt file exists on your server, it overrides WordPress entirely and the line above will not appear here.', 'focusweb-ai-visibility' ); ?>
				</p>

				<h2><?php esc_html_e( 'Google Analytics integration', 'focusweb-ai-visibility' ); ?></h2>
				<label>
					<input type="checkbox" name="focuaivi_ga_enabled" value="1" <?php checked( $ga['enabled'] ); ?> />
					<?php esc_html_e( 'Send an ai_referral event to Google Analytics when a visitor arrives from an AI chat (default: off)', 'focusweb-ai-visibility' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Events are tagged with source (chatgpt / gemini / perplexity / claude...), medium (ai_chat or the UTM medium) and campaign. Detection uses the referrer and utm_source, and runs in the browser so it works behind page caches.', 'focusweb-ai-visibility' ); ?>
				</p>
				<p style="margin-inline-start:24px">
					<label>
						<input type="radio" name="focuaivi_ga_mode" value="auto" <?php checked( $ga['mode'], 'auto' ); ?> />
						<?php esc_html_e( 'Use the Google Analytics tag already installed on this site (its own datastream)', 'focusweb-ai-visibility' ); ?>
					</label><br />
					<label>
						<input type="radio" name="focuaivi_ga_mode" value="manual" <?php checked( $ga['mode'], 'manual' ); ?> />
						<?php esc_html_e( 'Insert the tag manually — load gtag.js with this Measurement ID:', 'focusweb-ai-visibility' ); ?>
					</label>
					<input type="text" name="focuaivi_ga_id" value="<?php echo esc_attr( $ga['id'] ); ?>" placeholder="G-XXXXXXXXXX" dir="ltr" style="width:160px" />
				</p>
				<p style="margin-inline-start:24px">
					<label>
						<?php esc_html_e( 'Measurement Protocol API Secret (for server-side events):', 'focusweb-ai-visibility' ); ?>
						<input type="text" name="focuaivi_ga_secret" value="<?php echo esc_attr( $ga['secret'] ); ?>" dir="ltr" style="width:260px" autocomplete="off" />
					</label>
				</p>
				<p class="description" style="margin-inline-start:24px">
					<?php esc_html_e( 'Create one in GA4: Admin → Data streams → select your stream → Measurement Protocol API secrets → Create. Required (together with the Measurement ID) for the server-side sample event below.', 'focusweb-ai-visibility' ); ?>
				</p>

				<p><button type="submit" name="focuaivi_settings_save" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'focusweb-ai-visibility' ); ?></button></p>
			</form>

			<h2><?php esc_html_e( 'Test the integration', 'focusweb-ai-visibility' ); ?></h2>
			<?php
			$sample_notice = get_transient( 'focuaivi_sample_notice_' . get_current_user_id() );
			if ( $sample_notice ) {
				delete_transient( 'focuaivi_sample_notice_' . get_current_user_id() );
				// isset($sample_notice['params']) distinguishes new code+params entries from
				// pre-existing entries stored before this fix (which carry a frozen 'message').
				$notice_text = isset( $sample_notice['params'] ) ? self::ga_sample_message( $sample_notice['code'], $sample_notice['params'] ) : $sample_notice['message'];
				echo '<div class="notice notice-' . esc_attr( $sample_notice['type'] ) . ' is-dismissible"><p>' . esc_html( $notice_text ) . '</p></div>';
			}

			$sample_last = get_option( 'focuaivi_sample_last' );
			if ( is_array( $sample_last ) && ! empty( $sample_last['time'] ) ) :
				$sample_color = 'success' === $sample_last['type'] ? '#1a7f37' : '#b32d2e';
				$sample_text  = isset( $sample_last['params'] ) ? self::ga_sample_message( $sample_last['code'], $sample_last['params'] ) : $sample_last['message'];
				?>
				<div style="max-width:900px;margin:8px 0;padding:10px 14px;border:1px solid #dcdcde;border-radius:4px;background:#fff">
					<p style="margin:0 0 4px">
						<strong><?php esc_html_e( 'Last sample event', 'focusweb-ai-visibility' ); ?>:</strong>
						<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $sample_last['time'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ); ?>
						<span style="color:<?php echo esc_attr( $sample_color ); ?>;font-weight:600;margin-inline-start:8px"><?php echo esc_html( strtoupper( $sample_last['type'] ) ); ?></span>
					</p>
					<p style="margin:0;color:#50575e"><?php echo esc_html( $sample_text ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			$known_sources = array_unique( array_values( FOCUAIVI_GA::referrers() ) );
			?>
			<form method="post" style="margin:8px 0;max-width:760px">
				<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
				<p style="margin:0 0 8px">
					<label>
						<input type="checkbox" name="focuaivi_sample_full_visit" value="1" checked="checked" />
						<?php esc_html_e( 'Simulate a full visit (session_start + page_view), not just the event — recommended, so it appears under Traffic Acquisition, not only under Events', 'focusweb-ai-visibility' ); ?>
					</label>
				</p>
				<p style="margin:0 0 8px">
					<label>
						<?php esc_html_e( 'AI source to simulate:', 'focusweb-ai-visibility' ); ?>
						<select name="focuaivi_sample_source">
							<?php foreach ( $known_sources as $known_source ) : ?>
								<option value="<?php echo esc_attr( $known_source ); ?>" <?php selected( $known_source, 'chatgpt' ); ?>><?php echo esc_html( $known_source ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</p>
				<p style="margin:0 0 8px">
					<label>
						<?php esc_html_e( 'Page URL to simulate:', 'focusweb-ai-visibility' ); ?>
						<input type="text" name="focuaivi_sample_url" value="<?php echo esc_attr( home_url( '/' ) ); ?>" dir="ltr" style="width:340px" />
					</label>
				</p>
				<p style="margin:0 0 8px">
					<label>
						<?php esc_html_e( 'Page title to simulate:', 'focusweb-ai-visibility' ); ?>
						<input type="text" name="focuaivi_sample_title" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" style="width:340px" />
					</label>
				</p>
				<button type="submit" name="focuaivi_sample_event" value="1" class="button">
					<?php esc_html_e( 'Fire sample event (server-side)', 'focusweb-ai-visibility' ); ?>
				</button>
			</form>
			<p class="description" style="max-width:760px">
				<?php esc_html_e( 'Sends an ai_referral event (medium=ai_chat, campaign=focuaivi_sample_test), and — when the box above is checked — session_start and page_view alongside it sharing the same client/session ID, straight from your server to the GA4 datastream via the Measurement Protocol. No browser involved; requires the Measurement ID and API Secret above. Watch it appear in Google Analytics under Reports → Realtime within about 30 seconds; it is also mirrored to the referral events log on the Dashboard.', 'focusweb-ai-visibility' ); ?>
			</p>
			<p class="description" style="max-width:760px">
				<?php
				printf(
					/* translators: %s: link to the Dashboard page */
					esc_html__( 'The full referral events log, chart and reset control moved to the %s.', 'focusweb-ai-visibility' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=focusweb-ai-visibility' ) ) . '">' . esc_html__( 'Dashboard', 'focusweb-ai-visibility' ) . '</a>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above with esc_url/esc_html.
				);
				?>
			</p>

			<h2><?php esc_html_e( 'Diagnostics', 'focusweb-ai-visibility' ); ?></h2>
			<?php
			$last = get_option( 'focuaivi_selftest_last' );
			if ( is_array( $last ) && ! empty( $last['time'] ) ) :
				$badge_color = 'success' === $last['type'] ? '#1a7f37' : ( 'error' === $last['type'] ? '#b32d2e' : '#b45309' );
				?>
				<div style="max-width:900px;margin:8px 0;padding:10px 14px;border:1px solid #dcdcde;border-radius:4px;background:#fff">
					<p style="margin:0 0 4px">
						<strong><?php esc_html_e( 'Last test conducted', 'focusweb-ai-visibility' ); ?>:</strong>
						<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ); ?>
						<span style="color:<?php echo esc_attr( $badge_color ); ?>;font-weight:600;margin-inline-start:8px"><?php echo esc_html( strtoupper( $last['type'] ) ); ?></span>
					</p>
					<?php $last_text = isset( $last['params'] ) ? self::selftest_message( $last['code'], $last['params'] ) : $last['message']; ?>
					<p style="margin:0;color:#50575e"><?php echo esc_html( $last_text ); ?></p>
					<?php if ( ! empty( $last['code'] ) && 'ok' !== $last['code'] ) : ?>
						<p style="margin:6px 0 0;font-family:monospace;font-size:12px;color:#50575e">
							<?php esc_html_e( 'Error code:', 'focusweb-ai-visibility' ); ?> <strong dir="ltr"><?php echo esc_html( $last['code'] ); ?></strong>
							<?php if ( ! empty( $last['detail'] ) ) : ?>
								&nbsp;·&nbsp;<?php esc_html_e( 'Detail:', 'focusweb-ai-visibility' ); ?> <span dir="ltr"><?php echo esc_html( $last['detail'] ); ?></span>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<p><?php esc_html_e( 'No self-test has been run yet.', 'focusweb-ai-visibility' ); ?></p>
			<?php endif; ?>

			<form method="post" style="margin:8px 0 16px">
				<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
				<button type="submit" name="focuaivi_selftest" value="1" class="button">
					<?php esc_html_e( 'Test llms.txt access', 'focusweb-ai-visibility' ); ?>
				</button>
				<span class="description" style="margin-inline-start:8px">
					<?php esc_html_e( 'Tests llms.txt access for AI bots.', 'focusweb-ai-visibility' ); ?>
				</span>
			</form>

			<?php
			$log = get_option( 'focuaivi_selftest_log', array() );
			if ( ! empty( $log ) ) :
				?>
				<h3><?php esc_html_e( 'Self-test log', 'focusweb-ai-visibility' ); ?></h3>
				<table class="widefat striped" style="max-width:900px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'When', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Result', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Error code', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Detail', 'focusweb-ai-visibility' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<?php $row_color = 'success' === $entry['type'] ? '#1a7f37' : ( 'error' === $entry['type'] ? '#b32d2e' : '#b45309' ); ?>
							<tr>
								<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ); ?></td>
								<td><span style="color:<?php echo esc_attr( $row_color ); ?>;font-weight:600"><?php echo esc_html( strtoupper( $entry['type'] ) ); ?></span></td>
								<td dir="ltr"><?php echo esc_html( isset( $entry['code'] ) && 'ok' !== $entry['code'] ? $entry['code'] : '' ); ?></td>
								<td dir="ltr" style="max-width:340px;overflow-wrap:anywhere"><?php echo esc_html( isset( $entry['detail'] ) ? $entry['detail'] : '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Page 4: Bot Log                                                     */
	/* ------------------------------------------------------------------ */

	public static function render_raw_log() {
		$settings        = get_option( FOCUAIVI_Schema::OPTION, array() );
		$raw_log_enabled = isset( $settings['raw_log_enabled'] ) ? (bool) $settings['raw_log_enabled'] : true;
		$retention_days  = FOCUAIVI_Raw_Log::retention_days();
		$trust_xff       = ! empty( $settings['raw_log_trust_xff'] );

		$total   = FOCUAIVI_Raw_Log::count_rows();
		$by_bot  = FOCUAIVI_Raw_Log::summary_by_bot( $retention_days, 15 );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Visibility — Bot Log', 'focusweb-ai-visibility' ); ?><?php echo wp_kses_post( FOCUAIVI_Mode::badge() ); ?></h1>

			<p style="max-width:760px">
				<?php esc_html_e( 'A raw access-log feed of known crawlers and bots — search engines, SEO tools, social link-preview bots, and every AI bot tracked elsewhere in this plugin — for exporting to external log-analysis tools. It deliberately never logs ordinary human visitors: only automated crawler traffic is captured here.', 'focusweb-ai-visibility' ); ?>
			</p>

			<form method="post">
				<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
				<h2><?php esc_html_e( 'Capture settings', 'focusweb-ai-visibility' ); ?></h2>
				<label>
					<input type="checkbox" name="focuaivi_raw_log_enabled" value="1" <?php checked( $raw_log_enabled ); ?> />
					<?php esc_html_e( 'Enable bot log capture', 'focusweb-ai-visibility' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Bot-only, not human traffic — a much smaller privacy footprint than a full access log, so this defaults to on.', 'focusweb-ai-visibility' ); ?>
				</p>
				<p>
					<label>
						<?php esc_html_e( 'Keep history for', 'focusweb-ai-visibility' ); ?>
						<input type="number" name="focuaivi_raw_log_retention_days" value="<?php echo esc_attr( $retention_days ); ?>" min="1" max="365" style="width:70px" />
						<?php esc_html_e( 'days', 'focusweb-ai-visibility' ); ?>
					</label>
				</p>
				<label>
					<input type="checkbox" name="focuaivi_raw_log_trust_xff" value="1" <?php checked( $trust_xff ); ?> />
					<?php esc_html_e( 'Trust the X-Forwarded-For header for the visitor IP', 'focusweb-ai-visibility' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Only enable this if the site sits behind a trusted reverse proxy or CDN (e.g. Cloudflare) — otherwise this header is trivially spoofable and the logged IP would be unreliable.', 'focusweb-ai-visibility' ); ?>
				</p>
				<p><button type="submit" name="focuaivi_settings_save" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'focusweb-ai-visibility' ); ?></button></p>
			</form>

			<h2><?php esc_html_e( 'Export', 'focusweb-ai-visibility' ); ?></h2>
			<p style="max-width:760px">
				<?php esc_html_e( 'Downloads a plain-text .log file in Combined Log Format (the same format a real Apache/Nginx access log uses), so existing log-parsing tools can read it without changes.', 'focusweb-ai-visibility' ); ?>
			</p>
			<p>
				<?php foreach ( array( 7, 30, 90, 0 ) as $range ) : ?>
					<?php
					$label = 0 === $range
						? __( 'All retained history', 'focusweb-ai-visibility' )
						/* translators: %d: number of days */
						: sprintf( _n( 'Last %d day', 'Last %d days', $range, 'focusweb-ai-visibility' ), $range );
					$url   = wp_nonce_url(
						add_query_arg(
							array(
								'focuaivi_export_raw_log' => 1,
								'days'                     => $range,
							),
							admin_url( 'admin.php?page=focusweb-ai-visibility-rawlog' )
						),
						'focuaivi_export_raw_log'
					);
					?>
					<a class="button" href="<?php echo esc_url( $url ); ?>" style="margin-inline-end:6px"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</p>

			<h2><?php esc_html_e( 'Most active crawlers', 'focusweb-ai-visibility' ); ?></h2>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: total rows retained, 2: number of days, 3: on-disk table size (e.g. "1.4 MB") */
						__( '%1$d rows retained, last %2$d days — %3$s on disk.', 'focusweb-ai-visibility' ),
						$total,
						$retention_days,
						FOCUAIVI_Raw_Log::format_bytes( FOCUAIVI_Raw_Log::table_size_bytes() )
					)
				);
				?>
			</p>
			<?php if ( empty( $by_bot ) ) : ?>
				<p><?php esc_html_e( 'No bot activity recorded yet.', 'focusweb-ai-visibility' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:600px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Bot', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Hits', 'focusweb-ai-visibility' ); ?></th>
							<th><?php esc_html_e( 'Bytes transferred', 'focusweb-ai-visibility' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $by_bot as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['bot'] ); ?></td>
								<td><?php echo esc_html( $row['hits'] ); ?></td>
								<td><?php echo esc_html( FOCUAIVI_Raw_Log::format_bytes( $row['bytes'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php if ( $total > 0 ) : ?>
				<form method="post" style="margin-top:16px" onsubmit="return confirm('<?php echo esc_js( __( 'Permanently delete the entire bot log? This cannot be undone.', 'focusweb-ai-visibility' ) ); ?>');">
					<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
					<button type="submit" name="focuaivi_clear_raw_log" value="1" class="button" style="color:#b32d2e">
						<?php esc_html_e( 'Clear log now', 'focusweb-ai-visibility' ); ?>
					</button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Page 5: Insights Export                                             */
	/* ------------------------------------------------------------------ */

	public static function render_insights() {
		$presets = self::insights_presets();
		$labels  = array(
			'top10'    => __( 'Top 10 pages by AI bot activity', 'focusweb-ai-visibility' ),
			'top25'    => __( 'Top 25 pages by AI bot activity', 'focusweb-ai-visibility' ),
			'top50'    => __( 'Top 50 pages by AI bot activity', 'focusweb-ai-visibility' ),
			'recent30' => __( 'Pages modified in the last 30 days', 'focusweb-ai-visibility' ),
			'recent90' => __( 'Pages modified in the last 90 days', 'focusweb-ai-visibility' ),
			'all'      => __( 'All published content', 'focusweb-ai-visibility' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Visibility — Insights Export', 'focusweb-ai-visibility' ); ?><?php echo wp_kses_post( FOCUAIVI_Mode::badge() ); ?></h1>

			<p style="max-width:760px">
				<?php esc_html_e( 'Want more tailored recommendations for your site? Put your own AI agent to work: export your data below in a ready-made format, feed it to your AI agent along with the built-in prompt, and you\'ll get focused, actionable recommendations built specifically for your content, schema, and AI search visibility.', 'focusweb-ai-visibility' ); ?>
			</p>
			<p style="max-width:760px;color:#787c82">
				<?php esc_html_e( 'Produces two separate files: a data log (the raw evidence — real questions asked, schema status, and a full per-visit AI bot fetch history) and an instructions file (the analysis prompt). Hand both to ChatGPT, Claude, Gemini, or any AI agent you use. This plugin never sends your data to any AI service itself.', 'focusweb-ai-visibility' ); ?>
			</p>

			<div style="display:flex;flex-wrap:wrap;gap:16px;max-width:760px;margin:20px 0 28px">
				<div style="flex:1;min-width:180px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px;text-align:center">
					<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#2271b1" stroke-width="1.6"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h8M8 9h2"/></svg>
					<p style="margin:10px 0 4px;font-weight:600"><?php esc_html_e( 'Your site data', 'focusweb-ai-visibility' ); ?></p>
					<p style="margin:0;font-size:12px;color:#787c82"><?php esc_html_e( 'Pages, schema, questions asked, AI bot visits', 'focusweb-ai-visibility' ); ?></p>
				</div>
				<div style="flex:1;min-width:180px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px;text-align:center">
					<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#2271b1" stroke-width="1.6"><path d="M12 19V5"/><path d="M6 11l6-6 6 6"/><path d="M4 21h16"/></svg>
					<p style="margin:10px 0 4px;font-weight:600"><?php esc_html_e( 'Export & feed to your AI agent', 'focusweb-ai-visibility' ); ?></p>
					<p style="margin:0;font-size:12px;color:#787c82"><?php esc_html_e( 'ChatGPT, Claude, Gemini — any agent you use', 'focusweb-ai-visibility' ); ?></p>
				</div>
				<div style="flex:1;min-width:180px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px;text-align:center">
					<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#2271b1" stroke-width="1.6"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7c.6.5 1 1.3 1 2.3h6c0-1 .4-1.8 1-2.3A7 7 0 0 0 12 2z"/></svg>
					<p style="margin:10px 0 4px;font-weight:600"><?php esc_html_e( 'Get insights & recommendations', 'focusweb-ai-visibility' ); ?></p>
					<p style="margin:0;font-size:12px;color:#787c82"><?php esc_html_e( 'Focused, actionable, specific to your content', 'focusweb-ai-visibility' ); ?></p>
				</div>
			</div>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="focusweb-ai-visibility-insights" />
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'focuaivi_export_insights' ) ); ?>" />

				<h2><?php esc_html_e( 'Choose what to include', 'focusweb-ai-visibility' ); ?></h2>
				<?php foreach ( $presets as $key => $scope_param ) : ?>
					<p style="margin:6px 0">
						<label>
							<input type="radio" name="preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( 'top25', $key ); ?> />
							<?php echo esc_html( $labels[ $key ] ); ?>
						</label>
					</p>
				<?php endforeach; ?>

				<h2><?php esc_html_e( 'Data sections', 'focusweb-ai-visibility' ); ?></h2>
				<p style="margin:6px 0">
					<label>
						<input type="checkbox" name="focuaivi_section_questions" value="1" checked="checked" />
						<?php esc_html_e( 'Real questions asked by AI agents', 'focusweb-ai-visibility' ); ?>
					</label>
				</p>
				<p style="margin:6px 0">
					<label>
						<input type="checkbox" name="focuaivi_section_schema" value="1" checked="checked" />
						<?php esc_html_e( 'Per-page schema status', 'focusweb-ai-visibility' ); ?>
					</label>
				</p>
				<p style="margin:6px 0">
					<label>
						<input type="checkbox" name="focuaivi_section_visits" value="1" checked="checked" />
						<?php esc_html_e( 'Full AI bot visit history (every individual fetch, with timestamps)', 'focusweb-ai-visibility' ); ?>
					</label>
				</p>

				<p style="margin-top:16px">
					<button type="submit" name="focuaivi_export_insights_data" value="1" class="button button-primary">
						<?php esc_html_e( 'Download data log (.md)', 'focusweb-ai-visibility' ); ?>
					</button>
					<button type="submit" name="focuaivi_export_insights_prompt" value="1" class="button" style="margin-inline-start:6px">
						<?php esc_html_e( 'Download AI instructions (.md)', 'focusweb-ai-visibility' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}
}
