<?php
/**
 * Stats renderer.
 *
 * The markup moved verbatim out of StatsWidget::render() so the Elementor widget and
 * the sweipe/stats block render one source. The widget passes `$this->get_settings_for_display()`
 * and nothing else — Elementor still owns the styling through its `selectors`, so on that
 * path the output is byte-identical to before. The block passes the same settings plus
 * inline_styles(), which turns the same control values into the custom properties
 * assets/css/elementor/stats.css already reads (columns, gap, colours, the two
 * typography groups) — the block's equivalent of the selectors Elementor would emit.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Class StatsRenderer
 */
class StatsRenderer {

	/**
	 * Render the stats row.
	 *
	 * @param array<string,mixed>  $settings Widget settings or block attributes.
	 * @param array<string,string> $styles   Slot => inline declarations; '' is the root.
	 * @return string
	 */
	public static function render( array $settings, array $styles = array() ): string {
		$stats = is_array( $settings['stats'] ?? null ) ? $settings['stats'] : array();

		if ( empty( $stats ) ) {
			return '';
		}

		$classes = array( 'sweipe-stats' );

		if ( self::is_on( $settings['dividers'] ?? false ) ) {
			$classes[] = 'sweipe-stats--dividers';
		}

		if ( self::is_on( $settings['mono'] ?? false ) ) {
			$classes[] = 'sweipe-stats--mono';
		}

		$label_above = 'above' === ( $settings['label_position'] ?? 'below' );

		$root_style = (string) ( $styles[''] ?? '' );
		$html       = '<div data-sweipe-widget="stats" class="' . esc_attr( implode( ' ', $classes ) ) . '"';
		if ( '' !== $root_style ) {
			$html .= ' style="' . esc_attr( $root_style ) . '"';
		}
		$html .= '>';

		foreach ( $stats as $stat ) {
			$value = trim( (string) ( $stat['value'] ?? '' ) );
			$label = trim( (string) ( $stat['label'] ?? '' ) );

			if ( '' === $value && '' === $label ) {
				continue;
			}

			$accent = (string) ( $stat['accent'] ?? '' );

			$html .= '<div class="sweipe-stat"';
			if ( '' !== $accent ) {
				$html .= ' style="--sweipe-stats-value-color:' . esc_attr( $accent ) . '"';
			}
			$html .= '>';

			// The value keeps its spaces unbreakable — "10 yr" is one numeral, not two
			// words (el_stat_big did the same substitution in the demo library).
			$value_html = '<div class="sweipe-stat__value">' . str_replace( ' ', '&nbsp;', esc_html( $value ) ) . '</div>';
			$label_html = '' !== $label ? '<div class="sweipe-stat__label">' . esc_html( $label ) . '</div>' : '';

			$html .= wp_kses_post( $label_above ? $label_html . $value_html : $value_html . $label_html );
			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Inline custom properties for the block path.
	 *
	 * Property names are the ones stats.css reads; a control the author left empty
	 * emits nothing, so the stylesheet default stays in charge.
	 *
	 * @param array<string,mixed> $settings Widget settings or block attributes.
	 * @return array<string,string> Slot => declarations.
	 */
	public static function inline_styles( array $settings ): array {
		$map = array(
			'--sweipe-stats-columns' => self::columns( $settings['columns'] ?? '' ),
			'--sweipe-stats-gap'     => StyleHelper::length( $settings['gap'] ?? null ),
		);

		if ( in_array( ( $settings['align'] ?? '' ), array( 'left', 'center', 'right' ), true ) ) {
			$map['--sweipe-stats-align'] = (string) $settings['align'];
		}

		$map['--sweipe-stats-value-size']  = StyleHelper::length( $settings['value_size'] ?? null );
		$map['--sweipe-stats-value-color'] = StyleHelper::color( $settings['value_color'] ?? '' );
		$map['--sweipe-stats-label-color'] = StyleHelper::color( $settings['label_color'] ?? '' );
		$map['--sweipe-stats-divider-color'] = StyleHelper::color( $settings['divider_color'] ?? '' );

		$map = array_merge(
			$map,
			StyleHelper::typography(
				$settings['value_text_typography'] ?? null,
				array(
					'font_family'    => '--sweipe-stats-value-font-family',
					'font_size'      => '--sweipe-stats-value-size',
					'font_weight'    => '--sweipe-stats-value-font-weight',
					'letter_spacing' => '--sweipe-stats-value-letter-spacing',
					'text_transform' => '--sweipe-stats-value-text-transform',
				)
			),
			StyleHelper::typography(
				$settings['label_text_typography'] ?? null,
				array(
					'font_size'      => '--sweipe-stats-label-size',
					'font_weight'    => '--sweipe-stats-label-font-weight',
					'letter_spacing' => '--sweipe-stats-label-letter-spacing',
					'text_transform' => '--sweipe-stats-label-text-transform',
				)
			)
		);

		$declarations = StyleHelper::declarations( $map );

		return '' === $declarations ? array() : array( '' => $declarations );
	}

	/**
	 * Column count as a bare number (the grid consumes it).
	 *
	 * @param mixed $value Attribute or control value.
	 * @return string
	 */
	private static function columns( $value ): string {
		if ( is_array( $value ) ) {
			$value = $value['size'] ?? '';
		}

		$value = (string) $value;

		return ( '' !== $value && ctype_digit( $value ) ) ? $value : '';
	}

	/**
	 * Whether a switcher is on — accepts Elementor's 'yes' and a block's true.
	 *
	 * @param mixed $value Control or attribute value.
	 * @return bool
	 */
	private static function is_on( $value ): bool {
		return true === $value || 'yes' === $value || '1' === $value;
	}
}
