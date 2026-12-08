<?php
/**
 * Cost of Shipping for WooCommerce Admin Orders
 * 
 * This file adds the cost of shipping functionality to the Admin Orders page.
 * 
 * Currently, it allows for importing the cost of shipping from the WooCommerce Shipstation plugin.
 * It utilizes the safedom standards introduced by the plugin itself in the class-wc-cos-safe-domdocument.php file
 * 
 * Additionally, this file enqueues some jQuery, and uses a woocommerce action to provide an editable
 * field in the order page to allow an end user to apply a cost of shipping manually.
 * 
 * Future expansions of this plugin may include:
 * - Stamps integration
 * - ShippingEasy integration
 * - <<< WooCommerce Services "Shipping" plugin >>> done as of 1.2.0
 * - Freightview for WooCommerce
 * - Orodoro
 * 
 * This plugin can be expanded into net profit reporting by getting the WooCommerce Net Profit plugin
 * developed by TheRiteSites and found at https://www.theritesites.com/plugins/woocommerce-net-profit
 * 
 * 
 * @since 1.0.0
 * @package WC_COS
 * @subpackage WC_COS/includes/admin
 * 
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class WC_COS_Admin_Orders {

	private $log = null;
	
	/**
	 * Parent plugin class.
	 *
	 * @var    WooCommerce_Net_Profit
	 * @since  1.0.0
	 */
	protected $plugin = null;

	/**
	 * Bootstrap class
	 *
	 * @since 1.0.0
	 */
	public function __construct( $plugin ) {
		
		$this->plugin = $plugin;

		$this->init_hooks();


		if ( ! function_exists( 'is_woocommerce_services_active' ) ) {
			require_once( $this->plugin->__get('path') . 'woo-includes/woo-functions.php' );
		}
	}

	/**
	 * Initialize hooks
	 *
	 * @since 1.0.0
	 */
	protected function init_hooks() {

		// Adds style sheets for the order edit page
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );

		// Adds javascript files for the order edit page
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		// Display the order total cost of shipping on the order admin page
		add_action( 'woocommerce_admin_order_totals_after_total', array( $this, 'show_order_shipping_cost' ) );

		// When shipstation comes back with the shipment information, catch the incoming data
		add_action( 'woocommerce_shipstation_shipnotify', array($this, 'maybe_save_order_shipping_cost_shipstation'), 10, 2 );
	
		// Adds order note when cost of shipping is changed
		add_action( 'wc_cos_after_cost_of_shipping_stored', array( $this, 'add_order_shipping_cost_to_order_note' ), 10, 3 );

		// Sets the cost of shipping when it is manually entered via an AJAX request
		add_action( 'wp_ajax_set_shipping_cost', array( $this, 'set_shipping_cost_callback') );
	
		// If WooCommerce Services is active when the order is marked complete, attempts to save Cost of Shipping
		add_action( 'woocommerce_order_status_completed', array( $this, 'maybe_save_order_shipping_cost_woocommerce_services' ) );
		
		// Adds meta box to individual orders screen to display manual import button for Cost of Shipping when using WooCommerce Services
		add_action( 'add_meta_boxes', array( $this, 'add_wcs_cos_meta_box' ), 10, 2 );
	
		// Callback for when the import Cost of Shipping button is pressed, when using WooCommerce Services for shipping labels.
		add_action( 'wp_ajax_set_label_cost_wcs', array( $this, 'set_label_cost_wcs_callback' ) );
	}

	/**
	 * Nonce action shared by this plugin's AJAX handlers.
	 *
	 * Deliberately not 'wp_rest': that nonce is minted for every REST call and
	 * is present on any page that enqueues wp-api, so a purpose-built action
	 * keeps the surface that can drive these handlers as small as possible.
	 *
	 * @since 1.5.5
	 */
	const AJAX_NONCE_ACTION = 'wc-cos-ajax';

	/**
	 * Whether the current admin screen is the single-order edit screen.
	 *
	 * Uses the screen id WooCommerce reports for the current storage mode, so it
	 * is correct for both the shop_order post type and HPOS (wc-orders) without
	 * reading $pagenow or $_GET.
	 *
	 * @since 1.5.5
	 *
	 * @return bool
	 */
	protected function is_order_edit_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}
		return function_exists( 'wc_get_page_screen_id' )
			? wc_get_page_screen_id( 'shop-order' ) === $screen->id
			: 'shop_order' === $screen->id;
	}

	/**
	 * Function to register and enqueue javascript files for the order admin page
	 *
	 * @since 1.1.0
	 */
	public function enqueue_scripts() {
		if ( ! $this->is_order_edit_screen() ) {
			return;
		}

		// No minified variant of this file has ever existed - the build that
		// would produce one emits to assets/js/woocommerce-cost-of-shipping.wp.js,
		// which nothing enqueues (see webpack.config.js's header). Enqueue the
		// real, shipped, hand-written source directly instead of probing for a
		// file that can never be there (COS-2).
		$js_file = plugins_url( '/assets/js/woocommerce-cost-of-shipping.js', plugin_dir_path(__DIR__) );

		if ( ! empty( $js_file ) ) {
			wp_register_script( $this->plugin->basename , $js_file, array( 'jquery' ), $this->plugin->version, false );

			wp_localize_script( $this->plugin->basename, 'WCCOSApi', array(
				'nonce'    => wp_create_nonce( self::AJAX_NONCE_ACTION ),
				'currency' => get_woocommerce_currency_symbol(),
				'debug'    => $this->plugin->__get( 'debug' ),
				'i18n'     => array(
					'reimport'    => __( 'Re-Import', 'woo-cost-of-shipping' ),
					'retry'       => __( 'Retry import', 'woo-cost-of-shipping' ),
					'loading'     => __( 'Loading...', 'woo-cost-of-shipping' ),
					'save_failed' => __( 'The cost of shipping could not be saved.', 'woo-cost-of-shipping' ),
					'protip'      => __( 'If you purchase your label(s) and then set the order status to complete, the cost of shipping will automatically be imported!', 'woo-cost-of-shipping' ),
				),
			));
			wp_enqueue_script( $this->plugin->basename );
		}
	}

	/**
	 * Function to register and enqueue CSS files for the order admin page
	 *
	 * @since 1.0.0
	 */
	public function enqueue_styles() {
		if ( ! $this->is_order_edit_screen() ) {
			return;
		}

		// Same reasoning as enqueue_scripts() above: no minified CSS variant
		// has ever shipped, so stop probing for one (COS-2).
		$cs_file = plugins_url( '/assets/css/woocommerce-cost-of-shipping.css', plugin_dir_path(__DIR__) );
		wp_enqueue_style( $this->plugin->basename, $cs_file, array(), $this->plugin->version );
	}

	/**
	 * Shared guard for the AJAX handlers: nonce, login, capability, and a
	 * real shop_order behind the submitted id. On any failure it sends the
	 * JSON error itself, with a non-200 status so the front end's fail handler
	 * runs, and exits; otherwise it returns the order.
	 *
	 * @since 1.5.5
	 *
	 * @return WC_Order
	 */
	protected function ajax_guard() {
		if ( ! check_ajax_referer( self::AJAX_NONCE_ACTION, 'security', false ) || ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'woo-cost-of-shipping' ) ), 403 );
		}

		$order_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		// wc_get_order() also returns refunds; only a real order carries a cost of shipping.
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'woo-cost-of-shipping' ) ), 400 );
		}

		return $order;
	}

	/**
	 * Helper function to add a node to a WooCommerce order when the cost of shipping is changed
	 * 
	 * @since 1.1.0
	 *
	 * @param int	$order_id	the id of the order to store to
	 * @param float $cos		cost of shipping
	 * @param string $method	method that cost of shipping was calulcated from
	 */
	public function add_order_shipping_cost_to_order_note( $order_id, $cos, $method ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$fcos = wc_price( $cos );
		// $method has been through a public filter, so escape it before it lands in a note.
		$by = $method == 'manual' ? __('manually', 'woo-cost-of-shipping') : sprintf(__('automatically by %s', 'woo-cost-of-shipping'), esc_html( $method ));
		// If automatically changed by an integration component, there is a change in verbage.
		// Careful on translation here!
		$note = sprintf( __('Cost of Shipping was changed to %s %s', 'woo-cost-of-shipping'), $fcos, $by );

		$order->add_order_note( $note );
		$order->save();
	}

	/**
	 * Callback function for AJAX request to handle the manual shipping cost entry.
	 * This function will return success on successful $order->update_meta_data for the new shipping cost and method.
	 * 
	 * @since 1.0.0
	 * 
	 * @return json error|success
	 */
	function set_shipping_cost_callback() {

		$order   = $this->ajax_guard();
		$post_id = $order->get_id();

		$raw = isset( $_POST['shipping_cost'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_cost'] ) ) : '';
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Cost of shipping must be a number.', 'woo-cost-of-shipping' ) ), 400 );
		}
		$cos = floatval( $raw );
		// The input's min="0" is client-side only; enforce it here too.
		if ( ! is_finite( $cos ) || $cos < 0 ) {
			wp_send_json_error( array( 'message' => __( 'Cost of shipping must be zero or more.', 'woo-cost-of-shipping' ) ), 400 );
		}

		do_action( 'wc_cos_before_ajax_set_shipping_cost', $post_id, $cos, 'manual' );

		// Returns true on success, false on anything else
		if ( $this->store_cost_of_shipping( $post_id, $cos, 'manual' ) ){

			do_action( 'wc_cos_after_ajax_set_shipping_cost', $post_id, $cos, 'manual' );
			wp_send_json_success();
		}
		// Not an error the user can act on: the value already matched what was stored.
		wp_send_json_success( array( 'unchanged' => true ) );

	}


	/**
	 * Helper function to store cost of shipping and method to postmeta table with added filter
	 *
	 * @since 1.0.0
	 * @since 1.5.6 Added $carrier (COS-7) - which carrier actually shipped
	 *   the order, independent of $method (which integration reported the
	 *   cost). Optional and defaults to '' so existing call sites (and
	 *   third-party callers) keep working unchanged.
	 *
	 * @param int	$order_id the id of the order to store to
	 * @param float	$cos	cost of shipping
	 * @param string $method	method that cost of shipping was calculated from
	 * @param string $carrier	carrier that shipped the order, if known (e.g. 'usps', 'ups', 'FedEx' - whatever the source reports, not a fixed enum)
	 *
	 * @return bool
	 */
	public function store_cost_of_shipping( $order_id, $cos, $method, $carrier = '' ) {

		$flag = true;
		if ( is_null( $this->log ) ) {
			$this->log = new WC_Logger();
		}
		if ( true === $this->plugin->__get( 'debug' ) ) {
			$this->log->add( 'the-rite-sites-profit-plugins', __( 'Function: store_cost_of_shipping', 'woo-cost-of-shipping' ) );
			$this->log->add( 'the-rite-sites-profit-plugins', sprintf( __( '   Order cost of shipping being stored to order id %d', 'woo-cost-of-shipping' ), $order_id ) );
			$this->log->add( 'the-rite-sites-profit-plugins', sprintf( __( '       Cost of shipping: %.2f via method: %s', 'woo-cost-of-shipping' ), $cos, $method ) );
		}
		$cos = apply_filters( 'wc_cos_store_cost_of_shipping', $cos, $order_id );
		$method = apply_filters( 'wc_cos_store_cost_of_shipping_method', $method, $order_id );
		$carrier = apply_filters( 'wc_cos_store_cost_of_shipping_carrier', $carrier, $order_id );

		do_action( 'wc_cos_before_cost_of_shipping_stored', $order_id, $cos, $method, $carrier );

		// Query wc_order
		$order = wc_get_order( $order_id );
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			if ( true === $this->plugin->__get( 'debug' ) ) {
				$this->log->add( 'the-rite-sites-profit-plugins', sprintf( __( '       No order found for id %d, nothing stored.', 'woo-cost-of-shipping' ), $order_id ) );
			}
			return false;
		}

		// Store for possible history update before the new store overwrites.
		$old_cos = $order->get_meta( '_wc_cost_of_shipping', true );
		$old_method = $order->get_meta( '_wc_cos_method', true );
		$old_carrier = $order->get_meta( '_wc_cos_carrier', true );

		/**
		 * We only need to go through the rest of the function if the values need
		 *   to be updated. If nothing is updated in the database for the actual
		 *   cost of shipping, then we do not need to update which method its being
		 *   saved by at this point. Might see some functionality wanted later on,
		 *   but this will be the simplest way forward to not corrupt data.
		 *
		 *  Updated in 1.5.0 for HPOS
		 */
		if ( ( float ) $old_cos == ( float ) $cos ) {
			if ( true === $this->plugin->__get( 'debug' ) ) {
				$this->log->add( 'the-rite-sites-profit-plugins', __( '       No need to update Cost of Shipping, values are equivalent.', 'woo-cost-of-shipping' ) );
			}
			return false;
		}
		$order->update_meta_data( '_wc_cost_of_shipping', ( float ) $cos );

		// 1.5.0 - 1.5.4 passed ( $order_id, '_wc_cos_method', $method ) here, a leftover
		// from the update_post_meta() signature, so the method was never stored and a
		// stray meta row keyed by the order id was written instead. Fixed in 1.5.5.
		$order->update_meta_data( '_wc_cos_method', $method );
		$order->update_meta_data( '_wc_cos_carrier', $carrier );

		if ( true === $this->plugin->__get( 'debug' ) ) {
			$this->log->add( 'the-rite-sites-profit-plugins', __( '     Cost of shipping value and method updated.', 'woo-cost-of-shipping' ) );
		}

		if ( ! empty( $old_cos ) && ! empty( $old_method ) ) {
			$dirty_cos_history = $order->get_meta( '_wc_cos_history' );
			$cos_history = maybe_unserialize( $dirty_cos_history );
			if ( empty( $cos_history ) ) {
				$cos_history = array();
			}

			// $old_carrier can legitimately be '' - orders saved before this
			// never had one, and this still records that honestly rather than
			// omitting the key.
			$cos_history[] = array( 'method' => $old_method, 'cos' => $old_cos, 'carrier' => $old_carrier );
			$order->update_meta_data( '_wc_cos_history', $cos_history );

			if ( true === $this->plugin->__get( 'debug' ) ) {
				$this->log->add( 'the-rite-sites-profit-plugins', __( '     Cost of shipping history updated with value and method.', 'woo-cost-of-shipping' ) );
			}
		}

		$order->save();
		do_action( 'wc_cos_after_cost_of_shipping_stored', $order_id, $cos, $method, $carrier );
		return true;
	}
	
	/**
	 * Attempts to save the Cost of Shipping when a user is using
	 *   WooCommerce ShipStation as a means to purchase shipping labels.
	 * 
	 * @since 1.0.0
	 * 
	 * @param WC_Order $order	The current order received from ShipStation
	 */
	public function maybe_save_order_shipping_cost_shipstation( $order, $args ) {

		if ( is_null( $this->log ) ) {
			$this->log = new WC_Logger();
		}

		if ( ! is_a( $order, 'WC_Order' ) || ! is_array( $args ) || empty( $args['xml'] ) || ! is_string( $args['xml'] ) ) {
			$this->log->add( 'the-rite-sites-profit-plugins', __( 'shipstation integration fired without an order or xml payload', 'woo-cost-of-shipping' ) );
			return;
		}

		$xml = $this->get_parsed_xml( $args['xml'] );

		if ( ! isset( $xml ) ) {
			$this->log->add( 'shipstation', __( 'shipstation integration xml not set', 'woo-cost-of-shipping' ) );
			$this->log->add( 'the-rite-sites-profit-plugins', __( 'shipstation integration xml not set', 'woo-cost-of-shipping' ) );
		}
		elseif ( empty( $xml ) ) {
			$this->log->add( 'shipstation', __( 'shipstation integration xml is empty', 'woo-cost-of-shipping' ) );
			$this->log->add( 'the-rite-sites-profit-plugins', __( 'shipstation integration xml is empty', 'woo-cost-of-shipping' ) );
		}
		elseif ( ! isset( $xml->ShippingCost ) ) {
			$this->log->add( 'shipstation', __( 'shipstation integration xml does not have shipping amount set', 'woo-cost-of-shipping' ) );
			$this->log->add( 'the-rite-sites-profit-plugins', __( 'shipstation integration xml does not have shipping amount set', 'woo-cost-of-shipping' ) );
		}
		else {
			// wc_clean() passes non-scalars through untouched, so cast the
			// SimpleXMLElement to a string first and then to the float we store.
			$shipping_cost = floatval( wc_clean( (string) $xml->ShippingCost ) );
			if ( ! is_finite( $shipping_cost ) || $shipping_cost < 0 ) {
				$this->log->add( 'the-rite-sites-profit-plugins', __( 'shipstation integration xml shipping amount is not a valid cost', 'woo-cost-of-shipping' ) );
				return;
			}
			// ShipStation already hands this callback the carrier alongside the
			// xml (COS-7) - woocommerce-shipstation-integration's own
			// class-wc-shipstation-api-shipnotify.php reads it from $_GET and
			// passes it as $args['carrier'], sanitized, whatever ShipStation
			// itself reports (e.g. 'UPS', 'FedEx', 'stamps_com' - not a fixed enum).
			$carrier = isset( $args['carrier'] ) ? (string) $args['carrier'] : '';
			$this->store_cost_of_shipping( $order->get_id(), $shipping_cost, 'shipstation', $carrier );
			$this->log->add( 'shipstation', 'After shipstation automatically stored cost of shipping.');
		}
	
	}

	/**
	 * Attempts to save the Cost of Shipping when a user is using
	 *   WooCommerce Services as a means to purchase USPS shipping labels.
	 * 
	 * @since 1.2.0
	 * 
	 * @param int $order_id		The current order which should have USPS labels
	 * 
	 * @return bool
	 */
	public function maybe_save_order_shipping_cost_woocommerce_services( $order_id = 0 ) {
		if ( is_null( $this->log ) ) {
			$this->log = new WC_Logger();
		}

		// Was is_woocommerce_services_active() only, which meant a store
		// running WooCommerce Shipping alone (not WC Services & Tax) never
		// actually imported here - the meta box would show (COS-5 fixed that
		// gate) but the import itself silently found nothing. Both plugins'
		// labels are read identically by get_wcs_label_order_meta_data()
		// below regardless of which is active, so the gate needs to match.
		if ( true === is_woocommerce_services_active() || true === is_woocommerce_shipping_active() ) {
			if ( true === $this->plugin->__get( 'debug' ) )
				$this->log->add( 'the-rite-sites-profit-plugins', __( 'WooCommerce services is active, retrieving labels.', 'woo-cost-of-shipping' ) );
			$labels = $this->get_wcs_label_order_meta_data( $order_id );
			$flag = false;
			$cost_of_shipping = 0.00;
			$carriers = array();
			foreach ( $labels as $label ) {
				if ( isset( $label['rate'] ) ) {
					$cost_of_shipping += floatval( $label['rate'] );
					$flag = true;
				}
				// COS-7: both plugins' label arrays carry the same 'carrier_id'
				// field (e.g. 'usps', 'ups', 'fedex') - confirmed against
				// woocommerce-shipping 2.3.15's own source, same shape as the
				// 'rate' field COS-5 already relies on. Cost is a SUM across
				// every label on the order, so there is no single "the"
				// carrier when a multi-package order used more than one -
				// record the distinct set rather than picking one arbitrarily.
				if ( ! empty( $label['carrier_id'] ) ) {
					$carriers[] = (string) $label['carrier_id'];
				}
			}
			$carrier = implode( ', ', array_unique( $carriers ) );

			$order = wc_get_order( $order_id );
			if ( ! $order || ! is_a( $order, 'WC_Order' ) ) return false;
			$previous_cos_method = $order->get_meta( '_wc_cos_method', true );
			if ( false === $flag && ! ( 'wc_services' === $previous_cos_method ) ) return false;
			if ( true === $this->store_cost_of_shipping( $order_id, $cost_of_shipping, 'wc_services', $carrier ) ) {
				return $cost_of_shipping;
			}
		}
		else {
			if ( true === $this->plugin->__get( 'debug' ) )
				$this->log->add( 'the-rite-sites-profit-plugins', __( '    WooCommerce services is not active, ignoring trying to save WooCommerce services labels as cost of shipping.', 'woo-cost-of-shipping' ) );
		}
		return false;
	}

	/**
	 * Does validation and verification if the WooCommerce Services
	 *   Cost of Shipping import meta box should be displayed
	 * 
	 * @since 1.2.0
	 * 
	 * @return bool
	 */
	public function should_show_wcs_cos_meta_box( $screen_id = '', $post_or_order = null ) {
		if ( true !== is_woocommerce_services_active() && true !== is_woocommerce_shipping_active() ) {
			return false;
		}
		// add_meta_boxes passes the screen id: 'shop_order' for the post type,
		// the wc-orders page id under HPOS. wc_get_page_screen_id() returns
		// whichever is in force, so one comparison covers both storage modes.
		$order_screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		if ( $screen_id !== $order_screen ) {
			return false;
		}
		// The second argument is a WP_Post under the post type and a WC_Order under
		// HPOS. An order being created is auto-draft in both modes; that is the
		// add-new case the old $pagenow check excluded.
		$order = ( $post_or_order instanceof WP_Post ) ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		return $order && is_a( $order, 'WC_Order' ) && 'auto-draft' !== $order->get_status();
	}

	/**
	 * Handles displaying the internals of the meta box to import the
	 *   cost of shipping while the user is using WooCommerce Services
	 *   to purchase shipping labels.
	 * 
	 * @since 1.2.0
	 * 
	 * @param int $post_id	Current order ID passed to meta box via add_meta_box function
	 */
	public function display_wcs_cos_meta_box( $post_id ) {
		$order = ( $post_id instanceof WP_Post ) ? wc_get_order( $post_id->ID ) : $post_id;
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$cos = floatval( $order->get_meta( '_wc_cost_of_shipping' ) );

		if ( empty( $cos ) ) {
			?>
			<div class="wc-cos-wrapper">
				<button class="wc-cos-wcs-import button-primary" data-orderid="<?php echo esc_attr( $order->get_id() ); ?>" id="wcs-shipping-import"><?php esc_html_e( 'Import', 'woo-cost-of-shipping' ); ?></button>
			</div>
			<?php
		}
		else {
			?>
			<div class="wc-cos-wrapper">
				<button class="wc-cos-wcs-import button-secondary" data-orderid="<?php echo esc_attr( $order->get_id() ); ?>" id="wcs-shipping-re-import"><?php esc_html_e( 'Re-Import', 'woo-cost-of-shipping' ); ?></button>
			</div>
			<?php
		}
	}

	/**
	 * The callback for the AJAX call when either the import or re-import
	 *   buttons are pressed. This reads in the order ID and calls the
	 *   function in charge of attempting the reading and saving of the
	 *   Cost of Shipping as stored by WooCommerce Services
	 * 
	 * @since 1.2.0
	 * 
	 * @return json success|error
	 */
	public function set_label_cost_wcs_callback() {
		$order   = $this->ajax_guard();
		$post_id = $order->get_id();

		do_action( 'wc_cos_before_ajax_set_label_cost_wcs', $post_id );

		// Returns the stored cost (which may legitimately be 0.00) on success, false on anything else.
		$cost = $this->maybe_save_order_shipping_cost_woocommerce_services( $post_id );
		if ( false !== $cost ) {
			do_action( 'wc_cos_after_ajax_set_label_cost_wcs', $post_id );
			wp_send_json_success( array( 'cost' => $cost, 'currency' => get_woocommerce_currency_symbol() ) );
		}
		do_action( 'wc_cos_after_ajax_no_labels_wcs', $post_id );
		wp_send_json_success( array( 'message' => __( 'No labels exist.', 'woo-cost-of-shipping' ) ) );
	}

	/**
	 * Registers the meta box if and only if the user is using WooCommerce
	 *   Services.
	 * 
	 * @since 1.2.0
	 * 
	 * @param string $post_type		The current pages post type, passed by the add_meta_boxes action
	 * @param int	 $post			The current post ID.
	 */
	public function add_wcs_cos_meta_box( $post_type, $post = null ) {
		if ( $this->should_show_wcs_cos_meta_box( $post_type, $post ) ) {

			// should_show_wcs_cos_meta_box() has already matched $post_type against
			// the order screen id for the storage mode in force, so it is the screen.
			$screen = $post_type;

			add_meta_box(
				'wc-cos-services-cost-of-shipping',
				__( 'Import Cost of Shipping', 'woo-cost-of-shipping' ),
				array( $this, 'display_wcs_cos_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Attempts to recover a faulty json string field that might contain unescaped quotes,
	 * e.g. "package_name":"12" x 9" box". Escapes any quote inside the value that is not
	 * already escaped and is not the closing quote.
	 *
	 * Called since 1.2.0 but never defined until 1.5.5, so the legacy-string labels path
	 * used to fatal on any store whose wc_connect_labels meta was not valid JSON.
	 *
	 * @since 1.5.5
	 *
	 * @param string $field_name
	 * @param string $json
	 *
	 * @return string
	 */
	public function try_recover_invalid_json_string( $field_name, $json ) {
		$regex = '/"' . preg_quote( $field_name, '/' ) . '":"(.+?)"(?=\s*[,}])/';
		preg_match_all( $regex, $json, $match_groups );
		if ( 2 === count( $match_groups ) ) {
			foreach ( $match_groups[ 0 ] as $idx => $match ) {
				$value = $match_groups[ 1 ][ $idx ];
				$escaped_value = preg_replace( '/(?<!\\\)"/', '\\"', $value );
				$json = str_replace( '"' . $field_name . '":"' . $value . '"', '"' . $field_name . '":"' . $escaped_value . '"', $json );
			}
		}
		return $json;
	}

	/**
	 * Attempts to recover faulty json string array fields that might contain strings with unescaped quotes
	 *
	 * @since 1.2.0
	 *
	 * @param string $field_name
	 * @param string $json
	 *
	 * @return string
	 */
	public function try_recover_invalid_json_array( $field_name, $json ) {
		$regex = '/"' . $field_name . '":\["(.+?)"\]/';
		preg_match_all( $regex, $json, $match_groups );
		if ( 2 === count( $match_groups ) ) {
			foreach ( $match_groups[ 0 ] as $idx => $match ) {
				$array = $match_groups[ 1 ][ $idx ];
				$escaped_array = preg_replace( '/(?<![,\\\])"(?!,)/', '\\"', $array );
				$json = str_replace( '["' . $array . '"]', '["' . $escaped_array. '"]', $json );
			}
		}
		return $json;
	}

	/**
	 * Attempts to deserialize USPS labels from json stored in database.
	 * 
	 * @since 1.2.0
	 * 
	 * @param serialized array	$label_data		Raw data from database
	 * 
	 * @return array
	 */
	public function try_deserialize_labels_json( $label_data ) {
		//attempt to decode the JSON (legacy way of storing the labels data)
		$decoded_labels = json_decode( $label_data, true );
		if ( $decoded_labels ) {
			return $decoded_labels;
		}
		$label_data = $this->try_recover_invalid_json_string( 'package_name', $label_data );
		$decoded_labels = json_decode( $label_data, true );
		if ( $decoded_labels ) {
			return $decoded_labels;
		}
		$label_data = $this->try_recover_invalid_json_array( 'product_names', $label_data );
		$decoded_labels = json_decode( $label_data, true );
		if ( $decoded_labels ) {
			return $decoded_labels;
		}
		return array();
	}

	/**
	 * Returns labels for the specific order ID.
	 *
	 * Checks 'wcshipping_labels' first, then falls back to the legacy
	 * 'wc_connect_labels' key. Both are read regardless of which of the two
	 * plugins (WooCommerce Services & Tax, or the newer standalone WooCommerce
	 * Shipping) is currently active: WooCommerce Shipping migrates a store's
	 * labels from the legacy key to its own key in the background, in
	 * batches, so an order can carry either key depending on when it shipped
	 * and how far that migration has gotten - not just on which plugin is
	 * active today. Confirmed against woocommerce-shipping 2.3.15's own
	 * LegacyLabelMigrator and WC_Connect_Service_Settings_Store, which store
	 * and read the same array shape (including the 'rate' field this method's
	 * caller reads) under the new key.
	 *
	 * @since 1.2.0
	 * @since 1.5.6 Also checks 'wcshipping_labels' (COS-5).
	 *
	 * @param $order_id
	 *
	 * @return array
	 */
	public function get_wcs_label_order_meta_data( $order_id ) {
		$order = wc_get_order( ( int ) $order_id );
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return array();
		}
		$label_data = $order->get_meta( 'wcshipping_labels', true );
		if ( ! $label_data ) {
			$label_data = $order->get_meta( 'wc_connect_labels', true );
		}
		//return an empty array if the data doesn't exist
		if ( ! $label_data ) {
			return array();
		}
		//labels stored as an array, return
		if ( is_array( $label_data ) ) {
			return $label_data;
		}
		return $this->try_deserialize_labels_json( $label_data );
	}
	
	/**
	 * Get Parsed XML response for shipstation API response
	 *
	 * @since 1.0.0
	 * 
	 * @param  string $xml XML.
	 * 
	 * @return string|bool
	 */
	private function get_parsed_xml( $xml ) {
		if ( ! class_exists( 'WC_COS_Safe_DOMDocument' ) ) {
			include_once( 'class-wc-cos-safe-domdocument.php' );
		}

		if ( is_null( $this->log ) ) {
			$this->log = new WC_Logger();
		}

		libxml_use_internal_errors( true );

		$dom     = new WC_COS_Safe_DOMDocument;
		$success = $dom->loadXML( $xml );

		if ( ! $success ) {
			$this->log->add( 'the-rite-sites-profit-plugins', __( 'wpcom_safe_simplexml_load_string(): Error loading XML string in shipstation xml retrieve', 'woo-cost-of-shipping' ) );
			return false;
		}

		if ( isset( $dom->doctype ) ) {
			$this->log->add( 'the-rite-sites-profit-plugins', __( 'wpcom_safe_simplexml_import_dom(): Unsafe DOCTYPE Detected in shipstation xml retrieve', 'woo-cost-of-shipping' ) );
			return false;
		}

		return simplexml_import_dom( $dom, 'SimpleXMLElement' );
	}

	/**
	 * Render a read-only input box with the order shipping cost with an edit link below it
	 * 
	 * The edit link will spawn a javascript modal that will have an editable field and save button.
	 *
	 * @since 1.0.0
	 * 
	 * @param int $post_id post (order) ID
	 */
	public function show_order_shipping_cost( $post_id ) {

		$order = wc_get_order( $post_id );
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}
		$cost_of_shipping = floatval( $order->get_meta( '_wc_cost_of_shipping', true ) );
		$formatted_total = wc_price( $cost_of_shipping );
		?>
		<tr>

			<td class="total shipping-total"><?php esc_html_e( 'Shipping Cost', 'woo-cost-of-shipping' ); ?>:</td>

			<td width="1%"></td>

			<td class="total shipping-total">
				<span id="shipping-cost">
					<?php echo wp_kses_post( $formatted_total ); ?>

					<div class="edit-shipping-tooltip" style="display:none;">
						<input id="shipping-cost-input" type="number" step="0.01" min="0" value="<?php echo esc_attr( $cost_of_shipping ); ?>" />
						<div class="edit-shipping-buttons">
							<button id="edit-shipping-cancel" class="button" type="button"><?php esc_html_e( 'Cancel', 'woo-cost-of-shipping' ); ?></button>
							<button id="edit-shipping-save" class="button button-primary" type="button"><?php esc_html_e( 'Save', 'woo-cost-of-shipping' ); ?></button>
						</div>
					</div>
				</span>
			</td>

			<td width="1%"><a data-orderid="<?php echo esc_attr( $order->get_id() ); ?>" id="edit-shipping-cost"><?php esc_html_e( 'edit', 'woo-cost-of-shipping' ); ?></a></td>

		</tr>
		<?php
	}

	
	
	/**
	 * Return the formatted order shipping cost, which includes the refunded order
	 * total cost if refunds have been processed
	 *
	 * @since 1.0.0
	 * 
	 * @param int $order_id
	 * 
	 * @return string formatted total
	 */
	protected function get_formatted_order_shipping_cost( $order_id ) {

		$order = wc_get_order( $order_id );
		$order_shipping_cost = $order->get_meta( '_wc_cost_of_shipping', true );
		$formatted_total = wc_price( $order_shipping_cost );

		return $formatted_total;
	}
}
