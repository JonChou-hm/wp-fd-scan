<?php
/**
 * Validates CSS class names coming from documents.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

use Hosturia\Builder\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Accepts Tailwind utilities (including arbitrary values such as
 * `tw:bg-[#ff0000]` or `tw:max-w-(--hb-content-width)`) and plain class names.
 * Rejects anything that could break out of an HTML attribute or a CSS rule.
 */
final class ClassNameValidator {

	// Letters, digits and - _ : / [ ] # . % ( ) , ! only. No quotes, < > ; { } \ or spaces.
	private const PATTERN = '/^[A-Za-z0-9_\-:\/\[\]#.%(),!]+$/D';

	/**
	 * Whether one class name is safe.
	 *
	 * @param string $class_name Class name.
	 */
	public function is_valid( string $class_name ): bool {
		$length = strlen( $class_name );

		return $length > 0
			&& $length <= (int) Config::get( 'limits.max_class_length' )
			&& 1 === preg_match( self::PATTERN, $class_name );
	}

	/**
	 * Keep only safe, unique class names, up to the per-node limit.
	 *
	 * @param mixed $classes Raw value (expected: list of strings).
	 * @return string[]
	 */
	public function filter( mixed $classes ): array {
		if ( ! is_array( $classes ) ) {
			return array();
		}

		$valid = array();
		foreach ( $classes as $class_name ) {
			if ( is_string( $class_name ) && $this->is_valid( $class_name ) ) {
				$valid[ $class_name ] = true;
			}
		}

		return array_slice( array_keys( $valid ), 0, (int) Config::get( 'limits.max_classes_per_node' ) );
	}
}
