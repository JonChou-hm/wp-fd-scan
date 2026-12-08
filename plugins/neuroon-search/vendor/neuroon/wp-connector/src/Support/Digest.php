<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

final class Digest {
	public static function of( $value ): string {
		return hash( 'sha256', (string) wp_json_encode( $value ) );
	}
}
