<?php
/**
 * Cheap pre-check: should this request be looked at at all?
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Decides from already-known request facts, before any database access. Pure PHP, no WordPress calls.
 */
final class Request_Guard {

	/**
	 * Context flags that make a request ineligible when truthy.
	 */
	const BLOCKING_FLAGS = array( 'is_admin', 'is_ajax', 'is_cron', 'is_rest', 'is_feed', 'is_robots', 'is_404', 'is_logged_in' );

	/**
	 * Excluded path prefixes without a trailing slash.
	 *
	 * @var string[]
	 */
	private $excluded = array();

	/**
	 * Sets the excluded path prefixes.
	 *
	 * @param array $excluded_paths Prefixes such as "/private". "/" itself is ignored.
	 */
	public function __construct( array $excluded_paths ) {
		foreach ( $excluded_paths as $prefix ) {
			if ( ! is_string( $prefix ) ) {
				continue;
			}
			$prefix = rtrim( Path_Normalizer::normalize( $prefix ), '/' );
			if ( '' !== $prefix ) {
				$this->excluded[] = $prefix;
			}
		}
	}

	/**
	 * Whether the request may be logged.
	 *
	 * @param array $context Keys: method, path, and the BLOCKING_FLAGS booleans.
	 * @return bool
	 */
	public function should_track( array $context ) {
		if ( 'GET' !== ( $context['method'] ?? '' ) ) {
			return false;
		}

		foreach ( self::BLOCKING_FLAGS as $flag ) {
			if ( ! empty( $context[ $flag ] ) ) {
				return false;
			}
		}

		return ! $this->is_excluded_path( $context['path'] ?? '/' );
	}

	/**
	 * Whether a path falls under an excluded prefix ("/private" matches "/private" and "/private/x", not "/privateer").
	 *
	 * @param string $path Normalised path.
	 * @return bool
	 */
	public function is_excluded_path( $path ) {
		foreach ( $this->excluded as $prefix ) {
			if ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
				return true;
			}
		}
		return false;
	}
}
