<?php
/**
 * Google index status in the posts lists.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Admin;

use UPGeoSEO\Google\Api;
use UPGeoSEO\Google\Connection;
use UPGeoSEO\Google\Inventory;
use UPGeoSEO\Google\Sync;
use UPGeoSEO\IndexNow\Eligibility;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * While the site is connected, the lists of enabled post types get two things:
 * - an "In Google index?" column, built only from the post meta that the sync wrote, so rendering makes no request;
 * - a "Check in Google" row action, which asks UPGeoSEO for an immediate inspection.
 */
final class GoogleColumn {

	/**
	 * Column key.
	 */
	const COLUMN = 'upgeoseo_google';

	/**
	 * Row action name, admin-post action and nonce prefix.
	 */
	const ACTION = 'upgeoseo_google_check';

	/**
	 * Query argument that carries the outcome back to the list.
	 */
	const OUTCOME_ARG = 'upgeoseo_google_checked';

	/**
	 * Registers the screen loader and the row action's handler.
	 */
	public static function register(): void {
		add_action( 'load-edit.php', array( self::class, 'load' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_check' ) );
	}

	/**
	 * Adds the column, the row action and the outcome notice on a list of an enabled post type, while connected.
	 *
	 * @param string $post_type The list's post type; defaults to the current screen's.
	 */
	public static function load( string $post_type = '' ): void {
		if ( ! Connection::is_connected() ) {
			return;
		}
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
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Adds the column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function add_column( $columns ) {
		$columns[ self::COLUMN ] = __( 'In Google index?', 'upgeoseo' );
		return $columns;
	}

	/**
	 * Prints a post's status from its meta.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$status = get_post_meta( (int) $post_id, Sync::META, true );
		if ( ! is_array( $status ) || empty( $status['verdict'] ) ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Not inspected yet', 'upgeoseo' ) . '</span>';
			return;
		}
		echo esc_html( self::verdict_label( (string) $status['verdict'] ) );
		if ( 'not_indexed' === $status['verdict'] && ! empty( $status['coverage_state'] ) ) {
			echo '<br><small>' . esc_html( (string) $status['coverage_state'] ) . '</small>';
		}
		foreach ( isset( $status['issues'] ) && is_array( $status['issues'] ) ? $status['issues'] : array() as $issue ) {
			echo '<br><small><strong>' . esc_html( self::issue_label( (string) $issue ) ) . '</strong></small>';
		}
		$time = empty( $status['inspected_at'] ) ? false : strtotime( (string) $status['inspected_at'] );
		if ( $time ) {
			/* translators: %s: a time span such as "5 mins". */
			echo '<br><small>' . esc_html( sprintf( __( 'Checked %s ago', 'upgeoseo' ), human_time_diff( $time ) ) ) . '</small>';
		}
	}

	/**
	 * The "Check in Google" row action, for tracked posts the user may edit, while the connection works.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param mixed                 $post    The post (a WP_Post, unless another plugin applies the filter oddly).
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || ! Connection::is_usable() || ! current_user_can( 'edit_post', $post->ID )
			|| ! Inventory::tracks( $post ) ) {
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
		$actions[ self::ACTION ] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Check in Google', 'upgeoseo' ) );
		return $actions;
	}

	/**
	 * Handles the row action: checks the nonce and the capability, asks for the inspection, and goes back to the list.
	 */
	public static function handle_check(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line, for this post ID.
		check_admin_referer( self::ACTION . '_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to check this post.', 'upgeoseo' ), '', array( 'response' => 403 ) );
		}
		$back = wp_get_referer();
		wp_safe_redirect( add_query_arg( self::OUTCOME_ARG, self::check( $post_id ), $back ? $back : admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * Asks UPGeoSEO to inspect a post now and stores the answer.
	 *
	 * @param int $post_id Post ID.
	 * @return string A verdict (indexed, not_indexed, pending, unknown, error), or queued, not_tracked,
	 *                not_connected, limit (the plan's daily Check now limit is used) or failed.
	 */
	public static function check( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post || ! Inventory::tracks( $post ) ) {
			return 'not_tracked';
		}
		if ( ! Connection::is_usable() ) {
			return 'not_connected';
		}
		$url    = (string) get_permalink( $post );
		$result = Api::inspect( array( $url ), 'now' );
		if ( is_wp_error( $result ) && 'upgeoseo_api_unknown_urls' === $result->get_error_code() ) {
			// UPGeoSEO has not received this URL yet (a post published moments ago): send it, then ask once more.
			$pushed = Api::push_urls( array( Inventory::item( $post ) ) );
			$result = is_wp_error( $pushed ) ? $pushed : Api::inspect( array( $url ), 'now' );
		}
		if ( is_wp_error( $result ) ) {
			return 'upgeoseo_api_check_now_limit' === $result->get_error_code() ? 'limit' : 'failed';
		}
		if ( 200 === $result['status'] && isset( $result['body']['item'] ) && is_array( $result['body']['item'] ) && '' !== Sync::store( $result['body']['item'] ) ) {
			$status = get_post_meta( $post->ID, Sync::META, true );
			return is_array( $status ) && ! empty( $status['verdict'] ) ? (string) $status['verdict'] : 'unknown';
		}
		return 'queued';
	}

	/**
	 * Shows what the last "Check in Google" did. The value is read for display only and compared with known outcomes.
	 */
	public static function notice(): void {
		$outcome = isset( $_GET[ self::OUTCOME_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::OUTCOME_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( '' === $outcome ) {
			return;
		}
		$messages = array(
			'indexed'       => array( 'success', __( 'Google: the post is indexed.', 'upgeoseo' ) ),
			'not_indexed'   => array( 'warning', __( 'Google: the post is not indexed. The column shows why.', 'upgeoseo' ) ),
			'pending'       => array( 'info', __( 'Google: the inspection is pending.', 'upgeoseo' ) ),
			'unknown'       => array( 'info', __( 'Google has no data about this post yet.', 'upgeoseo' ) ),
			'error'         => array( 'warning', __( 'Google could not inspect this post. Try again later.', 'upgeoseo' ) ),
			'queued'        => array( 'info', __( 'The inspection is queued; the result appears after the next sync.', 'upgeoseo' ) ),
			'not_tracked'   => array( 'warning', __( 'This post is not tracked: it is not published, has a password, or is noindex.', 'upgeoseo' ) ),
			'not_connected' => array( 'warning', __( 'UPGeoSEO is not connected. Reconnect in Settings → UPGeoSEO.', 'upgeoseo' ) ),
			'limit'         => array( 'warning', __( 'Today’s "Check in Google" limit for your UPGeoSEO plan is used. It resets at midnight UTC; the hourly checks go on meanwhile.', 'upgeoseo' ) ),
			'failed'        => array( 'error', __( 'UPGeoSEO could not be reached, or refused the request. Try again later.', 'upgeoseo' ) ),
		);
		if ( ! isset( $messages[ $outcome ] ) ) {
			return;
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $outcome ][0] ), esc_html( $messages[ $outcome ][1] ) );
	}

	/**
	 * The words for a verdict.
	 *
	 * @param string $verdict Verdict.
	 */
	public static function verdict_label( string $verdict ): string {
		switch ( $verdict ) {
			case 'indexed':
				return __( 'Indexed', 'upgeoseo' );
			case 'not_indexed':
				return __( 'Not indexed', 'upgeoseo' );
			case 'pending':
				return __( 'Pending', 'upgeoseo' );
			case 'error':
				return __( 'Inspection failed', 'upgeoseo' );
			default:
				return __( 'Unknown', 'upgeoseo' );
		}
	}

	/**
	 * The words for an issue.
	 *
	 * @param string $issue Issue type.
	 */
	public static function issue_label( string $issue ): string {
		switch ( $issue ) {
			case 'dropped':
				return __( 'Dropped from the index', 'upgeoseo' );
			case 'noindex':
				return __( 'Blocked by noindex', 'upgeoseo' );
			case 'canonical_mismatch':
				return __( 'Google chose another canonical', 'upgeoseo' );
			case 'crawled_not_indexed_14d':
				return __( 'Crawled, not indexed for 14+ days', 'upgeoseo' );
			default:
				return $issue;
		}
	}
}
