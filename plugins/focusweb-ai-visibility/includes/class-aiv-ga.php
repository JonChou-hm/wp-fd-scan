<?php
/**
 * Optional Google Analytics (GA4) integration — OFF by default.
 *
 * Fires an 'ai_referral' event when a human visitor arrives from an AI chat
 * (referrer or UTM), tagged with source / medium / campaign.
 *
 * Detection runs client-side in JS so it keeps working behind page caches
 * (NitroPack, Cloudflare) where server-side referrer checks break.
 *
 * Modes:
 * - auto:   use the gtag() already installed on the site (its own datastream).
 * - manual: the site has no GA tag — inject gtag.js with a Measurement ID.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_GA {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'inject' ) );
	}

	/**
	 * GA settings with defaults (disabled).
	 *
	 * @return array{enabled:bool,mode:string,id:string}
	 */
	public static function settings() {
		$s = get_option( FOCUAIVI_Schema::OPTION, array() );
		return array(
			'enabled' => ! empty( $s['ga_enabled'] ),
			'mode'    => ( isset( $s['ga_mode'] ) && 'manual' === $s['ga_mode'] ) ? 'manual' : 'auto',
			'id'      => isset( $s['ga_measurement_id'] ) ? (string) $s['ga_measurement_id'] : '',
			'secret'  => isset( $s['ga_api_secret'] ) ? (string) $s['ga_api_secret'] : '',
		);
	}

	/**
	 * Send an event server-side via the GA4 Measurement Protocol,
	 * straight to the datastream (no browser involved).
	 *
	 * @param string $name   Event name.
	 * @param array  $params Event params.
	 * @return true|WP_Error True when GA accepted the hit.
	 */
	public static function send_measurement_protocol_event( $name, $params = array() ) {
		return self::send_measurement_protocol_events( array( array( 'name' => $name, 'params' => $params ) ) );
	}

	/**
	 * Send multiple events server-side in a single GA4 Measurement Protocol
	 * hit, sharing one client_id/session_id — this is what lets GA4 treat
	 * them as one session (e.g. session_start + page_view + a custom event)
	 * instead of an isolated custom event with no session context.
	 *
	 * @param array $events List of ['name' => string, 'params' => array].
	 * @return true|WP_Error True when GA accepted the hit.
	 */
	public static function send_measurement_protocol_events( array $events ) {
		$s = self::settings();

		if ( ! preg_match( '/^G-[A-Z0-9]{4,}$/i', $s['id'] ) || '' === $s['secret'] ) {
			return new WP_Error( 'focuaivi_mp_config', __( 'Measurement ID and API Secret are required for server-side events.', 'focusweb-ai-visibility' ) );
		}

		$endpoint = add_query_arg(
			array(
				'measurement_id' => strtoupper( $s['id'] ),
				'api_secret'     => $s['secret'],
			),
			'https://www.google-analytics.com/mp/collect'
		);

		$session_id = (string) time();

		$body = array(
			'client_id' => wp_rand( 100000000, 999999999 ) . '.' . time(),
			'events'    => array_map(
				function ( $event ) use ( $session_id ) {
					return array(
						'name'   => $event['name'],
						'params' => array_merge(
							array(
								'engagement_time_msec' => 100,
								'session_id'           => $session_id,
							),
							$event['params']
						),
					);
				},
				$events
			),
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			/* translators: %d: HTTP status code */
			return new WP_Error( 'focuaivi_mp_http', sprintf( __( 'Google Analytics returned HTTP %d.', 'focusweb-ai-visibility' ), $code ) );
		}

		return true;
	}

	/**
	 * AI chat referrer hostnames => source labels.
	 *
	 * @return array<string,string>
	 */
	public static function referrers() {
		return apply_filters(
			'focuaivi_ai_referrers',
			array(
				'chatgpt.com'           => 'chatgpt',
				'chat.openai.com'       => 'chatgpt',
				'gemini.google.com'     => 'gemini',
				'perplexity.ai'         => 'perplexity',
				'claude.ai'             => 'claude',
				'copilot.microsoft.com' => 'copilot',
				'you.com'               => 'you',
				'poe.com'               => 'poe',
			)
		);
	}

	public static function inject() {
		$s = self::settings();
		if ( ! $s['enabled'] ) {
			return;
		}

		$manual_gtag = ( 'manual' === $s['mode'] && preg_match( '/^G-[A-Z0-9]{4,}$/i', $s['id'] ) );

		wp_register_script(
			'focuaivi-ai-referral',
			plugins_url( 'assets/js/ai-referral.js', FOCUAIVI_PLUGIN_FILE ),
			array(),
			FOCUAIVI_VERSION,
			true
		);

		wp_localize_script(
			'focuaivi-ai-referral',
			'FOCUAIVI_GA_DATA',
			array(
				'referrers'     => self::referrers(),
				'restUrl'       => esc_url_raw( rest_url( 'focusweb-ai-visibility/v1/referral' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'manualGtag'    => $manual_gtag,
				'measurementId' => $manual_gtag ? strtoupper( $s['id'] ) : '',
			)
		);

		wp_enqueue_script( 'focuaivi-ai-referral' );
	}
}
