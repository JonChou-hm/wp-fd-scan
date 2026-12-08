<?php
/**
 * Shared-instance accessor for ABDS_SEO_License_Gate (F1.3 consolidation).
 *
 * Every call site that used to do `new ABDS_SEO_License_Gate()` inline
 * (~9 of them across the free plugin and the Pro add-on) now goes through
 * ABDS_SEO_License_Accessor::gate() instead. This is purely a construction-
 * site consolidation, not a new gating architecture: ABDS_SEO_Feature_Map
 * and ABDS_SEO_License_Gate were already the plugin's single source of
 * truth for what's Free/Pro (see those classes' own docblocks) — no
 * scattered ad-hoc `if ($plan === 'pro')`-style checks existed to migrate.
 * The actual gain is (a) one shared instance per request instead of ~9
 * separately-constructed ones, each redundantly re-resolving the same
 * effective tier, and (b) one place a regression test can assert against.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the one ABDS_SEO_License_Gate instance for the current request.
 */
class ABDS_SEO_License_Accessor {

	/**
	 * The shared instance, lazily created.
	 *
	 * @var ABDS_SEO_License_Gate|null
	 */
	protected static ?ABDS_SEO_License_Gate $instance = null;

	/**
	 * Returns the shared License_Gate instance, creating it on first call.
	 *
	 * @return ABDS_SEO_License_Gate
	 */
	public static function gate(): ABDS_SEO_License_Gate {
		if ( null === self::$instance ) {
			self::$instance = new ABDS_SEO_License_Gate();
		}

		return self::$instance;
	}

	/**
	 * Clears the shared instance. Test-only: PHPUnit runs many cases in one
	 * process, and each case needs a fresh gate rather than one memoized
	 * from an earlier test's filters/state.
	 */
	public static function reset_for_tests(): void {
		self::$instance = null;
	}
}
