<?php
/**
 * Resolve coarse device types from a user agent.
 *
 * @package DevlinGeoPulse\Presence
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Presence;

defined( 'ABSPATH' ) || exit;

final class DeviceResolver {

	/**
	 * Resolve the current request user agent.
	 */
	public function resolve_current_request(): string {
		$user_agent = '';

		if ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$user_agent = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) );
		}

		return $this->resolve_from_user_agent( $user_agent );
	}

	/**
	 * Resolve a coarse device type from a user agent.
	 */
	public function resolve_from_user_agent( string $user_agent ): string {
		$normalized = strtolower( $user_agent );

		if ( '' === $normalized ) {
			return 'unknown';
		}

		if ( false !== strpos( $normalized, 'bot' ) || false !== strpos( $normalized, 'crawl' ) || false !== strpos( $normalized, 'spider' ) ) {
			return 'bot';
		}

		if ( false !== strpos( $normalized, 'ipad' ) || false !== strpos( $normalized, 'tablet' ) ) {
			return 'tablet';
		}

		if (
			false !== strpos( $normalized, 'iphone' ) ||
			false !== strpos( $normalized, 'android' ) ||
			false !== strpos( $normalized, 'mobile' )
		) {
			return 'mobile';
		}

		return 'desktop';
	}
}
