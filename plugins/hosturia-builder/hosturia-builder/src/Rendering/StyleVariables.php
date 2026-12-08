<?php
/**
 * CSS variables for values that cannot be classes (background images).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

use Hosturia\Builder\Styling\StyleTokens;

defined( 'ABSPATH' ) || exit;

/**
 * An image URL cannot safely live in a class name, so a background image is
 * passed as a CSS variable on the element (style="--hb-bg-_background:url(…)")
 * and the class bg-(image:--hb-bg-_background) uses it. Built from sanitized
 * settings only; the editor builds the same string in core/style-vars.js.
 */
final class StyleVariables {

	/**
	 * The style attribute value for a node, or ''.
	 *
	 * @param array<string, array<string, mixed>> $controls Widget controls.
	 * @param array<string, mixed>                $settings Node settings.
	 */
	public static function for_node( array $controls, array $settings ): string {
		$vars = array();

		foreach ( $controls as $id => $control ) {
			if ( 'background' !== $control['type'] || isset( $control['state'] ) ) {
				continue;
			}
			$value = $settings[ $id ] ?? null;
			if ( ! is_array( $value ) || 'image' !== ( $value['type'] ?? '' ) ) {
				continue;
			}
			$css = self::background_image( $value );
			if ( '' !== $css ) {
				$vars[] = '--hb-bg-' . $id . ':' . $css;
			}
		}

		return implode( ';', $vars );
	}

	/**
	 * The image as url("…"), with a color overlay layer when set.
	 *
	 * @param array<string, mixed> $value Background value.
	 */
	public static function background_image( array $value ): string {
		$url = esc_url_raw( (string) ( $value['image']['url'] ?? '' ) );
		if ( '' === $url ) {
			return '';
		}

		$url   = str_replace( array( '"', "'", '(', ')', ' ', '\\' ), array( '%22', '%27', '%28', '%29', '%20', '%5C' ), $url );
		$image = 'url("' . $url . '")';

		$overlay = (string) ( $value['overlay'] ?? '' );
		if ( '' === $overlay ) {
			return $image;
		}

		$color = in_array( $overlay, StyleTokens::COLOR_TOKENS, true ) ? 'var(--hb-color-' . $overlay . ')' : $overlay;
		$layer = 'color-mix(in srgb,' . $color . ' ' . min( 100, absint( $value['opacity'] ?? 50 ) ) . '%,transparent)';

		return 'linear-gradient(' . $layer . ',' . $layer . '),' . $image;
	}
}
