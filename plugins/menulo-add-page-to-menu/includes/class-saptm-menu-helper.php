<?php
/**
 * Default menu helper for the free plugin (pages only).
 *
 * @package AddPageToMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the default menu and adds published pages to it.
 */
class SAPTM_Menu_Helper {

	/**
	 * Theme menu locations checked in order.
	 *
	 * @var array<int, string>
	 */
	private const THEME_LOCATIONS = array(
		'primary',
		'menu-1',
		'main',
		'header',
		'navigation',
	);

	/**
	 * Get the default menu ID used by the free plugin.
	 *
	 * @return int Menu term ID or 0 when no menus exist.
	 */
	public static function get_default_menu_id(): int {
		$menu_id = self::get_theme_location_menu_id();

		if ( $menu_id > 0 ) {
			return $menu_id;
		}

		$menus = wp_get_nav_menus();

		if ( ! empty( $menus ) && isset( $menus[0]->term_id ) ) {
			return (int) $menus[0]->term_id;
		}

		return 0;
	}

	/**
	 * Whether the site has at least one navigation menu.
	 *
	 * @return bool
	 */
	public static function has_menus(): bool {
		return ! empty( wp_get_nav_menus() );
	}

	/**
	 * Get menu ID assigned to a common theme location.
	 *
	 * @return int
	 */
	private static function get_theme_location_menu_id(): int {
		$locations = get_nav_menu_locations();

		if ( empty( $locations ) || ! is_array( $locations ) ) {
			return 0;
		}

		foreach ( self::THEME_LOCATIONS as $location ) {
			if ( ! empty( $locations[ $location ] ) ) {
				return (int) $locations[ $location ];
			}
		}

		$first_assigned = reset( $locations );

		return $first_assigned ? (int) $first_assigned : 0;
	}

	/**
	 * Get human-readable menu name.
	 *
	 * @param int $menu_id Menu term ID.
	 * @return string
	 */
	public static function get_menu_name( int $menu_id ): string {
		$menu = wp_get_nav_menu_object( $menu_id );

		if ( ! $menu || is_wp_error( $menu ) ) {
			return '';
		}

		return (string) $menu->name;
	}

	/**
	 * Add a published page to the default menu at the end.
	 *
	 * @param int $page_id Page ID.
	 * @return int|\WP_Error Menu item ID on success.
	 */
	public static function add_page_to_default_menu( int $page_id ) {
		$page = get_post( $page_id );

		if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return new WP_Error( 'saptm_invalid_page', __( 'This page cannot be added to a menu.', 'menulo-add-page-to-menu' ) );
		}

		$menu_id = self::get_default_menu_id();

		if ( $menu_id <= 0 ) {
			return new WP_Error( 'saptm_no_menu', __( 'No menus found. Create one under Appearance → Menus first.', 'menulo-add-page-to-menu' ) );
		}

		if ( self::page_exists_in_menu( $page_id, $menu_id ) ) {
			return new WP_Error( 'saptm_duplicate', __( 'This page is already in the selected menu.', 'menulo-add-page-to-menu' ) );
		}

		return wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-object-id' => $page_id,
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-title'     => $page->post_title,
				'menu-item-status'    => 'publish',
			)
		);
	}

	/**
	 * Check whether a page is already linked in a menu.
	 *
	 * @param int $page_id Page ID.
	 * @param int $menu_id Menu term ID.
	 * @return bool
	 */
	public static function page_exists_in_menu( int $page_id, int $menu_id ): bool {
		$items = wp_get_nav_menu_items( $menu_id );

		if ( ! is_array( $items ) ) {
			return false;
		}

		foreach ( $items as $item ) {
			if ( 'page' === $item->object && (int) $page_id === (int) $item->object_id ) {
				return true;
			}
		}

		return false;
	}
}
