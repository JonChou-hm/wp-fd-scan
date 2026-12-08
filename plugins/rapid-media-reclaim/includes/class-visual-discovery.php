<?php
/**
 * Opt-in local visual index and bounded multi-index candidate search.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** One decode or one candidate window per request, durable in discovery storage. */
final class Visual_Discovery {
	const BUCKET    = 200;
	const PER_IMAGE = 50;
	const PAIRS     = 5000;

	/**
	 * Initialize an explicit job's attachment upper boundary and counters.
	 *
	 * @return array Private initial cursor.
	 * @throws \RuntimeException Missing GD or failed inventory read.
	 */
	public static function start(): array {
		self::available();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Current bounded high-water mark; no metadata hydration.
		$upper = $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'visual_inventory_unavailable' ); }
		return array(
			'version'         => 1,
			'phase'           => 'index',
			'upper'           => (int) $upper,
			'after_id'        => 0,
			'after_row'       => 0,
			'indexed'         => 0,
			'visited'         => 0,
			'library_cap'     => false,
			'compared'        => 0,
			'pairs'           => 0,
			'limited_buckets' => 0,
			'limited_images'  => 0,
			'pair_cap'        => false,
		);
	}

	/**
	 * Refuse unsupported runtime changes instead of silently skipping a library.
	 *
	 * @throws \RuntimeException GD is unavailable.
	 */
	public static function available(): void {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'getimagesize' ) ) {
			throw new \RuntimeException( 'visual_gd_unavailable' ); }
	}

	/**
	 * Produce one durable step without changing media, metadata or evidence.
	 *
	 * @param string $token Owner job token.
	 * @param array  $state Trusted server-owned cursor.
	 * @return array Rows and new cursor; caller saves rows before cursor.
	 * @throws \RuntimeException Failed reads or malformed stored state.
	 */
	public static function step( string $token, array $state ): array {
		self::available();
		if ( 1 !== ( $state['version'] ?? null ) || ! in_array( $state['phase'] ?? '', array( 'index', 'compare', 'done' ), true ) ) {
			throw new \RuntimeException( 'visual_state_invalid' ); }
		$result = array(
			'state'     => $state,
			'rows'      => array(),
			'done'      => false,
			'processed' => 0,
			'skipped'   => 0,
		);
		if ( 'done' === $state['phase'] ) {
			$result['done'] = true;
			return $result; }
		return 'index' === $state['phase'] ? Visual_Index::step( $token, $result ) : self::compare( $token, $result );
	}

	/**
	 * Query four indexed buckets, never all image pairs. Dense buckets are partial.
	 *
	 * @param string $token Private job token.
	 * @param array  $result Step state.
	 * @return array At most fifty review suggestions and explicit limit counters.
	 * @throws \RuntimeException Failed or corrupt persisted reads.
	 */
	private static function compare( string $token, array $result ): array {
		global $wpdb;
		$s     = &$result['state'];
		$table = Installer::table( 'discovery' );
		if ( self::PAIRS <= $s['pairs'] ) {
			$s['pair_cap']  = true;
			$s['phase']     = 'done';
			$result['done'] = true;
			return $result; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table; prepared job/fingerprint/cursor; one indexed image.
		$images = $wpdb->get_results( $wpdb->prepare( "SELECT id,IF(OCTET_LENGTH(payload)<=16384,payload,NULL) AS payload FROM {$table} WHERE job=%s AND fingerprint=%s AND id>%d ORDER BY id LIMIT 1", $token, 'visual_image', $s['after_row'] ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'visual_results_unavailable' ); }
		if ( ! $images ) {
			$s['phase']     = 'done';
			$result['done'] = true;
			return $result; }
		$image = self::decode( $images[0]['payload'] );
		$seen  = array();
		$pairs = array();
		foreach ( Visual_Matcher::bands( $image ) as $band ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Exact indexed bucket, 201-row bound; no quadratic full-library join.
			$bucket = $wpdb->get_col( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(payload)<=16384,payload,NULL) FROM {$table} WHERE job=%s AND fingerprint=%s ORDER BY id LIMIT %d", $token, $band, self::BUCKET + 1 ) );
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'visual_results_unavailable' ); }
			if ( count( $bucket ) > self::BUCKET ) {
				++$s['limited_buckets']; }
			foreach ( array_slice( $bucket, 0, self::BUCKET ) as $raw ) {
				$other = self::decode( $raw );
				$id    = $other['attachment_id'];
				if ( $id >= $image['attachment_id'] || isset( $seen[ $id ] ) ) {
					continue; }
				$seen[ $id ] = true;
				$pair        = Visual_Matcher::pair( $image, $other );
				if ( $pair ) {
					$pairs[] = $pair; }
			}
		}
		usort(
			$pairs,
			static function ( $a, $b ) {
				return array( $a['distance']['hamming'], $a['distance']['color_distance'], $a['first']['id'] ) <=> array( $b['distance']['hamming'], $b['distance']['color_distance'], $b['first']['id'] );
			}
		);
		$take = min( self::PER_IMAGE, self::PAIRS - $s['pairs'] );
		if ( count( $pairs ) > $take ) {
			++$s['limited_images']; }
		foreach ( array_slice( $pairs, 0, $take ) as $pair ) {
			$result['rows'][] = self::row( 'pair:' . $pair['first']['id'] . ':' . $pair['second']['id'], 'visual_pair', $pair );
			++$s['pairs']; }
		$s['after_row'] = (int) $images[0]['id'];
		++$s['compared'];
		return $result;
	}

	/**
	 * Encode internal storage directives separately from public review payloads.
	 *
	 * @param string $key Stable row identity before hashing.
	 * @param string $fingerprint Indexed bucket selector.
	 * @param array  $payload Inert data.
	 * @return array Persistable row.
	 */
	public static function row( string $key, string $fingerprint, array $payload ): array {
		return array_merge(
			$payload,
			array(
				'_key'         => hash( 'sha256', 'visual:' . $key ),
				'_fingerprint' => $fingerprint,
			)
		);
	}

	/**
	 * Validate stored JSON before candidate work, without loading PHP objects.
	 *
	 * @param mixed $raw Bounded JSON string.
	 * @return array Saved image.
	 * @throws \RuntimeException Malformed saved state.
	 */
	public static function decode( $raw ): array {
		$image = is_string( $raw ) ? json_decode( $raw, true, 8 ) : null;
		if ( ! is_array( $image ) || ! Visual_Matcher::valid( $image ) ) {
			throw new \RuntimeException( 'visual_signature_invalid' ); }
		return $image;
	}
}
