<?php

namespace Neuroon\Connector\State;

defined( 'ABSPATH' ) || exit;

interface ExpiresOpenFacts {
	public function expire_open( \DateTimeImmutable $created_before ): int;
}
