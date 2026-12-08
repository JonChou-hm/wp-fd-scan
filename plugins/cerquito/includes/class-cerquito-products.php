<?php
/**
 * Products produced by Cerquito: tagging, the admin badge, and the order JSON the plugin sends.
 *
 * A product (or variation) published by Cerquito carries a SKU of the form
 * CQ-<template>-<color>-<size>-<designId>. This class copies that SKU into the product meta
 * `_cerquito_sku` (so the tag survives a seller editing the visible SKU), marks those products in
 * the admin product list, and decides which orders concern Cerquito at all: an order with no
 * Cerquito product is never sent anywhere.
 *
 * @package Cerquito_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cerquito_Products {

	const META_SKU = '_cerquito_sku';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'tag_product' ), 20, 1 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'tag_product' ), 20, 1 );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'tag_product' ), 20, 1 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'tag_product' ), 20, 1 );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'product_columns' ), 20, 1 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'product_column' ), 10, 2 );
	}

	/**
	 * Is this a SKU of the Cerquito scheme (CQ-template-COLOR-SIZE-designid)?
	 *
	 * @param mixed $sku SKU text.
	 * @return bool
	 */
	public static function is_cerquito_sku( $sku ) {
		return is_string( $sku ) && 1 === preg_match( '/^CQ-[a-z0-9]+(?:_[a-z0-9]+)*-[A-Z0-9]{2,6}-[A-Z0-9.]{1,12}-[a-z0-9]{6,32}$/', $sku );
	}

	/**
	 * Copy a Cerquito SKU into the `_cerquito_sku` meta (a variation also tags its parent).
	 *
	 * @param int $product_id Product or variation id.
	 */
	public static function tag_product( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}
		$sku = (string) $product->get_sku();
		if ( ! self::is_cerquito_sku( $sku ) ) {
			return;
		}
		if ( (string) $product->get_meta( self::META_SKU ) !== $sku ) {
			$product->update_meta_data( self::META_SKU, $sku );
			$product->save_meta_data();
		}
		if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent && '' === (string) $parent->get_meta( self::META_SKU ) ) {
				$parent->update_meta_data( self::META_SKU, $sku );
				$parent->save_meta_data();
			}
		}
	}

	/**
	 * Is this product produced by Cerquito?
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function is_cerquito_product( $product ) {
		if ( ! $product ) {
			return false;
		}
		return self::is_cerquito_sku( (string) $product->get_meta( self::META_SKU ) ) || self::is_cerquito_sku( (string) $product->get_sku() );
	}

	/**
	 * The Cerquito SKU of an order line, or the plain SKU, or an empty string.
	 *
	 * @param WC_Order_Item_Product $item Order line.
	 * @return string
	 */
	public static function line_sku( $item ) {
		$product = $item->get_product();
		if ( ! $product ) {
			return '';
		}
		$sku = (string) $product->get_sku();
		if ( ! self::is_cerquito_sku( $sku ) ) {
			$meta = (string) $product->get_meta( self::META_SKU );
			if ( self::is_cerquito_sku( $meta ) ) {
				$sku = $meta;
			}
		}
		return $sku;
	}

	/**
	 * Does this order contain at least one Cerquito product?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function order_has_cerquito_items( $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( self::is_cerquito_sku( self::line_sku( $item ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * GMT timestamp text as WooCommerce REST writes it (no zone, always UTC).
	 *
	 * @param WC_DateTime|null $date Date.
	 * @return string|null
	 */
	private static function gmt( $date ) {
		return $date ? gmdate( 'Y-m-d\TH:i:s', $date->getTimestamp() ) : null;
	}

	/**
	 * The order in the shape of a WooCommerce REST v3 order, reduced to what Cerquito needs:
	 * no product names, no customer note, no line-item meta (personalisation text), no coupon codes.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_payload( $order ) {
		$lines = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			$qty     = (int) $item->get_quantity();
			$lines[] = array(
				'id'           => (int) $item_id,
				'product_id'   => (int) $item->get_product_id(),
				'variation_id' => (int) $item->get_variation_id(),
				'quantity'     => $qty,
				'sku'          => self::line_sku( $item ),
				'price'        => (float) wc_format_decimal( $order->get_item_subtotal( $item, false, false ), 2 ),
				'subtotal'     => wc_format_decimal( $item->get_subtotal(), 2 ),
				'total'        => wc_format_decimal( $item->get_total(), 2 ),
			);
		}

		$refunds = array();
		foreach ( $order->get_refunds() as $refund ) {
			$refunds[] = array(
				'id'    => (int) $refund->get_id(),
				'total' => '-' . wc_format_decimal( $refund->get_amount(), 2 ),
			);
		}

		$meta = array();
		foreach ( array( '_cerquito_tracking_number', '_cerquito_carrier', Cerquito_Test_Orders::META ) as $key ) {
			$value = $order->get_meta( $key );
			if ( is_string( $value ) && '' !== $value ) {
				$meta[] = array(
					'key'   => $key,
					'value' => $value,
				);
			}
		}

		return array(
			'id'                   => (int) $order->get_id(),
			'number'               => (string) $order->get_order_number(),
			'status'               => $order->get_status(),
			'currency'             => $order->get_currency(),
			'date_created_gmt'     => self::gmt( $order->get_date_created() ),
			'date_modified_gmt'    => self::gmt( $order->get_date_modified() ),
			'date_paid_gmt'        => self::gmt( $order->get_date_paid() ),
			'total'                => wc_format_decimal( $order->get_total(), 2 ),
			'total_tax'            => wc_format_decimal( $order->get_total_tax(), 2 ),
			'shipping_total'       => wc_format_decimal( $order->get_shipping_total(), 2 ),
			'discount_total'       => wc_format_decimal( $order->get_total_discount(), 2 ),
			'payment_method'       => $order->get_payment_method(),
			'payment_method_title' => $order->get_payment_method_title(),
			'billing'              => array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $order->get_billing_company(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
				'city'       => $order->get_billing_city(),
				'state'      => $order->get_billing_state(),
				'postcode'   => $order->get_billing_postcode(),
				'country'    => $order->get_billing_country(),
				'email'      => $order->get_billing_email(),
				'phone'      => $order->get_billing_phone(),
			),
			'shipping'             => array(
				'first_name' => $order->get_shipping_first_name(),
				'last_name'  => $order->get_shipping_last_name(),
				'company'    => $order->get_shipping_company(),
				'address_1'  => $order->get_shipping_address_1(),
				'address_2'  => $order->get_shipping_address_2(),
				'city'       => $order->get_shipping_city(),
				'state'      => $order->get_shipping_state(),
				'postcode'   => $order->get_shipping_postcode(),
				'country'    => $order->get_shipping_country(),
				'phone'      => method_exists( $order, 'get_shipping_phone' ) ? $order->get_shipping_phone() : '',
			),
			'line_items'           => $lines,
			'refunds'              => $refunds,
			'meta_data'            => $meta,
		);
	}

	/**
	 * Add the Cerquito column to the product list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function product_columns( $columns ) {
		$columns['cerquito'] = esc_html__( 'Cerquito', 'cerquito' );
		return $columns;
	}

	/**
	 * Print the badge for a Cerquito product.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Product id.
	 */
	public static function product_column( $column, $post_id ) {
		if ( 'cerquito' !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( $product && self::is_cerquito_product( $product ) ) {
			echo '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#eef7ee;color:#1d6b2f;font-size:12px;white-space:nowrap">' . esc_html__( 'Produced by Cerquito', 'cerquito' ) . '</span>';
		} else {
			echo '<span aria-hidden="true">&mdash;</span>';
		}
	}
}
