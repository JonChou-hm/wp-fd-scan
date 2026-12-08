<?php
/**
 * Customer insight: who the buyer is, seen from the shop's own history and the
 * BulCommerce network.
 *
 * On the order screen a meta box shows how many orders this phone has made in
 * the shop, how many of those parcels were not collected, the shared-network
 * summary when Guard has one, and a free note the merchant can leave about the
 * customer — kept per phone, so it shows again on the customer's next order. A
 * compact version of the same is added to the "Delivery" column in the orders
 * list when the option is on, so a problem customer is spotted at a glance.
 *
 * The note store is keyed by the phone (as a hash, never in the clear) so it
 * follows the customer, not one order. History is cached briefly so the orders
 * list stays fast.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Guard\Guard;
use BulCommerce\Guard\GuardResult;
use BulCommerce\Risk\NepostopClient;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Shipping\WaybillService;

final class CustomerInsight {

	private const NOTES_OPTION = 'bulcom_customer_notes';
	private const NONCE        = 'bulcom_customer_note';
	private const SCAN_LIMIT   = 30;
	private const CACHE_TTL    = 900; // 15 minutes

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save' ) );
		add_action( 'save_post_shop_order', array( $this, 'save' ) );
		add_action( 'wp_ajax_bulcom_customer_orders', array( $this, 'ajax_orders' ) );
	}

	private const AJAX_NONCE = 'bulcom_customer_orders';

	/** The orders-list column shows the customer summary only when the shop asks for it. */
	public static function in_list(): bool {
		return 'yes' === ( Guard::settings()['insight'] ?? 'no' );
	}

	/* -------------------------------------------------------------- note store */

	/** The store key for a phone: its Bulgarian-mobile form (or bare digits), hashed. */
	private static function key( string $phone ): string {
		$mobile = NepostopClient::mobile( $phone );
		$digits = null !== $mobile ? $mobile : preg_replace( '/\D+/', '', $phone );
		return '' === (string) $digits ? '' : md5( (string) $digits );
	}

	/** @return array<string,array{note:string,at:int}> */
	private static function notes(): array {
		$all = get_option( self::NOTES_OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	public static function note( string $phone ): string {
		$key = self::key( $phone );
		if ( '' === $key ) {
			return '';
		}
		$all = self::notes();
		return isset( $all[ $key ]['note'] ) ? (string) $all[ $key ]['note'] : '';
	}

	public static function set_note( string $phone, string $note ): void {
		$key = self::key( $phone );
		if ( '' === $key ) {
			return;
		}
		$note = mb_substr( trim( wp_strip_all_tags( $note ) ), 0, 500 );
		$all  = self::notes();
		if ( '' === $note ) {
			unset( $all[ $key ] );
		} else {
			$all[ $key ] = array( 'note' => $note, 'at' => time() );
		}
		if ( count( $all ) > 1000 ) {
			$all = array_slice( $all, -1000, null, true );
		}
		update_option( self::NOTES_OPTION, $all, false );
	}

	/* -------------------------------------------------------------- shop history */

	/**
	 * How many orders this phone has in the shop, and how many of those parcels
	 * were not collected (returned). Cached per phone so the list stays quick.
	 *
	 * @return array{orders:int,not_collected:int}
	 */
	public static function history( string $phone ): array {
		static $seen = array();
		$key = self::key( $phone );
		if ( '' === $key ) {
			return array( 'orders' => 0, 'not_collected' => 0 );
		}
		if ( isset( $seen[ $key ] ) ) {
			return $seen[ $key ];
		}
		$cached = get_transient( 'bulcom_cust_' . $key );
		if ( is_array( $cached ) ) {
			$seen[ $key ] = $cached;
			return $cached;
		}
		$result = array( 'orders' => 0, 'not_collected' => 0 );
		if ( function_exists( 'wc_get_orders' ) ) {
			$ids = wc_get_orders(
				array(
					'billing_phone' => $phone,
					'limit'         => self::SCAN_LIMIT,
					'orderby'       => 'date',
					'order'         => 'DESC',
					'type'          => 'shop_order',
					'return'        => 'ids',
				)
			);
			$ids = is_array( $ids ) ? $ids : array();
			$result['orders'] = count( $ids );
			// Read the waybill meta of all those orders in one query and rebuild each Waybill in memory,
			// instead of loading a full WC_Order object per id just to look at its delivery state.
			foreach ( self::waybill_meta( $ids ) as $data ) {
				if ( ! is_array( $data ) || empty( $data['number'] ) ) {
					continue;
				}
				$waybill = Waybill::from_array( $data );
				$state   = $waybill->status ? $waybill->status->state : '';
				if ( in_array( $state, array( TrackingStatus::RETURNED, TrackingStatus::RETURNING ), true ) ) {
					++$result['not_collected'];
				}
			}
		}
		set_transient( 'bulcom_cust_' . $key, $result, self::CACHE_TTL );
		$seen[ $key ] = $result;
		return $result;
	}

	/**
	 * The _bulcom_waybill meta value of many orders in one query (HPOS or the legacy posts store),
	 * unserialized. Lets the Delivery column read delivery state without a full order load per id.
	 *
	 * @param int[] $ids
	 * @return array<int,mixed> the unserialized meta values (order id not needed by the caller)
	 */
	private static function waybill_meta( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids || ! isset( $wpdb ) ) {
			return array();
		}
		$place = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$hpos  = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			$table = $wpdb->prefix . 'wc_orders_meta';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and placeholder list are code-built; values bound via prepare.
			$sql = "SELECT meta_value FROM `$table` WHERE meta_key = %s AND order_id IN ($place)";
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and placeholder list are code-built; values bound via prepare.
			$sql = "SELECT meta_value FROM `{$wpdb->postmeta}` WHERE meta_key = %s AND post_id IN ($place)";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin column read behind a per-phone transient; values bound below.
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( WaybillService::META ), $ids ) ) );
		return array_map( 'maybe_unserialize', (array) $rows );
	}

	/** The shared-network result stored on the order by the Guard checkout check, if any. */
	private static function network( \WC_Order $order ): ?GuardResult {
		$data = $order->get_meta( Guard::META );
		return is_array( $data ) ? GuardResult::from_array( $data ) : null;
	}

	/* -------------------------------------------------------------- order list (accordion) */

	/**
	 * The customer's orders in the shop, newest first, for the pop-up accordion.
	 *
	 * @return array<int,array{ref:string,date:string,status:string,total:string,outcome:string,url:string}>
	 */
	public static function order_rows( string $phone ): array {
		if ( '' === $phone || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$ids = wc_get_orders(
			array(
				'billing_phone' => $phone,
				'limit'         => self::SCAN_LIMIT,
				'orderby'       => 'date',
				'order'         => 'DESC',
				'type'          => 'shop_order',
				'return'        => 'ids',
			)
		);
		$rows = array();
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$waybill = WaybillService::active( $order );
			$state   = $waybill && $waybill->status ? $waybill->status->state : '';
			$outcome = in_array( $state, array( TrackingStatus::RETURNED, TrackingStatus::RETURNING ), true )
				? 'returned'
				: ( TrackingStatus::DELIVERED === $state ? 'delivered' : 'open' );
			$rows[]  = array(
				'ref'     => $order->get_order_number(),
				'date'    => $order->get_date_created() ? wc_format_datetime( $order->get_date_created(), 'd.m.Y' ) : '',
				'status'  => wc_get_order_status_name( $order->get_status() ),
				'total'   => trim( html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ) ),
				'outcome' => $outcome,
				'url'     => $order->get_edit_order_url(),
			);
		}
		return $rows;
	}

	/** Returns the customer's orders (of the order named by order_id) for the accordion. */
	public function ajax_orders(): void {
		check_ajax_referer( self::AJAX_NONCE );
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$order = wc_get_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( ! $order instanceof \WC_Order ) {
			wp_send_json_error( array(), 404 );
		}
		$phone = (string) ( $order->get_billing_phone() ?: $order->get_shipping_phone() );
		wp_send_json_success( array( 'orders' => self::order_rows( $phone ) ) );
	}

	/* -------------------------------------------------------------- meta box */

	public function add_box(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'bulcom-customer', __( 'Customer', 'bulcommerce' ), array( $this, 'render_box' ), $screen, 'side', 'default' );
		}
	}

	/** @param \WP_Post|\WC_Order $object */
	public function render_box( $object ): void {
		$order = $object instanceof \WC_Order ? $object : wc_get_order( is_object( $object ) ? $object->ID : $object );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$phone   = (string) ( $order->get_billing_phone() ?: $order->get_shipping_phone() );
		$history = '' !== $phone ? self::history( $phone ) : array( 'orders' => 0, 'not_collected' => 0 );
		$network = self::network( $order );
		$dots    = array( self::GREEN => '#1e8e3e', self::AMBER => '#d9910d', self::RED => '#d63638', self::GREY => '#a7aaad' );
		$stand   = self::standing( $order );

		echo '<p style="margin:0 0 10px;display:flex;align-items:center;gap:7px;font-weight:700;color:' . esc_attr( $dots[ $stand['level'] ] ?? '#50575e' ) . '"><span style="width:11px;height:11px;border-radius:50%;background:' . esc_attr( $dots[ $stand['level'] ] ?? '#a7aaad' ) . '"></span>' . esc_html( $stand['label'] ) . '</p>';

		echo '<p style="margin:.2em 0"><strong>' . esc_html(
			sprintf(
				/* translators: %d: number of orders */
				_n( '%d order in your shop', '%d orders in your shop', $history['orders'], 'bulcommerce' ),
				$history['orders']
			)
		) . '</strong></p>';

		if ( $history['not_collected'] > 0 ) {
			echo '<p style="margin:.2em 0;color:#b32d2e">' . esc_html(
				sprintf(
					/* translators: %d: parcels not collected */
					_n( '%d parcel not collected', '%d parcels not collected', $history['not_collected'], 'bulcommerce' ),
					$history['not_collected']
				)
			) . '</p>';
		} elseif ( $history['orders'] > 0 ) {
			echo '<p style="margin:.2em 0;color:#1e6b34">' . esc_html__( 'All parcels collected.', 'bulcommerce' ) . '</p>';
		}

		if ( $network ) {
			echo '<p style="margin:.6em 0 .2em;padding-top:.5em;border-top:1px solid #e3e6ec"><span class="description">' . esc_html__( 'Shared network', 'bulcommerce' ) . '</span><br><span style="color:' . esc_attr( $network->color() ) . '">' . esc_html( $network->summary() ) . '</span></p>';
			if ( $network->notes ) {
				echo '<p style="margin:.2em 0 0"><span class="description">' . esc_html__( 'Comments from the network', 'bulcommerce' ) . '</span></p>';
				foreach ( $network->notes as $note ) {
					echo '<p style="margin:.2em 0;padding:6px 8px;background:#f6f7f9;border-radius:5px">' . esc_html( $note ) . '</p>';
				}
			}
		}

		echo '<p style="margin:.6em 0 .3em;padding-top:.5em;border-top:1px solid #e3e6ec"><label for="bulcom-customer-note"><strong>' . esc_html__( 'Your note about this customer', 'bulcommerce' ) . '</strong></label></p>';
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<textarea id="bulcom-customer-note" name="bulcom_customer_note" rows="3" maxlength="500" class="widefat" placeholder="' . esc_attr__( 'Only you see this. It shows again on the customer\'s next order.', 'bulcommerce' ) . '">' . esc_textarea( self::note( $phone ) ) . '</textarea>';
	}

	/** @param int $order_id */
	public function save( $order_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$phone = (string) ( $order->get_billing_phone() ?: $order->get_shipping_phone() );
		if ( '' !== $phone ) {
			self::set_note( $phone, isset( $_POST['bulcom_customer_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bulcom_customer_note'] ) ) : '' );
		}
	}

	/* -------------------------------------------------------------- standing */

	public const GREY  = 'grey';
	public const GREEN = 'green';
	public const AMBER = 'amber';
	public const RED   = 'red';

	/**
	 * The customer's overall standing for the shop: red when flagged (network
	 * risk, or reported by the shop), amber when something needs a look (a parcel
	 * not collected, or the network's "attention"), green for a clean history,
	 * grey when there is nothing on record yet.
	 *
	 * @return array{level:string,label:string,orders:int,not_collected:int,network:?GuardResult,note:string}
	 */
	public static function standing( \WC_Order $order ): array {
		$phone   = (string) ( $order->get_billing_phone() ?: $order->get_shipping_phone() );
		$history = '' !== $phone ? self::history( $phone ) : array( 'orders' => 0, 'not_collected' => 0 );
		$network = self::network( $order );
		$note    = '' !== $phone ? self::note( $phone ) : '';

		$flagged   = ( $network && $network->is_risky() ) || ( '' !== $phone && Guard::was_reported( $phone ) );
		$attention = ! $flagged && ( $history['not_collected'] > 0 || ( $network && GuardResult::ATTENTION === $network->level ) );

		if ( $flagged ) {
			$level = self::RED;
			$label = __( 'Flagged', 'bulcommerce' );
		} elseif ( $attention ) {
			$level = self::AMBER;
			$label = __( 'Attention', 'bulcommerce' );
		} elseif ( $history['orders'] > 0 ) {
			$level = self::GREEN;
			$label = __( 'Customer OK', 'bulcommerce' );
		} else {
			$level = self::GREY;
			$label = __( 'New customer', 'bulcommerce' );
		}
		return array(
			'level'         => $level,
			'label'         => $label,
			'orders'        => $history['orders'],
			'not_collected' => $history['not_collected'],
			'network'       => $network,
			'note'          => $note,
		);
	}

	/* -------------------------------------------------------------- orders list pill + pop-up */

	/** The status pill in the "Delivery" column; clicking it opens the history pop-up. */
	public static function list_pill( \WC_Order $order ): string {
		if ( ! self::in_list() ) {
			return '';
		}
		$phone = (string) ( $order->get_billing_phone() ?: $order->get_shipping_phone() );
		if ( '' === $phone ) {
			return '';
		}
		$s     = self::standing( $order );
		$net   = $s['network'];
		$notes = $net && $net->notes ? (string) wp_json_encode( array_values( $net->notes ) ) : '';
		return sprintf(
			'<button type="button" class="bulcom-cust bulcom-cust--%1$s" data-level="%1$s" data-order="%2$d" data-nonce="%3$s" data-orders="%4$d" data-nc="%5$d" data-network="%6$s" data-network-color="%7$s" data-network-notes="%8$s" data-note="%9$s" data-label="%10$s"><span class="bulcom-cust__dot"></span>%11$s</button>',
			esc_attr( $s['level'] ),
			$order->get_id(),
			esc_attr( wp_create_nonce( self::AJAX_NONCE ) ),
			$s['orders'],
			$s['not_collected'],
			esc_attr( $net ? $net->summary() : '' ),
			esc_attr( $net ? $net->color() : '' ),
			esc_attr( $notes ),
			esc_attr( $s['note'] ),
			esc_attr( $s['label'] ),
			esc_html( $s['label'] )
		);
	}

	/** CSS for the pill and the pop-up, appended to the Delivery column's inline style. */
	public static function list_css(): string {
		return '.bulcom-cust{display:inline-flex;align-self:flex-start;align-items:center;gap:6px;margin-top:4px;padding:2px 10px;border:1px solid transparent;border-radius:999px;font-size:12px;font-weight:600;line-height:1.7;cursor:pointer}'
			. '.bulcom-cust__dot{width:8px;height:8px;border-radius:50%;flex:0 0 auto}'
			. '.bulcom-cust:hover{filter:brightness(.97)}'
			. '.bulcom-cust--green{background:#e6f4ea;color:#1e6b34;border-color:#c6e7cf}.bulcom-cust--green .bulcom-cust__dot{background:#1e8e3e}'
			. '.bulcom-cust--amber{background:#fcf3e3;color:#7a4a08;border-color:#f0dcae}.bulcom-cust--amber .bulcom-cust__dot{background:#d9910d}'
			. '.bulcom-cust--red{background:#fbeaea;color:#8a2424;border-color:#f0c9c9}.bulcom-cust--red .bulcom-cust__dot{background:#d63638}'
			. '.bulcom-cust--grey{background:#f0f0f1;color:#50575e;border-color:#dcdcde}.bulcom-cust--grey .bulcom-cust__dot{background:#a7aaad}'
			. '#bulcom-cust-modal{position:fixed;inset:0;z-index:100000;background:rgba(15,23,42,.5);display:flex;align-items:center;justify-content:center;padding:16px}'
			. '#bulcom-cust-modal .cm-card{background:#fff;max-width:420px;width:100%;box-sizing:border-box;border-radius:14px;padding:22px;box-shadow:0 20px 60px rgba(15,23,42,.3);animation:bulcom-cust-in .16s ease-out}'
			. '@keyframes bulcom-cust-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}'
			. '#bulcom-cust-modal .cm-head{display:flex;align-items:center;gap:9px;margin-bottom:14px}'
			. '#bulcom-cust-modal .cm-dot{width:12px;height:12px;border-radius:50%;flex:0 0 auto}'
			. '#bulcom-cust-modal .cm-title{font-size:16px;font-weight:700;margin:0}'
			. '#bulcom-cust-modal .cm-status{margin-left:auto;font-weight:700}'
			. '#bulcom-cust-modal .cm-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-top:1px solid #eef0f2;font-size:13.5px}'
			. '#bulcom-cust-modal .cm-k{color:#646970}#bulcom-cust-modal .cm-v{font-weight:600;text-align:right}'
			. '#bulcom-cust-modal .cm-block{margin-top:12px;padding-top:10px;border-top:1px solid #eef0f2;font-size:13.5px;line-height:1.5}'
			. '#bulcom-cust-modal .cm-block .cm-k{display:block;margin-bottom:3px}'
			. '#bulcom-cust-modal .cm-note{margin-top:6px;padding:10px 12px;background:#f6f7f9;border-radius:10px;white-space:pre-wrap}'
			. '#bulcom-cust-modal .cm-ok{margin-top:16px;width:100%;border:0;border-radius:9px;background:#2271b1;color:#fff;padding:10px;font:inherit;font-weight:600;cursor:pointer}'
			. '#bulcom-cust-modal .cm-ok:hover{background:#135e96}'
			. '#bulcom-cust-modal .cm-orders-row{cursor:pointer;user-select:none}'
			. '#bulcom-cust-modal .cm-orders-row .cm-k{display:inline-flex;align-items:center;gap:6px}'
			. '#bulcom-cust-modal .cm-caret{display:inline-block;transition:transform .15s;color:#8a8f94;font-size:10px}'
			. '#bulcom-cust-modal .cm-orders-row.open .cm-caret{transform:rotate(90deg)}'
			. '#bulcom-cust-modal .cm-orders-panel{max-height:220px;overflow:auto}'
			. '#bulcom-cust-modal .cm-ord{display:flex;justify-content:space-between;gap:10px;padding:7px 2px;border-top:1px dashed #e6e8eb}'
			. '#bulcom-cust-modal .cm-ord a{font-weight:600;text-decoration:none;color:#2271b1;font-size:13px}'
			. '#bulcom-cust-modal .cm-ord__meta{color:#646970;font-size:12px;margin-top:1px}'
			. '#bulcom-cust-modal .cm-ord__total{font-size:13px;font-weight:600}'
			. '#bulcom-cust-modal .cm-ord__out{display:inline-block;margin-top:2px;font-size:11px;font-weight:600;padding:1px 8px;border-radius:999px}'
			. '#bulcom-cust-modal .cm-ord__out--returned{background:#fbeaea;color:#8a2424}'
			. '#bulcom-cust-modal .cm-ord__out--delivered{background:#e6f4ea;color:#1e6b34}'
			. '#bulcom-cust-modal .cm-ord__out--open{background:#f0f0f1;color:#50575e}'
			. '#bulcom-cust-modal .cm-netnote{margin-top:6px;padding:8px 10px;background:#f6f7f9;border-radius:6px;font-size:13px;white-space:pre-wrap}'
			. '#bulcom-cust-modal .cm-muted{color:#646970;font-size:13px;padding:8px 2px}';
	}

	/** The pop-up script: builds a modal from the pill's data on click. */
	public static function list_js(): string {
		$labels = wp_json_encode(
			array(
				'title'       => __( 'Customer', 'bulcommerce' ),
				'orders'      => __( 'Orders in your shop', 'bulcommerce' ),
				'nc'          => __( 'Parcels not collected', 'bulcommerce' ),
				'network'     => __( 'Shared network', 'bulcommerce' ),
				'netComments' => __( 'Comments from the network', 'bulcommerce' ),
				'note'        => __( 'Your note', 'bulcommerce' ),
				'close'       => __( 'Close', 'bulcommerce' ),
				'loading'     => __( 'Loading…', 'bulcommerce' ),
				'noOrders'    => __( 'No orders in your shop yet.', 'bulcommerce' ),
				'loadErr'     => __( 'Could not load the orders.', 'bulcommerce' ),
				'ajax'        => admin_url( 'admin-ajax.php' ),
				'outcomes'    => array(
					'returned'  => __( 'not collected', 'bulcommerce' ),
					'delivered' => __( 'delivered', 'bulcommerce' ),
					'open'      => __( 'in progress', 'bulcommerce' ),
				),
			)
		);
		$colors = wp_json_encode(
			array(
				self::GREEN => '#1e8e3e',
				self::AMBER => '#d9910d',
				self::RED   => '#d63638',
				self::GREY  => '#a7aaad',
			)
		);
		return '(function(){var L=' . $labels . ',C=' . $colors . ';'
			. 'function esc(s){var d=document.createElement("div");d.textContent=s==null?"":String(s);return d.innerHTML;}'
			. 'function close(){var m=document.getElementById("bulcom-cust-modal");if(m)m.remove();document.removeEventListener("keydown",onkey);}'
			. 'function onkey(e){if(e.key==="Escape")close();}'
			. 'function loadOrders(row,d){var panel=row.nextElementSibling;var isOpen=row.classList.toggle("open");if(!isOpen){panel.hidden=true;return;}panel.hidden=false;if(row.getAttribute("data-loaded")==="1")return;row.setAttribute("data-loaded","1");'
			. 'if(parseInt(d.orders||"0",10)===0){panel.innerHTML="<div class=\"cm-muted\">"+esc(L.noOrders)+"</div>";return;}'
			. 'panel.innerHTML="<div class=\"cm-muted\">"+esc(L.loading)+"</div>";'
			. 'var body="action=bulcom_customer_orders&_ajax_nonce="+encodeURIComponent(d.nonce||"")+"&order_id="+encodeURIComponent(d.order||"");'
			. 'fetch(L.ajax,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:body}).then(function(r){return r.json();}).then(function(j){'
			. 'if(!j||!j.success||!j.data||!j.data.orders||!j.data.orders.length){panel.innerHTML="<div class=\"cm-muted\">"+esc(L.noOrders)+"</div>";return;}'
			. 'panel.innerHTML=j.data.orders.map(function(x){var ol=(L.outcomes&&L.outcomes[x.outcome])||x.outcome;return "<div class=\"cm-ord\"><div><a href=\""+esc(x.url)+"\" target=\"_blank\" rel=\"noopener\">#"+esc(x.ref)+"</a><div class=\"cm-ord__meta\">"+esc(x.date)+" · "+esc(x.status)+"</div></div><div style=\"text-align:right\"><div class=\"cm-ord__total\">"+esc(x.total)+"</div><span class=\"cm-ord__out cm-ord__out--"+esc(x.outcome)+"\">"+esc(ol)+"</span></div></div>";}).join("");'
			. '}).catch(function(){panel.innerHTML="<div class=\"cm-muted\">"+esc(L.loadErr)+"</div>";});}'
			. 'function open(d){close();var lvl=d.level||"grey",dot=C[lvl]||C.grey;'
			. 'var rows="<div class=\"cm-row cm-orders-row\" data-loaded=\"0\"><span class=\"cm-k\"><span class=\"cm-caret\">&#9654;</span>"+esc(L.orders)+"</span><span class=\"cm-v\">"+esc(d.orders||"0")+"</span></div><div class=\"cm-orders-panel\" hidden></div>";'
			. 'if(parseInt(d.nc||"0",10)>0){rows+="<div class=\"cm-row\"><span class=\"cm-k\">"+esc(L.nc)+"</span><span class=\"cm-v\" style=\"color:#b32d2e\">"+esc(d.nc)+"</span></div>";}'
			. 'var notes=[];try{notes=d.networkNotes?JSON.parse(d.networkNotes):[];}catch(e){}'
			. 'if(d.network||notes.length){var nb="<div class=\"cm-block\"><span class=\"cm-k\">"+esc(L.network)+"</span>";if(d.network){nb+="<span style=\"color:"+(d.networkColor||"#1d2327")+"\">"+esc(d.network)+"</span>";}if(notes.length){nb+="<div style=\"margin-top:"+(d.network?"7px":"0")+"\"><div class=\"cm-k\" style=\"margin-bottom:2px\">"+esc(L.netComments)+"</div>";notes.forEach(function(n){nb+="<div class=\"cm-netnote\">"+esc(n)+"</div>";});nb+="</div>";}nb+="</div>";rows+=nb;}'
			. 'if(d.note){rows+="<div class=\"cm-block\"><span class=\"cm-k\">"+esc(L.note)+"</span><div class=\"cm-note\">"+esc(d.note)+"</div></div>";}'
			. 'var o=document.createElement("div");o.id="bulcom-cust-modal";'
			. 'o.innerHTML="<div class=\"cm-card\" role=\"dialog\" aria-modal=\"true\"><div class=\"cm-head\"><span class=\"cm-dot\" style=\"background:"+dot+"\"></span><h2 class=\"cm-title\">"+esc(L.title)+"</h2><span class=\"cm-status\" style=\"color:"+dot+"\">"+esc(d.label||"")+"</span></div>"+rows+"<button type=\"button\" class=\"cm-ok\">"+esc(L.close)+"</button></div>";'
			. 'o.addEventListener("click",function(e){if(e.target===o)close();});'
			. 'o.querySelector(".cm-ok").addEventListener("click",close);'
			. 'var orow=o.querySelector(".cm-orders-row");if(orow){orow.addEventListener("click",function(){loadOrders(orow,d);});}'
			. 'document.body.appendChild(o);document.addEventListener("keydown",onkey);}'
			. 'document.addEventListener("click",function(e){var b=e.target.closest?e.target.closest(".bulcom-cust"):null;if(!b)return;e.preventDefault();open(b.dataset);});'
			. '})();';
	}
}
