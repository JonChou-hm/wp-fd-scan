<?php

namespace Neuroon\Connector\Capabilities;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Transport\Outcome;
use Neuroon\Connector\Transport\Policy;
use Neuroon\Connector\Transport\Routes;
use Neuroon\Connector\Transport\Scheduler;
use Neuroon\Connector\Transport\Sender;

defined( 'ABSPATH' ) || exit;

final class Capabilities {
	public const REFRESH_HOOK = 'nrn_connector_refresh_capabilities';

	private const TRANSIENT_PREFIX = 'nrn_connector_caps_';
	private const FRESH_PREFIX     = 'nrn_connector_caps_fresh_';
	private const FRESH_SECONDS    = 60;
	private const ERROR_OPTION     = 'nrn_connector_caps_error';
	private const TIMEOUT          = 8;

	private $connection;
	private $sender;
	private $clock;
	private $scheduler;

	public function __construct( Connection $connection, Sender $sender, Clock $clock, Scheduler $scheduler ) {
		$this->connection = $connection;
		$this->sender     = $sender;
		$this->clock      = $clock;
		$this->scheduler  = $scheduler;
	}

	public function boot(): void {
		add_action( self::REFRESH_HOOK, array( $this, 'refresh' ) );
		add_action( 'neuroon_connector_disconnecting', array( $this, 'on_disconnecting' ) );
	}

	public function on_disconnecting( $shop_id ): void {
		delete_transient( self::TRANSIENT_PREFIX . $shop_id );
		delete_transient( self::FRESH_PREFIX . $shop_id );
		delete_option( self::ERROR_OPTION );
	}

	public function get(): ?Verdicts {
		$cached = get_transient( $this->key() );
		if ( ! is_array( $cached ) ) {
			return null;
		}
		try {
			return Verdicts::from_array( $cached );
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
	}

	public function has( string $capability ): bool {
		$verdicts = $this->cached();
		if ( null === $verdicts ) {
			return false;
		}
		$row = $verdicts->capability( $capability );
		return null !== $row && $row['allowed'];
	}

	public function capability_allowed( string $capability ): ?bool {
		$verdicts = $this->cached();
		if ( null === $verdicts ) {
			return null;
		}
		$row = $verdicts->capability( $capability );
		return null === $row ? null : $row['allowed'];
	}

	public function fact_allowed( string $type ): ?bool {
		$verdicts = $this->cached();
		if ( null === $verdicts ) {
			return null;
		}
		$row = $verdicts->fact( $type );
		return null === $row ? null : $row['allowed'];
	}

	public function min_version(): ?string {
		$verdicts = $this->get();
		return null === $verdicts ? null : $verdicts->min_version();
	}

	public function refresh_if_stale(): ?Verdicts {
		if ( false !== get_transient( $this->fresh_key() ) ) {
			return $this->get();
		}
		return $this->refresh();
	}

	public function refresh(): ?Verdicts {
		if ( ! $this->connection->is_connected() ) {
			return null;
		}
		set_transient( $this->fresh_key(), '1', self::FRESH_SECONDS );
		$response = $this->sender->send_raw( Routes::capabilities(), null, '', '', self::TIMEOUT );
		$outcome  = Policy::classify( $response );
		if ( Outcome::SENT !== $outcome->kind() || null === $response->body() ) {
			update_option( self::ERROR_OPTION, '' !== $outcome->reason() ? $outcome->reason() : 'malformed', false );
			return null;
		}
		try {
			$now      = $this->clock->now();
			$verdicts = Verdicts::from_body( $response->body(), $now );
		} catch ( \InvalidArgumentException $e ) {
			update_option( self::ERROR_OPTION, 'malformed', false );
			return null;
		}
		set_transient( $this->key(), $verdicts->to_array(), $verdicts->ttl_seconds( $now ) );
		delete_option( self::ERROR_OPTION );
		do_action( 'neuroon_connector_capabilities_refreshed', $verdicts );
		return $verdicts;
	}

	public function schedule_refresh(): void {
		if ( $this->connection->is_connected() && ! $this->scheduler->has( self::REFRESH_HOOK, array() ) ) {
			$this->scheduler->schedule( $this->clock->now()->getTimestamp(), self::REFRESH_HOOK, array() );
		}
	}

	public function invalidate(): void {
		delete_transient( $this->key() );
		delete_transient( $this->fresh_key() );
	}

	public function last_error(): string {
		return (string) get_option( self::ERROR_OPTION, '' );
	}

	private function cached(): ?Verdicts {
		$verdicts = $this->get();
		if ( null === $verdicts ) {
			$this->schedule_refresh();
		}
		return $verdicts;
	}

	private function key(): string {
		return self::TRANSIENT_PREFIX . $this->connection->shop_id();
	}

	private function fresh_key(): string {
		return self::FRESH_PREFIX . $this->connection->shop_id();
	}
}
