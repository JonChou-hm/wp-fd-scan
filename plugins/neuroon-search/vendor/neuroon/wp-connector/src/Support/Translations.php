<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

final class Translations {
	public static function load(): void {
		load_textdomain( 'neuroon-connector', dirname( __DIR__, 2 ) . '/languages/neuroon-connector-' . determine_locale() . '.mo' );
	}
}
