<?php
/**
 * The one place every Pro-only module asks "may I run?".
 *
 * It resolves the site's EFFECTIVE tier by running the cached license status
 * through the grace period (ABDS_SEO_License_Grace): while the license is
 * honored — active, or active-within-grace — the site keeps its purchased tier
 * (pro/business/agency); once it lapses (expired, revoked, grace expired, or no
 * key), the effective tier drops to Free. That tier is then matched against the
 * pure ABDS_SEO_Feature_Map. Centralizing this means a tier decision — and the
 * Stage-5 Pro-vs-Business split in particular — lives in exactly one place, not
 * scattered as ad-hoc checks.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License feature gate.
 */
class ABDS_SEO_License_Gate {

	/**
	 * Store.
	 *
	 * @var ABDS_SEO_License_Store
	 */
	protected $store;

	/**
	 * Memoized effective tier for this request.
	 *
	 * @var string|null
	 */
	protected $tier = null;

	/**
	 * Constructor.
	 *
	 * @param ABDS_SEO_License_Store|null $store Store.
	 */
	public function __construct( ?ABDS_SEO_License_Store $store = null ) {
		$this->store = $store ?? new ABDS_SEO_License_Store();
	}

	/**
	 * The tier the site may actually use right now.
	 *
	 * @return string One of free/pro/business/agency.
	 */
	public function effective_tier(): string {
		if ( null !== $this->tier ) {
			return $this->tier;
		}

		$cached = $this->store->get_status();
		$grace  = ABDS_SEO_License_Grace::evaluate( $cached, current_time( 'mysql', true ) );

		// Honored (active or in-grace) -> the purchased tier; otherwise Free.
		if ( ABDS_SEO_License_Grace::GATE_FREE === $grace['gate'] ) {
			$computed = 'free';
		} else {
			$tier     = (string) ( $cached['tier'] ?? '' );
			$computed = isset( ABDS_SEO_Feature_Map::RANKS[ $tier ] ) ? $tier : 'free';
		}

		/**
		 * Filters the site's effective licence tier. The ABDS SEO Pro add-on
		 * supplies the real tier here from the shared, product-aware licence client
		 * (ABDS_License_Client_V2::effective_tier). Without the add-on the free plugin
		 * computes 'free' from its own (unactivated) store, so the free build gates
		 * everything to Free without shipping any paid code.
		 *
		 * @since 0.9.0
		 *
		 * @param string $computed Tier computed from the local store + grace.
		 */
		$this->tier = (string) apply_filters( 'abds_seo_effective_tier', $computed );

		return $this->tier;
	}

	/**
	 * Whether a feature is available on this site's effective tier.
	 *
	 * @param string $feature An ABDS_SEO_Feature_Map::FEATURE_* key.
	 * @return bool
	 */
	public function allows( string $feature ): bool {
		$allowed = ABDS_SEO_Feature_Map::allows( $this->effective_tier(), $feature );

		/**
		 * Filters whether a licensed feature is available.
		 *
		 * @since 0.6.0
		 *
		 * @param bool   $allowed Whether the tier permits the feature.
		 * @param string $feature Feature key.
		 * @param string $tier    The site's effective tier.
		 */
		return (bool) apply_filters( 'abds_seo_feature_allowed', $allowed, $feature, $this->effective_tier() );
	}
}
