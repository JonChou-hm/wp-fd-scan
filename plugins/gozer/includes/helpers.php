<?php
/**
 * Helper functions for Gozer
 *
 * Contains all the helper functions to check various
 * conditions and exceptions for the force login feature.
 *
 * @package Gozer
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

/*
 * ==========================================================================
 * LOGIN PAGE DETECTION
 * ==========================================================================
 */

/**
 * Check if current request is to the login page.
 *
 * The check runs against the parsed URL *path*, never the raw request URI.
 * Matching the raw URI with strpos() would let a visitor append a query
 * string such as `?x=wp-admin` to any protected page and bypass the block,
 * since the query string is part of REQUEST_URI.
 *
 * @since 1.0.0
 * @param string $request_uri Current request URI.
 * @return bool True if login page, false otherwise.
 */
function gozer_is_login_page( $request_uri ) {

	$path = wp_parse_url( $request_uri, PHP_URL_PATH );

	if ( empty( $path ) ) {
		return false;
	}

	// Core login/registration scripts, matched on the file name only.
	$basename = basename( $path );

	if ( 'wp-login.php' === $basename || 'wp-register.php' === $basename ) {
		return true;
	}

	// Admin area, anchored to a real /wp-admin/ path segment so it keeps
	// working on subdirectory installs but cannot be spoofed via the query.
	$path = '/' . ltrim( $path, '/' );

	if ( false !== strpos( $path, '/wp-admin/' ) || preg_match( '#/wp-admin$#', $path ) ) {
		return true;
	}

	return false;
}

/*
 * ==========================================================================
 * SEO RELATED CHECKS
 * ==========================================================================
 */

/**
 * Check if current request is to a sitemap.
 *
 * The check runs against the parsed URL *path* and requires the sitemap
 * file name to be the path itself, never anywhere in the raw request URI.
 * Otherwise a visitor could append `?x=sitemap` to any protected page and
 * bypass the block (this exception is enabled by default).
 *
 * @since 1.0.0
 * @param string $request_uri Current request URI.
 * @return bool True if sitemap request, false otherwise.
 */
function gozer_is_sitemap( $request_uri ) {

	$path = wp_parse_url( $request_uri, PHP_URL_PATH );

	if ( empty( $path ) ) {
		return false;
	}

	// The path must end in a sitemap XML/XSL file, optionally gzip-compressed.
	// Covers WordPress core (wp-sitemap*.xml, wp-sitemap*.xsl), common SEO
	// plugins (sitemap.xml, sitemap_index.xml, post-sitemap.xml, sitemap.xsl)
	// and gzipped variants such as sitemap.xml.gz (Google XML Sitemaps).
	return (bool) preg_match( '#sitemap[^/]*\.(xml|xsl)(\.gz)?$#i', $path );
}

/**
 * Check if current request is to robots.txt.
 *
 * @since 1.0.0
 * @param string $request_uri Current request URI.
 * @return bool True if robots.txt request, false otherwise.
 */
function gozer_is_robots( $request_uri ) {

	// WordPress can serve a virtual robots.txt. With "plain" permalinks the
	// request arrives as /?robots=1 (path "/"), so matching the file name alone
	// misses it; is_robots() reads the parsed query var and is available on
	// template_redirect, where this runs. Serving robots.txt never exposes
	// private content, so this does not reopen the query-string bypass.
	if ( function_exists( 'is_robots' ) && is_robots() ) {
		return true;
	}

	$path = wp_parse_url( $request_uri, PHP_URL_PATH );
	return ( 'robots.txt' === basename( (string) $path ) );
}

/**
 * Read the current request URI without destroying its percent-encoding.
 *
 * Every path check in the plugin goes through here so the front-end guard and
 * the AI-surface guard can never disagree about what was requested.
 *
 * sanitize_text_field() must not be used on a URI: _sanitize_text_fields()
 * strips %XX octets, so "/categor%C3%ADa/" arrives as "/categora/" and a path
 * the admin allowed stops matching. wp_strip_all_tags() keeps them and is
 * accepted by WPCS as a sanitizer. $_SERVER is slashed by wp_magic_quotes(),
 * hence the wp_unslash(), and the is_string() guard keeps an array off
 * wp_strip_all_tags() on PHP 8.
 *
 * @since 2.2.0
 * @return string Request URI, or an empty string when unavailable.
 */
function gozer_get_request_uri() {

	if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
		return '';
	}

	return wp_strip_all_tags( wp_unslash( $_SERVER['REQUEST_URI'] ) );
}

/**
 * Readings of the request URI, for matching against what a publisher sees.
 *
 * Whoever publishes these routes reads the URI its own way, and every reading
 * in use only ever drops characters, so matching just one of them is a
 * bypass. Measured in 2.2.0: "/llms<.txt" reaches a publisher reading with
 * esc_url_raw() as "/llms.txt" and gets served, while wp_strip_all_tags()
 * cuts everything from the "<" and left "/llms" here.
 *
 * A false positive costs nothing: the site is private, so a page this wrongly
 * matches was going to be blocked a moment later anyway. A false negative
 * hands over the content. Every reading is therefore tested, and each one is
 * a sanitizer WPCS accepts for a URI.
 *
 * @since 2.2.0
 * @return array Readings of the request URI, without duplicates or empties.
 */
function gozer_get_ai_surface_readings() {

	if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
		return array();
	}

	$readings = array(
		// Keeps the %XX octets; cuts everything after a literal "<".
		wp_strip_all_tags( wp_unslash( $_SERVER['REQUEST_URI'] ) ),
		// Drops %0a, %0d and every character outside the URL allowlist.
		esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ),
		// Drops whole %XX octets, as a publisher sanitizing text would.
		sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ),
	);

	return array_values( array_unique( array_filter( $readings, 'strlen' ) ) );
}

/**
 * Whether the current request targets an AI content surface.
 *
 * Wraps gozer_is_ai_surface() over every reading of the request URI. The
 * guard calls this and never the matcher directly, because by the time a URI
 * has been through a single sanitizer the evidence may already be gone.
 *
 * @since 2.2.0
 * @return bool True when any reading of the request names a surface.
 */
function gozer_request_is_ai_surface() {

	foreach ( gozer_get_ai_surface_readings() as $reading ) {
		if ( gozer_is_ai_surface( $reading ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Check whether the request is for a machine-readable content surface.
 *
 * These are the llms.txt family and the Markdown twin of a page, published by
 * plugins such as Visibility or VigIA for AI agents. They are not URL
 * listings like a sitemap: they carry titles, excerpts and the body text, so
 * on a private site they hand over the very content Gozer is there to keep in.
 *
 * Matching is done on the parsed path, never on the raw REQUEST_URI, so a
 * query string cannot smuggle the name in (the bypass fixed in 1.0.4). The
 * path is decoded first, so an encoded dot cannot dodge the extension check,
 * which can only widen the match, never narrow it.
 *
 * This checks one reading of the URI. Enumerating the readings a publisher
 * may see is gozer_get_ai_surface_readings(), and the guard asks through
 * gozer_request_is_ai_surface(): a URI that has been through a single
 * sanitizer may already have lost the evidence.
 *
 * @since 2.2.0
 * @param string $request_uri Current request URI.
 * @return bool True when the request targets an AI content surface.
 */
function gozer_is_ai_surface( $request_uri ) {

	if ( ! is_string( $request_uri ) || '' === $request_uri ) {
		return false;
	}

	$files = array( 'llms.txt', 'llms-full.txt' );

	/**
	 * Filter the file names treated as AI content surfaces.
	 *
	 * Matched against the last segment of the path, lowercased.
	 *
	 * @since 2.2.0
	 * @param array $files File names.
	 */
	$files = apply_filters( 'gozer_ai_surface_files', $files );

	$extensions = array( 'md', 'markdown' );

	/**
	 * Filter the file extensions treated as AI content surfaces.
	 *
	 * @since 2.2.0
	 * @param array $extensions File extensions, without the dot.
	 */
	$extensions = apply_filters( 'gozer_ai_surface_extensions', $extensions );

	$path = wp_parse_url( $request_uri, PHP_URL_PATH );

	if ( ! is_string( $path ) || '' === $path ) {
		return false;
	}

	$path = rawurldecode( $path );

	if ( in_array( strtolower( basename( $path ) ), $files, true ) ) {
		return true;
	}

	return in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), $extensions, true );
}

/**
 * Check if visitor is a search engine bot.
 *
 * The user agent is client-controlled, so the token match alone proves
 * nothing: on its own it lets anyone see the site by claiming to be
 * Googlebot. That is why the "Verify bots" setting ships on, making the
 * claim pass forward-confirmed reverse DNS against the official domains of
 * the engine (see gozer_verify_search_bot()). Turning it off puts the site
 * back to trusting a header anyone can send.
 *
 * @since 1.0.0
 * @since 2.1.0 Optional reverse-DNS verification of the claimed bot.
 * @since 2.1.2 Verification is on by default.
 * @return bool True if search bot, false otherwise.
 */
function gozer_is_search_bot() {

	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] )
		? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
		: '';

	if ( empty( $user_agent ) ) {
		return false;
	}

	$search_bots = array(
		'Googlebot', 'AdsBot-Google', 'Mediapartners-Google', 'APIs-Google',
		'FeedFetcher-Google', 'Google-Read-Aloud', 'Chrome-Lighthouse',
		'Google-InspectionTool', 'Storebot-Google', 'Bingbot', 'msnbot',
		'BingPreview', 'adidxbot', 'Slurp', 'DuckDuckBot', 'YandexBot',
		'YandexImages', 'YandexAccessibilityBot', 'Baiduspider', 'Sogou',
		'Exabot', 'ia_archiver', 'facebot', 'FacebookExternalHit',
		'LinkedInBot', 'Twitterbot', 'Pinterest', 'Slackbot', 'WhatsApp',
		'TelegramBot', 'Applebot',
	);

	/**
	 * Filter the list of search bot user agents.
	 *
	 * @since 1.0.0
	 * @param array $search_bots Array of bot user agent strings.
	 */
	$search_bots = apply_filters( 'gozer_search_bots', $search_bots );

	$matched_bot = '';

	foreach ( $search_bots as $bot ) {
		if ( false !== stripos( $user_agent, $bot ) ) {
			$matched_bot = $bot;
			break;
		}
	}

	if ( '' === $matched_bot ) {
		return false;
	}

	$settings = gozer_get_settings();

	if ( empty( $settings['verify_seo_bots'] ) ) {
		return true;
	}

	return gozer_verify_search_bot( $matched_bot );
}

/**
 * Map of bot user-agent tokens to the rDNS domains that can verify them.
 *
 * Only engines that officially document reverse-DNS verification are listed
 * (Google, Bing, Yahoo, Yandex, Baidu, Apple). Bots without an entry, such
 * as social network preview fetchers, cannot be confirmed and are blocked
 * while verification is on. Keys must match the strings used in
 * gozer_is_search_bot().
 *
 * @since 2.1.0
 * @return array<string,array> UA token => list of rDNS host suffixes.
 */
function gozer_get_verified_bot_domains() {

	// These are reverse-DNS host suffixes used to verify a crawler's IP, not
	// URLs: the plugin never loads any asset from them.
	$google = array( 'googlebot.com', 'google.com', 'googleusercontent.com' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- rDNS suffix for bot verification, no remote content is loaded.
	$bing   = array( 'search.msn.com' );
	$yandex = array( 'yandex.ru', 'yandex.net', 'yandex.com' );

	$map = array(
		'Googlebot'              => $google,
		'AdsBot-Google'          => $google,
		'Mediapartners-Google'   => $google,
		'APIs-Google'            => $google,
		'FeedFetcher-Google'     => $google,
		'Google-Read-Aloud'      => $google,
		'Google-InspectionTool'  => $google,
		'Storebot-Google'        => $google,
		'Chrome-Lighthouse'      => $google, // PageSpeed Insights; local Lighthouse runs cannot be verified.
		'Bingbot'                => $bing,
		'msnbot'                 => $bing,
		'BingPreview'            => $bing,
		'adidxbot'               => $bing,
		'Slurp'                  => array( 'crawl.yahoo.net' ),
		'YandexBot'              => $yandex,
		'YandexImages'           => $yandex,
		'YandexAccessibilityBot' => $yandex,
		'Baiduspider'            => array( 'baidu.com', 'baidu.jp' ),
		'Applebot'               => array( 'applebot.apple.com' ),
	);

	/**
	 * Filter the bot verification domain map.
	 *
	 * Add entries to make more bots verifiable, or remove them to force
	 * blocking. Keys are UA tokens from gozer_search_bots; values are lists
	 * of host suffixes the bot's reverse DNS must end in.
	 *
	 * @since 2.1.0
	 * @param array $map UA token => list of rDNS host suffixes.
	 */
	return apply_filters( 'gozer_verified_bot_domains', $map );
}

/**
 * Verify a claimed search bot via forward-confirmed reverse DNS.
 *
 * The verdict is cached per bot + IP in a transient (a week when verified,
 * a day when refused) so the DNS lookups run once per crawler IP, not on
 * every request.
 *
 * @since 2.1.0
 * @param string $bot UA token matched by gozer_is_search_bot().
 * @return bool True if the visitor IP is confirmed to belong to the engine.
 */
function gozer_verify_search_bot( $bot ) {

	$domains_map = gozer_get_verified_bot_domains();

	if ( ! isset( $domains_map[ $bot ] ) ) {
		return false;
	}

	$ip = gozer_get_user_ip();

	if ( empty( $ip ) ) {
		return false;
	}

	$cache_key = 'gozer_bot_' . md5( $bot . '|' . $ip );
	$cached    = get_transient( $cache_key );

	if ( false !== $cached ) {
		return ( 'ok' === $cached );
	}

	$verified = gozer_ip_belongs_to_domains( $ip, $domains_map[ $bot ] );

	set_transient( $cache_key, $verified ? 'ok' : 'fail', $verified ? WEEK_IN_SECONDS : DAY_IN_SECONDS );

	return $verified;
}

/**
 * Forward-confirmed reverse DNS check of an IP against host suffixes.
 *
 * Reverse-resolves the IP, requires the resulting host to end in one of the
 * given suffixes, then resolves that host back and requires it to answer
 * with the same IP. The forward check is what stops an attacker who
 * controls the PTR record of their own IP.
 *
 * @since 2.1.0
 * @param string $ip      Visitor IP address.
 * @param array  $domains List of allowed host suffixes (e.g. googlebot.com).
 * @return bool True if the IP verifiably belongs to one of the domains.
 */
function gozer_ip_belongs_to_domains( $ip, $domains ) {

	// On PHP 8 a function the host put in disable_functions does not exist,
	// and calling it is a fatal error that the @ operator does not stop. With
	// no DNS there is no way to confirm the claim, so the bot is not verified
	// and the request is treated like any other visitor.
	if ( ! function_exists( 'gethostbyaddr' ) || ! function_exists( 'dns_get_record' ) ) {
		return false;
	}

	$host = gethostbyaddr( $ip );

	if ( empty( $host ) || $host === $ip ) {
		return false;
	}

	$host = strtolower( rtrim( $host, '.' ) );

	$matches_domain = false;

	foreach ( $domains as $domain ) {
		$domain = strtolower( $domain );
		$suffix = '.' . $domain;

		if ( $host === $domain || substr( $host, -strlen( $suffix ) ) === $suffix ) {
			$matches_domain = true;
			break;
		}
	}

	if ( ! $matches_domain ) {
		return false;
	}

	$packed = inet_pton( $ip );

	if ( false === $packed ) {
		return false;
	}

	$type    = ( false !== strpos( $ip, ':' ) ) ? DNS_AAAA : DNS_A;
	$records = dns_get_record( $host, $type );

	if ( empty( $records ) || ! is_array( $records ) ) {
		return false;
	}

	foreach ( $records as $record ) {
		$resolved = '';

		if ( isset( $record['ip'] ) ) {
			$resolved = $record['ip'];
		} elseif ( isset( $record['ipv6'] ) ) {
			$resolved = $record['ipv6'];
		}

		if ( '' !== $resolved && inet_pton( $resolved ) === $packed ) {
			return true;
		}
	}

	return false;
}

/*
 * ==========================================================================
 * TECHNICAL CHECKS
 * ==========================================================================
 */

/**
 * Check if current request is HTTP HEAD method.
 *
 * @since 1.0.0
 * @return bool True if HEAD request, false otherwise.
 */
function gozer_is_head_request() {

	$method = isset( $_SERVER['REQUEST_METHOD'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
		: '';

	return ( 'HEAD' === strtoupper( $method ) );
}

/**
 * Check if current request is for a static file.
 *
 * @since 1.0.0
 * @param string $request_uri Current request URI.
 * @return bool True if static file request, false otherwise.
 */
function gozer_is_static_file( $request_uri ) {

	$static_extensions = array(
		'css', 'js', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico',
		'bmp', 'avif', 'tiff', 'woff', 'woff2', 'ttf', 'eot', 'otf',
		'map', 'mp3', 'mp4', 'webm', 'ogg', 'wav', 'pdf',
	);

	/**
	 * Filter the list of static file extensions.
	 *
	 * @since 1.0.0
	 * @param array $static_extensions Array of file extensions.
	 */
	$static_extensions = apply_filters( 'gozer_static_extensions', $static_extensions );

	$path      = wp_parse_url( $request_uri, PHP_URL_PATH );
	$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

	return in_array( $extension, $static_extensions, true );
}

/*
 * ==========================================================================
 * CUSTOM EXCEPTION CHECKS
 * ==========================================================================
 */

/**
 * Check if current path is in allowed paths list.
 *
 * @since 1.0.0
 * @param string $request_uri   Current request URI.
 * @param string $allowed_paths Newline-separated list of allowed paths.
 * @return bool True if path is allowed, false otherwise.
 */
function gozer_is_allowed_path( $request_uri, $allowed_paths ) {

	if ( empty( $allowed_paths ) ) {
		return false;
	}

	$paths = preg_split( '/\r\n|\r|\n/', $allowed_paths );
	$paths = array_map( 'trim', $paths );
	$paths = array_filter( $paths );

	if ( empty( $paths ) ) {
		return false;
	}

	$current_path = wp_parse_url( $request_uri, PHP_URL_PATH );
	$current_path = trailingslashit( $current_path );

	// On subdirectory installs the request path includes the install base
	// (e.g. "/web/"), but admins enter paths relative to the site root. Capture
	// that base so each rule can also be matched with it prefixed. It is empty
	// on root installs, so their behavior is unchanged.
	$home_base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

	foreach ( $paths as $allowed ) {
		$allowed = trim( $allowed );

		if ( empty( $allowed ) ) {
			continue;
		}

		// "/" allows the homepage only. It must never reach the prefix check
		// below: every path starts with "/", so treating it as a prefix would
		// silently expose the whole site. The homepage path is taken from
		// home_url() so this also works on subdirectory installs.
		if ( '/' === $allowed ) {
			$home_path = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

			if ( $current_path === $home_path ) {
				return true;
			}
			continue;
		}

		$allowed = trailingslashit( $allowed );

		// Match the rule as typed and, on subdirectory installs, with the
		// install base prefixed (so "/contact/" also matches "/web/contact/").
		$candidates = array( $allowed );

		if ( '' !== $home_base ) {
			$candidates[] = trailingslashit( $home_base . $allowed );
		}

		foreach ( $candidates as $candidate ) {
			if ( $current_path === $candidate ) {
				return true;
			}

			if ( 0 === strpos( $current_path, $candidate ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Check if visitor IP is in allowed IPs list.
 *
 * Supports individual IPs, CIDR notation (192.168.1.0/24),
 * and wildcard patterns (192.168.*).
 *
 * @since 1.0.0
 * @param string $allowed_ips Newline-separated list of allowed IPs/ranges.
 * @return bool True if IP is allowed, false otherwise.
 */
function gozer_is_allowed_ip( $allowed_ips ) {

	if ( empty( $allowed_ips ) ) {
		return false;
	}

	$user_ip = gozer_get_user_ip();

	if ( empty( $user_ip ) ) {
		return false;
	}

	$ip_rules = preg_split( '/\r\n|\r|\n/', $allowed_ips );
	$ip_rules = array_map( 'trim', $ip_rules );
	$ip_rules = array_filter( $ip_rules );

	foreach ( $ip_rules as $rule ) {
		if ( gozer_ip_matches_rule( $user_ip, $rule ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Check if an IP matches a rule (individual, CIDR, or wildcard).
 *
 * @since 1.0.0
 * @param string $ip   IP address to check.
 * @param string $rule Rule to match against.
 * @return bool True if IP matches the rule.
 */
function gozer_ip_matches_rule( $ip, $rule ) {

	$rule = trim( $rule );

	if ( empty( $rule ) ) {
		return false;
	}

	// CIDR notation (192.168.1.0/24).
	if ( false !== strpos( $rule, '/' ) ) {
		return gozer_ip_in_cidr( $ip, $rule );
	}

	// Wildcard pattern (192.168.*).
	if ( false !== strpos( $rule, '*' ) ) {
		return gozer_ip_matches_wildcard( $ip, $rule );
	}

	// Exact match.
	return ( $ip === $rule );
}

/**
 * Check if an IP is within a CIDR range.
 *
 * @since 1.0.0
 * @param string $ip   IP address to check.
 * @param string $cidr CIDR notation.
 * @return bool True if IP is within the CIDR range.
 */
function gozer_ip_in_cidr( $ip, $cidr ) {

	$parts = explode( '/', $cidr );

	if ( 2 !== count( $parts ) ) {
		return false;
	}

	list( $subnet, $mask ) = $parts;
	$mask = (int) $mask;

	if ( ! filter_var( $subnet, FILTER_VALIDATE_IP ) ) {
		return false;
	}

	// IPv4.
	if ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		if ( $mask < 0 || $mask > 32 ) {
			return false;
		}

		$ip_long     = ip2long( $ip );
		$subnet_long = ip2long( $subnet );

		if ( false === $ip_long || false === $subnet_long ) {
			return false;
		}

		$mask_long = -1 << ( 32 - $mask );

		return ( ( $ip_long & $mask_long ) === ( $subnet_long & $mask_long ) );
	}

	// IPv6.
	if ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		if ( $mask < 0 || $mask > 128 ) {
			return false;
		}

		$ip_bin     = inet_pton( $ip );
		$subnet_bin = inet_pton( $subnet );

		if ( false === $ip_bin || false === $subnet_bin ) {
			return false;
		}

		$mask_bin = str_repeat( 'f', intval( $mask / 4 ) );

		switch ( $mask % 4 ) {
			case 1:
				$mask_bin .= '8';
				break;
			case 2:
				$mask_bin .= 'c';
				break;
			case 3:
				$mask_bin .= 'e';
				break;
		}

		$mask_bin = str_pad( $mask_bin, 32, '0' );
		$mask_bin = pack( 'H*', $mask_bin );

		return ( ( $ip_bin & $mask_bin ) === ( $subnet_bin & $mask_bin ) );
	}

	return false;
}

/**
 * Check if an IP matches a wildcard pattern.
 *
 * @since 1.0.0
 * @param string $ip      IP address to check.
 * @param string $pattern Wildcard pattern (e.g., 192.168.*).
 * @return bool True if IP matches the pattern.
 */
function gozer_ip_matches_wildcard( $ip, $pattern ) {

	$regex = str_replace( '.', '\.', $pattern );

	// A trailing "*" matches the rest of the address (one or more octets), so
	// "192.168.*" covers the whole 192.168.x.x range as the docs promise. Any
	// other "*" matches a single octet (e.g. "10.*.*.*").
	if ( '\.*' === substr( $regex, -3 ) ) {
		$regex = substr( $regex, 0, -3 ) . '(\.\d{1,3})+';
	}

	$regex = str_replace( '*', '\d{1,3}', $regex );
	$regex = '/^' . $regex . '$/';

	return (bool) preg_match( $regex, $ip );
}

/**
 * Get the real IP address of the visitor.
 *
 * Proxy headers (CF-Connecting-IP, X-Real-IP, X-Forwarded-For) are only
 * trustworthy behind a reverse proxy or CDN that overwrites them; on a
 * direct-connection site any visitor can forge them and impersonate an
 * allowed IP. So only REMOTE_ADDR is read unless the admin explicitly
 * selects the proxy header their infrastructure sets ("Visitor IP
 * detection" setting), and REMOTE_ADDR stays as the fallback.
 *
 * @since 1.0.0
 * @since 2.1.0 Reads only REMOTE_ADDR by default; a proxy header must be
 *              opted into via the ip_source setting or gozer_ip_headers.
 * @return string Visitor IP address or empty string.
 */
function gozer_get_user_ip() {

	$settings = gozer_get_settings();

	$source_headers = array(
		'cloudflare'      => 'HTTP_CF_CONNECTING_IP',
		'x_real_ip'       => 'HTTP_X_REAL_IP',
		'x_forwarded_for' => 'HTTP_X_FORWARDED_FOR',
	);

	$ip_headers = array( 'REMOTE_ADDR' );

	$source = isset( $settings['ip_source'] ) ? $settings['ip_source'] : 'remote';

	if ( isset( $source_headers[ $source ] ) ) {
		array_unshift( $ip_headers, $source_headers[ $source ] );
	}

	/**
	 * Filter the IP detection headers.
	 *
	 * Headers are tried in order and the first valid IP wins. Only add a
	 * proxy header here if the site really sits behind a proxy that
	 * overwrites it; otherwise visitors can spoof the allowed-IPs exception.
	 *
	 * @since 1.0.0
	 * @param array $ip_headers Array of server variable names.
	 */
	$ip_headers = apply_filters( 'gozer_ip_headers', $ip_headers );

	foreach ( $ip_headers as $header ) {
		if ( ! empty( $_SERVER[ $header ] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );

			if ( 'HTTP_X_FORWARDED_FOR' === $header && false !== strpos( $ip, ',' ) ) {
				// Clients can send their own X-Forwarded-For and proxies append
				// to it, so the first entry is attacker-chosen. Only the last
				// address (added by the proxy in front of this server) is
				// trustworthy.
				$ips = explode( ',', $ip );
				$ip  = trim( end( $ips ) );
			}

			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
	}

	return '';
}

/**
 * Check if visitor's user agent is in allowed list.
 *
 * @since 1.0.0
 * @param string $allowed_agents Newline-separated list of user agent patterns.
 * @return bool True if user agent matches, false otherwise.
 */
function gozer_is_allowed_user_agent( $allowed_agents ) {

	if ( empty( $allowed_agents ) ) {
		return false;
	}

	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] )
		? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
		: '';

	if ( empty( $user_agent ) ) {
		return false;
	}

	$agents = preg_split( '/\r\n|\r|\n/', $allowed_agents );
	$agents = array_map( 'trim', $agents );
	$agents = array_filter( $agents );

	foreach ( $agents as $pattern ) {
		if ( false !== stripos( $user_agent, $pattern ) ) {
			return true;
		}
	}

	return false;
}

/*
 * ==========================================================================
 * BYPASS TOKEN FUNCTIONS
 * ==========================================================================
 */

/**
 * Generate a new bypass token.
 *
 * @since 1.0.0
 * @param int    $hours Number of hours until token expires.
 * @param string $note  Optional note for the token.
 * @return array Token data.
 */
function gozer_generate_bypass_token( $hours = 24, $note = '' ) {

	$token   = wp_generate_password( 32, false );
	$expires = time() + ( absint( $hours ) * HOUR_IN_SECONDS );

	return array(
		'token'   => $token,
		'expires' => $expires,
		'created' => time(),
		'note'    => sanitize_text_field( $note ),
	);
}

/**
 * Validate a bypass token against stored tokens.
 *
 * @since 1.0.0
 * @param string $token  Token to validate.
 * @param array  $tokens Optional. Array of stored tokens. If not provided, will be fetched from options.
 * @return bool True if token is valid, false otherwise.
 */
function gozer_validate_bypass_token( $token, $tokens = null ) {

	if ( empty( $token ) ) {
		return false;
	}

	if ( null === $tokens ) {
		$tokens = get_option( 'gozer_bypass_tokens', array() );
	}

	if ( empty( $tokens ) || ! is_array( $tokens ) ) {
		return false;
	}

	foreach ( $tokens as $stored_token ) {
		if ( isset( $stored_token['token'] ) && hash_equals( $stored_token['token'], $token ) ) {
			if ( isset( $stored_token['expires'] ) && $stored_token['expires'] > time() ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Clean expired bypass tokens.
 *
 * @since 1.0.0
 * @return int Number of tokens removed.
 */
function gozer_clean_expired_tokens() {

	$tokens = get_option( 'gozer_bypass_tokens', array() );

	if ( empty( $tokens ) || ! is_array( $tokens ) ) {
		return 0;
	}

	$now            = time();
	$original_count = count( $tokens );

	$tokens = array_filter(
		$tokens,
		function ( $token ) use ( $now ) {
			return isset( $token['expires'] ) && $token['expires'] > $now;
		}
	);

	update_option( 'gozer_bypass_tokens', array_values( $tokens ) );

	return $original_count - count( $tokens );
}

/**
 * Check if current request has a valid bypass token.
 *
 * Optimized to avoid duplicate database queries by reusing tokens array.
 *
 * @since 1.0.0
 * @return bool True if valid bypass token found.
 */
function gozer_has_valid_bypass_token() {

	$token = '';

	// Get tokens once for reuse.
	$tokens = get_option( 'gozer_bypass_tokens', array() );

	// Check URL parameter.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a bypass token is a shareable public link handed to a client or a contractor, not an action by an authenticated user, so there is no session to tie a nonce to. The value is not trusted: gozer_validate_bypass_token() compares it with hash_equals() against the stored tokens and checks the expiry, and fails closed.
	if ( isset( $_GET['gozer_bypass'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same public link as the line above; see gozer_validate_bypass_token() in this file.
		$token = sanitize_text_field( wp_unslash( $_GET['gozer_bypass'] ) );

		if ( gozer_validate_bypass_token( $token, $tokens ) ) {
			// Set cookie for subsequent requests.
			foreach ( $tokens as $stored_token ) {
				if ( isset( $stored_token['token'] ) && hash_equals( $stored_token['token'], $token ) ) {
					$cookie_expires = isset( $stored_token['expires'] ) ? $stored_token['expires'] : time() + DAY_IN_SECONDS;
					setcookie( 'gozer_bypass', $token, $cookie_expires, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
					break;
				}
			}
			return true;
		}
	}

	// Check cookie.
	if ( isset( $_COOKIE['gozer_bypass'] ) ) {
		$token = sanitize_text_field( wp_unslash( $_COOKIE['gozer_bypass'] ) );
		return gozer_validate_bypass_token( $token, $tokens );
	}

	return false;
}

/*
 * ==========================================================================
 * PAGE CACHE HELPERS
 * ==========================================================================
 */

/**
 * Signal page-cache layers not to cache the current response.
 *
 * Gozer enforces access on `template_redirect`, which does not run when a page
 * cache serves pre-generated HTML. Defining DONOTCACHEPAGE during a block keeps
 * the block response out of the cache so it is never served to the wrong
 * visitor. Respected by WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super
 * Cache, and most hosting and CDN page caches.
 *
 * @since 2.0.0
 * @return void
 */
function gozer_set_donotcachepage() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cache-plugin constant; defining this exact name is the whole point.
	}
}

/**
 * Best-effort purge of known page caches.
 *
 * Hooked to settings changes (and the admin-bar toggle) so that switching the
 * site to private, or editing the whitelist, takes effect immediately instead
 * of waiting for the cache to expire. Every call is guarded, so missing cache
 * plugins are simply skipped.
 *
 * @since 2.0.0
 * @return void
 */
function gozer_maybe_purge_page_cache() {

	// WP Rocket.
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}

	// W3 Total Cache.
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
	}

	// WP Super Cache.
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}

	// LiteSpeed Cache exposes a public action to purge everything.
	if ( has_action( 'litespeed_purge_all' ) ) {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party LiteSpeed Cache action fired intentionally to purge its cache.
	}

	/**
	 * Fires when Gozer asks page caches to purge.
	 *
	 * Lets integrations flush other caches (hosting, CDN, custom) when the
	 * private-mode state or the plugin settings change.
	 *
	 * @since 2.0.0
	 */
	do_action( 'gozer_purge_page_cache' );
}
add_action( 'update_option_gozer_settings', 'gozer_maybe_purge_page_cache' );
