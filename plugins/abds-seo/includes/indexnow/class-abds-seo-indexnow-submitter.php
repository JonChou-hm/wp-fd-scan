<?php
/**
 * M7 free: submits a post's own URL to IndexNow (api.indexnow.org) once it
 * publishes or is updated while already published, so participating
 * search engines (Bing, Yandex, and others -- NOT Google, which has no
 * public equivalent outside JobPosting/BroadcastEvent) learn about the
 * change without waiting for their next crawl.
 *
 * The save_post -> Action Scheduler trigger is a direct copy of
 * ABDS_SEO_Content_Score_Cache::maybe_schedule()'s own guard set and
 * de-dup check (autosave/revision skip, publish-only, as_has_scheduled_action()
 * against piling up redundant jobs from rapid consecutive saves) -- see
 * that class's own docblock for why each guard exists.
 *
 * Off by default (coordinator, 2026-09-23): unlike the sitemap/robots.txt
 * output this plugin already serves on its own, a submission here tells a
 * THIRD PARTY about every publish/update -- the same "don't silently start
 * a new observable behaviour for an already-live site" reasoning
 * ABDS_SEO_Noindex_Activation already applies to noindex/nofollow. The key
 * file (class-abds-seo-indexnow-key.php) is harmless and always served;
 * only the submission itself is gated on the enabled setting.
 *
 * Also gated on the site plausibly being publicly reachable at all
 * (coordinator, 2026-09-23, fixing a real live-tested gap: an early test
 * on a local wp-env stand submitted anyway and drew a 429 from
 * api.indexnow.org, very likely a real consequence of hammering it from
 * a non-public address that could never satisfy its own key-file check).
 * See is_publicly_reachable()'s own docblock.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedules and performs the actual IndexNow submission.
 */
class ABDS_SEO_Indexnow_Submitter {

	/**
	 * Action Scheduler hook name for one submission.
	 */
	const HOOK = 'abds_seo_indexnow_submit';

	/**
	 * Cron hook for the one deferred retry after a network-level failure.
	 */
	const RETRY_CRON_HOOK = 'abds_seo_indexnow_retry';

	const GROUP = 'abds-seo';

	/**
	 * How long the outbound submission may take before this plugin gives
	 * up -- matches ABDS_SEO_Sitemap_Controller::PROBE_TIMEOUT_SECONDS'
	 * own reasoning: WordPress core's own wp_remote_*() default, not a
	 * stricter number picked independently.
	 */
	const TIMEOUT_SECONDS = 5;

	/**
	 * Delay before the one automatic retry after a network-level failure
	 * (a WP_Error -- the request never completed at all, not any real HTTP
	 * response). Short: unlike the sitemap probe's TIMEOUT/CONNECTION
	 * split, this doesn't attempt to classify the failure further -- one
	 * retry either clears a transient blip or it doesn't, and a second
	 * failure is left in the log rather than retried indefinitely.
	 */
	const RETRY_DELAY_SECONDS = 2 * MINUTE_IN_SECONDS;

	/**
	 * Option holding the last 50 submission attempts, most-recent-first.
	 */
	const LOG_OPTION = 'abds_seo_indexnow_log';

	const LOG_MAX_ENTRIES = 50;

	/**
	 * Registers this class's hooks with the plugin's hook loader.
	 *
	 * @param ABDS_SEO_Loader $loader Hook loader.
	 */
	public function register_hooks( ABDS_SEO_Loader $loader ): void {
		$loader->add_action( 'save_post', $this, 'maybe_schedule', 10, 2 );
		$loader->add_action( self::HOOK, $this, 'submit', 10, 1 );
		$loader->add_action( self::RETRY_CRON_HOOK, $this, 'submit', 10, 1 );
	}

	/**
	 * Whether the IndexNow submission toggle is on.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		$settings = get_option( 'abds_seo_settings', array() );

		return (bool) ( $settings['indexnow']['enabled'] ?? false );
	}

	/**
	 * Schedules a background submission for one post, mirroring
	 * ABDS_SEO_Content_Score_Cache::maybe_schedule()'s own guard order and
	 * de-dup check (see that method's own docblock).
	 *
	 * @param int     $post_id Post ID being saved.
	 * @param WP_Post $post    Post object.
	 */
	public function maybe_schedule( $post_id, $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			return;
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		if ( ! array_key_exists( $post->post_type, ABDS_SEO_Taxonomy_Helper::public_post_types() ) ) {
			return;
		}

		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return; // Action Scheduler not available; a missed submission is not worth blocking the save for.
		}

		if ( as_has_scheduled_action( self::HOOK, array( $post_id ), self::GROUP ) ) {
			return;
		}

		as_schedule_single_action( time(), self::HOOK, array( $post_id ), self::GROUP );
	}

	/**
	 * Submits one post's URL to IndexNow and logs the outcome. A WP_Error
	 * (the request never completed) or a 429 (rate-limited -- a real
	 * response saying "not now", not "no") both get the one automatic
	 * retry; any OTHER real HTTP response (success or a 4xx rejection) is
	 * final, since that's a configuration fact this plugin can't fix by
	 * asking again (see this class's own docblock).
	 *
	 * @param int $post_id Post ID to submit.
	 */
	public function submit( int $post_id ): void {
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return;
		}

		$key = ABDS_SEO_Indexnow_Key::key();
		if ( '' === $key ) {
			return;
		}

		// Coordinator, 2026-09-23: a local/dev/staging site can't be
		// reached by IndexNow's own crawler to verify the key file
		// anyway, so submitting from one is pure noise -- and, on a
		// shared IP, the likely real cause of the 429 this same check
		// exists partly to protect against. Logged, not silently
		// skipped, so it's visible in the journal why nothing was sent.
		if ( ! $this->is_publicly_reachable() ) {
			$this->log( $url, 0, false, __( 'Skipped: this site is not publicly reachable (local/development environment).', 'abds-seo' ) );
			return;
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$response = wp_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout' => self::TIMEOUT_SECONDS,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => ABDS_SEO_Indexnow_Key::key_url(),
						'urlList'     => array( $url ),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->log( $url, 0, false );
			$this->maybe_schedule_retry( $post_id );
			return;
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$success = $code >= 200 && $code < 300;
		$this->log( $url, $code, $success );

		if ( 429 === $code ) {
			$this->maybe_schedule_retry( $post_id );
		}
	}

	/**
	 * Whether this site can plausibly be reached from the outside right
	 * now -- IndexNow's own consumers would need to fetch the key file
	 * back to trust a submission, which is impossible from a local/dev
	 * environment or an address that was never meant to be public. Thin
	 * WP-glue wrapper (gathers the real environment/home-URL values) over
	 * the pure, unit-tested check below.
	 *
	 * @return bool
	 */
	protected function is_publicly_reachable(): bool {
		$home = home_url();

		return self::is_public_host(
			(string) wp_parse_url( $home, PHP_URL_HOST ),
			wp_parse_url( $home, PHP_URL_PORT ),
			wp_get_environment_type()
		);
	}

	/**
	 * The pure check itself, no WP calls -- unit-tested directly. Two
	 * independent signals, either one enough to say no: an explicitly-
	 * declared local/development environment type, or the host's own
	 * shape (an undeclared but obviously local address -- localhost, a
	 * bare IP, a .test/.local TLD, or an explicit non-standard port, all
	 * conventional signs of a dev/test stand that was never configured
	 * with WP_ENVIRONMENT_TYPE at all -- this project's own scratch
	 * stands are exactly this case).
	 *
	 * @param string   $host             Home URL's host, e.g. 'example.com'.
	 * @param int|null $port             Home URL's explicit port, or null if none.
	 * @param string   $environment_type wp_get_environment_type()'s own return value.
	 * @return bool
	 */
	public static function is_public_host( string $host, ?int $port, string $environment_type ): bool {
		if ( in_array( $environment_type, array( 'local', 'development' ), true ) ) {
			return false;
		}

		if ( '' === $host || 'localhost' === $host ) {
			return false;
		}

		if ( preg_match( '/\.(test|local)$/i', $host ) ) {
			return false;
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false; // A bare IP host, 127.* included.
		}

		if ( $port && ! in_array( $port, array( 80, 443 ), true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Schedules the one deferred retry after a network-level failure,
	 * guarded against stacking duplicates the same way
	 * ABDS_SEO_Sitemap_Controller::maybe_schedule_retry() already is.
	 *
	 * @param int $post_id Post ID to retry.
	 */
	protected function maybe_schedule_retry( int $post_id ): void {
		if ( wp_next_scheduled( self::RETRY_CRON_HOOK, array( $post_id ) ) ) {
			return;
		}

		wp_schedule_single_event( time() + self::RETRY_DELAY_SECONDS, self::RETRY_CRON_HOOK, array( $post_id ) );
	}

	/**
	 * Appends one attempt to the recent-submissions log, most-recent-first,
	 * trimmed to LOG_MAX_ENTRIES -- a simple option, not a new DB table:
	 * this is a "recent activity" list (ТЗ: «журнал останніх подач»), not
	 * an unbounded audit trail.
	 *
	 * @param string $url     Submitted URL.
	 * @param int    $code    HTTP response code, or 0 if the request never completed/was skipped.
	 * @param bool   $success Whether this attempt is considered successful.
	 * @param string $note    Optional human-readable reason, shown in the UI -- currently only the
	 *                         "not publicly reachable" skip uses this; a real attempt leaves it empty.
	 */
	protected function log( string $url, int $code, bool $success, string $note = '' ): void {
		$log = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift(
			$log,
			array(
				'url'           => $url,
				'submitted_at'  => time(),
				'response_code' => $code,
				'success'       => $success,
				'note'          => $note,
			)
		);

		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_MAX_ENTRIES ) );
	}
}
