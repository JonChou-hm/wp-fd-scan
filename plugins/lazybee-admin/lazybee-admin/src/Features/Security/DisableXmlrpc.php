<?php
/**
 * Feature: disable XML-RPC.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Security;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables the XML-RPC methods that require authentication.
 *
 * @since 0.5.0
 */
final class DisableXmlrpc implements FeatureInterface {

	/**
	 * Filters xmlrpc_enabled to false.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'xmlrpc_enabled', '__return_false' );
	}
}
