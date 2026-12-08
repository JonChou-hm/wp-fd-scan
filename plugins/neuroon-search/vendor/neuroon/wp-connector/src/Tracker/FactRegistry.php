<?php

namespace Neuroon\Connector\Tracker;

defined( 'ABSPATH' ) || exit;

final class FactRegistry {
	private $facts = array();

	public function register( FactDefinition $fact ): void {
		$this->facts[ $fact->type() ] = $fact;
	}

	public function definition( string $type ): ?FactDefinition {
		return $this->facts[ $type ] ?? null;
	}

	public function all(): array {
		return $this->facts;
	}
}
