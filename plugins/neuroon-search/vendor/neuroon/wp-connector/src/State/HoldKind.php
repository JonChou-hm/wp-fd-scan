<?php

namespace Neuroon\Connector\State;

defined( 'ABSPATH' ) || exit;

final class HoldKind {
	public const CAPABILITY = 'capability';
	public const CONSENT    = 'consent';
	public const UNKNOWN    = 'unknown';
}
