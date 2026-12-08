<?php
/**
 * Catalogue of WooCommerce data sources available for mapping and filters.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Sources are keyed strings resolved against a Context.
 * Extensions add sources with the `wksfc_field_sources` filter:
 *
 *     add_filter( 'wksfc_field_sources', function ( $sources ) {
 *         $sources['my_key'] = array(
 *             'label'    => 'My value',
 *             'group'    => 'order',          // group id (see groups()).
 *             'entity'   => 'order',          // order|customer|product – entity the source needs.
 *             'callback' => function ( Context $c ) { return ...; },
 *         );
 *         return $sources;
 *     } );
 */
class Field_Sources {

	/**
	 * Resolved catalogue.
	 *
	 * @var array|null
	 */
	private $sources = null;

	/**
	 * Group labels.
	 *
	 * @return array<string,string>
	 */
	public function groups() {
		/**
		 * Filter source group labels.
		 *
		 * @since 1.0.0
		 * @param array<string,string> $groups Group id => label.
		 */
		return (array) apply_filters(
			'wksfc_field_source_groups',
			array(
				'order'    => __( 'Order', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'totals'   => __( 'Order totals', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'billing'  => __( 'Billing address', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'shipping' => __( 'Shipping address', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'customer' => __( 'Customer', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'items'    => __( 'Order items (summary)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'item'     => __( 'Line item (per line item feeds)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'product'  => __( 'Product of the line item', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			)
		);
	}

	/**
	 * All sources.
	 *
	 * @return array<string,array>
	 */
	public function all() {
		if ( null !== $this->sources ) {
			return $this->sources;
		}
		$s = array();

		$order = static function ( $cb ) {
			return static function ( Context $c ) use ( $cb ) {
				return $c->order ? $cb( $c->order, $c ) : '';
			};
		};
		$date  = static function ( $d ) {
			return $d instanceof \WC_DateTime ? $d->date( 'c' ) : '';
		};

		// Order.
		$s['order_id']             = array( __( 'Order ID', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_id() ) );
		$s['order_number']         = array( __( 'Order number', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_order_number() ) );
		$s['order_key']            = array( __( 'Order key', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_order_key() ) );
		$s['order_date']           = array( __( 'Order date', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $date( $o->get_date_created() ) ) );
		$s['order_date_paid']      = array( __( 'Date paid', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $date( $o->get_date_paid() ) ) );
		$s['order_date_completed'] = array( __( 'Date completed', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $date( $o->get_date_completed() ) ) );
		$s['order_status']         = array( __( 'Status (slug)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_status() ) );
		$s['order_status_label']   = array( __( 'Status (label)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => wc_get_order_status_name( $o->get_status() ) ) );
		$s['currency']             = array( __( 'Currency', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_currency() ) );
		$s['payment_method']       = array( __( 'Payment method ID', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_payment_method() ) );
		$s['payment_method_title'] = array( __( 'Payment method title', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_payment_method_title() ) );
		$s['transaction_id']       = array( __( 'Transaction ID', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_transaction_id() ) );
		$s['shipping_method']      = array( __( 'Shipping method', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_shipping_method() ) );
		$s['customer_note']        = array( __( 'Customer note', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_customer_note() ) );
		$s['customer_ip']          = array( __( 'Customer IP address', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_customer_ip_address() ) );
		$s['customer_user_agent']  = array( __( 'Customer user agent', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_customer_user_agent() ) );
		$s['coupons']              = array( __( 'Coupon codes', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => implode( ', ', $o->get_coupon_codes() ) ) );
		$s['order_edit_url']       = array( __( 'Order admin URL', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_edit_order_url() ) );
		$s['order_view_url']       = array( __( 'Order customer URL', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', $order( fn( $o ) => $o->get_view_order_url() ) );
		$s['order_notes']          = array(
			__( 'Order notes', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'order',
			$order(
				static function ( $o ) {
					$notes = wc_get_order_notes( array( 'order_id' => $o->get_id() ) );
					return implode( "\n", array_map( static fn( $n ) => wp_strip_all_tags( $n->content ), $notes ) );
				}
			),
		);
		$s['site_name']            = array( __( 'Store name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', static fn() => get_bloginfo( 'name' ) );
		$s['site_url']             = array( __( 'Store URL', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'order', static fn() => home_url() );

		// Totals.
		$s['total']          = array( __( 'Order total', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_total() ) );
		$s['subtotal']       = array( __( 'Subtotal', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_subtotal() ) );
		$s['discount_total'] = array( __( 'Discount total', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_discount_total() ) );
		$s['discount_tax']   = array( __( 'Discount tax', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_discount_tax() ) );
		$s['shipping_total'] = array( __( 'Shipping total', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_shipping_total() ) );
		$s['shipping_tax']   = array( __( 'Shipping tax', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_shipping_tax() ) );
		$s['tax_total']      = array( __( 'Tax total', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_total_tax() ) );
		$s['fees_total']     = array(
			__( 'Fees total', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'totals',
			$order( fn( $o ) => array_sum( array_map( static fn( $f ) => (float) $f->get_total(), $o->get_fees() ) ) ),
		);
		$s['total_refunded'] = array( __( 'Total refunded', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_total_refunded() ) );
		$s['net_total']      = array( __( 'Total minus refunds', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'totals', $order( fn( $o ) => (float) $o->get_total() - (float) $o->get_total_refunded() ) );

		// Addresses.
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$group  = $type;
			$fields = array(
				'first_name' => __( 'First name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'last_name'  => __( 'Last name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'company'    => __( 'Company', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'address_1'  => __( 'Address line 1', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'address_2'  => __( 'Address line 2', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'city'       => __( 'City', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'state'      => __( 'State code', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'postcode'   => __( 'Postcode', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'country'    => __( 'Country code', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'phone'      => __( 'Phone', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			);
			if ( 'billing' === $type ) {
				$fields['email'] = __( 'Email', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
			}
			foreach ( $fields as $f => $label ) {
				$getter              = "get_{$type}_{$f}";
				$s[ "{$type}_{$f}" ] = array( $label, $group, $order( fn( $o ) => is_callable( array( $o, $getter ) ) ? $o->$getter() : '' ) );
			}
			$s[ "{$type}_full_name" ]     = array( __( 'Full name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $group, $order( fn( $o ) => trim( $o->{"get_{$type}_first_name"}() . ' ' . $o->{"get_{$type}_last_name"}() ) ) );
			$s[ "{$type}_street" ]        = array( __( 'Street (lines 1 + 2)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $group, $order( fn( $o ) => trim( $o->{"get_{$type}_address_1"}() . "\n" . $o->{"get_{$type}_address_2"}() ) ) );
			$s[ "{$type}_state_label" ]   = array( __( 'State name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $group, $order( fn( $o ) => self::state_name( $o->{"get_{$type}_country"}(), $o->{"get_{$type}_state"}() ) ) );
			$s[ "{$type}_country_label" ] = array( __( 'Country name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $group, $order( fn( $o ) => self::country_name( $o->{"get_{$type}_country"}() ) ) );
		}
		$s['billing_company_or_name'] = array( __( 'Company, or full name when empty', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'billing', $order( fn( $o ) => $o->get_billing_company() ?: trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ) );
		$s['billing_email_domain']    = array( __( 'Email domain', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'billing', $order( fn( $o ) => (string) substr( strrchr( (string) $o->get_billing_email(), '@' ) ?: '', 1 ) ) );

		// Customer.
		$user                      = static function ( $cb ) {
			return static function ( Context $c ) use ( $cb ) {
				return $c->user ? $cb( $c->user, $c ) : '';
			};
		};
		$s['customer_id']          = array( __( 'Customer user ID', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', static fn( Context $c ) => $c->user ? $c->user->ID : ( $c->order ? $c->order->get_customer_id() : '' ) );
		$s['customer_type']        = array( __( 'Customer type (registered / guest)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', static fn( Context $c ) => $c->user ? 'registered' : 'guest' );
		$s['user_login']           = array( __( 'Username', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => $u->user_login ) );
		$s['user_email']           = array( __( 'Account email', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => $u->user_email ) );
		$s['user_first_name']      = array( __( 'Account first name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => $u->first_name ) );
		$s['user_last_name']       = array( __( 'Account last name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => $u->last_name ) );
		$s['user_display_name']    = array( __( 'Display name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => $u->display_name ) );
		$s['user_registered']      = array( __( 'Registration date', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => gmdate( 'c', strtotime( $u->user_registered . ' UTC' ) ) ) );
		$s['user_role']            = array( __( 'Role', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => implode( ', ', (array) $u->roles ) ) );
		$s['user_url']             = array( __( 'Website', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => $u->user_url ) );
		$s['customer_total_spent'] = array( __( 'Lifetime spend', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => (float) wc_get_customer_total_spent( $u->ID ) ) );
		$s['customer_order_count'] = array( __( 'Number of orders', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => (int) wc_get_customer_order_count( $u->ID ) ) );
		$s['customer_first_order'] = array( __( 'First order date', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => self::customer_order_date( $u->ID, 'ASC' ) ) );
		$s['customer_last_order']  = array( __( 'Last order date', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'customer', $user( fn( $u ) => self::customer_order_date( $u->ID, 'DESC' ) ) );

		// Items summary.
		$items                = static function ( $cb ) use ( $order ) {
			return $order( fn( $o ) => $cb( array_values( $o->get_items() ), $o ) );
		};
		$s['items_count']     = array( __( 'Number of items', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'items', $order( fn( $o ) => (int) $o->get_item_count() ) );
		$s['item_skus']       = array( __( 'SKUs', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'items', $items( fn( $list ) => implode( ', ', array_filter( array_map( static fn( $i ) => $i->get_product() ? $i->get_product()->get_sku() : '', $list ) ) ) ) );
		$s['item_titles']     = array( __( 'Product names', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'items', $items( fn( $list ) => implode( ', ', array_map( static fn( $i ) => $i->get_name(), $list ) ) ) );
		$s['item_titles_qty'] = array( __( 'Product names with quantity', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'items', $items( fn( $list ) => implode( ', ', array_map( static fn( $i ) => $i->get_name() . ' × ' . $i->get_quantity(), $list ) ) ) );
		$s['items_detail']    = array(
			__( 'Items detail (text)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'items',
			$items(
				static function ( $list, $o ) {
					$lines = array();
					foreach ( $list as $i ) {
						$p       = $i->get_product();
						$lines[] = sprintf( '%s%s × %s = %s', $i->get_name(), $p && $p->get_sku() ? ' (' . $p->get_sku() . ')' : '', $i->get_quantity(), wc_format_decimal( $i->get_total(), 2 ) . ' ' . $o->get_currency() );
					}
					return implode( "\n", $lines );
				}
			),
		);

		// Line item.
		$item                   = static function ( $cb ) {
			return static function ( Context $c ) use ( $cb ) {
				return $c->item ? $cb( $c->item, $c ) : '';
			};
		};
		$s['item_name']         = array( __( 'Item name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => $i->get_name() ) );
		$s['item_quantity']     = array( __( 'Quantity', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => (float) $i->get_quantity() ) );
		$s['item_subtotal']     = array( __( 'Line subtotal (before discounts)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => (float) $i->get_subtotal() ) );
		$s['item_total']        = array( __( 'Line total', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => (float) $i->get_total() ) );
		$s['item_tax']          = array( __( 'Line tax', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => (float) $i->get_total_tax() ) );
		$s['item_unit_price']   = array( __( 'Unit price', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => $i->get_quantity() ? round( (float) $i->get_subtotal() / (float) $i->get_quantity(), wc_get_price_decimals() ) : 0 ) );
		$s['item_product_id']   = array( __( 'Product ID', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => (int) $i->get_product_id() ) );
		$s['item_variation_id'] = array( __( 'Variation ID', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'item', $item( fn( $i ) => (int) $i->get_variation_id() ) );

		// Product of the line item.
		$product                    = static function ( $cb ) {
			return static function ( Context $c ) use ( $cb ) {
				return $c->product ? $cb( $c->product, $c ) : '';
			};
		};
		$s['product_name']          = array( __( 'Product name', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => $p->get_name() ) );
		$s['product_sku']           = array( __( 'SKU', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => $p->get_sku() ) );
		$s['product_price']         = array( __( 'Price', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => (float) $p->get_price() ) );
		$s['product_regular_price'] = array( __( 'Regular price', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => (float) $p->get_regular_price() ) );
		$s['product_sale_price']    = array( __( 'Sale price', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => '' === $p->get_sale_price() ? '' : (float) $p->get_sale_price() ) );
		$s['product_description']   = array( __( 'Description', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => wp_strip_all_tags( $p->get_description() ) ) );
		$s['product_short_desc']    = array( __( 'Short description', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => wp_strip_all_tags( $p->get_short_description() ) ) );
		$s['product_categories']    = array( __( 'Categories', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => wp_strip_all_tags( wc_get_product_category_list( $p->get_parent_id() ?: $p->get_id(), ', ' ) ) ) );
		$s['product_tags']          = array( __( 'Tags', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => wp_strip_all_tags( wc_get_product_tag_list( $p->get_parent_id() ?: $p->get_id(), ', ' ) ) ) );
		$s['product_weight']        = array( __( 'Weight', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => $p->get_weight() ) );
		$s['product_stock']         = array( __( 'Stock quantity', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => $p->get_stock_quantity() ) );
		$s['product_url']           = array( __( 'Product URL', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => $p->get_permalink() ) );
		$s['product_image_url']     = array( __( 'Image URL', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 'product', $product( fn( $p ) => $p->get_image_id() ? (string) wp_get_attachment_url( $p->get_image_id() ) : '' ) );

		$catalog = array();
		foreach ( $s as $key => $def ) {
			$catalog[ $key ] = array(
				'label'    => $def[0],
				'group'    => $def[1],
				'entity'   => 'order',
				'callback' => $def[2],
			);
		}

		/**
		 * Filter mapping / filter sources.
		 *
		 * @since 1.0.0
		 * @param array<string,array{label:string,group:string,entity:string,callback:callable}> $catalog Sources.
		 */
		$this->sources = (array) apply_filters( 'wksfc_field_sources', $catalog );
		return $this->sources;
	}

	/**
	 * Catalogue for the browser (no callbacks).
	 *
	 * @return array
	 */
	public function for_js() {
		$out = array();
		foreach ( $this->all() as $key => $def ) {
			$out[] = array(
				'key'    => $key,
				'label'  => $def['label'],
				'group'  => $def['group'],
				'entity' => $def['entity'] ?? 'order',
			);
		}
		return array(
			'groups'  => $this->groups(),
			'sources' => $out,
		);
	}

	/**
	 * Resolve one source.
	 *
	 * @param string  $key     Source key.
	 * @param Context $context Context.
	 * @return mixed
	 */
	public function resolve( $key, Context $context ) {
		$all = $this->all();
		if ( ! isset( $all[ $key ] ) || ! is_callable( $all[ $key ]['callback'] ) ) {
			return '';
		}
		try {
			$value = call_user_func( $all[ $key ]['callback'], $context );
		} catch ( \Throwable $e ) {
			$value = '';
		}

		/**
		 * Filter a resolved source value.
		 *
		 * @since 1.0.0
		 * @param mixed   $value   Value.
		 * @param string  $key     Source key.
		 * @param Context $context Context.
		 */
		return apply_filters( 'wksfc_source_value', $value, $key, $context );
	}

	/**
	 * Read a meta value. Source format: "<scope>:<meta_key>" where scope is order|user|product|item.
	 * A bare key reads order meta.
	 *
	 * @param string  $source  Source.
	 * @param Context $context Context.
	 * @return mixed
	 */
	public function resolve_meta( $source, Context $context ) {
		$scope = 'order';
		$key   = $source;
		if ( preg_match( '/^(order|user|product|item):(.+)$/', $source, $m ) ) {
			$scope = $m[1];
			$key   = $m[2];
		}
		$key = trim( $key );
		if ( '' === $key ) {
			return '';
		}
		switch ( $scope ) {
			case 'user':
				return $context->user ? get_user_meta( $context->user->ID, $key, true ) : '';
			case 'product':
				return $context->product ? $context->product->get_meta( $key ) : '';
			case 'item':
				return $context->item ? $context->item->get_meta( $key ) : '';
			default:
				return $context->order ? $context->order->get_meta( $key ) : '';
		}
	}

	/**
	 * Replace {source_key} and {meta:scope:key} tokens.
	 *
	 * @param string  $template Template.
	 * @param Context $context  Context.
	 * @return string
	 */
	public function render_template( $template, Context $context ) {
		return (string) preg_replace_callback(
			'/\{([a-z0-9_]+|meta:[^}]+)\}/i',
			function ( $m ) use ( $context ) {
				$token = $m[1];
				$value = 0 === strpos( $token, 'meta:' ) ? $this->resolve_meta( substr( $token, 5 ), $context ) : $this->resolve( $token, $context );
				return is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
			},
			(string) $template
		);
	}

	/**
	 * State label.
	 *
	 * @param string $country Country code.
	 * @param string $state   State code.
	 * @return string
	 */
	private static function state_name( $country, $state ) {
		$states = WC()->countries->get_states( $country );
		return is_array( $states ) && isset( $states[ $state ] ) ? html_entity_decode( $states[ $state ] ) : (string) $state;
	}

	/**
	 * Country label.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function country_name( $code ) {
		$countries = WC()->countries->get_countries();
		return isset( $countries[ $code ] ) ? html_entity_decode( $countries[ $code ] ) : (string) $code;
	}

	/**
	 * First / last order date for a customer.
	 *
	 * @param int    $user_id User.
	 * @param string $order   ASC|DESC.
	 * @return string
	 */
	private static function customer_order_date( $user_id, $order ) {
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'limit'       => 1,
				'orderby'     => 'date',
				'order'       => $order,
				'status'      => array_map( static fn( $s ) => 'wc-' . $s, wc_get_is_paid_statuses() ),
			)
		);
		return $orders ? $orders[0]->get_date_created()->date( 'c' ) : '';
	}
}
