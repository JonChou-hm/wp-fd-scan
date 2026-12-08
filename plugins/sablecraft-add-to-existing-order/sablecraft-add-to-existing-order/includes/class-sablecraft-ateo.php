<?php
/**
 * Eligibility, linking orders at checkout, and what staff and customers see.
 *
 * @package Sablecraft_Add_To_Existing_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Core logic.
 */
final class Sablecraft_ATEO {

	const METHOD_ID     = 'add_to_existing_order';
	const META_PARENT   = '_ateo_parent_order';  // On the new order (and its shipping line): the order it ships with.
	const META_CHILDREN = '_ateo_child_orders';  // On the earlier order: orders added to it.

	/**
	 * Hook everything up.
	 */
	public static function init() {
		// Re-key cached shipping rates whenever the customer's orders change (e.g. one gets shipped).
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'tag_packages' ) );

		// Link the orders once checkout has created the new order (block and classic checkout).
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'link_order' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'link_order_classic' ), 10, 3 );

		// If the earlier order is cancelled or refunded, tell staff to ship the add-ons separately.
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'parent_closed' ) );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'parent_closed' ) );

		// Keep the internal link off the shipping line in the order screen.
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_item_meta' ) );

		// Customers.
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'customer_notice' ), 5 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_notice' ), 5, 4 );
	}

	/* ------------------------------------------------------------ eligibility */

	/**
	 * The customer's earlier orders that a new order can be added to, newest first.
	 *
	 * @param int   $user_id Customer.
	 * @param array $rules   statuses, exclude_methods, max_orders, max_age_days.
	 * @return WC_Order[]
	 */
	public static function eligible_orders( $user_id, array $rules ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || empty( $rules['statuses'] ) ) {
			return array();
		}
		$args = array(
			'customer_id' => $user_id,
			'type'        => 'shop_order',
			'status'      => $rules['statuses'],
			'limit'       => 25,
			'orderby'     => 'date',
			'order'       => 'DESC',
		);
		if ( ! empty( $rules['max_age_days'] ) ) {
			$args['date_created'] = '>' . ( time() - DAY_IN_SECONDS * (int) $rules['max_age_days'] );
		}

		$out     = array();
		$exclude = array_merge( (array) $rules['exclude_methods'], array( self::METHOD_ID ) );
		foreach ( wc_get_orders( $args ) as $order ) {
			if ( ! $order instanceof WC_Order || $order->get_meta( self::META_PARENT ) ) {
				continue; // Already riding along with another order: that one is offered instead.
			}
			$lines = $order->get_items( 'shipping' );
			if ( ! $lines ) {
				continue; // Nothing being posted (e.g. digital or membership only).
			}
			foreach ( $lines as $line ) {
				if ( in_array( $line->get_method_id(), $exclude, true ) ) {
					continue 2; // Collection orders can't have things posted with them.
				}
			}
			/**
			 * Filter whether an earlier order can be offered as "Add to existing order".
			 *
			 * @param bool     $eligible Whether it can be offered.
			 * @param WC_Order $order    The earlier order.
			 * @param int      $user_id  Customer ID.
			 * @param array    $rules    Rules from the shipping method settings.
			 */
			if ( ! apply_filters( 'sablecraft_ateo_is_eligible', true, $order, $user_id, $rules ) ) {
				continue;
			}
			$out[] = $order;
			if ( count( $out ) >= (int) $rules['max_orders'] ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Build the checkout label for an earlier order.
	 *
	 * @param string   $template Label with tags.
	 * @param WC_Order $order    Earlier order.
	 * @return string
	 */
	public static function label( $template, WC_Order $order ) {
		$template = '' !== trim( $template ) ? $template : __( 'Add to existing order #{order_number} (placed {date})', 'sablecraft-add-to-existing-order' );
		$created  = $order->get_date_created();
		$label    = strtr(
			$template,
			array(
				'{order_number}' => $order->get_order_number(),
				'{date}'         => $created ? wc_format_datetime( $created, 'j M' ) : '',
				'{items}'        => (string) $order->get_item_count(),
			)
		);
		/**
		 * Filter the checkout label for an earlier order.
		 *
		 * @param string   $label    Label.
		 * @param WC_Order $order    Earlier order.
		 * @param string   $template Template from settings.
		 */
		return (string) apply_filters( 'sablecraft_ateo_label', $label, $order, $template );
	}

	/**
	 * Add a signature of the customer's latest order change to each package, so stale rates
	 * aren't reused from the session cache after an order ships.
	 *
	 * @param array $packages Packages.
	 * @return array
	 */
	public static function tag_packages( $packages ) {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 || ! is_array( $packages ) ) {
			return $packages;
		}
		$latest = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'type'        => 'shop_order',
				'limit'       => 1,
				'orderby'     => 'modified',
				'order'       => 'DESC',
			)
		);
		$sig = 'none';
		if ( $latest ) {
			$modified = $latest[0]->get_date_modified();
			$sig      = $latest[0]->get_id() . ':' . $latest[0]->get_status() . ':' . ( $modified ? $modified->getTimestamp() : 0 );
		}
		foreach ( $packages as &$package ) {
			$package['sablecraft_ateo_sig'] = $sig;
		}
		return $packages;
	}

	/* ------------------------------------------------------------ linking */

	/**
	 * Classic checkout hook wrapper.
	 *
	 * @param int           $order_id Order ID.
	 * @param array         $posted   Posted data.
	 * @param WC_Order|null $order    Order.
	 */
	public static function link_order_classic( $order_id, $posted = array(), $order = null ) {
		self::link_order( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
	}

	/**
	 * Link a new order to the earlier order the customer chose. Safe to call more than once.
	 *
	 * @param WC_Order $order New order.
	 */
	public static function link_order( $order ) {
		if ( ! $order instanceof WC_Order || $order->get_meta( self::META_PARENT ) ) {
			return;
		}
		$parent_id = 0;
		$instance  = 0;
		foreach ( $order->get_items( 'shipping' ) as $line ) {
			if ( self::METHOD_ID === $line->get_method_id() && (int) $line->get_meta( self::META_PARENT ) ) {
				$parent_id = (int) $line->get_meta( self::META_PARENT );
				$instance  = (int) $line->get_instance_id();
				break;
			}
		}
		if ( ! $parent_id ) {
			return;
		}

		$parent = wc_get_order( $parent_id );
		if ( ! $parent instanceof WC_Order || ! $order->get_customer_id() || (int) $parent->get_customer_id() !== (int) $order->get_customer_id() ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: order ID the customer chose */
					__( 'The customer chose “Add to existing order” for order #%s, but that order could not be matched to their account. Please check how to ship this one.', 'sablecraft-add-to-existing-order' ),
					$parent_id
				)
			);
			return;
		}

		$method = class_exists( 'Sablecraft_ATEO_Shipping_Method' ) ? new Sablecraft_ATEO_Shipping_Method( $instance ) : null;
		$rules  = $method ? $method->rules() : array( 'statuses' => array( 'wc-processing', 'wc-on-hold' ) );

		$order->update_meta_data( self::META_PARENT, $parent->get_id() );
		$note = sprintf(
			/* translators: %s: earlier order number */
			__( 'Customer chose to ship this with their earlier order #%s. Pack them together.', 'sablecraft-add-to-existing-order' ),
			$parent->get_order_number()
		);

		if ( $method && 'yes' === $method->get_option( 'copy_address', 'yes' ) && $parent->has_shipping_address() ) {
			foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ) as $field ) {
				$getter = 'get_shipping_' . $field;
				$setter = 'set_shipping_' . $field;
				if ( is_callable( array( $parent, $getter ) ) && is_callable( array( $order, $setter ) ) ) {
					$order->$setter( $parent->$getter() );
				}
			}
			$note .= ' ' . sprintf(
				/* translators: %s: earlier order number */
				__( 'Delivery address copied from #%s.', 'sablecraft-add-to-existing-order' ),
				$parent->get_order_number()
			);
		}

		$still_open = in_array( 'wc-' . $parent->get_status(), (array) $rules['statuses'], true );
		if ( ! $still_open ) {
			$note .= ' ' . sprintf(
				/* translators: 1: earlier order number, 2: its status */
				__( 'Heads up: #%1$s is now “%2$s”, so it may already have gone out.', 'sablecraft-add-to-existing-order' ),
				$parent->get_order_number(),
				wc_get_order_status_name( $parent->get_status() )
			);
		}
		$order->add_order_note( $note );
		$order->save();

		$children   = array_map( 'intval', (array) $parent->get_meta( self::META_CHILDREN ) );
		$children[] = $order->get_id();
		$parent->update_meta_data( self::META_CHILDREN, array_values( array_unique( array_filter( $children ) ) ) );
		$parent->add_order_note(
			sprintf(
				/* translators: %s: new order number */
				__( 'The customer added order #%s to ship with this one. Pack them together.', 'sablecraft-add-to-existing-order' ),
				$order->get_order_number()
			) . ( $still_open ? '' : ' ' . __( 'This order was no longer awaiting shipping when they did.', 'sablecraft-add-to-existing-order' ) )
		);
		$parent->save();

		/**
		 * Fires after a new order has been linked to an earlier one.
		 *
		 * @param WC_Order $order  The new order.
		 * @param WC_Order $parent The earlier order it ships with.
		 */
		do_action( 'sablecraft_ateo_linked', $order, $parent );
	}

	/**
	 * The earlier order was cancelled or refunded: add-ons now need shipping on their own.
	 *
	 * @param int $order_id Earlier order ID.
	 */
	public static function parent_closed( $order_id ) {
		$parent = wc_get_order( $order_id );
		if ( ! $parent instanceof WC_Order ) {
			return;
		}
		foreach ( self::children_of( $parent ) as $child ) {
			$child->add_order_note(
				sprintf(
					/* translators: 1: earlier order number, 2: its new status */
					__( 'Order #%1$s, which this was due to ship with, is now “%2$s”. Ship this order on its own.', 'sablecraft-add-to-existing-order' ),
					$parent->get_order_number(),
					wc_get_order_status_name( $parent->get_status() )
				)
			);
		}
	}

	/**
	 * Hide the parent-order reference stored on the shipping line from the admin order items list.
	 *
	 * @param string[] $keys Hidden item meta keys.
	 * @return string[]
	 */
	public static function hide_item_meta( $keys ) {
		$keys[] = self::META_PARENT;
		return $keys;
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * The earlier order a new order ships with.
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order|null
	 */
	public static function parent_of( WC_Order $order ) {
		$id = (int) $order->get_meta( self::META_PARENT );
		$p  = $id ? wc_get_order( $id ) : null;
		return $p instanceof WC_Order ? $p : null;
	}

	/**
	 * Linked add-on orders that are still live (not cancelled, failed or refunded).
	 *
	 * @param WC_Order $order Earlier order.
	 * @return WC_Order[]
	 */
	public static function children_of( WC_Order $order ) {
		$out = array();
		foreach ( (array) $order->get_meta( self::META_CHILDREN ) as $id ) {
			$child = wc_get_order( (int) $id );
			if ( $child instanceof WC_Order && ! $child->has_status( array( 'cancelled', 'failed', 'refunded', 'checkout-draft', 'trash' ) ) ) {
				$out[] = $child;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------ customers */

	/**
	 * Message for the customer about linked orders.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function customer_message( WC_Order $order ) {
		$parent = self::parent_of( $order );
		if ( $parent ) {
			return sprintf(
				/* translators: %s: earlier order number */
				__( 'This order will be sent together with your order #%s.', 'sablecraft-add-to-existing-order' ),
				$parent->get_order_number()
			);
		}
		$children = self::children_of( $order );
		if ( $children ) {
			$nums = implode(
				', ',
				array_map(
					static function ( $c ) {
						return '#' . $c->get_order_number();
					},
					$children
				)
			);
			return sprintf(
				/* translators: %s: list of order numbers */
				_n( 'Your order %s will be sent together with this one.', 'Your orders %s will be sent together with this one.', count( $children ), 'sablecraft-add-to-existing-order' ),
				$nums
			);
		}
		return '';
	}

	/**
	 * My Account / thank-you page notice.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function customer_notice( $order ) {
		if ( $order instanceof WC_Order ) {
			$msg = self::customer_message( $order );
			if ( $msg ) {
				echo '<p class="woocommerce-info sablecraft-ateo-customer-note">' . esc_html( $msg ) . '</p>';
			}
		}
	}

	/**
	 * Line in order emails.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Admin email.
	 * @param bool     $plain_text    Plain text email.
	 * @param WC_Email $email         Email object.
	 */
	public static function email_notice( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$msg    = self::customer_message( $order );
		$parent = self::parent_of( $order );
		if ( $sent_to_admin && $parent ) {
			$msg = sprintf(
				/* translators: %s: earlier order number */
				__( 'Ship together: the customer asked for this to go with order #%s.', 'sablecraft-add-to-existing-order' ),
				$parent->get_order_number()
			);
		}
		if ( '' === $msg ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( wp_strip_all_tags( $msg ) ) . "\n\n";
		} else {
			echo '<p style="margin:0 0 16px;padding:12px 14px;border-left:4px solid #7f54b3;background:#f7f4fb;"><strong>' . esc_html( $msg ) . '</strong></p>';
		}
	}
}
