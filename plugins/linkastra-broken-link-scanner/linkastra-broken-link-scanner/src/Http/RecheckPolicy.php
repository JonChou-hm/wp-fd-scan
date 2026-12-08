<?php
/**
 * Turns a check result plus the URL's history into the stored status.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status and retry policy (ADR-008, revised in Phase 6).
 *
 * Stored statuses: ok, redirect_ok, broken, blocked, server_error, unverified, skipped.
 *
 * - Definitive answers (404/410) → broken at once.
 * - Strong signals (domain not found while DNS works, other 4xx, redirect
 *   loops) → broken at once, marked "_unconfirmed", rechecked after 1 hour;
 *   a second failure confirms, a success flips the link back to OK.
 * - Temporary problems (timeouts, connection/TLS errors, 5xx, 429) → never
 *   broken on one failure: unverified/server_error until they have failed
 *   N times spread over at least W hours.
 * - Blocked (401/403/bot protection) → never broken.
 * - Problems on our side (this server's DNS down) → nothing recorded against
 *   the link; retried later.
 */
final class RecheckPolicy {

	const HOUR = 3600;
	const DAY  = 86400;

	/** Minimum time between a first strong failure and the check that confirms it. */
	const MIN_CONFIRM_GAP = 1800;

	/** Back-off for temporary failures, by failure count (seconds). */
	const BACKOFF = array( 3600, 21600, 86400 );

	/**
	 * Policy settings.
	 *
	 * @var array{failures_before_broken:int, failure_window_hours:int, recheck_ok_days:int, recheck_broken_days:int, recheck_blocked_days:int}
	 */
	private $cfg;

	/**
	 * Constructor.
	 *
	 * @param array $cfg Settings (see Settings::defaults()).
	 */
	public function __construct( array $cfg ) {
		$this->cfg = array_merge(
			array(
				'failures_before_broken' => 3,
				'failure_window_hours'   => 72,
				'recheck_ok_days'        => 7,
				'recheck_broken_days'    => 7,
				'recheck_blocked_days'   => 3,
			),
			array_intersect_key( $cfg, array_flip( array( 'failures_before_broken', 'failure_window_hours', 'recheck_ok_days', 'recheck_broken_days', 'recheck_blocked_days' ) ) )
		);
	}

	/**
	 * Fields to store for a URL after a check.
	 *
	 * @param object|null $prev   Previous URL row (status, error_code, fail_count, first_failed_at, last_checked_at) or null.
	 * @param CheckResult $result Check result.
	 * @param int         $now    Unix time.
	 * @return array<string, mixed> Columns for UrlRepository::update_check().
	 */
	public function apply( $prev, CheckResult $result, $now ) {
		$prev_status = $prev && isset( $prev->status ) ? (string) $prev->status : 'pending';
		$prev_error  = $prev && isset( $prev->error_code ) ? (string) $prev->error_code : '';
		$prev_fails  = $prev && isset( $prev->fail_count ) ? (int) $prev->fail_count : 0;
		$prev_first  = $prev && ! empty( $prev->first_failed_at ) ? strtotime( $prev->first_failed_at . ' UTC' ) : 0;
		$was_failing = in_array( $prev_status, array( 'broken', 'server_error', 'unverified' ), true );
		$prev_check  = $prev && ! empty( $prev->last_checked_at ) ? strtotime( $prev->last_checked_at . ' UTC' ) : 0;

		$fields = array(
			'http_code'       => $result->http_code,
			'final_url'       => '' === $result->final_url ? null : $result->final_url,
			'checked_method'  => $result->method,
			'last_checked_at' => gmdate( 'Y-m-d H:i:s', $now ),
		);

		switch ( $result->category ) {
			case CheckResult::OK:
			case CheckResult::REDIRECT_OK:
				return $fields + array(
					'status'          => $result->category,
					'error_code'      => '',
					'fail_count'      => 0,
					'first_failed_at' => null,
					'next_check_at'   => self::at( $now + $this->cfg['recheck_ok_days'] * self::DAY ),
				);

			case CheckResult::BROKEN:
				return $fields + $this->failure( $was_failing, $prev_fails, $prev_first, $now ) + array(
					'status'        => 'broken',
					'error_code'    => $result->error_code,
					'next_check_at' => self::at( $now + $this->cfg['recheck_broken_days'] * self::DAY ),
				);

			case CheckResult::LIKELY_BROKEN:
				// Confirmation needs the same failure again, at least 30 minutes after the
				// previous check, so a quick manual recheck cannot "confirm" a momentary glitch.
				$confirmed = $prev_fails >= 1 && 'broken' === $prev_status
					&& ( $prev_error === $result->error_code || $prev_error === $result->error_code . '_unconfirmed' )
					&& $now - $prev_check >= self::MIN_CONFIRM_GAP;

				return $fields + $this->failure( $was_failing, $prev_fails, $prev_first, $now ) + array(
					'status'        => 'broken',
					'error_code'    => $confirmed ? $result->error_code : $result->error_code . '_unconfirmed',
					'next_check_at' => self::at( $now + ( $confirmed ? $this->cfg['recheck_broken_days'] * self::DAY : self::HOUR ) ),
				);

			case CheckResult::BLOCKED:
				return $fields + array(
					'status'          => 'blocked',
					'error_code'      => $result->error_code,
					'fail_count'      => 0,
					'first_failed_at' => null,
					'next_check_at'   => self::at( $now + $this->cfg['recheck_blocked_days'] * self::DAY ),
				);

			case CheckResult::SERVER_ERROR:
			case CheckResult::TEMPORARY:
				$failure = $this->failure( $was_failing, $prev_fails, $prev_first, $now );
				$first   = strtotime( $failure['first_failed_at'] . ' UTC' );
				$window  = $this->cfg['failure_window_hours'] * self::HOUR;

				if ( $failure['fail_count'] >= $this->cfg['failures_before_broken'] && $now - $first >= $window ) {
					return $fields + $failure + array(
						'status'        => 'broken',
						'error_code'    => 'persistent_' . $result->error_code,
						'next_check_at' => self::at( $now + $this->cfg['recheck_broken_days'] * self::DAY ),
					);
				}

				$backoff = self::BACKOFF[ min( $failure['fail_count'], count( self::BACKOFF ) ) - 1 ];

				return $fields + $failure + array(
					'status'        => CheckResult::SERVER_ERROR === $result->category ? 'server_error' : 'unverified',
					'error_code'    => $result->error_code,
					'next_check_at' => self::at( $now + $backoff ),
				);

			case CheckResult::NOT_CHECKED:
				// Not the link's fault: keep its status and history, try again soon.
				return array(
					'last_checked_at' => gmdate( 'Y-m-d H:i:s', $now ),
					'next_check_at'   => self::at( $now + self::HOUR ),
				);

			case CheckResult::SKIPPED:
			default:
				return $fields + array(
					'status'          => 'skipped',
					'error_code'      => $result->error_code,
					'fail_count'      => 0,
					'first_failed_at' => null,
					// The site could not reach itself, or cURL is missing: retry daily (it may change);
					// other unsafe targets do not change, so once a month is enough.
					'next_check_at'   => self::at( $now + ( in_array( $result->error_code, array( UrlSafetyGuard::OWN_SITE_UNREACHABLE, 'curl_required' ), true ) ? self::DAY : 30 * self::DAY ) ),
				);
		}//end switch
	}

	/**
	 * Failure counters: continue the current failure streak or start a new one.
	 *
	 * @param bool $was_failing Previous status was a failure.
	 * @param int  $prev_fails  Previous count.
	 * @param int  $prev_first  Previous first-failure time (0 if none).
	 * @param int  $now         Now.
	 * @return array{fail_count:int, first_failed_at:string}
	 */
	private function failure( $was_failing, $prev_fails, $prev_first, $now ) {
		$streak = $was_failing && $prev_first > 0;

		return array(
			'fail_count'      => min( 255, $streak ? $prev_fails + 1 : 1 ),
			'first_failed_at' => gmdate( 'Y-m-d H:i:s', $streak ? $prev_first : $now ),
		);
	}

	/**
	 * MySQL UTC datetime.
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	private static function at( $ts ) {
		return gmdate( 'Y-m-d H:i:s', $ts );
	}
}
