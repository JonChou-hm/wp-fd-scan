<?php
/**
 * DS Mobile Menu — Renderer Contract
 *
 * @package DSMobileMenu\Contracts
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Interface for all navigation bar renderers.
 *
 * @package DSMobileMenu\Contracts
 * @since   1.0.0
 */
interface RendererInterface {

	/**
	 * Build and return the full navigation bar HTML markup.
	 *
	 * @since  1.0.0
	 * @return string The rendered HTML. Returns an empty string when there
	 *                is nothing to render.
	 */
	public function render(): string;
}
