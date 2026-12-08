<?php
/**
 * Builds escaped HTML attribute strings.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

defined( 'ABSPATH' ) || exit;

/**
 * The editor builds the same string in assets/src/editor/core/renderer.js.
 */
final class HtmlAttributes {

	/**
	 * Build `class="…" id="…"` from a name => value map. Empty values are skipped.
	 *
	 * @param array<string, string> $attributes Attributes (unescaped).
	 */
	public static function build( array $attributes ): string {
		$parts = array();

		foreach ( $attributes as $name => $value ) {
			if ( '' === $value || 1 !== preg_match( '/^[a-z][a-z0-9-]*$/', $name ) ) {
				continue;
			}
			$parts[] = $name . '="' . esc_attr( $value ) . '"';
		}

		return implode( ' ', $parts );
	}
}
