<?php
/**
 * Comment feeds switch.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Feeds;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables the comment feeds: the site-wide comment feed and the one of each post.
 *
 * Works independently of DisableContentFeeds. The filter
 * `feed_links_show_comments_feed` also is the default of the per-post link
 * filter, so it removes both links from the document head.
 *
 * @since 0.11.0
 */
final class DisableCommentFeeds implements FeatureInterface {

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.11.0
	 */
	public function register() {

		add_action( 'template_redirect', array( $this, 'block_feed' ), 1 );

		add_filter( 'feed_links_show_comments_feed', '__return_false' );
	}

	/**
	 * Answers a comment feed request with a 410 response.
	 *
	 * @since 0.11.0
	 */
	public function block_feed() {

		if ( ! is_comment_feed() ) {
			return;
		}

		wp_die(
			esc_html__( 'Feeds are not available.', 'lazybee-admin' ),
			esc_html__( 'Gone', 'lazybee-admin' ),
			array( 'response' => 410 )
		);
	}
}
