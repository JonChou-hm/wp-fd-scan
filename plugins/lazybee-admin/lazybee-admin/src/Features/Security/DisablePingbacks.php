<?php
/**
 * Feature: disable pingbacks.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Security;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables incoming and outgoing pingbacks, independent of the XML-RPC switch.
 *
 * @since 0.5.0
 */
final class DisablePingbacks implements FeatureInterface {

	/**
	 * Closes pings, removes the pingback XML-RPC methods and stops outgoing pingbacks.
	 *
	 * The pings_open filter also controls the X-Pingback response header. The
	 * other parts of do_all_pings, such as enclosures and trackbacks, stay in
	 * place.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'pings_open', '__return_false', 20, 2 );
		add_filter( 'xmlrpc_methods', array( $this, 'remove_pingback_methods' ) );
		remove_action( 'do_all_pings', 'do_all_pingbacks' );
	}

	/**
	 * Removes the pingback methods from the XML-RPC server.
	 *
	 * @since 0.5.0
	 *
	 * @param array $methods XML-RPC methods, keyed by method name.
	 * @return array Filtered methods.
	 */
	public function remove_pingback_methods( $methods ) {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}
}
