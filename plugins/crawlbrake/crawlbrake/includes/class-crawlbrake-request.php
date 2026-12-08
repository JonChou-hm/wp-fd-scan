<?php
/**
 * Request inspection: client IP, request type and "expensive URL" detection.
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Request helper.
 */
class CrawlBrake_Request {

	/**
	 * Cloudflare edge ranges (https://www.cloudflare.com/ips/). Used only to
	 * trust CF-Connecting-IP when the request really comes from Cloudflare.
	 *
	 * @var string[]
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
		'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/**
	 * Tracking parameters ignored when counting query parameters.
	 */
	const TRACKING_PARAMS = array( 'gclid', 'fbclid', 'msclkid', 'srsltid', 'mc_cid', 'mc_eid', '_ga', 'ref' );

	/**
	 * Query keys used by WooCommerce and popular filter plugins.
	 */
	const FILTER_KEYS = array( 'min_price', 'max_price', 'orderby', 'order', 'rating_filter', 'per_page', 'per_row', 'shop_view', 'product_view', 'layout', 'swoof', 'yith_wcan', 'product_cat', 'product_tag', 'stock_status', 'on_sale', 'jsf' );

	/**
	 * Prefixes used by layered-navigation filters.
	 */
	const FILTER_PREFIXES = array( 'filter_', 'query_type_', 'pa_', 'wpf_', '_sft_', 'wpc_', 'jet_' );

	/**
	 * Cart / session query keys.
	 */
	const CART_KEYS = array( 'add-to-cart', 'add_to_cart', 'add-to-wishlist', 'add_to_wishlist', 'remove_item', 'undo_item', 'removed_item', 'wc-ajax', 'add_to_compare', 'action_compare' );

	/**
	 * Whether a request is a candidate for gating at all.
	 *
	 * @return bool
	 */
	public static function is_gateable() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return false;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		$uri = self::uri();
		// Never touch login, cron or the robots/llms/sitemap files bots need to read.
		if ( preg_match( '~/(wp-login\.php|wp-cron\.php|robots\.txt|llms(-full)?\.txt|ads\.txt|favicon\.ico)(\?|$)~i', $uri ) ) {
			return false;
		}
		if ( preg_match( '~sitemap[^/]*\.xml~i', $uri ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Request URI.
	 *
	 * @return string
	 */
	public static function uri() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return '' !== $uri ? $uri : '/';
	}

	/**
	 * Request path (no query).
	 *
	 * @return string
	 */
	public static function path() {
		$path = wp_parse_url( self::uri(), PHP_URL_PATH );
		return is_string( $path ) ? $path : '/';
	}

	/**
	 * Query params.
	 *
	 * @return array
	 */
	public static function query() {
		$q = wp_parse_url( self::uri(), PHP_URL_QUERY );
		if ( ! is_string( $q ) || '' === $q ) {
			return array();
		}
		parse_str( $q, $params );
		return is_array( $params ) ? $params : array();
	}

	/**
	 * User agent.
	 *
	 * @return string
	 */
	public static function user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 512 ) : '';
	}

	/**
	 * Client IP, trusting CF-Connecting-IP only from real Cloudflare edges.
	 *
	 * @return string
	 */
	public static function ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		$ip     = $remote;

		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::ip_in_ranges( $remote, self::CLOUDFLARE_RANGES ) ) {
			$cf = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
			if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) {
				$ip = $cf;
			}
		}

		/**
		 * Filter the detected client IP (e.g. to trust your own load balancer).
		 *
		 * @param string $ip     Detected IP.
		 * @param string $remote REMOTE_ADDR.
		 */
		$ip = apply_filters( 'crawlbrake_client_ip', $ip, $remote );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Whether the detected IP is the real visitor IP (not an unknown proxy).
	 * Reverse-DNS verification is only safe when this is true.
	 *
	 * @return bool
	 */
	public static function ip_is_trustworthy() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		if ( self::ip() !== $remote ) {
			return true; // We resolved the real IP from a trusted proxy.
		}
		$proxied = ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || ! empty( $_SERVER['HTTP_X_REAL_IP'] );
		return (bool) apply_filters( 'crawlbrake_ip_is_trustworthy', ! $proxied );
	}

	/**
	 * Decide whether the current request hits an expensive, uncacheable URL.
	 *
	 * @param array $settings Settings.
	 * @return string Empty string if not expensive, otherwise a reason code.
	 */
	public static function expensive_reason( array $settings ) {
		$params = self::query();
		$keys   = array_map( 'strtolower', array_keys( $params ) );
		$path   = strtolower( self::path() );

		if ( ! empty( $settings['protect_cart'] ) ) {
			if ( array_intersect( $keys, self::CART_KEYS ) ) {
				return 'cart';
			}
			if ( preg_match( '~/wc/store(/v\d+)?/(cart|checkout|batch)~', $path . ( isset( $params['rest_route'] ) ? (string) $params['rest_route'] : '' ) ) ) {
				return 'cart';
			}
			foreach ( self::woo_page_paths() as $woo_path ) {
				if ( '' !== $woo_path && 0 === strpos( trailingslashit( $path ), $woo_path ) ) {
					return 'cart';
				}
			}
		}

		if ( ! empty( $settings['protect_filters'] ) ) {
			foreach ( $keys as $k ) {
				if ( in_array( $k, self::FILTER_KEYS, true ) ) {
					return 'filter';
				}
				foreach ( self::FILTER_PREFIXES as $prefix ) {
					if ( 0 === strpos( $k, $prefix ) ) {
						return 'filter';
					}
				}
			}
		}

		if ( ! empty( $settings['protect_search'] ) ) {
			if ( ( isset( $params['s'] ) && '' !== $params['s'] ) || preg_match( '~^/search/~', $path ) ) {
				return 'search';
			}
		}

		if ( ! empty( $settings['protect_comments'] ) && isset( $params['replytocom'] ) ) {
			return 'comments';
		}

		if ( ! empty( $settings['protect_params'] ) ) {
			$counted = array_filter(
				$keys,
				function ( $k ) {
					return ! in_array( $k, self::TRACKING_PARAMS, true ) && 0 !== strpos( $k, 'utm_' );
				}
			);
			if ( count( $counted ) > (int) $settings['max_params'] ) {
				return 'params';
			}
		}

		/**
		 * Filter: return a non-empty reason to treat the request as expensive.
		 *
		 * @param string $reason   Current reason ('' = not expensive).
		 * @param array  $settings Settings.
		 */
		return (string) apply_filters( 'crawlbrake_expensive_reason', '', $settings );
	}

	/**
	 * Cart / checkout / account page paths (cached).
	 *
	 * @return string[]
	 */
	public static function woo_page_paths() {
		$cached = get_option( 'crawlbrake_woo_paths' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$paths = array();
		foreach ( array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $opt ) {
			$id = (int) get_option( $opt );
			if ( $id > 0 ) {
				$uri = get_page_uri( $id );
				if ( $uri ) {
					$home    = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
					$paths[] = strtolower( trailingslashit( rtrim( (string) $home, '/' ) . '/' . $uri ) );
				}
			}
		}
		update_option( 'crawlbrake_woo_paths', $paths, true );
		return $paths;
	}

	/**
	 * Clear cached Woo page paths.
	 */
	public static function flush_woo_paths() {
		delete_option( 'crawlbrake_woo_paths' );
	}

	/**
	 * Validate IP or CIDR.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_valid_ip_or_cidr( $value ) {
		$value = trim( (string) $value );
		if ( filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return true;
		}
		if ( false !== strpos( $value, '/' ) ) {
			list( $ip, $bits ) = explode( '/', $value, 2 );
			$max               = false !== strpos( $ip, ':' ) ? 128 : 32;
			return filter_var( $ip, FILTER_VALIDATE_IP ) && ctype_digit( $bits ) && (int) $bits <= $max;
		}
		return false;
	}

	/**
	 * Whether an IP is in any of the given ranges (IPv4 + IPv6 CIDR).
	 *
	 * @param string   $ip     IP.
	 * @param string[] $ranges Ranges or single IPs.
	 * @return bool
	 */
	public static function ip_in_ranges( $ip, array $ranges ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $bin ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			$range = trim( $range );
			if ( '' === $range ) {
				continue;
			}
			if ( false === strpos( $range, '/' ) ) {
				if ( @inet_pton( $range ) === $bin ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					return true;
				}
				continue;
			}
			list( $subnet, $bits ) = explode( '/', $range, 2 );
			$sub                   = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $sub || strlen( $sub ) !== strlen( $bin ) ) {
				continue;
			}
			$bits  = (int) $bits;
			$bytes = intdiv( $bits, 8 );
			$rem   = $bits % 8;
			if ( substr( $bin, 0, $bytes ) !== substr( $sub, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rem ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rem ) ) & 0xff );
			if ( ( $bin[ $bytes ] & $mask ) === ( $sub[ $bytes ] & $mask ) ) {
				return true;
			}
		}
		return false;
	}
}
