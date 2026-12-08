<?php
/**
 * Feature: block the XML-RPC endpoint.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Security;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Refuses every request to xmlrpc.php with a 403 response.
 *
 * The `xmlrpc_enabled` filter only disables methods that require
 * authentication. This feature closes the whole endpoint, for sites that
 * cannot block the file at the web server.
 *
 * @since 0.17.0
 */
final class BlockXmlrpcEndpoint implements FeatureInterface {

	/**
	 * Ends XML-RPC requests with a 403 response.
	 *
	 * Registers no hook: xmlrpc.php defines XMLRPC_REQUEST before it loads
	 * WordPress, so the request is identified at registration.
	 *
	 * @since 0.17.0
	 */
	public function register() {

		if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) {
			return;
		}

		/**
		 * Filters whether the current XML-RPC request is refused.
		 *
		 * Returning false lets the request through.
		 *
		 * @since 0.17.0
		 *
		 * @param bool $block Whether to refuse the request. Default true.
		 */
		if ( ! apply_filters( 'lazybee_admin_block_xmlrpc', true ) ) {
			return;
		}

		// The response is 403, not 404, because the file exists.
		if ( ! headers_sent() ) {
			status_header( 403 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=' . get_bloginfo( 'charset' ) );
		}

		echo 'XML-RPC is disabled on this site.';
		exit;
	}
}
