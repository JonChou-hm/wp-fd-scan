<?php
/**
 * DS Mobile Menu — Front-End Coordinator
 *
 * Bridges the Visibility evaluator and the Renderer. Hooked to wp_footer
 * at priority 100 to output the navigation bar after all page content.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end output coordinator.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */
class FrontEnd {

	/**
	 * Navigation bar renderer.
	 *
	 * @since 1.0.0
	 * @var   Renderer
	 */
	private Renderer $renderer;

	/**
	 * Visibility evaluator.
	 *
	 * @since 1.0.0
	 * @var   Visibility
	 */
	private Visibility $visibility;

	/**
	 * Asset manager.
	 *
	 * @since 1.0.0
	 * @var   Assets
	 */
	private Assets $assets;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Renderer   $renderer   HTML renderer.
	 * @param Visibility $visibility Visibility evaluator.
	 * @param Assets     $assets     Asset manager.
	 */
	public function __construct( Renderer $renderer, Visibility $visibility, Assets $assets ) {
		$this->renderer   = $renderer;
		$this->visibility = $visibility;
		$this->assets     = $assets;
	}

	/**
	 * Output the navigation bar HTML in wp_footer (priority 100).
	 *
	 * Returns early without output if:
	 * - The plugin is disabled globally.
	 * - The current request fails any visibility rule.
	 * - No menu items are configured.
	 *
	 * @since 1.0.0
	 */
	public function output_nav(): void {
		if ( ! $this->visibility->should_render() ) {
			return;
		}

		$html = $this->renderer->render();

		if ( empty( $html ) ) {
			return;
		}

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is fully escaped inside Renderer and its templates.
	}
}
