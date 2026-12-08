<?php
/**
 * Automatic IndexNow submission.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\IndexNow;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Queues a post when it is published or updated while published. It also queues the post when it leaves `publish`,
 * using the permalink it had before, so engines recrawl the URL and drop it. A term link is queued when a term of a
 * public taxonomy is edited. Nothing runs unless IndexNow is enabled.
 */
final class Hooks {

	/**
	 * Permalinks captured before a post is trashed or deleted, by post ID.
	 *
	 * @var array<int, string>
	 */
	private static $before = array();

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
		add_action( 'wp_trash_post', array( self::class, 'capture' ) );
		add_action( 'before_delete_post', array( self::class, 'on_before_delete' ), 10, 2 );
		add_action( 'edited_term', array( self::class, 'on_edited_term' ), 10, 3 );
	}

	/**
	 * Publish, update while published, and leaving `publish`.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 * @param mixed  $post       The post (a WP_Post, unless another plugin fires the hook oddly).
	 */
	public static function on_transition( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof WP_Post || ! Eligibility::enabled() || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			if ( Eligibility::post_is_indexable( $post ) ) {
				Queue::add( array( (string) get_permalink( $post ) => $post->ID ) );
			}
			return;
		}
		if ( 'publish' === $old_status && in_array( $post->post_type, Eligibility::post_types(), true ) ) {
			Queue::add( array( self::permalink_before( $post ) => -$post->ID ) );
		}
	}

	/**
	 * Captures a published post's permalink before trashing renames its slug.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function capture( $post_id ): void {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status ) {
			self::$before[ $post->ID ] = (string) get_permalink( $post );
		}
	}

	/**
	 * A published post deleted without going through the trash.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    The post.
	 */
	public static function on_before_delete( $post_id, $post = null ): void {
		$post = $post instanceof WP_Post ? $post : get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! Eligibility::enabled() ) {
			return;
		}
		if ( in_array( $post->post_type, Eligibility::post_types(), true ) ) {
			Queue::add( array( (string) get_permalink( $post ) => -$post->ID ) );
		}
	}

	/**
	 * A term of a public taxonomy was edited.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function on_edited_term( $term_id, $tt_id, $taxonomy ): void {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || ! $tax->public || ! Eligibility::enabled() ) {
			return;
		}
		$link = get_term_link( (int) $term_id, $taxonomy );
		if ( is_string( $link ) ) {
			Queue::add( array( $link => 0 ) );
		}
	}

	/**
	 * The permalink a post had while published: captured before trashing, or rebuilt as if it were still published.
	 *
	 * @param WP_Post $post The post, already in its new status.
	 */
	private static function permalink_before( WP_Post $post ): string {
		if ( isset( self::$before[ $post->ID ] ) ) {
			$link = self::$before[ $post->ID ];
			unset( self::$before[ $post->ID ] );
			return $link;
		}
		$published              = clone $post;
		$published->post_status = 'publish';
		return (string) get_permalink( $published );
	}
}
