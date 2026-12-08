<?php
/**
 * Orchestrates incremental full-site content visibility scans.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/interface-scanner-provider.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/scanners/class-scanner-content.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/scanners/class-scanner-performance.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/scanners/class-scanner-woocommerce.php';

/**
 * Runs batched full-site scans with persisted progress between requests.
 */
final class Content_Visibility_Scanner {

	/**
	 * Soft per-request processing budget in seconds.
	 */
	public const BATCH_TIME_BUDGET_SECONDS = 5.0;

	/**
	 * Default delay between AJAX batches in milliseconds.
	 */
	public const DEFAULT_BATCH_DELAY_MS = 750;

	/**
	 * Sites with more than this many posts + media items are treated as large.
	 */
	public const LARGE_SITE_THRESHOLD = 1000;

	/**
	 * Registered scan providers. Heuristic providers ship by default; AI providers can register later.
	 *
	 * @return list<Content_Visibility_Scanner_Provider_Interface>
	 */
	public static function get_providers(): array {
		$providers = array(
			new Content_Visibility_Scanner_Content(),
			new Content_Visibility_Scanner_Performance(),
			new Content_Visibility_Scanner_WooCommerce(),
		);

		/**
		 * Filter scan providers. Additional providers (for example AI analysis) can be registered here.
		 *
		 * @param list<Content_Visibility_Scanner_Provider_Interface> $providers Active providers.
		 */
		$providers = apply_filters( 'content_visibility_scan_providers', $providers );

		return array_values(
			array_filter(
				$providers,
				static fn( $provider ): bool => $provider instanceof Content_Visibility_Scanner_Provider_Interface
			)
		);
	}

	/**
	 * Delay between AJAX batches in milliseconds.
	 */
	public static function get_batch_delay_ms(): int {
		$delay = (int) apply_filters(
			'content_visibility_scan_batch_delay_ms',
			self::DEFAULT_BATCH_DELAY_MS
		);

		return max( 0, min( 10000, $delay ) );
	}

	/**
	 * Soft per-batch time budget in seconds.
	 */
	public static function get_batch_time_budget_seconds(): float {
		$budget = (float) apply_filters(
			'content_visibility_scan_batch_time_budget',
			self::BATCH_TIME_BUDGET_SECONDS
		);

		return max( 1.0, min( 30.0, $budget ) );
	}

	/**
	 * Pre-scan estimate for the admin UI.
	 *
	 * @return array{
	 *     total_posts: int,
	 *     total_media: int,
	 *     total_items: int,
	 *     batch_size: int,
	 *     estimated_batches: int,
	 *     scan_media: bool,
	 *     scan_comments: bool,
	 *     is_large_site: bool
	 * }
	 */
	public static function get_scan_estimate(): array {
		$settings    = Content_Visibility_Settings::get();
		$post_types  = self::get_scan_post_types();
		$batch_size  = Content_Visibility_Settings::get_batch_size();
		$scan_media  = Content_Visibility_Settings::scan_media_enabled();
		$total_posts = self::count_total_posts( $post_types );
		$total_media = $scan_media ? self::count_total_media() : 0;
		$total_items = $total_posts + $total_media;

		$post_batches  = $total_posts > 0 ? (int) ceil( $total_posts / $batch_size ) : 0;
		$media_batches = $total_media > 0 ? (int) ceil( $total_media / $batch_size ) : 0;
		$batches       = max( 1, $post_batches + $media_batches );

		return array(
			'total_posts'       => $total_posts,
			'total_media'       => $total_media,
			'total_items'       => $total_items,
			'batch_size'        => $batch_size,
			'estimated_batches' => $batches,
			'scan_media'        => $scan_media,
			'scan_comments'     => Content_Visibility_Settings::scan_comments_enabled(),
			'is_large_site'     => $total_items > self::LARGE_SITE_THRESHOLD,
		);
	}

	/**
	 * Returns current scan job status for admin UI.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_status(): ?array {
		$state = Content_Visibility_Scan_State::get();
		if ( null === $state || Content_Visibility_Scan_State::STATUS_RUNNING !== ( $state['status'] ?? '' ) ) {
			return null;
		}

		return Content_Visibility_Scan_State::get_status_snapshot( $state );
	}

	/**
	 * Cancels a running scan without deleting the last completed report.
	 *
	 * @return array<string, mixed>
	 */
	public static function cancel_scan(): array {
		Content_Visibility_Scan_State::delete();

		return array(
			'complete'  => true,
			'cancelled' => true,
			'message'   => __( 'Scan cancelled. Your last completed report was kept.', 'content-publicity' ),
			'progress'  => array(
				'percent' => 0,
				'label'   => __( 'Scan cancelled.', 'content-publicity' ),
			),
			'status'    => null,
		);
	}

	/**
	 * Starts a new full-site scan job unless one is already running.
	 *
	 * @param bool $force_restart When true, clears saved progress before starting.
	 * @return array<string, mixed>
	 */
	public static function start_scan( bool $force_restart = false ): array {
		if ( Content_Visibility_Scan_State::is_running() && ! $force_restart ) {
			$state = Content_Visibility_Scan_State::get();
			return array(
				'blocked'  => true,
				'complete' => false,
				'status'   => null !== $state ? Content_Visibility_Scan_State::get_status_snapshot( $state ) : array(),
				'progress' => null !== $state ? Content_Visibility_Scan_State::get_progress( $state ) : array(),
				'message'  => __( 'A scan is already in progress. Continue, cancel, or restart the saved scan.', 'content-publicity' ),
			);
		}

		if ( $force_restart ) {
			Content_Visibility_Scan_State::delete();
		}

		$settings    = Content_Visibility_Settings::get();
		$post_types  = self::get_scan_post_types();
		$scan_media  = Content_Visibility_Settings::scan_media_enabled();
		$total_posts = self::count_total_posts( $post_types );
		$total_media = $scan_media ? self::count_total_media() : 0;
		$now         = time();

		$state = array(
			'status'         => Content_Visibility_Scan_State::STATUS_RUNNING,
			'phase'          => Content_Visibility_Scan_State::PHASE_POSTS,
			'started_at'     => $now,
			'updated_at'     => $now,
			'post_offset'    => 0,
			'media_offset'   => 0,
			'total_posts'    => $total_posts,
			'total_media'    => $total_media,
			'post_types'     => $post_types,
			'batch_size'     => Content_Visibility_Settings::get_batch_size(),
			'scan_media'     => $scan_media,
			'scan_comments'  => Content_Visibility_Settings::scan_comments_enabled(),
			'max_comments'   => Content_Visibility_Settings::get_max_comments_inspected(),
			'carry'          => Content_Visibility_Scan_State::default_carry(),
			'duration_ms'    => 0,
		);

		if ( 0 === $total_posts ) {
			$state['phase'] = $scan_media && $total_media > 0
				? Content_Visibility_Scan_State::PHASE_MEDIA
				: Content_Visibility_Scan_State::PHASE_FINALIZE;
		}

		Content_Visibility_Scan_State::save( $state );

		return self::process_next_batch();
	}

	/**
	 * Clears saved progress and starts a fresh full-site scan.
	 *
	 * @return array<string, mixed>
	 */
	public static function restart_scan(): array {
		return self::start_scan( true );
	}

	/**
	 * Resumes a saved running scan from the next batch.
	 *
	 * @return array<string, mixed>
	 */
	public static function continue_scan(): array {
		if ( ! Content_Visibility_Scan_State::is_running() ) {
			return array(
				'complete' => true,
				'blocked'  => true,
				'message'  => __( 'No interrupted scan was found to continue.', 'content-publicity' ),
				'progress' => array(
					'percent' => 100,
					'label'   => __( 'Scan complete.', 'content-publicity' ),
				),
			);
		}

		return self::process_next_batch();
	}

	/**
	 * Processes the next scan batch, finalizing when all content has been analysed.
	 *
	 * @return array<string, mixed>
	 */
	public static function process_next_batch(): array {
		$state = Content_Visibility_Scan_State::get();
		if ( null === $state || Content_Visibility_Scan_State::STATUS_RUNNING !== ( $state['status'] ?? '' ) ) {
			return array(
				'complete' => true,
				'progress' => array(
					'percent' => 100,
					'label'   => __( 'Scan complete.', 'content-publicity' ),
				),
			);
		}

		$batch_started = microtime( true );
		$deadline      = $batch_started + self::get_batch_time_budget_seconds();
		$settings      = Content_Visibility_Settings::get();
		$providers     = self::get_providers();
		$batch_size    = (int) ( $state['batch_size'] ?? Content_Visibility_Settings::get_batch_size() );
		$phase         = (string) ( $state['phase'] ?? Content_Visibility_Scan_State::PHASE_POSTS );
		$carry         = is_array( $state['carry'] ?? null ) ? $state['carry'] : Content_Visibility_Scan_State::default_carry();
		$scan_media    = ! empty( $state['scan_media'] );

		// Merge job-level scan options into settings for providers.
		$settings['scan_comments']          = ! empty( $state['scan_comments'] );
		$settings['max_comments_inspected'] = absint( $state['max_comments'] ?? Content_Visibility_Settings::get_max_comments_inspected() );

		if ( Content_Visibility_Scan_State::PHASE_POSTS === $phase ) {
			$posts     = self::query_posts_batch(
				(array) ( $state['post_types'] ?? self::get_scan_post_types() ),
				(int) ( $state['post_offset'] ?? 0 ),
				$batch_size
			);
			$processed = 0;

			foreach ( $posts as $post ) {
				foreach ( $providers as $provider ) {
					$provider->process_posts_batch( $settings, array( $post ), $carry );
				}
				++$processed;

				if ( microtime( true ) >= $deadline && $processed < count( $posts ) ) {
					break;
				}
			}

			$state['post_offset'] = (int) ( $state['post_offset'] ?? 0 ) + $processed;
			$state['carry']       = $carry;

			if ( 0 === $processed || $state['post_offset'] >= (int) ( $state['total_posts'] ?? 0 ) ) {
				$state['phase'] = $scan_media && (int) ( $state['total_media'] ?? 0 ) > 0
					? Content_Visibility_Scan_State::PHASE_MEDIA
					: Content_Visibility_Scan_State::PHASE_FINALIZE;
			}
		} elseif ( Content_Visibility_Scan_State::PHASE_MEDIA === $phase ) {
			if ( ! $scan_media || (int) ( $state['total_media'] ?? 0 ) <= 0 ) {
				$state['phase'] = Content_Visibility_Scan_State::PHASE_FINALIZE;
			} else {
				$media     = self::query_media_batch(
					(int) ( $state['media_offset'] ?? 0 ),
					$batch_size
				);
				$processed = 0;

				foreach ( $media as $attachment ) {
					foreach ( $providers as $provider ) {
						$provider->process_media_batch( $settings, array( $attachment ), $carry );
					}
					++$processed;

					if ( microtime( true ) >= $deadline && $processed < count( $media ) ) {
						break;
					}
				}

				$state['media_offset'] = (int) ( $state['media_offset'] ?? 0 ) + $processed;
				$state['carry']        = $carry;

				if ( 0 === $processed || $state['media_offset'] >= (int) ( $state['total_media'] ?? 0 ) ) {
					$state['phase'] = Content_Visibility_Scan_State::PHASE_FINALIZE;
				}
			}
		}

		if ( Content_Visibility_Scan_State::PHASE_FINALIZE === ( $state['phase'] ?? '' ) ) {
			$report = self::finalize_scan( $state, $settings, $providers );
			Content_Visibility_Scan_State::delete();

			return array(
				'complete' => true,
				'progress' => array(
					'percent' => 100,
					'label'   => __( 'Scan complete.', 'content-publicity' ),
				),
				'status'   => null,
				'report'   => $report,
			);
		}

		$state['duration_ms'] = (int) ( $state['duration_ms'] ?? 0 ) + (int) round( ( microtime( true ) - $batch_started ) * 1000 );
		Content_Visibility_Scan_State::save( $state );

		$status = Content_Visibility_Scan_State::get_status_snapshot( $state );

		return array(
			'complete' => false,
			'progress' => Content_Visibility_Scan_State::get_progress( $state ),
			'status'   => $status,
		);
	}

	/**
	 * Runs a complete scan synchronously. Useful for WP-CLI or programmatic use.
	 *
	 * @return array<string, mixed>
	 */
	public static function run(): array {
		self::restart_scan();

		$guard = 0;
		do {
			$result = self::process_next_batch();
			++$guard;
		} while ( empty( $result['complete'] ) && $guard < 100000 );

		return is_array( $result['report'] ?? null ) ? $result['report'] : array();
	}

	/**
	 * @param array<string, mixed>                               $state     Scan state.
	 * @param array<string, mixed>                               $settings  Plugin settings.
	 * @param list<Content_Visibility_Scanner_Provider_Interface> $providers Scan providers.
	 * @return array<string, mixed>
	 */
	private static function finalize_scan( array $state, array $settings, array $providers ): array {
		$carry    = is_array( $state['carry'] ?? null ) ? $state['carry'] : Content_Visibility_Scan_State::default_carry();
		$findings = array();

		$settings['scan_comments']          = ! empty( $state['scan_comments'] );
		$settings['max_comments_inspected'] = absint( $state['max_comments'] ?? Content_Visibility_Settings::get_max_comments_inspected() );

		foreach ( $providers as $provider ) {
			$findings = array_merge( $findings, $provider->finalize( $settings, $carry ) );
		}

		foreach ( $findings as $index => $finding ) {
			$ids = array_keys( $carry['affected'][ $finding['flag'] ] ?? array() );
			if ( $ids ) {
				$findings[ $index ]['meta']['affected_ids'] = $ids;
			}
		}

		$findings = self::dedupe_findings( $findings );
		$flags    = self::extract_flags( $findings );

		/**
		 * Filter scan findings before the report is saved.
		 *
		 * @param list<array<string, mixed>> $findings Scan findings.
		 * @param array<string, mixed>       $settings Plugin settings.
		 * @param array<string, mixed>       $carry    Accumulated scan state.
		 */
		$findings = apply_filters( 'content_visibility_findings', $findings, $settings, $carry );
		$flags    = self::extract_flags( $findings );

		$report = array(
			'scanned_at' => time(),
			'version'    => CONTENT_VISIBILITY_VERSION,
			'summary'    => array(
				'posts_scanned'  => (int) ( $state['post_offset'] ?? 0 ),
				'media_scanned'  => (int) ( $state['media_offset'] ?? 0 ),
				'findings_count' => count( $findings ),
				'flags_count'    => count( $flags ),
				'duration_ms'    => (int) ( $state['duration_ms'] ?? 0 ),
				'full_site'      => true,
			),
			'flags'    => $flags,
			'findings' => $findings,
		);

		/**
		 * Filter the completed scan report before it is saved.
		 *
		 * @param array<string, mixed> $report Scan report payload.
		 */
		$report = apply_filters( 'content_visibility_scan_report', $report );

		Content_Visibility_Scan_Results::save( $report );

		/**
		 * Fires after a content visibility scan completes.
		 *
		 * @param array<string, mixed> $report Scan report payload.
		 */
		do_action( 'content_visibility_scan_completed', $report );

		return $report;
	}

	/**
	 * @return list<string>
	 */
	public static function get_scan_post_types(): array {
		$post_types = Content_Visibility_Settings::get_post_types();

		if ( post_type_exists( 'product' ) && ! in_array( 'product', $post_types, true ) ) {
			$post_types[] = 'product';
		}

		return array_values( array_unique( $post_types ) );
	}

	/**
	 * @param list<string> $post_types Post types to count.
	 */
	public static function count_total_posts( array $post_types ): int {
		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return (int) $query->found_posts;
	}

	public static function count_total_media(): int {
		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => 'image',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * @param list<string> $post_types Post types to query.
	 * @return list<\WP_Post>
	 */
	private static function query_posts_batch( array $post_types, int $offset, int $batch_size ): array {
		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $batch_size,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return array_values( $query->posts );
	}

	/**
	 * @return list<\WP_Post>
	 */
	private static function query_media_batch( int $offset, int $batch_size ): array {
		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => 'image',
				'posts_per_page'         => $batch_size,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return array_values( $query->posts );
	}

	/**
	 * @param list<array<string, mixed>> $findings Raw findings.
	 * @return list<array<string, mixed>>
	 */
	private static function dedupe_findings( array $findings ): array {
		$seen   = array();
		$unique = array();

		foreach ( $findings as $finding ) {
			$id = isset( $finding['id'] ) ? (string) $finding['id'] : '';
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$unique[]    = $finding;
		}

		return $unique;
	}

	/**
	 * @param list<array<string, mixed>> $findings Scan findings.
	 * @return list<string>
	 */
	private static function extract_flags( array $findings ): array {
		$flags = array();

		foreach ( $findings as $finding ) {
			if ( empty( $finding['flag'] ) || ! is_string( $finding['flag'] ) ) {
				continue;
			}

			$flags[] = $finding['flag'];
		}

		return Content_Visibility_Scan_Signals::sanitize_flags( $flags );
	}
}
