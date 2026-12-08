<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

interface Clock {
	public function now(): \DateTimeImmutable;
}
