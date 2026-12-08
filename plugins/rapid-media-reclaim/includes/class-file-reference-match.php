<?php
/**
 * Conservative filename/path matches in inert, bounded stored values.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** A match is a review blocker, never an authorization to remove a file. */
final class File_Reference_Match {
	/**
	 * Inspect raw text and safely extracted nested references without hydration.
	 *
	 * Basename matches intentionally over-report, including other directories or
	 * domains. Encoded/nested input that exceeds decoding limits stays incomplete.
	 *
	 * @param string $value Bounded database string.
	 * @param string $path Valid uploads-relative candidate.
	 * @param bool   $large Internal resumable review budget.
	 * @return array Match kind and extraction coverage.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function inspect( string $value, string $path, bool $large = false ): array {
		if ( strlen( $value ) > ( $large ? 2097152 : 65536 ) ) {
			return array(
				'match'    => '',
				'complete' => false,
			);
		}
		$budget = Scan\Extractor::budget(
			array(
				'nodes'   => $large ? 50000 : 4096,
				'bytes'   => $large ? 16777216 : 524288,
				'refs'    => $large ? 10000 : 2000,
				'decodes' => $large ? 20000 : 256,
				'depth'   => $large ? 40 : 20,
			)
		);
		$result = Scan\Extractor::extract_result( $value, '', '', $budget );
		$texts  = array( $value );
		foreach ( $result['refs'] as $ref ) {
			if ( is_string( $ref['value'] ?? null ) ) {
				$texts[] = $ref['value']; }
		}
		$kind = '';
		$path = strtolower( $path );
		$name = basename( $path );
		foreach ( $texts as $text ) {
			// Unicode JSON escapes can hide a filename even in relative text with spaces.
			$text = preg_replace_callback(
				'/\\\\u[0-9a-fA-F]{4}(?:\\\\u[0-9a-fA-F]{4})*/',
				static function ( $m ) {
					$decoded = json_decode( '"' . $m[0] . '"', true );
					return is_string( $decoded ) ? $decoded : $m[0];
				},
				$text
			);
			if ( null === $text ) {
				$result['complete'] = false;
				continue;
			}
			$text = str_replace( '\\/', '/', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			for ( $i = 0; $i < 3; ++$i ) {
				$normal = strtolower( $text );
				if ( false !== strpos( $normal, $path ) ) {
					$kind = 'path';
					break 2; }
				if ( false !== strpos( $normal, $name ) ) {
					$kind = 'basename'; }
				$text = rawurldecode( $text );
			}
		}
		return array(
			'match'    => $kind,
			'complete' => $result['complete'],
		);
	}
}
