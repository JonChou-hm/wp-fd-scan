<?php
/**
 * Robots.txt controls.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Virtual robots.txt.
 */
final class Robots {
	/**
	 * Filter robots.txt.
	 *
	 * @param string $output Robots output.
	 * @param bool   $public Public site flag.
	 * @return string
	 */
	public static function filter( string $output, bool $public ): string {
		if ( ! rank_pro_seo_is_module_enabled( 'robots' ) ) {
			return $output;
		}

		$custom = (string) rank_pro_seo_get_option( 'robots_custom_rules', '' );
		if ( preg_match( '/Disallow:\s*\/\s*$/mi', $custom ) && $public ) {
			$custom = "# Rank Pro SEO removed a dangerous Disallow: / rule while the site is public.\n";
		}

		$output .= "\n# Rank Pro SEO\nSitemap: " . Sitemap::index_url() . "\n" . $custom . "\n";
		return $output;
	}
}
