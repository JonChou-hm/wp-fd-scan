<?php
/**
 * Front-end search switch.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Seo;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables the public WordPress search.
 *
 * Only the front-end query is affected; searches in admin list tables use
 * a separate code path.
 *
 * @since 0.5.0
 */
final class DisableSearch implements FeatureInterface {

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'posts_pre_query', array( $this, 'skip_search_query' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'block_search' ) );
	}

	/**
	 * Answers the main search query of the front end without asking the database.
	 *
	 * The request ends in a 404 response, so its results would never be shown.
	 *
	 * @since 1.1.3
	 *
	 * @param \WP_Post[]|int[]|null $posts Posts another filter returned, or null.
	 * @param \WP_Query             $query The query.
	 * @return \WP_Post[]|int[]|null An empty list for the search, the given value otherwise.
	 */
	public function skip_search_query( $posts, $query ) {

		if ( null !== $posts || is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return $posts;
		}

		$query->found_posts   = 0;
		$query->max_num_pages = 0;

		return array();
	}

	/**
	 * Answers a front-end search request with a 404 response.
	 *
	 * @since 0.5.0
	 */
	public function block_search() {

		if ( ! is_search() || is_admin() ) {
			return;
		}

		global $wp_query;

		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
