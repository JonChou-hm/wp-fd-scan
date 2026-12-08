<?php
/**
 * Call to action renderer.
 *
 * Markup moved out of CallToActionWidget::render(). The widget keeps its `selectors`
 * styling and passes only its settings, so its output is unchanged; the block passes
 * inline_styles() as well, which maps the box/overlay/ribbon control values onto the
 * slots the markup already has (root, overlay, title, description, ribbon).
 *
 * Image resolution no longer goes through Elementor's Group_Control_Image_Size: the
 * settings keep the media control's `id`/`url`, and the size control's key
 * (`image_size`, default full) is resolved with wp_get_attachment_image_url().
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Render;

use MobiusStudio\SweipeWidgets\Elementor\Services\HtmlTag;

defined( 'ABSPATH' ) || exit;

/**
 * Class CallToActionRenderer
 */
class CallToActionRenderer {

	/**
	 * Render the call to action.
	 *
	 * @param array<string,mixed>  $settings Widget settings or block attributes.
	 * @param array<string,string> $styles   Slot => inline declarations.
	 * @return string
	 */
	public static function render( array $settings, array $styles = array() ): string {
		$image_url = self::image_url( $settings );

		$button_link = is_array( $settings['button_link'] ?? null ) ? $settings['button_link'] : array();
		$button_url  = ! empty( $button_link['url'] ) ? $button_link['url'] : '#';

		$hover_effect     = (string) ( $settings['hover_effect'] ?? 'none' );
		$content_position = (string) ( $settings['content_position'] ?? 'center-center' );
		$show_ribbon      = self::is_on( $settings['show_ribbon'] ?? false );
		$ribbon_position  = (string) ( $settings['ribbon_position'] ?? 'right' );
		$title_tag        = HtmlTag::validate( $settings['title_tag'] ?? 'h3', 'h3' );

		$slot = static function ( string $name ) use ( $styles ): string {
			$declarations = (string) ( $styles[ $name ] ?? '' );
			return '' === $declarations ? '' : ' style="' . esc_attr( $declarations ) . '"';
		};

		$html = '<div data-sweipe-widget="call-to-action" data-hover-effect="' . esc_attr( $hover_effect ) . '" data-content-position="' . esc_attr( $content_position ) . '"' . $slot( '' ) . '>';

		if ( '' !== $image_url ) {
			$html .= '<div data-cta-image' . $slot( 'image' ) . '>';
			$html .= '<img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( (string) ( $settings['title'] ?? '' ) ) . '" />';
			$html .= '</div>';
		}

		$html .= '<div data-cta-overlay' . $slot( 'overlay' ) . '></div>';

		$html .= '<div data-cta-content' . $slot( 'content' ) . '>';

		if ( ! empty( $settings['title'] ) ) {
			$html .= '<' . esc_attr( $title_tag ) . ' data-cta-title' . $slot( 'title' ) . '>' . esc_html( (string) $settings['title'] ) . '</' . esc_attr( $title_tag ) . '>';
		}

		if ( ! empty( $settings['description'] ) ) {
			$html .= '<p data-cta-description' . $slot( 'description' ) . '>' . esc_html( (string) $settings['description'] ) . '</p>';
		}

		if ( ! empty( $settings['button_text'] ) ) {
			$html .= '<a href="' . esc_url( $button_url ) . '" data-cta-button' . $slot( 'button' );
			$html .= ! empty( $button_link['is_external'] ) ? ' target="_blank"' : '';
			$html .= ! empty( $button_link['nofollow'] ) ? ' rel="nofollow"' : '';
			$html .= '>' . esc_html( (string) $settings['button_text'] ) . '</a>';
		}

		$html .= '</div>';

		if ( $show_ribbon && ! empty( $settings['ribbon_text'] ) ) {
			$html .= '<div data-cta-ribbon data-ribbon-position="' . esc_attr( $ribbon_position ) . '"' . $slot( 'ribbon' ) . '>';
			$html .= esc_html( (string) $settings['ribbon_text'] );
			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Inline declarations for the block path.
	 *
	 * Mirrors the properties the widget's selectors write: box min-height on the root,
	 * overlay background, the title/description bottom margins, and the ribbon offset
	 * on the side it is anchored to.
	 *
	 * @param array<string,mixed> $settings Widget settings or block attributes.
	 * @return array<string,string> Slot => declarations.
	 */
	public static function inline_styles( array $settings ): array {
		$styles = array();

		$root = StyleHelper::declarations(
			array(
				'min-height' => StyleHelper::length( $settings['min_height'] ?? null ),
			)
		);
		if ( '' !== $root ) {
			$styles[''] = $root;
		}

		$overlay = StyleHelper::declarations(
			array(
				'background-color' => StyleHelper::color( $settings['overlay_color'] ?? '' ),
			)
		);
		if ( '' !== $overlay ) {
			$styles['overlay'] = $overlay;
		}

		$title = StyleHelper::declarations(
			array(
				'margin-bottom' => StyleHelper::length( $settings['title_spacing'] ?? null ),
			)
		);
		if ( '' !== $title ) {
			$styles['title'] = $title;
		}

		$description = StyleHelper::declarations(
			array(
				'margin-bottom' => StyleHelper::length( $settings['description_spacing'] ?? null ),
			)
		);
		if ( '' !== $description ) {
			$styles['description'] = $description;
		}

		$ribbon_distance = StyleHelper::length( $settings['ribbon_distance'] ?? null );
		if ( '' !== $ribbon_distance ) {
			// The widget anchors the ribbon either to the right or the left edge; the
			// distance is an offset from that side.
			$side = 'left' === ( $settings['ribbon_position'] ?? 'right' ) ? 'left' : 'right';
			$styles['ribbon'] = $side . ':' . $ribbon_distance;
		}

		return $styles;
	}

	/**
	 * Resolve the media control to a URL without Elementor.
	 *
	 * @param array<string,mixed> $settings Widget settings or block attributes.
	 * @return string
	 */
	private static function image_url( array $settings ): string {
		$image = is_array( $settings['image'] ?? null ) ? $settings['image'] : array();

		if ( ! empty( $image['id'] ) ) {
			$size = (string) ( $settings['image_size'] ?? '' );
			if ( '' === $size ) {
				$size = 'full';
			}
			$url = wp_get_attachment_image_url( (int) $image['id'], $size );
			if ( $url ) {
				return (string) $url;
			}
		}

		if ( ! empty( $image['url'] ) ) {
			return (string) $image['url'];
		}

		return '';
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
