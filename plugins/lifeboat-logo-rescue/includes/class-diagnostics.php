<?php
/**
 * Read-only rescue diagnostics for legacy logo records.
 *
 * @package Logo_Rescue
 */

defined( 'ABSPATH' ) || exit;

class Logo_Rescue_Diagnostics {
	/**
	 * Inspect a bounded set of published legacy records.
	 *
	 * @return array<string,mixed>
	 */
	public function analyze() {
		$query = new WP_Query(
			array(
				'post_type'              => Logo_Rescue_Legacy_Repository::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => Logo_Rescue_Legacy_Repository::MAX_LIMIT,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
			)
		);

		$records = array();
		foreach ( $query->posts as $post ) {
			$raw_url   = get_post_meta( $post->ID, Logo_Rescue_Legacy_Repository::LINK_META, true );
			$records[] = array(
				'id'                 => (int) $post->ID,
				'title'              => get_the_title( $post ),
				'has_image'          => (bool) get_post_thumbnail_id( $post ),
				'has_destination'    => metadata_exists( 'post', $post->ID, Logo_Rescue_Legacy_Repository::LINK_META ) && '' !== trim( (string) $raw_url ),
				'usable_destination' => Logo_Rescue_Legacy_Repository::safe_destination_url( $raw_url ),
			);
		}

		return self::summarize_records( $records );
	}

	/**
	 * Summarize normalized diagnostic records independently of the query.
	 *
	 * @param array<int,array<string,mixed>> $records Records.
	 * @return array<string,mixed>
	 */
	public static function summarize_records( array $records ) {
		$summary = array(
			'total'              => count( $records ),
			'ready'              => count( $records ),
			'with_images'        => 0,
			'missing_images'     => 0,
			'usable_links'       => 0,
			'missing_links'      => 0,
			'rejected_links'     => 0,
			'issues'             => array(),
		);

		foreach ( $records as $record ) {
			if ( $record['has_image'] ) {
				++$summary['with_images'];
			} else {
				++$summary['missing_images'];
				$summary['issues'][] = self::issue( $record, 'missing-image' );
			}

			if ( ! $record['has_destination'] ) {
				++$summary['missing_links'];
				$summary['issues'][] = self::issue( $record, 'missing-link' );
			} elseif ( empty( $record['usable_destination'] ) ) {
				++$summary['rejected_links'];
				$summary['issues'][] = self::issue( $record, 'rejected-link' );
			} else {
				++$summary['usable_links'];
			}
		}

		return $summary;
	}

	/** @param array<string,mixed> $record Record. @param string $type Issue type. @return array<string,mixed> */
	private static function issue( array $record, $type ) {
		return array(
			'id'    => (int) $record['id'],
			'title' => (string) $record['title'],
			'type'  => $type,
		);
	}

	/**
	 * Resolve one of the four dashboard states.
	 *
	 * @param array<string,mixed> $report Detection report.
	 * @param array<string,mixed> $diagnostics Diagnostic summary.
	 * @return string
	 */
	public static function state( array $report, array $diagnostics ) {
		if ( ! empty( $report['conflict'] ) ) {
			return 'conflict';
		}
		if ( empty( $report['logo_count'] ) ) {
			return 'no-data';
		}
		if ( ! empty( $diagnostics['issues'] ) ) {
			return 'attention';
		}
		return 'available';
	}
}
