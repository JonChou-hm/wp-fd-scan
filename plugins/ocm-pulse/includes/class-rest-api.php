<?php

namespace OCMPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RestApi {

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			'ocm-pulse/v1',
			'/config',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'config' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			'ocm-pulse/v1',
			'/send',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'featured_media_id' => array(
						'type'              => 'integer',
						'required'          => false,
						// Negatives are rejected, not normalised: with absint alone
						// -42 would become 42 and resolve a different attachment than
						// the caller named.
						'validate_callback' => static function ( $value ) {
							if ( is_int( $value ) ) {
								return $value >= 0;
							}
							return is_string( $value ) && ctype_digit( $value );
						},
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'ocm-pulse/v1',
			'/generate-ai',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'generate_ai' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			'ocm-pulse/v1',
			'/flush-config-cache',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'flush_config_cache' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			'ocm-pulse/v1',
			'/generate-ai/(?P<id>[A-Za-z0-9_-]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'generate_ai_status' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'id' => array(
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Permission
	// -------------------------------------------------------------------------

	public function check_permission() {
		return current_user_can( 'publish_posts' );
	}

	// -------------------------------------------------------------------------
	// Route handlers
	// -------------------------------------------------------------------------

	/**
	 * GET /wp-json/ocm-pulse/v1/config
	 *
	 * Returns categories, segments, and RSS trigger status for the sidebar.
	 * Always returns 200 — individual failures degrade gracefully to empty arrays / false.
	 *
	 * @return \WP_REST_Response
	 */
	public function config() {
		$api = new OcmApi();

		return rest_ensure_response(
			array(
				'categories'      => array_values( $api->get_categories_cached() ),
				'segments'        => array_values( $api->get_segments_cached() ),
				'has_rss_trigger' => $this->has_rss_trigger( $api ),
			)
		);
	}

	/**
	 * Whether the connected app has an active RSS feed trigger.
	 * Cached for 10 minutes so the editor does not fetch the app on every load.
	 *
	 * @param  OcmApi $api
	 * @return bool
	 */
	private function has_rss_trigger( OcmApi $api ) {
		$cached = get_transient( 'ocm_pulse_has_rss' );
		if ( false !== $cached ) {
			return (bool) $cached;
		}

		$app = $api->get_app();

		if ( is_wp_error( $app ) ) {
			// Short negative cache so a transient outage doesn't fire a live get_app()
			// call on every /config request. Store integer 0 (not boolean false) so
			// `false !== get_transient()` correctly identifies the next call as a cache hit.
			set_transient( 'ocm_pulse_has_rss', 0, MINUTE_IN_SECONDS );
			return false;
		}

		$flag = ! empty( $app['has_active_rss_trigger'] ) ? 1 : 0;
		set_transient( 'ocm_pulse_has_rss', $flag, 10 * MINUTE_IN_SECONDS );
		return (bool) $flag;
	}

	/**
	 * POST /wp-json/ocm-pulse/v1/send
	 *
	 * Sends a push notification via the OCM Pulse API.
	 *
	 * @param  \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public function send( \WP_REST_Request $request ) {
		$title             = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$body              = sanitize_text_field( (string) $request->get_param( 'body' ) );
		$url               = esc_url_raw( (string) $request->get_param( 'url' ) );
		$image_url         = esc_url_raw( (string) $request->get_param( 'image_url' ) );
		$featured_media_id = absint( $request->get_param( 'featured_media_id' ) );
		$category_id       = absint( $request->get_param( 'delivery_category_id' ) );
		$segment_id        = absint( $request->get_param( 'segment_id' ) );
		$scheduled_at      = sanitize_text_field( (string) $request->get_param( 'scheduled_at' ) );

		if ( empty( $title ) || empty( $body ) || empty( $url ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'Title, body, and URL are required.', 'ocm-pulse' ),
				)
			);
		}

		$data = array(
			'title' => $title,
			'body'  => $body,
			'url'   => $url,
		);

		if ( $featured_media_id > 0 ) {
			// The id wins. When it cannot be resolved the image is omitted rather than
			// falling back to a supplied image_url, which would substitute a different
			// image for the one the caller actually named.
			$resolved = $this->resolve_attachment_url( $featured_media_id );
			if ( $resolved ) {
				$data['image_url'] = $resolved;
			}
		} elseif ( $image_url ) {
			$data['image_url'] = $image_url;
		}
		if ( $category_id ) {
			$data['delivery_category_id'] = $category_id;
		}
		if ( $segment_id ) {
			$data['segment_id'] = $segment_id;
		}
		if ( $scheduled_at ) {
			$iso = $this->to_iso8601( $scheduled_at );
			if ( ! $iso ) {
				return rest_ensure_response(
					array(
						'success' => false,
						'message' => __( 'The scheduled date/time is invalid.', 'ocm-pulse' ),
					)
				);
			}
			$data['scheduled_at'] = $iso;
		}

		$result = ( new OcmApi() )->send_notification( $data );

		if ( is_wp_error( $result ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => $result->get_error_message(),
				)
			);
		}

		return rest_ensure_response(
			array(
				'success'     => true,
				'delivery_id' => isset( $result['identifier'] ) ? $result['identifier'] : '',
				'status'      => isset( $result['status'] )     ? $result['status']     : '',
			)
		);
	}

	/**
	 * Resolve an attachment id into a URL that is safe to hand to the OCM Pulse API.
	 *
	 * The checks are ordered cheapest-first within a path that reads the post either
	 * way — get_post_type() itself fetches it — not "before the database read".
	 *
	 * @param  int $id  Caller must pass a positive id.
	 * @return string   Validated absolute http(s) URL, or '' when unusable.
	 */
	private function resolve_attachment_url( $id ) {
		// Defensive only, and unreachable under the current call graph: send() gates on
		// > 0, the route's absint sanitiser cannot produce a negative, and this method is
		// private. Kept so a future caller cannot fall through, not claimed as a live guard.
		if ( $id <= 0 ) {
			return '';
		}

		if ( 'attachment' !== get_post_type( $id ) ) {
			return '';
		}

		// The route admits any publish_posts holder (see check_permission()), and the post
		// type proves nothing about read rights — an attachment can hang off another
		// author's private post. This is the authorisation guard.
		if ( ! current_user_can( 'read_post', $id ) ) {
			return '';
		}

		// The outbound field is image_url and the push service renders it as an image.
		// Post type "attachment" alone admits PDFs, audio and video, so a readable
		// non-image id would otherwise be forwarded as if it were a picture.
		if ( ! wp_attachment_is_image( $id ) ) {
			return '';
		}

		$url = wp_get_attachment_url( $id );
		if ( ! $url ) {
			return '';
		}

		// The explicit protocol allow-list is load-bearing: passing no list falls back to
		// wp_allowed_protocols(), which permits ftp:, mailto:, irc: and more.
		// wp_get_attachment_url is a documented filter that CDN and offload plugins hook
		// routinely, so a server-derived URL is not automatically http(s)-safe.
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Convert a timezone-naive datetime-local value (e.g. "2026-06-05T14:00"),
	 * interpreted in the site's timezone, into a UTC ISO 8601 string
	 * (e.g. "2026-06-05T11:00:00Z"). Sending UTC avoids any ambiguity on the
	 * server side about how to interpret the timezone offset.
	 *
	 * @param  string $value
	 * @return string  UTC ISO 8601 string with Z suffix, or '' if unparseable.
	 */
	private function to_iso8601( $value ) {
		try {
			$dt = new \DateTimeImmutable( $value, wp_timezone() );
		} catch ( \Exception $e ) {
			return '';
		}
		return $dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * POST /wp-json/ocm-pulse/v1/generate-ai
	 *
	 * Starts an asynchronous AI copy generation and returns its id immediately.
	 * The browser then polls /generate-ai/{id} for the result, so no PHP worker
	 * is held while the job runs. The error code is returned so the sidebar can
	 * detect 'ocm_ai_unavailable' and hide the button silently.
	 *
	 * @param  \WP_REST_Request $request
	 * @return \WP_REST_Response  { generation_id, status } or { success:false, message, code }
	 */
	public function generate_ai( \WP_REST_Request $request ) {
		$article_title = sanitize_text_field( (string) $request->get_param( 'article_title' ) );
		$article_body  = sanitize_textarea_field( (string) $request->get_param( 'article_body' ) );

		if ( empty( $article_title ) && empty( $article_body ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'Article title or body is required.', 'ocm-pulse' ),
					'code'    => 'ocm_missing_fields',
				)
			);
		}

		$result = ( new OcmApi() )->start_ai_generation( $article_title, $article_body );

		if ( is_wp_error( $result ) ) {
			return rest_ensure_response( $this->ai_error( $result ) );
		}

		return rest_ensure_response(
			array(
				'generation_id' => $result['id'],
				'status'        => isset( $result['status'] ) ? $result['status'] : 'pending',
			)
		);
	}

	/**
	 * GET /wp-json/ocm-pulse/v1/generate-ai/{id}
	 *
	 * Polls the status of an in-flight AI generation. The sidebar calls this on a
	 * short interval until status is 'completed' or 'failed'.
	 *
	 * @param  \WP_REST_Request $request
	 * @return \WP_REST_Response  { status, title?, body? } or { success:false, message, code }
	 */
	public function generate_ai_status( \WP_REST_Request $request ) {
		$id = sanitize_text_field( (string) $request->get_param( 'id' ) );

		$result = ( new OcmApi() )->get_ai_generation( $id );

		if ( is_wp_error( $result ) ) {
			return rest_ensure_response( $this->ai_error( $result ) );
		}

		$response = array( 'status' => isset( $result['status'] ) ? $result['status'] : '' );

		if ( isset( $result['title'] ) ) {
			$response['title'] = $result['title'];
		}
		if ( isset( $result['body'] ) ) {
			$response['body'] = $result['body'];
		}
		if ( 'failed' === $response['status'] ) {
			$response['success'] = false;
			$response['message'] = isset( $result['error'] ) ? $result['error'] : __( 'AI generation failed.', 'ocm-pulse' );
			$response['code']    = 'ocm_ai_failed';
		}

		return $response;
	}

	/**
	 * POST /wp-json/ocm-pulse/v1/flush-config-cache
	 *
	 * Deletes the category, segment, and RSS-trigger transients so the next
	 * config request fetches fresh data from the OCM Pulse server.
	 * Returns 200 { success: true } on success.
	 *
	 * @return \WP_REST_Response
	 */
	public function flush_config_cache() {
		delete_transient( 'ocm_pulse_categories' );
		delete_transient( 'ocm_pulse_segments' );
		delete_transient( 'ocm_pulse_has_rss' );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Shape a WP_Error from the AI methods into the sidebar's error envelope.
	 *
	 * @param  \WP_Error $error
	 * @return array
	 */
	private function ai_error( \WP_Error $error ) {
		return array(
			'success' => false,
			'message' => $error->get_error_message(),
			'code'    => $error->get_error_code(),
		);
	}
}
