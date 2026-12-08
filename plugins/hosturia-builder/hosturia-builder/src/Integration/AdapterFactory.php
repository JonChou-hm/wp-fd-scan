<?php
/**
 * Chooses the theme adapter for the active theme.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Integration;

use Hosturia\Builder\Contracts\ThemeAdapterInterface;

defined( 'ABSPATH' ) || exit;

/**
 * The first adapter that supports the theme wins. Add adapters for specific
 * themes with the hosturia_builder/theme_adapters filter (put them first).
 */
final class AdapterFactory {

	/**
	 * Constructor.
	 *
	 * @param ThemeAdapterInterface[] $adapters Built-in adapters, in order.
	 */
	public function __construct( private readonly array $adapters ) {}

	/**
	 * The adapter for the active theme, or null (theme not supported yet).
	 */
	public function for_current_theme(): ?ThemeAdapterInterface {
		/**
		 * Filter the theme adapters, in order of preference.
		 *
		 * @param ThemeAdapterInterface[] $adapters Adapters.
		 */
		foreach ( (array) apply_filters( 'hosturia_builder/theme_adapters', $this->adapters ) as $adapter ) {
			if ( $adapter instanceof ThemeAdapterInterface && $adapter->supports_current_theme() ) {
				return $adapter;
			}
		}

		return null;
	}
}
