<?php
/**
 * Public visual suggestions exclude internal index rows and revoked media access.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Present captured review data without treating it as live identity proof. */
final class Visual_Results {
	/**
	 * Normalize the results view, never interpolate client SQL.
	 *
	 * @param array $input Request or CLI options.
	 * @return array Normalized view.
	 * @throws \RuntimeException Unsupported view.
	 */
	public static function filters( array $input ): array {
		$view = $input['view'] ?? 'pairs';
		if ( ! is_string( $view ) || ! in_array( $view, array( 'pairs', 'skipped', 'all' ), true ) ) {
			throw new \RuntimeException( 'visual_view_invalid' ); }
		return array( 'view' => $view );
	}

	/**
	 * Return a fixed selector for an already validated view.
	 *
	 * @param array $filter Normalized view.
	 * @return string Internal constant SQL fragment.
	 */
	public static function where( array $filter ): string {
		return 'all' === $filter['view'] ? " AND fingerprint IN ('visual_pair','visual_skip')" : ( 'pairs' === $filter['view'] ? " AND fingerprint='visual_pair'" : " AND fingerprint='visual_skip'" );
	}

	/**
	 * Validate and prepare at most one hundred saved result rows.
	 *
	 * @param array $rows Bounded database page.
	 * @return array Public review rows.
	 * @throws \RuntimeException Malformed saved payloads.
	 */
	public static function page( array $rows ): array {
		$ids = array();
		foreach ( $rows as $saved ) {
			$row = $saved['item'];
			if ( 'visual_pair' === ( $row['type'] ?? '' ) ) {
				foreach ( array( 'first', 'second' ) as $side ) {
					$m = $row[ $side ] ?? array();
					if ( ! is_int( $m['id'] ?? null ) || 0 >= $m['id'] || ! Recovery_Export::relative( $m['path'] ?? null ) || ! is_string( $m['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $m['sha256'] ) ) {
						throw new \RuntimeException( 'visual_results_invalid' ); }
					$ids[] = $m['id'];
				}
				$d = $row['distance'] ?? array();
				if ( ! is_int( $d['hamming'] ?? null ) || 0 > $d['hamming'] || Visual_Matcher::HAMMING < $d['hamming'] || ! is_numeric( $d['color_distance'] ?? null ) || ! is_finite( (float) $d['color_distance'] ) || 0 > $d['color_distance'] || Visual_Matcher::COLOR < $d['color_distance'] ) {
					throw new \RuntimeException( 'visual_results_invalid' ); }
			} elseif ( 'visual_skip' === ( $row['type'] ?? '' ) && is_int( $row['attachment_id'] ?? null ) && 0 < $row['attachment_id'] && is_string( $row['reason'] ?? null ) && preg_match( '/^[a-z_]{1,64}$/D', $row['reason'] ) ) {
				$ids[] = $row['attachment_id'];
			} else {
				throw new \RuntimeException( 'visual_results_invalid' ); }
		}
		_prime_post_caches( array_values( array_unique( $ids ) ), false, false );
		foreach ( $rows as &$saved ) {
			$row = $saved['item'];
			if ( 'visual_pair' === $row['type'] ) {
				foreach ( array( 'first', 'second' ) as $side ) {
					$id = $row[ $side ]['id'];
					if ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
						$row = array(
							'type'          => 'visual_skip',
							'attachment_id' => $id,
							'reason'        => 'media_unavailable',
							'review_only'   => true,
						);
						break; }
					$row[ $side ]['preview_url'] = self::preview( $row[ $side ]['path'] );
					$row[ $side ]['edit_url']    = admin_url( 'post.php?post=' . $id . '&action=edit' );
				}
			}
			$saved['item'] = $row;
		}
		unset( $saved );
		return $rows;
	}

	/**
	 * Preview only same-origin uploads; external CDNs never get new thumbnail loads.
	 *
	 * @param string $path Valid captured uploads-relative path.
	 * @return string Same-origin URL or empty.
	 */
	private static function preview( string $path ): string {
		$base = wp_get_upload_dir()['baseurl'];
		$home = wp_parse_url( home_url() );
		$url  = wp_parse_url( $base );
		foreach ( array( 'scheme', 'host', 'port' ) as $part ) {
			if ( ( $home[ $part ] ?? '' ) !== ( $url[ $part ] ?? '' ) ) {
				return ''; }
		}
		return rtrim( $base, '/' ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	}
}
