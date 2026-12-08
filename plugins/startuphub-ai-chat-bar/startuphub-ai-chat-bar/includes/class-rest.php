<?php
/**
 * The bar's two requests.
 *
 * GET  askdock/v1/search?q=      Search this site's own published content. Local,
 *                                no outside request, works without a key.
 * POST askdock/v1/ask            A written answer about the page. The page text and
 *                                the question go to the answering service with the
 *                                site's key, which never reaches the browser.
 *
 * @package StartupHub_AI_Chat_Bar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes.
 */
class Askdock_Rest {

	const NS = 'askdock/v1';
	/** Page text sent with a question, in characters. */
	const MAX_TEXT = 12000;
	const MAX_QUESTION = 400;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register both routes. They are public on purpose: every visitor can use
	 * the bar. Asking is bounded per visitor in ask().
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ask',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ask' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Up to five published posts and pages matching the words.
	 *
	 * @param string $q Search words.
	 * @return array
	 */
	public static function find( $q ) {
		$q = trim( (string) $q );
		if ( '' === $q ) {
			return array();
		}
		// Posts, pages, and WooCommerce products when the shop is on this site.
		$types = array( 'post', 'page' );
		if ( post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}
		$query = new WP_Query(
			array(
				's'                   => $q,
				'post_type'           => $types,
				'post_status'         => 'publish',
				'posts_per_page'      => 6,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'has_password'        => false,
			)
		);
		$out = array();
		foreach ( $query->posts as $post ) {
			$excerpt = wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 28, '...' );
			if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $post->ID );
				if ( $product ) {
					$price   = html_entity_decode( wp_strip_all_tags( wc_price( (float) $product->get_price() ) ), ENT_QUOTES, 'UTF-8' );
					$excerpt = trim( $price . ' · ' . $excerpt, ' ·' );
				}
			}
			$out[] = array(
				'title'   => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
				'url'     => get_permalink( $post ),
				'excerpt' => $excerpt,
				'kind'    => $post->post_type,
			);
		}
		return $out;
	}

	/**
	 * Site search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function search( $request ) {
		return rest_ensure_response( array( 'results' => self::find( $request->get_param( 'q' ) ) ) );
	}

	/**
	 * How many answers this visitor has asked for in the current hour.
	 *
	 * @return array { key, count }
	 */
	private static function visitor_bucket() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'askdock_rl_' . md5( $ip . '|' . gmdate( 'YmdH' ) . '|' . wp_salt( 'nonce' ) );
		return array(
			'key'   => $key,
			'count' => (int) get_transient( $key ),
		);
	}

	/**
	 * A written answer about the page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ask( $request ) {
		$s = Askdock_Settings::all();
		if ( empty( $s['enabled'] ) ) {
			return new WP_Error( 'askdock_off', __( 'The bar is switched off.', 'startuphub-ai-chat-bar' ), array( 'status' => 403 ) );
		}

		$body     = $request->get_json_params();
		$body     = is_array( $body ) ? $body : array();
		$question = isset( $body['question'] ) ? trim( sanitize_text_field( (string) $body['question'] ) ) : '';
		if ( '' === $question ) {
			return new WP_Error( 'askdock_empty', __( 'Type a question first.', 'startuphub-ai-chat-bar' ), array( 'status' => 400 ) );
		}
		$question = function_exists( 'mb_substr' ) ? mb_substr( $question, 0, self::MAX_QUESTION ) : substr( $question, 0, self::MAX_QUESTION );
		$results  = self::find( $question );
		Askdock_Settings::count( 'asked' );

		// No key: the bar is a site search. Say so plainly and hand back the matches.
		if ( '' === (string) $s['api_key'] ) {
			if ( ! empty( $results ) ) {
				Askdock_Settings::count( 'searched' );
			}
			return rest_ensure_response(
				array(
					'answer'  => '',
					'results' => $results,
					'notice'  => 'search_only',
				)
			);
		}

		$bucket = self::visitor_bucket();
		if ( $bucket['count'] >= (int) $s['rate_limit'] ) {
			return new WP_Error( 'askdock_limit', __( 'That is the limit for this hour. Site search still works.', 'startuphub-ai-chat-bar' ), array( 'status' => 429 ) );
		}
		set_transient( $bucket['key'], $bucket['count'] + 1, HOUR_IN_SECONDS );

		$text = isset( $body['text'] ) ? sanitize_textarea_field( (string) $body['text'] ) : '';
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_TEXT ) : substr( $text, 0, self::MAX_TEXT );

		$history = array();
		if ( isset( $body['history'] ) && is_array( $body['history'] ) ) {
			foreach ( array_slice( $body['history'], -6 ) as $turn ) {
				if ( ! is_array( $turn ) || empty( $turn['content'] ) ) {
					continue;
				}
				$history[] = array(
					'role'    => ( isset( $turn['role'] ) && 'assistant' === $turn['role'] ) ? 'assistant' : 'user',
					'content' => substr( sanitize_textarea_field( (string) $turn['content'] ), 0, 1500 ),
				);
			}
		}

		$response = wp_remote_post(
			ASKDOCK_SERVICE_URL,
			array(
				'timeout' => 40,
				'headers' => array(
					'Authorization' => 'Bearer ' . $s['api_key'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						// Web search only when the owner allows it and the reader switched it on.
						'mode'     => ( ! empty( $s['web_search'] ) && isset( $body['mode'] ) && 'web' === $body['mode'] ) ? 'web' : 'site',
						'question' => $question,
						'history'  => $history,
						'page'     => array(
							'url'   => isset( $body['url'] ) ? esc_url_raw( (string) $body['url'] ) : '',
							'title' => isset( $body['title'] ) ? sanitize_text_field( (string) $body['title'] ) : '',
							'text'  => $text,
						),
						'site'     => array(
							'name'      => get_bloginfo( 'name' ),
							'results'   => $results,
							'recommend' => (string) $s['recommend'],
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return rest_ensure_response(
				array(
					'answer'  => '',
					'results' => $results,
					'notice'  => 'unavailable',
				)
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) || empty( $data['answer'] ) ) {
			return rest_ensure_response(
				array(
					'answer'  => '',
					'results' => $results,
					// 401 and 402 are the site owner's to fix (key, balance); visitors just see search.
					'notice'  => in_array( $code, array( 401, 402, 403 ), true ) ? 'search_only' : 'unavailable',
				)
			);
		}
		Askdock_Settings::count( 'answered' );

		$sources = array();
		if ( ! empty( $data['sources'] ) && is_array( $data['sources'] ) ) {
			foreach ( array_slice( $data['sources'], 0, 6 ) as $src ) {
				if ( ! is_array( $src ) || empty( $src['url'] ) ) {
					continue;
				}
				$sources[] = array(
					'title' => sanitize_text_field( (string) ( isset( $src['title'] ) ? $src['title'] : '' ) ),
					'url'   => esc_url_raw( (string) $src['url'] ),
					'from'  => in_array( isset( $src['from'] ) ? $src['from'] : '', array( 'page', 'site', 'web' ), true ) ? $src['from'] : 'site',
				);
			}
		}
		$followups = array();
		if ( ! empty( $s['suggest'] ) && ! empty( $data['followups'] ) && is_array( $data['followups'] ) ) {
			foreach ( array_slice( $data['followups'], 0, 3 ) as $f ) {
				$f = sanitize_text_field( (string) $f );
				if ( '' !== $f ) {
					$followups[] = $f;
				}
			}
		}
		$next = null;
		if ( ! empty( $s['suggest'] ) && ! empty( $data['next']['url'] ) ) {
			$next = array(
				'title' => sanitize_text_field( (string) $data['next']['title'] ),
				'url'   => esc_url_raw( (string) $data['next']['url'] ),
			);
		}

		return rest_ensure_response(
			array(
				'answer'    => wp_kses( (string) $data['answer'], array() ),
				'sources'   => $sources,
				'followups' => $followups,
				'next'      => $next,
				// The answer already cites what it used, so the list of matches is only shown when it did not.
				'results'   => empty( $sources ) ? $results : array(),
				'notice'    => '',
			)
		);
	}
}
