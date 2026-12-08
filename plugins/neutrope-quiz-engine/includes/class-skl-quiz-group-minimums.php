<?php
/**
 * Group minimum (section cut-off) configuration shared by Free and Pro.
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonicalizes group definitions and evaluates already graded choice answers.
 *
 * This class deliberately deals only with correct-answer counts and percentages.
 * Per-question weights and essay grading are outside its responsibility.
 */
final class GroupMinimums {

	/** Maximum number of conditions accepted from one quiz set. */
	const MAX_CONDITIONS = 20;

	/** Maximum canonical question position. */
	const MAX_POSITION = 10000;

	/**
	 * Normalize stored or submitted conditions.
	 *
	 * @param mixed $raw Raw condition list.
	 * @return array<int,array{label:string,source:string,selector:string,mode:string,value:int}>
	 */
	public static function normalize( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$normalized = array();
		foreach ( array_slice( $raw, 0, self::MAX_CONDITIONS ) as $condition ) {
			if ( ! is_array( $condition ) ) {
				continue;
			}

			$label  = sanitize_text_field( (string) ( $condition['label'] ?? '' ) );
			$source = sanitize_key( (string) ( $condition['source'] ?? '' ) );
			$mode   = sanitize_key( (string) ( $condition['mode'] ?? '' ) );
			$value  = max( 0, (int) ( $condition['value'] ?? 0 ) );

			if ( ! in_array( $source, array( 'field', 'position' ), true ) ) {
				continue;
			}
			if ( ! in_array( $mode, array( 'score', 'percent' ), true ) ) {
				continue;
			}
			if ( 'percent' === $mode ) {
				$value = min( 100, $value );
			}

			$selector = 'field' === $source
				? self::normalize_field_selector( $condition['selector'] ?? '' )
				: self::normalize_position_selector( $condition['selector'] ?? '' );
			if ( '' === $selector ) {
				continue;
			}

			if ( '' === $label ) {
				$label = 'field' === $source ? $selector : sprintf( '問%s', $selector );
			}

			$normalized[] = array(
				'label'    => $label,
				'source'   => $source,
				'selector' => $selector,
				'mode'     => $mode,
				'value'    => $value,
			);
		}

		return $normalized;
	}

	/**
	 * Evaluate conditions against authoritative choice-answer rows.
	 *
	 * @param mixed $raw_conditions Conditions accepted by normalize().
	 * @param mixed $raw_answers    Rows with fields, position and is_correct.
	 * @return array<int,array{label:string,source:string,selector:string,mode:string,value:int,total:int,correct:int,percent:float,passed:bool}>
	 */
	public static function evaluate( $raw_conditions, $raw_answers ) {
		$conditions = self::normalize( $raw_conditions );
		$answers    = is_array( $raw_answers ) ? $raw_answers : array();
		$results    = array();

		foreach ( $conditions as $condition ) {
			$total   = 0;
			$correct = 0;
			foreach ( $answers as $answer ) {
				if ( ! is_array( $answer ) || ! self::matches( $condition, $answer ) ) {
					continue;
				}
				$total++;
				if ( ! empty( $answer['is_correct'] ) ) {
					$correct++;
				}
			}

			$percent = $total > 0 ? round( ( $correct / $total ) * 1000 ) / 10 : 0.0;
			$passed  = $total > 0 && (
				'percent' === $condition['mode']
					? $percent >= $condition['value']
					: $correct >= $condition['value']
			);

			$results[] = array_merge(
				$condition,
				array(
					'total'   => $total,
					'correct' => $correct,
					'percent' => $percent,
					'passed'  => $passed,
				)
			);
		}

		return $results;
	}

	/** Normalize a comma-separated list of field slugs. */
	private static function normalize_field_selector( $raw ) {
		$slugs = array();
		foreach ( preg_split( '/[\s,]+/', (string) $raw ) as $part ) {
			$slug = sanitize_title( $part );
			if ( '' !== $slug ) {
				$slugs[ $slug ] = true;
			}
		}
		return implode( ',', array_keys( $slugs ) );
	}

	/** Normalize positions/ranges such as "1-2,5". */
	private static function normalize_position_selector( $raw ) {
		$positions = self::parse_positions( $raw );
		return implode( ',', $positions );
	}

	/**
	 * Expand a position selector into unique positive integers.
	 *
	 * @param mixed $raw Position selector.
	 * @return int[]
	 */
	public static function parse_positions( $raw ) {
		$positions = array();
		foreach ( preg_split( '/[\s,]+/', trim( (string) $raw ) ) as $part ) {
			if ( 1 === preg_match( '/\A([1-9][0-9]*)-([1-9][0-9]*)\z/D', $part, $matches ) ) {
				$start = min( self::MAX_POSITION, (int) $matches[1] );
				$end   = min( self::MAX_POSITION, (int) $matches[2] );
				if ( $start > $end ) {
					continue;
				}
				for ( $position = $start; $position <= $end; $position++ ) {
					$positions[ $position ] = true;
				}
			} elseif ( 1 === preg_match( '/\A[1-9][0-9]*\z/D', $part ) ) {
				$position = min( self::MAX_POSITION, (int) $part );
				$positions[ $position ] = true;
			}
		}
		ksort( $positions, SORT_NUMERIC );
		return array_map( 'intval', array_keys( $positions ) );
	}

	/** Determine whether one graded answer belongs to a condition. */
	private static function matches( $condition, $answer ) {
		if ( 'position' === $condition['source'] ) {
			return in_array( (int) ( $answer['position'] ?? 0 ), self::parse_positions( $condition['selector'] ), true );
		}

		$wanted = array_filter( explode( ',', $condition['selector'] ) );
		foreach ( is_array( $answer['fields'] ?? null ) ? $answer['fields'] : array() as $field ) {
			$slug = is_array( $field ) ? sanitize_title( (string) ( $field['slug'] ?? '' ) ) : '';
			if ( '' !== $slug && in_array( $slug, $wanted, true ) ) {
				return true;
			}
		}
		return false;
	}
}
