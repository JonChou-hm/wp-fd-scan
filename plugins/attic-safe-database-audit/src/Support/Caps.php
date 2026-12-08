<?php
namespace Attic\Support;

defined( 'ABSPATH' ) || exit;

final class Caps {

	public static function manage(): string {
		return apply_filters( 'attic_manage_capability', 'manage_options' );
	}

	public static function current_user_can(): bool {
		return current_user_can( self::manage() );
	}
}
