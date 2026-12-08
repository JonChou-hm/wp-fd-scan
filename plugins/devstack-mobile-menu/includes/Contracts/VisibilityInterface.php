<?php
/**
 * DS Mobile Menu — Visibility Contract
 *
 * @package DSMobileMenu\Contracts
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Interface for all visibility evaluators.
 *
 * @package DSMobileMenu\Contracts
 * @since   1.0.0
 */
interface VisibilityInterface {

	/**
	 * Determine whether the navigation bar should be rendered on the current request.
	 *
	 * @since  1.0.0
	 * @return bool True to render; false to suppress output.
	 */
	public function should_render(): bool;
}
