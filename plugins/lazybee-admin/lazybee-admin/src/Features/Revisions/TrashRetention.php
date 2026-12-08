<?php
/**
 * Trash retention.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Revisions;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Sets how long WordPress keeps trashed posts and comments.
 *
 * EMPTY_TRASH_DAYS is already defined when plugins load, so the scheduled
 * cleanup of WordPress is replaced by a sweep with its own threshold, or
 * removed to keep the trash indefinitely. The sweep covers posts and
 * comments, as the cleanup of WordPress does. Nothing is deleted when the
 * setting is saved.
 *
 * @since 0.24.0
 */
final class TrashRetention implements FeatureInterface {

	/**
	 * Days to keep trashed content, or null to leave the schedule of WordPress alone.
	 *
	 * @since 0.24.0
	 * @var int|null
	 */
	private $days;

	/**
	 * Whether trashed content is kept until the trash is emptied by hand.
	 *
	 * @since 0.24.0
	 * @var bool
	 */
	private $keep_forever;

	/**
	 * Sets the retention.
	 *
	 * @since 0.24.0
	 *
	 * @param string $days Stored retention: '' for the Core default, 'never'
	 *                     to stop sweeping, otherwise a day count (at least 1).
	 */
	public function __construct( $days ) {

		$days = (string) $days;

		$this->keep_forever = ( 'never' === $days );
		$this->days         = ( '' === $days || 'never' === $days ) ? null : max( 1, (int) $days );
	}

	/**
	 * Registers the hooks of the feature.
	 *
	 * @since 0.24.0
	 */
	public function register() {

		if ( $this->keep_forever ) {
			remove_action( 'wp_scheduled_delete', 'wp_scheduled_delete' );
			return;
		}

		if ( null !== $this->days ) {
			remove_action( 'wp_scheduled_delete', 'wp_scheduled_delete' );
			add_action( 'wp_scheduled_delete', array( $this, 'sweep' ) );
		}
	}

	/**
	 * Permanently deletes trashed posts and comments past the retention.
	 *
	 * @since 0.24.0
	 */
	public function sweep() {

		$threshold = time() - ( DAY_IN_SECONDS * (int) $this->days );

		$posts = get_posts(
			array(
				// All post types are listed, because 'any' skips types that are excluded from search.
				'post_type'        => array_values( get_post_types() ),
				'post_status'      => 'trash',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The trash time is stored in post meta only.
					array(
						'key'     => '_wp_trash_meta_time',
						'value'   => $threshold,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $posts as $post_id ) {
			wp_delete_post( (int) $post_id );
		}

		$comments = get_comments(
			array(
				'status'     => 'trash',
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The trash time is stored in comment meta only.
					array(
						'key'     => '_wp_trash_meta_time',
						'value'   => $threshold,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $comments as $comment_id ) {
			wp_delete_comment( (int) $comment_id, true );
		}
	}
}
