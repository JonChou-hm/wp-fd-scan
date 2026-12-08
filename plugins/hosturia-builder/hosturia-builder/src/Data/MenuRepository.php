<?php
/**
 * Navigation menus for the Nav Menu widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Menus as a small two-level tree: [ { title, url, current, children[] } ].
 * The same shape goes to the editor (boot data) and to the widget template,
 * so the editor preview and the page match.
 */
final class MenuRepository {

	private const MAX_ITEMS = 60;

	/**
	 * Menu trees, per request.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private array $trees = array();

	/**
	 * Every menu with its items (editor only).
	 *
	 * @return array<int, array{name: string, items: array<int, array<string, mixed>>}>
	 */
	public function all(): array {
		$menus = array();

		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[ (int) $menu->term_id ] = array(
				'name'  => (string) $menu->name,
				'items' => $this->tree( (int) $menu->term_id ),
			);
		}

		return $menus;
	}

	/**
	 * Items of one menu as a tree (first two levels).
	 *
	 * @param int $menu_id Menu term id.
	 * @return array<int, array<string, mixed>>
	 */
	public function tree( int $menu_id ): array {
		if ( isset( $this->trees[ $menu_id ] ) ) {
			return $this->trees[ $menu_id ];
		}

		$items = $menu_id > 0 ? wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) ) : array();
		$items = is_array( $items ) ? array_slice( $items, 0, self::MAX_ITEMS ) : array();

		$current = untrailingslashit( (string) strtok( home_url( add_query_arg( array() ) ), '?' ) );
		$top     = array();
		$nested  = array();

		foreach ( $items as $item ) {
			$entry = array(
				'title'    => wp_strip_all_tags( (string) $item->title ),
				'url'      => (string) $item->url,
				'current'  => untrailingslashit( (string) $item->url ) === $current,
				'children' => array(),
			);
			if ( 0 === (int) $item->menu_item_parent ) {
				$top[ (int) $item->ID ] = $entry;
			} else {
				$nested[ (int) $item->menu_item_parent ][] = $entry;
			}
		}

		foreach ( $nested as $parent => $children ) {
			if ( isset( $top[ $parent ] ) ) {
				$top[ $parent ]['children'] = $children;
			}
		}

		$this->trees[ $menu_id ] = array_values( $top );

		return $this->trees[ $menu_id ];
	}
}
