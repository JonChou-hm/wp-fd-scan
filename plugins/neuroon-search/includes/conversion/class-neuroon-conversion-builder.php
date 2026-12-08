<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-product-options.php';
require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-product-combinations.php';
require_once NEUROON_PLUGIN_DIR . 'includes/widget/class-neuroon-widget-source.php';

class Neuroon_Conversion_Builder {

	public static function build( $order, $clicks ) {
		$conversions = array();
		$seen        = array();
		$unmatched   = array();

		foreach ( $order->get_items() as $item ) {
			$product_id   = (string) $item->get_product_id();
			$variation_id = (string) $item->get_variation_id();

			$matched_id = null;
			if ( $variation_id !== '0' && $variation_id !== '' && isset( $clicks[ $variation_id ] ) ) {
				$matched_id = $variation_id;
			} elseif ( isset( $clicks[ $product_id ] ) ) {
				$matched_id = $product_id;
			}

			if ( $matched_id && Neuroon_Click_Attribution_Codec::is_valid_search_log_id( $clicks[ $matched_id ] ) ) {
				Neuroon_Conversion_Logger::debug( 'Item matched', array( 'product_id' => $product_id, 'matched_id' => $matched_id, 'search_log_id' => $clicks[ $matched_id ] ) );
				$dedup_key = $matched_id . ':' . $clicks[ $matched_id ];
				if ( isset( $seen[ $dedup_key ] ) ) {
					$idx = $seen[ $dedup_key ];
					$conversions[ $idx ]['quantity']  += (int) $item->get_quantity();
					$conversions[ $idx ]['lineTotal'] += (float) $item->get_total();
					continue;
				}
				$seen[ $dedup_key ] = count( $conversions );

				$conversions[] = array(
					'productId'   => $matched_id,
					'variantExternalId' => self::variant_external_id( $item ),
					'searchLogId' => sanitize_text_field( $clicks[ $matched_id ] ),
					'quantity'    => (int) $item->get_quantity(),
					'lineTotal'   => (float) $item->get_total(),
				);
				continue;
			}

			if ( $variation_id !== '0' && $variation_id !== '' ) {
				$unmatched[] = array(
					'item'         => $item,
					'variation_id' => $variation_id,
				);
			}
		}

		if ( ! empty( $unmatched ) && apply_filters( 'neuroon_conversion_variation_sibling_match', true ) ) {
			self::match_siblings( $clicks, $unmatched, $conversions, $seen );
		}

		return array_map( array( __CLASS__, 'drop_empty_variant' ), $conversions );
	}

	private static function match_siblings( $clicks, $unmatched, &$conversions, &$seen ) {
		$clicks_by_parent = self::group_clicks_by_parent( $clicks );
		if ( empty( $clicks_by_parent ) ) {
			return;
		}

		foreach ( $unmatched as $entry ) {
			$item         = $entry['item'];
			$variation_id = $entry['variation_id'];
			$parent_id    = self::resolve_variation_parent( $variation_id );

			if ( ! $parent_id || ! isset( $clicks_by_parent[ $parent_id ] ) ) {
				continue;
			}

			$candidates = array();
			foreach ( $clicks_by_parent[ $parent_id ] as $sibling_variation_id => $search_log_id ) {
				if ( (string) $sibling_variation_id === $variation_id ) {
					continue;
				}
				if ( Neuroon_Click_Attribution_Codec::is_valid_search_log_id( $search_log_id ) ) {
					$candidates[ $search_log_id ] = true;
				}
			}

			if ( empty( $candidates ) ) {
				continue;
			}

			$distinct = array_keys( $candidates );
			$chosen   = end( $distinct );
			$counter  = count( $distinct ) === 1 ? 'variation_sibling_match' : 'variation_sibling_ambiguous_resolved';

			Neuroon_Conversion_Metrics::increment( $counter );
			Neuroon_Conversion_Logger::debug(
				'Item matched via sibling variation',
				array(
					'variation_id'    => $variation_id,
					'parent_id'       => $parent_id,
					'search_log_id'   => $chosen,
					'candidate_count' => count( $distinct ),
				)
			);

			$dedup_key = 'sibling:' . $parent_id . ':' . $chosen;
			if ( isset( $seen[ $dedup_key ] ) ) {
				$idx = $seen[ $dedup_key ];
				$conversions[ $idx ]['quantity']  += (int) $item->get_quantity();
				$conversions[ $idx ]['lineTotal'] += (float) $item->get_total();
				continue;
			}
			$seen[ $dedup_key ] = count( $conversions );

			$conversions[] = array(
				'productId'   => $parent_id,
				'variantExternalId' => self::variant_external_id( $item ),
				'searchLogId' => sanitize_text_field( $chosen ),
				'quantity'    => (int) $item->get_quantity(),
				'lineTotal'   => (float) $item->get_total(),
			);
		}
	}

	private static function group_clicks_by_parent( $clicks ) {
		$grouped = array();
		foreach ( $clicks as $product_id => $search_log_id ) {
			$parent_id = self::resolve_variation_parent( (string) $product_id );
			if ( ! $parent_id ) {
				continue;
			}
			$grouped[ $parent_id ][ (string) $product_id ] = $search_log_id;
		}
		return $grouped;
	}

	public static function resolve_variation_parent( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->get_type() !== 'variation' ) {
			return null;
		}
		$parent_id = $product->get_parent_id();
		return $parent_id > 0 ? (string) $parent_id : null;
	}

	public static function variant_external_id( $item ) {
		$variation_id = (string) $item->get_variation_id();
		if ( '0' === $variation_id || '' === $variation_id ) {
			return null;
		}

		if ( ! Neuroon_Widget_Source::serves_product_families() ) {
			return $variation_id;
		}

		$attributes = self::line_combination_attributes( $item, (int) $variation_id );

		return null === $attributes ? $variation_id : Neuroon_Product_Combinations::combination_id( (int) $variation_id, $attributes );
	}

	private static function line_combination_attributes( $item, $variation_id ) {
		$variation = wc_get_product( $variation_id );
		$parent    = $variation && Neuroon_Product_Options::has_any_option( $variation ) ? wc_get_product( (int) $variation->get_parent_id() ) : null;
		if ( ! $parent ) {
			return null;
		}

		$attributes = array();
		foreach ( Neuroon_Product_Options::axes_for( $parent ) as $axis ) {
			$value = (string) $item->get_meta( $axis['slug'], true );
			if ( '' === $value ) {
				return null;
			}
			$attributes[ $axis['key'] ] = $value;
		}

		return $attributes;
	}

	public static function drop_empty_variant( $entry ) {
		if ( array_key_exists( 'variantExternalId', $entry ) && null === $entry['variantExternalId'] ) {
			unset( $entry['variantExternalId'] );
		}
		return $entry;
	}

	public static function is_order_countable( $order ) {
		$statuses = apply_filters( 'neuroon_conversion_order_statuses', array( 'processing', 'completed' ) );
		if ( in_array( $order->get_status(), (array) $statuses, true ) ) {
			return true;
		}
		return method_exists( $order, 'is_paid' ) && $order->is_paid();
	}
}
