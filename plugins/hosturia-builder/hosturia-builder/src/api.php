<?php
/**
 * Public helper functions for themes and add-ons.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

use Hosturia\Builder\Rendering\AllowedHtml;
use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\ThemeBuilder\LocationRenderer;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'hosturia_builder_render_location' ) ) {
	/**
	 * Print the builder template for a theme location.
	 *
	 * Themes call it in header.php / footer.php:
	 *   if ( ! function_exists( 'hosturia_builder_render_location' ) || ! hosturia_builder_render_location( 'header' ) ) { ...theme header... }
	 *
	 * @param string $location Location (header, footer).
	 * @return bool True when the builder handled the location (printed it, or hid it on purpose).
	 */
	function hosturia_builder_render_location( string $location ): bool {
		$container = Plugin::container();
		if ( null === $container ) {
			return false;
		}

		$html = $container->get( LocationRenderer::class )->html( $location );
		if ( null === $html ) {
			return false;
		}

		echo wp_kses( $html, AllowedHtml::tags() );
		return true;
	}
}//end if
