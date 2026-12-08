<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Fields {

	private static $all = null;

	public static function builtin() {
		return array(
			'title'  => array(
				'label'  => __( 'Product name', 'search-desk' ),
				'weight' => 120,
				'kind'   => 'text',
				'source' => '',
			),
			'sku'    => array(
				'label'  => __( 'SKU', 'search-desk' ),
				'weight' => 110,
				'kind'   => 'code',
				'source' => 'sku',
			),
			'cat'    => array(
				'label'  => __( 'Categories', 'search-desk' ),
				'weight' => 85,
				'kind'   => 'term',
				'source' => 'product_cat',
			),
			'tag'    => array(
				'label'  => __( 'Tags', 'search-desk' ),
				'weight' => 80,
				'kind'   => 'term',
				'source' => 'product_tag',
			),
			'attr'   => array(
				'label'  => __( 'Attributes', 'search-desk' ),
				'weight' => 75,
				'kind'   => 'text',
				'source' => 'attributes',
			),
			'custom' => array(
				'label'  => __( 'Custom fields', 'search-desk' ),
				'weight' => 65,
				'kind'   => 'text',
				'source' => 'custom_fields',
			),
			'short'  => array(
				'label'  => __( 'Short description', 'search-desk' ),
				'weight' => 50,
				'kind'   => 'text',
				'source' => 'short_description',
			),
			'desc'   => array(
				'label'  => __( 'Description', 'search-desk' ),
				'weight' => 40,
				'kind'   => 'text',
				'source' => 'description',
			),
		);
	}

	public static function all() {
		if ( null === self::$all ) {
			$fields = array();
			foreach ( self::builtin() as $key => $field ) {
				unset( $field['source'] );
				$fields[ $key ] = $field;
			}
			$filtered = apply_filters( 'search_desk_fields', $fields );
			$clean    = array();
			foreach ( is_array( $filtered ) ? $filtered : $fields as $key => $field ) {
				if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $key ) || ! is_array( $field ) ) {
					continue;
				}
				$clean[ $key ] = array(
					'label'  => isset( $field['label'] ) && is_string( $field['label'] ) ? $field['label'] : $key,
					'weight' => isset( $field['weight'] ) ? max( 0, min( 200, (int) $field['weight'] ) ) : 50,
					'kind'   => isset( $field['kind'] ) && in_array( $field['kind'], array( 'text', 'code', 'term' ), true ) ? $field['kind'] : 'text',
				);
			}
			self::$all = $clean;
		}
		return self::$all;
	}

	public static function weights( $query = null ) {
		$weights = array();
		$builtin = self::builtin();
		foreach ( self::all() as $key => $field ) {
			if ( isset( $builtin[ $key ] ) && '' !== $builtin[ $key ]['source'] && ! Settings::source( $builtin[ $key ]['source'] ) ) {
				continue;
			}
			$weights[ $key ] = $field['weight'];
		}
		$filtered = apply_filters( 'search_desk_field_weights', $weights, $query );
		$out      = array();
		foreach ( is_array( $filtered ) ? $filtered : $weights as $key => $weight ) {
			if ( isset( $weights[ $key ] ) && (int) $weight > 0 ) {
				$out[ $key ] = min( 200, (int) $weight );
			}
		}
		return $out;
	}

	public static function reset() {
		self::$all = null;
	}
}
