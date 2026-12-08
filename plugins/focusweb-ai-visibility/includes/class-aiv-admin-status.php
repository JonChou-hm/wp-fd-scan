<?php
/**
 * Admin: live status checks shown on the Settings & Status page and used by the Dashboard score.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Admin_Status {

	/**
	 * Status of a check that Monitor only mode switches off: neither valid nor
	 * invalid, so it never counts as a problem.
	 *
	 * @return array{ok:null,paused:true,code:string,message:string}
	 */
	private static function paused() {
		return array(
			'ok'      => null,
			'paused'  => true,
			'code'    => 'paused',
			'message' => __( 'Paused: Monitor only mode is on.', 'focusweb-ai-visibility' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Status checks (Settings & Status page)                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Live check of /llms.txt: reachable, HTTP 200, non-empty, starts with a
	 * Markdown heading per the llms.txt convention. Cached briefly so opening
	 * the Settings page repeatedly doesn't re-fetch on every load.
	 */
	public static function check_llms_txt_status() {
		if ( FOCUAIVI_Mode::is_monitor() ) {
			return self::paused();
		}

		$cached = get_transient( 'focuaivi_llms_status' );
		if ( false !== $cached ) {
			return $cached;
		}

		$url      = home_url( '/llms.txt?focuaivi_check=' . wp_rand( 1000, 999999 ) );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 10,
				'sslverify'  => false,
				'user-agent' => 'FOCUAIVI-StatusCheck/' . FOCUAIVI_VERSION,
			)
		);

		if ( is_wp_error( $response ) ) {
			$status = array(
				'ok'   => false,
				'code' => 'llms_unreachable',
				/* translators: %s: HTTP error message */
				'message' => sprintf( __( 'Could not reach llms.txt: %s', 'focusweb-ai-visibility' ), $response->get_error_message() ),
			);
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );

			if ( 200 !== $code ) {
				$status = array(
					'ok'   => false,
					'code' => 'llms_http_' . $code,
					/* translators: %d: HTTP status code */
					'message' => sprintf( __( 'llms.txt returned HTTP %d instead of 200.', 'focusweb-ai-visibility' ), $code ),
				);
			} elseif ( '' === trim( $body ) ) {
				$status = array(
					'ok'      => false,
					'code'    => 'llms_empty',
					'message' => __( 'llms.txt responded but the body was empty.', 'focusweb-ai-visibility' ),
				);
			} elseif ( '#' !== substr( ltrim( $body ), 0, 1 ) ) {
				$status = array(
					'ok'      => false,
					'code'    => 'llms_malformed',
					'message' => __( 'llms.txt is reachable but does not start with a Markdown heading ("# ..."), which the llms.txt convention expects.', 'focusweb-ai-visibility' ),
				);
			} else {
				$status = array(
					'ok'      => true,
					'code'    => '',
					'message' => __( 'llms.txt is reachable and well-formed.', 'focusweb-ai-visibility' ),
				);
			}
		}

		set_transient( 'focuaivi_llms_status', $status, 5 * MINUTE_IN_SECONDS );
		return $status;
	}

	/**
	 * Fetch the site's actual live robots.txt (real HTTP request, cache-busted,
	 * same pattern as check_llms_txt_status()) so the Settings page can show
	 * exactly what a crawler sees — including cases where a physical
	 * robots.txt file on disk overrides WordPress's virtual one entirely,
	 * which would otherwise silently make the Content Signals setting above
	 * a no-op.
	 *
	 * @return array{ok:bool,body:string,message:string}
	 */
	public static function fetch_current_robots_txt() {
		$cached = get_transient( 'focuaivi_robots_txt_preview' );
		if ( false !== $cached ) {
			return $cached;
		}

		$url      = home_url( '/robots.txt?focuaivi_check=' . wp_rand( 1000, 999999 ) );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 10,
				'sslverify'  => false,
				'user-agent' => 'FOCUAIVI-StatusCheck/' . FOCUAIVI_VERSION,
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = array(
				'ok'      => false,
				'body'    => '',
				/* translators: %s: HTTP error message */
				'message' => sprintf( __( 'Could not reach robots.txt: %s', 'focusweb-ai-visibility' ), $response->get_error_message() ),
			);
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );

			if ( 200 !== $code ) {
				$result = array(
					'ok'      => false,
					'body'    => $body,
					/* translators: %d: HTTP status code */
					'message' => sprintf( __( 'robots.txt returned HTTP %d instead of 200.', 'focusweb-ai-visibility' ), $code ),
				);
			} else {
				$result = array(
					'ok'      => true,
					'body'    => $body,
					'message' => '',
				);
			}
		}

		set_transient( 'focuaivi_robots_txt_preview', $result, 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Analytics status: null = not enabled (neutral), true/false = configured/broken.
	 */
	public static function check_analytics_status() {
		$ga = FOCUAIVI_GA::settings();

		if ( empty( $ga['enabled'] ) ) {
			return array( 'ok' => null, 'message' => __( 'Not enabled.', 'focusweb-ai-visibility' ) );
		}

		if ( 'manual' === $ga['mode'] && '' === $ga['id'] ) {
			return array( 'ok' => false, 'message' => __( 'Manual mode selected but no Measurement ID is set.', 'focusweb-ai-visibility' ) );
		}

		$last = get_option( 'focuaivi_selftest_last' );
		if ( is_array( $last ) && 'error' === $last['type'] ) {
			return array( 'ok' => false, 'message' => __( 'Last self-test reported a database error — analytics logging may not be working.', 'focusweb-ai-visibility' ) );
		}

		return array( 'ok' => true, 'message' => __( 'Enabled and configured.', 'focusweb-ai-visibility' ) );
	}

	/**
	 * Schema enforcement status: invalid if any recent page/post has a
	 * custom override that fails to parse as JSON (same check used per-row
	 * on the Schema Browser page).
	 */
	public static function check_schema_status() {
		if ( FOCUAIVI_Mode::is_monitor() ) {
			return self::paused();
		}

		$items = get_posts(
			array(
				'post_type'   => apply_filters( 'focuaivi_schema_editor_post_types', array( 'post', 'page' ) ),
				'numberposts' => 50,
				'post_status' => 'publish',
			)
		);

		$invalid_count = 0;
		foreach ( $items as $item ) {
			$custom   = FOCUAIVI_Schema::custom_json_for( $item->ID );
			$raw_mode = get_post_meta( $item->ID, FOCUAIVI_Schema::META_MODE, true );
			$raw_json = (string) get_post_meta( $item->ID, FOCUAIVI_Schema::META_JSON, true );
			if ( 'custom' === $raw_mode && '' === $custom && '' !== trim( $raw_json ) ) {
				++$invalid_count;
			}
		}

		if ( $invalid_count > 0 ) {
			return array(
				'ok'      => false,
				/* translators: %d: number of pages with invalid custom schema */
				'message' => sprintf( _n( '%d page has invalid custom JSON-LD that is being ignored.', '%d pages have invalid custom JSON-LD that is being ignored.', $invalid_count, 'focusweb-ai-visibility' ), $invalid_count ),
			);
		}

		return array( 'ok' => true, 'message' => __( 'Schema output is active with no invalid overrides detected.', 'focusweb-ai-visibility' ) );
	}

}
