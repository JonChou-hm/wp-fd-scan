<?php
/**
 * Bounded generation-level warnings for structured media adapters.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep incomplete structured sources visible without storing source contents. */
final class Adapter_Coverage {
	/**
	 * Merge one database batch's counters. Incremental gaps stay until a full scan.
	 *
	 * @param int   $generation Target generation.
	 * @param array $reports Per-adapter counters.
	 */
	public static function merge( int $generation, array $reports ): void {
		if ( ! $generation || ! $reports ) {
			return;
		}
		$option = 'safe_media_cleaner_adapter_coverage_' . $generation;
		$state  = get_option( $option, array() );
		foreach ( array( 'elementor', 'acf', 'database' ) as $adapter ) {
			if ( empty( $reports[ $adapter ] ) ) {
				continue;
			}
			// Monotonic atomic flag prevents concurrent counter writes from losing a gap.
			if ( ! empty( $reports[ $adapter ]['issues'] ) ) {
				add_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_' . $adapter, true, '', false );
			}
			$state[ $adapter ]['sources'] = min( 1000000, (int) ( $state[ $adapter ]['sources'] ?? 0 ) + (int) $reports[ $adapter ]['sources'] );
			if ( 'database' === $adapter ) {
				$examples = (array) ( $state[ $adapter ]['examples'] ?? array() );
				foreach ( $reports[ $adapter ]['examples'] ?? array() as $sample ) {
					$sample = array(
						'phase' => sanitize_key( $sample['phase'] ?? '' ),
						'id'    => max( 0, (int) ( $sample['id'] ?? 0 ) ),
						'key'   => substr( sanitize_text_field( $sample['key'] ?? '' ), 0, 191 ),
					);
					if ( count( $examples ) < 20 && ! in_array( $sample, $examples, true ) ) {
						$examples[] = $sample; }
				}
				$state[ $adapter ]['examples'] = $examples;
			}
			foreach ( $reports[ $adapter ]['issues'] as $reason => $count ) {
				// Reasons are adapter constants, never source text. Retain at most 16 keys.
				$reason = sanitize_key( $reason );
				if ( ! isset( $state[ $adapter ]['issues'][ $reason ] ) && count( $state[ $adapter ]['issues'] ?? array() ) >= 16 ) {
					$reason = 'other_limits';
				}
				$state[ $adapter ]['issues'][ $reason ] = min( 1000000, (int) ( $state[ $adapter ]['issues'][ $reason ] ?? 0 ) + (int) $count );
			}
		}
		update_option( $option, $state, false );
	}

	/**
	 * Describe structured adapter coverage for the readable generation.
	 *
	 * @param int $generation Target generation.
	 * @return array Coverage entries.
	 */
	public static function entries( int $generation ): array {
		$state  = get_option( 'safe_media_cleaner_adapter_coverage_' . $generation, array() );
		$labels = array(
			'elementor' => __( 'Elementor structured media', 'rapid-media-reclaim' ),
			'acf'       => __( 'ACF typed fields', 'rapid-media-reclaim' ),
			'database'  => __( 'Database source limits', 'rapid-media-reclaim' ),
		);
		$out    = array();
		foreach ( $labels as $adapter => $label ) {
			if ( empty( $state[ $adapter ] ) && ! get_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_' . $adapter, false ) ) {
				continue;
			}
			$issues = array_sum( $state[ $adapter ]['issues'] ?? array() );
			$out[]  = array(
				'id'     => $adapter . '_adapter',
				'label'  => $label,
				'count'  => (int) ( $state[ $adapter ]['sources'] ?? 0 ),
				'detail' => array(
					'partial' => $issues > 0 || (bool) get_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_' . $adapter, false ),
					'issues'  => $issues,
				),
			);
			if ( 'database' === $adapter ) {
				$examples = (array) ( $state[ $adapter ]['examples'] ?? array() );
				$first    = get_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_database', array() );
				if ( ! $examples && is_array( $first ) && isset( $first['phase'] ) ) {
					$examples = array( $first ); }
				$out[ count( $out ) - 1 ]['detail']['examples'] = $examples; }
		}
		return $out;
	}

	/**
	 * Whether unread structured sources prevent a high-confidence unused verdict.
	 *
	 * @param int $generation Target generation.
	 * @return bool Incomplete structured coverage.
	 */
	public static function incomplete( int $generation ): bool {
		foreach ( self::entries( $generation ) as $entry ) {
			if ( $entry['detail']['partial'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Replace stale adapter entries with current conservative incremental warnings.
	 *
	 * @param array $coverage Existing source coverage.
	 * @param int   $generation Target generation.
	 * @return array Combined coverage.
	 */
	public static function append( array $coverage, int $generation ): array {
		$coverage = array_filter(
			$coverage,
			static function ( $entry ) {
				return ! in_array( $entry['id'] ?? '', array( 'elementor_adapter', 'acf_adapter', 'database_adapter' ), true );
			}
		);
		return array_merge( array_values( $coverage ), self::entries( $generation ) );
	}
}
