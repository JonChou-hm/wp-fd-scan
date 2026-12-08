<?php
/**
 * Typed media extraction for common builder storage formats.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Conservative typed extraction; generic scanning must still run. */
final class Builder_Adapter {
	/** Beaver layouts may use the scanner's whole per-value read budget. */
	const BEAVER_BYTES = 2097152;
	/** Converted Beaver values (arrays, objects and scalars) per source. */
	const BEAVER_NODES = 50000;
	/** Nesting levels, shared by unserialize and conversion. */
	const MAX_DEPTH = 24;

	/**
	 * Extract known media controls, never arbitrary structural IDs.
	 *
	 * @param mixed  $value Stored data.
	 * @param string $builder Builder label.
	 * @return array Evidence and coverage gaps.
	 */
	public static function extract( $value, string $builder ): array {
		$result = array(
			'refs'   => array(),
			'issues' => array(),
		);
		$beaver = 'Beaver Builder' === $builder;
		if ( $beaver ) {
			// Real Beaver layouts are stdClass node maps; decode them as plain arrays.
			$decoded          = self::beaver_decode( $value );
			$result['issues'] = $decoded['issues'];
			if ( null === $decoded['value'] ) {
				return $result;
			}
			$value = $decoded['value'];
		} elseif ( is_string( $value ) ) {
			if ( strlen( $value ) > 524288 ) {
				$result['issues'][] = 'builder_input_limit';
				return $result;
			}
			if ( 'Divi / WPBakery' === $builder ) {
				$result             = Shortcode_Media::read( $value );
				$result['issues'][] = 'builder_custom_controls_not_resolved';
				return $result;
			}
			if ( preg_match( '/^(?:a:|O:|s:)/', $value ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Stored builder data only; object hydration disabled and depth bounded.
				$value = @unserialize(
					$value,
					array(
						'allowed_classes' => false,
						'max_depth'       => 24,
					)
				);
			} else {
				$value = json_decode( $value, true, 25 );
			}
		}
		if ( ! is_array( $value ) ) {
			$result['issues'][] = 'builder_unsupported_data';
			return $result;
		}
		$max_nodes = $beaver ? self::BEAVER_NODES : 5000;
		$max_bytes = $beaver ? self::BEAVER_BYTES : 524288;
		$controls  = array( 'image', 'imageId', 'image_id', 'photo', 'photo_src', 'bg_image', 'backgroundImage', 'gallery', 'photos' );
		if ( $beaver ) {
			// Companion URL of Beaver's row, column and module background image.
			$controls[] = 'bg_image_src';
		}
		$stack = array( array( $value, $builder, 0, false ) );
		$nodes = 0;
		$bytes = 0;
		while ( $stack ) {
			list( $item, $path, $depth, $media ) = array_pop( $stack );
			$bytes                              += is_string( $item ) ? strlen( $item ) : 8;
			if ( $bytes > $max_bytes ) {
				$result['issues'][] = 'builder_input_limit';
				break;
			}
			if ( ++$nodes > $max_nodes || $depth > self::MAX_DEPTH ) {
				$result['issues'][] = 'builder_budget_exceeded';
				break;
			}
			if ( is_object( $item ) || is_resource( $item ) ) {
				$result['issues'][] = 'builder_object_rejected';
				continue;
			}
			if ( is_array( $item ) ) {
				if ( count( $stack ) + count( $item ) > $max_nodes ) {
					$result['issues'][] = 'builder_budget_exceeded';
					break;
				}
				foreach ( $item as $key => $child ) {
					$bytes += strlen( (string) $key );
					if ( strlen( (string) $key ) > 1024 || $bytes > $max_bytes ) {
						$result['issues'][] = 'builder_input_limit';
						continue;
					}
					$known    = in_array( $key, $controls, true );
					$eligible = $known || ( $media && ( is_int( $key ) || in_array( $key, array( 'id', 'ID', 'url', 'src' ), true ) ) );
					$stack[]  = array( $child, $path . '.' . $key, $depth + 1, $eligible );
				}
			} elseif ( $media && is_scalar( $item ) ) {
				self::add( $result, (string) $item, $path );
			}
		}
		$result['issues'][] = 'builder_custom_controls_not_resolved';
		return $result;
	}

	/**
	 * Decode Beaver Builder storage into plain arrays without custom class hydration.
	 *
	 * Beaver serializes its node map, nodes and settings as stdClass. Only stdClass
	 * is instantiated: it has no constructor, wakeup or destructor. Any other class
	 * stays an inert __PHP_Incomplete_Class (no autoload, no magic methods) and
	 * rejects the whole value, as do malformed bytes, object cycles, mangled
	 * property names and depth, node or byte budgets. A null value means nothing
	 * could be indexed safely and the issues describe why.
	 *
	 * @param mixed $value Raw stored string, or an already decoded value.
	 * @return array Plain `value` (array or null), `issues` and `objects` counted.
	 */
	public static function beaver_decode( $value ): array {
		$result = array(
			'value'   => null,
			'issues'  => array(),
			'objects' => 0,
		);
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > self::BEAVER_BYTES ) {
				$result['issues'][] = 'builder_input_limit';
				return $result;
			}
			if ( in_array( $value, array( '', 'N;', 'b:0;' ), true ) ) {
				$result['value'] = array();
				return $result;
			}
			if ( preg_match( '/^(?:a|O):[0-9]+:/', $value ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Stored Beaver data only; stdClass is the sole instantiable class and depth is bounded.
				$value = @unserialize(
					$value,
					array(
						'allowed_classes' => array( 'stdClass' ),
						'max_depth'       => self::MAX_DEPTH + 1,
					)
				);
			} elseif ( preg_match( '/^\s*[\[{]/', $value ) ) {
				$value = json_decode( $value, true, self::MAX_DEPTH + 1 );
			} else {
				$value = false;
			}
		}
		if ( ! is_array( $value ) && ! ( is_object( $value ) && 'stdClass' === get_class( $value ) ) ) {
			$result['issues'][] = is_object( $value ) ? 'builder_object_rejected' : 'builder_unsupported_data';
			return $result;
		}
		$state = array(
			'nodes'   => 0,
			'bytes'   => 0,
			'objects' => 0,
			'issue'   => '',
		);
		$path  = array();
		$plain = self::plain( $value, 0, $path, $state );
		if ( '' !== $state['issue'] ) {
			$result['issues'][] = $state['issue'];
			return $result;
		}
		$result['value']   = $plain;
		$result['objects'] = $state['objects'];
		return $result;
	}

	/**
	 * Copy one decoded value as plain arrays and scalars, or record why it cannot be.
	 *
	 * @param mixed $item Decoded value.
	 * @param int   $depth Nesting level.
	 * @param array $path Object IDs on the current branch, for cycle detection.
	 * @param array $state Shared budgets and the first issue.
	 * @return mixed Plain value; meaningless once an issue is set.
	 */
	private static function plain( $item, int $depth, array &$path, array &$state ) {
		if ( ++$state['nodes'] > self::BEAVER_NODES || $depth > self::MAX_DEPTH ) {
			$state['issue'] = 'builder_budget_exceeded';
			return null;
		}
		if ( is_array( $item ) || is_object( $item ) ) {
			$object = is_object( $item );
			if ( $object ) {
				// Exact class only: incomplete classes and anything else are refused.
				if ( 'stdClass' !== get_class( $item ) ) {
					$state['issue'] = 'builder_object_rejected';
					return null;
				}
				$id = spl_object_id( $item );
				if ( isset( $path[ $id ] ) ) {
					$state['issue'] = 'builder_cyclic_data';
					return null;
				}
				$path[ $id ] = true;
				++$state['objects'];
				// An array cast keeps mangled names visible so they can be refused below.
				$item = (array) $item;
			}
			$out = array();
			foreach ( $item as $key => $child ) {
				$state['bytes'] += strlen( (string) $key );
				if ( strlen( (string) $key ) > 1024 || false !== strpos( (string) $key, "\0" ) ) {
					// Mangled private/protected names never occur in Beaver's stdClass data.
					$state['issue'] = 'builder_unsupported_data';
					return null;
				}
				$out[ $key ] = self::plain( $child, $depth + 1, $path, $state );
				if ( '' !== $state['issue'] ) {
					return null;
				}
			}
			if ( $object ) {
				unset( $path[ $id ] );
			}
			return $out;
		}
		if ( ! is_scalar( $item ) && null !== $item ) {
			$state['issue'] = 'builder_unsupported_data';
			return null;
		}
		$state['bytes'] += is_string( $item ) ? strlen( $item ) : 8;
		if ( $state['bytes'] > self::BEAVER_BYTES ) {
			$state['issue'] = 'builder_input_limit';
			return null;
		}
		return $item;
	}

	/**
	 * Add only an explicit media ID or URL.
	 *
	 * @param array  $result Result accumulator.
	 * @param string $value Media value.
	 * @param string $path Evidence path.
	 */
	private static function add( array &$result, string $value, string $path ): void {
		if ( count( $result['refs'] ) >= 1000 ) {
			$result['issues'][] = 'builder_reference_limit';
			return;
		}
		$id = preg_match( '/^[1-9][0-9]{0,9}$/D', $value );
		if ( $id || preg_match( '~^(?:https?://|//|/|[0-9]{4}/[0-9]{2}/)[^\s<>]+$~iD', $value ) ) {
			$result['refs'][] = array(
				'value'      => $id ? (int) $value : $value,
				'strength'   => 'strong',
				'match_type' => $id ? 'id' : 'url',
				'context'    => $path,
			);
		}
	}
}
