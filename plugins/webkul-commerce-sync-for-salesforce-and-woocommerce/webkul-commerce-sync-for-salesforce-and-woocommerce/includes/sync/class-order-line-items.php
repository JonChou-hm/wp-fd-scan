<?php
/**
 * WooCommerce order line items → Salesforce OrderItem records.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Sync;

use Webkul\SalesforceConnector\Api\Client;
use Webkul\SalesforceConnector\Feeds\Feed;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, updates and removes Order Products for an Order feed.
 */
class Order_Line_Items {

	/**
	 * Product used for a line: the variation itself when variation sync is on, else its parent.
	 *
	 * @param \WC_Order_Item_Product $item Item.
	 * @return \WC_Product|null
	 */
	public static function product_for_item( \WC_Order_Item_Product $item ) {
		$product = $item->get_product();
		if ( $product && $product->is_type( 'variation' ) && ! Product_Sync::variations_enabled() ) {
			$parent  = wc_get_product( $product->get_parent_id() );
			$product = $parent ?: $product;
		}

		/**
		 * Filter the product a line item is linked to in Salesforce.
		 *
		 * @since 1.0.0
		 * @param \WC_Product|null       $product Product.
		 * @param \WC_Order_Item_Product $item    Item.
		 */
		$product = apply_filters( 'wksfc_line_item_product', $product, $item );
		return $product instanceof \WC_Product ? $product : null;
	}

	/**
	 * Sync items.
	 *
	 * @param Client    $client       Client.
	 * @param Feed      $feed         Feed.
	 * @param \WC_Order $order        Order.
	 * @param string    $sf_order_id  Salesforce Order id.
	 * @param string    $pricebook_id Order price book.
	 * @param string    $parent_field Lookup field on the line object (OrderId).
	 * @param string    $line_object  Line object (OrderItem).
	 * @return array{created:int,updated:int,deleted:int,errors:string[]}
	 */
	public function sync( Client $client, Feed $feed, \WC_Order $order, $sf_order_id, $pricebook_id, $parent_field = 'OrderId', $line_object = 'OrderItem' ) {
		$summary  = array(
			'created' => 0,
			'updated' => 0,
			'deleted' => 0,
			'errors'  => array(),
		);
		$account  = $client->account();
		$map      = wksfc()->object_map();
		$wc_type  = 'OrderItem' === $line_object ? 'order_line' : 'line:' . substr( $line_object, 0, 24 );
		$items    = $order->get_items( 'line_item' );
		$existing = $map->for_feed_type( $account->id, $feed->id, $wc_type, array_keys( $items ) );
		$new      = array();

		foreach ( $items as $item_id => $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$qty   = (float) $item->get_quantity() - abs( (float) $order->get_qty_refunded_for_item( $item_id ) );
			$price = $item->get_quantity() ? (float) $item->get_subtotal() / (float) $item->get_quantity() : 0.0;
			$data  = array(
				'Quantity'    => max( $qty, 0 ) ?: (float) $item->get_quantity(),
				'UnitPrice'   => round( $price, 2 ),
				'Description' => wp_html_excerpt( $item->get_name(), 255 ),
			);

			/**
			 * Filter an Order Product (or Opportunity Product) payload.
			 *
			 * @since 1.0.0
			 * @param array                  $data        Fields.
			 * @param \WC_Order_Item_Product $item        Item.
			 * @param Feed                   $feed        Feed.
			 * @param string                 $line_object OrderItem|OpportunityLineItem.
			 */
			$data = (array) apply_filters( 'wksfc_order_line_item_data', $data, $item, $feed, $line_object );

			if ( isset( $existing[ $item_id ] ) && '' !== $existing[ $item_id ]->sf_id ) {
				$result = $client->update( $line_object, $existing[ $item_id ]->sf_id, $data );
				if ( is_wp_error( $result ) ) {
					$summary['errors'][] = $item->get_name() . ': ' . $result->get_error_message();
				} else {
					++$summary['updated'];
				}
				continue;
			}

			$product = self::product_for_item( $item );
			if ( ! $product ) {
				/* translators: %s: item name. */
				$summary['errors'][] = sprintf( __( '%s: product no longer exists in WooCommerce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $item->get_name() );
				continue;
			}
			$pbe = wksfc()->product_sync()->ensure_pricebook_entry( $client, $product, $pricebook_id, $price );
			if ( is_wp_error( $pbe ) ) {
				$summary['errors'][] = $item->get_name() . ': ' . $pbe->get_error_message();
				continue;
			}
			$new[ $item_id ] = array_merge(
				array( 'attributes' => array( 'type' => $line_object ) ),
				$data,
				array(
					$parent_field      => $sf_order_id,
					'PricebookEntryId' => $pbe,
				)
			);
		}

		foreach ( array_chunk( $new, 200, true ) as $chunk ) {
			$result = $client->create_many( array_values( $chunk ), false );
			if ( is_wp_error( $result ) ) {
				$summary['errors'][] = $result->get_error_message();
				continue;
			}
			$ids = array_keys( $chunk );
			foreach ( array_values( (array) $result ) as $i => $row ) {
				$item_id = $ids[ $i ] ?? 0;
				if ( ! empty( $row['success'] ) ) {
					++$summary['created'];
					$map->set(
						array(
							'account_id' => $account->id,
							'feed_id'    => $feed->id,
							'wc_type'    => $wc_type,
							'wc_id'      => $item_id,
							'sf_object'  => $line_object,
							'sf_id'      => (string) $row['id'],
						)
					);
				} else {
					$msg                 = implode( '; ', array_map( static fn( $e ) => ( $e['statusCode'] ?? '' ) . ': ' . ( $e['message'] ?? '' ), (array) ( $row['errors'] ?? array() ) ) );
					$summary['errors'][] = ( isset( $items[ $item_id ] ) ? $items[ $item_id ]->get_name() . ': ' : '' ) . $msg;
				}
			}
		}

		// Remove lines deleted from the WooCommerce order.
		foreach ( $existing as $item_id => $row ) {
			if ( ! isset( $items[ $item_id ] ) && '' !== $row->sf_id ) {
				$result = $client->delete( $line_object, $row->sf_id );
				if ( ! is_wp_error( $result ) ) {
					++$summary['deleted'];
				}
				$map->delete( $account->id, $feed->id, $wc_type, $item_id );
			}
		}
		return $summary;
	}
}
