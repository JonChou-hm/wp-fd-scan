<?php
/**
 * The grace-period state machine: turns the cached license status into the
 * effective state the plugin should act on right now.
 *
 * The whole point is honesty when the server can't be reached. The daily check
 * only refreshes the cached status (and its checked_at) on a DEFINITIVE answer;
 * a transport failure leaves the last known-good status untouched. So the age
 * of checked_at is the signal: a recently-confirmed "active" is trusted; one
 * that hasn't been reconfirmed for a while is in a grace window where Pro stays
 * on but the admin is told verification is failing; and once the grace window
 * closes, Pro degrades — never a silent kill, and never a silent pretence that
 * all is fine. A definitive non-active answer (expired/revoked/invalid) is
 * acted on directly, not graced.
 *
 * Pure and unit-tested: given the cached status and "now", it returns the
 * effective state, the feature gate, and which admin notice (if any) to show.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License grace-period evaluation.
 */
class ABDS_SEO_License_Grace {

	/**
	 * Hours after which a confirmed status is considered stale — a daily check
	 * should have refreshed it by now, so we're relying on the cache.
	 */
	const STALE_HOURS = 25;

	/**
	 * Minimum grace window in hours (the brief's >=72h): how long a last-good
	 * "active" keeps Pro alive while verification keeps failing.
	 */
	const GRACE_HOURS = 72;

	/** Feature gates. */
	const GATE_PRO  = 'pro';
	const GATE_FREE = 'free';

	/** Effective states. */
	const STATE_ACTIVE        = 'active';
	const STATE_GRACE         = 'grace';
	const STATE_GRACE_EXPIRED = 'grace_expired';
	const STATE_EXPIRED       = 'expired';
	const STATE_REVOKED       = 'revoked';
	const STATE_INVALID       = 'invalid';
	const STATE_UNLICENSED    = 'unlicensed';

	/**
	 * Evaluates the cached status into an effective decision.
	 *
	 * @param array  $cached Cached status (status, checked_at, ...).
	 * @param string $now    Current time as 'Y-m-d H:i:s'.
	 * @return array{gate:string, state:string, notice:string, age_hours:?int, grace_remaining_hours:?int}
	 */
	public static function evaluate( array $cached, string $now ): array {
		$status = (string) ( $cached['status'] ?? '' );

		if ( '' === $status || ABDS_SEO_License_Status_Names::NONE === $status ) {
			return self::result( self::GATE_FREE, self::STATE_UNLICENSED, 'none' );
		}

		if ( ABDS_SEO_License_Status_Names::ACTIVE === $status ) {
			return self::evaluate_active( (string) ( $cached['checked_at'] ?? '' ), $now );
		}

		switch ( $status ) {
			case ABDS_SEO_License_Status_Names::EXPIRED:
				return self::result( self::GATE_FREE, self::STATE_EXPIRED, 'expired' );
			case ABDS_SEO_License_Status_Names::REVOKED:
				return self::result( self::GATE_FREE, self::STATE_REVOKED, 'revoked' );
			case ABDS_SEO_License_Status_Names::NOT_FOUND:
			case ABDS_SEO_License_Status_Names::SITE_LIMIT:
				return self::result( self::GATE_FREE, self::STATE_INVALID, 'invalid' );
			default:
				return self::result( self::GATE_FREE, self::STATE_INVALID, 'none' );
		}
	}

	/**
	 * Resolves an "active" cached status against the age of its last successful
	 * check.
	 *
	 * @param string $checked_at Last successful check time.
	 * @param string $now        Now.
	 * @return array
	 */
	protected static function evaluate_active( string $checked_at, string $now ): array {
		$age = self::age_hours( $checked_at, $now );

		// No usable timestamp on an "active" status: can't vouch for it — treat
		// as grace already expired rather than trusting it forever.
		if ( null === $age ) {
			return self::result( self::GATE_FREE, self::STATE_GRACE_EXPIRED, 'grace_expired', null );
		}

		if ( $age <= self::STALE_HOURS ) {
			return self::result( self::GATE_PRO, self::STATE_ACTIVE, 'none', $age );
		}

		if ( $age <= self::GRACE_HOURS ) {
			return self::result( self::GATE_PRO, self::STATE_GRACE, 'grace', $age, self::GRACE_HOURS - $age );
		}

		return self::result( self::GATE_FREE, self::STATE_GRACE_EXPIRED, 'grace_expired', $age );
	}

	/**
	 * Whole hours between a stored time and now (both compared in UTC). Null
	 * when the stored time is missing or unparseable.
	 *
	 * @param string $checked_at Stored time.
	 * @param string $now        Now.
	 * @return int|null
	 */
	protected static function age_hours( string $checked_at, string $now ): ?int {
		if ( '' === $checked_at ) {
			return null;
		}

		$c = strtotime( $checked_at . ' UTC' );
		$n = strtotime( $now . ' UTC' );

		if ( false === $c || false === $n ) {
			return null;
		}

		// 3600s/hour as a literal (not HOUR_IN_SECONDS) so this class stays
		// WP-free and unit-testable without a WordPress bootstrap.
		return (int) floor( ( $n - $c ) / 3600 );
	}

	/**
	 * Assembles a result array.
	 *
	 * @param string   $gate      Feature gate.
	 * @param string   $state     Effective state.
	 * @param string   $notice    Notice code ('none' = show nothing).
	 * @param int|null $age       Age in hours, if known.
	 * @param int|null $remaining Grace hours remaining, if in grace.
	 * @return array
	 */
	protected static function result( string $gate, string $state, string $notice, ?int $age = null, ?int $remaining = null ): array {
		return array(
			'gate'                  => $gate,
			'state'                 => $state,
			'notice'                => $notice,
			'age_hours'             => $age,
			'grace_remaining_hours' => $remaining,
		);
	}
}
