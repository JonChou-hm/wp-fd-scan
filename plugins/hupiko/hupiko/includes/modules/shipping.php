<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Shipping {

	const STATUS        = 'shipped';
	const META_NOTIFIED = '_hupiko_customer_notified';

	public static function provider() {
		if ( ! hupiko_on( 'hupiko_shipping_enabled' ) ) {
			return '';
		}
		$provider = get_option( 'hupiko_shipping_provider', 'hupiko' );
		return in_array( $provider, array( 'manual', 'hupiko', 'basitkargo' ), true ) ? $provider : 'hupiko';
	}

	public static function init() {

		if ( hupiko_on( 'hupiko_shipping_free_hides_others' ) ) {
			add_filter( 'woocommerce_package_rates', array( __CLASS__, 'free_shipping_hides_others' ), 100 );
		}

		add_action( 'init', array( __CLASS__, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_status' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( __CLASS__, 'status_is_paid' ) );

		add_action( 'admin_post_hupiko_shipped_email_test', array( __CLASS__, 'handle_shipped_email_test' ) );

		if ( is_admin() ) {
			add_action( 'woocommerce_admin_field_hupiko_carriers', array( __CLASS__, 'render_carriers_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_shipping_carriers', array( __CLASS__, 'sanitize_carriers' ), 10, 3 );
		}

		$provider = self::provider();
		if ( '' === $provider ) {
			return;
		}

		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_action' ) );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_action' ) );

		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'tracking_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'tracking_column_classic' ), 10, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'tracking_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'tracking_column_hpos' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_css' ) );

		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register_email' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 100, 3 );

		add_action( 'woocommerce_update_order', array( __CLASS__, 'on_order_update' ), 100, 1 );

		if ( 'manual' === $provider ) {
			self::init_manual();
		} elseif ( 'basitkargo' === $provider ) {
			self::init_basitkargo();
		}
	}

	private static function init_manual() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_manual_metabox' ) );

		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_manual_shipping' ), 45, 1 );
	}

	const BK_WEBHOOK_ORDER   = 'https://basitkargo.com/woocommerce/order';
	const BK_WEBHOOK_INSTALL = 'https://basitkargo.com/woocommerce/plugin-installed';

	private static function basitkargo_plugin_active() {
		return defined( 'BASIT_KARGO_VERSION' ) || function_exists( 'basit_kargo_init_plugin' );
	}

	private static function init_basitkargo() {

		if ( self::basitkargo_plugin_active() ) {
			add_action( 'admin_notices', array( __CLASS__, 'basitkargo_conflict_notice' ) );
			return;
		}

		add_action( 'rest_api_init', array( __CLASS__, 'register_basitkargo_rest' ) );

		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'bk_order_status_changed' ), 20, 3 );
		add_action( 'wp_trash_post', array( __CLASS__, 'bk_order_trashed' ), 20, 1 );
		add_action( 'woocommerce_before_trash_order', array( __CLASS__, 'bk_order_trashed' ), 20, 1 );

		add_action( 'admin_init', array( __CLASS__, 'bk_maybe_send_install_webhook' ) );
		add_action( 'update_option_hupiko_shipping_bk_token', array( __CLASS__, 'bk_on_token_change' ), 10, 0 );
	}

	public static function basitkargo_conflict_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Hupiko:</strong> '
			. wp_kses_post( __( 'Shipping source is set to <strong>Basit Kargo</strong> but the <strong>Basit Kargo plugin is also active</strong>. Running both at the same time causes duplicate shipping notifications/statuses; the Hupiko shipping source has been disabled for safety. Remove the Basit Kargo plugin and reload this page (existing orders and the token are preserved).', 'hupiko' ) )
			. '</p></div>';
	}

	private static $bk_inbound = false;

	public static function bk_order_status_changed( $order_id, $old_status, $new_status ) {

		if ( self::$bk_inbound ) {
			return;
		}
		$important = array( 'processing', 'shipped', 'completed', 'cancelled', 'refunded', 'failed' );
		$old       = str_replace( 'wc-', '', (string) $old_status );
		$new       = str_replace( 'wc-', '', (string) $new_status );
		if ( ! in_array( $new, $important, true ) || $old === $new ) {
			return;
		}
		$method = ( 'pending' === $old && 'processing' === $new ) ? 'NEW' : 'STATUS_CHANGE';
		self::bk_send_order_webhook( $order_id, $method );
	}

	public static function bk_order_trashed( $order_id ) {
		static $sent = array();

		$order = wc_get_order( (int) $order_id );
		if ( ! $order ) {
			return;
		}
		$oid = $order->get_id();
		if ( isset( $sent[ $oid ] ) ) {
			return;
		}
		$sent[ $oid ] = true;
		self::bk_send_order_webhook( $oid, 'DELETE' );
	}

	private static function bk_send_order_webhook( $order_id, $method ) {
		$token = (string) get_option( 'hupiko_shipping_bk_token', '' );
		if ( '' === $token ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::bk_order_ships( $order ) ) {
			return;
		}

		wp_remote_post( self::BK_WEBHOOK_ORDER, array(
			'body'        => wp_json_encode( self::bk_build_payload( $order, $method, $token ) ),
			'headers'     => array(
				'Content-Type' => 'application/json',
				'User-Agent'   => 'Hupiko-WooCommerce-Plugin/' . HUPIKO_VERSION,
			),
			'timeout'     => 3,
			'blocking'    => false,
			'sslverify'   => true,
			'httpversion' => '1.1',
		) );
	}

	private static function bk_order_ships( $order ) {
		$methods = $order->get_shipping_methods();
		if ( $methods ) {
			$pickup = true;
			foreach ( $methods as $method_obj ) {
				if ( ! in_array( $method_obj->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
					$pickup = false;
					break;
				}
			}
			if ( $pickup ) {
				return false;
			}
		}
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( ! $product || $product->needs_shipping() ) {
				return true;
			}
		}
		return false;
	}

	private static function bk_order_data( $order ) {
		$data = $order->get_data();
		foreach ( array( 'customer_ip_address', 'customer_user_agent', 'order_key', 'transaction_id', 'cart_hash' ) as $key ) {
			unset( $data[ $key ] );
		}
		$keep              = (array) apply_filters( 'hupiko_basitkargo_order_meta_keys', array( '_billing_neighborhood', '_shipping_neighborhood' ), $order );
		$data['meta_data'] = array();
		foreach ( $order->get_meta_data() as $meta ) {
			if ( in_array( $meta->key, $keep, true ) ) {
				$data['meta_data'][] = array(
					'id'    => $meta->id,
					'key'   => $meta->key,
					'value' => $meta->value,
				);
			}
		}
		return $data;
	}

	private static function bk_build_payload( $order, $method, $token ) {
		$shipping_company = '';
		foreach ( $order->get_shipping_methods() as $method_obj ) {
			$shipping_company = $method_obj->get_method_title();
			break;
		}

		$items = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}
			$meta = array();
			foreach ( $item->get_formatted_meta_data( '_' ) as $m ) {
				$meta[] = array(
					'key'   => wp_strip_all_tags( $m->display_key ),
					'value' => wp_strip_all_tags( $m->display_value ),
				);
			}
			$items[] = array(
				'name'         => $item->get_name(),
				'product_id'   => $item->get_product_id(),
				'variation_id' => $item->get_variation_id(),
				'quantity'     => $item->get_quantity(),
				'subtotal'     => $item->get_subtotal(),
				'total'        => $item->get_total(),
				'sku'          => $product->get_sku(),
				'weight'       => $product->get_weight(),
				'length'       => $product->get_length(),
				'width'        => $product->get_width(),
				'height'       => $product->get_height(),
				'meta_data'    => $meta,
			);
		}

		return array(
			'order'                   => self::bk_order_data( $order ),
			'orderItems'              => $items,
			'token'                   => $token,
			'siteUrl'                 => get_site_url(),
			'method'                  => $method,
			'selectedShippingCompany' => $shipping_company,
			'orderCreatedDate'        => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d\TH:i:s' ) : '',
			'pluginVersion'           => HUPIKO_VERSION,
		);
	}

	public static function bk_send_exchange_webhook( $return_id, $order, array $rows ) {
		$token = (string) get_option( 'hupiko_shipping_bk_token', '' );
		if ( '' === $token ) {
			return;
		}

		$data                 = self::bk_order_data( $order );
		$data['id']           = (int) $return_id;
		$data['status']       = 'processing';
		$data['total']        = '0';
		$data['discount_total'] = '0';
		$data['shipping_total']  = '0';
		$data['cart_tax']        = '0';
		$data['total_tax']       = '0';

		$items = array();
		foreach ( $rows as $row ) {
			$product = $row['product'];
			$is_var  = $product->is_type( 'variation' );
			$items[] = array(
				'name'         => $product->get_name(),
				'product_id'   => $is_var ? $product->get_parent_id() : $product->get_id(),
				'variation_id' => $is_var ? $product->get_id() : 0,
				'quantity'     => (int) $row['qty'],
				'subtotal'     => '0',
				'total'        => '0',
				'sku'          => $product->get_sku(),
				'weight'       => $product->get_weight(),
				'length'       => $product->get_length(),
				'width'        => $product->get_width(),
				'height'       => $product->get_height(),
				'meta_data'    => array( array(
					'key'   => 'Hupiko',
					/* translators: %d: return request id */
					'value' => sprintf( __( 'Exchange shipment (return request %s)', 'hupiko' ), Hupiko_Returns::format_number( $return_id ) ),
				) ),
			);
		}

		$shipping_company = '';
		foreach ( $order->get_shipping_methods() as $method_obj ) {
			$shipping_company = $method_obj->get_method_title();
			break;
		}

		wp_remote_post( self::BK_WEBHOOK_ORDER, array(
			'body'        => wp_json_encode( array(
				'order'                   => $data,
				'orderItems'              => $items,
				'token'                   => $token,
				'siteUrl'                 => get_site_url(),
				'method'                  => 'NEW',
				'selectedShippingCompany' => $shipping_company,
				'orderCreatedDate'        => current_time( 'Y-m-d\TH:i:s' ),
				'pluginVersion'           => HUPIKO_VERSION,
			) ),
			'headers'     => array(
				'Content-Type' => 'application/json',
				'User-Agent'   => 'Hupiko-WooCommerce-Plugin/' . HUPIKO_VERSION,
			),
			'timeout'     => 3,
			'blocking'    => false,
			'sslverify'   => true,
			'httpversion' => '1.1',
		) );
	}

	public static function bk_on_token_change() {
		$token = (string) get_option( 'hupiko_shipping_bk_token', '' );
		if ( '' !== $token ) {
			self::bk_send_install_webhook( $token );
			delete_transient( 'hupiko_bk_install_backoff' );
		}
	}

	public static function bk_maybe_send_install_webhook() {

		if ( wp_doing_ajax() ) {
			return;
		}
		if ( get_option( 'hupiko_shipping_bk_installed_version' ) === HUPIKO_VERSION ) {
			return;
		}
		$token = (string) get_option( 'hupiko_shipping_bk_token', '' );
		if ( '' === $token ) {
			update_option( 'hupiko_shipping_bk_installed_version', HUPIKO_VERSION );
			return;
		}
		if ( get_transient( 'hupiko_bk_install_backoff' ) ) {
			return;
		}
		if ( self::bk_send_install_webhook( $token ) ) {
			update_option( 'hupiko_shipping_bk_installed_version', HUPIKO_VERSION );
		} else {
			set_transient( 'hupiko_bk_install_backoff', 1, HOUR_IN_SECONDS );
		}
	}

	private static function bk_send_install_webhook( $token ) {
		$response = wp_remote_post( self::BK_WEBHOOK_INSTALL, array(
			'body'      => wp_json_encode( array(
				'token'               => $token,
				'site_url'            => get_site_url(),
				'plugin_version'      => HUPIKO_VERSION,
				'wordpress_version'   => get_bloginfo( 'version' ),
				'woocommerce_version' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			) ),
			'headers'   => array(
				'Content-Type' => 'application/json',
				'User-Agent'   => 'Hupiko-WooCommerce-Plugin/' . HUPIKO_VERSION,
			),
			'timeout'   => 10,
			'blocking'  => true,
			'sslverify' => true,
		) );
		$code = wp_remote_retrieve_response_code( $response );
		return ! is_wp_error( $response ) && $code >= 200 && $code < 300;
	}

	public static function register_basitkargo_rest() {
		register_rest_route( 'basitkargo/v1', '/update-shipment', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'handle_basitkargo_shipment' ),
			'permission_callback' => array( __CLASS__, 'verify_basitkargo_token' ),
			'args'                => array(
				'order_id'        => array( 'required' => true, 'type' => 'integer' ),
				'tracking_number' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'carrier'         => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'tracking_link'   => array( 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ),
				'shipment_date'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'completed'       => array( 'type' => 'boolean' ),
				'shipped'         => array( 'type' => 'boolean' ),
			),
		) );
	}

	public static function verify_basitkargo_token( $request ) {
		$stored = (string) get_option( 'hupiko_shipping_bk_token', '' );
		if ( '' === $stored ) {
			return new WP_Error( 'no_token', __( 'Basit Kargo token is not configured', 'hupiko' ), array( 'status' => 401 ) );
		}
		$sent = (string) $request->get_header( 'x-basitkargo-token' );
		if ( '' === $sent || ! hash_equals( $stored, $sent ) ) {
			return new WP_Error( 'unauthorized', __( 'Unauthorized request', 'hupiko' ), array( 'status' => 401 ) );
		}
		return true;
	}

	public static function handle_basitkargo_shipment( $request ) {
		$ref_id = (int) $request->get_param( 'order_id' );

		if ( 'hupiko_return' === get_post_type( $ref_id ) && class_exists( 'Hupiko_Returns' ) ) {
			Hupiko_Returns::set_exchange_tracking( $ref_id, array(
				'carrier'         => (string) $request->get_param( 'carrier' ),
				'tracking_number' => (string) $request->get_param( 'tracking_number' ),
				'tracking_link'   => (string) $request->get_param( 'tracking_link' ),
				'date'            => (string) $request->get_param( 'shipment_date' ),
			), 'Basit Kargo' );
			return rest_ensure_response( array( 'success' => true, 'type' => 'hupiko_return' ) );
		}

		$order = wc_get_order( $ref_id );
		if ( ! $order ) {
			return new WP_Error( 'invalid_order', __( 'Order not found', 'hupiko' ), array( 'status' => 404 ) );
		}

		self::write_tracking_from_request( $order, $request, true );
		$order->save();

		self::$bk_inbound = true;
		try {
			if ( true === $request->get_param( 'completed' ) ) {
				if ( 'completed' !== $order->get_status() ) {
					$order->update_status( 'completed', __( 'Basit Kargo: shipment delivered', 'hupiko' ) );
				}
			} elseif ( true === $request->get_param( 'shipped' ) ) {
				if ( self::STATUS !== $order->get_status() ) {
					$order->update_status( self::STATUS, __( 'Basit Kargo: shipment created', 'hupiko' ) );
				}
			}
		} finally {
			self::$bk_inbound = false;
		}

		return new WP_REST_Response( array(
			'status'   => 'success',
			'order_id' => $order->get_id(),
		), 200 );
	}

	public static function add_manual_metabox() {
		$screen = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'hupiko_manual_shipping',
			__( 'Shipping Info (Hupiko)', 'hupiko' ),
			array( __CLASS__, 'render_manual_metabox' ),
			$screen,
			'side',
			'high'
		);
	}

	public static function render_manual_metabox( $post_or_order ) {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order ) {
			return;
		}

		$trackings = self::get_trackings( $order );

		$cur       = self::primary_tracking_raw( $order );
		$carrier   = isset( $cur['carrier'] ) ? (string) $cur['carrier'] : '';
		$number    = isset( $cur['tracking_number'] ) ? (string) $cur['tracking_number'] : '';
		$link      = isset( $cur['tracking_link'] ) ? (string) $cur['tracking_link'] : '';
		$date      = (string) $order->get_meta( 'shipment_date' );
		$labels    = self::active_carrier_labels();

		if ( '' === $carrier ) {
			$carrier = self::default_carrier();
		}
		$is_known  = '' !== $carrier && in_array( $carrier, $labels, true );
		$multi     = count( $trackings ) > 1;

		wp_nonce_field( 'hupiko_manual_shipping', 'hupiko_manual_shipping_nonce' );

		?>
		<?php if ( $multi ) : ?>
			<p style="color:#b26200;margin:0 0 10px;"><?php
				/* translators: %s: number of packages */
				printf( esc_html__( 'This order has %s packages recorded (panel/multi). The field below edits the first package.', 'hupiko' ), count( $trackings ) );
			?></p>
		<?php endif; ?>
		<div class="hupiko-manual-field">
			<label for="hupiko_manual_carrier"><?php echo esc_html__( 'Carrier', 'hupiko' ); ?></label>
			<select id="hupiko_manual_carrier" name="hupiko_manual_carrier">
				<option value=""><?php echo esc_html__( '- Select -', 'hupiko' ); ?></option>
				<?php foreach ( $labels as $label ) : ?>
					<option value="<?php echo esc_attr( $label ); ?>" <?php selected( $is_known && $carrier === $label ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
				<option value="__other__" <?php selected( '' !== $carrier && ! $is_known ); ?>><?php echo esc_html__( 'Other…', 'hupiko' ); ?></option>
			</select>
			<input type="text" id="hupiko-manual-carrier-other" name="hupiko_manual_carrier_other"
				placeholder="<?php echo esc_attr__( 'Company name', 'hupiko' ); ?>" value="<?php echo esc_attr( $is_known ? '' : $carrier ); ?>"
				style="display:<?php echo ( '' !== $carrier && ! $is_known ) ? 'block' : 'none'; ?>;">
		</div>
		<div class="hupiko-manual-field">
			<label for="hupiko_manual_tracking"><?php echo esc_html__( 'Tracking number', 'hupiko' ); ?></label>
			<input type="text" id="hupiko_manual_tracking" name="hupiko_manual_tracking" value="<?php echo esc_attr( $number ); ?>">
		</div>
		<div class="hupiko-manual-field">
			<label for="hupiko_manual_link"><?php echo esc_html__( 'Tracking link (auto-generated from the carrier if empty)', 'hupiko' ); ?></label>
			<input type="url" id="hupiko_manual_link" name="hupiko_manual_link" value="<?php echo esc_attr( $link ); ?>" placeholder="https://…">
		</div>
		<div class="hupiko-manual-field">
			<label for="hupiko_manual_date"><?php echo esc_html__( 'Shipping date', 'hupiko' ); ?></label>
			<input type="date" id="hupiko_manual_date" name="hupiko_manual_date" value="<?php echo esc_attr( preg_match( '/^\d{4}-\d{2}-\d{2}/', $date ) ? substr( $date, 0, 10 ) : '' ); ?>">
		</div>
		<label style="display:block;margin:10px 0 0;">
			<input type="checkbox" name="hupiko_manual_mark_shipped" value="1" checked>
			<strong><?php echo esc_html__( 'Mark as Shipped', 'hupiko' ); ?></strong>
		</label>
		<p style="color:#646970;margin:4px 0 0;"><?php echo esc_html__( 'If checked, saving moves the order to the "Shipped" status and the shipping email is sent to the customer. If you uncheck it, the tracking info is saved but the status does not change (if you have not shipped it yet).', 'hupiko' ); ?></p>
		<?php
		$inline_js = <<<'HUPIKOJS'
			( function () {
				var sel = document.getElementById( 'hupiko_manual_carrier' );
				var other = document.getElementById( 'hupiko-manual-carrier-other' );
				if ( sel && other ) {
					sel.addEventListener( 'change', function () {
						other.style.display = ( '__other__' === sel.value ) ? 'block' : 'none';
					} );
				}
			} )();
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}

	public static function save_manual_shipping( $order_id ) {
		if ( ! isset( $_POST['hupiko_manual_shipping_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( $_POST['hupiko_manual_shipping_nonce'] ), 'hupiko_manual_shipping' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$sel     = isset( $_POST['hupiko_manual_carrier'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_manual_carrier'] ) ) : '';
		$carrier = ( '__other__' === $sel )
			? ( isset( $_POST['hupiko_manual_carrier_other'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_manual_carrier_other'] ) ) : '' )
			: $sel;
		$number  = isset( $_POST['hupiko_manual_tracking'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_manual_tracking'] ) ) : '';
		$link    = isset( $_POST['hupiko_manual_link'] ) ? esc_url_raw( wp_unslash( $_POST['hupiko_manual_link'] ) ) : '';
		$date    = isset( $_POST['hupiko_manual_date'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_manual_date'] ) ) : '';

		if ( '' === $carrier && '' === $number ) {
			return;
		}

		$cur          = self::primary_tracking_raw( $order );
		$base_carrier = isset( $cur['carrier'] ) ? (string) $cur['carrier'] : '';
		if ( '' === $base_carrier ) {
			$base_carrier = self::default_carrier();
		}
		$base_number = isset( $cur['tracking_number'] ) ? (string) $cur['tracking_number'] : '';
		$base_link   = isset( $cur['tracking_link'] ) ? (string) $cur['tracking_link'] : '';
		$base_date   = (string) $order->get_meta( 'shipment_date' );
		$base_date   = preg_match( '/^\d{4}-\d{2}-\d{2}/', $base_date ) ? substr( $base_date, 0, 10 ) : '';
		if ( $carrier === $base_carrier && $number === $base_number && $link === $base_link && $date === $base_date ) {
			return;
		}

		self::sync_primary_tracking( $order, array(
			'tracking_number' => $number,
			'carrier'         => $carrier,
			'tracking_link'   => $link,
			'shipment_date'   => $date,
		) );

		$mark = ! empty( $_POST['hupiko_manual_mark_shipped'] );
		if ( $mark && self::STATUS !== $order->get_status() ) {
			$order->update_status( self::STATUS, __( 'Hupiko: shipping info entered manually', 'hupiko' ) );
		} else {
			$order->save();
		}
	}

	public static function free_shipping_hides_others( $rates ) {
		$free_shipping = array();

		foreach ( $rates as $rate_id => $rate ) {
			if ( 'free_shipping' === $rate->method_id ) {
				$free_shipping[ $rate_id ] = $rate;
				break;
			}
		}

		return ! empty( $free_shipping ) ? $free_shipping : $rates;
	}

	public static function register_status() {
		register_post_status( 'wc-' . self::STATUS, array(
			'label'                     => __( 'Shipped', 'hupiko' ),
			'public'                    => true,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of orders */
			'label_count'               => _n_noop( 'Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>', 'hupiko' ),
		) );
	}

	public static function add_status( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$out[ 'wc-' . self::STATUS ] = __( 'Shipped', 'hupiko' );
			}
		}
		if ( ! isset( $out[ 'wc-' . self::STATUS ] ) ) {
			$out[ 'wc-' . self::STATUS ] = __( 'Shipped', 'hupiko' );
		}
		return $out;
	}

	public static function status_is_paid( $statuses ) {
		$statuses[] = self::STATUS;
		return $statuses;
	}

	public static function bulk_action( $actions ) {
		$actions[ 'mark_' . self::STATUS ] = __( 'Mark as shipped', 'hupiko' );
		return $actions;
	}

	public static function admin_css() {
		wp_enqueue_style( 'hupiko-shipping-admin', HUPIKO_URL . 'assets/shipping-admin.css', array(), HUPIKO_VERSION );
	}

	public static function builtin_carriers() {
		return array(
			'aras'         => array( 'label' => 'Aras Kargo',        'url' => 'https://ebranch.araskargo.com.tr/track/{code}' ),
			'yurtici'      => array( 'label' => 'Yurtiçi Kargo',     'url' => 'https://www.yurticikargo.com/tr/online-servisler/gonderi-sorgula?code={code}' ),
			'ptt'          => array( 'label' => 'PTT Kargo',         'url' => 'https://gonderitakip.ptt.gov.tr/Track/Verify?q={code}' ),
			'surat'        => array( 'label' => 'Sürat Kargo',       'url' => 'https://www.suratkargo.com.tr/KargoTakip/?kargotakipno={code}' ),
			'hepsijet'     => array( 'label' => 'HepsiJET',          'url' => 'https://www.hepsijet.com/gonderi-takibi/{code}' ),
			'trendyol'     => array( 'label' => 'Trendyol Express',  'url' => 'https://kargotakip.trendyol.com/?orderNumber={code}' ),
			'kolaygelsin'  => array( 'label' => 'Kolay Gelsin',      'url' => 'https://kolaygelsin.com/tracking?code={code}' ),
			'ups'          => array( 'label' => 'UPS',               'url' => 'https://www.ups.com.tr/WaybillSorgu.aspx?Waybill={code}' ),
			'dhl'          => array( 'label' => 'DHL',               'url' => 'https://www.dhl.com/tr-tr/home/tracking.html?tracking-id={code}' ),

			'dhlecommerce' => array( 'label' => 'DHL eCommerce (MNG)', 'url' => 'https://www.dhlecommerce.com.tr/gonderitakip?gonderino={code}' ),
			'fedex'        => array( 'label' => 'FedEx',             'url' => 'https://www.fedex.com/fedextrack/?action=track&tracknumbers={code}' ),
			'iyi'          => array( 'label' => 'İyi Kargo',         'url' => 'https://www.geowix.com/kargom-nerede?tracking_code={code}' ),
			'kargoist'     => array( 'label' => 'Kargoist',          'url' => 'https://kargotakip.kargoist.com/hareket.asp?har_kod={code}' ),
			'scotty'       => array( 'label' => 'Scotty',            'url' => 'https://nerede.scotty.com.tr/kargom-nerede?code={code}' ),
			'jetizz'       => array( 'label' => 'Jetizz',            'url' => 'https://app.jetizz.com/gonderi-takip?code={code}' ),
		);
	}

	public static function carriers_config() {
		$c = get_option( 'hupiko_shipping_carriers', array() );
		return array(
			'disabled' => isset( $c['disabled'] ) && is_array( $c['disabled'] ) ? $c['disabled'] : array(),
			'custom'   => isset( $c['custom'] ) && is_array( $c['custom'] ) ? $c['custom'] : array(),
			'default'  => isset( $c['default'] ) ? (string) $c['default'] : '',
		);
	}

	private static function all_carrier_urls() {
		$out = array();
		foreach ( self::builtin_carriers() as $c ) {
			$out[ $c['label'] ] = $c['url'];
		}
		foreach ( self::carriers_config()['custom'] as $c ) {
			if ( ! empty( $c['name'] ) && ! empty( $c['url'] ) ) {
				$out[ $c['name'] ] = $c['url'];
			}
		}
		return $out;
	}

	public static function active_carrier_labels() {
		$disabled = self::carriers_config()['disabled'];
		$labels   = array();
		foreach ( self::builtin_carriers() as $key => $c ) {
			if ( ! in_array( $key, $disabled, true ) ) {
				$labels[] = $c['label'];
			}
		}
		foreach ( self::carriers_config()['custom'] as $c ) {

			$active = ! isset( $c['active'] ) || $c['active'];
			if ( ! empty( $c['name'] ) && $active ) {
				$labels[] = $c['name'];
			}
		}
		return $labels;
	}

	public static function default_carrier() {
		$default = self::carriers_config()['default'];
		return in_array( $default, self::active_carrier_labels(), true ) ? $default : '';
	}

	public static function tracking_url_for_carrier( $carrier, $tracking_number ) {
		$number = trim( (string) $tracking_number );
		if ( '' === trim( (string) $carrier ) || '' === $number ) {
			return '';
		}
		$strip  = function ( $name ) {
			return Hupiko_Address_Picker::normalize( preg_replace( '/\bkargo\b|\bcargo\b/iu', '', (string) $name ) );
		};
		$target = $strip( $carrier );
		foreach ( self::all_carrier_urls() as $label => $url ) {
			if ( $strip( $label ) === $target ) {
				return str_replace( '{code}', rawurlencode( $number ), $url );
			}
		}
		return '';
	}

	private static function fill_tracking_links( $trackings ) {
		foreach ( $trackings as &$tr ) {
			if ( empty( $tr['tracking_link'] ) && ! empty( $tr['carrier'] ) ) {
				$url = self::tracking_url_for_carrier( $tr['carrier'], $tr['tracking_number'] );
				if ( '' !== $url ) {
					$tr['tracking_link'] = $url;
				}
			}
		}
		return $trackings;
	}

	public static function get_trackings( $order ) {
		$raw = $order->get_meta( '_hupiko_trackings' );
		if ( $raw ) {
			$list = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
			if ( is_array( $list ) ) {
				$out = array();
				foreach ( $list as $entry ) {
					if ( is_array( $entry ) && ! empty( $entry['tracking_number'] ) ) {
						$out[] = $entry;
					}
				}
				if ( $out ) {
					return self::fill_tracking_links( $out );
				}
			}
		}

		$tracking = $order->get_meta( 'tracking_number' );
		if ( ! $tracking ) {
			return array();
		}
		return self::fill_tracking_links( array( array(
			'tracking_number' => $tracking,
			'carrier'         => $order->get_meta( 'carrier' ),
			'tracking_link'   => $order->get_meta( 'tracking_link' ),
			'shipment_date'   => $order->get_meta( 'shipment_date' ),
			'package_ordinal' => null,
		) ) );
	}

	private static function primary_tracking_raw( $order ) {
		$raw = $order->get_meta( '_hupiko_trackings' );
		if ( $raw ) {
			$list = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
			if ( is_array( $list ) ) {
				foreach ( $list as $entry ) {
					if ( is_array( $entry ) && ! empty( $entry['tracking_number'] ) ) {
						return $entry;
					}
				}
			}
		}
		if ( ! $order->get_meta( 'tracking_number' ) ) {
			return array();
		}
		return array(
			'tracking_number' => (string) $order->get_meta( 'tracking_number' ),
			'carrier'         => (string) $order->get_meta( 'carrier' ),
			'tracking_link'   => (string) $order->get_meta( 'tracking_link' ),
			'shipment_date'   => (string) $order->get_meta( 'shipment_date' ),
		);
	}

	private static function sync_primary_tracking( $order, array $fields, $sync_json = true ) {
		foreach ( $fields as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}

		if ( ! $sync_json ) {
			return;
		}
		$raw = $order->get_meta( '_hupiko_trackings' );
		if ( ! $raw ) {
			return;
		}
		$list = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		if ( ! is_array( $list ) || ! $list ) {
			return;
		}
		$keys  = array_keys( $list );
		$entry = is_array( $list[ $keys[0] ] ) ? $list[ $keys[0] ] : array();
		foreach ( $fields as $key => $value ) {
			$entry[ $key ] = $value;
		}
		$list[ $keys[0] ] = $entry;

		$order->update_meta_data( '_hupiko_trackings', is_array( $raw ) ? $list : wp_json_encode( $list ) );
	}

	private static function render_tracking( $order ) {
		$trackings = self::get_trackings( $order );
		if ( ! $trackings ) {
			echo '-';
			return;
		}
		$multi = count( $trackings ) > 1;
		echo '<span class="hupiko-tracking">';
		foreach ( $trackings as $i => $tr ) {
			echo '<span class="hupiko-tracking-item">';

			$head = '';
			if ( $multi ) {
				$n = ! empty( $tr['package_ordinal'] ) ? (int) $tr['package_ordinal'] : $i + 1;
				/* translators: %s: package number */
				$head = sprintf( __( 'Package %s:', 'hupiko' ), $n );
			}
			if ( ! empty( $tr['carrier'] ) ) {
				$head .= ( '' !== $head ? ' ' : '' ) . $tr['carrier'];
			}
			if ( '' !== $head ) {
				echo '<span class="hupiko-tracking-carrier">' . esc_html( $head ) . '</span>';
			}

			if ( ! empty( $tr['tracking_link'] ) ) {
				echo '<a href="' . esc_url( $tr['tracking_link'] ) . '" target="_blank" rel="noopener">' . esc_html( $tr['tracking_number'] ) . '</a>';
			} else {
				echo esc_html( $tr['tracking_number'] );
			}
			echo '</span>';
		}
		echo '</span>';
	}

	public static function tracking_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$new['hupiko_tracking'] = __( 'Tracking No', 'hupiko' );
			}
		}
		if ( ! isset( $new['hupiko_tracking'] ) ) {
			$new['hupiko_tracking'] = __( 'Tracking No', 'hupiko' );
		}
		return $new;
	}

	public static function tracking_column_classic( $column, $post_id ) {
		if ( 'hupiko_tracking' !== $column ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order ) {
			self::render_tracking( $order );
		}
	}

	public static function tracking_column_hpos( $column, $order ) {
		if ( 'hupiko_tracking' !== $column ) {
			return;
		}
		if ( is_a( $order, 'WC_Order' ) ) {
			self::render_tracking( $order );
		}
	}

	public static function register_email( $emails ) {
		if ( ! class_exists( 'WC_Email_Hupiko_Shipped' ) ) {
			require_once HUPIKO_DIR . 'includes/class-hupiko-email-shipped.php';
		}
		$emails['WC_Email_Hupiko_Shipped'] = new WC_Email_Hupiko_Shipped();
		return $emails;
	}

	public static function pending_notifications( $order ) {
		$numbers = array();
		foreach ( self::get_trackings( $order ) as $tr ) {
			$numbers[] = (string) $tr['tracking_number'];
		}

		$notified_raw = $order->get_meta( '_hupiko_notified_trackings' );
		$has_log      = is_array( $notified_raw ) || '' !== (string) $notified_raw;
		$notified     = array();
		if ( $has_log ) {
			$decoded  = is_array( $notified_raw ) ? $notified_raw : json_decode( (string) $notified_raw, true );
			$notified = is_array( $decoded ) ? $decoded : array();
		}

		$legacy_notified = $order->get_meta( self::META_NOTIFIED ) === 'yes';
		if ( ! $has_log && $legacy_notified ) {
			$notified = $numbers ? array( $numbers[0] ) : array();
		}

		$new = array_values( array_diff( $numbers, $notified ) );
		if ( ! $numbers && ! $legacy_notified ) {

			$new = array( 'no-tracking' );
		}
		return $new;
	}

	public static function maybe_notify( $order ) {
		if ( $order->get_status() !== self::STATUS ) {
			return;
		}

		if ( ! self::pending_notifications( $order ) ) {
			return;
		}

		$numbers = array();
		foreach ( self::get_trackings( $order ) as $tr ) {
			$numbers[] = (string) $tr['tracking_number'];
		}

		$emails = WC()->mailer()->get_emails();
		if ( ! isset( $emails['WC_Email_Hupiko_Shipped'] ) ) {
			return;
		}

		if ( ! $emails['WC_Email_Hupiko_Shipped']->trigger( $order->get_id() ) ) {
			return;
		}
		$order->update_meta_data( self::META_NOTIFIED, 'yes' );
		$order->update_meta_data( '_hupiko_notified_trackings', wp_json_encode( array_values( $numbers ) ) );
		$order->save();
	}

	public static function on_status_changed( $order_id, $old_status, $new_status ) {
		if ( $new_status !== self::STATUS ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::maybe_notify( $order );
		}
	}

	public static function on_order_update( $order_id ) {
		static $busy = false;
		if ( $busy ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$busy = true;
		self::maybe_notify( $order );
		$busy = false;
	}

	private static function write_tracking_from_request( $order, $request, $sync_json = false ) {
		$fields = array();
		foreach ( array( 'tracking_number', 'carrier', 'tracking_link', 'shipment_date' ) as $key ) {
			$value = $request->get_param( $key );
			if ( ! empty( $value ) ) {
				$fields[ $key ] = $value;
			}
		}
		if ( $fields ) {
			self::sync_primary_tracking( $order, $fields, $sync_json );
		}
	}

	public static function render_carriers_field( $value ) {
		$config   = self::carriers_config();
		$disabled = $config['disabled'];
		$default  = $config['default'];
		$id       = esc_attr( $value['id'] );
		$show     = isset( $value['custom_attributes']['data-hupiko-show-when-provider'] )
			? (string) $value['custom_attributes']['data-hupiko-show-when-provider']
			: '';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp hupiko-carriers-field"<?php echo '' !== $show ? ' data-hupiko-show-when-provider="' . esc_attr( $show ) . '"' : ''; ?>>
				<p class="description" style="margin:0 0 12px;"><?php echo wp_kses_post( __( 'Manage the carrier list shown on the order screen: deactivate a carrier, pick the default carrier or add your own carrier (<code>{code}</code> is replaced with the tracking number). An inactive carrier is not shown in the list but tracking links of old orders are preserved.', 'hupiko' ) ); ?></p>
				<div class="hk-table-card hupiko-carriers-card">
				<table class="hk-table hupiko-carriers-table">
					<thead>
						<tr>
							<th class="col-carrier"><?php echo esc_html__( 'Carrier', 'hupiko' ); ?></th>
							<th class="col-active"><?php echo esc_html__( 'Active', 'hupiko' ); ?></th>
							<th class="col-default"><?php echo esc_html__( 'Default', 'hupiko' ); ?></th>
							<th class="col-remove"></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( self::builtin_carriers() as $key => $c ) :
						$is_active     = ! in_array( $key, $disabled, true );
						$active_id     = 'hupiko-carrier-active-' . sanitize_html_class( $key );
						$default_id    = 'hupiko-carrier-default-' . sanitize_html_class( $key );
						/* translators: %s: carrier name */
						$active_label  = sprintf( __( 'Show %s', 'hupiko' ), $c['label'] );
						/* translators: %s: carrier name */
						$default_label = sprintf( __( 'Set %s as default', 'hupiko' ), $c['label'] ); ?>
						<tr>
							<td class="col-carrier"><?php echo esc_html( $c['label'] ); ?></td>
							<td class="col-active"><label class="screen-reader-text" for="<?php echo esc_attr( $active_id ); ?>"><?php echo esc_html( $active_label ); ?></label><input id="<?php echo esc_attr( $active_id ); ?>" type="checkbox" name="<?php echo esc_attr( $id ); ?>[active][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $is_active ); ?>></td>
							<td class="col-default"><label class="screen-reader-text" for="<?php echo esc_attr( $default_id ); ?>"><?php echo esc_html( $default_label ); ?></label><input id="<?php echo esc_attr( $default_id ); ?>" type="radio" name="<?php echo esc_attr( $id ); ?>[default]" value="<?php echo esc_attr( $c['label'] ); ?>" <?php checked( $default, $c['label'] ); ?>></td>
							<td class="col-remove"></td>
						</tr>
					<?php endforeach; ?>
						<tr class="hupiko-carriers-sep"><td colspan="4"><?php echo esc_html__( 'Custom carriers', 'hupiko' ); ?></td></tr>
					<?php

					foreach ( $config['custom'] as $i => $row ) :
						$name     = isset( $row['name'] ) ? $row['name'] : '';
						$url      = isset( $row['url'] ) ? $row['url'] : '';
						$c_active = ! isset( $row['active'] ) || $row['active'];
						$c_label  = '' !== $name ? $name : __( 'Custom carrier', 'hupiko' );
						$c_active_id  = 'hupiko-carrier-custom-active-' . (int) $i;
						$c_default_id = 'hupiko-carrier-custom-default-' . (int) $i;
						/* translators: %s: carrier name */
						$c_active_label  = sprintf( __( 'Show %s', 'hupiko' ), $c_label );
						/* translators: %s: carrier name */
						$c_default_label = sprintf( __( 'Set %s as default', 'hupiko' ), $c_label ); ?>
						<tr class="hupiko-custom-row">
							<td class="col-carrier">
								<div class="hupiko-custom-inputs">
									<input type="text" class="hupiko-custom-name" name="<?php echo esc_attr( $id ); ?>[custom][<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr__( 'Company name', 'hupiko' ); ?>">
									<input type="text" class="hupiko-custom-url" name="<?php echo esc_attr( $id ); ?>[custom][<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $url ); ?>" placeholder="https://firma.com/takip?no={code}">
								</div>
							</td>
							<td class="col-active"><label class="screen-reader-text" for="<?php echo esc_attr( $c_active_id ); ?>"><?php echo esc_html( $c_active_label ); ?></label><input id="<?php echo esc_attr( $c_active_id ); ?>" type="checkbox" name="<?php echo esc_attr( $id ); ?>[custom][<?php echo (int) $i; ?>][active]" value="1" <?php checked( $c_active ); ?>></td>
							<td class="col-default"><label class="screen-reader-text" for="<?php echo esc_attr( $c_default_id ); ?>"><?php echo esc_html( $c_default_label ); ?></label><input id="<?php echo esc_attr( $c_default_id ); ?>" type="radio" name="<?php echo esc_attr( $id ); ?>[default]" value="<?php echo esc_attr( $name ); ?>" <?php checked( '' !== $name && $default === $name ); ?>></td>
							<td class="col-remove"><button type="button" class="button-link hupiko-carrier-remove" title="<?php echo esc_attr__( 'Delete', 'hupiko' ); ?>" style="color:#b32d2e;">✕</button></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr><td colspan="4"><button type="button" class="button hupiko-carrier-add" data-name="<?php echo esc_attr( $id ); ?>"><?php echo esc_html__( '+ Add custom carrier', 'hupiko' ); ?></button></td></tr>
					</tfoot>
				</table>
				</div>

				<?php
					/* translators: %s: carrier name */
					$js_active_label  = sprintf( __( 'Show %s', 'hupiko' ), __( 'Custom carrier', 'hupiko' ) );
					/* translators: %s: carrier name */
					$js_default_label = sprintf( __( 'Set %s as default', 'hupiko' ), __( 'Custom carrier', 'hupiko' ) );
				?>
				<?php
				$inline_vars = array(
					'__HUPIKO_JS_0__' => esc_js( esc_attr__( 'Company name', 'hupiko' ) ),
					'__HUPIKO_JS_1__' => esc_js( $js_active_label ),
					'__HUPIKO_JS_2__' => esc_js( $js_default_label ),
					'__HUPIKO_JS_3__' => esc_js( esc_attr__( 'Delete', 'hupiko' ) ),
				);
				$inline_js = <<<'HUPIKOJS'
					( function () {
						var table = document.querySelector( '.hupiko-carriers-table' );
						var addBtn = table ? table.querySelector( '.hupiko-carrier-add' ) : null;
						if ( ! table || ! addBtn ) { return; }
						var body = table.querySelector( 'tbody' );
						var name = addBtn.getAttribute( 'data-name' );
						var next = 100;
						addBtn.addEventListener( 'click', function () {
							var i = next++;
							var activeId = 'hupiko-carrier-custom-active-' + i;
							var defaultId = 'hupiko-carrier-custom-default-' + i;
							var tr = document.createElement( 'tr' );
							tr.className = 'hupiko-custom-row';
							tr.innerHTML =
								'<td class="col-carrier"><div class="hupiko-custom-inputs">' +
								'<input type="text" class="hupiko-custom-name" name="' + name + '[custom][' + i + '][name]" placeholder="__HUPIKO_JS_0__">' +
								'<input type="text" class="hupiko-custom-url" name="' + name + '[custom][' + i + '][url]" placeholder="https://firma.com/takip?no={code}">' +
								'</div></td>' +
								'<td class="col-active"><label class="screen-reader-text" for="' + activeId + '">__HUPIKO_JS_1__</label><input id="' + activeId + '" type="checkbox" name="' + name + '[custom][' + i + '][active]" value="1" checked></td>' +
								'<td class="col-default"><label class="screen-reader-text" for="' + defaultId + '">__HUPIKO_JS_2__</label><input id="' + defaultId + '" type="radio" name="' + name + '[default]" value=""></td>' +
								'<td class="col-remove"><button type="button" class="button-link hupiko-carrier-remove" title="__HUPIKO_JS_3__" style="color:#b32d2e;">✕</button></td>';
							body.appendChild( tr );
						} );
						body.addEventListener( 'click', function ( e ) {
							if ( e.target.classList.contains( 'hupiko-carrier-remove' ) ) {
								e.target.closest( 'tr' ).remove();
							}
						} );
						body.addEventListener( 'input', function ( e ) {
							if ( e.target.classList.contains( 'hupiko-custom-name' ) ) {
								var radio = e.target.closest( 'tr' ).querySelector( 'input[type=radio]' );
								if ( radio ) { radio.value = e.target.value; }
							}
						} );
					} )();
HUPIKOJS;
				wp_print_inline_script_tag( strtr( $inline_js, $inline_vars ) );
				?>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_carriers( $value, $option, $raw ) {
		$clean = array( 'disabled' => array(), 'custom' => array(), 'default' => '' );

		$active = ( is_array( $raw ) && isset( $raw['active'] ) && is_array( $raw['active'] ) ) ? $raw['active'] : array();
		foreach ( self::builtin_carriers() as $key => $c ) {
			if ( empty( $active[ $key ] ) ) {
				$clean['disabled'][] = $key;
			}
		}

		if ( is_array( $raw ) && isset( $raw['custom'] ) && is_array( $raw['custom'] ) ) {
			foreach ( $raw['custom'] as $row ) {
				$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
				$url  = isset( $row['url'] ) ? (string) $row['url'] : '';

				$url = str_replace( '{code}', 'HUPIKOCODE', $url );
				$url = esc_url_raw( $url );
				$url = str_replace( 'HUPIKOCODE', '{code}', $url );
				if ( '' !== $name && '' !== $url ) {
					$clean['custom'][] = array(
						'name'   => $name,
						'url'    => $url,
						'active' => ! empty( $row['active'] ),
					);
				}
			}
		}

		$clean['default'] = ( is_array( $raw ) && isset( $raw['default'] ) ) ? sanitize_text_field( $raw['default'] ) : '';
		return $clean;
	}

	public static function settings_fields() {

		$section = Hupiko_Settings::current_section();

		if ( 'general' === $section ) {
			return array(
				array(

					'title' => __( 'Shipping Options', 'hupiko' ),

					'desc'  => Hupiko_Settings::flow_notice()
						. ' ' . sprintf(
							/* translators: %s: link to the WooCommerce shipping settings screen. */
							__( 'The free shipping threshold amount itself is set in %s, not here.', 'hupiko' ),
							'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'WooCommerce > Settings > Shipping', 'hupiko' ) . '</a>'
						),
					'type'  => 'title',
					'id'    => 'hupiko_shipping_general_section',
				),
				array(
					'title'    => __( 'Free shipping priority', 'hupiko' ),
					'desc'     => __( 'Hide other methods', 'hupiko' ),
					'desc_tip' => __( 'Other shipping options are hidden once the cart qualifies for free shipping.', 'hupiko' ),
					'hupiko_more' => __( 'When the cart qualifies for free shipping, other shipping options are hidden and only free shipping is shown to the customer.', 'hupiko' ),
					'id'       => 'hupiko_shipping_free_hides_others',
					'type'     => 'checkbox',
					'default'  => 'no',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_shipping_general_section',
				),
			);
		}

		if ( 'tracking' !== $section ) {
			return array();
		}

		return array(
			array(

				'title' => __( 'Shipping Tracking', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'When enabled, the "Shipped" order status, the shipping tracking column on the order list and the customer shipping email (its content is edited under WooCommerce &gt; Settings &gt; Emails &gt; "Order Shipped") become active. Then choose where the tracking info will come from - the common flow is the same regardless of the source.', 'hupiko' ),
				'id'    => 'hupiko_shipping_section',
			),
			array(
				'title'    => __( 'Shipping system', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'Turns on the Shipped flow.', 'hupiko' ),
				'hupiko_more' => __( 'While off, shipping tracking features are disabled; the "Shipping source" selection only applies while this box is checked.', 'hupiko' ),
				'id'       => 'hupiko_shipping_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Shipping source', 'hupiko' ),
				'desc_tip'          => false,
				'id'                => 'hupiko_shipping_provider',
				'type'              => 'radio',
				'default'           => 'hupiko',
				'options'           => array(
					'manual'     => __( 'Manual entry - you enter the tracking info by hand on the order screen', 'hupiko' ),
					'hupiko'     => __( 'Hupiko Panel - the tracking info is written automatically from the app.hupiko.com panel', 'hupiko' ),
					'basitkargo' => __( 'Basit Kargo - the tracking info is written automatically from your basitkargo.com account', 'hupiko' ),
				),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_shipping_enabled' ),
			),
			array(
				/* translators: %s: carrier brand name (Basit Kargo) */
				'title'             => sprintf( __( '%s API token', 'hupiko' ), 'Basit Kargo' ),
				'desc'              => __( 'The token from the API section of your basitkargo.com account.', 'hupiko' ),
				'hupiko_more'       => __( 'The token you get from the API section of your basitkargo.com account; incoming tracking updates are verified with this token.', 'hupiko' ),
				'desc_tip'          => false,
				'id'                => 'hupiko_shipping_bk_token',
				'type'              => 'text',
				'default'           => '',
				'css'               => 'min-width:340px;',
				'custom_attributes' => array( 'data-hupiko-show-when-provider' => 'basitkargo' ),
			),
			array(
				'title'             => __( 'Manual carriers', 'hupiko' ),
				'id'                => 'hupiko_shipping_carriers',
				'type'              => 'hupiko_carriers',
				'default'           => array(),
				'custom_attributes' => array( 'data-hupiko-show-when-provider' => 'manual' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_shipping_section',
			),
		);
	}

	public static function settings_extra() {
		if ( 'tracking' !== Hupiko_Settings::current_section() ) {
			return;
		}
		if ( '' === self::provider() ) {
			return;
		}
		?>
			<h2><?php esc_html_e( 'Tools', 'hupiko' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:12px 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
				<input type="hidden" name="action" value="hupiko_shipped_email_test">
				<?php wp_nonce_field( 'hupiko-shipped-email-test' ); ?>
				<label for="hupiko_shipped_email_test_order"><strong><?php esc_html_e( 'Test shipping email:', 'hupiko' ); ?></strong></label>
				<input type="text" id="hupiko_shipped_email_test_order" name="order" placeholder="<?php esc_attr_e( 'Order no (optional)', 'hupiko' ); ?>" style="width:200px;">
				<button type="submit" class="button"><?php esc_html_e( 'Send to my address', 'hupiko' ); ?></button>
				<span class="description"><?php esc_html_e( 'Sends the "Order Shipped" email for the chosen order to your own email address; the customer receives nothing and the notification state of the order is not changed. If the order no is left empty, the last order marked as shipped is used.', 'hupiko' ); ?></span>
			</form>
			<?php
	}

	public static function handle_shipped_email_test() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko-shipped-email-test' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		$back = add_query_arg( 'section', 'tracking', Hupiko_Settings::tab_url( 'shipping' ) );
		$fail = function () use ( $back ) {
			wp_safe_redirect( add_query_arg( 'hupiko_error', 'shipped_email_test_failed', $back ) );
			exit;
		};

		$order    = null;
		$order_in = isset( $_POST['order'] ) ? absint( wp_unslash( $_POST['order'] ) ) : 0;
		if ( $order_in > 0 ) {
			$order = wc_get_order( $order_in );
		} else {
			$found = wc_get_orders( array( 'limit' => 1, 'status' => self::STATUS, 'orderby' => 'date', 'order' => 'DESC' ) );
			$order = $found ? $found[0] : null;
		}
		if ( ! $order ) {
			$fail();
		}

		$emails = WC()->mailer()->get_emails();
		if ( ! isset( $emails['WC_Email_Hupiko_Shipped'] ) ) {
			$fail();
		}

		$admin_email = wp_get_current_user()->user_email;
		$redirect    = function () use ( $admin_email ) {
			return $admin_email;
		};
		add_filter( 'woocommerce_email_recipient_hupiko_shipped', $redirect );
		$sent = $emails['WC_Email_Hupiko_Shipped']->trigger( $order->get_id() );
		remove_filter( 'woocommerce_email_recipient_hupiko_shipped', $redirect );

		if ( ! $sent ) {
			$fail();
		}
		wp_safe_redirect( add_query_arg( 'hupiko_notice', 'shipped_email_test_sent', $back ) );
		exit;
	}
}
