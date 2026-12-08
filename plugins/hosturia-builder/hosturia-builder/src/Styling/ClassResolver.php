<?php
/**
 * One class name to its CSS rule.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a class name into its CSS rule using only the utility index: a class
 * written in the plugin's code, or "prefix:[variant:]utility" where the
 * utility is a known one or matches a value pattern (a color or a size within
 * the same limits as the controls). Anything else produces no CSS, so no
 * text a user types can become CSS.
 */
final class ClassResolver {

	/**
	 * Variant names, longest first.
	 *
	 * @var string[]|null
	 */
	private ?array $variant_names = null;

	/**
	 * Constructor.
	 *
	 * @param UtilityIndex $index Utility index.
	 */
	public function __construct( private readonly UtilityIndex $index ) {}

	/**
	 * The rule of a class: [ sort rank, css ], or null when the class makes no CSS.
	 *
	 * @param string $class_name Class name.
	 * @return array{0: float|int, 1: string}|null
	 */
	public function resolve( string $class_name ): ?array {
		$literal = $this->index->literal( $class_name );
		if ( null !== $literal ) {
			return $literal;
		}

		$prefix = $this->index->prefix() . ':';
		if ( ! str_starts_with( $class_name, $prefix ) || strlen( $class_name ) > 200 ) {
			return null;
		}

		$rest    = substr( $class_name, strlen( $prefix ) );
		$variant = '';
		foreach ( $this->variant_names() as $name ) {
			if ( str_starts_with( $rest, $name . ':' ) ) {
				$variant = $name;
				$rest    = substr( $rest, strlen( $name ) + 1 );
				break;
			}
		}

		$found = $this->utility( $rest );
		if ( null === $found ) {
			return null;
		}
		list( $rank, $template ) = $found;

		$selector = '.' . SelectorEscaper::escape( $class_name );
		if ( '' === $variant ) {
			return array( $rank, str_replace( '{S}', $selector, $template ) );
		}

		$definition = $this->index->variants()[ $variant ];
		$css        = '';
		foreach ( (array) $definition['forms'] as $form ) {
			$rule = str_replace( '{S}', $selector . (string) $form['suffix'], $template );
			foreach ( array_reverse( (array) $form['wrap'] ) as $wrap ) {
				$rule = $wrap . '{' . $rule . '}';
			}
			$css .= $rule;
		}

		return array( (int) $definition['offset'] + $rank, $css );
	}

	/**
	 * A bare utility's [ rank, template ]: known utilities first, then value patterns.
	 *
	 * @param string $utility Utility.
	 * @return array{0: float|int, 1: string}|null
	 */
	private function utility( string $utility ): ?array {
		$known = $this->index->utility( $utility );
		if ( null !== $known ) {
			return $known;
		}

		foreach ( $this->index->families() as $family ) {
			if ( 1 !== preg_match( (string) $family['re'], $utility, $match ) ) {
				continue;
			}
			$css = (string) $family['css'];
			foreach ( array_slice( $match, 1 ) as $i => $value ) {
				$css = str_replace( '{' . ( $i + 1 ) . '}', ! empty( $family['space'] ) ? str_replace( '_', ' ', $value ) : $value, $css );
			}
			return array( $family['rank'], $css );
		}

		return null;
	}

	/**
	 * Variant names, longest first (so "max-lg:hover" wins over "max-lg").
	 *
	 * @return string[]
	 */
	private function variant_names(): array {
		if ( null === $this->variant_names ) {
			$names = array_map( 'strval', array_keys( $this->index->variants() ) );
			usort( $names, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
			$this->variant_names = $names;
		}

		return $this->variant_names;
	}
}
