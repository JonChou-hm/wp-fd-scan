<?php
/**
 * User exclusion rules: which normalised URLs are never queued for checking.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Url;

use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Domain, pattern and internal-link exclusions.
 *
 * Patterns use "*" wildcards only (no user-supplied regular expressions),
 * so a rule can never cause catastrophic backtracking.
 */
final class ExclusionRules {

	const REASON_DOMAIN   = 'excluded_domain';
	const REASON_PATTERN  = 'excluded_pattern';
	const REASON_INTERNAL = 'internal_link';
	const REASON_FILTER   = 'excluded_by_filter';

	/**
	 * Excluded domains (lowercase, punycode).
	 *
	 * @var string[]
	 */
	private $domains;

	/**
	 * Compiled pattern regexes.
	 *
	 * @var string[]
	 */
	private $patterns = array();

	/**
	 * Whether links to this site are checked.
	 *
	 * @var bool
	 */
	private $check_internal;

	/**
	 * This site's host (lowercase, punycode).
	 *
	 * @var string
	 */
	private $site_host;

	/**
	 * Constructor.
	 *
	 * @param string[] $domains        Domains ("example.com" also matches subdomains; "*.example.com" only subdomains).
	 * @param string[] $patterns       Wildcard patterns matched against the full URL, case-insensitively.
	 * @param bool     $check_internal Whether links to this site are checked.
	 * @param string   $site_host      This site's host.
	 */
	public function __construct( array $domains = array(), array $patterns = array(), $check_internal = true, $site_host = '' ) {
		$this->domains = array();

		foreach ( $domains as $domain ) {
			$wild = 0 === strpos( $domain, '*.' );
			$host = UrlNormalizer::normalize_host( $wild ? substr( $domain, 2 ) : $domain );
			if ( null !== $host ) {
				$this->domains[] = ( $wild ? '*.' : '' ) . $host;
			}
		}

		foreach ( $patterns as $pattern ) {
			$pattern = (string) $pattern;
			if ( '' !== $pattern ) {
				$this->patterns[] = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
			}
		}

		$this->check_internal = (bool) $check_internal;
		$this->site_host      = (string) UrlNormalizer::normalize_host( (string) $site_host );
	}

	/**
	 * Rules from the saved settings.
	 *
	 * @return self
	 */
	public static function from_settings() {
		$host = \Linkastra\BrokenLinkScanner\Support\UrlParts::host( home_url( '/' ) );

		return new self(
			(array) Settings::get( 'exclude_domains' ),
			(array) Settings::get( 'exclude_patterns' ),
			(bool) Settings::get( 'check_internal' ),
			is_string( $host ) ? $host : ''
		);
	}

	/**
	 * Why a normalised URL is excluded, or '' if it should be checked.
	 *
	 * @param string $url Normalised absolute URL.
	 * @return string Reason code or ''.
	 */
	public function reason( $url ) {
		$host = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( \Linkastra\BrokenLinkScanner\Support\UrlParts::host( $url ) );

		if ( ! $this->check_internal && '' !== $this->site_host && self::host_matches( $host, $this->site_host, false ) ) {
			return self::REASON_INTERNAL;
		}

		foreach ( $this->domains as $domain ) {
			$wild = 0 === strpos( $domain, '*.' );
			if ( self::host_matches( $host, $wild ? substr( $domain, 2 ) : $domain, $wild ) ) {
				return self::REASON_DOMAIN;
			}
		}

		foreach ( $this->patterns as $regex ) {
			if ( preg_match( $regex, $url ) ) {
				return self::REASON_PATTERN;
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters whether a URL is excluded from checking.
			 *
			 * @param bool   $exclude Whether to exclude.
			 * @param string $url     Normalised URL.
			 */
			if ( apply_filters( 'linkastra_bls_exclude_url', false, $url ) ) {
				return self::REASON_FILTER;
			}
		}

		return '';
	}

	/**
	 * Host equality or subdomain match.
	 *
	 * @param string $host            Host being tested.
	 * @param string $domain          Rule domain.
	 * @param bool   $subdomains_only "*.domain" rule: match subdomains, not the domain itself.
	 * @return bool
	 */
	private static function host_matches( $host, $domain, $subdomains_only ) {
		if ( '' === $host || '' === $domain ) {
			return false;
		}

		$is_sub = strlen( $host ) > strlen( $domain ) && substr( $host, -strlen( $domain ) - 1 ) === '.' . $domain;

		return $subdomains_only ? $is_sub : ( $host === $domain || $is_sub );
	}
}
