<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

use InvalidArgumentException;

/**
 * Who a piece of database data belongs to, and how we know.
 *
 * A name match alone is never high confidence: the gap test showed a plugin
 * claiming another plugin's rows because the names looked alike.
 */
final class Owner {
	public const CORE         = 'core';
	public const ACTIVE       = 'active';
	public const INACTIVE     = 'inactive';
	public const REMOVED      = 'removed';
	public const UNREFERENCED = 'unreferenced';
	public const UNKNOWN      = 'unknown';

	private const KINDS = array( self::CORE, self::ACTIVE, self::INACTIVE, self::REMOVED, self::UNREFERENCED, self::UNKNOWN );
	// Evidence types that can justify high confidence. A plugin declaring its own prefix counts: only a loaded plugin can, so the owner is active.
	private const STRONG = array( 'core_catalog', 'code_reference', 'declared' );

	/**
	 * @param list<array{type:string,detail:string}> $evidence
	 */
	public function __construct(
		public readonly string $kind,
		public readonly ?string $slug,
		public readonly array $evidence,
		public readonly string $confidence,
		public readonly ?string $label = null
	) {
		if ( ! in_array( $kind, self::KINDS, true ) || ! in_array( $confidence, array( 'high', 'medium', 'low' ), true ) ) {
			throw new InvalidArgumentException( 'Invalid owner kind or confidence.' );
		}
		if ( in_array( $kind, array( self::CORE, self::ACTIVE, self::INACTIVE, self::REMOVED ), true ) && ( null === $slug || '' === $slug ) ) {
			throw new InvalidArgumentException( 'An owner of this kind needs a slug.' );
		}
		$strong = false;
		foreach ( $evidence as $item ) {
			if ( ! isset( $item['type'], $item['detail'] ) || ! is_string( $item['type'] ) || ! is_string( $item['detail'] ) ) {
				throw new InvalidArgumentException( 'Evidence items need a type and a detail.' );
			}
			$strong = $strong || in_array( $item['type'], self::STRONG, true );
		}
		if ( 'high' === $confidence && ! $strong ) {
			throw new InvalidArgumentException( 'High confidence needs a core catalog entry or a code reference.' );
		}
		// A dataset match is a guess from a list, never more than medium.
		if ( self::REMOVED === $kind && 'medium' !== $confidence ) {
			throw new InvalidArgumentException( 'A removed-plugin match is always medium confidence.' );
		}
	}

	/** @return array{kind:string,slug:?string,label:?string,evidence:list<array{type:string,detail:string}>,confidence:string} */
	public function toArray(): array {
		return array(
			'kind'       => $this->kind,
			'slug'       => $this->slug,
			'label'      => $this->label,
			'evidence'   => $this->evidence,
			'confidence' => $this->confidence,
		);
	}

	public static function unknown(): self {
		return new self( self::UNKNOWN, null, array(), 'low' );
	}
}
