<?php
/**
 * Rule-expression specificity value.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

use InvalidArgumentException;

/**
 * Immutable lexicographic specificity for one matched expression.
 */
final class Specificity {

	public const EXACT_CONTENT = 6;
	public const LITERAL_PATH  = 5;
	public const CATEGORY      = 4;
	public const WILDCARD_PATH = 3;
	public const POST_TYPE     = 2;
	public const SITE          = 1;

	/**
	 * Descending leaf vectors that make up the expression.
	 *
	 * @var list<array{int, int}>
	 */
	private readonly array $vectors;

	/**
	 * Create a validated specificity value.
	 *
	 * @param list<array{int, int}> $vectors Descending leaf vectors.
	 * @throws InvalidArgumentException When no vectors are provided.
	 */
	private function __construct( array $vectors ) {
		if ( array() === $vectors ) {
			throw new InvalidArgumentException( 'Specificity requires at least one leaf vector.' );
		}

		$this->vectors = $vectors;
	}

	/**
	 * Create specificity for one matched leaf.
	 *
	 * @param int $tier   Specificity tier.
	 * @param int $detail Non-negative detail within the tier.
	 * @throws InvalidArgumentException When either vector component is invalid.
	 */
	public static function leaf( int $tier, int $detail = 0 ): self {
		if ( self::SITE > $tier || self::EXACT_CONTENT < $tier || 0 > $detail ) {
			throw new InvalidArgumentException( 'The specificity leaf vector is invalid.' );
		}

		return new self( array( array( $tier, $detail ) ) );
	}

	/**
	 * Combine all matched branches of an AND expression.
	 *
	 * @param array $branches Matched branch values.
	 * @phpstan-param non-empty-list<Specificity> $branches
	 */
	public static function combine( array $branches ): self {
		$vectors = array();
		foreach ( $branches as $branch ) {
			array_push( $vectors, ...$branch->vectors );
		}

		usort(
			$vectors,
			static function ( array $left, array $right ): int {
				return self::compare_vector( $right, $left );
			}
		);

		return new self( $vectors );
	}

	/**
	 * Select the strongest true branch of an OR expression.
	 *
	 * @param array $branches Matched branch values.
	 * @phpstan-param non-empty-list<Specificity> $branches
	 */
	public static function strongest( array $branches ): self {
		$strongest = $branches[0];
		foreach ( array_slice( $branches, 1 ) as $branch ) {
			if ( 0 < $branch->compare( $strongest ) ) {
				$strongest = $branch;
			}
		}

		return $strongest;
	}

	/**
	 * Compare this value to another value.
	 *
	 * A positive result means this expression is more specific.
	 *
	 * @param Specificity $other Other specificity value.
	 */
	public function compare( Specificity $other ): int {
		$common_length = min( count( $this->vectors ), count( $other->vectors ) );
		for ( $index = 0; $index < $common_length; ++$index ) {
			$comparison = self::compare_vector(
				$this->vectors[ $index ],
				$other->vectors[ $index ]
			);
			if ( 0 !== $comparison ) {
				return $comparison;
			}
		}

		return count( $this->vectors ) <=> count( $other->vectors );
	}

	/**
	 * Expose the canonical vectors for diagnostics and tests.
	 *
	 * @return list<array{int, int}>
	 */
	public function to_array(): array {
		return $this->vectors;
	}

	/**
	 * Compare two leaf vectors lexicographically.
	 *
	 * @param array{int, int} $left  Left vector.
	 * @param array{int, int} $right Right vector.
	 */
	private static function compare_vector( array $left, array $right ): int {
		$tier = $left[0] <=> $right[0];

		return 0 !== $tier ? $tier : $left[1] <=> $right[1];
	}
}
