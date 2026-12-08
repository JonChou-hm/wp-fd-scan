<?php
/**
 * Safe bundled and Media Library icon renderer.
 *
 * @package AkavaBackToTop
 */

namespace Akava\BackToTop\Frontend;

defined( 'ABSPATH' ) || exit;

final class Icon {

	/**
	 * Return bundled icon labels for admin controls.
	 *
	 * @return array
	 */
	public static function choices() {
		return array(
			'chevron'  => __( 'Chevron', 'akava-back-to-top' ),
			'arrow'    => __( 'Arrow', 'akava-back-to-top' ),
			'double'   => __( 'Double chevron', 'akava-back-to-top' ),
			'minimal'  => __( 'Minimal', 'akava-back-to-top' ),
			'bar-arrow' => __( 'Arrow to line', 'akava-back-to-top' ),
			'caret'    => __( 'Caret', 'akava-back-to-top' ),
			'triangle' => __( 'Triangle', 'akava-back-to-top' ),
			'north'    => __( 'North arrow', 'akava-back-to-top' ),
			'rocket'   => __( 'Rocket', 'akava-back-to-top' ),
			'page-top' => __( 'Page top', 'akava-back-to-top' ),
		);
	}

	/**
	 * Render a bundled SVG or a validated WordPress image attachment.
	 *
	 * Uploaded SVG remains an external image. It is never injected as inline XML.
	 *
	 * @param string $type Icon type.
	 * @param int    $attachment_id Optional attachment ID.
	 * @return string
	 */
	public static function render( $type, $attachment_id = 0 ) {
		if ( 'custom' === $type && $attachment_id ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
			$url = $url ? $url : wp_get_attachment_url( $attachment_id );
			if ( $url ) {
				return '<img class="akava-btt__image" src="' . esc_url( $url ) . '" alt="" decoding="async" loading="eager" />';
			}
		}

		$paths = self::paths();
		$path  = isset( $paths[ $type ] ) ? $paths[ $type ] : $paths['chevron'];

		return '<svg class="akava-btt__svg color" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}

	/**
	 * Render the dedicated ReturnPoint icon.
	 *
	 * A separate bundled icon avoids rotating an uploaded logo or custom artwork.
	 *
	 * @return string
	 */
	public static function render_return() {
		return self::render( 'return' );
	}

	/**
	 * Bundled stroke-only paths.
	 *
	 * @return array
	 */
	private static function paths() {
		return array(
			'chevron'   => '<path d="m8 14 4-4 4 4" />',
			'arrow'     => '<path d="M12 19V5" /><path d="m6.5 10.5 5.5-5.5 5.5 5.5" />',
			'double'    => '<path d="m7.5 15 4.5-4.5 4.5 4.5" /><path d="m7.5 10 4.5-4.5 4.5 4.5" />',
			'minimal'   => '<path d="m6 13 6-6 6 6" />',
			'bar-arrow' => '<path d="M5 5h14" /><path d="M12 19V8" /><path d="m7 13 5-5 5 5" />',
			'caret'     => '<path d="m8 15 4-6 4 6" />',
			'triangle'  => '<path d="M12 7 6.5 15h11L12 7Z" />',
			'north'     => '<path d="M12 20V6" /><path d="m8 10 4-4 4 4" />',
			'rocket'    => '<path d="M12 3c3 2 5 5.2 5 8l-5 5-5-5c0-2.8 2-6 5-8Z" /><path d="m8.8 14.2-2.8 3.3" /><path d="m15.2 14.2 2.8 3.3" /><path d="M10 20h4" />',
			'page-top'  => '<path d="M5 6h14" /><path d="M12 19v-9" /><path d="m8 14 4-4 4 4" />',
			'return'    => '<path d="M12 5v13" /><path d="m7 13 5 5 5-5" />',
		);
	}
}
