<?php

namespace GTLSS\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sanitization {

	/**
	 * Clamp bulk batch size to a safe range (1–10).
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	public static function sanitize_batch_size( $value ): int {
		$value = (int) $value;
		if ( $value < 1 ) {
			return 1;
		}
		if ( $value > 10 ) {
			return 10;
		}
		return $value;
	}
}
