<?php
/**
 * Shortlink removal.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Seo;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the shortlink WordPress advertises.
 *
 * Covers both the `<link rel="shortlink">` tag in the document head and the
 * `Link` HTTP response header.
 *
 * @since 0.5.0
 */
final class RemoveShortlink implements FeatureInterface {

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
	}
}
