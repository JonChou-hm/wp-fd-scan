<?php

namespace Neuroon\Connector\Lifecycle;

defined( 'ABSPATH' ) || exit;

interface Cleaner {
	public function wipe(): void;
}
