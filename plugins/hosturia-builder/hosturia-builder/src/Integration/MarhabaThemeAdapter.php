<?php
/**
 * Headers and footers for themes that call the builder directly (Marhaba Hosturia).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Integration;

use Hosturia\Builder\Contracts\ThemeAdapterInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Themes that declare add_theme_support( 'hosturia-builder' ) call
 * hosturia_builder_render_location( 'header' ) themselves, so there is
 * nothing to hook: this is the most reliable and fastest integration.
 */
final class MarhabaThemeAdapter implements ThemeAdapterInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'native';
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_current_theme(): bool {
		return current_theme_supports( 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {}
}
