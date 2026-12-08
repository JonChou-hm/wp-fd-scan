<?php
/**
 * Detects other SEO plugins so two plugins never print duplicate tags.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Conflict detection.
 */
class AriSEO_Compat {

	/**
	 * Known SEO plugins: id => [ label, detection callback ].
	 *
	 * @return array
	 */
	public static function known() {
		return array(
			'yoast'    => array(
				'label' => 'Yoast SEO',
				'file'  => 'wordpress-seo/wp-seo.php',
				'check' => function () {
					return defined( 'WPSEO_VERSION' );
				},
			),
			'rankmath' => array(
				'label' => 'Rank Math',
				'file'  => 'seo-by-rank-math/rank-math.php',
				'check' => function () {
					return class_exists( 'RankMath' );
				},
			),
			'aioseo'   => array(
				'label' => 'All in One SEO',
				'file'  => 'all-in-one-seo-pack/all_in_one_seo_pack.php',
				'check' => function () {
					return defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' );
				},
			),
			'seopress' => array(
				'label' => 'SEOPress',
				'file'  => 'wp-seopress/seopress.php',
				'check' => function () {
					return defined( 'SEOPRESS_VERSION' );
				},
			),
			'tsf'      => array(
				'label' => 'The SEO Framework',
				'file'  => 'autodescription/autodescription.php',
				'check' => function () {
					return defined( 'THE_SEO_FRAMEWORK_VERSION' ) || function_exists( 'the_seo_framework' );
				},
			),
			'squirrly' => array(
				'label' => 'Squirrly SEO',
				'file'  => 'squirrly-seo/squirrly.php',
				'check' => function () {
					return defined( 'SQ_VERSION' );
				},
			),
			'surerank'   => array(
				'label' => 'SureRank',
				'file'  => 'surerank/surerank.php',
				'check' => function () {
					return defined( 'SURERANK_VERSION' );
				},
			),
			'smartcrawl' => array(
				'label' => 'SmartCrawl',
				'file'  => 'smartcrawl-seo/wpmu-dev-seo.php',
				'check' => function () {
					return defined( 'SMARTCRAWL_PLUGIN_BASENAME' );
				},
			),
			'siteseo'    => array(
				'label' => 'SiteSEO',
				'file'  => 'siteseo/siteseo.php',
				'check' => function () {
					return defined( 'SITESEO_VERSION' );
				},
			),
			'ssp'        => array(
				'label' => 'SEO Simple Pack',
				'file'  => 'seo-simple-pack/seo-simple-pack.php',
				'check' => function () {
					return defined( 'SSP_VERSION' );
				},
			),
			'boldgrid'   => array(
				'label' => 'BoldGrid Easy SEO',
				'file'  => 'boldgrid-easy-seo/boldgrid-easy-seo.php',
				'check' => function () {
					return defined( 'BOLDGRID_SEO_VERSION' );
				},
			),
			'seoengine'  => array(
				'label' => 'SEO Engine',
				'file'  => 'seo-engine/seo-engine.php',
				'check' => function () {
					return defined( 'MWSEO_VERSION' );
				},
			),
			'thinkrank'  => array(
				'label' => 'ThinkRank',
				'file'  => 'thinkrank/thinkrank.php',
				'check' => function () {
					return defined( 'THINKRANK_VERSION' );
				},
			),
			'xagio'      => array(
				'label' => 'Xagio SEO',
				'file'  => 'xagio-seo/xagio-seo.php',
				'check' => function () {
					return defined( 'XAGIO_CURRENT_VERSION' );
				},
			),
			'crawlwp'    => array(
				'label' => 'CrawlWP SEO',
				'file'  => 'mihdan-index-now/mihdan-index-now.php',
				'check' => function () {
					return defined( 'CRAWLWP_VERSION' );
				},
			),
			'slim'     => array(
				'label' => 'SlimSEO',
				'file'  => 'slim-seo/slim-seo.php',
				'check' => function () {
					return defined( 'SLIM_SEO_VER' );
				},
			),
		);
	}

	/**
	 * Active SEO plugins, cached per site.
	 *
	 * @var array|null
	 */
	private static $found = null;

	/**
	 * Forget the cached list (another site of a network, or tests).
	 */
	public static function reset() {
		self::$found = null;
	}

	/**
	 * Active conflicting plugins (labels keyed by id).
	 *
	 * @return array
	 */
	public static function active() {
		if ( null !== self::$found ) {
			return self::$found;
		}
		$result = array();
		foreach ( self::known() as $id => $plugin ) {
			if ( call_user_func( $plugin['check'] ) ) {
				$result[ $id ] = $plugin['label'];
			}
		}
		/**
		 * Filter the list of active SEO plugins that pause AriSEO's front-end output.
		 *
		 * @param array $found id => label.
		 */
		$result = apply_filters( 'ariseo_conflicts', $result );
		// Cache only once the theme has loaded, so theme filters are respected.
		if ( did_action( 'after_setup_theme' ) ) {
			self::$found = $result;
		}
		return $result;
	}

	/**
	 * Whether AriSEO should print front-end tags.
	 *
	 * When another SEO plugin is active, AriSEO pauses its head output, sitemaps
	 * and schema so the site never gets two sets of tags. The editor, settings and
	 * importer keep working so the switch can be prepared before deactivating.
	 *
	 * @return bool
	 */
	public static function output_enabled() {
		/**
		 * Force AriSEO's front-end output on or off.
		 *
		 * @param bool $enabled True when no other SEO plugin is active.
		 */
		return (bool) apply_filters( 'ariseo_output_enabled', empty( self::active() ) );
	}
}
