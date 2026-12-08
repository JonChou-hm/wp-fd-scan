<?php
/**
 * Resumable, generation-scoped scan engine.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Engine service. */
final class Engine {
	/**
	 * Scan generation.
	 *
	 * @var int
	 */
	private $generation;
	/**
	 * Request-local scanner instances.
	 *
	 * @var Source_Scanner[]
	 */
	private $scanners = array();
	/**
	 * Configure the generation and source scope.
	 *
	 * @param int $generation Generation.
	 */
	public function __construct( int $generation ) {
		$this->generation = $generation;
	}
	/**
	 * Return the ordered scan phases.
	 *
	 * @return array Result.
	 */
	public function phases(): array {
		$phases = array( 'files', 'posts', 'terms', 'users', 'options', 'theme_files' );
		if ( ! empty( \SafeMediaCleaner\Settings::get()['frontend_crawl'] ) || get_option( 'safe_media_cleaner_crawl_' . $this->generation, false ) ) {
			$phases[] = 'frontend'; }
		return $phases;
	}
	/**
	 * Reuse one scanner per phase within this request.
	 *
	 * @param string $phase Phase.
	 * @return Source_Scanner Result.
	 */
	private function scanner( string $phase ): Source_Scanner {
		if ( ! isset( $this->scanners[ $phase ] ) ) {
			$this->scanners[ $phase ] = 'frontend' === $phase ? new Frontend_Scanner( $this->generation ) : ( 'theme_files' === $phase ? new Theme_Scanner( $this->generation ) : new Database_Scanner( $phase, $this->generation ) );
		}
		return $this->scanners[ $phase ];
	}
	/**
	 * Describe a phase for progress reporting.
	 *
	 * @param string $phase Phase.
	 * @return array Result.
	 */
	public function phase_info( string $phase ): array {
		global $wpdb;
		if ( 'files' === $phase ) {
			return array(
				'label' => __( 'Attachment files and image sizes', 'rapid-media-reclaim' ),
				'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			);
		}
		$s = $this->scanner( $phase );
		return array(
			'label' => $s->label(),
			'total' => $s->total(),
		);
	}
	/**
	 * Process bounded batches until the deadline.
	 *
	 * @param string $phase Phase.
	 * @param mixed  $cursor Cursor.
	 * @param float  $deadline Deadline.
	 * @return array Result.
	 * @throws \InvalidArgumentException When the scan phase is unknown.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public function run( string $phase, $cursor, float $deadline ): array {
		global $wpdb;
		if ( ! in_array( $phase, $this->phases(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown scan phase.' );
		}
		$option   = 'safe_media_cleaner_scan_coverage_' . $this->generation;
		$coverage = get_option( $option, array() );
		if ( 'files' === $phase && null === $cursor ) {
			$coverage = array();
			delete_option( 'safe_media_cleaner_adapter_coverage_' . $this->generation );
			delete_option( 'safe_media_cleaner_adapter_gap_' . $this->generation . '_elementor' );
			delete_option( 'safe_media_cleaner_adapter_gap_' . $this->generation . '_acf' );
		}
		$done = 0;
		$next = $cursor;
		$ran  = false;
		while ( microtime( true ) < $deadline ) {
			$ran = true;
			if ( 'files' === $phase ) {
				$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND ID>%d ORDER BY ID LIMIT 100", (int) $next ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Could not read attachment inventory.' );
				}
				File_Map::refresh( $ids, array( $this->generation ) );
				$count = count( $ids );
				$next  = $count < 100 ? null : end( $ids );
			} else {
				$refs    = new Ref_Collector( $this->generation );
				$scanner = $this->scanner( $phase );
				$next    = $scanner->scan( $next, 'theme_files' === $phase ? 5 : 25, $refs );
				$count   = $scanner->processed;
				$refs->flush();
			}
			$done += $count;
			if ( null === $next || 'frontend' === $phase ) {
				break;
			}
		}
		$coverage[ $phase ] = (int) ( $coverage[ $phase ] ?? 0 ) + $done;
		update_option( $option, $coverage, false );
		return array(
			'cursor' => ! $ran ? ( $cursor ?? 0 ) : $next,
			'done'   => $done,
		);
	}
	/**
	 * Read durable per-generation coverage without consuming it.
	 *
	 * @return array Result.
	 */
	public function coverage(): array {
		$counts = get_option( 'safe_media_cleaner_scan_coverage_' . $this->generation, array() );
		$out    = array();
		foreach ( $this->phases() as $phase ) {
			$info  = $this->phase_info( $phase );
			$out[] = array(
				'id'     => $phase,
				'label'  => $info['label'],
				'count'  => 'frontend' === $phase ? $this->scanner( $phase )->coverage()['success'] : (int) ( $counts[ $phase ] ?? 0 ),
				'detail' => 'frontend' === $phase ? $this->scanner( $phase )->coverage() : null,
			);
		}
		return Adapter_Coverage::append( $out, $this->generation );
	}
}
