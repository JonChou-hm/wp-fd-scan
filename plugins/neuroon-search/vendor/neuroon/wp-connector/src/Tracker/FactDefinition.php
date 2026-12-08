<?php

namespace Neuroon\Connector\Tracker;

use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\Transport\Route;

defined( 'ABSPATH' ) || exit;

interface FactDefinition {
	public function type(): string;

	public function kind(): string;

	public function route( string $ref ): Route;

	public function states(): FactStateStore;

	public function payload( string $ref ): ?array;

	public function register_hooks( Tracker $tracker ): void;
}
