<?php
/**
 * Transport lookup.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Contracts\TransportInterface;
use OddevenLeadRouting\DTO\Feed;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the transport for a feed, by its configured protocol.
 *
 * The mirror of {@see AuthProviderRegistry}, and the seam that keeps Web-to-Lead and
 * Web-to-Case from touching the dispatcher when they arrive: the worker asks for a
 * transport and calls `send()`, and never learns which protocol answered.
 */
final class TransportRegistry {

	/**
	 * Transports keyed by feed transport id.
	 *
	 * @var array<string, TransportInterface>
	 */
	private $transports = array();

	/**
	 * Register a transport under an id.
	 *
	 * @param string             $id        Transport id, matching the feeds table.
	 * @param TransportInterface $transport Transport to register.
	 * @return void
	 */
	public function add( string $id, TransportInterface $transport ): void {
		$this->transports[ $id ] = $transport;
	}

	/**
	 * Transport for a feed.
	 *
	 * @param Feed $feed Feed to deliver.
	 * @return TransportInterface|null Null when no transport handles the protocol.
	 */
	public function for_feed( Feed $feed ): ?TransportInterface {
		return $this->transports[ $feed->get_transport() ] ?? null;
	}

	/**
	 * Transport ids that currently have an implementation.
	 *
	 * @return array<int, string>
	 */
	public function ids(): array {
		return array_keys( $this->transports );
	}
}
