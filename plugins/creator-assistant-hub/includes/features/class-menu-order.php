<?php
/**
 * Order of the entries of the Creator Assistant admin menu.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorts the Creator Assistant submenu by the positions the add-ons declare.
 *
 * Design choices:
 * - Every add-on declares the position of its own entry through the
 *   `creator_assistant_hub_menu_positions` filter, and the Hub only sorts:
 *   the Hub does not need to know its add-ons, and a new add-on places
 *   itself without a release of the Hub. Without this, the order was the
 *   order of registration, and core adds a post type's entry (Planner Pro's
 *   drafts) before any plugin's page.
 * - The Hub page is always first, whatever the filter says: the top-level
 *   menu opens its first entry, and that must be the Hub's configuration.
 * - An entry without a position (an add-on not updated yet) goes after the
 *   declared ones, in the order it was registered: it is never lost.
 */
final class Menu_Order {

	const POSITIONS_FILTER = 'creator_assistant_hub_menu_positions';

	/**
	 * Hooks the sort after every registration of the submenu.
	 *
	 * @return void
	 */
	public static function init(): void {
		// Last priority: core and every add-on add their entries before.
		add_action( 'admin_menu', array( self::class, 'sort' ), PHP_INT_MAX );
	}

	/**
	 * Sorts the entries of the Creator Assistant submenu.
	 *
	 * @return void
	 */
	public static function sort(): void {
		global $submenu;

		$parent = Settings::MENU_SLUG;

		if ( ! isset( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
			return;
		}

		/**
		 * Filters the position of each entry of the Creator Assistant menu.
		 *
		 * Lower comes first. Add-ons use steps of 10 (Planner 20, its drafts
		 * 30, Search 40, Search Pro's Analytics 50, Knowledge 60, Categories
		 * 70) so an entry can go between two others. The Hub page is always
		 * first.
		 *
		 * @param array<string, int> $positions Menu slug => position.
		 */
		$positions = apply_filters( 'creator_assistant_hub_menu_positions', array() );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- sorting core's menu global is the only way to order the entries other plugins register.
		$submenu[ $parent ] = self::order( array_values( $submenu[ $parent ] ), $positions );
	}

	/**
	 * Orders submenu entries: the Hub page first, then the declared positions
	 * from lowest, then the entries without a position. Ties keep the order of
	 * registration.
	 *
	 * @param array<int|string, mixed> $entries   Submenu entries, as add_submenu_page()
	 *                                            stores them; core's global, so any value.
	 * @param mixed                    $positions The filter's result: menu slug =>
	 *                                            position. A filter can return
	 *                                            anything: a value that is not an
	 *                                            array, or a position that is not an
	 *                                            integer, is ignored.
	 *
	 * @return array<int, mixed>
	 */
	private static function order( array $entries, $positions ): array {
		$positions = is_array( $positions ) ? $positions : array();
		$ranked    = array();

		foreach ( $entries as $index => $entry ) {
			$slug = is_array( $entry ) && isset( $entry[2] ) ? (string) $entry[2] : '';

			if ( Settings::MENU_SLUG === $slug ) {
				$rank = PHP_INT_MIN;
			} elseif ( isset( $positions[ $slug ] ) && is_int( $positions[ $slug ] ) ) {
				$rank = $positions[ $slug ];
			} else {
				$rank = PHP_INT_MAX;
			}

			$ranked[] = array( $rank, $index, $entry );
		}

		usort(
			$ranked,
			static function ( array $a, array $b ): int {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);

		return array_column( $ranked, 2 );
	}
}
