<?php
/**
 * Persists incremental full-site scan progress between requests.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scan job state for batched full-site processing.
 */
final class Content_Visibility_Scan_State {

	public const OPTION_KEY = 'content_visibility_scan_state';

	public const STALE_SECONDS = 1800;

	public const STATUS_IDLE     = 'idle';
	public const STATUS_RUNNING  = 'running';
	public const STATUS_COMPLETE = 'complete';

	public const PHASE_POSTS    = 'posts';
	public const PHASE_MEDIA    = 'media';
	public const PHASE_FINALIZE = 'finalize';

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get(): ?array {
		$stored = get_option( self::OPTION_KEY, null );
		return is_array( $stored ) ? $stored : null;
	}

	/**
	 * @param array<string, mixed> $state Scan state payload.
	 */
	public static function save( array $state ): void {
		$state['updated_at'] = time();
		update_option( self::OPTION_KEY, $state, false );
	}

	public static function delete(): void {
		delete_option( self::OPTION_KEY );
	}

	public static function is_running(): bool {
		$state = self::get();
		return null !== $state && self::STATUS_RUNNING === ( $state['status'] ?? '' );
	}

	/**
	 * @param array<string, mixed>|null $state Optional state payload.
	 */
	public static function is_stale( ?array $state = null ): bool {
		$state = $state ?? self::get();
		if ( null === $state || self::STATUS_RUNNING !== ( $state['status'] ?? '' ) ) {
			return false;
		}

		$updated_at = (int) ( $state['updated_at'] ?? $state['started_at'] ?? 0 );
		if ( $updated_at <= 0 ) {
			return true;
		}

		return ( time() - $updated_at ) >= self::STALE_SECONDS;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function default_carry(): array {
		return array(
			'content'     => array(
				'has_faq'                  => false,
				'found_support'            => false,
				'weak_support_finding'     => null,
				'thin_pages_with_comments' => 0,
				'products_with_questions'  => 0,
			),
			'performance' => array(
				'heavy_pages'           => 0,
				'media_heavy_pages'     => 0,
				'large_files'           => 0,
				'inline_script_pages'   => 0,
				'missing_excerpt_pages' => 0,
				'active_plugins'        => 0,
			),
			'store'       => array(
				'product_faq_count' => 0,
				'thin_products'     => 0,
			),
		);
	}

	/**
	 * @param array<string, mixed> $state Scan state payload.
	 * @return array<string, mixed>
	 */
	public static function get_status_snapshot( array $state ): array {
		$progress   = self::get_progress( $state );
		$updated_at = (int) ( $state['updated_at'] ?? $state['started_at'] ?? 0 );
		$phase      = (string) ( $state['phase'] ?? self::PHASE_POSTS );
		$is_stale   = self::is_stale( $state );

		return array_merge(
			$progress,
			array(
				'status'               => (string) ( $state['status'] ?? self::STATUS_IDLE ),
				'phase'                => $phase,
				'phase_label'          => self::get_phase_label( $phase ),
				'post_offset'          => (int) ( $state['post_offset'] ?? 0 ),
				'total_posts'          => (int) ( $state['total_posts'] ?? 0 ),
				'media_offset'         => (int) ( $state['media_offset'] ?? 0 ),
				'total_media'          => (int) ( $state['total_media'] ?? 0 ),
				'updated_at'           => $updated_at,
				'updated_at_formatted' => $updated_at > 0
					? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $updated_at )
					: '',
				'is_stale'             => $is_stale,
				'stale_message'        => $is_stale
					? __( 'A previous scan was interrupted. Continue, cancel, or restart?', 'content-publicity' )
					: '',
			)
		);
	}

	/**
	 * @param string $phase Scan phase identifier.
	 */
	public static function get_phase_label( string $phase ): string {
		$labels = array(
			self::PHASE_POSTS    => __( 'Content', 'content-publicity' ),
			self::PHASE_MEDIA    => __( 'Media', 'content-publicity' ),
			self::PHASE_FINALIZE => __( 'Finalizing', 'content-publicity' ),
		);

		return $labels[ $phase ] ?? $phase;
	}

	/**
	 * @param array<string, mixed> $state Scan state payload.
	 * @return array{percent: int, label: string, processed: int, total: int}
	 */
	public static function get_progress( array $state ): array {
		$phase        = (string) ( $state['phase'] ?? self::PHASE_POSTS );
		$total_posts  = (int) ( $state['total_posts'] ?? 0 );
		$total_media  = (int) ( $state['total_media'] ?? 0 );
		$post_offset  = (int) ( $state['post_offset'] ?? 0 );
		$media_offset = (int) ( $state['media_offset'] ?? 0 );
		$total_items  = max( 1, $total_posts + $total_media + 1 );

		if ( self::PHASE_POSTS === $phase ) {
			return array(
				'percent'   => (int) floor( ( $post_offset / $total_items ) * 100 ),
				'label'     => sprintf(
					/* translators: 1: processed posts, 2: total posts */
					__( 'Scanning content %1$d of %2$d', 'content-publicity' ),
					min( $post_offset, $total_posts ),
					$total_posts
				),
				'processed' => $post_offset,
				'total'     => $total_items,
			);
		}

		if ( self::PHASE_MEDIA === $phase ) {
			$processed = $total_posts + $media_offset;
			return array(
				'percent'   => (int) floor( ( $processed / $total_items ) * 100 ),
				'label'     => sprintf(
					/* translators: 1: processed media, 2: total media */
					__( 'Scanning media %1$d of %2$d', 'content-publicity' ),
					min( $media_offset, $total_media ),
					$total_media
				),
				'processed' => $processed,
				'total'     => $total_items,
			);
		}

		return array(
			'percent'   => 99,
			'label'     => __( 'Finalizing scan results…', 'content-publicity' ),
			'processed' => $total_items - 1,
			'total'     => $total_items,
		);
	}
}
