<?php
/**
 * Inline SVG icons (Lucide line icons and Simple Icons brand logos).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * Icons are printed inline only where used: no icon font, no extra request.
 * The data file is loaded on the first icon of a request.
 * Same markup as assets/src/editor/core/icons.js.
 */
final class IconLibrary {

	/**
	 * Name => [ kind, inner shapes ].
	 *
	 * @var array<string, array{0: string, 1: string}>|null
	 */
	private static ?array $icons = null;

	/**
	 * All icon names.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		return array_keys( self::data() );
	}

	/**
	 * Whether an icon exists.
	 *
	 * @param string $name Icon name.
	 */
	public static function has( string $name ): bool {
		return isset( self::data()[ $name ] );
	}

	/**
	 * Inline SVG for an icon, or '' when unknown. Size follows the font size (1em).
	 *
	 * @param string $name Icon name.
	 */
	public static function svg( string $name ): string {
		$icon = self::data()[ $name ] ?? null;
		if ( null === $icon ) {
			return '';
		}

		$paint = 'brand' === $icon[0]
			? 'fill="currentColor"'
			: 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';

		return '<svg class="hb-icon" width="1em" height="1em" viewBox="0 0 24 24" ' . $paint . ' aria-hidden="true" focusable="false">' . $icon[1] . '</svg>';
	}

	/**
	 * Load the generated data once.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function data(): array {
		if ( null === self::$icons ) {
			$data        = require HOSTURIA_BUILDER_PATH . 'src/Icons/icons-data.php';
			self::$icons = is_array( $data ) ? $data : array();
		}

		return self::$icons;
	}
}
