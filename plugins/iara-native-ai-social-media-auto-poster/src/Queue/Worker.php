<?php
/**
 * Social publication queue worker.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Queue;

use IaraNativeAISocialMediaAutoPoster\AI\AiService;
use IaraNativeAISocialMediaAutoPoster\Content\Formatter;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Publish\BlueskyPublisher;
use IaraNativeAISocialMediaAutoPoster\Publish\FacebookPublisher;
use IaraNativeAISocialMediaAutoPoster\Publish\InstagramPublisher;
use IaraNativeAISocialMediaAutoPoster\Publish\LinkedInPublisher;
use IaraNativeAISocialMediaAutoPoster\Publish\PinterestPublisher;
use IaraNativeAISocialMediaAutoPoster\Publish\PublisherInterface;
use IaraNativeAISocialMediaAutoPoster\Publish\ThreadsPublisher;
use IaraNativeAISocialMediaAutoPoster\Publish\TumblrPublisher;
use IaraNativeAISocialMediaAutoPoster\Publish\XPublisher;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;
use IaraNativeAISocialMediaAutoPoster\Support\ExecutionBudget;
use RuntimeException;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Worker {
	const CRON_HOOK   = 'inaismap_process_queue';
	const LOCK_OPTION = 'inaismap_worker_lock';
	const LOCK_TTL    = 30 * MINUTE_IN_SECONDS;
	const CRON_DELAY  = 45;

	/** @var bool Prevent two cron events from executing heavy work in one request. */
	private static $cron_processed = false;

	/** @var Repository */
	private $repository;

	/**
	 * @param Repository $repository Queue repository.
	 */
	public function __construct( Repository $repository ) {
		$this->repository = $repository;
	}

	/** Register worker hook. */
	public function register() {
		add_action( self::CRON_HOOK, array( $this, 'run' ) );
	}

	/**
	 * Enqueue a delayed, single-job tick; WordPress itself starts due cron events.
	 * Never spawn a second loopback request from a post save or admin request.
	 *
	 * @return void
	 */
	public static function schedule_soon() {
		$args = array( 1 );
		if ( ! wp_next_scheduled( self::CRON_HOOK, $args ) ) {
			wp_schedule_single_event( time() + self::CRON_DELAY, self::CRON_HOOK, $args );
		}
	}

	/**
	 * Process one job on web cron, or a bounded batch from an isolated CLI worker.
	 * An HTTP worker may spend a long time inside a single provider call; a time
	 * check between jobs cannot bound that call, so no second job is run on cron.
	 *
	 * @param int $limit Maximum CLI jobs; cron always processes a single job.
	 * @return int Number of claimed jobs.
	 */
	public function run( $limit = 1 ) {
		$is_cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! $is_cli && defined( 'INAISMAP_CLI_ONLY' ) && INAISMAP_CLI_ONLY ) {
			return 0;
		}
		$limit  = $is_cli ? max( 1, min( 20, (int) $limit ) ) : 1;
		if ( ! $is_cli && self::$cron_processed ) {
			return 0;
		}
		if ( ! $this->acquire_lock() ) {
			return 0;
		}
		if ( ! $is_cli ) {
			self::$cron_processed = true;
		}

		$processed = 0;
		$started   = microtime( true );
		try {
			while ( $processed < $limit ) {
				$job = $this->repository->claim_next();
				if ( ! $job ) {
					break;
				}
				$this->process( $job );
				++$processed;
				if ( $is_cli && microtime( true ) - $started >= 20 ) {
					break;
				}
			}
		} finally {
			$this->release_lock();
		}

		if ( $this->repository->has_due() ) {
			self::schedule_soon();
		}
		return $processed;
	}

	/**
	 * Process one job.
	 *
	 * @param array $job Job row.
	 * @return void
	 */
	private function process( $job ) {
		$attempts = (int) $job['attempts'] + 1;
		try {
			$post_id = (int) $job['post_id'];
			$network = sanitize_key( (string) $job['network'] );
			$reason  = $this->skip_reason( $post_id, $network );
			if ( '' !== $reason ) {
				$this->repository->skip( (int) $job['id'], $reason );
				return;
			}

			ExecutionBudget::begin();
			$context   = PostContext::from_post_id( $post_id );
			$formatter = new Formatter();
			$ai        = new AiService();
			$context->social_image_url = $ai->generate_image( $context );
			$fallback  = $formatter->format( $context, $network );
			$copy      = $ai->generate_copy( $context, $network, $fallback );
			$copy      = $formatter->constrain( $copy, $network );
			ExecutionBudget::require_time();
			$result    = $this->publisher( $network )->publish( $context, $copy );
			$this->repository->record_receipt( (int) $job['id'], $result->remote_id );
			$this->repository->succeed( (int) $job['id'], $result->remote_id );
		} catch ( Throwable $error ) {
			$max = max( 1, min( 10, (int) Settings::all()['max_attempts'] ) );
			$this->repository->fail( (int) $job['id'], $attempts, $error, $max );
		} finally {
			ExecutionBudget::end();
		}
	}

	/**
	 * Determine whether a queued job should be skipped using the latest saved state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $network Network key.
	 * @return string Empty string when the job may publish, otherwise a reason.
	 */
	private function skip_reason( $post_id, $network ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return __( 'Skipped because the source post is no longer published.', 'iara-native-ai-social-media-auto-poster' );
		}

		$settings = Settings::all();
		if ( ! in_array( $network, Settings::enabled_networks(), true ) ) {
			return __( 'Skipped because this network is no longer enabled.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( ! Settings::network_ready( $network ) ) {
			return __( 'Skipped because no usable publishing destination is currently selected for this network.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( ! in_array( $post->post_type, (array) $settings['post_types'], true ) ) {
			return __( 'Skipped because this post type is no longer enabled.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( '1' === (string) get_post_meta( $post_id, '_inaismap_disable', true ) ) {
			return __( 'Skipped by the per-post publishing control.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( '1' === (string) get_post_meta( $post_id, '_inaismap_networks_override', true ) ) {
			$selected = (array) get_post_meta( $post_id, '_inaismap_networks', true );
			if ( ! in_array( $network, $selected, true ) ) {
				return __( 'Skipped by the per-post network override.', 'iara-native-ai-social-media-auto-poster' );
			}
		}

		return '';
	}

	/**
	 * Resolve publisher.
	 *
	 * @param string $network Network key.
	 * @return PublisherInterface
	 * @throws RuntimeException Unsupported network.
	 */
	private function publisher( $network ) {
		switch ( $network ) {
			case 'facebook':
				return new FacebookPublisher();
			case 'instagram':
				return new InstagramPublisher();
			case 'threads':
				return new ThreadsPublisher();
			case 'linkedin':
				return new LinkedInPublisher();
			case 'x':
				return new XPublisher();
			case 'pinterest':
				return new PinterestPublisher();
			case 'bluesky':
				return new BlueskyPublisher();
			case 'tumblr':
				return new TumblrPublisher();
			default:
				throw new RuntimeException( __( 'Unsupported social network.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
	}

	/** @var string Token of the currently owned lease. */
	private $lock_token = '';

	/**
	 * Acquire a durable lease atomically. Unlike the old 60-second lock, an
	 * in-flight provider/AI call does not admit a parallel worker after one minute.
	 * Stale takeover uses a compare-and-swap, not delete-then-add.
	 *
	 * @return bool
	 */
	private function acquire_lock() {
		global $wpdb;
		$previous = get_option( self::LOCK_OPTION, false );
		$now      = time();
		$token    = ( $now + self::LOCK_TTL ) . '|' . wp_generate_uuid4();

		if ( false === $previous ) {
			$owned = add_option( self::LOCK_OPTION, $token, '', false );
		} else {
			$parts = explode( '|', (string) $previous, 2 );
			$expiry = count( $parts ) > 1 ? (int) $parts[0] : ( (int) $previous + MINUTE_IN_SECONDS );
			if ( $expiry > $now ) {
				return false;
			}
			$owned = 1 === $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic stale lease takeover for this plugin's private option.
				$wpdb->prepare(
					'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
					$wpdb->options,
					$token,
					self::LOCK_OPTION,
					(string) $previous
				)
			);
			wp_cache_delete( self::LOCK_OPTION, 'options' );
		}
		if ( $owned ) {
			$this->lock_token = $token;
		}
		return (bool) $owned;
	}

	/** Release only the lease owned by this exact worker. */
	private function release_lock() {
		global $wpdb;
		if ( '' === $this->lock_token ) {
			return;
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete prevents releasing another worker's lease.
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				self::LOCK_OPTION,
				$this->lock_token
			)
		);
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		$this->lock_token = '';
	}
}
