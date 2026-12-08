<?php
/**
 * The URL inventory UPGeoSEO inspects.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Google;

use UPGeoSEO\IndexNow\Eligibility;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Tells UPGeoSEO which URLs exist, so its inspection worker knows what is new and what changed.
 *
 * While the site is connected, a post of an enabled post type is queued:
 * - when it is published or updated while published;
 * - with deleted = true when it leaves `publish`, or becomes noindex in an SEO plugin.
 *
 * A debounced WP-Cron event pushes the queue in batches. After connecting, every tracked published post is pushed,
 * page by page. None of this depends on the IndexNow toggle.
 */
final class Inventory {

	/**
	 * Option holding the queue: URL => {modified_at, post_type, deleted}.
	 */
	const QUEUE_OPTION = 'upgeoseo_google_inventory_queue';

	/**
	 * Option holding the full push's progress: the last post ID pushed, or -1 when done.
	 */
	const FULL_PUSH_OPTION = 'upgeoseo_google_full_push';

	/**
	 * WP-Cron hook that pushes the queue.
	 */
	const PUSH_EVENT = 'upgeoseo_google_push';

	/**
	 * WP-Cron hook that pushes every tracked post after connecting.
	 */
	const FULL_PUSH_EVENT = 'upgeoseo_google_full_push';

	/**
	 * Seconds between the first change and the push, so a bulk edit makes one request.
	 */
	const DELAY = 30;

	/**
	 * URLs per request (contract v1 allows 1,000).
	 */
	const BATCH = 1000;

	/**
	 * Posts read per full-push run.
	 */
	const PAGE = 500;

	/**
	 * Permalinks captured before a post is trashed, by post ID.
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
		add_action( self::PUSH_EVENT, array( self::class, 'push' ) );
		add_action( self::FULL_PUSH_EVENT, array( self::class, 'full_push' ) );
	}

	/**
	 * Whether UPGeoSEO tracks a post: published, no password, an enabled post type, and not noindex in an SEO
	 * plugin. Posts marked noindex on purpose are left out, so Google's noindex verdicts point at real problems.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function tracks( WP_Post $post ): bool {
		$tracked = 'publish' === $post->post_status
			&& '' === $post->post_password
			&& in_array( $post->post_type, Eligibility::post_types(), true )
			&& ! Eligibility::seo_noindex( $post );
		/**
		 * Filters whether UPGeoSEO tracks a post's Google index status.
		 *
		 * @param bool    $tracked Whether the post is tracked.
		 * @param WP_Post $post    The post.
		 */
		return (bool) apply_filters( 'upgeoseo_google_track_post', $tracked, $post );
	}

	/**
	 * Publish, update while published, and leaving `publish`.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 * @param mixed  $post       The post (a WP_Post, unless another plugin fires the hook oddly).
	 */
	public static function on_transition( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof WP_Post || ! Connection::is_usable() || wp_is_post_revision( $post ) || wp_is_post_autosave( $post )
			|| ! in_array( $post->post_type, Eligibility::post_types(), true ) ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			self::add( (string) get_permalink( $post ), self::entry( $post, ! self::tracks( $post ) ) );
			return;
		}
		if ( 'publish' === $old_status ) {
			self::add( self::permalink_before( $post ), self::entry( $post, true ) );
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
		if ( ! $post || 'publish' !== $post->post_status || ! Connection::is_usable()
			|| ! in_array( $post->post_type, Eligibility::post_types(), true ) ) {
			return;
		}
		self::add( (string) get_permalink( $post ), self::entry( $post, true ) );
	}

	/**
	 * Queues a URL and schedules the push.
	 *
	 * @param string               $url   URL.
	 * @param array<string, mixed> $entry {modified_at, post_type, deleted}.
	 */
	public static function add( string $url, array $entry ): void {
		if ( '' === $url ) {
			return;
		}
		$queue         = self::queue();
		$queue[ $url ] = $entry;
		update_option( self::QUEUE_OPTION, $queue, false );
		if ( ! wp_next_scheduled( self::PUSH_EVENT ) ) {
			wp_schedule_single_event( time() + self::DELAY, self::PUSH_EVENT );
		}
	}

	/**
	 * The queue.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function queue(): array {
		$queue = get_option( self::QUEUE_OPTION, array() );
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Pushes one batch of the queue. What was sent leaves the queue, unless it changed meanwhile; what is left, or a
	 * failure, schedules another run.
	 */
	public static function push(): void {
		if ( ! Connection::is_usable() ) {
			return;
		}
		$batch = array_slice( self::queue(), 0, self::BATCH, true );
		if ( ! $batch ) {
			return;
		}
		$items = array();
		foreach ( $batch as $url => $entry ) {
			$items[] = array_merge( array( 'url' => (string) $url ), $entry );
		}
		$result = Api::push_urls( $items );
		if ( is_wp_error( $result ) ) {
			if ( 401 !== Api::error_status( $result ) ) { // After a 401 nothing runs until the site reconnects.
				wp_schedule_single_event( time() + Api::retry_delay( $result ), self::PUSH_EVENT );
			}
			return;
		}
		$queue = self::queue();
		foreach ( $batch as $url => $entry ) {
			if ( isset( $queue[ $url ] ) && $queue[ $url ] === $entry ) {
				unset( $queue[ $url ] );
			}
		}
		update_option( self::QUEUE_OPTION, $queue, false );
		if ( $queue ) {
			wp_schedule_single_event( time() + 1, self::PUSH_EVENT );
		}
	}

	/**
	 * Starts pushing every tracked published post, from the lowest ID.
	 */
	public static function start_full_push(): void {
		update_option( self::FULL_PUSH_OPTION, 0, false );
		wp_clear_scheduled_hook( self::FULL_PUSH_EVENT );
		wp_schedule_single_event( time(), self::FULL_PUSH_EVENT );
	}

	/**
	 * One full-push run: the next page of published posts after the last ID pushed. It schedules the next run until
	 * a page comes back short.
	 */
	public static function full_push(): void {
		$after = (int) get_option( self::FULL_PUSH_OPTION, -1 );
		if ( $after < 0 || ! Connection::is_usable() ) {
			return;
		}
		$ids = self::published_ids_after( $after );
		if ( ! $ids ) {
			update_option( self::FULL_PUSH_OPTION, -1, false );
			return;
		}
		$items = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && self::tracks( $post ) ) {
				$items[] = self::item( $post );
			}
		}
		if ( $items ) {
			$result = Api::push_urls( $items );
			if ( is_wp_error( $result ) ) {
				if ( 401 !== Api::error_status( $result ) ) { // After a 401 nothing runs until the site reconnects.
					wp_schedule_single_event( time() + Api::retry_delay( $result ), self::FULL_PUSH_EVENT );
				}
				return;
			}
		}
		$done = count( $ids ) < self::PAGE;
		update_option( self::FULL_PUSH_OPTION, $done ? -1 : (int) end( $ids ), false );
		if ( ! $done ) {
			wp_schedule_single_event( time() + 5, self::FULL_PUSH_EVENT );
		}
	}

	/**
	 * Published posts of the enabled post types with an ID above a value, lowest first, one page.
	 *
	 * @param int $after Post ID.
	 * @return int[]
	 */
	private static function published_ids_after( int $after ): array {
		$where = static function ( $sql ) use ( $after ) {
			global $wpdb;
			return $sql . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after );
		};
		add_filter( 'posts_where', $where );
		$ids = get_posts(
			array(
				'post_type'        => Eligibility::post_types(),
				'post_status'      => 'publish',
				'has_password'     => false,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'posts_per_page'   => self::PAGE,
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
		remove_filter( 'posts_where', $where );
		return array_map( 'intval', $ids );
	}

	/**
	 * The inventory item for a tracked post, as POST /sites/{id}/urls takes it.
	 *
	 * @param WP_Post $post The post.
	 * @return array{url: string, modified_at: string, post_type: string, deleted: bool}
	 */
	public static function item( WP_Post $post ): array {
		return array_merge( array( 'url' => (string) get_permalink( $post ) ), self::entry( $post, false ) );
	}

	/**
	 * An inventory entry for a post.
	 *
	 * @param WP_Post $post    The post.
	 * @param bool    $deleted Whether the URL left the site (or stopped being tracked).
	 * @return array{modified_at: string, post_type: string, deleted: bool}
	 */
	private static function entry( WP_Post $post, bool $deleted ): array {
		return array(
			'modified_at' => (string) get_post_modified_time( 'c', true, $post ),
			'post_type'   => $post->post_type,
			'deleted'     => $deleted,
		);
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
