<?php
/**
 * XML sitemap switch.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Seo;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables the XML sitemap of WordPress Core.
 *
 * @since 0.5.0
 */
final class DisableXmlSitemap implements FeatureInterface {

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
	}
}
