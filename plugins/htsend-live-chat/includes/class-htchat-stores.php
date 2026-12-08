<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only adapters for SureCart and WP EasyCart. Each returns the exact same
 * shapes as the WooCommerce reader so the HTchat inbox shows one identical card.
 * Every lookup is wrapped by the caller; nothing in the store is changed.
 */
class HTchat_Stores {

	/** Which store is active: woocommerce (incl. CartFlows/FunnelKit) > surecart > easycart. */
	public static function platform() {
		if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' ) ) {
			return 'woocommerce';
		}
		if ( class_exists( '\SureCart\Models\Order' ) ) {
			return 'surecart';
		}
		if ( self::easycart_ready() ) {
			return 'easycart';
		}
		return '';
	}

	/* ---------------- SureCart (data lives in SureCart's cloud, read through its own PHP models) ---------------- */

	private static function sc_get( $obj, $key, $default = null ) {
		if ( is_array( $obj ) ) {
			return isset( $obj[ $key ] ) ? $obj[ $key ] : $default;
		}
		return ( is_object( $obj ) && isset( $obj->$key ) ) ? $obj->$key : $default;
	}

	private static function sc_money( $cents, $currency ) {
		$amount = ( (float) $cents ) / 100;
		return strtoupper( (string) $currency ) . ' ' . number_format( $amount, 2 );
	}

	private static function sc_list( $res ) {
		if ( is_wp_error( $res ) || ! $res ) {
			return array();
		}
		$data = self::sc_get( $res, 'data', $res );
		return is_array( $data ) ? $data : array();
	}

	private static function sc_order_row( $o ) {
		$checkout = self::sc_get( $o, 'checkout' );
		$currency = self::sc_get( $checkout, 'currency', '' );
		$items    = array();
		$lines    = self::sc_list( self::sc_get( $checkout, 'line_items' ) );
		foreach ( $lines as $li ) {
			$price   = self::sc_get( $li, 'price' );
			$product = self::sc_get( $price, 'product' );
			$items[] = array(
				'name'  => (string) ( self::sc_get( $product, 'name' ) ?: self::sc_get( $price, 'name', 'Item' ) ),
				'qty'   => (int) self::sc_get( $li, 'quantity', 1 ),
				'total' => ( (float) self::sc_get( $li, 'total_amount', 0 ) ) / 100,
			);
		}
		$created = (int) self::sc_get( $o, 'created_at', 0 );
		$updated = (int) self::sc_get( $o, 'updated_at', $created );
		return array(
			'id'            => crc32( (string) self::sc_get( $o, 'id' ) ) & 0x7fffffff,
			'number'        => (string) self::sc_get( $o, 'number', '' ),
			'status'        => (string) self::sc_get( $o, 'status', 'unknown' ),
			'name'          => trim( (string) self::sc_get( $checkout, 'name', '' ) ),
			'email'         => (string) self::sc_get( $checkout, 'email', '' ),
			'phone'         => (string) self::sc_get( $checkout, 'phone', '' ),
			'currency'      => strtoupper( (string) $currency ),
			'total'         => ( (float) self::sc_get( $checkout, 'total_amount', 0 ) ) / 100,
			'refunded'      => ( (float) self::sc_get( $checkout, 'refunded_amount', 0 ) ) / 100,
			'items'         => $items,
			'date_created'  => $created ? gmdate( 'c', $created ) : null,
			'date_modified' => $updated ? gmdate( 'c', $updated ) : null,
			'admin_url'     => admin_url( 'admin.php?page=sc-orders&action=edit&id=' . rawurlencode( (string) self::sc_get( $o, 'id' ) ) ),
		);
	}

	public static function sc_customer( $email ) {
		$out = array( 'woocommerce' => true, 'platform' => 'surecart', 'currency' => '', 'customer' => null, 'orders' => array() );
		if ( ! $email || ! is_email( $email ) ) {
			return $out;
		}
		$customers = self::sc_list( \SureCart\Models\Customer::where( array( 'email' => $email ) )->get() );
		if ( ! $customers ) {
			return $out;
		}
		$ids = array();
		foreach ( $customers as $c ) {
			$ids[] = self::sc_get( $c, 'id' );
		}
		$orders = self::sc_list( \SureCart\Models\Order::where( array( 'customer_ids' => $ids ) )->with( array( 'checkout', 'checkout.line_items', 'line_item.price', 'price.product' ) )->paginate( array( 'per_page' => 20, 'page' => 1 ) ) );
		$spent  = 0.0;
		$cur    = '';
		$oldest = null;
		foreach ( $orders as $o ) {
			$r   = self::sc_order_row( $o );
			$cur = $cur ?: $r['currency'];
			$paid = in_array( $r['status'], array( 'paid', 'processing', 'completed', 'fulfilled' ), true );
			if ( $paid ) {
				$spent += $r['total'] - $r['refunded'];
			}
			$oldest = ( ! $oldest || ( $r['date_created'] && $r['date_created'] < $oldest ) ) ? $r['date_created'] : $oldest;
			$out['orders'][] = array(
				'id'             => $r['id'],
				'number'         => $r['number'],
				'status'         => $r['status'],
				'status_label'   => ucwords( str_replace( '_', ' ', $r['status'] ) ),
				'paid'           => $paid,
				'date_paid'      => $paid ? $r['date_created'] : null,
				'date_created'   => $r['date_created'],
				'total'          => self::sc_money( $r['total'] * 100, $r['currency'] ),
				'refunded'       => $r['refunded'] > 0 ? self::sc_money( $r['refunded'] * 100, $r['currency'] ) : null,
				'payment_method' => '',
				'items'          => array_map( function ( $i ) use ( $r ) {
					return array( 'name' => $i['name'], 'qty' => $i['qty'], 'total' => self::sc_money( $i['total'] * 100, $r['currency'] ) );
				}, $r['items'] ),
				'admin_url'      => $r['admin_url'],
			);
		}
		$c   = $customers[0];
		$reg = (int) self::sc_get( $c, 'created_at', 0 );
		$out['currency'] = $cur;
		$out['customer'] = array(
			'name'        => trim( (string) self::sc_get( $c, 'name', '' ) ?: trim( self::sc_get( $c, 'first_name', '' ) . ' ' . self::sc_get( $c, 'last_name', '' ) ) ),
			'email'       => $email,
			'phone'       => (string) self::sc_get( $c, 'phone', '' ),
			'city'        => '',
			'country'     => '',
			'registered'  => $reg ? gmdate( 'c', $reg ) : $oldest,
			'guest'       => false,
			'order_count' => count( $out['orders'] ),
			'total_spent' => self::sc_money( $spent * 100, $cur ),
			'admin_url'   => admin_url( 'admin.php?page=sc-customers&action=edit&id=' . rawurlencode( (string) self::sc_get( $c, 'id' ) ) ),
		);
		return $out;
	}

	public static function sc_orders( $since, $page ) {
		$query = array();
		if ( $since > 0 ) {
			$query['updated_at'] = array( 'gte' => $since );
		}
		$res   = \SureCart\Models\Order::where( $query )->with( array( 'checkout', 'checkout.line_items', 'line_item.price', 'price.product' ) )->paginate( array( 'per_page' => 50, 'page' => $page ) );
		$list  = array();
		foreach ( self::sc_list( $res ) as $o ) {
			$r = self::sc_order_row( $o );
			if ( $since > 0 && $r['date_modified'] && strtotime( $r['date_modified'] ) < $since ) {
				continue;
			}
			unset( $r['phone'] );
			$list[] = $r;
		}
		$pagination = self::sc_get( $res, 'pagination' );
		$count      = (int) self::sc_get( $pagination, 'count', count( $list ) );
		return array( 'woocommerce' => true, 'platform' => 'surecart', 'orders' => $list, 'pages' => max( 1, (int) ceil( $count / 50 ) ), 'page' => $page );
	}

	public static function sc_products( $q ) {
		$args = array( 'archived' => false );
		if ( '' !== $q ) {
			$args['query'] = $q;
		}
		$list = array();
		foreach ( self::sc_list( \SureCart\Models\Product::where( $args )->with( array( 'prices', 'image' ) )->paginate( array( 'per_page' => 20, 'page' => 1 ) ) ) as $p ) {
			$prices = self::sc_list( self::sc_get( $p, 'prices' ) );
			$price  = $prices ? self::sc_money( self::sc_get( $prices[0], 'amount', 0 ), self::sc_get( $prices[0], 'currency', '' ) ) : '';
			$img    = self::sc_get( $p, 'image_url' ) ?: self::sc_get( self::sc_get( $p, 'image' ), 'url' );
			$url    = self::sc_get( $p, 'permalink' ) ?: home_url( '/products/' . self::sc_get( $p, 'slug', '' ) );
			$list[] = array(
				'id'           => crc32( (string) self::sc_get( $p, 'id' ) ) & 0x7fffffff,
				'name'         => (string) self::sc_get( $p, 'name', '' ),
				'sku'          => (string) self::sc_get( $p, 'sku', '' ),
				'price'        => $price,
				'url'          => (string) $url,
				'image'        => $img ? (string) $img : null,
				'stock_status' => self::sc_get( $p, 'stock_enabled' ) && (int) self::sc_get( $p, 'available_stock', 1 ) <= 0 ? 'outofstock' : 'instock',
			);
		}
		return array( 'woocommerce' => true, 'platform' => 'surecart', 'products' => $list );
	}

	/* ---------------- WP EasyCart (data lives in its own ec_* tables) ---------------- */

	private static function easycart_ready() {
		global $wpdb;
		$t = $wpdb->prefix . 'ec_order';
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
	}

	private static function ec_t( $name ) {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	private static function ec_currency() {
		$c = get_option( 'ec_option_base_currency' );
		return $c ? strtoupper( (string) $c ) : '';
	}

	private static function ec_items( $order_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT title, quantity, total_price FROM ' . self::ec_t( 'ec_orderdetail' ) . ' WHERE order_id = %d', $order_id ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( 'name' => (string) $r->title, 'qty' => (int) $r->quantity, 'total' => (float) $r->total_price );
		}
		return $out;
	}

	private static function ec_order_rows( $where, $args, $limit, $offset ) {
		global $wpdb;
		$sql = 'SELECT o.*, s.order_status AS status_name, s.is_approved FROM ' . self::ec_t( 'ec_order' ) . ' o LEFT JOIN ' . self::ec_t( 'ec_orderstatus' ) . ' s ON s.status_id = o.orderstatus_id ' . $where . ' LIMIT %d OFFSET %d';
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $limit, $offset ) ) ) );
	}

	private static function ec_iso( $mysql ) {
		return ( $mysql && '0000-00-00 00:00:00' !== $mysql ) ? mysql2date( 'c', $mysql ) : null;
	}

	public static function ec_customer( $email ) {
		$cur = self::ec_currency();
		$out = array( 'woocommerce' => true, 'platform' => 'easycart', 'currency' => $cur, 'customer' => null, 'orders' => array() );
		if ( ! $email || ! is_email( $email ) ) {
			return $out;
		}
		$rows  = self::ec_order_rows( 'WHERE o.user_email = %s ORDER BY o.order_date DESC', array( $email ), 20, 0 );
		$spent = 0.0;
		foreach ( $rows as $o ) {
			$paid  = ! empty( $o->is_approved );
			$total = (float) $o->grand_total;
			$ref   = isset( $o->refund_total ) ? (float) $o->refund_total : 0.0;
			if ( $paid ) {
				$spent += $total - $ref;
			}
			$items = array();
			foreach ( self::ec_items( $o->order_id ) as $i ) {
				$items[] = array( 'name' => $i['name'], 'qty' => $i['qty'], 'total' => trim( $cur . ' ' . number_format( $i['total'], 2 ) ) );
			}
			$out['orders'][] = array(
				'id'             => (int) $o->order_id,
				'number'         => (string) $o->order_id,
				'status'         => sanitize_title( (string) $o->status_name ),
				'status_label'   => (string) $o->status_name,
				'paid'           => $paid,
				'date_paid'      => $paid ? self::ec_iso( $o->order_date ) : null,
				'date_created'   => self::ec_iso( $o->order_date ),
				'total'          => trim( $cur . ' ' . number_format( $total, 2 ) ),
				'refunded'       => $ref > 0 ? trim( $cur . ' ' . number_format( $ref, 2 ) ) : null,
				'payment_method' => isset( $o->payment_method ) ? (string) $o->payment_method : '',
				'items'          => $items,
				'admin_url'      => admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&order_id=' . (int) $o->order_id . '&ec_admin_form_action=edit' ),
			);
		}
		if ( ! $rows ) {
			return $out;
		}
		global $wpdb;
		$first = $rows[0];
		$user  = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, first_name, last_name FROM ' . self::ec_t( 'ec_user' ) . ' WHERE email = %s LIMIT 1', $email ) );
		$since = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(order_date) FROM ' . self::ec_t( 'ec_order' ) . ' WHERE user_email = %s', $email ) );
		$out['customer'] = array(
			'name'        => trim( $user ? $user->first_name . ' ' . $user->last_name : $first->billing_first_name . ' ' . $first->billing_last_name ),
			'email'       => $email,
			'phone'       => (string) $first->billing_phone,
			'city'        => (string) $first->billing_city,
			'country'     => (string) $first->billing_country,
			'registered'  => self::ec_iso( $since ),
			'guest'       => ! $user,
			'order_count' => count( $out['orders'] ),
			'total_spent' => trim( $cur . ' ' . number_format( $spent, 2 ) ),
			'admin_url'   => $user ? admin_url( 'admin.php?page=wp-easycart-users&subpage=accounts&user_id=' . (int) $user->user_id . '&ec_admin_form_action=edit' ) : null,
		);
		return $out;
	}

	public static function ec_orders( $since, $page ) {
		global $wpdb;
		$cur   = self::ec_currency();
		$where = $since > 0 ? 'WHERE o.last_updated >= %s' : 'WHERE 1=%d';
		$args  = $since > 0 ? array( gmdate( 'Y-m-d H:i:s', $since ) ) : array( 1 );
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::ec_t( 'ec_order' ) . ' o ' . $where, $args ) );
		$rows  = self::ec_order_rows( $where . ' ORDER BY o.last_updated ASC, o.order_id ASC', $args, 50, ( $page - 1 ) * 50 );
		$list  = array();
		foreach ( $rows as $o ) {
			$list[] = array(
				'id'            => (int) $o->order_id,
				'number'        => (string) $o->order_id,
				'status'        => sanitize_title( (string) $o->status_name ),
				'name'          => trim( $o->billing_first_name . ' ' . $o->billing_last_name ),
				'email'         => (string) $o->user_email,
				'currency'      => $cur,
				'total'         => (float) $o->grand_total,
				'refunded'      => isset( $o->refund_total ) ? (float) $o->refund_total : 0.0,
				'items'         => self::ec_items( $o->order_id ),
				'date_created'  => self::ec_iso( $o->order_date ),
				'date_modified' => self::ec_iso( isset( $o->last_updated ) ? $o->last_updated : $o->order_date ),
				'admin_url'     => admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&order_id=' . (int) $o->order_id . '&ec_admin_form_action=edit' ),
			);
		}
		return array( 'woocommerce' => true, 'platform' => 'easycart', 'orders' => $list, 'pages' => max( 1, (int) ceil( $count / 50 ) ), 'page' => $page );
	}

	public static function ec_products( $q ) {
		global $wpdb;
		$cur  = self::ec_currency();
		$t    = self::ec_t( 'ec_product' );
		$rows = '' !== $q
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE activate_in_store = 1 AND (title LIKE %s OR model_number LIKE %s) ORDER BY product_id DESC LIMIT 20", '%' . $wpdb->esc_like( $q ) . '%', '%' . $wpdb->esc_like( $q ) . '%' ) )
			: $wpdb->get_results( "SELECT * FROM $t WHERE activate_in_store = 1 ORDER BY product_id DESC LIMIT 20" );
		$list = array();
		foreach ( (array) $rows as $p ) {
			$img = ! empty( $p->image1 ) ? ( preg_match( '#^https?://#', $p->image1 ) ? $p->image1 : plugins_url( 'wp-easycart-data/products/pics1/' . $p->image1 ) ) : null;
			$list[] = array(
				'id'           => (int) $p->product_id,
				'name'         => (string) $p->title,
				'sku'          => (string) $p->model_number,
				'price'        => trim( $cur . ' ' . number_format( (float) $p->price, 2 ) ),
				'url'          => ! empty( $p->post_id ) ? (string) get_permalink( (int) $p->post_id ) : home_url( '/' ),
				'image'        => $img,
				'stock_status' => ( ! empty( $p->show_stock_quantity ) && (int) $p->stock_quantity <= 0 ) ? 'outofstock' : 'instock',
			);
		}
		return array( 'woocommerce' => true, 'platform' => 'easycart', 'products' => $list );
	}
}
