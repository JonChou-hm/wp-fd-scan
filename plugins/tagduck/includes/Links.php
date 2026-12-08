<?php
/**
 * Links from the plugin to tagduck.io.
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * The only place that builds a tagduck.io URL for the UI. Every link carries a campaign tag
 * (utm_source=wp-plugin, utm_medium=plugin, utm_campaign=<where>) and nothing else: no site,
 * user or account data. Privacy/terms links in the readme are written by hand without a tag.
 *
 * With TAGDUCK_API_BASE defined (a development setup) the tag is left out, so test clicks do
 * not reach the analytics. The host is always the production one.
 */
final class Links {

	public const ORIGIN = 'https://tagduck.io';

	/** Where the link sits: Settings screen. */
	public const SETTINGS = 'settings';

	/** Plan or quota: "Upgrade", "Get more images". */
	public const UPGRADE = 'upgrade';

	/** Contact page, from notices that tell people to ask TagDuck support. */
	public const SUPPORT = 'support';

	/**
	 * Account page (plan and quota).
	 *
	 * @param string $campaign One of the campaign constants.
	 * @return string
	 */
	public static function account( string $campaign = self::UPGRADE ): string {
		return self::build( '/account', $campaign, '' );
	}

	/**
	 * Contact page (TagDuck support).
	 *
	 * @param string $campaign One of the campaign constants.
	 * @return string
	 */
	public static function contact( string $campaign = self::SUPPORT ): string {
		return self::build( '/contact', $campaign, '' );
	}

	/**
	 * Account page scrolled to the API keys section.
	 *
	 * @param string $campaign One of the campaign constants.
	 * @return string
	 */
	public static function api_keys( string $campaign = self::SETTINGS ): string {
		return self::build( '/account', $campaign, 'api-keys' );
	}

	/**
	 * Builds the URL.
	 *
	 * @param string $path     Path on tagduck.io, with a leading slash.
	 * @param string $campaign utm_campaign value.
	 * @param string $section  Optional account section id.
	 * @return string
	 */
	private static function build( string $path, string $campaign, string $section ): string {
		$args = array();
		if ( '' !== $section ) {
			$args['section'] = $section;
		}
		if ( ! defined( 'TAGDUCK_API_BASE' ) ) {
			$args['utm_source']   = 'wp-plugin';
			$args['utm_medium']   = 'plugin';
			$args['utm_campaign'] = $campaign;
		}

		return self::ORIGIN . $path . ( $args ? '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) : '' );
	}
}
