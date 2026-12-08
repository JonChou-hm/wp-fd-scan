<?php
defined( 'ABSPATH' ) || exit;

class OF4301_404_Handler {

	public static function handle(): void {
		if ( ! is_404() ) {
			return;
		}

		$request_url = self::current_url();

		// Internal self-check by GSC feature — skip logging and redirect so we get the real HTTP status.
		if ( ! empty( $_SERVER['HTTP_X_OF4301_SKIP'] ) ) {
			return;
		}

		// Skip WooCommerce AJAX calls.
		if ( get_option( 'of4301_wc_skip_ajax' ) && ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return;
		}
		// Skip REST API requests.
		if ( get_option( 'of4301_wc_skip_rest' ) && ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// Skip excluded paths.
		if ( self::is_excluded( $request_url ) ) {
			return;
		}

		// Skip blacklisted IPs (Feature #8).
		if ( self::is_ip_blacklisted() ) {
			return;
		}

		// Skip bots if configured.
		if ( get_option( 'of4301_log_skip_bots' ) && self::is_bot() ) {
			return;
		}

		// Log the 404 (with smart suggestion — Feature #1).
		if ( get_option( 'of4301_log_enabled' ) ) {
			OF4301_Logger::log( $request_url );
		}

		// Maybe trigger email notification.
		if ( get_option( 'of4301_email_enabled' ) ) {
			OF4301_Email::maybe_notify( $request_url );
		}

		// Find redirect destination.
		$destination = self::resolve_destination( $request_url );

		if ( ! $destination ) {
			return;
		}

		$code = absint( get_option( 'of4301_redirect_type', 301 ) );
		if ( ! in_array( $code, [ 301, 302, 307, 308 ], true ) ) {
			$code = 301;
		}

		// Track redirect hit count.
		OF4301_Redirects::increment_hit( $request_url );

		wp_redirect( esc_url_raw( $destination ), $code );
		exit;
	}

	private static function resolve_destination( string $url ): string {
		// 1. Custom redirect rules (exact, regex, wildcard, prefix).
		$custom = OF4301_Redirects::find_match( $url );
		if ( $custom ) {
			return $custom;
		}

		// 2. WooCommerce: variant → parent, deleted product → category.
		if ( class_exists( 'WooCommerce' ) ) {
			if ( get_option( 'of4301_wc_auto_redirect' ) ) {
				$wc_dest = OF4301_WooCommerce::resolve( $url );
				if ( $wc_dest ) {
					return $wc_dest;
				}
			}
		}

		// 3. Global fallback target.
		$global = get_option( 'of4301_redirect_target', '' );
		if ( $global ) {
			return $global;
		}

		return '';
	}

	private static function is_excluded( string $url ): bool {
		$raw = get_option( 'of4301_exclude_paths', '' );
		if ( ! $raw ) {
			return false;
		}
		$path     = wp_parse_url( $url, PHP_URL_PATH ) ?? '';
		$patterns = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		foreach ( $patterns as $pattern ) {
			if ( fnmatch( $pattern, $path ) ) {
				return true;
			}
		}
		return false;
	}

	// Feature #8 — IP blacklist check.
	private static function is_ip_blacklisted(): bool {
		$blacklist = get_option( 'of4301_ip_blacklist', '' );
		if ( ! $blacklist ) {
			return false;
		}
		$visitor_ip = self::get_visitor_ip();
		if ( ! $visitor_ip ) {
			return false;
		}

		$entries = array_filter( array_map( 'trim', explode( "\n", $blacklist ) ) );
		foreach ( $entries as $entry ) {
			// CIDR range support (e.g. 192.168.1.0/24).
			if ( str_contains( $entry, '/' ) ) {
				if ( self::ip_in_cidr( $visitor_ip, $entry ) ) {
					return true;
				}
			} elseif ( $entry === $visitor_ip ) {
				return true;
			}
		}
		return false;
	}

	private static function ip_in_cidr( string $ip, string $cidr ): bool {
		[ $subnet, $bits ] = explode( '/', $cidr );
		$bits    = (int) $bits;
		$ip_long = ip2long( $ip );
		$sub_long = ip2long( $subnet );
		if ( $ip_long === false || $sub_long === false ) {
			return false;
		}
		$mask = $bits === 0 ? 0 : ( ~0 << ( 32 - $bits ) );
		return ( $ip_long & $mask ) === ( $sub_long & $mask );
	}

	private static function is_bot(): bool {
		$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
		if ( ! $ua ) {
			return false;
		}
		$bots     = [ 'bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'facebookexternalhit', 'ia_archiver', 'python-', 'curl/', 'wget/' ];
		$ua_lower = strtolower( $ua );
		foreach ( $bots as $b ) {
			if ( str_contains( $ua_lower, $b ) ) {
				return true;
			}
		}
		return false;
	}

	public static function current_url(): string {
		$protocol = is_ssl() ? 'https' : 'http';
		$host     = sanitize_text_field( $_SERVER['HTTP_HOST'] ?? '' );
		$uri      = sanitize_url( $_SERVER['REQUEST_URI'] ?? '/' );
		return $protocol . '://' . $host . $uri;
	}

	private static function get_visitor_ip(): string {
		foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ] as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = trim( explode( ',', sanitize_text_field( $_SERVER[ $key ] ) )[0] );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}
		return '';
	}
}
