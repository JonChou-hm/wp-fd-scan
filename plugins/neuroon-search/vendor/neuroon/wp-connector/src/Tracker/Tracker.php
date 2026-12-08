<?php

namespace Neuroon\Connector\Tracker;

use Neuroon\Connector\Capabilities\Capabilities;
use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Consent\MerchantSwitch;
use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\Transport\Client;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class Tracker {
	private $facts;
	private $connection;
	private $merchant;
	private $capabilities;
	private $registry;
	private $client;
	private $gates;
	private $booted = false;
	private $hooked = array();

	public function __construct( FactRegistry $facts, Connection $connection, MerchantSwitch $merchant, Capabilities $capabilities, Registry $registry, Client $client, ?Gates $gates = null ) {
		$this->facts        = $facts;
		$this->connection   = $connection;
		$this->merchant     = $merchant;
		$this->capabilities = $capabilities;
		$this->registry     = $registry;
		$this->client       = $client;
		$this->gates        = null === $gates ? Gates::standard() : $gates;
	}

	public function register( FactDefinition $fact ): void {
		$this->gates->for_kind( $fact->kind() );
		$this->facts->register( $fact );
		if ( $this->booted ) {
			$this->hook( $fact );
		}
	}

	public function definition( string $type ): ?FactDefinition {
		return $this->facts->definition( $type );
	}

	public function boot(): void {
		$this->booted = true;
		foreach ( $this->facts->all() as $fact ) {
			$this->hook( $fact );
		}
	}

	public function decide( FactDefinition $fact ): Decision {
		return $this->decide_type( $fact->type(), $fact->kind() );
	}

	public function decide_type( string $type, string $kind ): Decision {
		foreach ( $this->gates->for_kind( $kind ) as $gate ) {
			$reason = $this->refusal( $gate, $type, $kind );
			if ( null !== $reason ) {
				return Decision::deny( $reason );
			}
		}
		return Decision::allow();
	}

	public function enqueue( FactDefinition $fact, string $ref, int $delay = 0 ): Decision {
		$decision = $this->decide( $fact );
		if ( $decision->allowed() ) {
			$this->client->send( $fact->type(), $ref, $delay );
		}
		return $decision;
	}

	private function refusal( string $gate, string $type, string $kind ): ?string {
		switch ( $gate ) {
			case Gates::CONNECTED:
				return $this->connection->is_connected() ? null : Decision::NOT_CONNECTED;
			case Gates::SWITCH_ON:
				$standing = $this->merchant->standing();
				if ( 'off' === $standing ) {
					return Decision::SWITCH_OFF;
				}
				return 'shop_changed' === $standing ? Decision::SHOP_CHANGED : null;
			case Gates::MIN_VERSION:
				$minimum = $this->capabilities->min_version();
				return null !== $minimum && version_compare( Version::CURRENT, $minimum, '<' ) ? Decision::MIN_VERSION : null;
			case Gates::VERDICT:
				$capability = $this->gates->verdict_capability( $kind );
				$allowed    = null === $capability ? $this->capabilities->fact_allowed( $type ) : $this->capabilities->capability_allowed( $capability );
				return false === $allowed ? Decision::CAPABILITY_DENIED : null;
			default:
				return array() === $this->registry->declares( $type ) ? Decision::NOT_DECLARED : null;
		}
	}

	private function hook( FactDefinition $fact ): void {
		if ( isset( $this->hooked[ $fact->type() ] ) ) {
			return;
		}
		$this->hooked[ $fact->type() ] = true;
		$fact->register_hooks( $this );
	}
}
