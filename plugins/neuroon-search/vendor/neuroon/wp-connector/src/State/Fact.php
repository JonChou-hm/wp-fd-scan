<?php

namespace Neuroon\Connector\State;

defined( 'ABSPATH' ) || exit;

final class Fact {
	public const QUEUED = 'encolado';
	public const SENT   = 'enviado';
	public const FAILED = 'fallido';
	public const HELD   = 'retenido';
}
