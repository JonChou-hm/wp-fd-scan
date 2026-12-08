<?php
/**
 * Nav menu duplication.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DuplicateMenu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates a new nav menu with the same items (and parent/child structure)
 * as an existing one.
 */
final class MenuDuplicator {

	/**
	 * Duplicate a nav menu.
	 *
	 * Items are recreated one at a time (there's no WordPress function to
	 * copy a menu item directly) and given to the new menu in their
	 * original order. `wp_get_nav_menu_items()` always returns a parent
	 * before its children, so by the time a child item is processed, its
	 * parent's *new* id is already known and can be included in the same
	 * `wp_update_nav_menu_item()` call -- no need for the reference
	 * plugin's own two-pass "create, then re-parent" approach.
	 *
	 * @param int    $source_id Menu id to duplicate.
	 * @param string $new_name  Name for the new menu.
	 * @return int|false The new menu's id, or false on failure.
	 */
	public static function duplicate( int $source_id, string $new_name ) {

		if ( $source_id < 1 || '' === trim( $new_name ) ) {
			return false;
		}

		$source_items = wp_get_nav_menu_items( $source_id );

		if ( false === $source_items ) {
			return false;
		}

		$new_menu_id = wp_create_nav_menu( $new_name );

		if ( is_wp_error( $new_menu_id ) || ! $new_menu_id ) {
			return false;
		}

		$id_map   = array();
		$position = 1;

		foreach ( $source_items as $menu_item ) {

			$args = array(
				'menu-item-object-id'   => $menu_item->object_id,
				'menu-item-object'      => $menu_item->object,
				'menu-item-position'    => $position,
				'menu-item-type'        => $menu_item->type,
				'menu-item-title'       => $menu_item->title,
				'menu-item-url'         => $menu_item->url,
				'menu-item-description' => $menu_item->description,
				'menu-item-attr-title'  => $menu_item->attr_title,
				'menu-item-target'      => $menu_item->target,
				'menu-item-classes'     => implode( ' ', $menu_item->classes ),
				'menu-item-xfn'         => $menu_item->xfn,
				'menu-item-status'      => $menu_item->post_status,
			);

			if ( $menu_item->menu_item_parent && isset( $id_map[ $menu_item->menu_item_parent ] ) ) {
				$args['menu-item-parent-id'] = $id_map[ $menu_item->menu_item_parent ];
			}

			$new_item_id = wp_update_nav_menu_item( $new_menu_id, 0, $args );

			if ( is_wp_error( $new_item_id ) ) {
				continue;
			}

			$id_map[ $menu_item->db_id ] = $new_item_id;
			++$position;

			/**
			 * Fires after one menu item has been copied into the duplicate menu.
			 *
			 * @since 2.0.0
			 *
			 * @param \WP_Post $menu_item   The original menu item.
			 * @param int      $new_item_id The copy's new menu item id.
			 * @param int      $new_menu_id The new menu's id.
			 */
			do_action( 'aiou_duplicate_menu_item_copied', $menu_item, $new_item_id, $new_menu_id );
		}

		return $new_menu_id;
	}
}
