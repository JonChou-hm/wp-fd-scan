<?php
/**
 * IndexNow in the posts lists.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Admin;

use UPGeoSEO\IndexNow\Eligibility;
use UPGeoSEO\IndexNow\Log;
use UPGeoSEO\IndexNow\Queue;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Adds three things to the lists of enabled post types: an IndexNow column with each post's last submission, a
 * "Submit to IndexNow" row action, and the same bulk action. Both actions send at once and report back.
 */
final class PostsList {

	/**
	 * Column key.
	 */
	const COLUMN = 'upgeoseo_indexnow';

	/**
	 * Row and bulk action name, and the admin-post action.
	 */
	const ACTION = 'upgeoseo_indexnow_submit';

	/**
	 * Registers the screen loader and the row action's handler.
	 */
	public static function register(): void {
		add_action( 'load-edit.php', array( self::class, 'load' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_row_action' ) );
	}

	/**
	 * Adds the column, the actions and the notice on a posts list of an enabled post type.
	 *
	 * @param string $post_type The list's post type; defaults to the current screen's.
	 */
	public static function load( string $post_type = '' ): void {
		if ( '' === $post_type ) {
			$screen    = get_current_screen();
			$post_type = $screen ? (string) $screen->post_type : '';
		}
		if ( '' === $post_type || ! in_array( $post_type, Eligibility::post_types(), true ) ) {
			return;
		}
		add_filter( "manage_{$post_type}_posts_columns", array( self::class, 'add_column' ) );
		add_action( "manage_{$post_type}_posts_custom_column", array( self::class, 'render_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( "bulk_actions-edit-{$post_type}", array( self::class, 'bulk_actions' ) );
		add_filter( "handle_bulk_actions-edit-{$post_type}", array( self::class, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Adds the IndexNow column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function add_column( $columns ) {
		$columns[ self::COLUMN ] = __( 'IndexNow', 'upgeoseo' );
		return $columns;
	}

	/**
	 * Prints a post's last submission.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$last = get_post_meta( (int) $post_id, Log::META, true );
		if ( ! is_array( $last ) || empty( $last['time'] ) ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Not submitted yet', 'upgeoseo' ) . '</span>';
			return;
		}
		$status = (int) $last['status'];
		$label  = in_array( $status, array( 200, 202 ), true )
			? __( 'Submitted', 'upgeoseo' )
			/* translators: %d: HTTP status code, 0 when there was no response. */
			: sprintf( __( 'Failed (HTTP %d)', 'upgeoseo' ), $status );
		printf(
			'%1$s<br><small>%2$s</small>',
			esc_html( $label ),
			/* translators: %s: a time span such as "5 mins". */
			esc_html( sprintf( __( '%s ago', 'upgeoseo' ), human_time_diff( (int) $last['time'] ) ) )
		);
	}

	/**
	 * The "Submit to IndexNow" row action, for posts the user may edit and that would be submitted.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param mixed                 $post    The post (a WP_Post, unless another plugin applies the filter oddly).
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || ! Eligibility::enabled() || ! current_user_can( 'edit_post', $post->ID )
			|| ! Eligibility::post_is_indexable( $post ) ) {
			return $actions;
		}
		$url                     = wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'post'   => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $post->ID
		);
		$actions[ self::ACTION ] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Submit to IndexNow', 'upgeoseo' ) );
		return $actions;
	}

	/**
	 * Handles the row action: checks the nonce and the capability, sends, and goes back to the list.
	 */
	public static function handle_row_action(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line, for this post ID.
		check_admin_referer( self::ACTION . '_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to submit this post.', 'upgeoseo' ), '', array( 'response' => 403 ) );
		}
		$back = wp_get_referer();
		wp_safe_redirect( self::redirect_url( $back ? $back : admin_url( 'edit.php' ), self::submit( array( $post_id ) ) ) );
		exit;
	}

	/**
	 * Adds the bulk action.
	 *
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public static function bulk_actions( $actions ) {
		if ( Eligibility::enabled() ) {
			$actions[ self::ACTION ] = __( 'Submit to IndexNow', 'upgeoseo' );
		}
		return $actions;
	}

	/**
	 * Handles the bulk action. Core has checked the bulk nonce before this filter runs.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Bulk action.
	 * @param int[]  $post_ids Selected posts.
	 */
	public static function handle_bulk_action( $redirect, $action, $post_ids ): string {
		if ( self::ACTION !== $action ) {
			return (string) $redirect;
		}
		$ids = array();
		foreach ( (array) $post_ids as $id ) {
			if ( current_user_can( 'edit_post', (int) $id ) ) {
				$ids[] = (int) $id;
			}
		}
		return self::redirect_url( (string) $redirect, self::submit( $ids ) );
	}

	/**
	 * Queues the indexable posts among the IDs and sends them now.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array{sent: int, skipped: int, status: int}
	 */
	public static function submit( array $ids ): array {
		$urls = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && Eligibility::post_is_indexable( $post ) ) {
				$urls[ (string) get_permalink( $post ) ] = $post->ID;
			}
		}
		Queue::add( $urls );
		$status = 0;
		foreach ( Queue::flush() as $result ) {
			$status = $result->status;
		}
		return array(
			'sent'    => count( $urls ),
			'skipped' => count( $ids ) - count( $urls ),
			'status'  => $status,
		);
	}

	/**
	 * Shows what the last row or bulk action did. The values are read for display only and cast to integers.
	 */
	public static function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only; every value is cast to int.
		if ( ! isset( $_GET['upgeoseo_indexnow_sent'] ) ) {
			return;
		}
		$sent    = absint( $_GET['upgeoseo_indexnow_sent'] );
		$skipped = isset( $_GET['upgeoseo_indexnow_skipped'] ) ? absint( $_GET['upgeoseo_indexnow_skipped'] ) : 0;
		$status  = isset( $_GET['upgeoseo_indexnow_status'] ) ? absint( $_GET['upgeoseo_indexnow_status'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$ok      = $sent > 0 && in_array( $status, array( 200, 202 ), true );
		$message = $ok
			/* translators: %d: number of URLs. */
			? sprintf( _n( 'IndexNow: %d URL submitted.', 'IndexNow: %d URLs submitted.', $sent, 'upgeoseo' ), $sent )
			/* translators: 1: number of URLs, 2: HTTP status code (0 when there was no response). */
			: sprintf( __( 'IndexNow: %1$d URLs not submitted (HTTP %2$d). See Settings → UPGeoSEO for the log.', 'upgeoseo' ), $sent, $status );
		if ( $skipped > 0 ) {
			/* translators: %d: number of posts. */
			$message .= ' ' . sprintf( _n( '%d post skipped: not published, password-protected or noindex.', '%d posts skipped: not published, password-protected or noindex.', $skipped, 'upgeoseo' ), $skipped );
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', $ok ? 'success' : 'warning', esc_html( $message ) );
	}

	/**
	 * Adds the outcome to a redirect URL.
	 *
	 * @param string                                     $url    Redirect URL.
	 * @param array{sent: int, skipped: int, status: int} $counts Outcome.
	 */
	private static function redirect_url( string $url, array $counts ): string {
		return add_query_arg(
			array(
				'upgeoseo_indexnow_sent'    => $counts['sent'],
				'upgeoseo_indexnow_skipped' => $counts['skipped'],
				'upgeoseo_indexnow_status'  => $counts['status'],
			),
			$url
		);
	}
}
