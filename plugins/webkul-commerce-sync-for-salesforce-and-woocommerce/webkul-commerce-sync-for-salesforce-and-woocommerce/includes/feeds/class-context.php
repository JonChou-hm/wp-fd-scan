<?php
/**
 * Data context passed through a feed run.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the WooCommerce objects a feed reads from, plus results of earlier feeds in the same run.
 */
class Context {

	/** @var \WC_Order|null */
	public $order;
	/** @var \WC_Order_Item_Product|null */
	public $item;
	/** @var \WC_Product|null */
	public $product;
	/** @var \WP_User|null */
	public $user;
	/** @var string Event id that triggered the run. */
	public $event = '';
	/** @var array<int,string> Feed id => Salesforce id created/updated earlier in this run. */
	public $results = array();
	/** @var array Free-form data for extensions. */
	public $extra = array();

	/**
	 * Context for an order.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $event Event.
	 * @return Context
	 */
	public static function for_order( \WC_Order $order, $event = '' ) {
		$c        = new self();
		$c->order = $order;
		$c->event = $event;
		$user_id  = $order->get_customer_id();
		$c->user  = $user_id ? get_userdata( $user_id ) : null;
		$c->user  = $c->user ?: null;
		return $c;
	}

	/**
	 * Context for a customer (user) – used by customer feeds.
	 *
	 * @param \WP_User $user  User.
	 * @param string   $event Event.
	 * @return Context
	 */
	public static function for_user( \WP_User $user, $event = '' ) {
		$c        = new self();
		$c->user  = $user;
		$c->event = $event;
		return $c;
	}

	/**
	 * Copy with a line item selected.
	 *
	 * @param \WC_Order_Item_Product $item Item.
	 * @return Context
	 */
	public function with_item( \WC_Order_Item_Product $item ) {
		$c          = clone $this;
		$c->item    = $item;
		$product    = $item->get_product();
		$c->product = $product ?: null;
		return $c;
	}

	/**
	 * Primary WooCommerce id for the given type.
	 *
	 * @param string $wc_type Type.
	 * @return int
	 */
	public function wc_id( $wc_type ) {
		switch ( $wc_type ) {
			case 'order':
				return $this->order ? (int) $this->order->get_id() : 0;
			case 'order_item':
				return $this->item ? (int) $this->item->get_id() : 0;
			case 'product':
				return $this->product ? (int) $this->product->get_id() : 0;
			case 'customer':
				return $this->user ? (int) $this->user->ID : 0;
		}
		/**
		 * Resolve the WooCommerce id for custom entity types.
		 *
		 * @since 1.0.0
		 * @param int     $id      Id.
		 * @param string  $wc_type Type.
		 * @param Context $context Context.
		 */
		return (int) apply_filters( 'wksfc_context_wc_id', 0, $wc_type, $this );
	}
}
