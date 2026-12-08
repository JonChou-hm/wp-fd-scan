<?php
/**
 * Align PHP execution limits, agent wall-clock budget, and HTTP timeouts for one chat turn.
 *
 * Shared hosting often caps max_execution_time at 30–60s while wp_remote_post retries can
 * request 150s+. This class keeps those layers consistent so turns fail with JSON errors
 * instead of silent PHP fatals.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Turn_Time_Budget
 */
class Kinedio_Turn_Time_Budget {

	/**
	 * Minimum seconds for a single Anthropic HTTP call.
	 */
	const MIN_HTTP_TIMEOUT = 10.0;

	/**
	 * Whether a turn budget is active for this request.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Turn start (microtime true).
	 *
	 * @var float
	 */
	private static $started_at = 0.0;

	/**
	 * Wall-clock budget for the agent loop (seconds).
	 *
	 * @var float
	 */
	private static $wall_budget = 90.0;

	/**
	 * Effective PHP execution ceiling after optional set_time_limit (0 = unlimited / unknown).
	 *
	 * @var float
	 */
	private static $php_ceiling = 0.0;

	/**
	 * Start budgeting for the current chat turn (call once per AJAX turn).
	 *
	 * @return void
	 */
	public static function begin() {
		if ( self::$active ) {
			return;
		}

		self::$started_at = microtime( true );
		self::$active     = true;

		$requested_php = (int) apply_filters( 'kinedio_ajax_max_execution_time', 120 );
		$requested_php = max( 0, min( 300, $requested_php ) );

		$ini_before = (int) ini_get( 'max_execution_time' );
		if ( $requested_php > 0 && function_exists( 'set_time_limit' ) ) {
			// Extends the execution window for long Anthropic API turns; guarded by function_exists and silenced for hosts where it is disabled.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
			@set_time_limit( $requested_php );
		}
		$ini_after = (int) ini_get( 'max_execution_time' );

		if ( $ini_after > 0 ) {
			self::$php_ceiling = (float) $ini_after;
		} elseif ( $ini_before > 0 ) {
			self::$php_ceiling = (float) $ini_before;
		} elseif ( $requested_php > 0 ) {
			self::$php_ceiling = (float) $requested_php;
		} else {
			self::$php_ceiling = 0.0;
		}

		$requested_wall = (float) apply_filters( 'kinedio_agent_loop_wall_clock_budget', 90.0 );
		$requested_wall = max( 30.0, min( 300.0, $requested_wall ) );

		$shutdown_margin = (float) apply_filters( 'kinedio_turn_time_shutdown_margin', 5.0 );
		$shutdown_margin = max( 2.0, min( 30.0, $shutdown_margin ) );

		if ( self::$php_ceiling > 0 ) {
			self::$wall_budget = min( $requested_wall, max( 30.0, self::$php_ceiling - $shutdown_margin ) );
		} else {
			self::$wall_budget = $requested_wall;
		}

		/**
		 * Fires after the turn time budget is computed (diagnostics / hosting tweaks).
		 *
		 * @param float $wall_budget   Seconds allowed for the agent loop wall clock.
		 * @param float $php_ceiling   Effective PHP max execution (0 = unlimited).
		 * @param int   $ini_before    ini max_execution_time before set_time_limit.
		 * @param int   $ini_after     ini max_execution_time after set_time_limit.
		 */
		do_action( 'kinedio_turn_time_budget_begin', self::$wall_budget, self::$php_ceiling, $ini_before, $ini_after );
	}

	/**
	 * Whether a turn time budget is currently active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return self::$active;
	}

	/**
	 * Wall-clock budget for Kinedio_Agent_Loop (seconds).
	 *
	 * @return float
	 */
	public static function get_wall_clock_budget() {
		if ( ! self::$active ) {
			$requested = (float) apply_filters( 'kinedio_agent_loop_wall_clock_budget', 90.0 );
			return max( 30.0, min( 300.0, $requested ) );
		}
		return self::$wall_budget;
	}

	/**
	 * Seconds elapsed since begin().
	 *
	 * @return float
	 */
	public static function elapsed_seconds() {
		if ( ! self::$active || self::$started_at <= 0 ) {
			return 0.0;
		}
		return max( 0.0, microtime( true ) - self::$started_at );
	}

	/**
	 * Remaining wall-clock seconds before the turn budget is exhausted.
	 *
	 * @return float
	 */
	public static function remaining_seconds() {
		if ( ! self::$active ) {
			return PHP_FLOAT_MAX;
		}
		return max( 0.0, self::$wall_budget - self::elapsed_seconds() );
	}

	/**
	 * HTTP timeout for one Anthropic Messages API call (capped by remaining turn budget).
	 *
	 * @param array<string,mixed>|null $payload Optional request payload for filters.
	 * @return float
	 */
	public static function resolve_http_timeout( $payload = null ) {
		$default = (float) apply_filters( 'kinedio_anthropic_timeout', 60.0, $payload );
		$default = max( self::MIN_HTTP_TIMEOUT, $default );

		if ( ! self::$active ) {
			return $default;
		}

		$tool_margin = (float) apply_filters( 'kinedio_turn_time_tool_margin', 12.0 );
		$tool_margin = max( 0.0, min( 45.0, $tool_margin ) );

		$cap = max( self::MIN_HTTP_TIMEOUT, self::remaining_seconds() - $tool_margin );
		return min( $default, $cap );
	}

	/**
	 * Retry timeout after a network timeout, or null when retry would exceed the turn budget.
	 *
	 * @param float $first_timeout Timeout used on the first attempt (seconds).
	 * @return float|null
	 */
	public static function resolve_retry_http_timeout( $first_timeout ) {
		$first_timeout = max( self::MIN_HTTP_TIMEOUT, (float) $first_timeout );

		if ( ! self::$active ) {
			return max( 90.0, $first_timeout ) + 60.0;
		}

		$min_retry_budget = (float) apply_filters( 'kinedio_turn_time_min_retry_budget', 20.0 );
		$min_retry_budget = max( self::MIN_HTTP_TIMEOUT, min( 120.0, $min_retry_budget ) );

		$remaining = self::remaining_seconds();
		if ( $remaining < $min_retry_budget ) {
			return null;
		}

		$ideal  = max( 90.0, $first_timeout ) + 60.0;
		$capped = min( $ideal, max( self::MIN_HTTP_TIMEOUT, $remaining - 2.0 ) );

		if ( $capped < $min_retry_budget ) {
			return null;
		}

		return $capped;
	}

	/**
	 * True when there is not enough turn budget left to start another HTTP call.
	 *
	 * @return bool
	 */
	public static function is_exhausted_for_http() {
		if ( ! self::$active ) {
			return false;
		}
		return self::remaining_seconds() < ( self::MIN_HTTP_TIMEOUT + 2.0 );
	}

	/**
	 * Build a user-facing WP_Error when the turn budget is exhausted mid-loop.
	 *
	 * @return \WP_Error
	 */
	public static function exhausted_error() {
		return new WP_Error(
			'kinedio_turn_time_exhausted',
			__( 'This request is taking too long on this server. Try a shorter question or try again shortly.', 'kinedio-personal-shopper' )
		);
	}

	/**
	 * Normalize network timeout WP_Errors to a stable plugin code for the chat UI.
	 *
	 * @param \WP_Error $error HTTP error from wp_remote_post.
	 * @return \WP_Error
	 */
	public static function wrap_http_timeout_error( WP_Error $error ) {
		if ( ! self::is_timeout_error( $error ) ) {
			return $error;
		}

		return new WP_Error(
			'kinedio_http_timeout',
			__( 'The assistant service did not respond in time. Please try again with a shorter question.', 'kinedio-personal-shopper' ),
			array(
				'http_code'    => $error->get_error_code(),
				'http_message' => $error->get_error_message(),
			)
		);
	}

	/**
	 * Whether an HTTP error represents a request timeout.
	 *
	 * @param \WP_Error $error HTTP error.
	 * @return bool
	 */
	public static function is_timeout_error( WP_Error $error ) {
		$message = trim( (string) $error->get_error_message() );
		if ( '' === $message ) {
			return false;
		}
		$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $message, 'UTF-8' ) : strtolower( $message );
		return false !== strpos( $needle, 'curl error 28' )
			|| false !== strpos( $needle, 'operation timed out' )
			|| false !== strpos( $needle, 'connection timed out' );
	}
}
