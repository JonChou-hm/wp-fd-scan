<?php
/**
 * The Attribute Priority list of the Shop / Archive tab against the store's current attributes
 * (docs/redevelopment/PLAN.md Phase 4). resources/js/admin/settings/fields.js mirrors this rule.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Priority list rules.
 */
final class CardPriority {

	/**
	 * Whether cards can show an attribute of this type: a swatch type, or no type ("Select",
	 * WooCommerce's default) while Convert to Images / Buttons is on. Otherwise its card row would be
	 * WooCommerce's plain dropdown, so the Custom list skips it (design of 2026-10-26).
	 * resources/js/admin/settings/fields.js cardTypeState() mirrors this rule.
	 *
	 * @param string $type    Attribute type.
	 * @param bool   $convert Convert to Images or Convert to Buttons is on.
	 * @return bool
	 */
	public static function shows( $type, $convert ) {
		return ( '' !== (string) $type && 'select' !== $type ) || $convert;
	}

	/**
	 * The list as it applies now: saved entries in their order (deleted attributes dropped), then
	 * attributes added since, unticked. Nothing saved yet (fresh installs): every attribute in store
	 * order, colour and image attributes ticked, or the first attribute when there are none.
	 *
	 * Custom product attributes (CustomAttributes) whose name no store attribute has are rows of
	 * their own, `{ attribute_id: 0, custom: key }`, after the store attributes (a colour-like name is
	 * ticked when seeding, as "Automatic" prefers it). Without `$customs` (the storefront, which does
	 * not scan products) saved custom rows are kept as they are and none are added.
	 *
	 * @param array      $saved      [ { attribute_id, enabled, custom? }, … ].
	 * @param array      $attributes StoreAttributes::all().
	 * @param array|null $customs    CustomAttributes::all(), or null to keep the saved custom rows.
	 * @return array [ { attribute_id: int, enabled: bool, custom?: string }, … ].
	 */
	public static function effective( array $saved, array $attributes, ?array $customs = null ) {
		$known = array();
		$slugs = array();
		foreach ( $attributes as $attribute ) {
			$known[ (int) $attribute['id'] ] = $attribute;
			if ( isset( $attribute['slug'] ) ) {
				$slugs[ CustomAttributes::key( $attribute['slug'] ) ] = true;
			}
		}
		$custom = array();
		foreach ( (array) $customs as $item ) {
			if ( ! isset( $slugs[ $item['key'] ] ) ) {
				$custom[ $item['key'] ] = $item;
			}
		}

		$out = array();
		foreach ( $saved as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$id  = isset( $item['attribute_id'] ) ? (int) $item['attribute_id'] : 0;
			$key = $id ? '' : ( isset( $item['custom'] ) ? CustomAttributes::key( $item['custom'] ) : '' );
			if ( $id && isset( $known[ $id ] ) && ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array(
					'attribute_id' => $id,
					'enabled'      => ! empty( $item['enabled'] ),
				);
			} elseif ( '' !== $key && ! isset( $slugs[ $key ] ) && ( null === $customs || isset( $custom[ $key ] ) ) && ! isset( $out[ 'custom:' . $key ] ) ) {
				$out[ 'custom:' . $key ] = array(
					'attribute_id' => 0,
					'custom'       => $key,
					'enabled'      => ! empty( $item['enabled'] ),
				);
			}
		}

		$seed = ! $out;
		foreach ( $known as $id => $attribute ) {
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array(
					'attribute_id' => $id,
					'enabled'      => $seed && in_array( $attribute['type'], StoreAttributes::VISUAL_TYPES, true ),
				);
			}
		}
		foreach ( $custom as $key => $item ) {
			if ( ! isset( $out[ 'custom:' . $key ] ) ) {
				$out[ 'custom:' . $key ] = array(
					'attribute_id' => 0,
					'custom'       => $key,
					'enabled'      => $seed && (bool) preg_match( '/colou?r/i', $item['name'] ),
				);
			}
		}
		$out = array_values( $out );

		if ( $seed && $out && ! in_array( true, array_column( $out, 'enabled' ), true ) ) {
			$out[0]['enabled'] = true;
		}
		return $out;
	}
}
