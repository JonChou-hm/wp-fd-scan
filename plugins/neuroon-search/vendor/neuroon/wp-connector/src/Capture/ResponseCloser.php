<?php

namespace Neuroon\Connector\Capture;

defined( 'ABSPATH' ) || exit;

interface ResponseCloser {
	public function close(): bool;
}
