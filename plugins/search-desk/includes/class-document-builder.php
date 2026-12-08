<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Document_Builder {

	const MAX_DESC_WORDS  = 200;
	const MAX_SHORT_WORDS = 200;
	const MAX_LIST        = 200;

	public static function build( $product, $lang = 'default' ) {
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() ) {
			return null;
		}
		if ( '' !== (string) $product->get_post_password() && ! apply_filters( 'search_desk_index_password_protected', false ) ) {
			return null;
		}
		$id     = $product->get_id();
		$fields = array(
			'title'          => self::words( $product->get_name() ),
			'sku'            => '',
			'codes'          => array(),
			'variation_skus' => array(),
			'cat'            => array(),
			'tag'            => array(),
			'attr'           => '',
			'custom'         => '',
			'short'          => '',
			'desc'           => '',
		);

		$skus = array();
		if ( Settings::source( 'sku' ) ) {
			$skus[] = (string) $product->get_sku();
		}
		$attr = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}
			if ( $attribute->is_taxonomy() ) {
				$names = wc_get_product_terms( $id, $attribute->get_name(), array( 'fields' => 'names' ) );
				$attr  = array_merge( $attr, is_array( $names ) ? $names : array() );
			} else {
				$attr = array_merge( $attr, (array) $attribute->get_options() );
			}
		}
		if ( $product->is_type( 'variable' ) ) {
			foreach ( array_slice( $product->get_children(), 0, self::MAX_LIST ) as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation || 'publish' !== $variation->get_status() ) {
					continue;
				}
				$sku = (string) $variation->get_sku();
				if ( '' !== $sku && Settings::source( 'sku' ) ) {
					$skus[] = $sku;
					$fields['variation_skus'][ self::code( $sku ) ] = (int) $child_id;
				}
				foreach ( $variation->get_attributes() as $taxonomy => $value ) {
					$taxonomy = 0 === strpos( (string) $taxonomy, 'pa_' ) ? (string) $taxonomy : wc_attribute_taxonomy_name( (string) $taxonomy );
					$term     = taxonomy_exists( $taxonomy ) && is_string( $value ) && '' !== $value ? get_term_by( 'slug', $value, $taxonomy ) : false;
					$attr[]   = $term instanceof \WP_Term ? $term->name : $value;
				}
			}
		}
		$skus = array_values(
			array_unique(
				array_filter(
					$skus,
					static function ( $sku ) {
						return '' !== $sku;
					}
				)
			)
		);
		if ( ! empty( $skus ) ) {
			$fields['sku']   = self::words( implode( ' ', $skus ) );
			$fields['codes'] = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'code' ), $skus ) ) ) );
		}
		if ( Settings::source( 'attributes' ) ) {
			$fields['attr'] = self::words( implode( ' ', array_slice( array_unique( array_map( 'strval', array_filter( $attr, 'is_scalar' ) ) ), 0, self::MAX_LIST ) ) );
		}
		if ( Settings::source( 'product_cat' ) ) {
			$fields['cat'] = array_map( 'intval', $product->get_category_ids() );
		}
		if ( Settings::source( 'product_tag' ) ) {
			$fields['tag'] = array_map( 'intval', $product->get_tag_ids() );
		}
		if ( Settings::source( 'custom_fields' ) ) {
			$fields['custom'] = self::words( implode( ' ', self::custom_values( $id ) ) );
		}
		if ( Settings::source( 'short_description' ) ) {
			$fields['short'] = self::words( $product->get_short_description(), self::MAX_SHORT_WORDS, true );
		}
		if ( Settings::source( 'description' ) ) {
			$fields['desc'] = self::words( $product->get_description(), self::MAX_DESC_WORDS, true );
		}

		$filtered = apply_filters( 'search_desk_document_fields', $fields, $product, $lang );
		return is_array( $filtered ) ? $filtered : $fields;
	}

	public static function words( $text, $max = 0, $unique = false ) {
		$words = Text::index_words( is_scalar( $text ) ? (string) $text : '', $unique ? 0 : $max );
		if ( $unique ) {
			$words = array_values( array_unique( $words ) );
			if ( $max > 0 ) {
				$words = array_slice( $words, 0, $max );
			}
		}
		return implode( ' ', $words );
	}

	public static function code( $sku ) {
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', Text::normalize( $sku ), -1, PREG_SPLIT_NO_EMPTY );
		return Text::cut( implode( '', is_array( $parts ) ? $parts : array() ), Text::MAX_TOKEN_CHARS );
	}

	private static function custom_values( $id ) {
		$out = array();
		foreach ( (array) Settings::get( 'custom_field_keys' ) as $key ) {
			foreach ( (array) get_post_meta( $id, (string) $key, false ) as $value ) {
				if ( is_array( $value ) ) {
					array_walk_recursive(
						$value,
						static function ( $v ) use ( &$out ) {
							if ( is_scalar( $v ) && count( $out ) < 100 ) {
								$out[] = Text::cut( (string) $v, 500 );
							}
						}
					);
				} elseif ( is_scalar( $value ) && count( $out ) < 100 ) {
					$out[] = Text::cut( (string) $value, 500 );
				}
			}
		}
		return $out;
	}
}
