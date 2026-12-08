<?php

namespace SoftTent\TodoX\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Free / Pro feature gating.
 *
 * The free plugin ships every gate "locked". The companion add-on
 * (softtent-todox-pro) unlocks them by hooking the filters below once its
 * license is valid:
 *
 *   - `st_todox_is_pro`     → bool   master switch (license valid)
 *   - `st_todox_pro_features` → array per-feature flags
 *   - `st_todox_limits`     → array numeric caps (-1 = unlimited)
 *   - `st_todox_upgrade_url` → string external pricing URL
 *
 * Nothing here knows about the pro plugin directly — it only reads filters,
 * so the free plugin works standalone and the pro plugin stays optional.
 *
 * @since 0.2.0
 */
class Pro {

	/** Feature flag keys. */
	const FEATURE_UNLIMITED_WORKSPACES = 'unlimited_workspaces';
	const FEATURE_UNLIMITED_TEAMS      = 'unlimited_teams';
	const FEATURE_CUSTOM_STATUSES      = 'custom_statuses';
	const FEATURE_INTEGRATIONS         = 'integrations';
	const FEATURE_RECURRING_TASKS      = 'recurring_tasks';
	const FEATURE_TASK_DEPENDENCIES    = 'task_dependencies';
	const FEATURE_ADVANCED_VIEWS       = 'advanced_views';

	/** Limit keys. */
	const LIMIT_WORKSPACES         = 'workspaces';
	const LIMIT_TEAMS_PER_WORKSPACE = 'teams_per_workspace';
	const LIMIT_CUSTOM_STATUSES    = 'custom_statuses';

	/**
	 * Taxonomy types treated as "custom statuses" for gating purposes.
	 *
	 * @var array<string>
	 */
	const STATUS_TYPES = [ 'task_status', 'sprint_status', 'project_status', 'subtask_status' ];

	/**
	 * Whether the pro add-on plugin is installed & loaded (regardless of license).
	 *
	 * @since 0.2.0
	 */
	public static function is_installed(): bool {
		return defined( 'ST_TODOX_PRO_VERSION' );
	}

	/**
	 * Whether pro features are unlocked (pro installed AND license valid).
	 *
	 * @since 0.2.0
	 */
	public static function is_active(): bool {
		return (bool) apply_filters( 'st_todox_is_pro', false );
	}

	/**
	 * All feature flags, keyed by feature constant.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string, bool>
	 */
	public static function features(): array {
		$defaults = [
			self::FEATURE_UNLIMITED_WORKSPACES => false,
			self::FEATURE_UNLIMITED_TEAMS      => false,
			self::FEATURE_CUSTOM_STATUSES      => false,
			self::FEATURE_INTEGRATIONS         => false,
			self::FEATURE_RECURRING_TASKS      => false,
			self::FEATURE_TASK_DEPENDENCIES    => false,
			self::FEATURE_ADVANCED_VIEWS       => false,
		];

		$features = (array) apply_filters( 'st_todox_pro_features', $defaults );

		// Normalise to booleans and guarantee every known key is present.
		foreach ( $defaults as $key => $default ) {
			$features[ $key ] = ! empty( $features[ $key ] );
		}

		return $features;
	}

	/**
	 * Whether a single feature is unlocked.
	 *
	 * @since 0.2.0
	 *
	 * @param string $feature One of the FEATURE_* constants.
	 */
	public static function can( string $feature ): bool {
		$features = self::features();

		return ! empty( $features[ $feature ] );
	}

	/**
	 * Numeric caps for the free tier. A value of -1 means unlimited.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string, int>
	 */
	public static function limits(): array {
		$defaults = [
			self::LIMIT_WORKSPACES          => 1,
			self::LIMIT_TEAMS_PER_WORKSPACE => 3,
			self::LIMIT_CUSTOM_STATUSES     => 0,
		];

		$limits = (array) apply_filters( 'st_todox_limits', $defaults );

		foreach ( $defaults as $key => $default ) {
			$limits[ $key ] = isset( $limits[ $key ] ) ? (int) $limits[ $key ] : $default;
		}

		return $limits;
	}

	/**
	 * A single limit value (-1 = unlimited).
	 *
	 * @since 0.2.0
	 */
	public static function limit( string $key ): int {
		$limits = self::limits();

		return isset( $limits[ $key ] ) ? (int) $limits[ $key ] : 0;
	}

	/**
	 * Whether a given limit is unlimited.
	 *
	 * @since 0.2.0
	 */
	public static function is_unlimited( string $key ): bool {
		return self::limit( $key ) < 0;
	}

	/**
	 * Whether creating one more of `$key` would exceed the free cap.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key   A LIMIT_* constant.
	 * @param int    $count Current count.
	 */
	public static function would_exceed( string $key, int $count ): bool {
		if ( self::is_unlimited( $key ) ) {
			return false;
		}

		return $count >= self::limit( $key );
	}

	/**
	 * External upgrade / pricing URL shown in upgrade CTAs.
	 *
	 * @since 0.2.0
	 */
	public static function upgrade_url(): string {
		return (string) apply_filters( 'st_todox_upgrade_url', 'https://softtent.com/todox/pricing' );
	}
}
