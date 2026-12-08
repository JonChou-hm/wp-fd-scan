<?php
/**
 * Meta row renderer.
 *
 * Markup moved out of MetaRowWidget::render(). Same contract as the other renderers:
 * the widget passes only its settings, so its output is unchanged; a block passes the
 * same settings plus inline_styles(), which writes the two custom properties the
 * widget's `cell_padding` selector would generate (`--sweipe-specbar-pad-block` from
 * the control's TOP, `--sweipe-specbar-pad-inline` from LEFT).
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Class MetaRowRenderer
 */
class MetaRowRenderer {

	/**
	 * Render the row.
	 *
	 * @param array<string,mixed>  $settings Widget settings or block attributes.
	 * @param array<string,string> $styles   Slot => inline declarations.
	 * @return string
	 */
	public static function render( array $settings, array $styles = array() ): string {
		$items   = is_array( $settings['items'] ?? null ) ? $settings['items'] : array();
		$specbar = 'specbar' === ( $settings['style'] ?? 'meta' );
		$stacked = $specbar && 'stacked' === ( $settings['item_layout'] ?? 'inline' );

		$root_style = (string) ( $styles[''] ?? '' );
		$html       = '<div data-sweipe-widget="meta-row" class="' . ( $specbar ? 'sd-specbar' : 'sd-meta' ) . '"';

		if ( $stacked ) {
			$html .= ' data-layout="stacked"';
		}

		if ( '' !== $root_style ) {
			$html .= ' style="' . esc_attr( $root_style ) . '"';
		}

		$html .= '>';

		foreach ( $items as $it ) {
			$label = trim( (string) ( $it['label'] ?? '' ) );
			$value = trim( (string) ( $it['value'] ?? '' ) );

			if ( '' === $label && '' === $value ) {
				continue;
			}

			if ( $specbar ) {
				/* FM-7 #347 (CR-fintech-2c): the value is its own element, so a demo can
				 * reach it — colour, weight or an arrow glyph. */
				$tone = (string) ( $it['tone'] ?? '' );

				$html .= '<span><b>' . esc_html( $label ) . '</b><i' . ( '' !== $tone ? ' data-tone="' . esc_attr( $tone ) . '"' : '' ) . '>' . esc_html( $value ) . '</i></span>';
			} else {
				$html .= '<span>' . esc_html( '' !== $label ? $label : $value ) . '</span>';
			}
		}

		return $html . '</div>';
	}

	/**
	 * Inline custom properties for the block path.
	 *
	 * @param array<string,mixed> $settings Widget settings or block attributes.
	 * @return array<string,string> Slot => declarations.
	 */
	public static function inline_styles( array $settings ): array {
		if ( 'specbar' !== ( $settings['style'] ?? 'meta' ) ) {
			return array();
		}

		$padding = is_array( $settings['cell_padding'] ?? null ) ? $settings['cell_padding'] : array();

		$declarations = StyleHelper::declarations(
			array(
				'--sweipe-specbar-pad-block'  => StyleHelper::length( $padding['top'] ?? null ),
				'--sweipe-specbar-pad-inline' => StyleHelper::length( $padding['left'] ?? null ),
			)
		);

		return '' === $declarations ? array() : array( '' => $declarations );
	}
}
