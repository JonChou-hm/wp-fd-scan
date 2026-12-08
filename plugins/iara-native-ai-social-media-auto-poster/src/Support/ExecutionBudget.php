<?php
/**
 * Per-request safeguards for queue work executed by web WP-Cron.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Support;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExecutionBudget {
	const WEB_SECONDS = 70;
	const HTTP_SECONDS = 15;
	const AI_HTTP_SECONDS = 55;

	/** @var float */
	private static $deadline = 0.0;

	/** @var bool AI Client calls may require longer than ordinary social API calls. */
	private static $ai_request = false;

	/**
	 * Scope transport limits to a single web queue job, not other WP requests.
	 * CLI workers are isolated from the web PHP-FPM pool and remain unrestricted.
	 *
	 * @return void
	 */
	public static function begin() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		self::$deadline = microtime( true ) + self::WEB_SECONDS;
		self::$ai_request = false;
		add_filter( 'http_request_args', array( __CLASS__, 'limit_request' ), PHP_INT_MAX, 2 );
		add_filter( 'pre_http_request', array( __CLASS__, 'reject_exhausted' ), PHP_INT_MAX, 3 );
	}

	/** Release filters even after a failed job. */
	public static function end() {
		if ( 0.0 === self::$deadline ) {
			return;
		}
		remove_filter( 'http_request_args', array( __CLASS__, 'limit_request' ), PHP_INT_MAX );
		remove_filter( 'pre_http_request', array( __CLASS__, 'reject_exhausted' ), PHP_INT_MAX );
		self::$deadline = 0.0;
		self::$ai_request = false;
	}

	/**
	 * Avoid starting a new network publication when no useful time remains.
	 * This check is before the publication side effect, so it is safe to retry.
	 *
	 * @param int $seconds Minimum remaining time.
	 * @return void
	 * @throws RemoteException When the worker is near its deadline.
	 */
	public static function require_time( $seconds = 5 ) {
		if ( self::$deadline > 0.0 && self::remaining() < $seconds ) {
			throw new RemoteException( 'Web queue execution budget exhausted before publishing.', 0, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not output as HTML.
		}
	}

	/** Mark the provider-agnostic AI Client operation for a longer request limit. */
	public static function begin_ai() {
		self::$ai_request = true;
	}

	/** Restore the shorter social-API transport limit after AI generation. */
	public static function end_ai() {
		self::$ai_request = false;
	}

	/**
	 * Bound every WordPress HTTP call made during this web job, including AI Client.
	 * An HTTP timeout is not a process kill; the deadline is checked before each call.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public static function limit_request( $args, $url ) {
		unset( $url );
		if ( self::$deadline <= 0.0 ) {
			return $args;
		}
		$maximum = self::$ai_request ? self::AI_HTTP_SECONDS : self::HTTP_SECONDS;
		$requested = isset( $args['timeout'] ) ? (float) $args['timeout'] : $maximum;
		$available = max( 1.0, floor( self::remaining() - 2 ) );
		$args['timeout'] = max( 1.0, min( $maximum, $requested > 0 ? $requested : $maximum, $available ) );
		return $args;
	}

	/**
	 * Prevent additional remote calls after the job has exhausted its budget.
	 *
	 * @param false|array|WP_Error $pre  Short-circuit response.
	 * @param array                $args Request arguments.
	 * @param string               $url  Request URL.
	 * @return false|array|WP_Error
	 */
	public static function reject_exhausted( $pre, $args, $url ) {
		unset( $args, $url );
		if ( false !== $pre || self::$deadline <= 0.0 || self::remaining() >= 3 ) {
			return $pre;
		}
		return new WP_Error( 'inaismap_queue_budget', 'Iara queue web execution budget exhausted.' );
	}

	/** @return float Seconds remaining. */
	public static function remaining() {
		return 0.0 === self::$deadline ? PHP_FLOAT_MAX : max( 0.0, self::$deadline - microtime( true ) );
	}
}
