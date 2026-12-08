<?php
/**
 * Site-wide comments switch.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Comments;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables comments on the whole site.
 *
 * Closes comments and pings on every post, removes comment support from
 * every post type, hides the comment-related admin interface and keeps
 * existing comments out of templates, blocks, the REST API, counters and
 * feeds. There is no opt-out per post type.
 *
 * @since 0.5.0
 */
final class DisableCommentsCompletely implements FeatureInterface {

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.5.0
	 */
	public function register() {

		add_filter( 'comments_open', '__return_false', 20, 2 );
		add_filter( 'pings_open', '__return_false', 20, 2 );
		add_filter( 'comments_array', '__return_empty_array', 10, 2 );

		/*
		 * Existing comments are also kept out of the REST API, of comment
		 * blocks and widgets, of the comment counter and of the comment feeds.
		 */
		add_filter( 'rest_endpoints', array( $this, 'remove_rest_routes' ) );
		add_filter( 'comments_pre_query', array( $this, 'empty_comment_query' ), 10, 2 );
		add_filter( 'get_comments_number', array( $this, 'zero_on_the_front' ) );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );

		// The admin bar also renders on the front end, so its node is removed on both sides.
		add_action( 'admin_bar_menu', array( $this, 'remove_admin_bar_node' ), 999 );

		// The remaining hooks only fire in the admin.
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( $this, 'remove_comment_support' ) );
		add_action( 'admin_init', array( $this, 'remove_comments_columns' ) );
		add_action( 'admin_menu', array( $this, 'remove_admin_menu' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'remove_dashboard_widget' ), 100 );
	}

	/**
	 * Removes the comments routes from the REST API.
	 *
	 * @since 0.42.0
	 *
	 * @param array $endpoints Registered REST endpoints keyed by route.
	 * @return array The endpoints without the comments routes.
	 */
	public function remove_rest_routes( $endpoints ) {

		foreach ( array_keys( (array) $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}

		return $endpoints;
	}

	/**
	 * Answers comment queries of front-end requests with an empty result.
	 *
	 * The admin, Ajax, cron and WP-CLI are exempt, so existing comments can
	 * still be managed, exported and erased with the personal data tools, and
	 * scheduled tasks see the real data. Queries for other comment types, such
	 * as order notes of a shop plugin, are left alone. A count query receives
	 * 0 instead of an empty array.
	 *
	 * @since 0.42.0
	 * @since 0.1.1 Exempts Ajax, cron, WP-CLI and other comment types.
	 *
	 * @param array|int|null    $data  Result to return instead of running the query, null to run it.
	 * @param \WP_Comment_Query $query The comment query.
	 * @return array|int|null The unchanged value where exempt, an empty result otherwise.
	 */
	public function empty_comment_query( $data, $query ) {

		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return $data;
		}

		if ( ! $this->queries_comments( $query->query_vars ) ) {
			return $data;
		}

		return ! empty( $query->query_vars['count'] ) ? 0 : array();
	}

	/**
	 * Tells whether a comment query asks for comments, pingbacks or trackbacks.
	 *
	 * A query without a type restriction counts as one.
	 *
	 * @since 0.1.1
	 *
	 * @param array $vars Query variables of the comment query.
	 * @return bool True if the query can return comments, pingbacks or trackbacks.
	 */
	private function queries_comments( $vars ) {

		$types = array_merge(
			(array) ( isset( $vars['type'] ) ? $vars['type'] : array() ),
			(array) ( isset( $vars['type__in'] ) ? $vars['type__in'] : array() )
		);
		$types = array_filter( array_map( 'strval', $types ), 'strlen' );

		if ( empty( $types ) ) {
			return true;
		}

		return (bool) array_intersect( $types, array( 'all', 'comment', 'pings', 'pingback', 'trackback' ) );
	}

	/**
	 * Reports zero comments outside the admin.
	 *
	 * @since 0.42.0
	 *
	 * @param int|string $count Number of comments of a post.
	 * @return int|string The unchanged count in the admin, 0 otherwise.
	 */
	public function zero_on_the_front( $count ) {
		return is_admin() ? $count : 0;
	}

	/**
	 * Removes the comments column from the list table of every public post type.
	 *
	 * Runs on `admin_init`, because custom post types are not registered yet
	 * when the feature itself is registered.
	 *
	 * @since 0.5.0
	 */
	public function remove_comments_columns() {
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'remove_comments_column' ) );
		}
	}

	/**
	 * Removes comment and trackback support and the related meta boxes from every post type.
	 *
	 * @since 0.5.0
	 */
	public function remove_comment_support() {
		foreach ( get_post_types() as $post_type ) {
			if ( post_type_supports( $post_type, 'comments' ) ) {
				remove_post_type_support( $post_type, 'comments' );
			}
			if ( post_type_supports( $post_type, 'trackbacks' ) ) {
				remove_post_type_support( $post_type, 'trackbacks' );
			}
		}

		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			remove_meta_box( 'commentstatusdiv', $post_type, 'normal' );
			remove_meta_box( 'commentsdiv', $post_type, 'normal' );
			remove_meta_box( 'trackbacksdiv', $post_type, 'normal' );
		}
	}

	/**
	 * Removes the Comments entry from the admin menu.
	 *
	 * @since 0.5.0
	 */
	public function remove_admin_menu() {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Removes the comments node from the admin bar.
	 *
	 * @since 0.5.0
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar instance.
	 */
	public function remove_admin_bar_node( $wp_admin_bar ) {
		$wp_admin_bar->remove_node( 'comments' );
	}

	/**
	 * Removes the Activity widget, which lists recent comments, from the dashboard.
	 *
	 * @since 0.5.0
	 */
	public function remove_dashboard_widget() {
		remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
	}

	/**
	 * Removes the comments column from a list table.
	 *
	 * @since 0.5.0
	 *
	 * @param array $columns Column labels keyed by column name.
	 * @return array The columns without the comments column.
	 */
	public function remove_comments_column( $columns ) {
		unset( $columns['comments'] );
		return $columns;
	}
}
