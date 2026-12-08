<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

final class SystemClock implements Clock {
	public function now(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
	}
}
