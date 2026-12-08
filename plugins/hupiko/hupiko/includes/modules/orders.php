<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Orders {

	const AUTOCANCEL_CRON = 'hupiko_onhold_autocancel';

	const CLEANUP_CRON = 'hupiko_cancelled_cleanup';

	const CLEANUP_MIN_DAYS = 365;

	public static function init() {

		add_action( 'init', array( __CLASS__, 'maybe_schedule_autocancel' ) );
		add_action( self::AUTOCANCEL_CRON, array( __CLASS__, 'run_autocancel' ) );

		add_action( 'init', array( __CLASS__, 'maybe_schedule_cleanup' ) );
		add_action( self::CLEANUP_CRON, array( __CLASS__, 'run_cleanup' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_orders_cancelled_cleanup_days', array( __CLASS__, 'sanitize_cleanup_days' ) );

		add_filter( 'woocommerce_pre_delete_order_refund', array( __CLASS__, 'remember_refund_parent' ), 10, 2 );
		add_action( 'woocommerce_delete_order_refund', array( __CLASS__, 'touch_parent_after_refund_delete' ) );
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'mark_order_deleting' ) );

		if ( hupiko_on( 'hupiko_orders_editable_processing' ) ) {
			add_filter( 'wc_order_is_editable', array( __CLASS__, 'editable_processing' ), 10, 2 );
		}

		if ( hupiko_on( 'hupiko_orders_rename_statuses' ) ) {
			add_filter( 'wc_order_statuses', array( __CLASS__, 'rename_statuses' ) );
			add_filter( 'woocommerce_register_shop_order_post_statuses', array( __CLASS__, 'rename_registered_statuses' ) );
		}

		if ( hupiko_on( 'hupiko_orders_gift_note_column' ) ) {
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'note_column' ), 999 );
			add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'note_column' ), 999 );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'note_column_hpos' ), 10, 2 );
			add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'note_column_classic' ), 10, 2 );
		}

		if ( hupiko_on( 'hupiko_orders_phone_column' ) ) {
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'phone_column' ), 999 );
			add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'phone_column' ), 999 );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'phone_column_hpos' ), 10, 2 );
			add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'phone_column_classic' ), 10, 2 );

			add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_whatsapp_link' ) );
		}

		$maxlength = absint( get_option( 'hupiko_orders_note_maxlength', 0 ) );
		if ( $maxlength > 0 ) {
			add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'note_maxlength' ), 20 );

			add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'clamp_customer_note' ) );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'clamp_customer_note' ) );
		}

		if ( hupiko_on( 'hupiko_orders_uncheck_restock' ) ) {
			add_action( 'admin_footer', array( __CLASS__, 'uncheck_restock' ) );
		}

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
	}

	public static function admin_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$is_list  = in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders' ), true );
		$is_order = in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true );
		if ( ( $is_list || $is_order ) && hupiko_on( 'hupiko_orders_phone_column' ) ) {
			wp_enqueue_style( 'hupiko-orders-admin', HUPIKO_URL . 'assets/orders-admin.css', array(), HUPIKO_VERSION );
		}
		if ( $is_list && hupiko_on( 'hupiko_orders_gift_note_column' ) ) {
			wp_register_style( 'hupiko-orders-note-column', false, array(), HUPIKO_VERSION );
			wp_enqueue_style( 'hupiko-orders-note-column' );
			wp_add_inline_style( 'hupiko-orders-note-column', self::note_column_css() );
		}
	}

	public static function editable_processing( $is_editable, $order ) {
		if ( 'processing' === $order->get_status() ) {
			$is_editable = true;
		}
		return $is_editable;
	}

	private static function autocancel_days() {
		return absint( get_option( 'hupiko_orders_onhold_autocancel_days', 7 ) );
	}

	public static function maybe_schedule_autocancel() {
		$enabled   = hupiko_on( 'hupiko_orders_onhold_autocancel' ) && self::autocancel_days() > 0;
		$scheduled = wp_next_scheduled( self::AUTOCANCEL_CRON );

		if ( $enabled && ! $scheduled ) {

			update_option( 'hupiko_orders_onhold_autocancel_since', time(), false );
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::AUTOCANCEL_CRON );
		} elseif ( ! $enabled && $scheduled ) {
			wp_clear_scheduled_hook( self::AUTOCANCEL_CRON );

			delete_option( 'hupiko_orders_onhold_autocancel_since' );
		}
	}

	public static function run_autocancel() {
		$days = self::autocancel_days();
		if ( ! hupiko_on( 'hupiko_orders_onhold_autocancel' ) || $days <= 0 ) {
			return;
		}

		$cutoff = time() - ( $days * DAY_IN_SECONDS );

		$since = absint( get_option( 'hupiko_orders_onhold_autocancel_since', 0 ) );
		if ( ! $since ) {
			$since = $cutoff;
			update_option( 'hupiko_orders_onhold_autocancel_since', $since, false );
		}

		$previous_ids = array();
		for ( $batch = 0; $batch < 10; $batch++ ) {
			$ids = wc_get_orders( array(
				'status'       => 'on-hold',
				'date_created' => $since . '...' . $cutoff,
				'limit'        => 50,
				'return'       => 'ids',
			) );

			if ( ! $ids ) {
				break;
			}

			if ( $ids === $previous_ids ) {
				break;
			}
			$previous_ids = $ids;

			foreach ( $ids as $id ) {
				$order = wc_get_order( $id );
				if ( $order ) {
					$order->update_status(
						'cancelled',
						sprintf(
							/* translators: %d: number of days without payment */
							__( 'Hupiko: automatically cancelled because payment was not received within %d days.', 'hupiko' ),
							$days
						)
					);
				}
			}
		}
	}

	private static function cleanup_days() {
		return max( self::CLEANUP_MIN_DAYS, absint( get_option( 'hupiko_orders_cancelled_cleanup_days', 1095 ) ) );
	}

	public static function sanitize_cleanup_days( $value ) {
		return (string) max( self::CLEANUP_MIN_DAYS, absint( $value ) );
	}

	public static function maybe_schedule_cleanup() {
		$enabled   = hupiko_on( 'hupiko_orders_cancelled_cleanup' );
		$scheduled = wp_next_scheduled( self::CLEANUP_CRON );

		if ( $enabled && ! $scheduled ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_CRON );
		} elseif ( ! $enabled && $scheduled ) {
			wp_clear_scheduled_hook( self::CLEANUP_CRON );
		}
	}

	public static function run_cleanup() {
		if ( ! hupiko_on( 'hupiko_orders_cancelled_cleanup' ) ) {
			return;
		}

		$cutoff = time() - ( self::cleanup_days() * DAY_IN_SECONDS );

		$skip = array();
		for ( $batch = 0; $batch < 10; $batch++ ) {
			$ids = wc_get_orders( array(
				'status'       => 'cancelled',
				'date_created' => '<' . $cutoff,
				'exclude'      => $skip,
				'limit'        => 50,
				'return'       => 'ids',
			) );

			if ( ! $ids ) {
				break;
			}

			foreach ( $ids as $id ) {
				$skip[] = $id;
				$order  = wc_get_order( $id );
				if ( ! $order ) {
					continue;
				}
				if ( $order->get_date_paid() || '' !== (string) $order->get_transaction_id() || $order->get_total_refunded() > 0 ) {
					continue;
				}
				$order->delete( true );
			}
		}
	}

	private static $refund_parents = array();

	private static $deleting_orders = array();

	public static function remember_refund_parent( $check, $refund ) {
		if ( null === $check && $refund instanceof WC_Order_Refund && $refund->get_id() && $refund->get_parent_id() ) {
			if ( ! self::$refund_parents ) {

				add_action( 'shutdown', array( __CLASS__, 'touch_pending_refund_parents' ), 1 );
			}
			self::$refund_parents[ (int) $refund->get_id() ] = (int) $refund->get_parent_id();
		}
		return $check;
	}

	public static function mark_order_deleting( $order_id ) {
		self::$deleting_orders[ absint( $order_id ) ] = true;
	}

	public static function touch_parent_after_refund_delete( $refund_id ) {
		$refund_id = absint( $refund_id );
		if ( ! isset( self::$refund_parents[ $refund_id ] ) ) {
			return;
		}
		$order_id = self::$refund_parents[ $refund_id ];
		unset( self::$refund_parents[ $refund_id ] );
		self::touch_order( $order_id );
	}

	public static function touch_pending_refund_parents() {
		$pending              = self::$refund_parents;
		self::$refund_parents = array();
		$orders               = array();
		foreach ( $pending as $refund_id => $order_id ) {
			if ( ! wc_get_order( $refund_id ) ) {
				$orders[ $order_id ] = true;
			}
		}
		foreach ( array_keys( $orders ) as $order_id ) {
			self::touch_order( $order_id );
		}
	}

	private static function touch_order( $order_id ) {
		if ( isset( self::$deleting_orders[ $order_id ] ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$order->set_date_modified( time() );
		$order->save();
	}

	public static function clamp_customer_note( $order ) {
		$maxlength = absint( get_option( 'hupiko_orders_note_maxlength', 0 ) );
		if ( $maxlength <= 0 || ! $order instanceof WC_Order ) {
			return;
		}
		$note = (string) $order->get_customer_note();
		if ( mb_strlen( $note ) > $maxlength ) {
			$order->set_customer_note( mb_substr( $note, 0, $maxlength ) );
		}
	}

	private static function status_labels() {
		return array(
			'wc-on-hold'   => sanitize_text_field( get_option( 'hupiko_orders_label_on_hold', 'Havale Bekleniyor' ) ),
			'wc-completed' => sanitize_text_field( get_option( 'hupiko_orders_label_completed', 'Teslim Edildi' ) ),
		);
	}

	public static function rename_statuses( $statuses ) {
		foreach ( self::status_labels() as $key => $label ) {
			if ( $label && isset( $statuses[ $key ] ) ) {
				$statuses[ $key ] = $label;
			}
		}
		return $statuses;
	}

	public static function rename_registered_statuses( $statuses ) {
		foreach ( self::status_labels() as $key => $label ) {
			if ( $label && isset( $statuses[ $key ] ) ) {
				$statuses[ $key ]['label'] = $label;

				$count_label = $label . ' <span class="count">(%s)</span>';
				$statuses[ $key ]['label_count'] = array(
					0          => $count_label,
					1          => $count_label,
					'singular' => $count_label,
					'plural'   => $count_label,
					'context'  => null,
					'domain'   => null,
				);
			}
		}
		return $statuses;
	}

	public static function note_column( $columns ) {

		$split = hupiko_on( 'hupiko_checkout_store_note' );

		foreach ( array( 'hupiko_has_note', 'hupiko_store_note' ) as $key ) {
			if ( isset( $columns[ $key ] ) ) {
				unset( $columns[ $key ] );
			}
		}

		$columns['hupiko_has_note'] = $split ? __( 'Gift note', 'hupiko' ) : __( 'Customer Note', 'hupiko' );
		if ( $split ) {
			$columns['hupiko_store_note'] = __( 'Note to store', 'hupiko' );
		}
		return $columns;
	}

	public static function note_column_hpos( $column, $order ) {
		if ( 'hupiko_has_note' !== $column && 'hupiko_store_note' !== $column ) {
			return;
		}
		if ( ! is_a( $order, 'WC_Order' ) ) {
			$order = wc_get_order( $order );
		}
		if ( 'hupiko_store_note' === $column ) {
			self::render_store_note_cell( $order );
		} else {
			self::render_note_cell( $order );
		}
	}

	public static function note_column_classic( $column, $post_id ) {
		if ( 'hupiko_has_note' !== $column && 'hupiko_store_note' !== $column ) {
			return;
		}
		if ( 'hupiko_store_note' === $column ) {
			self::render_store_note_cell( wc_get_order( $post_id ) );
		} else {
			self::render_note_cell( wc_get_order( $post_id ) );
		}
	}

	private static function render_note_cell( $order ) {
		if ( ! $order ) {
			echo '<span class="hupiko-note-empty">-</span>';
			return;
		}

		$note = trim( (string) $order->get_customer_note() );

		self::render_note_output( $note, __( 'Customer note present', 'hupiko' ), __( 'No customer note', 'hupiko' ) );
	}

	private static function render_store_note_cell( $order ) {
		if ( ! $order ) {
			echo '<span class="hupiko-note-empty">-</span>';
			return;
		}
		$note = trim( (string) $order->get_meta( '_hupiko_store_note' ) );
		self::render_note_output( $note, __( 'Note to store present', 'hupiko' ), __( 'No note to store', 'hupiko' ) );
	}

	private static function render_note_output( $note, $present_label, $absent_label ) {
		if ( hupiko_on( 'hupiko_orders_note_column_content' ) ) {
			if ( '' === $note ) {
				echo '<span class="hupiko-note-empty">-</span>';
			} else {
				echo '<span class="hupiko-note-text" title="' . esc_attr( $note ) . '">' . esc_html( wp_trim_words( $note, 12, '…' ) ) . '</span>';
			}
			return;
		}

		if ( '' !== $note ) {
			echo '<span class="dashicons dashicons-yes hupiko-has-note yes" aria-label="' . esc_attr( $present_label ) . '"></span>';
		} else {
			echo '<span class="dashicons dashicons-no hupiko-has-note no" aria-label="' . esc_attr( $absent_label ) . '"></span>';
		}
	}

	public static function note_column_css() {
		$css = hupiko_on( 'hupiko_orders_note_column_content' )
			? '.column-hupiko_has_note, .column-hupiko_store_note { width: 220px; }'
				. '.hupiko-note-text { font-size: 12px; color: #50575e; display: inline-block; max-width: 220px; }'
				. '.hupiko-note-empty { color: #a7aaad; }'
			: '.column-hupiko_has_note, .column-hupiko_store_note { width: 64px; text-align: center; }';
		return $css
			. '.hupiko-has-note { font-size: 24px; line-height: 1; vertical-align: middle; }'
			. '.hupiko-has-note.yes { color: #46b450; }'
			. '.hupiko-has-note.no  { color: #d63638; }';
	}

	public static function phone_column( $columns ) {
		if ( isset( $columns['hupiko_phone'] ) ) {
			unset( $columns['hupiko_phone'] );
		}
		$columns['hupiko_phone'] = __( 'Phone', 'hupiko' );
		return $columns;
	}

	public static function phone_column_hpos( $column, $order ) {
		if ( 'hupiko_phone' !== $column ) {
			return;
		}
		if ( ! is_a( $order, 'WC_Order' ) ) {
			$order = wc_get_order( $order );
		}
		self::render_phone_cell( $order );
	}

	public static function phone_column_classic( $column, $post_id ) {
		if ( 'hupiko_phone' !== $column ) {
			return;
		}
		self::render_phone_cell( wc_get_order( $post_id ) );
	}

	private static function order_phone( $order ) {
		$phone = trim( (string) $order->get_billing_phone() );
		if ( '' === $phone ) {
			$phone = trim( (string) $order->get_shipping_phone() );
		}
		return $phone;
	}

	public static function whatsapp_phone_url( $phone ) {
		$tr = Hupiko_Checkout::normalize_tr_phone( $phone );
		if ( false !== $tr ) {
			return 'https://wa.me/90' . $tr;
		}
		$digits = preg_replace( '/[^0-9]/', '', (string) $phone );
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		return strlen( $digits ) >= 11 ? 'https://wa.me/' . $digits : '';
	}

	public static function svg_allowed_html() {
		return array(
			'svg'  => array( 'class' => true, 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'style' => true, 'aria-hidden' => true, 'focusable' => true ),
			'path' => array( 'd' => true, 'fill' => true ),
		);
	}

	private static function whatsapp_icon() {
		return '<svg class="hupiko-wa-icon" viewBox="0 0 448 512" width="16" height="16" fill="#25d366" aria-hidden="true" focusable="false"><path d="M380.9 97.1C339 55.1 283.2 32 223.9 32c-122.4 0-222 99.6-222 222 0 39.1 10.2 77.3 29.6 111L0 480l117.7-30.9c32.4 17.7 68.9 27 106.1 27h.1c122.3 0 224.1-99.6 224.1-222 0-59.3-25.2-115-67.1-157zm-157 341.6c-33.2 0-65.7-8.9-94-25.7l-6.7-4-69.8 18.3L72 359.2l-4.4-7c-18.5-29.4-28.2-63.3-28.2-98.2 0-101.7 82.8-184.5 184.6-184.5 49.3 0 95.6 19.2 130.4 54.1 34.8 34.9 56.2 81.2 56.1 130.5 0 101.8-84.9 184.6-186.6 184.6zm101.2-138.2c-5.5-2.8-32.8-16.2-37.9-18-5.1-1.9-8.8-2.8-12.5 2.8-3.7 5.6-14.3 18-17.6 21.8-3.2 3.7-6.5 4.2-12 1.4-32.6-16.3-54-29.1-75.5-66-5.7-9.8 5.7-9.1 16.3-30.3 1.8-3.7.9-6.9-.5-9.7-1.4-2.8-12.5-30.1-17.1-41.2-4.5-10.8-9.1-9.3-12.5-9.5-3.2-.2-6.9-.2-10.6-.2-3.7 0-9.7 1.4-14.8 6.9-5.1 5.6-19.4 19-19.4 46.3 0 27.3 19.9 53.7 22.6 57.4 2.8 3.7 39.1 59.7 94.8 83.8 35.2 15.2 49 16.5 66.6 13.9 10.7-1.6 32.8-13.4 37.4-26.4 4.6-13 4.6-24.1 3.2-26.4-1.3-2.5-5-3.9-10.5-6.6z"/></svg>';
	}

	private static function render_phone_cell( $order ) {
		$phone = $order ? self::order_phone( $order ) : '';
		if ( '' === $phone ) {
			echo '<span class="hupiko-note-empty">-</span>';
			return;
		}
		$wa = self::whatsapp_phone_url( $phone );
		if ( $wa ) {
			echo '<a class="hupiko-wa-link" href="' . esc_url( $wa ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Message on WhatsApp', 'hupiko' ) . '">' . wp_kses( self::whatsapp_icon(), self::svg_allowed_html() ) . '</a>';
		}
		echo '<a class="hupiko-phone-text" href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
	}

	public static function admin_whatsapp_link( $order ) {
		$phone = self::order_phone( $order );
		$wa    = '' !== $phone ? self::whatsapp_phone_url( $phone ) : '';
		if ( '' === $wa ) {
			return;
		}
		$settings_url = admin_url( 'admin.php?page=hupiko&tab=whatsapp' );
		echo '<p class="hupiko-order-whatsapp">'
			. '<a href="' . esc_url( $wa ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Message on WhatsApp (Hupiko)', 'hupiko' ) . '" aria-label="' . esc_attr__( 'Message on WhatsApp (Hupiko)', 'hupiko' ) . '">'
			. wp_kses( self::whatsapp_icon(), self::svg_allowed_html() ) . ' <strong>' . esc_html__( 'Message on WhatsApp', 'hupiko' ) . '</strong></a> '
			. '<a class="hupiko-order-whatsapp-settings" href="' . esc_url( $settings_url ) . '" title="' . esc_attr__( 'Hupiko WhatsApp settings', 'hupiko' ) . '">' . esc_html__( '(Hupiko)', 'hupiko' ) . '</a>'
			. '</p>';
	}

	public static function note_maxlength( $fields ) {
		$maxlength = absint( get_option( 'hupiko_orders_note_maxlength', 0 ) );
		if ( $maxlength > 0 && isset( $fields['order']['order_comments'] ) ) {
			$fields['order']['order_comments']['custom_attributes']['maxlength'] = (string) $maxlength;
		}
		return $fields;
	}

	public static function uncheck_restock() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		wp_print_inline_script_tag(
			"jQuery( document ).ready( function ( $ ) {
				$( document.body ).on( 'wc-order-refund-items-loaded', function () {
					$( '#restock_refunded_items' ).prop( 'checked', false );
				} );
				$( '#restock_refunded_items' ).prop( 'checked', false );
			} );"
		);
	}

	public static function settings_fields() {
		if ( 'general' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		return array(
			array(
				'title' => __( 'Order Behavior', 'hupiko' ),
				'type'  => 'title',
				'id'    => 'hupiko_orders_section',
			),
			array(
				'title'   => __( 'Order editing', 'hupiko' ),
				'desc'     => __( 'Allow editing', 'hupiko' ),
				'desc_tip' => __( 'Orders in the "Processing" status become editable again in the admin screen.', 'hupiko' ),
				'hupiko_more' => __( 'E.g. you can add or remove products or correct the amount after the order is placed. (WooCommerce normally only lets you edit "On hold" orders.)', 'hupiko' ),
				'id'      => 'hupiko_orders_editable_processing',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'   => __( 'Status labels', 'hupiko' ),
				'desc'     => __( 'Change labels', 'hupiko' ),
				'desc_tip' => __( 'The "On hold" and "Completed" statuses appear with the names in the status label fields.', 'hupiko' ),
				'hupiko_more' => __( 'The "On hold" and "Completed" statuses appear with the texts you write in the status label fields, including in the order list, status tabs and counters.', 'hupiko' ),
				'id'      => 'hupiko_orders_rename_statuses',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'   => __( '"On hold" order status label', 'hupiko' ),
				'desc'    => __( 'The name shown on screen for WooCommerce\'s "On hold" order status.', 'hupiko' ),
				'hupiko_more' => __( 'E.g. if you work with bank transfers you can write "Awaiting Transfer".', 'hupiko' ),
				'id'      => 'hupiko_orders_label_on_hold',
				'type'    => 'text',
				'default' => 'Havale Bekleniyor',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_orders_rename_statuses' ),
			),
			array(
				'title'   => __( '"Completed" order status label', 'hupiko' ),
				'desc'    => __( 'The name to display for WooCommerce\'s "completed" order status.', 'hupiko' ),
				'id'      => 'hupiko_orders_label_completed',
				'type'    => 'text',
				'default' => 'Teslim Edildi',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_orders_rename_statuses' ),
			),
			array(
				'title'    => __( 'Phone column on the orders page', 'hupiko' ),
				'desc'     => __( 'Show column with WhatsApp link', 'hupiko' ),
				'desc_tip' => __( 'Adds a phone column and a WhatsApp link to the order list.', 'hupiko' ),
				'hupiko_more' => __( 'Adds the customer phone as a column to the order list; the WhatsApp icon to the left of the number opens a WhatsApp chat with the customer, and clicking the number starts a call. A "Message on WhatsApp" link is also added to the order edit screen. E.g. quickly ask the customer about a missing address detail.', 'hupiko' ),
				'id'       => 'hupiko_orders_phone_column',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'   => __( 'Refund restock checkbox', 'hupiko' ),
				'desc'     => __( 'Uncheck it', 'hupiko' ),
				'desc_tip' => __( 'The "Restock refunded items" box comes unchecked on the refund screen.', 'hupiko' ),
				'hupiko_more' => __( 'The "Restock refunded items" checkbox comes unchecked by default on the order refund screen; it can be checked manually when needed.', 'hupiko' ),
				'id'      => 'hupiko_orders_uncheck_restock',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'    => __( 'On-hold order cancellation', 'hupiko' ),
				'desc'     => __( 'Cancel automatically', 'hupiko' ),
				'desc_tip' => __( 'Orders left "On hold" are cancelled automatically after the "Cancellation period (days)".', 'hupiko' ),
				'hupiko_more' => __( 'Orders left in the "On hold" status are automatically moved to the "Cancelled" status once the "Cancellation period (days)" has passed (checked hourly). Product stock is restored with WooCommerce\'s standard cancellation behavior; an automatic cancellation note is added to the order.', 'hupiko' ),
				'id'       => 'hupiko_orders_onhold_autocancel',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Cancellation period (days)', 'hupiko' ),
				'desc'              => __( 'An "On hold" order with no payment within this many days is cancelled automatically.', 'hupiko' ),
				'hupiko_more'       => __( 'An order in the "On hold" status is automatically cancelled if payment is not received within this many days from the order date.', 'hupiko' ),
				'id'                => 'hupiko_orders_onhold_autocancel_days',
				'type'              => 'number',
				'default'           => '7',
				'custom_attributes' => array(
					'min'                  => '1',
					'step'                 => '1',
					'data-hupiko-requires' => 'hupiko_orders_onhold_autocancel',
				),
			),
			array(
				'title'    => __( 'Cancelled order cleanup', 'hupiko' ),
				'desc'     => __( 'Delete automatically', 'hupiko' ),
				'desc_tip' => __( 'Cancelled orders that never received a payment are deleted after the retention period.', 'hupiko' ),
				'hupiko_more' => __( 'Cancelled orders that never received a payment (typically abandoned or timed-out payment attempts) are permanently deleted once the "Retention period (days)" has passed (checked daily). Orders with a payment or refund record are never deleted: tax and commerce law requires keeping them.', 'hupiko' ),
				'id'       => 'hupiko_orders_cancelled_cleanup',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Retention period (days)', 'hupiko' ),
				'desc'              => __( 'A cancelled order with no payment record is deleted this many days after the order date.', 'hupiko' ),
				'hupiko_more'       => __( 'The minimum is 365 days (1 year): e-commerce regulations require keeping transaction records. E.g. 1095 = 3 years.', 'hupiko' ),
				'id'                => 'hupiko_orders_cancelled_cleanup_days',
				'type'              => 'number',
				'default'           => '1095',
				'custom_attributes' => array(
					'min'                  => '365',
					'step'                 => '1',
					'data-hupiko-requires' => 'hupiko_orders_cancelled_cleanup',
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_orders_section',
			),
		);
	}
}
