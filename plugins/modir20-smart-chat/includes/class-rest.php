<?php
/**
 * REST API endpoints for the widget and the admin tools.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_REST
 */
class Modir20_SC_REST {

	const NAMESPACE_V1 = 'modir20-chat/v1';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Capability required for admin endpoints.
	 *
	 * @return string
	 */
	private static function capability() {
		$cap = (string) Modir20_SC_Settings::get( 'general', 'capability', 'manage_options' );

		return $cap ? $cap : 'manage_options';
	}

	/**
	 * Register every route.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/conversations',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'start_conversation' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'message'  => array( 'required' => true, 'type' => 'string' ),
					'name'     => array( 'required' => false, 'type' => 'string' ),
					'family'   => array( 'required' => false, 'type' => 'string' ),
					'email'    => array( 'required' => false, 'type' => 'string' ),
					'phone'    => array( 'required' => false, 'type' => 'string' ),
					'existing_id'      => array( 'required' => false, 'type' => 'string' ),
					'existing_session' => array( 'required' => false, 'type' => 'string' ),
					'locale'   => array( 'required' => false, 'type' => 'string' ),
					'page_url' => array( 'required' => false, 'type' => 'string' ),
					'hp'       => array( 'required' => false, 'type' => 'string' ),
					'elapsed'  => array( 'required' => false, 'type' => 'integer' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/conversations/(?P<id>[a-f0-9]{32})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_updates' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'      => array( 'required' => true, 'type' => 'string' ),
					'session' => array( 'required' => true, 'type' => 'string' ),
					'after'   => array( 'required' => false, 'type' => 'integer' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/conversations/(?P<id>[a-f0-9]{32})/messages',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'post_message' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'      => array( 'required' => true, 'type' => 'string' ),
					'session' => array( 'required' => true, 'type' => 'string' ),
					'message' => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/conversations/(?P<id>[a-f0-9]{32})/close',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'close_conversation' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'      => array( 'required' => true, 'type' => 'string' ),
					'session' => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/conversations/(?P<id>[a-f0-9]{32})/rating',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rate_conversation' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'      => array( 'required' => true, 'type' => 'string' ),
					'session' => array( 'required' => true, 'type' => 'string' ),
					'rating'  => array( 'required' => true, 'type' => 'integer' ),
					'note'    => array( 'required' => false, 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/conversations/(?P<id>[a-f0-9]{32})/transcript',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'transcript_conversation' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'      => array( 'required' => true, 'type' => 'string' ),
					'session' => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/bale/(?P<secret>[a-f0-9]{32})',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'Modir20_SC_Bale_Bridge', 'rest_webhook' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'secret' => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/admin/conversations/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'admin_conversation' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
				'args'                => array(
					'id'    => array( 'required' => true, 'type' => 'integer' ),
					'after' => array( 'required' => false, 'type' => 'integer' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/admin/counts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'admin_counts' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/admin/reply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'admin_reply' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
				'args'                => array(
					'conversation_id' => array( 'required' => true, 'type' => 'integer' ),
					'message'         => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * Permission callback for admin routes.
	 *
	 * @return bool
	 */
	public static function admin_permission() {
		return current_user_can( self::capability() );
	}

	/**
	 * Public: start a conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function start_conversation( WP_REST_Request $request ) {
		$result = Modir20_SC_Conversations::start(
			array(
				'message'  => (string) $request->get_param( 'message' ),
				'name'     => (string) $request->get_param( 'name' ),
				'family'   => (string) $request->get_param( 'family' ),
				'email'    => (string) $request->get_param( 'email' ),
				'phone'    => (string) $request->get_param( 'phone' ),
				'existing_id'      => (string) $request->get_param( 'existing_id' ),
				'existing_session' => (string) $request->get_param( 'existing_session' ),
				'locale'   => (string) $request->get_param( 'locale' ),
				'page_url' => (string) $request->get_param( 'page_url' ),
				'hp'       => (string) $request->get_param( 'hp' ),
				'elapsed'  => (int) $request->get_param( 'elapsed' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::respond( $result, 201 );
	}

	/**
	 * Public: poll for new messages.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_updates( WP_REST_Request $request ) {
		$result = Modir20_SC_Conversations::get_updates(
			(string) $request->get_param( 'id' ),
			(string) $request->get_param( 'session' ),
			(int) $request->get_param( 'after' )
		);

		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::respond( $result );
	}

	/**
	 * Public: post a visitor message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_message( WP_REST_Request $request ) {
		$result = Modir20_SC_Conversations::post_message(
			(string) $request->get_param( 'id' ),
			(string) $request->get_param( 'session' ),
			(string) $request->get_param( 'message' )
		);

		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::respond( $result );
	}

	/**
	 * Public: visitor ends the conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function close_conversation( WP_REST_Request $request ) {
		$result = Modir20_SC_Conversations::close(
			(string) $request->get_param( 'id' ),
			(string) $request->get_param( 'session' )
		);

		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::respond( $result );
	}

	/**
	 * Public: store the visitor rating of a closed conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rate_conversation( WP_REST_Request $request ) {
		$result = Modir20_SC_Conversations::rate(
			(string) $request->get_param( 'id' ),
			(string) $request->get_param( 'session' ),
			(int) $request->get_param( 'rating' ),
			(string) $request->get_param( 'note' )
		);

		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::respond( $result );
	}

	/**
	 * Public: e-mail the transcript to the address stored on the conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function transcript_conversation( WP_REST_Request $request ) {
		$result = Modir20_SC_Conversations::send_transcript(
			(string) $request->get_param( 'id' ),
			(string) $request->get_param( 'session' )
		);

		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::respond( $result );
	}

	/**
	 * Admin: fetch conversation messages for live updates.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function admin_conversation( WP_REST_Request $request ) {
		$conversation = Modir20_SC_DB::get_conversation( (int) $request->get_param( 'id' ) );

		if ( ! $conversation ) {
			return new WP_Error( 'm20sc_missing', __( 'گفتگو یافت نشد.', 'modir20-smart-chat' ), array( 'status' => 404 ) );
		}

		$rows = Modir20_SC_DB::get_messages(
			(int) $conversation->id,
			array(
				'after_id' => (int) $request->get_param( 'after' ),
				'limit'    => 80,
				'order'    => 'ASC',
			)
		);

		$messages = array();
		foreach ( $rows as $row ) {
			$messages[] = array(
				'id'      => (int) $row->id,
				'sender'  => (string) $row->sender,
				'content' => (string) $row->content,
				'ts'      => (int) strtotime( $row->created_at . ' UTC' ),
			);
		}

		return self::respond(
			array(
				'messages' => $messages,
				'status'   => (string) $conversation->status,
			)
		);
	}

	/**
	 * Admin: unread/pending counters for the admin bar bubble.
	 *
	 * @return WP_REST_Response
	 */
	public static function admin_counts() {
		return self::respond( Modir20_SC_Admin_Bar::counts() );
	}

	/**
	 * Admin: reply without leaving the conversation screen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function admin_reply( WP_REST_Request $request ) {
		$result = Modir20_SC_Conversations::admin_reply(
			(int) $request->get_param( 'conversation_id' ),
			(string) $request->get_param( 'message' )
		);

		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::respond( array( 'ok' => true ) );
	}

	/**
	 * Build a JSON response with strict no-store headers.
	 *
	 * @param array $data   Payload.
	 * @param int   $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function respond( array $data, $status = 200 ) {
		$response = new WP_REST_Response( $data, (int) $status );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );

		return $response;
	}

	/**
	 * Convert a WP_Error to a REST response.
	 *
	 * @param WP_Error $error Error.
	 * @return WP_REST_Response
	 */
	private static function error( WP_Error $error ) {
		$data     = $error->get_error_data();
		$status   = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 400;
		$response = self::respond(
			array(
				'ok'      => false,
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
				'field'   => ( is_array( $data ) && isset( $data['field'] ) ) ? (string) $data['field'] : '',
			),
			$status
		);

		if ( is_array( $data ) && isset( $data['retry_after'] ) ) {
			$response->header( 'Retry-After', (string) (int) $data['retry_after'] );
		}

		return $response;
	}
}
