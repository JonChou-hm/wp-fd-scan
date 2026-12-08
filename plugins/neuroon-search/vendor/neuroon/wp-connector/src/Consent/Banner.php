<?php

namespace Neuroon\Connector\Consent;

defined( 'ABSPATH' ) || exit;

final class Banner {
	public function has_banner(): bool {
		if ( ! function_exists( 'wp_has_consent' ) ) {
			return false;
		}
		if ( ! function_exists( 'wp_get_consent_type' ) ) {
			return true;
		}
		$type = wp_get_consent_type();
		return is_string( $type ) && '' !== $type;
	}

	public function allows( string $category ): bool {
		return ! $this->has_banner() || (bool) wp_has_consent( $category );
	}
}
