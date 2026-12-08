<?php

namespace Neuroon\Connector\Backfill;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Tracker\Decision;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\ChannelState;
use Neuroon\Connector\Transport\Scheduler;
use Neuroon\Connector\Transport\Sweeper;

defined( 'ABSPATH' ) || exit;

final class OrderHistory {
	public const HOOK   = 'nrn_connector_backfill_tick';
	public const OPTION = 'nrn_connector_backfill';

	public const IDLE      = 'idle';
	public const RUNNING   = 'running';
	public const WAITING   = 'waiting';
	public const PAUSED    = 'paused';
	public const STOPPED   = 'stopped';
	public const COMPLETED = 'completed';
	public const CANCELLED = 'cancelled';

	private const MONTHS       = 24;
	private const CHANNEL_WAIT = 900;

	private $connection;
	private $tracker;
	private $facts;
	private $pass;
	private $channel;
	private $scheduler;
	private $store;

	public function __construct( Connection $connection, Tracker $tracker, OrderFacts $facts, OrderPass $pass, ChannelState $channel, Scheduler $scheduler, HistoryState $store ) {
		$this->connection = $connection;
		$this->tracker    = $tracker;
		$this->facts      = $facts;
		$this->pass       = $pass;
		$this->channel    = $channel;
		$this->scheduler  = $scheduler;
		$this->store      = $store;
	}

	public function boot(): void {
		add_action( self::HOOK, array( $this, 'tick' ), 10, 0 );
		add_action( Sweeper::HOOK, array( $this, 'heal' ), 20, 0 );
		add_action( 'neuroon_connector_merchant_switch_changed', array( $this, 'on_switch_changed' ), 30, 1 );
		add_action( 'neuroon_connector_disconnecting', array( $this, 'cancel' ), 30, 0 );
	}

	public function state(): array {
		return $this->store->read();
	}

	public function progress(): float {
		$state = $this->state();
		if ( self::COMPLETED === $state['status'] ) {
			return 1.0;
		}
		if ( '' === $state['window_from'] || '' === $state['window_to'] ) {
			return 0.0;
		}
		$from  = strtotime( $state['window_from'] );
		$to    = strtotime( $state['window_to'] );
		$where = strtotime( $state['cursor_from'] );
		return $to > $from ? max( 0.0, min( 1.0, ( $where - $from ) / ( $to - $from ) ) ) : 0.0;
	}

	public function start( ?int $rate = null ): array {
		$state = $this->state();
		if ( $this->is_active( $state ) ) {
			return array(
				'status' => $state['status'],
				'reason' => 'already_running',
			);
		}
		$decision = $this->tracker->decide( $this->facts->placed() );
		if ( ! $decision->allowed() ) {
			return array(
				'status' => 'refused',
				'reason' => $decision->reason(),
			);
		}
		$now  = $this->store->now();
		$from = $now->modify( '-' . self::MONTHS . ' months' );
		$this->store->write(
			array_merge(
				HistoryState::blank(),
				array(
					'status'      => self::RUNNING,
					'shop_id'     => $this->connection->shop_id(),
					'rate'        => Pace::rate( $rate ),
					'window_from' => HistoryState::iso( $from ),
					'window_to'   => HistoryState::iso( $now ),
					'cursor_from' => HistoryState::iso( $from ),
					'started_at'  => HistoryState::iso( $now ),
				)
			)
		);
		$this->schedule( 0 );
		return array(
			'status' => self::RUNNING,
			'reason' => '',
		);
	}

	public function pause(): void {
		if ( $this->is_active( $this->state() ) ) {
			$this->store->write( array( 'status' => self::PAUSED ) );
			$this->scheduler->unschedule_all( self::HOOK );
		}
	}

	public function resume(): array {
		$state = $this->state();
		if ( ! in_array( $state['status'], array( self::PAUSED, self::STOPPED ), true ) ) {
			return array(
				'status' => $state['status'],
				'reason' => 'not_resumable',
			);
		}
		$decision = $this->tracker->decide( $this->facts->placed() );
		if ( ! $decision->allowed() ) {
			return array(
				'status' => self::STOPPED,
				'reason' => $decision->reason(),
			);
		}
		$this->store->write(
			array(
				'status' => self::RUNNING,
				'reason' => '',
				'delay'  => Pace::MIN_DELAY,
			)
		);
		$this->schedule( 0 );
		return array(
			'status' => self::RUNNING,
			'reason' => '',
		);
	}

	public function cancel(): void {
		$state = $this->state();
		if ( in_array( $state['status'], array( self::IDLE, self::COMPLETED, self::CANCELLED ), true ) ) {
			return;
		}
		$this->store->write( array( 'status' => self::CANCELLED ) );
		$this->scheduler->unschedule_all( self::HOOK );
	}

	public function on_switch_changed( $on ): void {
		if ( ! $on && $this->is_active( $this->state() ) ) {
			$this->stop( 'switch_off' );
		}
	}

	public function heal(): void {
		if ( $this->is_active( $this->state() ) && ! $this->scheduler->has( self::HOOK, array() ) ) {
			$this->schedule( 0 );
		}
	}

	public function tick(): void {
		$state = $this->state();
		if ( ! $this->is_active( $state ) ) {
			return;
		}
		$halt = $this->halt_reason( $state );
		if ( null !== $halt ) {
			$this->stop( $halt );
		} elseif ( $this->channel->is_paused() ) {
			$this->wait( Decision::CHANNEL_STOPPED, self::CHANNEL_WAIT, (int) $state['delay'] );
		} elseif ( $this->facts->backlog() > (int) $state['rate'] * Pace::BACKLOG_PER_RATE ) {
			$delay = Pace::backoff( (int) $state['delay'] );
			$this->wait( Decision::BACKLOG, $delay, $delay );
		} else {
			$this->run_pass( $state );
		}
	}

	private function halt_reason( array $state ): ?string {
		if ( $state['shop_id'] !== $this->connection->shop_id() ) {
			return 'shop_changed';
		}
		$decision = $this->tracker->decide( $this->facts->placed() );
		return $decision->allowed() ? null : $decision->reason();
	}

	private function run_pass( array $state ): void {
		$run     = $this->pass->sweep( $state, Pace::budget( (int) $state['rate'], Pace::interval() ) );
		$current = $this->state();
		if ( ! $this->is_active( $current ) ) {
			$this->store->write( $this->pass_progress( $current, $run ) );
			return;
		}
		$this->store->write(
			array_merge(
				$this->pass_progress( $current, $run ),
				array(
					'status' => $run['exhausted'] ? self::COMPLETED : self::RUNNING,
					'reason' => '',
					'delay'  => Pace::MIN_DELAY,
				)
			)
		);
		if ( $run['exhausted'] ) {
			$this->scheduler->unschedule_all( self::HOOK );
			return;
		}
		$this->schedule( Pace::interval() );
	}

	private function pass_progress( array $state, array $run ): array {
		return array(
			'cursor_from'  => HistoryState::iso( new \DateTimeImmutable( '@' . $run['cursor'] ) ),
			'cursor_after' => $run['after'],
			'scanned'      => (int) $state['scanned'] + $run['scanned'],
			'emitted'      => (int) $state['emitted'] + $run['emitted'],
		);
	}

	private function wait( string $reason, int $seconds, int $delay ): void {
		$this->store->write(
			array(
				'status' => self::WAITING,
				'reason' => $reason,
				'delay'  => $delay,
			)
		);
		$this->schedule( $seconds );
	}

	private function stop( string $reason ): void {
		$this->store->write(
			array(
				'status' => self::STOPPED,
				'reason' => $reason,
			)
		);
		$this->scheduler->unschedule_all( self::HOOK );
	}

	private function schedule( int $seconds ): void {
		$this->scheduler->unschedule_all( self::HOOK );
		$this->scheduler->schedule( $this->store->now()->getTimestamp() + $seconds, self::HOOK, array() );
	}

	private function is_active( array $state ): bool {
		return in_array( $state['status'], array( self::RUNNING, self::WAITING ), true );
	}
}
