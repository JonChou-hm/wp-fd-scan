<?php

namespace Neuroon\Connector\Reconciliation;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Consent\MerchantSwitch;
use Neuroon\Connector\Contracts\SchemaGuard;
use Neuroon\Connector\Orders\OrderGateway;
use Neuroon\Connector\State\Fact;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Tracker\Decision;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\ChannelState;
use Neuroon\Connector\Transport\Outcome;
use Neuroon\Connector\Transport\Policy;
use Neuroon\Connector\Transport\Routes;
use Neuroon\Connector\Transport\Scheduler;
use Neuroon\Connector\Transport\Sender;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class Reconciler {
	public const HOOK = 'nrn_connector_daily_reconciliation';

	private const MAX_PER_LIST = 5000;
	private const LISTED_CAP   = 20000;
	private const LAST         = 'nrn_connector_last_reconciliation';
	private const ATTEMPTS     = 'nrn_connector_reconciliation_attempts';
	private const CONTRACT     = 'plugin-daily-reconciliation.v1.json';

	private $orders;
	private $connection;
	private $tracker;
	private $sender;
	private $guard;
	private $channel;
	private $scheduler;
	private $merchant;
	private $clock;

	public function __construct( OrderGateway $orders, Connection $connection, Tracker $tracker, Sender $sender, SchemaGuard $guard, ChannelState $channel, Scheduler $scheduler, MerchantSwitch $merchant, Clock $clock ) {
		$this->orders     = $orders;
		$this->connection = $connection;
		$this->tracker    = $tracker;
		$this->sender     = $sender;
		$this->guard      = $guard;
		$this->channel    = $channel;
		$this->scheduler  = $scheduler;
		$this->merchant   = $merchant;
		$this->clock      = $clock;
	}

	public function boot(): void {
		add_action( self::HOOK, array( $this, 'run' ), 10, 2 );
		add_action( 'init', array( $this, 'ensure_scheduled' ), 21 );
	}

	public function ensure_scheduled(): void {
		if ( ! $this->connection->is_connected() ) {
			return;
		}
		$next = Window::next_run( $this->clock->now(), wp_timezone() );
		$args = $this->args( Window::for_run( $next ), 1 );
		if ( ! $this->scheduler->has( self::HOOK, $args ) ) {
			$this->scheduler->schedule( $next->getTimestamp(), self::HOOK, $args );
		}
	}

	public function run( $window_end, $part = 1 ): void {
		$end = \DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i:s\Z', (string) $window_end, new \DateTimeZone( 'UTC' ) );
		if ( false === $end ) {
			return;
		}
		$window = Window::ending_at( $end );
		$reason = $this->blocked();
		if ( '' !== $reason ) {
			$this->record( $window, (int) $part, 'skipped', $reason );
			return;
		}
		$lists   = $this->lists( $window );
		$parts   = $this->parts( $lists );
		$part    = max( 1, min( (int) $part, $parts ) );
		$payload = $this->body( $window, $lists, $part, $parts );
		$invalid = $this->guard->validate( self::CONTRACT, $payload );
		if ( null !== $invalid ) {
			$this->record( $window, $part, 'failed', $invalid );
			return;
		}
		$outcome = $this->sender->send( Routes::reconciliation(), $payload, '', 'reconciliation:' . $window->iso_start() . ':' . $part );
		$this->apply( $outcome, $window, $part, $parts );
	}

	private function blocked(): string {
		if ( $this->channel->is_paused() ) {
			return Decision::CHANNEL_STOPPED;
		}
		$decision = $this->tracker->decide_type( 'order.placed', 'base' );
		return $decision->allowed() ? '' : $decision->reason();
	}

	private function lists( Window $window ): array {
		$shop        = $this->connection->shop_id();
		$meta        = static function ( string $state ) use ( $shop ) {
			return array(
				'_nrn_fact_state' => $state,
				'_nrn_fact_shop'  => $shop,
			);
		};
		$accepted    = $this->merchant->accepted_at();
		$emitted_far = null === $accepted ? $window->end() : new \DateTimeImmutable( $accepted, new \DateTimeZone( 'UTC' ) );
		$emitted_at  = $emitted_far > $window->start() ? $emitted_far : $window->start();
		return array(
			'emitted' => $this->orders->created_between( $emitted_at, $window->end(), $meta( Fact::SENT ), self::LISTED_CAP ),
			'held'    => $this->orders->created_between( $window->start(), $window->end(), $meta( Fact::HELD ), self::LISTED_CAP ),
			'failed'  => $this->orders->created_between( $window->start(), $window->end(), $meta( Fact::FAILED ), self::LISTED_CAP ),
		);
	}

	private function parts( array $lists ): int {
		$parts = 1;
		foreach ( $lists as $list ) {
			$parts = max( $parts, (int) ceil( count( $list ) / self::MAX_PER_LIST ) );
		}
		return $parts;
	}

	private function body( Window $window, array $lists, int $part, int $parts ): array {
		$offset = ( $part - 1 ) * self::MAX_PER_LIST;
		return array(
			'contract'    => 'plugin-daily-reconciliation/1',
			'windowStart' => $window->iso_start(),
			'windowEnd'   => $window->iso_end(),
			'part'        => $part,
			'parts'       => $parts,
			'emitted'     => array_slice( $lists['emitted'], $offset, self::MAX_PER_LIST ),
			'held'        => array_slice( $lists['held'], $offset, self::MAX_PER_LIST ),
			'failed'      => array_slice( $lists['failed'], $offset, self::MAX_PER_LIST ),
			'producer'    => array(
				'connector' => Version::CURRENT,
				'plugin'    => 'neuroon-connector',
			),
		);
	}

	private function apply( Outcome $outcome, Window $window, int $part, int $parts ): void {
		switch ( $outcome->kind() ) {
			case Outcome::SENT:
				$this->forget_attempts( $this->attempt_key( $window, $part ) );
				$this->record( $window, $part, 'sent', '' );
				if ( $part < $parts ) {
					$this->scheduler->schedule( $this->clock->now()->getTimestamp(), self::HOOK, $this->args( $window, $part + 1 ) );
				}
				break;
			case Outcome::RETRY:
				$this->retry( $outcome, $window, $part );
				break;
			case Outcome::STOP_CHANNEL:
				$this->channel->stop( $outcome );
				$this->record( $window, $part, 'stopped', $outcome->reason() );
				break;
			default:
				$this->forget_attempts( $this->attempt_key( $window, $part ) );
				$this->record( $window, $part, 'failed', $outcome->reason() );
		}
	}

	private function retry( Outcome $outcome, Window $window, int $part ): void {
		$key      = $this->attempt_key( $window, $part );
		$attempts = $this->attempts_of( $key ) + 1;
		$delay    = Policy::retry_delay( $attempts );
		if ( null === $delay ) {
			$this->forget_attempts( $key );
			$this->record( $window, $part, 'failed', 'retries_exhausted:' . $outcome->reason() );
			return;
		}
		$this->remember_attempts( $key, $attempts );
		$this->scheduler->schedule( $this->clock->now()->getTimestamp() + $delay, self::HOOK, $this->args( $window, $part ) );
		$this->record( $window, $part, 'retry', $outcome->reason() );
	}

	private function attempt_key( Window $window, int $part ): string {
		return $window->iso_end() . '|' . $part;
	}

	private function attempts_of( string $key ): int {
		$stored = $this->stored_attempts();
		return isset( $stored[ $key ] ) ? (int) $stored[ $key ] : 0;
	}

	private function remember_attempts( string $key, int $attempts ): void {
		$stored         = $this->stored_attempts();
		$stored[ $key ] = $attempts;
		update_option( self::ATTEMPTS, $stored, false );
	}

	private function forget_attempts( string $key ): void {
		$stored = $this->stored_attempts();
		unset( $stored[ $key ] );
		if ( array() === $stored ) {
			delete_option( self::ATTEMPTS );
			return;
		}
		update_option( self::ATTEMPTS, $stored, false );
	}

	private function stored_attempts(): array {
		$stored = get_option( self::ATTEMPTS, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		if ( array( 'key', 'n' ) === array_keys( $stored ) ) {
			return array( (string) $stored['key'] => (int) $stored['n'] );
		}
		return $stored;
	}

	private function args( Window $window, int $part ): array {
		return array(
			'window_end' => $window->iso_end(),
			'part'       => $part,
		);
	}

	private function record( Window $window, int $part, string $outcome, string $reason ): void {
		update_option(
			self::LAST,
			array(
				'window_end' => $window->iso_end(),
				'part'       => $part,
				'outcome'    => $outcome,
				'reason'     => $reason,
				'at'         => $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ),
			),
			false
		);
	}
}
