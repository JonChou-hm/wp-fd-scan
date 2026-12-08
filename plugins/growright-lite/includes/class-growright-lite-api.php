<?php
defined( 'ABSPATH' ) || exit;

// GroWright Lite stores operational data in plugin-owned custom tables. Direct queries are intentional,
// request-scoped, and must reflect current inventory/order state rather than an object cache.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// REST query parameters are read-only selectors; REST permissions/nonces protect state changes.
// phpcs:disable WordPress.Security.NonceVerification.Recommended

final class GroWright_Lite_API {
	public function __construct() { add_action( 'rest_api_init', array( $this, 'routes' ) ); }

	public function routes(): void {
		register_rest_route( 'growright-lite/v1', '/availability', array( 'methods' => 'GET', 'callback' => array( $this, 'availability' ), 'permission_callback' => '__return_true' ) );
		register_rest_route(
			'growright-lite/v1',
			'/orders',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'orders' ), 'permission_callback' => fn() => current_user_can( 'manage_growright_lite' ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'create_order' ), 'permission_callback' => array( $this, 'can_checkout' ) ),
			)
		);
		register_rest_route( 'growright-lite/v1', '/preferences', array( array( 'methods' => 'GET', 'callback' => array( $this, 'preferences' ), 'permission_callback' => 'is_user_logged_in' ), array( 'methods' => 'POST', 'callback' => array( $this, 'save_preferences' ), 'permission_callback' => 'is_user_logged_in' ) ) );
		register_rest_route( 'growright-lite/v1', '/my-customers', array( 'methods' => 'GET', 'callback' => array( $this, 'my_customers' ), 'permission_callback' => 'is_user_logged_in' ) );
		register_rest_route( 'growright-lite/v1', '/requested-dates', array( 'methods' => 'GET', 'callback' => array( $this, 'requested_dates' ), 'permission_callback' => 'is_user_logged_in' ) );
		register_rest_route(
			'growright-lite/v1',
			'/cart',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'cart_get' ), 'permission_callback' => array( $this, 'can_checkout' ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'cart_update' ), 'permission_callback' => array( $this, 'can_checkout' ) ),
				array( 'methods' => 'DELETE', 'callback' => array( $this, 'cart_empty' ), 'permission_callback' => array( $this, 'can_checkout' ) ),
			)
		);
		register_rest_route( 'growright-lite/v1', '/my-orders', array( 'methods' => 'GET', 'callback' => array( $this, 'my_orders' ), 'permission_callback' => 'is_user_logged_in' ) );
		register_rest_route( 'growright-lite/v1', '/customer-order', array( array( 'methods' => 'GET', 'callback' => array( $this, 'customer_order' ), 'permission_callback' => 'is_user_logged_in' ), array( 'methods' => 'POST', 'callback' => array( $this, 'customer_order_update' ), 'permission_callback' => 'is_user_logged_in' ) ) );
	}

	public function can_checkout(): bool {
		$settings = get_option( 'growright_lite_settings', array() );
		return is_user_logged_in() || ! empty( $settings['customer_guest_checkout'] );
	}

	public function availability( WP_REST_Request $r ): WP_REST_Response {
		global $wpdb;
		GroWright_Lite_DB::expire_carts();
		$include_all = (bool) $r->get_param( 'include_all' );

		$products = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id,sku,common_name,botanical_name,category,size,units_per_case,wholesale_price,image_id FROM %i WHERE active=1 ORDER BY common_name,size',
				GroWright_Lite_DB::table( 'products' )
			),
			ARRAY_A
		);
		if ( null === $products ) {
			return new WP_REST_Response( array( 'message' => 'Products could not be loaded: ' . $wpdb->last_error ), 500 );
		}

		$stock_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.product_id,SUM(b.quantity) available FROM %i b JOIN %i c ON c.id=b.column_id WHERE c.active=1 GROUP BY b.product_id',
				GroWright_Lite_DB::table( 'inventory_bins' ),
				GroWright_Lite_DB::table( 'inventory_columns' )
			),
			ARRAY_A
		);
		$stock = array();
		foreach ( (array) $stock_rows as $row ) {
			$stock[ (int) $row['product_id'] ] = (int) $row['available'];
		}

		$price_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT name,group_price FROM %i WHERE group_price IS NOT NULL',
				GroWright_Lite_DB::table( 'sizes' )
			),
			ARRAY_A
		);
		$prices = array();
		foreach ( (array) $price_rows as $row ) {
			$prices[ (string) $row['name'] ] = (float) $row['group_price'];
		}

		$settings    = get_option( 'growright_lite_settings', array() );
		$show_prices = is_user_logged_in() || empty( $settings['prices_logged_in_only'] );
		$results     = array();
		foreach ( $products as $product ) {
			$product['available'] = $stock[ (int) $product['id'] ] ?? 0;
			$product['image_url'] = $product['image_id'] ? wp_get_attachment_image_url( (int) $product['image_id'], 'medium' ) : '';
			if ( array_key_exists( (string) $product['size'], $prices ) ) {
				$product['wholesale_price'] = $prices[ (string) $product['size'] ];
			}
			if ( ! $show_prices ) {
				unset( $product['wholesale_price'] );
			}
			if ( $include_all || $product['available'] > 0 ) {
				$results[] = $product;
			}
		}
		return new WP_REST_Response( $results, 200 );
	}

	private function clean_sort($sort):array{$allowed=array('none','name','category','size');$sort=is_array($sort)?array_values($sort):array();if(!$sort)$sort=array('name','none','none');$clean=array();for($i=0;$i<3;$i++)$clean[]=(isset($sort[$i])&&in_array(sanitize_key($sort[$i]),$allowed,true))?sanitize_key($sort[$i]):($i===0?'name':'none');return$clean;}
	public function preferences():WP_REST_Response{return new WP_REST_Response(array('order_sort'=>$this->clean_sort(get_user_meta(get_current_user_id(),'growright_lite_order_sort',true)),'show_images'=>(bool)get_user_meta(get_current_user_id(),'growright_lite_show_images',true)),200);}
	public function save_preferences(WP_REST_Request $r):WP_REST_Response{$sort=$this->clean_sort($r->get_param('order_sort'));update_user_meta(get_current_user_id(),'growright_lite_order_sort',$sort);if(null!==$r->get_param('show_images'))update_user_meta(get_current_user_id(),'growright_lite_show_images',(bool)$r->get_param('show_images'));return$this->preferences();}
	public function my_customers(): WP_REST_Response {
		global $wpdb;
		$c = GroWright_Lite_DB::table( 'customers' );
		$u = GroWright_Lite_DB::table( 'customer_users' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT c.id,c.name,c.email,c.phone,c.billing_address,c.shipping_address,c.route_id FROM %i c JOIN %i u ON u.customer_id=c.id WHERE u.user_id=%d AND u.access_role='ordering' AND c.active=1 ORDER BY c.name",
				$c,
				$u,
				get_current_user_id()
			),
			ARRAY_A
		);
		return new WP_REST_Response( $rows, 200 );
	}

	public function requested_dates( WP_REST_Request $r ): WP_REST_Response {
		$customer_id = current_user_can( 'manage_growright_lite' ) ? absint( $r->get_param( 'customer_id' ) ) : $this->customer_id( $r->get_param( 'customer_id' ) );
		return new WP_REST_Response( array( 'customer_id' => $customer_id, 'dates' => GroWright_Lite_DB::requested_dates_for_customer( $customer_id, 24 ) ), 200 );
	}

	public function orders(): WP_REST_Response {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id DESC LIMIT 250',
				GroWright_Lite_DB::table( 'orders' )
			)
		);
		return new WP_REST_Response( $rows, 200 );
	}

	public function my_orders(): WP_REST_Response {
		global $wpdb;
		$customer_id = $this->customer_id();
		$settings    = get_option( 'growright_lite_settings', array() );
		$editable    = (array) ( $settings['customer_edit_statuses'] ?? array() );
		$lock        = max( 0, (int) ( $settings['customer_edit_lock_hours'] ?? 24 ) );
		$orders      = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE customer_id=%d ORDER BY id DESC LIMIT 100',
				GroWright_Lite_DB::table( 'orders' ),
				$customer_id
			),
			ARRAY_A
		);
		$cutoff = time() + $lock * 3600;
		foreach ( $orders as &$order ) {
			$delivery = $order['delivery_date']
				? strtotime( $order['delivery_date'] . ' 00:00:00' )
				: ( $order['requested_date'] ? strtotime( $order['requested_date'] . ' 00:00:00' ) : 0 );
			$order['customer_can_edit'] = 'next_available' !== ( $order['delivery_schedule'] ?? '' )
				&& in_array( $order['status'], $editable, true )
				&& ( ! $delivery || $delivery > $cutoff );
		}
		unset( $order );
		return new WP_REST_Response( $orders, 200 );
	}

	private function customer_id( $requested = 0 ): int {
		global $wpdb;
		$requested = absint( $requested );
		if ( ! $requested && isset( $_GET['customer_id'] ) ) {
			$requested = absint( wp_unslash( $_GET['customer_id'] ) );
		}

		$customers = GroWright_Lite_DB::table( 'customers' );
		$users     = GroWright_Lite_DB::table( 'customer_users' );
		$user_id   = get_current_user_id();
		if ( ! $user_id ) return 0;

		if ( $requested ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT c.id FROM %i c JOIN %i u ON u.customer_id=c.id WHERE u.user_id=%d AND u.access_role='ordering' AND c.active=1 AND c.id=%d ORDER BY c.name LIMIT 1",
					$customers,
					$users,
					$user_id,
					$requested
				)
			);
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT c.id FROM %i c JOIN %i u ON u.customer_id=c.id WHERE u.user_id=%d AND u.access_role='ordering' AND c.active=1 ORDER BY c.name LIMIT 1",
				$customers,
				$users,
				$user_id
			)
		);
	}

	private function guest_session_key( WP_REST_Request $r ) {
		$token = sanitize_text_field( (string) ( $r->get_param( 'guest_token' ) ?? '' ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/i', $token ) ) {
			return new WP_Error( 'growright_lite_guest_session', 'Guest checkout session is missing or invalid. Refresh the page and try again.', array( 'status' => 400 ) );
		}
		return hash_hmac( 'sha256', strtolower( $token ), wp_salt( 'auth' ) );
	}

	private function cart_identity( WP_REST_Request $r ) {
		$settings = get_option( 'growright_lite_settings', array() );
		$user_id = get_current_user_id();
		$requested_customer = absint( $r->get_param( 'customer_id' ) );

		if ( $user_id ) {
			if ( $requested_customer ) {
				$customer_id = $this->customer_id( $requested_customer );
				if ( ! $customer_id ) {
					return new WP_Error( 'growright_lite_customer_access', 'This login does not have ordering permission for that customer.', array( 'status' => 403 ) );
				}
				return array( 'user_id' => $user_id, 'customer_id' => $customer_id, 'session_key' => '' );
			}

			$existing_customer = $this->customer_id();
			if ( ! $existing_customer && ! empty( $settings['customer_self_registration'] ) ) {
				return array( 'user_id' => $user_id, 'customer_id' => 0, 'session_key' => '' );
			}
			return new WP_Error( 'growright_lite_customer_required', 'Select a customer account before using the cart.', array( 'status' => 403 ) );
		}

		if ( empty( $settings['customer_guest_checkout'] ) ) {
			return new WP_Error( 'growright_lite_guest_disabled', 'Guest checkout is not enabled.', array( 'status' => 403 ) );
		}
		$session_key = $this->guest_session_key( $r );
		if ( is_wp_error( $session_key ) ) return $session_key;
		return array( 'user_id' => 0, 'customer_id' => 0, 'session_key' => $session_key );
	}

	private function cart_id_for_identity( array $identity, bool $active_only = false ): int {
		global $wpdb;
		$status = $active_only ? "status='active'" : "status IN ('active','inactive')";
		if ( $identity['session_key'] ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM %i WHERE user_id=0 AND customer_id=0 AND session_key=%s AND {$status} ORDER BY id DESC LIMIT 1",
					GroWright_Lite_DB::table( 'carts' ),
					$identity['session_key']
				)
			);
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE user_id=%d AND customer_id=%d AND session_key='' AND {$status} ORDER BY id DESC LIMIT 1",
				GroWright_Lite_DB::table( 'carts' ),
				$identity['user_id'],
				$identity['customer_id']
			)
		);
	}

	private function cart_response( int $cart_id ): WP_REST_Response {
		global $wpdb;
		$cart = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', GroWright_Lite_DB::table( 'carts' ), $cart_id ), ARRAY_A );
		$items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_id=%d', GroWright_Lite_DB::table( 'cart_items' ), $cart_id ), ARRAY_A );
		if ( is_array( $cart ) ) unset( $cart['session_key'] );
		return new WP_REST_Response( array( 'cart' => $cart, 'items' => $items, 'ask_continue' => ( $cart && 'inactive' === $cart['status'] ) ), 200 );
	}

	public function cart_get( WP_REST_Request $r ): WP_REST_Response {
		GroWright_Lite_DB::expire_carts();
		$identity = $this->cart_identity( $r );
		if ( is_wp_error( $identity ) ) return new WP_REST_Response( array( 'message' => $identity->get_error_message() ), (int) ( $identity->get_error_data()['status'] ?? 400 ) );
		$cart_id = $this->cart_id_for_identity( $identity );
		return $cart_id ? $this->cart_response( $cart_id ) : new WP_REST_Response( array( 'cart' => null, 'items' => array(), 'ask_continue' => false ), 200 );
	}

	public function cart_update( WP_REST_Request $r ): WP_REST_Response {
		global $wpdb;
		GroWright_Lite_DB::expire_carts();
		$identity = $this->cart_identity( $r );
		if ( is_wp_error( $identity ) ) return new WP_REST_Response( array( 'message' => $identity->get_error_message() ), (int) ( $identity->get_error_data()['status'] ?? 400 ) );
		$carts = GroWright_Lite_DB::table( 'carts' );
		$items = GroWright_Lite_DB::table( 'cart_items' );
		$action = sanitize_key( $r->get_param( 'cart_action' ) ?? '' );
		$cart_id = $this->cart_id_for_identity( $identity );
		$cart = $cart_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $carts, $cart_id ) ) : null;
		if ( $cart && 'empty' === $action ) return $this->cart_empty( $r );

		$minutes = max( 1, (int) ( get_option( 'growright_lite_settings', array() )['cart_hold_minutes'] ?? 30 ) );
		$expires = gmdate( 'Y-m-d H:i:s', time() + $minutes * 60 );
		if ( ! $cart ) {
			$now = current_time( 'mysql' );
			$wpdb->insert( $carts, array( 'user_id' => $identity['user_id'], 'customer_id' => $identity['customer_id'], 'session_key' => $identity['session_key'], 'status' => 'active', 'expires_at' => $expires, 'created_at' => $now, 'updated_at' => $now ) );
			$cart = (object) array( 'id' => (int) $wpdb->insert_id, 'status' => 'active' );
		}

		if ( 'continue' === $action && 'inactive' === $cart->status ) {
			$wpdb->update( $carts, array( 'status' => 'active', 'expires_at' => $expires, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $cart->id ) );
			$existing = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_id=%d', $items, $cart->id ) );
			foreach ( $existing as $item ) {
				GroWright_Lite_DB::release_sources( 'cart', (int) $item->id );
				$missing = GroWright_Lite_DB::reserve_bins( (int) $item->product_id, (int) $item->quantity, 'cart', (int) $item->id );
				$wpdb->update( $items, array( 'unavailable' => $missing ), array( 'id' => $item->id ) );
			}
			return $this->cart_response( (int) $cart->id );
		}
		if ( 'inactive' === $cart->status ) return $this->cart_response( (int) $cart->id );
		if ( 'touch' === $action ) {
			$wpdb->update( $carts, array( 'expires_at' => $expires, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $cart->id ) );
			return $this->cart_response( (int) $cart->id );
		}

		$product_id = absint( $r->get_param( 'product_id' ) );
		$quantity = absint( $r->get_param( 'quantity' ) );
		if ( ! $product_id ) return new WP_REST_Response( array( 'message' => 'A valid product ID is required. Reload the order form and try again.' ), 400 );
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d AND active=1', GroWright_Lite_DB::table( 'products' ), $product_id ) ) ) return new WP_REST_Response( array( 'message' => 'Product ' . $product_id . ' is no longer available in the catalog. The product list has been refreshed.', 'product_id' => $product_id ), 409 );
		$item_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE cart_id=%d AND product_id=%d', $items, $cart->id, $product_id ) );
		if ( $item_id ) GroWright_Lite_DB::release_sources( 'cart', $item_id );
		if ( ! $quantity ) {
			if ( $item_id ) $wpdb->delete( $items, array( 'id' => $item_id ) );
		} else {
			if ( ! $item_id ) {
				$wpdb->insert( $items, array( 'cart_id' => $cart->id, 'product_id' => $product_id, 'quantity' => $quantity, 'unavailable' => 0 ) );
				$item_id = (int) $wpdb->insert_id;
			} else {
				$wpdb->update( $items, array( 'quantity' => $quantity ), array( 'id' => $item_id ) );
			}
			$missing = GroWright_Lite_DB::reserve_bins( $product_id, $quantity, 'cart', $item_id );
			$wpdb->update( $items, array( 'unavailable' => $missing ), array( 'id' => $item_id ) );
		}
		$wpdb->update( $carts, array( 'expires_at' => $expires, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $cart->id ) );
		return $this->cart_response( (int) $cart->id );
	}

	public function cart_empty( WP_REST_Request $r ): WP_REST_Response {
		global $wpdb;
		$identity = $this->cart_identity( $r );
		if ( is_wp_error( $identity ) ) return new WP_REST_Response( array( 'message' => $identity->get_error_message() ), (int) ( $identity->get_error_data()['status'] ?? 400 ) );
		$carts = GroWright_Lite_DB::table( 'carts' );
		$items = GroWright_Lite_DB::table( 'cart_items' );
		$cart_id = $this->cart_id_for_identity( $identity );
		if ( $cart_id ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE cart_id=%d', $items, $cart_id ) );
			foreach ( $ids as $id ) GroWright_Lite_DB::release_sources( 'cart', (int) $id );
			$wpdb->delete( $items, array( 'cart_id' => $cart_id ) );
			$wpdb->update( $carts, array( 'status' => 'emptied', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $cart_id ) );
		}
		return new WP_REST_Response( array( 'cart' => null, 'items' => array() ), 200 );
	}

	private function clean_customer_data( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$name = sanitize_text_field( $raw['name'] ?? '' );
		$email = sanitize_email( $raw['email'] ?? '' );
		$phone = sanitize_text_field( $raw['phone'] ?? '' );
		$billing = sanitize_textarea_field( $raw['billing_address'] ?? '' );
		$shipping = sanitize_textarea_field( $raw['shipping_address'] ?? '' );
		if ( ! $name ) return new WP_Error( 'growright_lite_customer_name', 'Enter a company or customer name.', array( 'status' => 400 ) );
		if ( ! $email || ! is_email( $email ) ) return new WP_Error( 'growright_lite_customer_email', 'Enter a valid customer email address.', array( 'status' => 400 ) );
		if ( ! $shipping ) return new WP_Error( 'growright_lite_customer_shipping', 'Enter a shipping address.', array( 'status' => 400 ) );
		if ( ! $billing ) $billing = $shipping;
		return array( 'name' => $name, 'email' => $email, 'phone' => $phone, 'billing_address' => $billing, 'shipping_address' => $shipping );
	}

	public function create_order( WP_REST_Request $r ): WP_REST_Response {
		global $wpdb;
		$settings = get_option( 'growright_lite_settings', array() );
		$user_id = get_current_user_id();
		$requested_customer_id = absint( $r->get_param( 'customer_id' ) );
		$identity = $this->cart_identity( $r );
		if ( is_wp_error( $identity ) ) return new WP_REST_Response( array( 'message' => $identity->get_error_message() ), (int) ( $identity->get_error_data()['status'] ?? 400 ) );
		$active_cart = $this->cart_id_for_identity( $identity, true );
		if ( ! $active_cart ) return new WP_REST_Response( array( 'message' => 'Your cart is no longer active. Reopen the cart and check availability before submitting.' ), 409 );

		$reserved = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ci.id cart_item_id,ci.product_id,COALESCE(SUM(cs.quantity),0) quantity FROM %i ci LEFT JOIN %i cs ON cs.cart_item_id=ci.id WHERE ci.cart_id=%d GROUP BY ci.id,ci.product_id',
				GroWright_Lite_DB::table( 'cart_items' ),
				GroWright_Lite_DB::table( 'cart_item_sources' ),
				$active_cart
			),
			ARRAY_A
		);
		$has_quantity = false;
		foreach ( $reserved as $row ) if ( (float) $row['quantity'] > 0 ) { $has_quantity = true; break; }
		if ( ! $has_quantity ) return new WP_REST_Response( array( 'message' => 'No available items remain in this cart.' ), 409 );

		$profile = $this->clean_customer_data( $r->get_param( 'customer_data' ) );
		if ( is_wp_error( $profile ) ) return new WP_REST_Response( array( 'message' => $profile->get_error_message() ), (int) ( $profile->get_error_data()['status'] ?? 400 ) );

		$customers = GroWright_Lite_DB::table( 'customers' );
		$links = GroWright_Lite_DB::table( 'customer_users' );
		$customer = null;
		$created_customer = false;
		$now = current_time( 'mysql' );

		if ( $user_id && $requested_customer_id ) {
			$customer = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT c.* FROM %i c JOIN %i cu ON cu.customer_id=c.id WHERE cu.user_id=%d AND cu.access_role='ordering' AND c.active=1 AND c.id=%d LIMIT 1",
					$customers,
					$links,
					$user_id,
					$requested_customer_id
				)
			);
			if ( ! $customer ) return new WP_REST_Response( array( 'message' => 'This login does not have ordering permission for that customer.' ), 403 );
			$wpdb->update( $customers, $profile + array( 'updated_at' => $now ), array( 'id' => (int) $customer->id ) );
			$customer = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $customers, (int) $customer->id ) );
		} elseif ( $user_id ) {
			if ( empty( $settings['customer_self_registration'] ) ) return new WP_REST_Response( array( 'message' => 'Customer self registration is not enabled.' ), 403 );
			$wpdb->insert( $customers, $profile + array( 'route_id' => null, 'active' => 1, 'created_at' => $now, 'updated_at' => $now ) );
			$customer_id = (int) $wpdb->insert_id;
			if ( ! $customer_id ) return new WP_REST_Response( array( 'message' => 'Customer account could not be created.' ), 500 );
			foreach ( array( 'ordering', 'account' ) as $role ) $wpdb->insert( $links, array( 'customer_id' => $customer_id, 'user_id' => $user_id, 'access_role' => $role, 'created_at' => $now ) );
			$customer = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $customers, $customer_id ) );
			$created_customer = true;
		} else {
			if ( empty( $settings['customer_guest_checkout'] ) ) return new WP_REST_Response( array( 'message' => 'Guest checkout is not enabled.' ), 403 );
			$wpdb->insert( $customers, $profile + array( 'route_id' => null, 'active' => 1, 'created_at' => $now, 'updated_at' => $now ) );
			$customer_id = (int) $wpdb->insert_id;
			if ( ! $customer_id ) return new WP_REST_Response( array( 'message' => 'Guest customer record could not be created.' ), 500 );
			$customer = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $customers, $customer_id ) );
			$created_customer = true;
		}

		$requested_date = sanitize_text_field( $r->get_param( 'requested_date' ) ?? '' );
		$valid_dates = array_column( GroWright_Lite_DB::requested_dates_for_customer( (int) $customer->id, 1000 ), 'value' );
		if ( $valid_dates ) {
			if ( ! in_array( $requested_date, $valid_dates, true ) ) return new WP_REST_Response( array( 'message' => 'Choose an available delivery date for your assigned route.' ), 400 );
		} else {
			$requested_date = '';
		}

		$number = ( $settings['order_prefix'] ?? 'GR' ) . '-' . gmdate( 'ymd' ) . '-' . wp_rand( 1000, 9999 );
		$wpdb->insert(
			GroWright_Lite_DB::table( 'orders' ),
			array(
				'order_number' => $number,
				'customer_id' => (int) $customer->id,
				'status' => 'submitted',
				'requested_date' => $requested_date ?: null,
				'route_id' => ! empty( $customer->route_id ) ? (int) $customer->route_id : null,
				'po_number' => sanitize_text_field( $r->get_param( 'po_number' ) ?? '' ),
				'notes' => sanitize_textarea_field( $r->get_param( 'notes' ) ?? '' ),
				'created_by' => $user_id ?: null,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$order_id = (int) $wpdb->insert_id;
		if ( ! $order_id ) return new WP_REST_Response( array( 'message' => 'Order could not be created.' ), 500 );

		$subtotal = 0.0;
		$item_count = 0;
		foreach ( $reserved as $item ) {
			$pid = absint( $item['product_id'] ?? 0 );
			$qty = (float) ( $item['quantity'] ?? 0 );
			if ( ! $pid || $qty <= 0 ) continue;
			$product = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT p.*,COALESCE(s.group_price,p.wholesale_price) effective_price FROM %i p LEFT JOIN %i s ON s.name=p.size WHERE p.id=%d AND p.active=1',
					GroWright_Lite_DB::table( 'products' ),
					GroWright_Lite_DB::table( 'sizes' ),
					$pid
				)
			);
			if ( ! $product ) continue;
			$line = $qty * (float) ( $product->effective_price ?? $product->wholesale_price );
			$subtotal += $line;
			$wpdb->insert( GroWright_Lite_DB::table( 'order_items' ), array( 'order_id' => $order_id, 'product_id' => $pid, 'description' => trim( $product->common_name . ' ' . $product->size ), 'quantity' => $qty, 'unit_price' => ( $product->effective_price ?? $product->wholesale_price ), 'line_total' => $line ) );
			$order_item_id = (int) $wpdb->insert_id;
			if ( ! $order_item_id ) continue;
			$item_count++;
			$cart_item_id = absint( $item['cart_item_id'] ?? 0 );
			if ( $cart_item_id ) {
				$wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i (order_item_id,product_id,column_id,quantity) SELECT %d,%d,column_id,quantity FROM %i WHERE cart_item_id=%d',
						GroWright_Lite_DB::table( 'order_item_sources' ),
						$order_item_id,
						$pid,
						GroWright_Lite_DB::table( 'cart_item_sources' ),
						$cart_item_id
					)
				);
				$wpdb->delete( GroWright_Lite_DB::table( 'cart_item_sources' ), array( 'cart_item_id' => $cart_item_id ) );
			}
		}

		if ( ! $item_count ) {
			$wpdb->delete( GroWright_Lite_DB::table( 'orders' ), array( 'id' => $order_id ) );
			return new WP_REST_Response( array( 'message' => 'No available products could be added to the order.' ), 409 );
		}

		$wpdb->update( GroWright_Lite_DB::table( 'orders' ), array( 'subtotal' => $subtotal, 'total' => $subtotal ), array( 'id' => $order_id ) );
		$wpdb->update( GroWright_Lite_DB::table( 'carts' ), array( 'customer_id' => (int) $customer->id, 'status' => 'submitted', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $active_cart ) );
		return new WP_REST_Response( array( 'id' => $order_id, 'order_number' => $number, 'total' => $subtotal, 'customer_id' => (int) $customer->id, 'customer_created' => $created_customer ), 201 );
	}

	private function editable_customer_order( int $id ) {
		global $wpdb;
		$order = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT o.* FROM %i o JOIN %i u ON u.customer_id=o.customer_id WHERE o.id=%d AND u.user_id=%d AND u.access_role='ordering'",
				GroWright_Lite_DB::table( 'orders' ),
				GroWright_Lite_DB::table( 'customer_users' ),
				$id,
				get_current_user_id()
			),
			ARRAY_A
		);
		if ( ! $order ) {
			return new WP_Error( 'not_found', 'Order not found.', array( 'status' => 404 ) );
		}
		$settings = get_option( 'growright_lite_settings', array() );
		$delivery = $order['delivery_date'] ? strtotime( $order['delivery_date'] . ' 00:00:00' ) : 0;
		$can_edit = 'next_available' !== ( $order['delivery_schedule'] ?? '' )
			&& in_array( $order['status'], (array) ( $settings['customer_edit_statuses'] ?? array() ), true )
			&& ( ! $delivery || $delivery > time() + max( 0, (int) ( $settings['customer_edit_lock_hours'] ?? 24 ) ) * 3600 );
		return $can_edit ? $order : new WP_Error( 'locked', 'This order can no longer be edited.', array( 'status' => 403 ) );
	}

	public function customer_order( WP_REST_Request $r ) {
		global $wpdb;
		$order = $this->editable_customer_order( absint( $r->get_param( 'id' ) ) );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$order['items'] = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id,quantity FROM %i WHERE order_id=%d',
				GroWright_Lite_DB::table( 'order_items' ),
				$order['id']
			),
			ARRAY_A
		);
		return new WP_REST_Response( $order, 200 );
	}

	public function customer_order_update( WP_REST_Request $r ) {
		global $wpdb;
		$order = $this->editable_customer_order( absint( $r['id'] ) );
		if ( is_wp_error( $order ) ) return $order;

		$items = $r->get_param( 'items' );
		if ( ! is_array( $items ) || ! $items ) return new WP_Error( 'empty_order', 'Add at least one item.', array( 'status' => 400 ) );

		$profile = $this->clean_customer_data( $r->get_param( 'customer_data' ) );
		if ( is_wp_error( $profile ) ) return $profile;
		$wpdb->update( GroWright_Lite_DB::table( 'customers' ), $profile + array( 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $order['customer_id'] ) );

		$requested = sanitize_text_field( $r->get_param( 'requested_date' ) ?? '' );
		$valid_dates = array_column( GroWright_Lite_DB::requested_dates_for_customer( (int) $order['customer_id'], 1000 ), 'value' );
		if ( $valid_dates ) {
			if ( ! in_array( $requested, $valid_dates, true ) ) return new WP_Error( 'bad_date', 'Choose an available route date.', array( 'status' => 400 ) );
		} else {
			$requested = '';
		}

		$old = $wpdb->get_results( $wpdb->prepare( 'SELECT id,product_id,line_comment FROM %i WHERE order_id=%d', GroWright_Lite_DB::table( 'order_items' ), $order['id'] ) );
		$line_comments = array();
		foreach ( $old as $item ) {
			$line_comments[ (int) $item->product_id ] = (string) ( $item->line_comment ?? '' );
			GroWright_Lite_DB::release_sources( 'order', (int) $item->id );
		}
		$wpdb->delete( GroWright_Lite_DB::table( 'order_items' ), array( 'order_id' => $order['id'] ) );

		$total = 0;
		$products = GroWright_Lite_DB::table( 'products' );
		$sizes = GroWright_Lite_DB::table( 'sizes' );
		foreach ( $items as $item ) {
			$product_id = absint( $item['product_id'] ?? 0 );
			$quantity = absint( $item['quantity'] ?? 0 );
			if ( ! $product_id || ! $quantity ) continue;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT p.*,COALESCE(s.group_price,p.wholesale_price) price FROM %i p LEFT JOIN %i s ON s.name=p.size WHERE p.id=%d AND p.active=1', $products, $sizes, $product_id ) );
			if ( ! $product ) continue;
			$line = $quantity * (float) $product->price;
			$total += $line;
			$wpdb->insert( GroWright_Lite_DB::table( 'order_items' ), array( 'order_id' => $order['id'], 'product_id' => $product_id, 'description' => trim( $product->common_name . ' ' . $product->size ), 'line_comment' => $line_comments[ $product_id ] ?? '', 'quantity' => $quantity, 'unit_price' => $product->price, 'line_total' => $line ) );
			GroWright_Lite_DB::reserve_bins( $product_id, $quantity, 'order', (int) $wpdb->insert_id );
		}
		$wpdb->update( GroWright_Lite_DB::table( 'orders' ), array( 'requested_date' => $requested ?: null, 'po_number' => sanitize_text_field( $r->get_param( 'po_number' ) ?? '' ), 'notes' => sanitize_textarea_field( $r->get_param( 'notes' ) ?? '' ), 'subtotal' => $total, 'total' => $total, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $order['id'] ) );
		return new WP_REST_Response( array( 'id' => $order['id'], 'order_number' => $order['order_number'], 'total' => $total ), 200 );
	}
}
