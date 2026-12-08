<?php

namespace Neuroon\Connector\Lifecycle;

defined( 'ABSPATH' ) || exit;

interface PluginCatalog {
	public function installed(): array;

	public function active(): array;
}
