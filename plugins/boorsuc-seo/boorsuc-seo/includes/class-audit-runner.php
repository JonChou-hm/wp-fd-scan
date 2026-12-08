<?php
/**
 * Run site-wide content audits.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Audit_Runner {
	public const JOB_OPTION_KEY = 'boorsuc_seo_audit_job';

	public const PARTIAL_OPTION_KEY = 'boorsuc_seo_audit_partial_items';

	public const ROW_OPTION_PREFIX = 'boorsuc_seo_audit_row_';

	public const DEFAULT_BATCH_SIZE = 25;

	public const DEFAULT_TIME_BUDGET_SECONDS = 12;

	/**
	 * Smaller batches on hosts with low PHP memory (typical shared hosting = 128M).
	 *
	 * @return array{batch_size: int, time_budget_seconds: int}
	 */
	public static function get_batch_limits(): array {
		$bytes = function_exists( 'wp_convert_hr_to_bytes' ) ? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) : 0;

		if ( $bytes > 0 && $bytes <= 134217728 ) {
			return array(
				'batch_size'          => 1,
				'time_budget_seconds' => 15,
			);
		}

		if ( $bytes > 0 && $bytes <= 268435456 ) {
			return array(
				'batch_size'          => 5,
				'time_budget_seconds' => 12,
			);
		}

		return array(
			'batch_size'          => self::DEFAULT_BATCH_SIZE,
			'time_budget_seconds' => self::DEFAULT_TIME_BUDGET_SECONDS,
		);
	}

	/**
	 * @return array{items: array<int, array<string, mixed>>, scanned: int}
	 */
	public static function run(): array {
		$settings = Settings::get();
		$types    = $settings['post_types'] ?? array( 'post', 'page' );

		$posts = get_posts(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'orderby'                => 'modified',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$items = array();

		Content_Extractor::enable_audit_mode();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			try {
				$items[] = self::build_item( $post, $settings );
			} catch ( \Throwable $e ) {
				$items[] = self::build_item_error_placeholder( $post, $e );
			} finally {
				Content_Extractor::clear_post_cache( (int) $post->ID );
			}
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return ( $b['issue_count'] ?? 0 ) <=> ( $a['issue_count'] ?? 0 );
			}
		);

		Audit_Store::save( $items );

		Content_Extractor::disable_audit_mode();

		return array(
			'items'   => $items,
			'scanned' => count( $items ),
		);
	}

	/**
	 * Start or restart a batched audit job.
	 *
	 * @param string $source Job origin: manual or scheduled.
	 * @return array<string, mixed>
	 */
	public static function start_job( string $source = 'manual' ): array {
		$settings = Settings::get();
		$types    = $settings['post_types'] ?? array( 'post', 'page' );

		$post_ids = get_posts(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'orderby'                => 'modified',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$post_ids = array_values(
			array_filter(
				array_map( 'intval', is_array( $post_ids ) ? $post_ids : array() ),
				static fn( int $id ): bool => $id > 0
			)
		);

		self::clear_row_options_for_ids( $post_ids );
		delete_option( self::PARTIAL_OPTION_KEY );

		// Drop legacy job blobs that duplicated all rows in one option.
		$stale_job = get_option( self::JOB_OPTION_KEY, null );
		if ( is_array( $stale_job ) && ! empty( $stale_job['items'] ) ) {
			unset( $stale_job['items'] );
			update_option( self::JOB_OPTION_KEY, $stale_job, false );
		}

		$source = in_array( $source, array( 'manual', 'scheduled' ), true ) ? $source : 'manual';

		$job = array(
			'job_id'      => wp_generate_uuid4(),
			'status'      => 'running',
			'source'      => $source,
			'started_at'  => time(),
			'updated_at'  => time(),
			'post_ids'    => $post_ids,
			'total'       => count( $post_ids ),
			'offset'      => 0,
			'processed'   => 0,
			'settings'    => $settings,
			'last_error'  => '',
			'completed_at'=> 0,
		);

		update_option( self::JOB_OPTION_KEY, $job, false );

		return $job;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get_job(): ?array {
		$job = get_option( self::JOB_OPTION_KEY, null );

		return is_array( $job ) ? $job : null;
	}

	/**
	 * @param string $job_id
	 * @param int    $batch_size
	 * @param int    $time_budget_seconds
	 * @return array<string, mixed>
	 */
	public static function run_job_batch( string $job_id, ?int $batch_size = null, ?int $time_budget_seconds = null ): array {
		$limits = self::get_batch_limits();
		if ( null === $batch_size ) {
			$batch_size = (int) $limits['batch_size'];
		}
		if ( null === $time_budget_seconds ) {
			$time_budget_seconds = (int) $limits['time_budget_seconds'];
		}

		$job = self::get_job();
		if ( ! is_array( $job ) ) {
			return array( 'ok' => false, 'error' => __( 'No active audit job found.', 'boorsuc-seo' ) );
		}

		if ( $job_id !== (string) ( $job['job_id'] ?? '' ) ) {
			return array( 'ok' => false, 'error' => __( 'Audit job mismatch. Please start again.', 'boorsuc-seo' ) );
		}

		if ( 'running' !== (string) ( $job['status'] ?? '' ) ) {
			return array( 'ok' => true, 'job' => $job );
		}

		$settings = is_array( $job['settings'] ?? null ) ? $job['settings'] : Settings::get();
		$post_ids = is_array( $job['post_ids'] ?? null ) ? $job['post_ids'] : array();
		$total    = (int) ( $job['total'] ?? count( $post_ids ) );
		$offset   = (int) ( $job['offset'] ?? 0 );

		$batch_size          = max( 1, $batch_size );
		$time_budget_seconds = max( 3, $time_budget_seconds );
		$start_time          = microtime( true );
		$processed_this_batch = 0;

		while ( $offset < $total && $processed_this_batch < $batch_size ) {
			if ( ( microtime( true ) - $start_time ) >= $time_budget_seconds ) {
				break;
			}

			$post_id = (int) ( $post_ids[ $offset ] ?? 0 );
			++$offset;
			++$processed_this_batch;

			if ( $post_id <= 0 ) {
				continue;
			}

			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
				continue;
			}

			try {
				$item = self::build_item( $post, $settings );
			} catch ( \Throwable $e ) {
				$item = self::build_item_error_placeholder( $post, $e );
			} finally {
				Content_Extractor::clear_post_cache( (int) $post->ID );
			}

			self::save_row_item( $item );
			unset( $item, $post );

			if ( function_exists( 'gc_collect_cycles' ) ) {
				gc_collect_cycles();
			}
		}

		$job['offset']     = $offset;
		$job['processed']  = $offset;
		$job['updated_at'] = time();
		$job['total']      = $total;

		if ( $offset >= $total ) {
			$items = self::collect_row_items( $post_ids );
			usort(
				$items,
				static function ( array $a, array $b ): int {
					return ( (int) ( $b['issue_count'] ?? 0 ) ) <=> ( (int) ( $a['issue_count'] ?? 0 ) );
				}
			);

			Audit_Store::save( $items );

			self::clear_row_options_for_ids( $post_ids );
			delete_option( self::PARTIAL_OPTION_KEY );

			$job['status']       = 'completed';
			$job['completed_at'] = time();

			unset( $items );
		}

		update_option( self::JOB_OPTION_KEY, $job, false );

		return array( 'ok' => true, 'job' => $job );
	}

	/**
	 * Run audit for a single post and update stored results.
	 *
	 * @param int $post_id
	 * @return array<string, mixed>|null
	 */
	public static function run_for_post( int $post_id ): ?array {
		if ( $post_id <= 0 ) {
			return null;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		if ( 'publish' !== $post->post_status ) {
			return null;
		}

		$settings = Settings::get();
		Content_Extractor::enable_audit_mode();
		try {
			$item = self::build_item( $post, $settings );
		} catch ( \Throwable $e ) {
			$item = self::build_item_error_placeholder( $post, $e );
		} finally {
			Content_Extractor::clear_post_cache( $post_id );
			Content_Extractor::disable_audit_mode();
		}

		Audit_Store::upsert_item( $item );

		return $item;
	}

	/**
	 * @param \WP_Post             $post
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function build_item( \WP_Post $post, array $settings ): array {
		$issues = Audit_Rules::analyze_post( $post, $settings );
		$issues = Audit_Rules::filter_issues_for_post_type( $issues, $post->post_type );

		return self::format_item( $post, $issues );
	}

	/**
	 * Stable edit URL for audit rows (batch AJAX often lacks admin screen context for get_edit_post_link()).
	 */
	public static function edit_link_for_post( int $post_id, string $post_type = '' ): string {
		if ( $post_id <= 0 ) {
			return '';
		}

		$link = get_edit_post_link( $post_id, 'raw' );
		if ( is_string( $link ) && '' !== $link ) {
			return $link;
		}

		if ( '' === $post_type ) {
			$post = get_post( $post_id );
			$post_type = $post instanceof \WP_Post ? (string) $post->post_type : '';
		}

		if ( '' !== $post_type && post_type_exists( $post_type ) ) {
			$type_obj = get_post_type_object( $post_type );
			if ( $type_obj && ! empty( $type_obj->_edit_link ) ) {
				$path = str_replace( '%d', (string) $post_id, (string) $type_obj->_edit_link );
				if ( false === strpos( $path, 'action=' ) ) {
					$path .= ( str_contains( $path, '?' ) ? '&' : '?' ) . 'action=edit';
				}

				return admin_url( $path );
			}
		}

		return admin_url( 'post.php?post=' . $post_id . '&action=edit' );
	}

	/**
	 * @param \WP_Post             $post
	 * @param array<int, mixed>    $issues
	 * @return array<string, mixed>
	 */
	private static function format_item( \WP_Post $post, array $issues ): array {
		return array(
			'post_id'     => $post->ID,
			'title'       => get_the_title( $post ),
			'post_type'   => $post->post_type,
			'edit_link'   => self::edit_link_for_post( (int) $post->ID, (string) $post->post_type ),
			'view_link'   => get_permalink( $post ),
			'modified'    => $post->post_modified,
			'published'   => $post->post_date,
			'issues'      => $issues,
			'issue_count' => count( $issues ),
		);
	}

	/**
	 * @param \WP_Post    $post
	 * @param \Throwable  $e
	 * @return array<string, mixed>
	 */
	/**
	 * @param array<string, mixed> $item
	 */
	private static function save_row_item( array $item ): void {
		$post_id = (int) ( $item['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return;
		}

		update_option( self::ROW_OPTION_PREFIX . $post_id, $item, false );
	}

	/**
	 * @param array<int, int> $post_ids
	 * @return array<int, array<string, mixed>>
	 */
	private static function collect_row_items( array $post_ids ): array {
		$items = array();

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( $post_id <= 0 ) {
				continue;
			}

			$item = get_option( self::ROW_OPTION_PREFIX . $post_id, null );
			if ( is_array( $item ) ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * @param array<int, int> $post_ids
	 */
	private static function clear_row_options_for_ids( array $post_ids ): void {
		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( $post_id > 0 ) {
				delete_option( self::ROW_OPTION_PREFIX . $post_id );
			}
		}
	}

	private static function build_item_error_placeholder( \WP_Post $post, \Throwable $e ): array {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'Boorsuc SEO audit skipped post ' . $post->ID . ': ' . $e->getMessage() );
		}

		return self::format_item(
			$post,
			array(
				array(
					'code'     => 'audit_scan_error',
					'severity' => 'warning',
					'message'  => __( 'This page could not be fully scanned. Check PHP error logs or page builder compatibility.', 'boorsuc-seo' ),
				),
			)
		);
	}
}
