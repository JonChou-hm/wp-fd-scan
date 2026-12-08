<?php
/**
 * HTTP client contract.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Http;

use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * The seam between this plugin and the network.
 *
 * It exists so the auth providers and transports can be tested without a network, and
 * without mocking `wp_remote_post()` globally. A test supplies a double that returns
 * canned responses; production supplies {@see Client}, which is the only
 * implementation that ever touches the wire.
 *
 * Implementations must not throw: a request that fails is a failed
 * {@see \OddevenLeadRouting\Support\Result}, and a response that arrived is a success
 * whatever its status code.
 */
interface ClientInterface {

	/**
	 * POST a form encoded body.
	 *
	 * @param string                $url     Absolute url.
	 * @param array<string, string> $body    Form fields.
	 * @param array<string, string> $headers Request headers.
	 * @param int                   $timeout Timeout in seconds.
	 * @return Result Success value is a {@see Response}.
	 */
	public function post_form( string $url, array $body, array $headers = array(), int $timeout = 15 ): Result;

	/**
	 * POST a JSON body.
	 *
	 * @param string                $url     Absolute url.
	 * @param array<string, mixed>  $body    Payload to encode.
	 * @param array<string, string> $headers Request headers.
	 * @param int                   $timeout Timeout in seconds.
	 * @return Result Success value is a {@see Response}.
	 */
	public function post_json( string $url, array $body, array $headers = array(), int $timeout = 15 ): Result;

	/**
	 * GET a url.
	 *
	 * @param string                $url     Absolute url.
	 * @param array<string, string> $headers Request headers.
	 * @param int                   $timeout Timeout in seconds.
	 * @return Result Success value is a {@see Response}.
	 */
	public function get( string $url, array $headers = array(), int $timeout = 15 ): Result;
}
