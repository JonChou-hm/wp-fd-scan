<?php

namespace Neuroon\Connector\Identity;

defined( 'ABSPATH' ) || exit;

interface CookieJar {
	public function can_send(): bool;

	public function set( string $name, string $value, array $options ): void;
}
