<?php
/**
 * Bounded extraction from persisted ACF values and plain field definitions.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Pure ACF adapter; does not require ACF to be active. */
final class Acf_Adapter {
	/**
	 * Extract media evidence. Limits apply across the complete input walk.
	 *
	 * @param mixed      $value Stored metadata value.
	 * @param array      $field Trusted persisted field definition.
	 * @param string     $path Actual metadata storage key.
	 * @param array|null $budget Shared owner counters.
	 * @return array References and distinct coverage issue reasons.
	 */
	public static function extract( $value, array $field, string $path = '', ?array &$budget = null ): array {
		if ( null === $budget ) {
			$budget = array(
				'nodes' => 0,
				'bytes' => 0,
				'refs'  => 0,
			);
		}
		$result = array(
			'refs'   => array(),
			'issues' => array(),
		);
		$type   = isset( $field['type'] ) && is_string( $field['type'] ) ? $field['type'] : '';
		if ( ! empty( $field['_structural_validated'] ) && in_array( $type, array( 'group', 'repeater', 'flexible_content' ), true ) ) {
			return $result; // Owner validator consumed selectors; they are never references.
		}
		$media   = in_array( $type, array( 'image', 'file', 'gallery' ), true );
		$known   = in_array( $type, array( 'text', 'textarea', 'number', 'range', 'email', 'url', 'password', 'select', 'checkbox', 'radio', 'button_group', 'true_false', 'post_object', 'relationship', 'taxonomy', 'user', 'date_picker', 'date_time_picker', 'time_picker', 'color_picker', 'message', 'tab', 'accordion' ), true );
		$label   = isset( $field['label'] ) && is_string( $field['label'] ) ? $field['label'] : '';
		$context = 'ACF · ' . $label . ' · ' . $path;
		if ( ! $media && ! $known ) {
			$result['issues'][] = 'acf_missing_or_unsupported_definition';
		}
		$stack = array( array( $value, 0, true ) );
		$nodes = 0;
		$bytes = strlen( $path ) + strlen( $label );
		while ( $stack ) {
			list( $item, $depth, $eligible ) = array_pop( $stack );
			++$nodes;
			++$budget['nodes'];
			if ( $depth > 24 || $nodes > 5000 || $bytes > 524288 || $budget['nodes'] > 5000 || $budget['bytes'] > 4194304 ) {
				$result['issues'][] = 'acf_budget_exceeded';
				break;
			}
			if ( is_object( $item ) || is_resource( $item ) ) {
				$result['issues'][] = 'acf_object_rejected';
				continue;
			}
			if ( is_array( $item ) ) {
				if ( count( $item ) + count( $stack ) + $nodes > 5000 ) {
					$result['issues'][] = 'acf_budget_exceeded';
					break;
				}
				foreach ( $item as $key => $child ) {
					$bytes         += is_string( $key ) ? strlen( $key ) : 0;
					$child_eligible = $eligible && ( is_int( $key ) || in_array( $key, array( 'ID', 'id', 'url', 'URL', 'sizes' ), true ) || ( isset( $item['sizes'] ) && is_array( $item['sizes'] ) && is_string( $child ) ) );
					$stack[]        = array( $child, $depth + 1, $child_eligible );
				}
				continue;
			}
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$text             = trim( (string) $item );
			$bytes           += strlen( $text );
			$budget['bytes'] += strlen( $text );
			if ( $bytes > 524288 ) {
				$result['issues'][] = 'acf_budget_exceeded';
				break;
			}
			if ( preg_match( '/^(?:[abisdOC]:|N;)/', $text ) ) {
				if ( $depth >= 24 ) {
					$result['issues'][] = 'acf_budget_exceeded';
					continue;
				}
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Persisted metadata only, classes disabled and decoding depth bounded on PHP 7.4+.
				$decoded = @unserialize(
					$text,
					array(
						'allowed_classes' => false,
						'max_depth'       => 24 - $depth,
					)
				);
				if ( ( false === $decoded && 'b:0;' !== $text ) || 24 === $depth ) {
					$result['issues'][] = 'acf_invalid_serialized_value';
				} else {
					$stack[] = array( $decoded, $depth + 1, $eligible );
				}
				continue;
			}
			if ( isset( $text[0] ) && ( '[' === $text[0] || '{' === $text[0] ) ) {
				$decoded = json_decode( $text, true, max( 1, 25 - $depth ) );
				if ( JSON_ERROR_NONE !== json_last_error() ) {
					$result['issues'][] = 'acf_invalid_json_value';
				} else {
					$stack[] = array( $decoded, $depth + 1, $eligible );
				}
				continue;
			}
			$strength = $media && $eligible ? 'strong' : 'weak';
			$layout   = in_array( $type, array( 'group', 'repeater', 'flexible_content' ), true );
			$max_id   = (string) PHP_INT_MAX;
			$fits_id  = strlen( $text ) < strlen( $max_id ) || ( strlen( $text ) === strlen( $max_id ) && strcmp( $text, $max_id ) <= 0 );
			$match    = '';
			if ( ( ( $media && $eligible ) || ( ! $known && ! $media && ! $layout ) ) && preg_match( '/^[1-9][0-9]*$/D', $text ) && $fits_id ) {
				$match = 'id';
				$item  = (int) $text;
			} elseif ( preg_match( '~^(?:https?://|//|/|[0-9]{4}/[0-9]{2}/)[^\s<>]+$~iD', $text ) ) {
				$match = 'url';
				$item  = $text;
			}
			if ( $match ) {
				if ( $budget['refs'] >= 1000 ) {
					$result['issues'][] = 'acf_reference_limit_exceeded';
					break;
				}
				++$budget['refs'];
				$result['refs'][] = array(
					'value'      => $item,
					'strength'   => $strength,
					'match_type' => $match,
					'context'    => $context,
				);
			}
		}
		$result['issues'] = array_values( array_unique( $result['issues'] ) );
		return $result;
	}
}
