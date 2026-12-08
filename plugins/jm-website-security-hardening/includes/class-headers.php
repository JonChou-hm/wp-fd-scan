<?php
/**
 * Security headers sent with the site.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and sends the headers selected on the settings screen.
 *
 * @since 1.0.0
 */
class Headers {

	/**
	 * Adds the headers to a normal front-end response.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $headers Existing headers.
	 * @return array
	 */
	public static function filter_wp_headers( $headers ) {
		if ( ! is_array( $headers ) ) {
			$headers = array();
		}

		if ( is_admin() ) {
			return $headers;
		}

		$settings = self::active_settings();

		if ( array() === $settings ) {
			return $headers;
		}

		return array_merge( $headers, self::build( $settings ) );
	}

	/**
	 * Sends the headers on the login screen.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function emit(): void {
		$settings = self::active_settings();

		if ( array() === $settings ) {
			return;
		}

		self::send( self::build( $settings ) );
	}

	/**
	 * Sends the headers in the dashboard when that choice is on.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function emit_admin(): void {
		if ( ! is_admin() ) {
			return;
		}

		$settings = self::active_settings();

		if ( array() === $settings || empty( $settings['protect_admin'] ) ) {
			return;
		}

		self::send( self::build( $settings ) );
	}

	/**
	 * Sends the headers with a REST response.
	 *
	 * REST requests leave WordPress before the normal header filter runs.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $served Whether the request has already been served.
	 * @return bool
	 */
	public static function on_rest( $served ) {
		$settings = self::active_settings();

		if ( array() !== $settings ) {
			self::send( self::build( $settings ) );
		}

		return $served;
	}

	/**
	 * Header lines for a settings array, after a final safety check.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Normalized settings.
	 * @return array<string, string>
	 */
	public static function build( array $settings ): array {
		$headers = array();

		if ( ! empty( $settings['nosniff'] ) ) {
			$headers['X-Content-Type-Options'] = 'nosniff';
		}

		if ( ! empty( $settings['xss_audit'] ) ) {
			$headers['X-XSS-Protection'] = '0';
		}

		if ( ! empty( $settings['cross_domain'] ) ) {
			$headers['X-Permitted-Cross-Domain-Policies'] = 'none';
		}

		if ( ! empty( $settings['referrer'] ) ) {
			$headers['Referrer-Policy'] = $settings['referrer'];
		}

		$embedding = isset( $settings['embedding']['mode'] ) ? $settings['embedding']['mode'] : 'self';

		if ( 'self' === $embedding ) {
			$headers['X-Frame-Options'] = 'SAMEORIGIN';
		}

		if ( ! empty( $settings['coop'] ) ) {
			$headers['Cross-Origin-Opener-Policy'] = $settings['coop'];
		}

		$permissions = self::permissions_policy( $settings );

		if ( '' !== $permissions ) {
			$headers['Permissions-Policy'] = $permissions;
		}

		if ( ! empty( $settings['hsts']['enabled'] ) && is_ssl() ) {
			$headers['Strict-Transport-Security'] = self::hsts( $settings['hsts'] );
		}

		$report_url = '';

		if ( ! empty( $settings['reporting'] ) ) {
			$report_url = self::safe_url( rest_url( 'jmwsh/v1/csp-report' ) );

			if ( '' !== $report_url ) {
				$headers['Report-To']           = self::report_to( $report_url );
				$headers['Reporting-Endpoints'] = 'jmwsh="' . $report_url . '"';
			}
		}

		$policy_name = ( isset( $settings['enforcement'] ) && 'enforce' === $settings['enforcement'] )
			? 'Content-Security-Policy'
			: 'Content-Security-Policy-Report-Only';

		$headers[ $policy_name ] = self::csp( $settings, $report_url );

		/**
		 * Filters the headers before they are sent.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string> $headers  Header names and values.
		 * @param array                 $settings Plugin settings.
		 */
		$filtered = apply_filters( 'jmwsh_headers', $headers, $settings );

		if ( ! is_array( $filtered ) ) {
			$filtered = $headers;
		}

		return self::sanitize_headers( $filtered );
	}

	/**
	 * Active settings, or an empty array when headers must not be sent.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private static function active_settings(): array {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return array();
		}

		$settings = Settings::get();

		if ( empty( $settings['enabled'] ) ) {
			return array();
		}

		return $settings;
	}

	/**
	 * Sends headers that have not already been sent.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $headers Headers.
	 * @return void
	 */
	private static function send( array $headers ): void {
		if ( headers_sent() ) {
			return;
		}

		foreach ( $headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}

	/**
	 * Builds the Content Security Policy.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $settings   Plugin settings.
	 * @param string $report_url Report endpoint, or an empty string.
	 * @return string
	 */
	private static function csp( array $settings, string $report_url ): string {
		$resources = isset( $settings['resources'] ) && is_array( $settings['resources'] ) ? $settings['resources'] : array();
		$scripts   = isset( $resources['scripts'] ) && is_array( $resources['scripts'] ) ? $resources['scripts'] : array();

		$directives = array(
			"default-src 'self'",
			'script-src ' . self::fetch_source( $scripts, self::keywords( $scripts, true ) ),
			'style-src ' . self::fetch_source( $resources['styles'] ?? array(), self::keywords( $resources['styles'] ?? array(), false ) ),
			'img-src ' . self::fetch_source( $resources['images'] ?? array(), self::schemes( $resources['images'] ?? array() ) ),
			'font-src ' . self::fetch_source( $resources['fonts'] ?? array(), self::schemes( $resources['fonts'] ?? array() ) ),
			'media-src ' . self::fetch_source( $resources['media'] ?? array(), self::schemes( $resources['media'] ?? array() ) ),
			'frame-src ' . self::fetch_source( $resources['frames'] ?? array(), array() ),
			'connect-src ' . self::connect_source( $resources['connections'] ?? array() ),
			'form-action ' . self::fetch_source( $resources['forms'] ?? array(), array() ),
			'worker-src ' . self::fetch_source( $scripts, self::schemes( $scripts ) ),
			"manifest-src 'self'",
			"object-src 'none'",
			"base-uri 'self'",
			'frame-ancestors ' . self::ancestors( $settings ),
		);

		if ( ! empty( $settings['upgrade_insecure'] ) ) {
			$directives[] = 'upgrade-insecure-requests';
		}

		if ( '' !== $report_url ) {
			$directives[] = 'report-uri ' . $report_url;
			$directives[] = 'report-to jmwsh';
		}

		return implode( '; ', $directives );
	}

	/**
	 * Source list for one kind of file.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $group    Resource group.
	 * @param string[] $extras   Extra keywords and schemes.
	 * @return string
	 */
	private static function fetch_source( array $group, array $extras ): string {
		$mode = isset( $group['mode'] ) ? $group['mode'] : 'self';

		if ( 'none' === $mode ) {
			return "'none'";
		}

		$parts = array( "'self'" );

		if ( 'https' === $mode ) {
			$parts[] = 'https:';
		} elseif ( 'allowlist' === $mode && ! empty( $group['hosts'] ) && is_array( $group['hosts'] ) ) {
			foreach ( $group['hosts'] as $host ) {
				$parts[] = (string) $host;
			}
		}

		return implode( ' ', array_unique( array_merge( $parts, $extras ) ) );
	}

	/**
	 * Background connections, including secure web sockets when HTTPS is open.
	 *
	 * @since 1.0.0
	 *
	 * @param array $group Connection settings.
	 * @return string
	 */
	private static function connect_source( array $group ): string {
		$source = self::fetch_source( $group, array() );

		if ( isset( $group['mode'] ) && 'https' === $group['mode'] ) {
			$source .= ' wss:';
		}

		return $source;
	}

	/**
	 * Quoted keywords for scripts or styles.
	 *
	 * @since 1.0.0
	 *
	 * @param array $group    Resource group.
	 * @param bool  $is_script Whether eval applies.
	 * @return string[]
	 */
	private static function keywords( array $group, bool $is_script ): array {
		$keywords = self::schemes( $group );

		if ( ! empty( $group['inline'] ) ) {
			$keywords[] = "'unsafe-inline'";
		}

		if ( $is_script && ! empty( $group['eval'] ) ) {
			$keywords[] = "'unsafe-eval'";
		}

		return $keywords;
	}

	/**
	 * Scheme sources selected for a group.
	 *
	 * @since 1.0.0
	 *
	 * @param array $group Resource group.
	 * @return string[]
	 */
	private static function schemes( array $group ): array {
		$schemes = array();

		if ( ! empty( $group['data'] ) ) {
			$schemes[] = 'data:';
		}

		if ( ! empty( $group['blob'] ) ) {
			$schemes[] = 'blob:';
		}

		return $schemes;
	}

	/**
	 * Who may place this site inside a frame.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	private static function ancestors( array $settings ): string {
		$mode = isset( $settings['embedding']['mode'] ) ? $settings['embedding']['mode'] : 'self';

		if ( 'any' === $mode ) {
			return '*';
		}

		$group = array(
			'mode'  => ( 'allowlist' === $mode ) ? 'allowlist' : 'self',
			'hosts' => isset( $settings['embedding']['hosts'] ) ? $settings['embedding']['hosts'] : array(),
		);

		return self::fetch_source( $group, array() );
	}

	/**
	 * Permissions-Policy value.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	private static function permissions_policy( array $settings ): string {
		$choices = isset( $settings['permissions'] ) && is_array( $settings['permissions'] ) ? $settings['permissions'] : array();
		$parts   = array();

		foreach ( Settings::PERMISSIONS as $feature ) {
			$choice = isset( $choices[ $feature ] ) ? $choices[ $feature ] : 'none';

			if ( 'self' === $choice ) {
				$parts[] = $feature . '=(self)';
			} elseif ( 'any' === $choice ) {
				$parts[] = $feature . '=*';
			} else {
				$parts[] = $feature . '=()';
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * Strict-Transport-Security value.
	 *
	 * @since 1.0.0
	 *
	 * @param array $hsts HSTS settings.
	 * @return string
	 */
	private static function hsts( array $hsts ): string {
		$age   = isset( $hsts['max_age'] ) ? (int) $hsts['max_age'] : 15552000;
		$value = 'max-age=' . $age;

		if ( ! empty( $hsts['subdomains'] ) ) {
			$value .= '; includeSubDomains';
		}

		if ( ! empty( $hsts['preload'] ) ) {
			$value .= '; preload';
		}

		return $value;
	}

	/**
	 * Report-To header body.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Endpoint URL.
	 * @return string
	 */
	private static function report_to( string $url ): string {
		$json = wp_json_encode(
			array(
				'group'     => 'jmwsh',
				'max_age'   => 10886400,
				'endpoints' => array(
					array(
						'url' => $url,
					),
				),
			)
		);

		return is_string( $json ) ? $json : '';
	}

	/**
	 * A URL that cannot break a header line.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Candidate URL.
	 * @return string
	 */
	private static function safe_url( string $url ): string {
		if ( preg_match( '/[\s;"\'<>\\\\]/', $url ) ) {
			return '';
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		if ( 'https' !== $parts['scheme'] && 'http' !== $parts['scheme'] ) {
			return '';
		}

		return $url;
	}

	/**
	 * Drops header names and values that are not safe to send.
	 *
	 * @since 1.0.0
	 *
	 * @param array $headers Candidate headers.
	 * @return array<string, string>
	 */
	private static function sanitize_headers( array $headers ): array {
		$safe = array();

		foreach ( $headers as $name => $value ) {
			if ( ! is_string( $name ) || ! is_string( $value ) ) {
				continue;
			}

			if ( ! preg_match( '/^[A-Za-z0-9-]{1,80}$/', $name ) ) {
				continue;
			}

			$value = trim( str_replace( array( "\r", "\n" ), '', $value ) );

			if ( '' !== $value ) {
				$safe[ $name ] = $value;
			}
		}

		return $safe;
	}
}
