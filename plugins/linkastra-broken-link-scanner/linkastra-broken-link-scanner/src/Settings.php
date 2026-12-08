<?php
/**
 * Plugin settings: defaults, sanitisation and typed read access.
 *
 * Everything reads settings through this class, so a missing, outdated or
 * tampered option can never produce an out-of-range value.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings accessor and sanitiser.
 */
final class Settings {

	/** Default retention: keep results of finished scans for this many days. */
	const DEFAULT_RETENTION_DAYS = 90;

	/** Allowed retention range in days. */
	const MIN_RETENTION_DAYS = 1;
	const MAX_RETENTION_DAYS = 3650;

	/**
	 * Integer settings: key => [ min, max ].
	 */
	const INT_RANGES = array(
		'request_timeout'        => array( 3, 30 ),
		'max_redirects'          => array( 0, 10 ),
		'failures_before_broken' => array( 2, 10 ),
		'failure_window_hours'   => array( 1, 720 ),
		'recheck_ok_days'        => array( 1, 90 ),
		'recheck_broken_days'    => array( 1, 90 ),
		'recheck_blocked_days'   => array( 1, 90 ),
		'posts_per_batch'        => array( 1, 200 ),
		'urls_per_batch'         => array( 1, 100 ),
		'batch_seconds'          => array( 5, 120 ),
		'requests_per_host'      => array( 1, 10 ),
		'scan_hour'              => array( 0, 23 ),
	);

	/** Allowed scan frequencies. */
	const FREQUENCIES = array( 'off', 'daily', 'weekly', 'monthly' );

	/** Limits for exclusion lists (bounded work per URL). */
	const MAX_RULES       = 200;
	const MAX_RULE_LENGTH = 500;

	/**
	 * Default values for every setting.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			// Content. Empty post_types means every public post type.
			'post_types'               => array(),
			'elementor_templates'      => true,
			'elementor_dynamic_tags'   => true,

			// Links. "example.com" also matches subdomains; patterns use * wildcards.
			'check_internal'           => true,
			'exclude_domains'          => array(),
			'exclude_patterns'         => array(),

			// Checking. Temporary failures become "broken" only after
			// failures_before_broken checks spread over failure_window_hours.
			'request_timeout'          => 8,
			'max_redirects'            => 3,
			'allowed_ports'            => array( 80, 443, 8080 ),
			'failures_before_broken'   => 3,
			'failure_window_hours'     => 72,
			'recheck_ok_days'          => 7,
			'recheck_broken_days'      => 7,
			'recheck_blocked_days'     => 3,

			// Scheduling: automatic scans off|daily|weekly|monthly, at scan_hour (site time zone).
			'scan_frequency'           => 'off',
			'scan_hour'                => 3,

			// Performance: one background batch reads up to posts_per_batch posts and
			// checks up to urls_per_batch links, within batch_seconds.
			'posts_per_batch'          => 20,
			'urls_per_batch'           => 10,
			'batch_seconds'            => 20,
			'requests_per_host'        => 2,

			// Admin: WordPress Dashboard widget and admin-bar broken-link counter.
			'dashboard_widget'         => true,
			'admin_bar_counter'        => false,

			// Data.
			'retention_days'           => self::DEFAULT_RETENTION_DAYS,
			'delete_data_on_uninstall' => true,
		);
	}

	/**
	 * All settings merged over defaults (unknown keys dropped).
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$stored = get_option( Keys::OPTION_SETTINGS, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), array_intersect_key( $stored, self::defaults() ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed Null for unknown keys.
	 */
	public static function get( $key ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Retention period in days, clamped to the allowed range.
	 *
	 * @return int
	 */
	public static function retention_days() {
		$days = (int) self::get( 'retention_days' );

		return max( self::MIN_RETENTION_DAYS, min( self::MAX_RETENTION_DAYS, $days ) );
	}

	/**
	 * Sanitise raw input (from the settings form) into a complete, valid settings array.
	 *
	 * Missing checkboxes mean "off"; lists accept arrays or newline/comma separated text.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$public            = self::public_post_types();
		$types             = isset( $input['post_types'] ) ? (array) $input['post_types'] : array();
		$types             = array_values( array_intersect( array_map( 'sanitize_key', $types ), $public ) );
		$out['post_types'] = count( $types ) === count( $public ) ? array() : $types;

		foreach ( array( 'elementor_templates', 'elementor_dynamic_tags', 'check_internal', 'delete_data_on_uninstall', 'dashboard_widget', 'admin_bar_counter' ) as $flag ) {
			$out[ $flag ] = ! empty( $input[ $flag ] );
		}

		$out['exclude_domains']  = self::sanitize_domains( isset( $input['exclude_domains'] ) ? $input['exclude_domains'] : array() );
		$out['exclude_patterns'] = self::sanitize_patterns( isset( $input['exclude_patterns'] ) ? $input['exclude_patterns'] : array() );

		$days                  = isset( $input['retention_days'] ) ? (int) $input['retention_days'] : self::DEFAULT_RETENTION_DAYS;
		$out['retention_days'] = max( self::MIN_RETENTION_DAYS, min( self::MAX_RETENTION_DAYS, $days ) );

		$out['scan_frequency'] = isset( $input['scan_frequency'] ) && in_array( $input['scan_frequency'], self::FREQUENCIES, true ) ? $input['scan_frequency'] : 'off';

		foreach ( self::INT_RANGES as $key => $range ) {
			$value       = isset( $input[ $key ] ) && '' !== $input[ $key ] ? (int) $input[ $key ] : $out[ $key ];
			$out[ $key ] = max( $range[0], min( $range[1], $value ) );
		}

		$out['allowed_ports'] = self::sanitize_ports( isset( $input['allowed_ports'] ) ? $input['allowed_ports'] : $out['allowed_ports'] );

		return $out;
	}

	/**
	 * Allowed ports: 80 and 443 always, plus valid extra ports (max 20).
	 *
	 * @param mixed $value Array or comma/space separated text.
	 * @return int[]
	 */
	private static function sanitize_ports( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[ \t\r\n\f\v,]+/', $value );
		}

		$ports = array( 80, 443 );

		foreach ( (array) $value as $port ) {
			if ( is_scalar( $port ) && \Linkastra\BrokenLinkScanner\Support\Ascii::is_digits( trim( (string) $port ) ) ) {
				$port = (int) $port;
				if ( $port >= 1 && $port <= 65535 ) {
					$ports[] = $port;
				}
			}
		}

		$ports = array_values( array_unique( $ports ) );
		sort( $ports );

		return array_slice( $ports, 0, 20 );
	}

	/**
	 * Public post types that can be scanned (never attachments).
	 *
	 * @return string[]
	 */
	public static function public_post_types() {
		$types = array_values( array_unique( array_merge( array( 'post', 'page' ), get_post_types( array( 'public' => true ) ) ) ) );

		return array_values( array_diff( $types, array( 'attachment' ) ) );
	}

	/**
	 * Split a list given as array or text.
	 *
	 * @param mixed $value Array or newline/comma separated text.
	 * @return string[]
	 */
	public static function split_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,]+/', $value );
		}

		$items = array();

		foreach ( (array) $value as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			// Markup is never valid in a domain or URL rule: drop the entry rather than
			// strip tags and keep a different, unintended rule.
			if ( false !== strpbrk( $item, '<>' ) ) {
				continue;
			}
			$item = trim( $item );
			if ( '' !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Domains: lowercased hosts, optional leading "*." , no scheme/path.
	 *
	 * @param mixed $value Raw list.
	 * @return string[]
	 */
	private static function sanitize_domains( $value ) {
		$out = array();

		foreach ( self::split_list( $value ) as $item ) {
			$item = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $item );
			$item = preg_replace( '#^[a-z][a-z0-9+.\-]*://#', '', $item );
			// Pasted URL → host.
			$item = preg_replace( '#[/?\#].*$#', '', $item );
			$item = preg_replace( '#:\d+$#', '', $item );
			$item = trim( $item, ". \t" );

			if ( '' !== $item && strlen( $item ) <= 253 && preg_match( '/^(\*\.)?[a-z0-9\x{00a1}-\x{ffff}]([a-z0-9\x{00a1}-\x{ffff}\-.]*[a-z0-9\x{00a1}-\x{ffff}])?$/u', $item ) ) {
				$out[] = $item;
			}
		}

		return array_slice( array_values( array_unique( $out ) ), 0, self::MAX_RULES );
	}

	/**
	 * URL patterns: trimmed, length-capped, de-duplicated.
	 *
	 * @param mixed $value Raw list.
	 * @return string[]
	 */
	private static function sanitize_patterns( $value ) {
		$out = array();

		foreach ( self::split_list( $value ) as $item ) {
			$item = (string) preg_replace( '/[ \t\r\n\f\v]+/', '', $item );
			if ( '' !== $item && strlen( $item ) <= self::MAX_RULE_LENGTH ) {
				$out[] = $item;
			}
		}

		return array_slice( array_values( array_unique( $out ) ), 0, self::MAX_RULES );
	}
}
