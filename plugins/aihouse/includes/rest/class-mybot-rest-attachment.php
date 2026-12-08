<?php
/**
 * The one route that can read a visitor's stored picture.
 *
 * WHY IT IS WRITTEN THE WAY IT IS
 *
 * The files live in `{uploads}/mybot-private/`, which the web server is told to deny and which nothing
 * links to (see `MYBOT_Attachments`). That leaves exactly one way to look at a picture, and this is it:
 *
 *   - **`mybot/v1/attachment?message_id=12&index=0`** — the request names a **database row**, never a
 *     file. The name is looked up on the server and validated again on the way out, so no request can
 *     ask for a path, and no response prints the name of a file. A screen that has an id can show the
 *     picture; a screen that has the name still cannot address it.
 *   - **`manage_options` only** — the visitor who sent the photo cannot read it back out of the site,
 *     and neither can a subscriber. This is deliberately NOT the public nonce-checked permission the
 *     chat route uses.
 *   - **Never cached** — a picture served with a cacheable URL would be readable from the browser
 *     cache, and from any shared proxy, long after the conversation was deleted.
 *
 * ⚠️ **One honest limit:** a WordPress administrator can read every visitor's picture. That is what
 * "an administrator can see the conversations" means; the plugin does not pretend otherwise, and the
 * README says so in the same words.
 *
 * The bytes are not returned as JSON: WordPress serialises every REST body with `wp_json_encode()`
 * (`WP_REST_Server::serve_request()`, verified in this project's own WordPress copy), so a picture
 * returned as response data would arrive base64-quoted inside a JSON string. The route therefore uses
 * the mechanism core provides for exactly this — the `rest_pre_serve_request` filter, documented as
 * "Allow sending the request manually" — and writes the file itself.
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MYBOT_REST_Attachment
 */
class MYBOT_REST_Attachment {

	/**
	 * The route this class answers, relative to the namespace.
	 *
	 * @var string
	 */
	const ROUTE = '/attachment';

	/**
	 * Registers the route, and the filter that writes the bytes.
	 *
	 * @return void
	 */
	public function register() {
		register_rest_route(
			MYBOT_REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( 'MYBOT_REST_Controller', 'admin_permission' ),
				'args'                => array(
					'message_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'index'      => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		add_filter( 'rest_pre_serve_request', array( $this, 'serve' ), 10, 3 );
	}

	/**
	 * Resolves a request to a stored picture, without reading it yet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle( $request ) {
		$message_id = absint( $request->get_param( 'message_id' ) );
		$index      = absint( $request->get_param( 'index' ) );

		$record = MYBOT_Attachments::record( mybot()->logger->attachments_of( $message_id ), $index );

		if ( empty( $record ) ) {
			return new WP_Error(
				'mybot_attachment_missing',
				__( 'That message has no picture at this position.', 'aihouse' ),
				array( 'status' => 404 )
			);
		}

		$path = MYBOT_Attachments::path( (string) $record['file'] );

		if ( '' === $path || ! file_exists( $path ) ) {
			/*
			 * The row says there was a picture and the disk says otherwise. Say so plainly rather than
			 * answering an empty image: a broken thumbnail is a mystery, a 404 is a fact.
			 */
			return new WP_Error(
				'mybot_attachment_gone',
				__( 'That picture is no longer on the server.', 'aihouse' ),
				array( 'status' => 404 )
			);
		}

		$response = new WP_REST_Response(
			array(
				'mybot_attachment' => array(
					'file' => (string) $record['file'],
					'mime' => (string) $record['mime'],
				),
			)
		);

		/*
		 * `nosniff` matters more here than usual: the content type came from a record in the database,
		 * and a browser that decides for itself what a file is must never be given the chance.
		 */
		$response->header( 'Content-Type', (string) $record['mime'] );
		$response->header( 'Content-Length', (string) filesize( $path ) );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( 'Content-Disposition', 'inline' );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );

		return $response;
	}

	/**
	 * Writes the picture into the response.
	 *
	 * @param bool             $served  Whether the request has already been served.
	 * @param WP_HTTP_Response $result  The response the callback returned.
	 * @param WP_REST_Request  $request Request.
	 * @return bool True when the bytes have been written here.
	 */
	public function serve( $served, $result, $request ) {
		if ( $served || ! $result instanceof WP_REST_Response ) {
			return $served;
		}

		if ( '/' . MYBOT_REST_NAMESPACE . self::ROUTE !== $request->get_route() ) {
			return $served;
		}

		$data = $result->get_data();

		if ( ! is_array( $data ) || empty( $data['mybot_attachment']['file'] ) ) {
			return $served;
		}

		/*
		 * Validated a second time, on purpose. This is the last step before bytes leave the server, and
		 * `path()` is the only thing that decides what a file name may be — the same rule the store path
		 * used when the file was written.
		 */
		$path = MYBOT_Attachments::path( (string) $data['mybot_attachment']['file'] );

		if ( '' === $path || ! file_exists( $path ) ) {
			return $served;
		}

		// A HEAD request gets the headers above and no body; reading the file for one would be waste.
		if ( 'HEAD' === $request->get_method() ) {
			return true;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );

		return true;
	}
}
