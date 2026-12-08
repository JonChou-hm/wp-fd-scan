<?php
/**
 * Stable priority sorting.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PHP's sort functions are only stable from PHP 8.0. Tabs, sections and
 * fields often share a priority, so on PHP 7 a plain uasort() could show
 * them in a different order on every page load. This keeps registration
 * order for equal priorities on every PHP version.
 */
final class Sort {

	/**
	 * Sort by `priority` (array key or object property), lowest first,
	 * keeping keys and the original order of equal priorities.
	 *
	 * @param array $items Items: arrays with a 'priority' key, or objects with a $priority property.
	 * @return array
	 */
	public static function by_priority( array $items ): array {

		$decorated = array();
		$i         = 0;
		foreach ( $items as $key => $item ) {
			$priority          = is_object( $item ) ? (int) $item->priority : (int) ( $item['priority'] ?? 10 );
			$decorated[ $key ] = array( $priority, $i++, $item );
		}

		uasort(
			$decorated,
			static function ( array $a, array $b ): int {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);

		return array_map(
			static function ( array $d ) {
				return $d[2];
			},
			$decorated
		);
	}
}
