<?php

namespace Neuroon\Connector\Transport;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Support\Clock;

defined( 'ABSPATH' ) || exit;

final class ChannelState {
	private const OPTION = 'nrn_connector_channel';

	private $connection;
	private $clock;

	public function __construct( Connection $connection, Clock $clock ) {
		$this->connection = $connection;
		$this->clock      = $clock;
	}

	public function stop( Outcome $outcome ): void {
		update_option(
			self::OPTION,
			array(
				'reason'   => $outcome->reason(),
				'status'   => $outcome->status(),
				'since'    => $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ),
				'shop_id'  => $this->connection->shop_id(),
				'key_hash' => $this->key_hash(),
			),
			false
		);
	}

	public function is_stopped(): bool {
		$state = get_option( self::OPTION, null );
		return is_array( $state ) && $state['shop_id'] === $this->connection->shop_id() && $state['key_hash'] === $this->key_hash();
	}

	public function is_paused(): bool {
		return $this->is_stopped() || $this->connection->site_url_changed();
	}

	public function has_resumed(): bool {
		return is_array( get_option( self::OPTION, null ) ) && ! $this->is_stopped();
	}

	public function reason(): ?string {
		$state = get_option( self::OPTION, null );
		return $this->is_stopped() ? (string) $state['reason'] : null;
	}

	public function clear(): void {
		delete_option( self::OPTION );
	}

	private function key_hash(): string {
		return hash( 'sha256', $this->connection->api_key() );
	}
}
