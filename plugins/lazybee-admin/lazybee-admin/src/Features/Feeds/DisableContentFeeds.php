<?php
/**
 * Content feeds switch.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Feeds;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables the content feeds: the site feed and every archive feed.
 *
 * Feed requests are answered with HTTP 410 and the matching links are
 * removed from the document head. Comment feeds are left to
 * DisableCommentFeeds, which is why the links are filtered one by one
 * instead of unhooking `feed_links`.
 *
 * @since 0.11.0
 */
final class DisableContentFeeds implements FeatureInterface {

	/**
	 * Filters that switch off the head link of each content feed type.
	 *
	 * @since 0.11.0
	 * @var string[]
	 */
	const LINK_FILTERS = array(
		'feed_links_show_posts_feed',
		'feed_links_extra_show_post_type_archive_feed',
		'feed_links_extra_show_category_feed',
		'feed_links_extra_show_tag_feed',
		'feed_links_extra_show_tax_feed',
		'feed_links_extra_show_author_feed',
		'feed_links_extra_show_search_feed',
	);

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.11.0
	 */
	public function register() {

		add_action( 'template_redirect', array( $this, 'block_feed' ), 1 );

		foreach ( self::LINK_FILTERS as $filter ) {
			add_filter( $filter, '__return_false' );
		}
	}

	/**
	 * Answers a content feed request with a 410 response.
	 *
	 * @since 0.11.0
	 */
	public function block_feed() {

		if ( ! is_feed() || is_comment_feed() ) {
			return;
		}

		wp_die(
			esc_html__( 'Feeds are not available.', 'lazybee-admin' ),
			esc_html__( 'Gone', 'lazybee-admin' ),
			array( 'response' => 410 )
		);
	}
}
