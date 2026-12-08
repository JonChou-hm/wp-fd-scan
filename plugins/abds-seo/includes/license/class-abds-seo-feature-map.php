<?php
/**
 * The tier-to-feature matrix (ТЗ §9), as pure logic.
 *
 * Four tiers, lowest to highest: Free < Pro < Business < Agency. Each gated
 * feature declares the minimum tier that unlocks it. Note the two Stage-5
 * splits the spec is explicit about: the popup builder and Local SEO are
 * BUSINESS, even though the rest of the behavioral-analytics module (heatmaps,
 * rage clicks, the sequential CTR test) is only Pro. Keeping the whole matrix
 * here — rather than scattering tier checks through the modules — is the point
 * of #81: one source of truth the gate consults.
 *
 * Pure and unit-tested; the WordPress side (resolving the site's effective
 * tier through the grace period) is ABDS_SEO_License_Gate.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feature → minimum-tier matrix.
 */
class ABDS_SEO_Feature_Map {

	/* Pro features. */
	const FEATURE_AI             = 'ai';
	const FEATURE_RANK_TRACKING  = 'rank_tracking';
	const FEATURE_SERP           = 'serp';
	const FEATURE_GSC            = 'gsc';
	const FEATURE_DATAFORSEO     = 'dataforseo';
	const FEATURE_CONTENT_DECAY  = 'content_decay';
	const FEATURE_INTERNAL_LINKS = 'internal_links';
	const FEATURE_CONTENT_GAPS   = 'content_gaps';
	const FEATURE_MONTHLY_REPORT = 'monthly_report';
	const FEATURE_CRO            = 'cro';
	const FEATURE_CTR_TEST       = 'ctr_test';
	const FEATURE_MULTI_KEYWORD  = 'multi_keyword';

	/* Business features. */
	const FEATURE_POPUPS    = 'popups';
	const FEATURE_LOCAL_SEO = 'local_seo';

	/* Agency features. */
	const FEATURE_WHITE_LABEL   = 'white_label';
	const FEATURE_AGENT_CABINET = 'agent_cabinet';
	const FEATURE_TEAM_ACCESS   = 'team_access';
	const FEATURE_ALERTS        = 'alerts';

	/**
	 * Tier order, low to high. Unknown tiers rank as Free (0).
	 */
	const RANKS = array(
		'free'     => 0,
		'pro'      => 1,
		'business' => 2,
		'agency'   => 3,
	);

	/**
	 * Minimum tier per feature.
	 */
	const MAP = array(
		self::FEATURE_AI             => 'pro',
		self::FEATURE_RANK_TRACKING  => 'pro',
		self::FEATURE_SERP           => 'pro',
		self::FEATURE_GSC            => 'pro',
		self::FEATURE_DATAFORSEO     => 'pro',
		self::FEATURE_CONTENT_DECAY  => 'pro',
		self::FEATURE_INTERNAL_LINKS => 'pro',
		self::FEATURE_CONTENT_GAPS   => 'pro',
		self::FEATURE_MONTHLY_REPORT => 'pro',
		self::FEATURE_CRO            => 'pro',
		self::FEATURE_CTR_TEST       => 'pro',
		self::FEATURE_MULTI_KEYWORD  => 'pro',
		self::FEATURE_POPUPS         => 'business',
		self::FEATURE_LOCAL_SEO      => 'business',
		self::FEATURE_WHITE_LABEL    => 'agency',
		self::FEATURE_AGENT_CABINET  => 'agency',
		self::FEATURE_TEAM_ACCESS    => 'agency',
		self::FEATURE_ALERTS         => 'agency',
	);

	/**
	 * Numeric rank of a tier (unknown = Free).
	 *
	 * @param string $tier Tier.
	 * @return int
	 */
	public static function rank( string $tier ): int {
		return self::RANKS[ $tier ] ?? 0;
	}

	/**
	 * The minimum tier that unlocks a feature. An unknown feature fails closed
	 * (requires the top tier), so a typo can never silently unlock something.
	 *
	 * @param string $feature Feature key.
	 * @return string
	 */
	public static function required_tier( string $feature ): string {
		return self::MAP[ $feature ] ?? 'agency';
	}

	/**
	 * Whether a site on $tier may use $feature.
	 *
	 * @param string $tier    Effective tier.
	 * @param string $feature Feature key.
	 * @return bool
	 */
	public static function allows( string $tier, string $feature ): bool {
		return self::rank( $tier ) >= self::rank( self::required_tier( $feature ) );
	}
}
