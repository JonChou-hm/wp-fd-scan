<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\State\Fact;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Tracker\FactRegistry;

defined( 'ABSPATH' ) || exit;

final class Client {
	public const HOOK = 'nrn_connector_deliver_fact';

	private $facts;
	private $scheduler;
	private $clock;

	public function __construct( FactRegistry $facts, Scheduler $scheduler, Clock $clock ) {
		$this->facts     = $facts;
		$this->scheduler = $scheduler;
		$this->clock     = $clock;
	}

	public function send( string $type, string $ref, int $delay = 0, bool $from_own_delivery = false ): bool {
		$fact = $this->facts->definition( $type );
		if ( null === $fact ) {
			throw new \InvalidArgumentException( 'unknown fact type ' . esc_html( $type ) );
		}
		$state = $fact->states()->state( $ref );
		if ( in_array( $state, array( Fact::SENT, Fact::FAILED, Fact::HELD ), true ) ) {
			return false;
		}
		if ( null === $state ) {
			$fact->states()->mark_queued( $ref );
		}
		$args = array(
			'type' => $type,
			'ref'  => $ref,
		);
		$scheduled = $from_own_delivery ? $this->scheduler->has_pending( self::HOOK, $args ) : $this->scheduler->has( self::HOOK, $args );
		if ( $scheduled ) {
			return false;
		}
		$this->scheduler->schedule( $this->clock->now()->getTimestamp() + $delay, self::HOOK, $args );
		return true;
	}
}
