<?php
/**
 * Owner-bound, nonce-protected read-only uploads inventory downloads.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Bounded pages, spreadsheet-safe cells and explicit continuation metadata. */
final class Discovery_Csv {
	/** Register the private download endpoint. */
	public static function init(): void {
		add_action( 'admin_post_safe_media_cleaner_discovery_csv', array( __CLASS__, 'download' ) );
	}

	/**
	 * Build a signed link. Actual ownership is checked again before streaming.
	 *
	 * @param string $token Job token.
	 * @param array  $filters Normalized filters.
	 * @param int    $after Continuation row ID.
	 * @return string Download URL.
	 */
	public static function url( string $token, array $filters = array(), int $after = 0 ): string {
		if ( ! current_user_can( Plugin::capability() ) || ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
			return ''; }
		return html_entity_decode(
			wp_nonce_url(
				add_query_arg(
					array_merge(
						Upload_Review::filters( $filters ),
						array(
							'action' => 'safe_media_cleaner_discovery_csv',
							'token'  => $token,
							'after'  => max( 0, $after ),
						)
					),
					admin_url( 'admin-post.php' )
				),
				'safe_media_cleaner_discovery_csv_' . $token
			),
			ENT_QUOTES,
			'UTF-8'
		);
	}

	/**
	 * Write CSV without loading more than a single hundred-row page at a time.
	 *
	 * @param resource $stream Caller-owned output.
	 * @param string   $token Owned job token.
	 * @param array    $filters Public filters.
	 * @param int      $after Saved row cursor.
	 * @param int      $budget Maximum rows examined, capped at ten thousand.
	 * @return array Coverage, continuation and limits.
	 * @throws \RuntimeException Invalid or unreadable owner job.
	 */
	public static function write( $stream, string $token, array $filters = array(), int $after = 0, int $budget = 10000 ): array {
		$filter = Upload_Review::filters( $filters );
		$page   = Discovery_Jobs::results( $token, $after, $filter );
		if ( 'uploads' !== $page['job']['kind'] ) {
			throw new \RuntimeException( 'inventory_upload_job_required' ); }
		$emit = static function ( array $cells ) use ( $stream ) {
			if ( false === fputcsv( $stream, array_map( array( Csv_Export::class, 'cell' ), $cells ), ',', '"', '' ) ) {
				throw new \RuntimeException( 'inventory_csv_write_failed' ); }
		};
		$emit( array( 'record_type', 'result_id', 'uploads_relative_path', 'bytes', 'modified_unix', 'category', 'indexed_owners', 'index_generation', 'note' ) );
		$emit( array( 'metadata', '', '', '', '', '', '', $page['job']['generation'] ?? 0, __( 'Review only; no deletion authorization. Best-effort walk of changing uploads. Ownership is an index snapshot, not live proof. Unindexed files may still be used. Excluded/skipped trees are not covered. At most 10000 examined rows and 30 seconds per export; continuation is in the completion row.', 'rapid-media-reclaim' ) ) );
		$budget   = max( 100, min( 10000, $budget ) );
		$seen     = 0;
		$exported = 0;
		$deadline = microtime( true ) + 30;
		do {
			foreach ( $page['rows'] as $saved ) {
				$row = $saved['item'];
				$emit( array( 'file', $saved['result_id'], $row['path'], $row['bytes'], $row['modified'] ?? '', $row['status'], implode( '|', $row['owners'] ?? array() ), $row['generation'] ?? 0, ! $page['snapshot_current'] ? __( 'Index changed or unavailable; ownership snapshot is stale.', 'rapid-media-reclaim' ) : ( ! empty( $row['unregistered_size'] ) ? __( 'Unregistered size remains owned; not a deletion candidate.', 'rapid-media-reclaim' ) : __( 'Requires independent usage and ownership review.', 'rapid-media-reclaim' ) ) ) );
				++$exported;
			}
			$seen += $page['examined'];
			$after = $page['next'];
			$more  = $page['has_more'];
			if ( ! $more || $seen >= $budget || microtime( true ) >= $deadline ) {
				break; }
			$page = Discovery_Jobs::results( $token, $after, $filter );
		} while ( true );
		$coverage = array(
			'exported'         => $exported,
			'examined'         => $seen,
			'capped'           => $more,
			'next'             => $after,
			'job_status'       => $page['job']['status'],
			'snapshot_current' => $page['snapshot_current'],
			'skipped'          => $page['job']['skipped'],
			'filters'          => $filter,
		);
		$emit( array( 'completion', $after, '', '', '', '', '', '', wp_json_encode( $coverage ) ) );
		if ( $more ) {
			$emit( array( 'continuation', $after, '', '', '', '', '', '', self::url( $token, $filter, $after ) ) ); }
		return $coverage;
	}

	/**
	 * Authenticate, validate filters and ownership before sending download headers.
	 *
	 * @throws \RuntimeException Output fails after headers; caught in the streamer.
	 */
	public static function download(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You cannot download this uploads audit.', 'rapid-media-reclaim' ), '', array( 'response' => 403 ) ); }
		$token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Used to choose the nonce action; checked immediately below.
		check_admin_referer( 'safe_media_cleaner_discovery_csv_' . $token );
		try {
			// phpcs:ignore WordPress.Security.NonceVerification -- Nonce checked above; filter normalization rejects non-scalar/invalid values.
			$filter = Upload_Review::filters( wp_unslash( array_intersect_key( $_GET, array_flip( array( 'status', 'extension', 'min_bytes' ) ) ) ) );
			$after  = isset( $_GET['after'] ) && is_scalar( $_GET['after'] ) ? absint( $_GET['after'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Nonce checked above.
			$page   = Discovery_Jobs::results( $token, $after, $filter );
			if ( 'uploads' !== $page['job']['kind'] ) {
				throw new \RuntimeException( 'inventory_upload_job_required' ); }
		} catch ( \RuntimeException $error ) {
			wp_die( esc_html__( 'This audit is unavailable, expired or belongs to another user.', 'rapid-media-reclaim' ), '', array( 'response' => 403 ) ); }
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rapid-media-reclaim-uploads-audit.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		$stream = fopen( 'php://output', 'w' );
		if ( false !== $stream ) {
			try {
				self::write( $stream, $token, $filter, $after );
			} catch ( \RuntimeException $error ) {
				fputcsv( $stream, array( 'error', __( 'Export interrupted; do not treat this partial CSV as complete.', 'rapid-media-reclaim' ) ), ',', '"', '' ); }
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- PHP output stream only.
		}
		exit;
	}
}
