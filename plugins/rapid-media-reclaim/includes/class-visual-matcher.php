<?php
/**
 * Portable bounded candidate keys and conservative visual-review criteria.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Similarity is never identity or permission to rewrite references. */
final class Visual_Matcher {
	const HAMMING = 3;
	const COLOR   = 40;
	const ASPECT  = 0.05;

	/**
	 * Validate an inert saved image snapshot.
	 *
	 * @param array $image Saved image row.
	 * @return bool Supported schema, not live filesystem validity.
	 */
	public static function valid( array $image ): bool {
		$s = $image['signature'] ?? array();
		return is_int( $image['attachment_id'] ?? null ) && 0 < $image['attachment_id'] && Recovery_Export::relative( $image['path'] ?? null ) && is_array( $s ) && ! isset( Duplicate_Scanner::visual_distance( $s, $s )['reason'] ) && is_string( $s['sha256'] ?? null ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $s['sha256'] );
	}

	/**
	 * Four disjoint 16-bit bands guarantee a shared band at distance <=3.
	 *
	 * Candidate buckets are separately bounded. Truncation is reported, never
	 * treated as an exhaustive search or permission to merge a perceptual match.
	 *
	 * @param array $image Valid saved image row.
	 * @return array Indexed candidate bucket keys.
	 * @throws \RuntimeException Malformed saved signature.
	 */
	public static function bands( array $image ): array {
		if ( ! self::valid( $image ) ) {
			throw new \RuntimeException( 'visual_signature_invalid' ); }
		$out = array();
		for ( $i = 0; $i < 4; ++$i ) {
			$out[] = 'visual_band_' . $i . ':' . substr( $image['signature']['dhash'], $i * 4, 4 ); }
		return $out;
	}

	/**
	 * Return a review pair, excluding equal bytes, IDs and shared physical paths.
	 *
	 * @param array $first First saved image.
	 * @param array $second Second saved image.
	 * @return array Pair or empty when outside the conservative criteria.
	 * @throws \RuntimeException Malformed persisted image state.
	 */
	public static function pair( array $first, array $second ): array {
		if ( ! self::valid( $first ) || ! self::valid( $second ) ) {
			throw new \RuntimeException( 'visual_signature_invalid' ); }
		if ( $first['attachment_id'] === $second['attachment_id'] || $first['path'] === $second['path'] || hash_equals( $first['signature']['sha256'], $second['signature']['sha256'] ) ) {
			return array(); }
		$d      = Duplicate_Scanner::visual_distance( $first['signature'], $second['signature'] );
		$aspect = $d['aspect_delta'] / max( $first['signature']['aspect'], $second['signature']['aspect'] );
		if ( self::HAMMING < $d['hamming'] || self::COLOR < $d['color_distance'] || self::ASPECT < $aspect ) {
			return array(); }
		if ( $first['attachment_id'] > $second['attachment_id'] ) {
			$swap   = $first;
			$first  = $second;
			$second = $swap; }
		$member = static function ( $image ) {
			return array(
				'id'     => $image['attachment_id'],
				'path'   => $image['path'],
				'sha256' => $image['signature']['sha256'],
			);
		};
		return array(
			'type'                  => 'visual_pair',
			'first'                 => $member( $first ),
			'second'                => $member( $second ),
			'distance'              => $d,
			'relative_aspect_delta' => $aspect,
			'review_only'           => true,
		);
	}
}
