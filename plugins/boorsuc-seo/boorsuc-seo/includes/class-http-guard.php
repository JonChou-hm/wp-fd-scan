<?php
/**
 * Outbound URL safety (SSRF / credential-exfil guards).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

final class Http_Guard {

	/**
	 * @return array<int, string>
	 */
	public static function allowed_ai_hosts(): array {
		$hosts = array(
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Optional BYOK host allowlist; documented in readme. Requires WP 6.4+ (WP AI Client is 7.0+).
			'openrouter.ai',
			'api.openai.com',
		);

		/**
		 * @param array<int, string> $hosts
		 */
		$filtered = apply_filters( 'boorsuc_seo_allowed_ai_hosts', $hosts );
		return is_array( $filtered ) ? array_values( array_filter( array_map( 'strval', $filtered ) ) ) : $hosts;
	}

	public static function sanitize_ai_base_url( string $url ): string {
		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Optional BYOK default endpoint; documented External services. Primary path is Boorsuc AI proxy.
		$default = 'https://openrouter.ai/api/v1/chat/completions';
		$url     = esc_url_raw( trim( $url ) );
		if ( '' === $url || 0 !== stripos( $url, 'https://' ) ) {
			return $default;
		}

		$host = strtolower( (string) ( wp_parse_url( $url, PHP_URL_HOST ) ?: '' ) );
		if ( '' === $host ) {
			return $default;
		}

		foreach ( self::allowed_ai_hosts() as $allowed ) {
			$allowed = strtolower( (string) $allowed );
			if ( $host === $allowed || str_ends_with( $host, '.' . $allowed ) ) {
				return $url;
			}
		}

		return $default;
	}
}
