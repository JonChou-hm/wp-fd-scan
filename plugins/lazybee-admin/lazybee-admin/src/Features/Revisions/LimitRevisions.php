<?php
/**
 * Revision limits per post type.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Revisions;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Limits how many revisions WordPress keeps, per post type.
 *
 * Uses the filter `wp_{$post_type}_revisions_to_keep`, which overrides both
 * `WP_POST_REVISIONS` and the generic `wp_revisions_to_keep` filter. Stored
 * revisions are not deleted; WordPress prunes them on the next save of a
 * post. Autosaves are not affected.
 *
 * @since 0.11.0
 */
final class LimitRevisions implements FeatureInterface {

	/**
	 * Revision limits keyed by post type; 0 keeps no revisions.
	 *
	 * @since 0.11.0
	 * @var array<string,int>
	 */
	private $limits;

	/**
	 * Sets the limits.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string,int> $limits Revision limits keyed by post type, without post types left on the WordPress default.
	 */
	public function __construct( array $limits ) {
		$this->limits = $limits;
	}

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.11.0
	 */
	public function register() {

		foreach ( $this->limits as $post_type => $limit ) {

			$limit = (int) $limit;

			// Each post type gets its own closure, because the hook name carries the type.
			add_filter(
				'wp_' . $post_type . '_revisions_to_keep',
				static function () use ( $limit ) {
					return $limit;
				}
			);
		}
	}
}
