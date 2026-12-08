<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

interface ResponseHeaders {
	public function send( string $line ): void;

	public function status( int $code ): void;
}
