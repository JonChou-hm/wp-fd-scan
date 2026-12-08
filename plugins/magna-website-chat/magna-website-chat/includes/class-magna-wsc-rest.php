<?php
/**
 * REST API used by the chat window and the admin inbox.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes under magna-website-chat/v1.
 */
class Magna_WSC_REST {

	const NS = 'magna-website-chat/v1';

	/**
	 * Registers routes.
	 */
	public static function register() {
		$visitor = array(
			'thread' => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'token'  => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( __CLASS__, 'clean_token' ),
			),
		);

		register_rest_route(
			self::NS,
			'/send',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'send' ),
				'permission_callback' => '__return_true', // Public chat. Spam honeypot, rate limit and length limits below.
				'args'                => $visitor + array(
					'message' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/poll',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'poll' ),
				'permission_callback' => '__return_true', // Only returns a conversation to the visitor holding its secret token.
				'args'                => $visitor + array(
					'after' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/contact',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'contact' ),
				'permission_callback' => '__return_true', // Updates only the conversation that matches the secret token.
				'args'                => $visitor,
			)
		);
		register_rest_route(
			self::NS,
			'/quick',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'quick' ),
				'permission_callback' => '__return_true', // Anonymous counter for quick-answer taps. Rate limited.
				'args'                => array(
					'i' => array(
						'type'              => 'integer',
						'minimum'           => 0,
						'maximum'           => Magna_WSC_Settings::MAX_FAQS,
						'required'          => true,
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/thread/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'admin_thread' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'id'    => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'after' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/thread/(?P<id>\d+)/read',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'admin_mark_read' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Permission for admin routes.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( Magna_WSC_Admin::cap() );
	}

	/**
	 * Keeps only token characters.
	 *
	 * @param mixed $token Raw.
	 * @return string
	 */
	public static function clean_token( $token ) {
		return substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $token ), 0, 64 );
	}

	/**
	 * Per-visitor rate limit. The IP address is hashed and kept only in a short-lived transient.
	 *
	 * @param string $bucket Name.
	 * @param int    $max    Max hits per 10 minutes.
	 * @return bool True when over the limit.
	 */
	public static function rate_limited( $bucket, $max ) {
		$ip_raw = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = filter_var( $ip_raw, FILTER_VALIDATE_IP ) ? $ip_raw : 'unknown';
		$key    = 'magna_wsc_rl_' . $bucket . '_' . substr( wp_hash( $ip ), 0, 20 );
		$hits   = (int) get_transient( $key );
		/**
		 * Filters the rate limit (requests per 10 minutes per visitor).
		 *
		 * @param int    $max    Limit.
		 * @param string $bucket send|contact|quick.
		 */
		$max = (int) apply_filters( 'magna_wsc_rate_limit', $max, $bucket );
		if ( $hits >= $max ) {
			return true;
		}
		set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * Error reply.
	 *
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function error( $code, $status ) {
		$res = new WP_REST_Response(
			array(
				'ok'    => false,
				'error' => $code,
			),
			$status
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Clean contact fields from a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|string Array of fields, or an error code.
	 */
	private static function contact_fields( $request ) {
		$name  = mb_substr( sanitize_text_field( (string) $request->get_param( 'name' ) ), 0, 100 );
		$email = trim( (string) $request->get_param( 'email' ) );
		$phone = mb_substr( preg_replace( '/[^0-9+()\-. ]/', '', sanitize_text_field( (string) $request->get_param( 'phone' ) ) ), 0, 40 );
		if ( '' !== $email ) {
			$email = sanitize_email( $email );
			if ( ! is_email( $email ) ) {
				return 'bad_email';
			}
		}
		return array(
			'name'  => $name,
			'email' => $email,
			'phone' => trim( $phone ),
		);
	}

	/**
	 * Language code sent by the chat window.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private static function lang( $request ) {
		return substr( preg_replace( '/[^a-zA-Z_\-]/', '', (string) $request->get_param( 'lang' ) ), 0, 12 );
	}

	/**
	 * Visitor sends a message. Starts a conversation when needed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function send( $request ) {
		$s = Magna_WSC_Settings::get();
		if ( empty( $s['enabled'] ) ) {
			return self::error( 'off', 403 );
		}
		// Honeypot: bots fill the hidden field. Pretend it worked and store nothing.
		if ( '' !== trim( (string) $request->get_param( 'website' ) ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		if ( self::rate_limited( 'send', 30 ) ) {
			return self::error( 'busy', 429 );
		}
		$text = trim( sanitize_textarea_field( (string) $request->get_param( 'message' ) ) );
		if ( '' === $text ) {
			return self::error( 'empty', 400 );
		}
		$text = mb_substr( $text, 0, 2000 );

		$contact = self::contact_fields( $request );
		if ( ! is_array( $contact ) ) {
			return self::error( $contact, 400 );
		}
		$online = Magna_WSC_Hours::is_open();
		$lang   = self::lang( $request );
		$thread = Magna_WSC_DB::thread_for_visitor( (int) $request->get_param( 'thread' ), (string) $request->get_param( 'token' ) );
		$token  = '';
		$first  = false;

		if ( ! $thread ) {
			$has_reach = '' !== $contact['email'] || '' !== $contact['phone'];
			if ( ( 'before' === $s['contact_mode'] && ( '' === $contact['name'] || ! $has_reach ) ) || ( ! $online && ! $has_reach ) ) {
				return self::error( 'contact_required', 400 );
			}
			$page = esc_url_raw( (string) $request->get_param( 'page' ) );
			if ( '' !== $page && wp_parse_url( $page, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
				$page = '';
			}
			$token = wp_generate_password( 32, false, false );
			$id    = Magna_WSC_DB::create_thread(
				array(
					'name'        => $contact['name'],
					'email'       => $contact['email'],
					'phone'       => $contact['phone'],
					'page_url'    => mb_substr( $page, 0, 255 ),
					'lang'        => $lang,
					'department'  => sanitize_key( (string) $request->get_param( 'dept' ) ),
					'after_hours' => $online ? 0 : 1,
				),
				$token
			);
			if ( ! $id ) {
				return self::error( 'save_failed', 500 );
			}
			$thread = Magna_WSC_DB::get_thread( $id );
			$first  = true;
			/**
			 * Fires when a visitor starts a conversation.
			 *
			 * @param int             $id      Thread id.
			 * @param WP_REST_Request $request Request.
			 */
			do_action( 'magna_wsc_thread_created', $id, $request );
			$thread = Magna_WSC_DB::get_thread( $id );
		} else {
			$update = array_filter( $contact, 'strlen' );
			if ( $update ) {
				Magna_WSC_DB::update_thread( (int) $thread['id'], $update );
				$thread = array_merge( $thread, $update );
			}
		}

		/**
		 * Filters the visitor-facing texts and quick answers for a language. Add-ons provide translations here.
		 *
		 * @param array  $texts thanks_message, away_message, faqs.
		 * @param string $lang  Language code sent by the chat window.
		 */
		$texts = (array) apply_filters(
			'magna_wsc_texts',
			array(
				'thanks_message' => $s['thanks_message'],
				'away_message'   => $s['away_message'],
				'faqs'           => $s['faqs'],
			),
			$lang
		);
		Magna_WSC_Chat::visitor_message(
			$thread,
			$text,
			array(
				'lang'   => $lang,
				'online' => $online,
				'first'  => $first,
				'faqs'   => isset( $texts['faqs'] ) ? (array) $texts['faqs'] : $s['faqs'],
				'texts'  => $texts,
			)
		);

		$out = array(
			'ok'       => true,
			'thread'   => (int) $thread['id'],
			'online'   => $online,
			'messages' => Magna_WSC_Chat::public_messages( Magna_WSC_DB::messages( (int) $thread['id'], (int) $request->get_param( 'after' ) ) ),
			'contact'  => '' !== $thread['email'] || '' !== $thread['phone'],
		);
		if ( '' !== $token ) {
			$out['token'] = $token;
		}
		$res = new WP_REST_Response( $out, 200 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Visitor checks for new replies.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function poll( $request ) {
		$thread = Magna_WSC_DB::thread_for_visitor( (int) $request->get_param( 'thread' ), (string) $request->get_param( 'token' ) );
		if ( ! $thread ) {
			return self::error( 'not_found', 404 );
		}
		$res = new WP_REST_Response(
			array(
				'ok'       => true,
				'online'   => Magna_WSC_Hours::is_open(),
				'closed'   => 'closed' === $thread['status'],
				'contact'  => '' !== $thread['email'] || '' !== $thread['phone'],
				'messages' => Magna_WSC_Chat::public_messages( Magna_WSC_DB::messages( (int) $thread['id'], (int) $request->get_param( 'after' ) ) ),
			),
			200
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Visitor adds contact details to a conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function contact( $request ) {
		if ( self::rate_limited( 'contact', 10 ) ) {
			return self::error( 'busy', 429 );
		}
		$thread = Magna_WSC_DB::thread_for_visitor( (int) $request->get_param( 'thread' ), (string) $request->get_param( 'token' ) );
		if ( ! $thread ) {
			return self::error( 'not_found', 404 );
		}
		$contact = self::contact_fields( $request );
		if ( ! is_array( $contact ) ) {
			return self::error( $contact, 400 );
		}
		$update = array_filter( $contact, 'strlen' );
		if ( ! isset( $update['email'] ) && ! isset( $update['phone'] ) ) {
			return self::error( 'contact_required', 400 );
		}
		Magna_WSC_DB::update_thread( (int) $thread['id'], $update );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Counts a tap on a quick answer. Stores only the time and the question.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function quick( $request ) {
		if ( self::rate_limited( 'quick', 60 ) ) {
			return self::error( 'busy', 429 );
		}
		$faqs = array_values( (array) Magna_WSC_Settings::value( 'faqs' ) );
		$i    = (int) $request->get_param( 'i' );
		Magna_WSC_DB::add_event( 'faq', isset( $faqs[ $i ] ) ? $faqs[ $i ]['q'] : '' );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * New messages for the admin conversation screen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function admin_thread( $request ) {
		$thread = Magna_WSC_DB::get_thread( (int) $request->get_param( 'id' ) );
		if ( ! $thread ) {
			return self::error( 'not_found', 404 );
		}
		$rows = Magna_WSC_DB::messages( (int) $thread['id'], (int) $request->get_param( 'after' ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'id'   => (int) $row['id'],
				'html' => Magna_WSC_Admin::message_html( $row ),
			);
		}
		return new WP_REST_Response( array( 'messages' => $out ), 200 );
	}

	/**
	 * Marks a new conversation as read (open). Cookie auth supplies the REST nonce; can_manage checks the capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function admin_mark_read( $request ) {
		$id     = (int) $request->get_param( 'id' );
		$thread = Magna_WSC_DB::get_thread( $id );
		if ( ! $thread ) {
			return self::error( 'not_found', 404 );
		}
		if ( 'new' === $thread['status'] ) {
			Magna_WSC_DB::set_status( array( $id ), 'open' );
			$thread['status'] = 'open';
		}
		$res = new WP_REST_Response(
			array(
				'ok'     => true,
				'status' => $thread['status'],
			),
			200
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}
}
