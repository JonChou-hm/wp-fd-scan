<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\Capabilities\Capabilities;
use Neuroon\Connector\Consent\MerchantSwitch;
use Neuroon\Connector\Contracts\SchemaGuard;
use Neuroon\Connector\State\Fact;
use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\State\HoldKind;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Support\Digest;
use Neuroon\Connector\Tracker\FactDefinition;
use Neuroon\Connector\Tracker\FactRegistry;
use Neuroon\Connector\Tracker\Gates;

defined( 'ABSPATH' ) || exit;

final class Deliverer {
	private const LAST_DELIVERY            = 'nrn_connector_last_delivery';
	private const CAPABILITY_BOUNCE_LIMIT = 5;

	private $facts;
	private $sender;
	private $guard;
	private $merchant;
	private $capabilities;
	private $channel;
	private $client;
	private $scheduler;
	private $clock;
	private $gates;
	private $current_delivery;

	public function __construct( FactRegistry $facts, Sender $sender, SchemaGuard $guard, MerchantSwitch $merchant, Capabilities $capabilities, ChannelState $channel, Client $client, Scheduler $scheduler, Clock $clock, ?Gates $gates = null ) {
		$this->facts        = $facts;
		$this->sender       = $sender;
		$this->guard        = $guard;
		$this->merchant     = $merchant;
		$this->capabilities = $capabilities;
		$this->channel      = $channel;
		$this->client       = $client;
		$this->scheduler    = $scheduler;
		$this->clock        = $clock;
		$this->gates        = null === $gates ? Gates::standard() : $gates;
	}

	public function boot(): void {
		add_action( Client::HOOK, array( $this, 'handle' ), 10, 2 );
		add_action( 'neuroon_connector_capabilities_refreshed', array( $this, 'on_capabilities_refreshed' ) );
		add_action( 'neuroon_connector_merchant_switch_changed', array( $this, 'on_switch_changed' ) );
		add_action( 'neuroon_connector_disconnecting', array( $this, 'on_disconnecting' ), 20 );
	}

	public function handle( $type, $ref ): void {
		$this->deliver( (string) $type, (string) $ref );
	}

	public function deliver( string $type, string $ref, ?int $timeout = null ): void {
		$previous_delivery      = $this->current_delivery;
		$this->current_delivery = array( 'type' => $type, 'ref' => $ref );
		try {
			$fact = $this->facts->definition( $type );
			if ( null === $fact || $this->channel->is_paused() ) {
				return;
			}
			KindRules::expire_open( $fact, $this->clock->now() );
			$states = $fact->states();
			if ( Fact::QUEUED !== $states->state( $ref ) ) {
				return;
			}
			if ( $this->gates->needs_merchant_switch( $fact->kind() ) && ! $this->merchant->is_on() ) {
				$this->hold( $fact, $ref, HoldKind::CONSENT, 'switch_off' );
				return;
			}
			$payload = $fact->payload( $ref );
			if ( null === $payload ) {
				$states->mark_failed( $ref, 'source_missing' );
				return;
			}
			$route   = $fact->route( $ref );
			$invalid = $this->guard->validate( $route->contract(), $payload );
			if ( null !== $invalid ) {
				$states->mark_failed( $ref, $invalid );
				return;
			}
			$key = KindRules::idempotency_key( $type, $ref );
			$this->apply( $fact, $ref, null === $timeout ? $this->sender->send( $route, $payload, $ref, $key ) : $this->sender->send( $route, $payload, $ref, $key, $timeout ), Digest::of( $payload ) );
		} finally {
			$this->current_delivery = $previous_delivery;
		}
	}

	public function on_capabilities_refreshed(): void {
		foreach ( $this->facts->all() as $type => $fact ) {
			if ( false === $this->capabilities->fact_allowed( $type ) ) {
				continue;
			}
			$this->requeue_held( $fact, HoldKind::CAPABILITY );
		}
	}

	public function on_switch_changed( $on ): void {
		foreach ( $this->facts->all() as $fact ) {
			if ( ! $this->gates->needs_merchant_switch( $fact->kind() ) ) {
				continue;
			}
			if ( $on ) {
				$this->requeue_held( $fact, HoldKind::CONSENT );
				continue;
			}
			$fact->states()->hold_all_queued( HoldKind::CONSENT, 'switch_off' );
		}
	}

	public function on_disconnecting(): void {
		$this->scheduler->unschedule_all( Client::HOOK );
		$this->scheduler->unschedule_all( Capabilities::REFRESH_HOOK );
		foreach ( $this->facts->all() as $fact ) {
			$fact->states()->forget_all();
		}
		$this->capabilities->invalidate();
		$this->channel->clear();
	}

	private function requeue_held( FactDefinition $fact, string $kind ): void {
		$states   = $fact->states();
		$previous = null;
		$refs     = $states->held_refs( $kind );
		while ( array() !== $refs && $refs !== $previous ) {
			foreach ( $refs as $ref ) {
				$states->requeue( $ref, HoldKind::CAPABILITY === $kind );
				$from_own_delivery = array( 'type' => $fact->type(), 'ref' => $ref ) === $this->current_delivery;
				$this->client->send( $fact->type(), $ref, 0, $from_own_delivery );
			}
			$previous = $refs;
			$refs     = $states->held_refs( $kind );
		}
	}

	private function apply( FactDefinition $fact, string $ref, Outcome $outcome, string $digest ): void {
		$states = $fact->states();
		switch ( $outcome->kind() ) {
			case Outcome::SENT:
				$states->mark_sent( $ref, $digest );
				break;
			case Outcome::RETRY:
				$this->retry( $fact, $states, $ref, $outcome, $digest );
				break;
			case Outcome::FAILED:
				$states->mark_failed( $ref, $outcome->reason(), $digest );
				break;
			case Outcome::STOP_CHANNEL:
				$this->channel->stop( $outcome );
				break;
			case Outcome::HOLD_CAPABILITY:
				$this->hold_for_capability( $fact, $ref, $outcome, $digest );
				break;
			case Outcome::HOLD_CONSENT:
				$this->hold( $fact, $ref, HoldKind::CONSENT, $outcome->reason(), $digest );
				if ( $this->gates->needs_merchant_switch( $fact->kind() ) ) {
					$this->merchant->reaffirm();
				}
				break;
			default:
				$this->hold( $fact, $ref, HoldKind::UNKNOWN, $outcome->reason(), $digest );
		}
		update_option(
			self::LAST_DELIVERY,
			array(
				'type'    => $fact->type(),
				'ref'     => $ref,
				'at'      => $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ),
				'outcome' => $outcome->kind(),
				'reason'  => $outcome->reason(),
			),
			false
		);
	}

	private function hold_for_capability( FactDefinition $fact, string $ref, Outcome $outcome, string $digest ): void {
		$states = $fact->states();
		if ( KindRules::holds_become_failed( $fact->kind() ) ) {
			$this->hold( $fact, $ref, HoldKind::CAPABILITY, $outcome->reason(), $digest );
			return;
		}
		if ( $states->bump_attempts( $ref, $digest ) >= self::CAPABILITY_BOUNCE_LIMIT ) {
			$states->mark_failed( $ref, 'capability_bounced:' . $outcome->reason(), $digest );
			return;
		}
		$states->mark_held( $ref, HoldKind::CAPABILITY, $outcome->reason(), $digest );
		$this->capabilities->invalidate();
		$this->capabilities->schedule_refresh();
	}

	private function hold( FactDefinition $fact, string $ref, string $kind, string $reason, ?string $digest = null ): void {
		$states = $fact->states();
		if ( KindRules::holds_become_failed( $fact->kind() ) ) {
			$states->mark_failed( $ref, substr( $kind . ':' . $reason, 0, 120 ), $digest );
			return;
		}
		$states->mark_held( $ref, $kind, $reason, $digest );
	}

	private function retry( FactDefinition $fact, FactStateStore $states, string $ref, Outcome $outcome, string $digest ): void {
		$delay = Policy::retry_delay( $states->bump_attempts( $ref, $digest ) );
		if ( null === $delay ) {
			$states->mark_failed( $ref, 'retries_exhausted:' . $outcome->reason(), $digest );
			return;
		}
		$this->scheduler->schedule(
			$this->clock->now()->getTimestamp() + $delay,
			Client::HOOK,
			array(
				'type' => $fact->type(),
				'ref'  => $ref,
			)
		);
	}
}
