<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\Store\PendingFacts;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Tracker\FactRegistry;

defined( 'ABSPATH' ) || exit;

final class Sweeper {
	public const HOOK = 'nrn_connector_sweep';

	private const INTERVAL  = 3600;
	private const BATCH     = 50;
	private const MAX_PAGES = 20;
	private const MAX_KICKS = 500;
	private const KEEP_DAYS = 30;

	private $facts;
	private $pending;
	private $client;
	private $scheduler;
	private $clock;
	private $connection;
	private $channel;

	public function __construct( FactRegistry $facts, PendingFacts $pending, Client $client, Scheduler $scheduler, Clock $clock, Connection $connection, ChannelState $channel ) {
		$this->facts      = $facts;
		$this->pending    = $pending;
		$this->client     = $client;
		$this->scheduler  = $scheduler;
		$this->clock      = $clock;
		$this->connection = $connection;
		$this->channel    = $channel;
	}

	public function boot(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'ensure_scheduled' ), 20 );
	}

	public function ensure_scheduled(): void {
		if ( $this->channel->has_resumed() ) {
			$this->channel->clear();
			$this->scheduler->unschedule_all( self::HOOK );
			$this->scheduler->schedule( $this->clock->now()->getTimestamp(), self::HOOK, array() );
			return;
		}
		if ( ! $this->scheduler->has( self::HOOK, array() ) ) {
			$this->scheduler->schedule( $this->clock->now()->getTimestamp() + self::INTERVAL, self::HOOK, array() );
		}
	}

	public function run(): void {
		$now = $this->clock->now();
		if ( $this->connection->is_connected() ) {
			foreach ( $this->facts->all() as $type => $fact ) {
				$fact->states()->expire_held( $now );
				KindRules::expire_open( $fact, $now );
				$this->kick_queued( $type, $fact->states() );
			}
		}
		$this->pending->purge_failed( $now->modify( '-' . self::KEEP_DAYS . ' days' ) );
		$this->scheduler->unschedule_all( self::HOOK );
		$this->scheduler->schedule( $now->getTimestamp() + self::INTERVAL, self::HOOK, array() );
	}

	private function kick_queued( string $type, FactStateStore $states ): void {
		$kicks = 0;
		for ( $page = 0; $page < self::MAX_PAGES && $kicks < self::MAX_KICKS; $page++ ) {
			$refs = $states->queued_refs( self::BATCH, $page * self::BATCH );
			foreach ( $refs as $ref ) {
				$kicks += $this->client->send( $type, $ref ) ? 1 : 0;
			}
			if ( count( $refs ) < self::BATCH ) {
				return;
			}
		}
	}
}
