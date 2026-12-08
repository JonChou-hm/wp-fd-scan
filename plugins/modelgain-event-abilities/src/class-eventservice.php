<?php
/**
 * Canonical event service.
 *
 * @package ModelGainEventAbilities
 */

namespace ModelGain\WordPress\EventAbilities;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps ability callbacks independent from provider-specific APIs.
 */
final class EventService {
	/**
	 * TEC provider.
	 *
	 * @var TecProvider
	 */
	private $provider;

	/**
	 * Constructor.
	 *
	 * @param TecProvider $provider Provider adapter.
	 */
	public function __construct( TecProvider $provider ) {
		$this->provider = $provider;
	}

	/**
	 * Provider adapter.
	 *
	 * @return TecProvider
	 */
	public function provider() {
		return $this->provider;
	}

	/**
	 * Search events.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function search( array $input ) {
		return $this->provider->search_events( $input );
	}

	/**
	 * Get event.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get( array $input ) {
		return $this->provider->get_event( absint( $input['id'] ) );
	}

	/**
	 * Get upcoming events.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function upcoming( array $input ) {
		return $this->provider->upcoming_events( $input );
	}

	/**
	 * Update event.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function update( array $input ) {
		return $this->provider->update_event( $input );
	}
}
