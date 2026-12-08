<?php
/**
 * Bounded saved-document traversal with explicit unresolved dependency gaps.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Elementor dependency extraction. Does not execute Elementor or dynamic tags. */
final class Elementor_Dependencies {
	/**
	 * Read a document and its referenced saved documents.
	 *
	 * @param mixed    $value Root data.
	 * @param callable $loader Returns raw document data, or null when unavailable.
	 * @param int      $owner Root post ID, used to reject cycles.
	 * @return array References, gaps and dependency IDs.
	 */
	public static function extract( $value, callable $loader, int $owner = 0 ): array {
		$result = array(
			'refs'         => array(),
			'issues'       => array(),
			'dependencies' => array(),
		);
		$queue  = array( array( $value, 0, array( $owner ), '' ) );
		$seen   = array();
		$bytes  = 0;
		while ( $queue ) {
			list( $raw, $depth, $ancestors, $prefix ) = array_shift( $queue );
			// Reserve the full per-document allowance for array input, avoiding an
			// unbounded serialization solely to measure attacker-controlled data.
			$bytes += is_string( $raw ) ? strlen( $raw ) : 524288;
			if ( $bytes > 2097152 ) {
				$result['issues'][] = 'elementor_dependency_byte_limit';
				break;
			}
			$parsed = Elementor_Adapter::extract( $raw );
			foreach ( $parsed['refs'] as $ref ) {
				if ( count( $result['refs'] ) >= 2000 ) {
					$result['issues'][] = 'elementor_dependency_reference_limit';
					break 2;
				}
				$ref['context']   = $prefix . $ref['context'];
				$result['refs'][] = $ref;
			}
			// A clean parse is required before walking structural template identifiers.
			$data             = is_string( $raw ) ? json_decode( $raw, true, 25 ) : $raw;
			$issues           = array_diff( $parsed['issues'], array( 'elementor_template_reference' ) );
			$result['issues'] = array_merge( $result['issues'], $issues );
			if ( ! is_array( $data ) || array_intersect( $parsed['issues'], array( 'elementor_node_limit', 'elementor_depth_limit', 'elementor_input_limit', 'elementor_malformed_json', 'elementor_unsupported_data' ) ) ) {
				continue;
			}
			$stack = array( $data );
			while ( $stack ) {
				$node = array_pop( $stack );
				foreach ( $node as $key => $child ) {
					if ( is_array( $child ) ) {
						$stack[] = $child;
						continue;
					}
					if ( ! in_array( $key, array( 'template_id', '_template_id', 'templateID' ), true ) || ! is_scalar( $child ) || ! preg_match( '/^[1-9][0-9]{0,9}$/D', (string) $child ) ) {
						continue;
					}
					$id = (int) $child;
					if ( count( $result['dependencies'] ) >= 64 && ! isset( $result['dependencies'][ $id ] ) ) {
						$result['issues'][] = 'elementor_dependency_limit';
						continue;
					}
					$result['dependencies'][ $id ] = $id;
					if ( in_array( $id, $ancestors, true ) ) {
						$result['issues'][] = 'elementor_dependency_cycle';
						continue;
					}
					if ( isset( $seen[ $id ] ) ) {
						continue;
					}
					if ( $depth >= 5 || count( $seen ) >= 32 ) {
						$result['issues'][] = 'elementor_dependency_limit';
						continue;
					}
					$seen[ $id ] = true;
					$document    = $loader( $id );
					if ( null === $document ) {
						$result['issues'][] = 'elementor_dependency_missing';
						continue;
					}
					$queue[] = array( $document, $depth + 1, array_merge( $ancestors, array( $id ) ), 'Elementor template #' . $id . ' → ' );
				}
			}
		}
		$result['issues']       = array_values( array_unique( $result['issues'] ) );
		$result['dependencies'] = array_values( $result['dependencies'] );
		return $result;
	}
}
