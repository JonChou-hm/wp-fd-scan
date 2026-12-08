<?php

namespace Neuroon\Connector\Capture;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\State\Fact;
use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\Store\PendingFacts;
use Neuroon\Connector\Tracker\FactDefinition;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\Route;
use Neuroon\Connector\Transport\Routes;

defined( 'ABSPATH' ) || exit;

final class EnrollmentFact implements FactDefinition {
	public const TYPE = 'capture.enrollment';
	public const KIND = 'capture';

	private $pending;
	private $connection;
	private $states;

	public function __construct( PendingFacts $pending, Connection $connection, FactStateStore $states ) {
		$this->pending    = $pending;
		$this->connection = $connection;
		$this->states     = $states;
	}

	public function type(): string {
		return self::TYPE;
	}

	public function kind(): string {
		return self::KIND;
	}

	public function route( string $ref ): Route {
		return Routes::fact( self::TYPE );
	}

	public function states(): FactStateStore {
		return $this->states;
	}

	public function payload( string $ref ): ?array {
		$row = $this->pending->find( self::TYPE, $ref, $this->connection->shop_id() );
		if ( null === $row || Fact::QUEUED !== $row['state'] ) {
			return null;
		}
		return $row['payload'];
	}

	public function register_hooks( Tracker $tracker ): void {
	}
}
