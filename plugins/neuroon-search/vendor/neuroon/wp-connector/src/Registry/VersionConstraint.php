<?php

namespace Neuroon\Connector\Registry;

defined( 'ABSPATH' ) || exit;

final class VersionConstraint {
	public static function satisfies( string $constraint, string $version ): bool {
		$constraint = trim( $constraint );
		if ( '' === $constraint || '*' === $constraint ) {
			return true;
		}
		if ( 0 === strpos( $constraint, '^' ) ) {
			$base  = substr( $constraint, 1 );
			$major = (int) explode( '.', $base )[0];
			return version_compare( $version, self::pad( $base ), '>=' ) && version_compare( $version, ( $major + 1 ) . '.0.0', '<' );
		}
		if ( 0 === strpos( $constraint, '>=' ) ) {
			return version_compare( $version, self::pad( substr( $constraint, 2 ) ), '>=' );
		}
		return version_compare( $version, self::pad( $constraint ), '==' );
	}

	private static function pad( string $version ): string {
		$parts = explode( '.', $version );
		while ( count( $parts ) < 3 ) {
			$parts[] = '0';
		}
		return implode( '.', $parts );
	}
}
