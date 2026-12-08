<?php

namespace Neuroon\Connector\Connection;

use Neuroon\Connector\Support\Clock;

defined( 'ABSPATH' ) || exit;

final class ConnectionMigration {
	public const DB_VERSION = '1';

	private const LOCK         = 'nrn_connector_migrating';
	private const LOCK_SECONDS = 60;

	private $connection;
	private $clock;

	public function __construct( Connection $connection, Clock $clock ) {
		$this->connection = $connection;
		$this->clock      = $clock;
	}

	public function run(): bool {
		if ( version_compare( (string) get_option( 'nrn_connector_db_version', '0' ), self::DB_VERSION, '>=' ) ) {
			return false;
		}
		if ( ! $this->acquire() ) {
			return false;
		}
		try {
			$this->connection->import_legacy();
			add_option( 'nrn_connector_share_store_facts', false, '', false );
			update_option( 'nrn_connector_db_version', self::DB_VERSION, false );
		} finally {
			delete_option( self::LOCK );
		}
		return true;
	}

	private function acquire(): bool {
		$now = $this->clock->now()->getTimestamp();
		if ( add_option( self::LOCK, $now, '', false ) ) {
			return true;
		}
		if ( $now - (int) get_option( self::LOCK, 0 ) > self::LOCK_SECONDS ) {
			update_option( self::LOCK, $now, false );
			return true;
		}
		return false;
	}
}
