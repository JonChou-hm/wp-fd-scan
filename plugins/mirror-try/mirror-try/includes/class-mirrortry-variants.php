<?php
/**
 * The widget's variants JSON from WooCommerce's variations, without WordPress: the caller passes plain arrays.
 *
 * @package MirrorTry
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every id and option value is a string: the widget drops anything else and matches ids exactly.
 */
final class Mirrortry_Variants {

	/** More entries than this and the product gets no variants (its Try on uses the page's own form). */
	const MAX = 100;

	/**
	 * One entry per purchasable choice.
	 *
	 * A variation that leaves an attribute open ("any size") becomes one entry per value. Those entries carry the
	 * choice in their id ("7?pa_size=xl"), because the widget's add-to-cart event names only the id, and WooCommerce
	 * must be told the value.
	 *
	 * @param array $variations Each: id (int), attributes (name => value slug, '' for any), image (url|null), available (bool).
	 * @param array $attributes Name => array( label, options: slug => label ), in the product's order.
	 * @return array|null The entries, or null past MAX.
	 */
	public static function build( array $variations, array $attributes ) {
		$out = array();
		foreach ( $variations as $v ) {
			$fixed = array();
			$open  = array();
			foreach ( $attributes as $name => $a ) {
				$value = isset( $v['attributes'][ $name ] ) ? (string) $v['attributes'][ $name ] : '';
				if ( '' === $value ) {
					$open[] = $name;
				} else {
					$fixed[ $name ] = $value;
				}
			}
			// Counted before they are built: a few open attributes multiply past any page's memory.
			if ( count( $out ) + self::count_combinations( $open, $attributes ) > self::MAX ) {
				return null;
			}
			foreach ( self::combinations( $open, $attributes ) as $chosen ) {
				$values  = array_merge( $fixed, $chosen );
				$options = array();
				foreach ( $attributes as $name => $a ) {
					$slug             = $values[ $name ];
					$options[ $a['label'] ] = (string) ( isset( $a['options'][ $slug ] ) ? $a['options'][ $slug ] : $slug );
				}
				$entry = array(
					'id'      => self::id( (int) $v['id'], $chosen ),
					'options' => $options,
				);
				if ( ! empty( $v['image'] ) ) {
					$entry['image'] = (string) $v['image'];
				}
				$entry['available'] = (bool) $v['available'];
				$out[]              = $entry;
				if ( count( $out ) > self::MAX ) {
					return null;
				}
			}
		}
		return $out;
	}

	/** A simple product: one entry, no options. */
	public static function simple( $id, $available ) {
		return array(
			array(
				'id'        => (string) (int) $id,
				'options'   => array(),
				'available' => (bool) $available,
			),
		);
	}

	/**
	 * The entry the product's default attributes describe, when they name every attribute.
	 *
	 * @param array $entries    From build().
	 * @param array $defaults   Name => value slug.
	 * @param array $attributes As for build().
	 * @return string|null Its id.
	 */
	public static function selected( array $entries, array $defaults, array $attributes ) {
		$want = array();
		foreach ( $attributes as $name => $a ) {
			if ( empty( $defaults[ $name ] ) ) {
				return null;
			}
			$slug                = (string) $defaults[ $name ];
			$want[ $a['label'] ] = (string) ( isset( $a['options'][ $slug ] ) ? $a['options'][ $slug ] : $slug );
		}
		foreach ( $entries as $e ) {
			if ( $e['options'] === $want ) {
				return $e['id'];
			}
		}
		return null;
	}

	/**
	 * The entry id: the variation id, then the values of its open attributes in the product's order. The cart
	 * script (assets/mirror-try-woo.js) reads it back the same way.
	 */
	public static function id( $variation_id, array $chosen ) {
		$id = (string) $variation_id;
		if ( ! $chosen ) {
			return $id;
		}
		$parts = array();
		foreach ( $chosen as $name => $slug ) {
			$parts[] = rawurlencode( $name ) . '=' . rawurlencode( $slug );
		}
		return $id . '?' . implode( '&', $parts );
	}

	/** How many ways there are to fill the open attributes, stopping once past MAX. */
	private static function count_combinations( array $open, array $attributes ) {
		$n = 1;
		foreach ( $open as $name ) {
			$n *= count( $attributes[ $name ]['options'] );
			if ( $n > self::MAX ) {
				return self::MAX + 1;
			}
		}
		return $n;
	}

	/** Every way to fill the open attributes, each name => slug, in order. */
	private static function combinations( array $open, array $attributes ) {
		$all = array( array() );
		foreach ( $open as $name ) {
			$next = array();
			foreach ( $all as $partial ) {
				foreach ( array_keys( $attributes[ $name ]['options'] ) as $slug ) {
					$next[] = array_merge( $partial, array( $name => (string) $slug ) );
				}
			}
			$all = $next;
		}
		return $all;
	}
}
