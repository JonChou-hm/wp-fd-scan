<?php
/**
 * Custom product attributes: the ones added on a product itself (Product data › Attributes › "Add
 * new"), not under Products › Attributes. They have no taxonomy, no id and no swatch type, so the
 * Attribute Priority list knows them by name: a product's own attribute counts as the store
 * attribute of the same name (sanitize_title(), as WooCommerce keys them), and names no store
 * attribute has get rows of their own (CardPriority).
 *
 * The list reads every product's attribute list once and is cached until a product changes.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product-level attribute names.
 */
final class CustomAttributes {

	/**
	 * Transient holding the list.
	 */
	const CACHE = 'ssw_custom_attributes';

	/**
	 * The list for this request.
	 *
	 * @var array[]|null
	 */
	private static $list = null;

	/**
	 * Forget the list whenever products change.
	 */
	public static function init() {
		foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_delete_product', 'woocommerce_trash_product' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ) );
		}
	}

	/**
	 * Forget the cached list.
	 */
	public static function flush() {
		self::$list = null;
		delete_transient( self::CACHE );
	}

	/**
	 * Custom attributes used for variations, by how many products use them, then by name.
	 *
	 * @return array[] { key, name, products }.
	 */
	public static function all() {
		if ( null !== self::$list ) {
			return self::$list;
		}
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			self::$list = $cached;
			return $cached;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of every product's attribute list, cached above.
		$rows  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' )",
				'_product_attributes',
				'product'
			)
		);
		$found = array();
		foreach ( $rows as $row ) {
			$attributes = maybe_unserialize( $row );
			if ( ! is_array( $attributes ) ) {
				continue;
			}
			$seen = array();
			foreach ( $attributes as $attribute ) {
				if ( ! is_array( $attribute ) || ! empty( $attribute['is_taxonomy'] ) || empty( $attribute['is_variation'] ) || ! isset( $attribute['name'] ) ) {
					continue;
				}
				$name = trim( (string) $attribute['name'] );
				$key  = self::key( $name );
				if ( '' === $key || isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				if ( ! isset( $found[ $key ] ) ) {
					$found[ $key ] = array(
						'key'      => $key,
						'name'     => $name,
						'products' => 0,
					);
				}
				++$found[ $key ]['products'];
			}
		}
		$list = array_values( $found );
		usort(
			$list,
			static function ( $a, $b ) {
				return $a['products'] === $b['products'] ? strcasecmp( $a['name'], $b['name'] ) : $b['products'] - $a['products'];
			}
		);
		set_transient( self::CACHE, $list, DAY_IN_SECONDS );
		self::$list = $list;
		return $list;
	}

	/**
	 * Key of a custom attribute name, the same WooCommerce keys a product's attributes by.
	 *
	 * @param string $name Attribute name.
	 * @return string
	 */
	public static function key( $name ) {
		return sanitize_title( (string) $name );
	}
}
