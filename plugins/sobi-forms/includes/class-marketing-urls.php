<?php
/**
 * Outbound marketing and support URLs with consistent UTM attribution.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Build sobiforms.com and WordPress.org links tagged for in-plugin attribution.
 */
class Sobiforms_Marketing_Urls {

	const SOURCE_PLUGIN = 'wordpress-plugin';
	const SOURCE_ORG    = 'wordpress-org';
	const MEDIUM        = 'plugin';
	const MEDIUM_README = 'readme';

	/** Freemius add-on product ID (sobi-forms-pro). */
	const FREEMIUS_PRO_PLUGIN_ID = 39398;

	/** Freemius Pro plan ID (1-site quota). */
	const FREEMIUS_PRO_PLAN_ID = 67594;

	/**
	 * @param string $content Placement slug (e.g. resources-feedback, inbox-empty).
	 */
	public static function docs_url( $content ) {
		return self::build( 'https://sobiforms.com/docs/', 'docs', $content );
	}

	/**
	 * @param string $content Placement slug.
	 */
	public static function roadmap_url( $content ) {
		return self::build( 'https://sobiforms.com/roadmap/', 'roadmap', $content );
	}

	/**
	 * Contact form for ideas / feedback (replaces the old roadmap #submit form).
	 *
	 * @param string $content Placement slug.
	 */
	public static function roadmap_submit_url( $content ) {
		return self::build( 'https://sobiforms.com/contact/', 'contact', $content );
	}

	/**
	 * WordPress.org readme.txt — homepage link.
	 *
	 * @param string $content Readme section slug (e.g. description, faq).
	 */
	public static function readme_home_url( $content = 'description' ) {
		return self::build( 'https://sobiforms.com/', 'home', $content, null, self::MEDIUM_README, self::SOURCE_ORG );
	}

	/**
	 * WordPress.org readme.txt — roadmap link.
	 *
	 * @param string $content Readme section slug (e.g. description, faq, privacy).
	 */
	public static function readme_roadmap_url( $content = 'description' ) {
		return self::build( 'https://sobiforms.com/roadmap/', 'roadmap', $content, null, self::MEDIUM_README, self::SOURCE_ORG );
	}

	/**
	 * @param string $content Placement slug.
	 */
	public static function wporg_reviews_url( $content ) {
		return self::build( 'https://wordpress.org/plugins/sobi-forms/', 'wporg-reviews', $content, 'reviews' );
	}

	/**
	 * @param string $content Placement slug.
	 */
	public static function wporg_forum_url( $content ) {
		return self::build( 'https://wordpress.org/support/plugin/sobi-forms/', 'wporg-support', $content );
	}

	/**
	 * Marketing page for Sobi Forms Pro (features overview — not checkout).
	 *
	 * @param string      $content Placement slug (e.g. resources-feedback, settings-inbox-pro).
	 * @param string|null $hash    Optional feature anchor (e.g. pro-feature-client-portal).
	 */
	public static function pro_learn_more_url( $content, $hash = null ) {
		return self::build( 'https://sobiforms.com/sobi-forms-pro/', 'pro-learn-more', $content, $hash );
	}

	/**
	 * Freemius hosted checkout for Sobi Forms Pro.
	 *
	 * Sandbox mode (see is_freemius_checkout_sandbox()) appends `sandbox=true` for
	 * local/staging E2E — never on production installs.
	 *
	 * Override in wp-config.php:
	 * - SOBIFORMS_FREEMIUS_CHECKOUT_URL — full URL (ignores sandbox toggle)
	 * - SOBIFORMS_FREEMIUS_CHECKOUT_SANDBOX — force true/false
	 * - WP_ENVIRONMENT_TYPE — `local` / `development` / `staging` → sandbox when unset
	 *
	 * @param string $content Placement slug (e.g. resources-feedback).
	 */
	public static function pro_checkout_url( $content ) {
		if ( defined( 'SOBIFORMS_FREEMIUS_CHECKOUT_URL' ) && is_string( SOBIFORMS_FREEMIUS_CHECKOUT_URL ) && '' !== SOBIFORMS_FREEMIUS_CHECKOUT_URL ) {
			$url = SOBIFORMS_FREEMIUS_CHECKOUT_URL;
		} else {
			$url = sprintf(
				'https://checkout.freemius.com/plugin/%d/plan/%d/',
				self::FREEMIUS_PRO_PLUGIN_ID,
				self::FREEMIUS_PRO_PLAN_ID
			);

			if ( self::is_freemius_checkout_sandbox() ) {
				$url = add_query_arg( 'sandbox', 'true', $url );
			}
		}

		$url = add_query_arg(
			array(
				'utm_source'   => self::SOURCE_PLUGIN,
				'utm_medium'   => self::MEDIUM,
				'utm_campaign' => 'pro-checkout',
				'utm_content'  => sanitize_key( $content ),
			),
			$url
		);

		/**
		 * Filter the Pro checkout URL shown in core admin (Resources, etc.).
		 *
		 * @param string $url     Checkout URL.
		 * @param string $content Placement slug.
		 */
		return apply_filters( 'sobiforms_pro_checkout_url', $url, $content );
	}

	/**
	 * Whether Freemius checkout should run in sandbox (test payments).
	 *
	 * @return bool
	 */
	public static function is_freemius_checkout_sandbox() {
		if ( defined( 'SOBIFORMS_FREEMIUS_CHECKOUT_SANDBOX' ) ) {
			return (bool) SOBIFORMS_FREEMIUS_CHECKOUT_SANDBOX;
		}

		$env = function_exists( 'wp_get_environment_type' )
			? wp_get_environment_type()
			: ( defined( 'WP_ENV' ) ? WP_ENV : 'production' );

		return 'production' !== $env;
	}

	/**
	 * @param string      $base     Absolute URL without query or hash.
	 * @param string      $campaign utm_campaign value.
	 * @param string      $content  utm_content value (placement).
	 * @param string|null $hash     Optional URL fragment without leading #.
	 * @param string|null $medium   Optional utm_medium override (defaults to plugin).
	 * @param string|null $source   Optional utm_source override (defaults to wordpress-plugin).
	 */
	private static function build( $base, $campaign, $content, $hash = null, $medium = null, $source = null ) {
		$url = add_query_arg(
			array(
				'utm_source'   => null !== $source ? $source : self::SOURCE_PLUGIN,
				'utm_medium'   => null !== $medium ? $medium : self::MEDIUM,
				'utm_campaign' => $campaign,
				'utm_content'  => sanitize_key( $content ),
			),
			$base
		);

		if ( null !== $hash && '' !== $hash ) {
			$url .= '#' . ltrim( $hash, '#' );
		}

		return $url;
	}
}
