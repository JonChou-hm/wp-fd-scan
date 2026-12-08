<?php
/**
 * WooCommerce GA4 ecommerce events for the dataLayer.
 *
 * Page events (view_item_list, view_item, view_cart, begin_checkout) are
 * built while the page renders and printed in the footer.
 *
 * The order received page prints its purchase event apart from them. The
 * page script pushes it only after claiming the order (POST
 * ?wc-ajax=aeff_purchase, see AEFF_Claims), so a page that never reaches
 * the browser uses nothing up, and two pages showing the same order at once
 * push it once between them.
 *
 * Cart changes (add_to_cart, remove_from_cart) are captured on the server,
 * whatever made them (classic forms, classic AJAX, the cart and checkout
 * blocks through the Store API), and wait in a small queue in the visitor's
 * WooCommerce session. Events older than QUEUE_LIFETIME are never handed
 * over; they leave the session the next time the queue is read or written
 * (take_queue(), queue()), or when WooCommerce ends the session. Queued
 * events never go into the HTML
 * of a page, so a page cache can neither replay them to other visitors nor
 * swallow them. They are handed over:
 * - in the reply of the classic AJAX add to cart and mini-cart removal (a
 *   cart fragment WooCommerce passes to the added_to_cart and
 *   removed_from_cart events in the browser);
 * - otherwise by POST ?wc-ajax=aeff_events, which the page script calls when
 *   the classic cart or the cart blocks signal a change, on every page view
 *   while WooCommerce's own cart cookies show items in the cart, and always
 *   on the cart and checkout pages.
 * The plugin stores nothing in the visitor's browser: no cookies, no local or
 * session storage.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce events.
 */
class AEFF_WooCommerce {

	/**
	 * WooCommerce session key of the event queue.
	 */
	const SESSION_KEY = 'aeff_events';

	/**
	 * Most events kept in the queue (oldest dropped first).
	 */
	const MAX_QUEUE = 25;

	/**
	 * Order meta set once a page claimed the order's purchase event: the
	 * long-term mark (claim rows are deleted after 30 days, once their order is
	 * marked).
	 */
	const META_TRACKED = '_aeff_purchase_tracked';

	/**
	 * Order statuses that never send purchase.
	 */
	const EXCLUDED_STATUSES = array( 'failed', 'cancelled', 'trash', 'checkout-draft' );

	/**
	 * Age in seconds after which a queued event is never handed over.
	 */
	const QUEUE_LIFETIME = 300;

	/**
	 * Cart fragment key carrying queued events.
	 */
	const FRAGMENT_KEY = 'aeff_events';

	/**
	 * The wc-ajax endpoint that hands over (and empties) the queue.
	 */
	const AJAX_ACTION = 'aeff_events';

	/**
	 * The wc-ajax endpoint where the order received page claims its purchase.
	 */
	const PURCHASE_ACTION = 'aeff_purchase';

	/**
	 * Script handle.
	 */
	const HANDLE = 'aeff-events';

	/**
	 * WooCommerce's own coupon discount types. Others (store credit, gift
	 * cards from extensions) are never sent.
	 */
	const CORE_COUPON_TYPES = array( 'percent', 'fixed_cart', 'fixed_product' );

	/**
	 * Whether this request prints the events.
	 *
	 * @var bool
	 */
	private $output = false;

	/**
	 * Product lists seen in classic loops: list ID => name, offset, items.
	 *
	 * @var array
	 */
	private $lists = array();

	/**
	 * Products shown with the single product template outside their own
	 * product page (the [product_page] shortcode, for example in a page made
	 * with a page builder): product IDs.
	 *
	 * @var int[]
	 */
	private $single_products = array();

	/**
	 * The purchase of this page, if any: id, order, key and data (the event).
	 *
	 * @var array|null
	 */
	private $purchase = null;

	/**
	 * Cart line keys whose quantity went up in this request, so that
	 * WC_Cart::add_to_cart() merging into an existing line is not counted twice.
	 *
	 * @var array
	 */
	private $raised_lines = array();

	/**
	 * Orders being saved with a new payment date, from before the save to
	 * after it: spl_object_id() => true (see on_before_order_save()).
	 *
	 * @var array
	 */
	private $paid_saves = array();

	/**
	 * Hook in.
	 */
	public function hook() {
		// Cart changes, in any kind of request.
		add_action( 'woocommerce_add_to_cart', $this->guarded( 'on_add_to_cart' ), 20, 3 );
		add_action( 'woocommerce_after_cart_item_quantity_update', $this->guarded( 'on_quantity_update' ), 20, 4 );
		add_action( 'woocommerce_remove_cart_item', $this->guarded( 'on_remove_cart_item' ), 20, 2 );
		add_action( 'woocommerce_cart_item_restored', $this->guarded( 'on_cart_item_restored' ), 20, 2 );

		// Delivery of queued events.
		add_filter( 'woocommerce_add_to_cart_fragments', $this->guarded( 'add_fragment' ), 20 );
		add_action( 'wc_ajax_' . self::AJAX_ACTION, $this->guarded( 'ajax_events' ) );
		add_action( 'wc_ajax_' . self::PURCHASE_ACTION, $this->guarded( 'ajax_purchase' ) );

		// Page events. After the tag (20) and WooCommerce's own redirects (10).
		add_action( 'template_redirect', $this->guarded( 'maybe_hook_page' ), 30 );
		add_action( 'woocommerce_thankyou', $this->guarded( 'on_thankyou' ), 5 );

		// Orders paid later: a new payment date moves the order's claim row up,
		// whether it comes with a status change or on its own. Like all of
		// these hooks they are only added while the ecommerce events are on,
		// so a payment recorded while they are off is not seen; the status
		// path still moves the row at the next status change once they are
		// on. Either way the cleanup marks an unmarked order before it deletes
		// its row (AEFF_Claims::cleanup()), so no later window resends.
		add_action( 'woocommerce_order_status_changed', $this->guarded( 'on_status_changed' ), 10, 4 );
		add_action( 'woocommerce_before_order_object_save', $this->guarded( 'on_before_order_save' ) );
		add_action( 'woocommerce_after_order_object_save', $this->guarded( 'on_after_order_save' ) );
	}

	/**
	 * A hook callback that runs one of this class's methods through AEFF_Guard:
	 * tracking must never break a shop page, the cart or the order received
	 * page.
	 *
	 * @param string $method Method name.
	 * @return Closure
	 */
	private function guarded( $method ) {
		return AEFF_Guard::wrap( array( $this, $method ), $method );
	}

	// Queue.

	/**
	 * The visitor's WooCommerce session, if there is one.
	 *
	 * @return WC_Session|null
	 */
	private function session() {
		return ( function_exists( 'WC' ) && WC()->session instanceof WC_Session ) ? WC()->session : null;
	}

	/**
	 * Queued events younger than QUEUE_LIFETIME, without removing them.
	 *
	 * @return array Entries with id, t (time queued) and data.
	 */
	private function peek_queue() {
		$session = $this->session();
		$queue   = $session ? $session->get( self::SESSION_KEY ) : null;
		$fresh   = array();
		$oldest  = time() - self::QUEUE_LIFETIME;
		foreach ( is_array( $queue ) ? $queue : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['id'], $entry['t'], $entry['data'] ) && (int) $entry['t'] >= $oldest ) {
				$fresh[] = $entry;
			}
		}
		return $fresh;
	}

	/**
	 * Take all queued events.
	 *
	 * @return array Entries with id and data, ready for the browser.
	 */
	private function take_queue() {
		$queue   = $this->peek_queue();
		$session = $this->session();
		if ( $session && null !== $session->get( self::SESSION_KEY ) ) {
			$session->set( self::SESSION_KEY, null );
		}

		$events = array();
		foreach ( $queue as $entry ) {
			$events[] = array(
				'id'   => (string) $entry['id'],
				'data' => $entry['data'],
			);
		}
		return $events;
	}

	/**
	 * Queue a cart event for one item.
	 *
	 * @param string     $name Event name.
	 * @param array|null $item Item.
	 * @return string Queued event ID, or '' when nothing was queued.
	 */
	private function queue( $name, $item ) {
		if ( ! $item || ! AEFF_Context::visitor_tracked() ) {
			return '';
		}
		$session = $this->session();
		$event   = $this->event( $name, array( $item ), array(), get_woocommerce_currency() );
		if ( ! $session || ! $event ) {
			return '';
		}
		$id      = wp_generate_uuid4();
		$queue   = $this->peek_queue();
		$queue[] = array(
			'id'   => $id,
			't'    => time(),
			'data' => $event,
		);
		if ( count( $queue ) > self::MAX_QUEUE ) {
			$queue = array_slice( $queue, -self::MAX_QUEUE );
		}
		$session->set( self::SESSION_KEY, $queue );
		return $id;
	}

	/**
	 * A new line was added to the cart.
	 *
	 * @param string    $cart_item_key Cart line key.
	 * @param int       $product_id    Product ID (unused).
	 * @param int|float $quantity      Quantity added.
	 */
	public function on_add_to_cart( $cart_item_key, $product_id, $quantity ) {
		unset( $product_id );
		if ( isset( $this->raised_lines[ $cart_item_key ] ) ) {
			// WC_Cart::add_to_cart() merged this into an existing line through
			// set_quantity(), which on_quantity_update() already queued.
			unset( $this->raised_lines[ $cart_item_key ] );
			return;
		}
		$cart = WC()->cart;
		if ( ! $cart ) {
			return;
		}
		$this->queue( 'add_to_cart', AEFF_Items::from_cart_item( $cart->get_cart_item( $cart_item_key ), $quantity, 0 ) );
	}

	/**
	 * A cart line's quantity changed (cart page, Store API, or a merge on add).
	 *
	 * @param string    $cart_item_key Cart line key.
	 * @param int|float $quantity      New quantity.
	 * @param int|float $old_quantity  Previous quantity.
	 * @param WC_Cart   $cart          Cart.
	 */
	public function on_quantity_update( $cart_item_key, $quantity, $old_quantity, $cart ) {
		$delta = (float) $quantity - (float) $old_quantity;
		if ( abs( $delta ) < 0.000001 || ! $cart instanceof WC_Cart || ! isset( $cart->cart_contents[ $cart_item_key ] ) ) {
			return;
		}
		$line = $cart->cart_contents[ $cart_item_key ];
		if ( $delta > 0 ) {
			// Additions at the current product price.
			$id = $this->queue( 'add_to_cart', AEFF_Items::from_cart_item( $line, $delta, 0 ) );
			if ( $id ) {
				$this->raised_lines[ $cart_item_key ] = $id;
			}
		} else {
			// Removals at the line's unit price after discounts; its stored totals
			// still belong to the previous quantity.
			$this->queue( 'remove_from_cart', AEFF_Items::from_cart_item( $line, -$delta, (float) $old_quantity ) );
		}
	}

	/**
	 * A cart line is about to be removed.
	 *
	 * @param string  $cart_item_key Cart line key.
	 * @param WC_Cart $cart          Cart.
	 */
	public function on_remove_cart_item( $cart_item_key, $cart ) {
		unset( $this->raised_lines[ $cart_item_key ] );
		if ( $cart instanceof WC_Cart && isset( $cart->cart_contents[ $cart_item_key ] ) ) {
			$this->queue( 'remove_from_cart', AEFF_Items::from_cart_item( $cart->cart_contents[ $cart_item_key ] ) );
		}
	}

	/**
	 * A removed cart line was restored ("Undo"), at the same unit price after
	 * discounts as its removal: the line comes back with its stored totals.
	 *
	 * @param string  $cart_item_key Cart line key.
	 * @param WC_Cart $cart          Cart.
	 */
	public function on_cart_item_restored( $cart_item_key, $cart ) {
		if ( $cart instanceof WC_Cart && isset( $cart->cart_contents[ $cart_item_key ] ) ) {
			$this->queue( 'add_to_cart', AEFF_Items::from_cart_item( $cart->cart_contents[ $cart_item_key ] ) );
		}
	}

	/**
	 * Hand queued events to the classic AJAX add to cart and mini-cart removal,
	 * whose replies WooCommerce passes to the added_to_cart and removed_from_cart
	 * events in the browser.
	 *
	 * @param mixed $fragments Cart fragments.
	 * @return mixed
	 */
	public function add_fragment( $fragments ) {
		$adding   = doing_action( 'wc_ajax_add_to_cart' ) || doing_action( 'wp_ajax_woocommerce_add_to_cart' ) || doing_action( 'wp_ajax_nopriv_woocommerce_add_to_cart' );
		$removing = doing_action( 'wc_ajax_remove_from_cart' ) || doing_action( 'wp_ajax_woocommerce_remove_from_cart' ) || doing_action( 'wp_ajax_nopriv_woocommerce_remove_from_cart' );
		if ( ! is_array( $fragments ) || ! ( $adding || $removing ) ) {
			return $fragments;
		}
		// With "Redirect to the cart page after successful addition" the browser
		// leaves before it reads the fragments: the cart page fetches the events.
		if ( $adding && 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) {
			return $fragments;
		}
		if ( ! AEFF_Context::visitor_tracked() ) {
			return $fragments;
		}
		$events = $this->take_queue();
		if ( $events ) {
			$fragments[ self::FRAGMENT_KEY ] = AEFF_Tag::json( $events );
		}
		return $fragments;
	}

	/**
	 * Hand over and empty the queue (POST ?wc-ajax=aeff_events).
	 *
	 * Returns only events this visitor's own session queued, and only to a
	 * script on the site's own origin (AEFF_Context::is_same_origin_script_request()),
	 * so a page elsewhere, even on a sibling subdomain that gets the shop's
	 * cookies, can neither read nor empty the queue. No nonce: pages may be
	 * cached, and the request reveals nothing new to its caller.
	 */
	public function ajax_events() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			wp_send_json( array( 'events' => array() ), 405 );
		}
		if ( ! AEFF_Context::is_same_origin_script_request() ) {
			wp_send_json( array( 'events' => array() ), 403 );
		}
		$events = $this->take_queue();
		if ( ! AEFF_Context::visitor_tracked() ) {
			$events = array();
		}
		wp_send_json( array( 'events' => $events ) );
	}

	// Page events.

	/**
	 * Hook the page output when the tag is printed on this request.
	 */
	public function maybe_hook_page() {
		if ( ! AEFF_Context::should_output() ) {
			return;
		}
		$this->output = true;

		add_action( 'woocommerce_after_shop_loop_item', $this->guarded( 'collect_loop_item' ), 999 );
		add_action( 'woocommerce_before_single_product', $this->guarded( 'collect_single_product' ) );
		add_action( 'wp_enqueue_scripts', $this->guarded( 'enqueue' ) );
		add_filter( 'wp_script_attributes', $this->guarded( 'script_attributes' ) );
		add_filter( 'wp_inline_script_attributes', $this->guarded( 'script_attributes' ) );
		// Before wp_print_footer_scripts (20), after the page's product loops.
		add_action( 'wp_footer', $this->guarded( 'attach_data' ), 15 );
	}

	/**
	 * Enqueue the page script (in the footer).
	 */
	public function enqueue() {
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/aeff-events.js', AEFF_FILE ),
			array(),
			AEFF_VERSION,
			array( 'in_footer' => true )
		);
	}

	/**
	 * Mark the events script and its data as scripts page optimisers must
	 * leave as they are (AEFF_Tag::AS_IS): combined with other scripts, an
	 * error in any of them would stop the events, and delayed until the
	 * visitor interacts, view_item and the cart events would come late.
	 *
	 * @param mixed $attributes Script tag attributes.
	 * @return mixed
	 */
	public function script_attributes( $attributes ) {
		$ids = array( self::HANDLE . '-js', self::HANDLE . '-js-before' );
		if ( is_array( $attributes ) && isset( $attributes['id'] ) && in_array( $attributes['id'], $ids, true ) ) {
			$attributes += AEFF_Tag::AS_IS;
		}
		return $attributes;
	}

	/**
	 * The single product template is rendering a product. On its own product
	 * page view_item comes from the query (is_product()); elsewhere, as with
	 * the [product_page] shortcode in a page, the product is noted here for
	 * its own view_item.
	 */
	public function collect_single_product() {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		// The main query, not the current one: the shortcode swaps in a query
		// of its own while it renders.
		$main = isset( $GLOBALS['wp_the_query'] ) ? $GLOBALS['wp_the_query'] : null;
		$id   = $product->get_id();
		$own  = $main instanceof WP_Query && $main->is_singular( 'product' ) && (int) $main->get_queried_object_id() === $id;
		if ( $own || in_array( $id, $this->single_products, true ) ) {
			return;
		}
		$this->single_products[] = $id;
	}

	/**
	 * Which product list the current classic loop is.
	 *
	 * List names are fixed English values so reports stay comparable across
	 * site languages. Search terms are never included.
	 *
	 * @return string[] List ID and list name.
	 */
	private function current_list() {
		$loop = (string) wc_get_loop_prop( 'name' );
		switch ( $loop ) {
			case 'related':
				return array( 'related_products', 'Related products' );
			case 'up-sells':
				return array( 'upsells', 'Upsells' );
			case 'cross-sells':
				return array( 'cross_sells', 'Cross-sells' );
			case '':
				break;
			default:
				// Shortcode loops: products, sale_products, best_selling_products...
				$key = sanitize_key( $loop );
				return array( $key, ucfirst( str_replace( array( '_', '-' ), ' ', $key ) ) );
		}

		// The main product loop of an archive.
		if ( is_search() ) {
			return array( 'search_results', 'Search results' );
		}
		if ( is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$labels = array(
					'product_cat'   => 'Category',
					'product_tag'   => 'Tag',
					'product_brand' => 'Brand',
				);
				$label  = isset( $labels[ $term->taxonomy ] ) ? $labels[ $term->taxonomy ] : 'Products';
				return array( sanitize_key( $term->taxonomy ) . '_' . (int) $term->term_id, $label . ': ' . $term->name );
			}
		}
		if ( is_shop() || is_post_type_archive( 'product' ) ) {
			return array( 'shop', 'Shop' );
		}
		return array( 'products', 'Products' );
	}

	/**
	 * Collect the product of the current classic loop item and mark its card
	 * so a click on it can be reported as select_item.
	 */
	public function collect_loop_item() {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		list( $list_id, $list_name ) = $this->current_list();

		if ( ! isset( $this->lists[ $list_id ] ) ) {
			$offset = 0;
			if ( '' === (string) wc_get_loop_prop( 'name' ) && wc_get_loop_prop( 'is_paginated' ) ) {
				$offset = max( 0, (int) wc_get_loop_prop( 'current_page' ) - 1 ) * max( 0, (int) wc_get_loop_prop( 'per_page' ) );
			}
			$this->lists[ $list_id ] = array(
				'name'   => $list_name,
				'offset' => $offset,
				'items'  => array(),
			);
		}

		$index = $this->lists[ $list_id ]['offset'] + count( $this->lists[ $list_id ]['items'] );
		$item  = AEFF_Items::from_product(
			$product,
			array(
				'index'          => $index,
				'item_list_id'   => $list_id,
				'item_list_name' => $list_name,
			)
		);
		if ( ! $item ) {
			return;
		}
		$this->lists[ $list_id ]['items'][] = $item;

		echo wp_kses(
			self::loop_marker( $list_id, $index ),
			array(
				'span' => array(
					'class'           => true,
					'data-aeff-list'  => true,
					'data-aeff-index' => true,
					'hidden'          => true,
				),
			)
		);
	}

	/**
	 * The hidden marker in a product card that ties a click to its list item.
	 *
	 * @param string $list_id List ID.
	 * @param int    $index   Item index.
	 * @return string HTML, attributes escaped.
	 */
	public static function loop_marker( $list_id, $index ) {
		return sprintf(
			'<span class="aeff-loop-item" data-aeff-list="%1$s" data-aeff-index="%2$s" hidden></span>',
			esc_attr( (string) $list_id ),
			esc_attr( (string) (int) $index )
		);
	}

	/**
	 * Build one event. value = sum of the items' unrounded line totals (unit
	 * price after discounts, excluding tax, times quantity); never shipping or
	 * tax. The line totals are removed from the items before output.
	 *
	 * @param string      $name     Event name.
	 * @param array       $items    Items.
	 * @param array       $params   Extra ecommerce parameters.
	 * @param string|null $currency Currency, or null for list events (no value).
	 * @return array|null
	 */
	public function event( $name, array $items, array $params, $currency ) {
		$items = array_slice( array_values( array_filter( $items ) ), 0, AEFF_Items::MAX_ITEMS );
		if ( ! $items ) {
			return null;
		}
		$value = 0.0;
		foreach ( $items as $index => $item ) {
			if ( isset( $item[ AEFF_Items::LINE_TOTAL ] ) ) {
				$value += (float) $item[ AEFF_Items::LINE_TOTAL ];
				unset( $items[ $index ][ AEFF_Items::LINE_TOTAL ] );
			} else {
				$value += ( isset( $item['price'] ) ? (float) $item['price'] : 0.0 ) * ( isset( $item['quantity'] ) ? (float) $item['quantity'] : 0.0 );
			}
		}
		$ecommerce = array();
		if ( null !== $currency ) {
			$ecommerce['currency'] = (string) $currency;
			$ecommerce['value']    = AEFF_Items::money( $value );
		}
		$ecommerce          = array_merge( $ecommerce, $params );
		$ecommerce['items'] = $items;
		return array(
			'event'     => $name,
			'ecommerce' => $ecommerce,
		);
	}

	/**
	 * Items of the current cart.
	 *
	 * @return array
	 */
	private function cart_items() {
		$cart  = WC()->cart;
		$items = array();
		if ( $cart ) {
			foreach ( $cart->get_cart() as $line ) {
				$items[] = AEFF_Items::from_cart_item( $line );
			}
		}
		return $items;
	}

	/**
	 * Events of this page view, in the order they happened. Each event is
	 * built on its own (AEFF_Guard::attempt()): an error in one, for example
	 * in an aeff_item callback for one product, drops that event only.
	 *
	 * @return array
	 */
	public function page_events() {
		$events = array();

		if ( is_product() ) {
			$events[] = AEFF_Guard::attempt( array( $this, 'view_item_event' ), 'view_item' );
		}
		foreach ( $this->single_products as $product_id ) {
			$events[] = AEFF_Guard::attempt( array( $this, 'view_item_event' ), 'view_item', null, array( $product_id ) );
		}

		foreach ( $this->lists as $list_id => $list ) {
			foreach ( array_chunk( $list['items'], AEFF_Items::MAX_ITEMS ) as $chunk ) {
				$events[] = AEFF_Guard::attempt(
					array( $this, 'event' ),
					'view_item_list',
					null,
					array(
						'view_item_list',
						$chunk,
						array(
							'item_list_id'   => AEFF_Items::text( $list_id ),
							'item_list_name' => AEFF_Items::text( $list['name'] ),
						),
						null,
					)
				);
			}
		}

		if ( is_cart() ) {
			$events[] = AEFF_Guard::attempt( array( $this, 'view_cart_event' ), 'view_cart' );
		}

		if ( is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' ) ) {
			$events[] = AEFF_Guard::attempt( array( $this, 'begin_checkout_event' ), 'begin_checkout' );
		}

		$entries = array();
		foreach ( array_filter( $events ) as $event ) {
			$entries[] = array( 'data' => $event );
		}
		return $entries;
	}

	/**
	 * The view_item event of the product page, or of another product shown
	 * with the single product template.
	 *
	 * @param int $product_id Product ID; the queried product when 0.
	 * @return array|null
	 */
	public function view_item_event( $product_id = 0 ) {
		$product = wc_get_product( $product_id ? $product_id : get_queried_object_id() );
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		return $this->event( 'view_item', array( AEFF_Items::from_product( $product ) ), array(), get_woocommerce_currency() );
	}

	/**
	 * The view_cart event of the cart page.
	 *
	 * @return array|null
	 */
	public function view_cart_event() {
		return $this->event( 'view_cart', $this->cart_items(), array(), get_woocommerce_currency() );
	}

	/**
	 * The begin_checkout event of the checkout page.
	 *
	 * @return array|null
	 */
	public function begin_checkout_event() {
		$params  = array();
		$coupons = WC()->cart ? self::coupon_codes( WC()->cart->get_applied_coupons(), 'begin_checkout' ) : '';
		if ( '' !== $coupons ) {
			$params['coupon'] = $coupons;
		}
		return $this->event( 'begin_checkout', $this->cart_items(), $params, get_woocommerce_currency() );
	}

	/**
	 * Coupon codes sent with begin_checkout and purchase, as one
	 * comma-separated string.
	 *
	 * Left out: every code when the "Send coupon codes" setting is off. By
	 * default (the aeff_coupon_codes filter can change this): coupons limited
	 * to particular email addresses, coupons whose discount type is not one
	 * of WooCommerce's own (store credit and gift cards from extensions), and
	 * codes that are not (or no longer) a published coupon, including codes
	 * WooCommerce cannot load at all (its code-to-ID cache can still point at
	 * a coupon deleted outside WooCommerce, and then WC_Coupon throws).
	 * Always, after the filter: codes containing "@".
	 *
	 * @param array  $codes Coupon codes applied to the cart or the order.
	 * @param string $event begin_checkout or purchase.
	 * @return string
	 */
	public static function coupon_codes( $codes, $event ) {
		if ( ! AEFF_Settings::get( 'coupon_codes' ) ) {
			return '';
		}
		$codes = array_values( array_filter( array_map( 'strval', (array) $codes ) ) );
		$kept  = array();
		foreach ( $codes as $code ) {
			try {
				$coupon = new WC_Coupon( $code );
			} catch ( Exception $e ) {
				continue;
			}
			if ( ! $coupon->get_id() || 'publish' !== get_post_status( $coupon->get_id() ) ) {
				continue;
			}
			if ( array_filter( (array) $coupon->get_email_restrictions() ) ) {
				continue;
			}
			if ( ! in_array( $coupon->get_discount_type(), self::CORE_COUPON_TYPES, true ) ) {
				continue;
			}
			$kept[] = $code;
		}

		/**
		 * Filters the coupon codes sent with begin_checkout and purchase.
		 *
		 * Return only codes that cannot identify a customer. Codes containing
		 * "@" are removed after this filter, whatever it returns.
		 *
		 * @param string[] $kept  Codes kept by the plugin's rules.
		 * @param string   $event begin_checkout or purchase.
		 * @param string[] $codes All codes applied to the cart or the order.
		 */
		$kept = apply_filters( 'aeff_coupon_codes', $kept, $event, $codes );

		$clean = array();
		foreach ( (array) $kept as $code ) {
			$code = AEFF_Items::text( $code );
			if ( '' !== $code && false === strpos( $code, '@' ) ) {
				$clean[] = $code;
			}
		}
		return implode( ',', array_unique( $clean ) );
	}

	/**
	 * Attach this page's own events (never queued cart events) to the page
	 * script, with the endpoint it fetches queued events from and whether this
	 * is the cart or checkout page (where it always fetches: removing the last
	 * item also removes WooCommerce's cart cookies). On the order received
	 * page, also the purchase and the endpoint where the script claims it.
	 */
	public function attach_data() {
		$data = array(
			'events'   => AEFF_Guard::attempt( array( $this, 'page_events' ), 'page_events', array() ),
			'endpoint' => WC_AJAX::get_endpoint( self::AJAX_ACTION ),
			'cartPage' => is_cart() || is_checkout(),
		);
		if ( $this->purchase ) {
			$data['purchase']         = $this->purchase;
			$data['purchaseEndpoint'] = WC_AJAX::get_endpoint( self::PURCHASE_ACTION );
		}
		wp_add_inline_script( self::HANDLE, 'window.aeffData = ' . AEFF_Tag::json( $data ) . ';', 'before' );
	}

	// Purchase.

	/**
	 * Order received page: build the purchase event for the page script,
	 * unless a page already claimed it. Nothing is marked here: the script
	 * claims the order once the page runs (ajax_purchase()).
	 *
	 * The purchase carries the order ID and the key that passed
	 * key_is_valid(), which the claim needs. The key is in this page's own
	 * address already, and the page is only shown to its holder.
	 *
	 * @param int $order_id Order ID.
	 */
	public function on_thankyou( $order_id ) {
		if ( ! $this->output || null !== $this->purchase ) {
			return;
		}
		// A prefetched or prerendered page carries the purchase too: printing
		// it uses nothing up, and the script claims it only once the page is
		// shown.
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		// The order key in the link is WooCommerce's own access check for this
		// page, read the way WooCommerce reads it (its filter included).
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = (string) apply_filters( 'woocommerce_thankyou_order_key', $key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter for this value.
		if ( '' === $key || ! $order->key_is_valid( $key ) ) {
			return;
		}
		if ( $order->has_status( self::EXCLUDED_STATUSES ) || ! self::within_claim_lifetime( $order ) ) {
			return;
		}
		if ( $order->get_meta( self::META_TRACKED, true ) || AEFF_Claims::exists( $order->get_id() ) ) {
			return;
		}

		$event = $this->purchase_event( $order );
		if ( ! $event ) {
			return;
		}

		$this->purchase = array(
			'id'    => 'purchase-' . $order->get_id(),
			'order' => $order->get_id(),
			'key'   => $key,
			'data'  => $event,
		);
	}

	/**
	 * Claim an order's purchase for the page script (POST
	 * ?wc-ajax=aeff_purchase with order, key and the page's random token).
	 *
	 * Answers only { push: true|false }, never order data. Only a script on
	 * this site's own origin gets an answer, as for the event queue. No nonce:
	 * the order key is the access check, as on WooCommerce's own order
	 * received page.
	 */
	public function ajax_purchase() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			wp_send_json( array( 'push' => false ), 405 );
		}
		if ( ! AEFF_Context::is_same_origin_script_request() ) {
			wp_send_json( array( 'push' => false ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The order key is the access check (see above).
		$order_id = isset( $_POST['order'] ) ? absint( wp_unslash( $_POST['order'] ) ) : 0;
		$key      = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$token    = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$push = $this->claim_purchase( $order_id, $key, $token );
		if ( null === $push ) {
			// The claim could not be written: the script retries once.
			wp_send_json( array( 'push' => false ), 503 );
		}
		wp_send_json( array( 'push' => $push ) );
	}

	/**
	 * Whether the page holding $token may push the order's purchase.
	 *
	 * No, without claiming, when the visitor is not tracked, the token is not
	 * 128 bits in hex, the order is missing, the key is not the order's, the
	 * order has an excluded status, or its purchase window has closed (30
	 * days from its creation, or from its payment if that was later). An order already marked is not
	 * claimed again: only the page that claimed it gets yes again (a retry
	 * within AEFF_Claims::RETRY_WINDOW, after its first answer was lost).
	 * Otherwise the first claim wins and marks the order. The claim row is
	 * the source of truth, so a failure while marking (another plugin's
	 * order hook throwing during the save, say) is logged and the answer is
	 * still yes.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $key      Order key.
	 * @param string $token    The page's random token.
	 * @return bool|null Push, or null when the claim could not be written.
	 */
	public function claim_purchase( $order_id, $key, $token ) {
		if ( ! AEFF_Context::visitor_tracked() || ! preg_match( '/^[0-9a-f]{32}$/', (string) $token ) ) {
			return false;
		}
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof WC_Order || '' === (string) $key || ! $order->key_is_valid( (string) $key ) ) {
			return false;
		}
		if ( $order->has_status( self::EXCLUDED_STATUSES ) || ! self::within_claim_lifetime( $order ) ) {
			return false;
		}
		if ( $order->get_meta( self::META_TRACKED, true ) ) {
			return AEFF_Claims::RETRY === AEFF_Claims::check( $order->get_id(), $token );
		}

		$claim = AEFF_Claims::claim( $order->get_id(), $token );
		if ( AEFF_Claims::ERROR === $claim ) {
			return null;
		}
		if ( AEFF_Claims::WON !== $claim ) {
			return AEFF_Claims::RETRY === $claim;
		}
		try {
			self::mark_tracked( $order );
		} catch ( Throwable $e ) {
			AEFF_Guard::log( 'mark_tracked', $e );
		}
		AEFF_Guard::attempt( array( 'AEFF_Claims', 'schedule' ), 'schedule' );
		return true;
	}

	/**
	 * Whether the order's purchase window is open: at most
	 * AEFF_Claims::LIFETIME (30 days) since the later of the order's creation
	 * and its payment (GMT), so an order paid later than it was placed gets
	 * 30 days from its payment. Outside the window purchase is never sent:
	 * the claim row, which is the only guard when marking the order failed,
	 * lives LIFETIME from its time, and that time is never earlier than the
	 * window's start (a claim after payment is later than it; a claim before
	 * payment is moved up to the payment time, see on_status_changed()).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function within_claim_lifetime( WC_Order $order ) {
		$start = 0;
		foreach ( array( $order->get_date_created(), $order->get_date_paid() ) as $date ) {
			if ( $date instanceof WC_DateTime ) {
				$start = max( $start, $date->getTimestamp() );
			}
		}
		return $start > 0 && $start >= time() - AEFF_Claims::LIFETIME;
	}

	/**
	 * An order's status changed. When it is now paid but not marked (its
	 * purchase was claimed while it was still unpaid and marking failed),
	 * its claim row is moved up to the payment time: the purchase window now
	 * runs 30 days from the payment (within_claim_lifetime()), and the row
	 * must outlive it so the purchase cannot be sent a second time.
	 *
	 * @param int           $order_id Order ID.
	 * @param string        $from     Previous status (unused).
	 * @param string        $to       New status (unused).
	 * @param WC_Order|null $order    Order.
	 */
	public function on_status_changed( $order_id, $from = '', $to = '', $order = null ) {
		unset( $from, $to );
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order instanceof WC_Order ) {
			self::move_claim_to_payment( $order );
		}
	}

	/**
	 * Before an order is saved: when the save records a new payment date
	 * without a status change (a payment gateway or the order screen setting
	 * it), remember the order for on_after_order_save(). The change is only
	 * known before the save, which applies it. Any other save costs this one
	 * look at the order's pending changes and nothing else.
	 *
	 * @param WC_Order $order Order.
	 */
	public function on_before_order_save( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( array_key_exists( 'date_paid', $order->get_changes() ) ) {
			$this->paid_saves[ spl_object_id( $order ) ] = true;
		} elseif ( $this->paid_saves ) {
			unset( $this->paid_saves[ spl_object_id( $order ) ] );
		}
	}

	/**
	 * After an order was saved with a new payment date: move its claim row up
	 * to the stored payment date, as on_status_changed() does.
	 *
	 * @param WC_Order $order Order.
	 */
	public function on_after_order_save( $order ) {
		if ( ! $this->paid_saves || ! $order instanceof WC_Order || ! isset( $this->paid_saves[ spl_object_id( $order ) ] ) ) {
			return;
		}
		unset( $this->paid_saves[ spl_object_id( $order ) ] );
		self::move_claim_to_payment( $order );
	}

	/**
	 * Move a paid order's claim row up to its payment time, unless the order
	 * is marked; forward only (AEFF_Claims::extend()).
	 *
	 * @param WC_Order $order Order.
	 */
	private static function move_claim_to_payment( WC_Order $order ) {
		if ( $order->get_meta( self::META_TRACKED, true ) ) {
			return;
		}
		$paid = $order->get_date_paid();
		if ( $paid instanceof WC_DateTime ) {
			AEFF_Claims::extend( $order->get_id(), $paid->getTimestamp() );
		}
	}

	/**
	 * Mark the order as tracked.
	 *
	 * Normally only the meta row is written, without a full order save, so
	 * WooCommerce fires no "order updated" hooks or webhooks. On the order
	 * tables (HPOS) WooCommerce turns a meta change into a full save unless
	 * its documented filter (WooCommerce 8.8+) says otherwise, so the filter
	 * returns false for this one write.
	 *
	 * With HPOS compatibility mode on (data sync between the posts tables and
	 * the order tables, whichever is authoritative), a meta-only write reaches
	 * one copy of the order and WooCommerce does not see it as out of sync, so
	 * after a switch of storage the order would send purchase again. In that
	 * set-up only, the order is saved in full, which writes the marker to both
	 * copies and does fire the order update hooks.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function mark_tracked( WC_Order $order ) {
		$order->update_meta_data( self::META_TRACKED, (string) time() );
		if ( self::orders_sync_enabled() ) {
			$order->save();
			return;
		}
		$no_full_save = static function () {
			return false;
		};
		add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $no_full_save, PHP_INT_MAX );
		$order->save_meta_data();
		remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $no_full_save, PHP_INT_MAX );
	}

	/**
	 * Mark the orders among $order_ids that still exist and carry no marker,
	 * for the cleanup of their claim rows (AEFF_Claims::cleanup()). One query
	 * on the order storage in use (the posts tables or the order tables)
	 * finds them; only those orders are loaded and marked. Orders that no
	 * longer exist are skipped. An error while loading or marking one order
	 * (another plugin's order hook throwing a TypeError, say) is logged, and
	 * that order is returned so its row stays; the other orders go on.
	 *
	 * A marker write can also fail without an error (a database error, or a
	 * filter refusing the meta write). So when orders were marked, one more
	 * query reads the marker back for them, and those still without it are
	 * logged and returned too.
	 *
	 * With HPOS compatibility mode on, marking saves the whole order (see
	 * mark_tracked()), so WooCommerce's order update hooks and webhooks fire
	 * for these orders, as they do when a claim marks an order.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return int[] The orders that could not be marked.
	 */
	public static function mark_unmarked( array $order_ids ) {
		$failed = array();
		$marked = array();
		foreach ( self::unmarked_orders( $order_ids ) as $order_id ) {
			try {
				$order = wc_get_order( $order_id );
				if ( $order instanceof WC_Order ) {
					self::mark_tracked( $order );
					$marked[] = $order_id;
				}
			} catch ( Throwable $e ) {
				AEFF_Guard::log( 'mark_tracked', $e );
				$failed[] = $order_id;
			}
		}
		if ( $marked ) {
			foreach ( self::unmarked_orders( $marked ) as $order_id ) {
				AEFF_Guard::log( 'mark_tracked', new UnexpectedValueException( 'The marker was not saved.' ) );
				$failed[] = $order_id;
			}
		}
		return $failed;
	}

	/**
	 * The orders among $order_ids that exist in the order storage in use (the
	 * posts tables or the order tables) and have no marker there, read with
	 * one query that sees the current state.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return int[]
	 */
	private static function unmarked_orders( array $order_ids ) {
		global $wpdb;
		$order_ids = array_values( array_unique( array_filter( array_map( 'intval', $order_ids ) ) ) );
		if ( ! $order_ids ) {
			return array();
		}
		$in   = implode( ', ', array_fill( 0, count( $order_ids ), '%d' ) );
		$util = '\Automattic\WooCommerce\Utilities\OrderUtil';
		if ( class_exists( $util ) && call_user_func( array( $util, 'custom_orders_table_usage_is_enabled' ) ) ) {
			$orders = call_user_func( array( $util, 'get_table_for_orders' ) );
			$meta   = call_user_func( array( $util, 'get_table_for_order_meta' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A read for the cleanup, which must see the current state; $in holds only placeholders.
			$unmarked = $wpdb->get_col( $wpdb->prepare( "SELECT o.id FROM %i o LEFT JOIN %i m ON m.order_id = o.id AND m.meta_key = %s WHERE o.id IN ($in) AND m.order_id IS NULL", array_merge( array( $orders, $meta, self::META_TRACKED ), $order_ids ) ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- As above.
			$unmarked = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.ID IN ($in) AND m.post_id IS NULL", array_merge( array( self::META_TRACKED ), $order_ids ) ) );
		}
		return array_map( 'intval', (array) $unmarked );
	}

	/**
	 * Whether HPOS compatibility mode keeps the posts tables and the order
	 * tables in sync.
	 *
	 * @return bool
	 */
	private static function orders_sync_enabled() {
		$util = '\Automattic\WooCommerce\Utilities\OrderUtil';
		if ( class_exists( $util ) && method_exists( $util, 'custom_orders_table_data_sync_is_enabled' ) ) {
			return (bool) call_user_func( array( $util, 'custom_orders_table_data_sync_is_enabled' ) );
		}
		return 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled' );
	}

	/**
	 * The purchase event. transaction_id is the order number, never empty and
	 * never anything about the customer.
	 *
	 * @param WC_Order $order Order.
	 * @return array|null
	 */
	private function purchase_event( WC_Order $order ) {
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $line ) {
			if ( $line instanceof WC_Order_Item_Product ) {
				$items[] = AEFF_Items::from_order_item( $line );
			}
		}

		$number = AEFF_Items::text( $order->get_order_number() );
		if ( '' === $number ) {
			$number = (string) $order->get_id();
		}
		$params  = array(
			'transaction_id' => $number,
			'tax'            => AEFF_Items::money( $order->get_total_tax() ),
			'shipping'       => AEFF_Items::money( $order->get_shipping_total() ),
		);
		$coupons = self::coupon_codes( $order->get_coupon_codes(), 'purchase' );
		if ( '' !== $coupons ) {
			$params['coupon'] = $coupons;
		}
		return $this->event( 'purchase', $items, $params, $order->get_currency() );
	}
}
