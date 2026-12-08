<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * Detects which SEO plugin is active and maps it to the post-meta key that holds
 * the meta description. Detection priority is fixed (PR #3 / brief):
 *
 *   1. yoast    — Yoast SEO      → _yoast_wpseo_metadesc
 *   2. rankmath — Rank Math      → rank_math_description
 *   3. aioseo   — All in One SEO → _aioseo_description
 *   4. fallback — none active    → _meta_description
 *
 * First match wins. The backend never guesses the key — it writes to exactly the
 * key this detector reports, so reads and writes stay in sync.
 */
class Seo_Detector {

	private const META_KEYS = array(
		'yoast'    => '_yoast_wpseo_metadesc',
		'rankmath' => 'rank_math_description',
		'aioseo'   => '_aioseo_description',
		'fallback' => '_meta_description',
	);

	/**
	 * Identify the active SEO plugin, honouring the fixed priority order.
	 *
	 * @return string One of: yoast, rankmath, aioseo, fallback.
	 */
	public function detect(): string {
		if ( defined( 'WPSEO_VERSION' ) || class_exists( '\WPSEO_Options' ) ) {
			return 'yoast';
		}
		if ( class_exists( '\RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		if ( function_exists( 'aioseo' ) || defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		return 'fallback';
	}

	/**
	 * SEO plugins WPPilot does not write to, by the constant each defines, with
	 * the name an owner knows it by. Each prints its own title and description
	 * from its own storage, so a value WPPilot stored elsewhere would never
	 * reach a search engine while one of these is active.
	 */
	private const OTHER_SEO_PLUGINS = array(
		'SEOPRESS_VERSION'          => 'SEOPress',
		'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
		'SLIM_SEO_VER'              => 'Slim SEO',
		'SQ_VERSION'                => 'Squirrly SEO',
		'WDS_VERSION'               => 'SmartCrawl',
	);

	/**
	 * The name of an active SEO plugin WPPilot does not write to, or null.
	 *
	 * 1.5.17. With none of Yoast, Rank Math and All in One SEO active, a meta
	 * description is stored in `_meta_description` and printed by WPPilot — but
	 * not while another SEO plugin prints its own (`Meta_Description`), so the
	 * owner's approved description would reach no page. The backend reads this
	 * to refuse that write instead of reporting it applied.
	 */
	public function other_seo_plugin(): ?string {
		foreach ( self::OTHER_SEO_PLUGINS as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * Post-meta key for a given SEO plugin identifier. Unknown identifiers map to
	 * the fallback key.
	 *
	 * @param string $plugin SEO plugin identifier.
	 */
	public function meta_key_for( string $plugin ): string {
		return self::META_KEYS[ $plugin ] ?? self::META_KEYS['fallback'];
	}

	/**
	 * Whether the given identifier is one this plugin recognises.
	 *
	 * @param string $plugin SEO plugin identifier.
	 */
	public function is_known_plugin( string $plugin ): bool {
		return isset( self::META_KEYS[ $plugin ] );
	}
}
