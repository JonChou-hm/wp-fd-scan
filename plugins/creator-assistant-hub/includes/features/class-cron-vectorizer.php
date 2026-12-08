<?php
/**
 * Cron Vectorizer.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Db_Lock;
use CreatorAssistantHub\Utils\Lock_Acquire_Exception;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles background vectorization of posts via an hourly WP-Cron batch job.
 *
 * Posts that have not yet been vectorized (i.e. lack the vectorizer meta key)
 * are processed in batches of 10. A database-level lock prevents concurrent
 * executions in case a cron run overlaps with the next scheduled call.
 *
 * `get_pending_post_ids()` is intentionally public so that the WP-CLI command
 * provided by Hub Pro can reuse the same query logic.
 */
class Cron_Vectorizer {

	private const CRON_HOOK = 'creator_assistant_hub_cron_vectorizer';

	// Design decision: the "drain the backlog" follow-up runs on a dedicated hook,
	// NOT on CRON_HOOK. CRON_HOOK always has a pending occurrence (the recurring
	// hourly event, which WP-Cron reschedules before firing the callback), so a
	// wp_next_scheduled( CRON_HOOK ) guard would always be truthy and the follow-up
	// single event would never be scheduled. A separate hook keeps the guard meaningful.
	private const CATCHUP_HOOK = 'creator_assistant_hub_cron_vectorizer_catchup';

	private const LOCK_KEY   = 'creator_assistant_hub_cron_vectorizer';
	public const  BATCH_SIZE = 10;

	/**
	 * Schedules the hourly cron event and registers the cron callbacks.
	 *
	 * Both the recurring hourly hook and the immediate catch-up hook resolve to
	 * run_vectorization(), so the backlog is drained in BATCH_SIZE steps ~5s apart
	 * until no pending posts remain, without waiting for the next hourly tick.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_vectorization' ) );
		add_action( self::CATCHUP_HOOK, array( __CLASS__, 'run_vectorization' ) );

		// Resume immediately when TOS acceptance is (re)stored, instead of
		// waiting for the next hourly tick, so a backlog paused by
		// run_vectorization()'s TOS gate (see below) drains right away.
		// Hooked on WordPress' own option-change hooks rather than a custom
		// action so this reacts to the Hub options changing through ANY code
		// path (the settings form, WP-CLI, a migration), not only a settings-
		// page submission. update_option_{$option} covers every save after
		// the first; add_option_{$option} covers the very first save on a
		// fresh install, where WordPress uses add_option() instead.
		add_action( 'add_option_' . Settings::OPTION_NAME, array( __CLASS__, 'on_options_changed' ), 10, 2 );
		add_action( 'update_option_' . Settings::OPTION_NAME, array( __CLASS__, 'on_options_changed' ), 10, 2 );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Reacts to the Hub options row being created or updated: if TOS
	 * acceptance just transitioned to true, or the credentials changed while it
	 * is accepted, clear the failed attempts and resume vectorization
	 * immediately.
	 *
	 * Shared callback for both add_option_{$option} (args: $option, $value -
	 * no previous value exists yet) and update_option_{$option} (args:
	 * $old_value, $value). $old_or_option is only ever an array on the
	 * update_option_* path; on add_option_* it is the option name string, in
	 * which case there is by definition no previous "accepted" state.
	 *
	 * @param array|string $old_or_option Previous option value, or the option name.
	 * @param array        $new_value     New option value.
	 *
	 * @return void
	 */
	public static function on_options_changed( $old_or_option, array $new_value ): void {
		$old_value = is_array( $old_or_option ) ? $old_or_option : array();

		$was_accepted = true === ( $old_value[ Settings::ACCEPT_TOS_FIELD ] ?? false );
		$is_accepted  = true === ( $new_value[ Settings::ACCEPT_TOS_FIELD ] ?? false );

		if ( ! $is_accepted ) {
			return;
		}

		// Design decision: new credentials, or terms accepted again, clear the
		// failed attempts. Posts that failed because of a wrong key or a
		// paused service would otherwise wait their day (see
		// Post_Vectorizer::ATTEMPT_META_PREFIX) after the owner fixed it.
		$credentials_changed = false;
		foreach ( array( Settings::OPENAI_API_KEY_FIELD, Settings::QDRANT_API_KEY_FIELD, Settings::QDRANT_ENDPOINT_FIELD ) as $field ) {
			if ( ( $old_value[ $field ] ?? '' ) !== ( $new_value[ $field ] ?? '' ) ) {
				$credentials_changed = true;
			}
		}

		if ( $credentials_changed || ! $was_accepted ) {
			Post_Vectorizer::clear_all_attempts();
			self::schedule_catchup();
		}
	}

	/**
	 * Returns pending posts (without the vectorization meta key) for a given
	 * vectorizer, up to the requested limit.
	 *
	 * Marked public so that the WP-CLI command in Hub Pro can reuse the same
	 * query logic without duplication.
	 *
	 * @param string $vectorizer Fully-qualified vectorizer class name.
	 * @param int    $limit      Maximum number of post IDs to return.
	 *
	 * @return int[] List of post IDs.
	 */
	public static function get_pending_post_ids( string $vectorizer, int $limit ): array {
		$supported_post_types = Post_Vectorizer::get_supported_post_types( $vectorizer );
		if ( empty( $supported_post_types ) ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'        => $supported_post_types,
				'post_status'      => 'publish',
				// Design decision: without this, a password-protected post is never
				// vectorized, so it never gets the status meta and would come back in
				// every batch, taking a slot of the limit away from the other posts.
				'has_password'     => false,
				'posts_per_page'   => $limit,
				// Design decision: a post whose last attempt failed in the last day
				// is left out (see Post_Vectorizer::ATTEMPT_META_PREFIX). A post
				// with no text, or one that always fails (OpenAI credit used up),
				// would otherwise come back in every batch, and ten of them fill
				// it: the posts behind them never get their turn, and the full
				// batch schedules a catch-up run every ~5 seconds forever. Tried
				// again once a day, or at once when the post is saved.
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => Post_Vectorizer::get_post_meta_key( $vectorizer ),
						'compare' => 'NOT EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => Post_Vectorizer::get_attempt_meta_key( $vectorizer ),
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => Post_Vectorizer::get_attempt_meta_key( $vectorizer ),
							'value'   => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
							'compare' => '<',
							'type'    => 'DATETIME',
						),
					),
				),
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'lang'             => '',   // Polylang: query all languages.
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Intentional: cron must index posts across all languages. Combined with lang=>'''' for Polylang; suppresses WPML filters that would otherwise restrict the query to the current language.
				'suppress_filters' => true,
			)
		);

		return $query->posts;
	}

	/**
	 * Vectorizes a list of posts and returns the number successfully processed.
	 *
	 * @param int[] $post_ids List of post IDs to process.
	 *
	 * @return int Number of posts processed.
	 */
	private static function process_posts( array $post_ids ): int {
		$processed = 0;
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( $post ) {
				Post_Vectorizer::create_post_vectors( $post );
				++$processed;
			}
		}

		return $processed;
	}

	/**
	 * Processes a batch of pending posts.
	 *
	 * If the batch was full (suggesting more posts remain), an immediate
	 * single-event is scheduled to run the next batch without waiting for
	 * the hourly interval.
	 *
	 * Uses a MySQL advisory lock (via Db_Lock) to prevent concurrent cron
	 * executions. The lock is released automatically in the finally block,
	 * or by MySQL when the database connection closes.
	 *
	 * @return void
	 */
	public static function run_vectorization(): void {
		// Design decision: TOS acceptance is consent to send post content to
		// OpenAI/Qdrant. Skip the whole run (including the DB lock and the
		// pending-posts query) while consent is withdrawn or the clients
		// aren't configured, so no external request is ever made without it.
		// The hourly/catch-up schedule itself stays in place: nothing needs
		// draining while inactive, and schedule_catchup() resumes it the
		// moment TOS acceptance is restored (see init()).
		if ( ! Settings::is_service_active() ) {
			return;
		}

		try {
			Db_Lock::request(
				self::LOCK_KEY,
				static function (): void {
					$total    = 0;
					$has_more = false;

					foreach ( Post_Vectorizer::get_vectorizers() as $vectorizer ) {
						$post_ids = self::get_pending_post_ids( $vectorizer, self::BATCH_SIZE );
						if ( empty( $post_ids ) ) {
							continue;
						}

						$total += self::process_posts( $post_ids );

						if ( count( $post_ids ) === self::BATCH_SIZE ) {
							$has_more = true;
						}
					}

					if ( $total > 0 ) {
						Plugin::log( sprintf( 'Cron Vectorizer: processed %d posts.', $total ) );
					}

					if ( $has_more ) {
						self::schedule_catchup();
					}
				}
			);
		} catch ( Lock_Acquire_Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- intentional: another cron execution is already in progress, skip this run.
		}
	}

	/**
	 * Schedules an immediate single-event run on CATCHUP_HOOK, unless one is
	 * already pending.
	 *
	 * Used both when a batch fills up (more backlog to drain) and when TOS
	 * acceptance is restored (see init()), so vectorization resumes without
	 * waiting for the next hourly tick.
	 *
	 * @return void
	 */
	public static function schedule_catchup(): void {
		if ( ! wp_next_scheduled( self::CATCHUP_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::CATCHUP_HOOK );
		}
	}

	/**
	 * Cleans up on plugin deactivation or uninstall: removes the scheduled
	 * cron event.
	 *
	 * No lock cleanup is needed: Db_Lock uses MySQL advisory locks that are
	 * connection-scoped and released automatically when the connection closes.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::CATCHUP_HOOK );
	}
}
