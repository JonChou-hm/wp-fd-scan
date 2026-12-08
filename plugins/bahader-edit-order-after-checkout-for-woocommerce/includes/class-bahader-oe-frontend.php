<?php
/**
 * Customer-facing panel: change shipping address or cancel.
 *
 * @package Bahader_Edit_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the panel and handles its forms.
 */
class Bahader_OE_Frontend {

	/**
	 * Address fields that can change shipping cost or tax. Changing these sends the request for review.
	 */
	const PRICING_FIELDS = array( 'country', 'state', 'postcode' );

	/**
	 * Avoid printing the panel twice on one page.
	 *
	 * @var bool
	 */
	protected static $rendered = false;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_for_id' ), 5 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'render_for_id' ), 5 );
		add_shortcode( 'bahader_edit_order', array( __CLASS__, 'shortcode' ) );

		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'account_action' ), 10, 2 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_link' ), 10, 4 );

		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
	}

	/**
	 * Load styles and the country/state script on order pages.
	 */
	public static function assets() {
		if ( ! function_exists( 'is_order_received_page' ) ) {
			return;
		}
		if ( ! is_order_received_page() && ! is_view_order_page() ) {
			return;
		}
		wp_enqueue_style( 'bahader-oe', BAHADER_OE_URL . 'assets/bahader-oe.css', array(), BAHADER_OE_VERSION );
		if ( wp_script_is( 'wc-country-select', 'registered' ) ) {
			wp_enqueue_script( 'wc-country-select' );
			if ( wp_style_is( 'select2', 'registered' ) ) {
				wp_enqueue_style( 'select2' );
			}
		}
	}

	/**
	 * Order key from the request, used for guest orders.
	 *
	 * @return string
	 */
	protected static function request_key() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Read-only lookup; forms verify their own nonce.
		$key = isset( $_REQUEST['key'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['key'] ) ) : '';
		return is_string( $key ) ? wc_clean( $key ) : '';
	}

	/**
	 * Render the panel for an order ID (hook callback).
	 *
	 * @param int $order_id Order ID.
	 */
	public static function render_for_id( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			echo self::panel( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside panel().
		}
	}

	/**
	 * Shortcode fallback for themes or block templates where the hooks don't fire.
	 *
	 * @return string
	 */
	public static function shortcode() {
		global $wp;
		$order_id = 0;
		if ( isset( $wp->query_vars['order-received'] ) ) {
			$order_id = absint( $wp->query_vars['order-received'] );
		} elseif ( isset( $wp->query_vars['view-order'] ) ) {
			$order_id = absint( $wp->query_vars['view-order'] );
		}
		$order = $order_id ? wc_get_order( $order_id ) : false;
		return $order ? self::panel( $order ) : '';
	}

	/**
	 * Build the panel HTML.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function panel( $order ) {
		if ( self::$rendered ) {
			return '';
		}

		$key = self::request_key();
		if ( ! Bahader_OE_Window::user_can_edit( $order, $key ) ) {
			return '';
		}

		$pending_request = $order->get_meta( Bahader_OE_Window::META_REQUEST );

		// Some themes (block themes on the order confirmation page) never print WooCommerce
		// notices, so show any waiting messages here. Elsewhere they were printed already.
		$notices = '';
		if ( function_exists( 'wc_print_notices' ) && wc_notice_count() > 0 ) {
			$notices = '<div class="woocommerce bahader-oe-notices">' . wc_print_notices( true ) . '</div>';
		}

		if ( '' !== $notices ) {
			self::$rendered = true;
		}

		if ( ! Bahader_OE_Window::is_open( $order ) ) {
			return $notices;
		}

		$allow_address = Bahader_OE_Window::on( 'allow_address' ) && $order->needs_shipping_address();
		$allow_cancel  = Bahader_OE_Window::on( 'allow_cancel' );
		$has_extra     = (bool) apply_filters( 'bahader_oe_panel_has_extra', false, $order );
		if ( ! $allow_address && ! $allow_cancel && ! $has_extra ) {
			return $notices;
		}

		self::$rendered = true;
		wp_enqueue_style( 'bahader-oe', BAHADER_OE_URL . 'assets/bahader-oe.css', array(), BAHADER_OE_VERSION );

		ob_start();
		?>
		<?php echo $notices; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by wc_print_notices(). ?>
		<section id="bahader-oe-panel" class="bahader-oe-panel woocommerce">
			<h2 class="bahader-oe-title"><?php esc_html_e( 'Need to change something?', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?></h2>
			<p class="bahader-oe-deadline">
				<?php
				printf(
					/* translators: %s: date and time the window closes */
					esc_html__( 'You can update your shipping details or cancel this order until %s.', 'bahader-edit-order-after-checkout-for-woocommerce' ),
					'<strong>' . esc_html( Bahader_OE_Window::ends_label( $order ) ) . '</strong>'
				);
				?>
			</p>

			<?php if ( $pending_request ) : ?>
				<p class="bahader-oe-note"><?php esc_html_e( 'We have your address change request and will review it shortly.', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?></p>
			<?php endif; ?>

			<?php if ( $allow_address && ! $pending_request ) : ?>
				<details class="bahader-oe-box">
					<summary><?php esc_html_e( 'Change shipping address', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?></summary>
					<form method="post" class="bahader-oe-form">
						<div class="woocommerce-shipping-fields">
							<?php self::address_fields( $order ); ?>
						</div>
						<?php
						woocommerce_form_field(
							'bahader_oe_phone',
							array(
								'type'     => 'tel',
								'label'    => __( 'Phone', 'bahader-edit-order-after-checkout-for-woocommerce' ),
								'required' => false,
								'class'    => array( 'form-row-wide' ),
							),
							$order->get_billing_phone()
						);
						self::hidden_fields( $order, 'update_address', $key );
						?>
						<p class="bahader-oe-help"><?php esc_html_e( 'If the new address changes the country, region or postcode, we will review it before updating, in case shipping or tax changes.', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?></p>
						<button type="submit" class="button wp-element-button"><?php esc_html_e( 'Save address', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?></button>
					</form>
				</details>
			<?php endif; ?>

			<?php
			/**
			 * Let add-ons print extra sections (for example item changes) before the cancel box.
			 *
			 * @param WC_Order $order Order.
			 * @param string   $key   Order key for guests.
			 */
			do_action( 'bahader_oe_panel_sections', $order, $key );
			?>

			<?php if ( $allow_cancel ) : ?>
				<details class="bahader-oe-box">
					<summary><?php esc_html_e( 'Cancel order', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?></summary>
					<form method="post" class="bahader-oe-form">
						<p>
							<label>
								<input type="checkbox" name="bahader_oe_confirm" value="1" required />
								<?php esc_html_e( 'Yes, I want to cancel this order.', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?>
							</label>
						</p>
						<?php self::hidden_fields( $order, 'cancel', $key ); ?>
						<button type="submit" class="button wp-element-button bahader-oe-cancel"><?php esc_html_e( 'Cancel order', 'bahader-edit-order-after-checkout-for-woocommerce' ); ?></button>
					</form>
				</details>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Print the shipping address fields for the order's country.
	 *
	 * @param WC_Order $order Order.
	 */
	protected static function address_fields( $order ) {
		$country = $order->get_shipping_country() ? $order->get_shipping_country() : WC()->countries->get_base_country();
		$fields  = WC()->countries->get_address_fields( $country, 'shipping_' );

		unset( $fields['shipping_phone'] );
		foreach ( $fields as $name => $args ) {
			$prop  = substr( $name, strlen( 'shipping_' ) );
			$value = is_callable( array( $order, 'get_' . $name ) ) ? $order->{'get_' . $name}() : '';
			if ( 'shipping_state' === $name ) {
				$args['country'] = $country;
			}
			if ( 'country' === $prop ) {
				$args['type'] = 'country';
			}
			// Use WooCommerce's own field names so its country/state script and shipping country list apply.
			woocommerce_form_field( $name, $args, $value );
		}
	}

	/**
	 * Hidden fields shared by both forms.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $action Action name.
	 * @param string   $key    Order key for guests.
	 */
	public static function hidden_fields( $order, $action, $key ) {
		wp_nonce_field( 'bahader_oe_' . $action . '_' . $order->get_id(), 'bahader_oe_nonce' );
		echo '<input type="hidden" name="bahader_oe_action" value="' . esc_attr( $action ) . '" />';
		echo '<input type="hidden" name="bahader_oe_order" value="' . esc_attr( $order->get_id() ) . '" />';
		if ( ! $order->get_customer_id() ) {
			echo '<input type="hidden" name="bahader_oe_key" value="' . esc_attr( $key ) . '" />';
		}
	}

	/**
	 * Handle form posts.
	 */
	public static function handle_post() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) || empty( $_POST['bahader_oe_action'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return;
		}

		$action   = sanitize_key( wp_unslash( $_POST['bahader_oe_action'] ) );
		$order_id = isset( $_POST['bahader_oe_order'] ) ? absint( $_POST['bahader_oe_order'] ) : 0;
		$nonce    = isset( $_POST['bahader_oe_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bahader_oe_nonce'] ) ) : '';

		$actions = (array) apply_filters( 'bahader_oe_post_actions', array( 'update_address', 'cancel' ) );
		if ( ! in_array( $action, $actions, true ) || ! $order_id ) {
			return;
		}
		if ( ! wp_verify_nonce( $nonce, 'bahader_oe_' . $action . '_' . $order_id ) ) {
			wc_add_notice( __( 'This page has expired. Please reload it and try again.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'error' );
			return;
		}

		if ( ! Bahader_OE_Window::lock( $order_id ) ) {
			wc_add_notice( __( 'We are already saving a change to this order. Please wait a moment and reload the page.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'error' );
			return;
		}
		// Release the lock however this request ends (normal redirect exit or error).
		register_shutdown_function( array( 'Bahader_OE_Window', 'unlock' ), $order_id );

		$order = wc_get_order( $order_id );
		$key   = isset( $_POST['bahader_oe_key'] ) ? sanitize_text_field( wp_unslash( $_POST['bahader_oe_key'] ) ) : '';
		if ( ! $order || ! Bahader_OE_Window::user_can_edit( $order, $key ) ) {
			wc_add_notice( __( 'You cannot change this order.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'error' );
			return;
		}
		if ( ! Bahader_OE_Window::is_open( $order ) ) {
			wc_add_notice( __( 'The time to change this order has passed. Please contact us if you need help.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'error' );
			return;
		}

		$custom = '';
		if ( 'update_address' === $action && Bahader_OE_Window::on( 'allow_address' ) ) {
			self::update_address( $order );
		} elseif ( 'cancel' === $action && Bahader_OE_Window::on( 'allow_cancel' ) && ! empty( $_POST['bahader_oe_confirm'] ) ) {
			self::cancel( $order );
		} else {
			/**
			 * Handle an add-on form action. Nonce, ownership and window are already checked.
			 * Return a URL to redirect somewhere other than the order page.
			 *
			 * @param string   $redirect Redirect URL ('' for the default).
			 * @param WC_Order $order    Order.
			 */
			$custom = apply_filters( 'bahader_oe_handle_post_' . $action, '', $order );
		}

		$redirect = $order->get_customer_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
		if ( ! empty( $custom ) ) {
			$redirect = $custom;
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Validate and save, or queue for review, an address change.
	 *
	 * @param WC_Order $order Order.
	 */
	protected static function update_address( $order ) {
		if ( ! $order->needs_shipping_address() || $order->get_meta( Bahader_OE_Window::META_REQUEST ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_post().
		$country = isset( $_POST['shipping_country'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) ) : $order->get_shipping_country();
		$allowed = WC()->countries->get_shipping_countries();
		if ( ! isset( $allowed[ $country ] ) ) {
			wc_add_notice( __( 'We do not ship to that country.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'error' );
			return;
		}

		$fields = WC()->countries->get_address_fields( $country, 'shipping_' );
		unset( $fields['shipping_phone'] );
		$new    = array();
		$errors = array();

		foreach ( $fields as $name => $args ) {
			$prop  = substr( $name, strlen( 'shipping_' ) );
			$value = isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
			if ( is_array( $value ) ) {
				$value = '';
			}
			if ( 'postcode' === $prop && '' !== $value ) {
				$value = wc_format_postcode( $value, $country );
				if ( ! WC_Validation::is_postcode( $value, $country ) ) {
					$errors[] = __( 'Please enter a valid postcode.', 'bahader-edit-order-after-checkout-for-woocommerce' );
				}
			}
			if ( ! empty( $args['required'] ) && '' === $value ) {
				/* translators: %s: field label */
				$errors[] = sprintf( __( '%s is required.', 'bahader-edit-order-after-checkout-for-woocommerce' ), isset( $args['label'] ) ? $args['label'] : $prop );
			}
			$new[ $prop ] = $value;
		}
		$new['country'] = $country;

		$phone = isset( $_POST['bahader_oe_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['bahader_oe_phone'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' !== $phone && ! WC_Validation::is_phone( $phone ) ) {
			$errors[] = __( 'Please enter a valid phone number.', 'bahader-edit-order-after-checkout-for-woocommerce' );
		}

		if ( $errors ) {
			foreach ( $errors as $error ) {
				wc_add_notice( $error, 'error' );
			}
			return;
		}

		$old     = self::current_address( $order, array_keys( $new ) );
		$changed = array();
		foreach ( $new as $prop => $value ) {
			if ( (string) $old[ $prop ] !== (string) $value ) {
				$changed[ $prop ] = $value;
			}
		}
		$phone_changed = $phone !== $order->get_billing_phone();

		if ( ! $changed && ! $phone_changed ) {
			wc_add_notice( __( 'Nothing changed.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'notice' );
			return;
		}

		$needs_review = (bool) array_intersect( array_keys( $changed ), self::PRICING_FIELDS );
		$needs_review = (bool) apply_filters( 'bahader_oe_address_change_needs_review', $needs_review, $order, $changed );

		if ( $needs_review ) {
			$order->update_meta_data(
				Bahader_OE_Window::META_REQUEST,
				array(
					'address' => $new,
					'phone'   => $phone,
					'time'    => time(),
				)
			);
			$order->add_order_note( __( 'Customer asked to change the shipping address. The new country, region or postcode may affect shipping or tax, so it is waiting for your review.', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
			$order->save();

			Bahader_OE_Window::notify_admin(
				$order,
				/* translators: %s: order number */
				sprintf( __( 'Order #%s: address change needs review', 'bahader-edit-order-after-checkout-for-woocommerce' ), $order->get_order_number() ),
				__( 'A customer asked to change the shipping address on this order. Please approve or reject it on the order screen.', 'bahader-edit-order-after-checkout-for-woocommerce' )
			);
			wc_add_notice( __( 'Thanks. We will review your new address and confirm shortly.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'success' );
			return;
		}

		self::apply_address( $order, $changed, $phone_changed ? $phone : null, __( 'Customer', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
		wc_add_notice( __( 'Your shipping details have been updated.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'success' );
	}

	/**
	 * Current shipping values for the given properties.
	 *
	 * @param WC_Order $order Order.
	 * @param string[] $props Property names.
	 * @return array
	 */
	protected static function current_address( $order, $props ) {
		$out = array();
		foreach ( $props as $prop ) {
			$getter       = 'get_shipping_' . $prop;
			$out[ $prop ] = is_callable( array( $order, $getter ) ) ? $order->$getter() : '';
		}
		return $out;
	}

	/**
	 * Write address changes to the order with a note listing them.
	 *
	 * @param WC_Order    $order   Order.
	 * @param array       $changed Changed shipping properties.
	 * @param string|null $phone   New phone, or null if unchanged.
	 * @param string      $who     Who made the change, for the note.
	 */
	public static function apply_address( $order, $changed, $phone, $who ) {
		$lines = array();
		$old   = self::current_address( $order, array_keys( $changed ) );
		foreach ( $changed as $prop => $value ) {
			$setter = 'set_shipping_' . $prop;
			if ( is_callable( array( $order, $setter ) ) ) {
				$order->$setter( $value );
				$lines[] = sprintf( '%s: "%s" → "%s"', $prop, $old[ $prop ], $value );
			}
		}
		if ( null !== $phone ) {
			$lines[] = sprintf( 'phone: "%s" → "%s"', $order->get_billing_phone(), $phone );
			$order->set_billing_phone( $phone );
			if ( is_callable( array( $order, 'set_shipping_phone' ) ) && '' !== (string) $order->get_shipping_phone() ) {
				$order->set_shipping_phone( $phone );
			}
		}
		/* translators: 1: who made the change, 2: list of changes */
		$order->add_order_note( sprintf( __( '%1$s updated shipping details: %2$s', 'bahader-edit-order-after-checkout-for-woocommerce' ), $who, implode( '; ', $lines ) ) );
		$order->save();

		/**
		 * Fires after an address change is written to the order.
		 *
		 * @param WC_Order $order   Order.
		 * @param array    $changed Changed shipping properties.
		 * @param string   $who     Who made the change.
		 */
		do_action( 'bahader_oe_address_changed', $order, $changed, $who );
	}

	/**
	 * Cancel an order, refunding or sending for review as configured.
	 *
	 * @param WC_Order $order Order.
	 */
	protected static function cancel( $order ) {
		$method   = $order->get_payment_method();
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway  = isset( $gateways[ $method ] ) ? $gateways[ $method ] : null;

		$offline        = in_array( $method, array( 'cod', 'bacs', 'cheque' ), true ) || ! $order->get_date_paid();
		$can_refund     = $gateway && $gateway->supports( 'refunds' ) && $order->get_total() > 0 && 0.0 === (float) $order->get_total_refunded();
		$auto           = 'auto' === Bahader_OE_Window::opt( 'cancel_mode', 'review' );
		$customer_label = __( 'Customer cancelled the order within the change window.', 'bahader-edit-order-after-checkout-for-woocommerce' );

		$order->update_meta_data( Bahader_OE_Window::META_LOCKED, 1 );
		$order->save();

		/**
		 * Fires when a customer cancels within the window, before refund or status change.
		 *
		 * @param WC_Order $order Order.
		 */
		do_action( 'bahader_oe_customer_cancelled', $order );

		// Unpaid or offline payments: cancel directly. WooCommerce restocks cancelled orders.
		if ( $offline ) {
			$note = $customer_label;
			if ( 'bacs' === $method || 'cheque' === $method ) {
				$note .= ' ' . __( 'If you already received payment, refund it manually.', 'bahader-edit-order-after-checkout-for-woocommerce' );
			}
			$order->update_status( 'cancelled', $note );
			Bahader_OE_Window::notify_admin(
				$order,
				/* translators: %s: order number */
				sprintf( __( 'Order #%s was cancelled by the customer', 'bahader-edit-order-after-checkout-for-woocommerce' ), $order->get_order_number() ),
				$note
			);
			wc_add_notice( __( 'Your order has been cancelled.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'success' );
			return;
		}

		if ( $auto && $can_refund ) {
			$refund = self::full_refund( $order );
			if ( ! is_wp_error( $refund ) ) {
				// A full refund moves the order to Refunded. Record why.
				$order = wc_get_order( $order->get_id() );
				$order->add_order_note( $customer_label . ' ' . __( 'Refunded automatically and restocked.', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
				wc_add_notice( __( 'Your order has been cancelled and refunded. The refund can take a few days to show on your statement.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'success' );
				return;
			}
			$order->add_order_note(
				/* translators: %s: error message */
				sprintf( __( 'Automatic refund failed: %s', 'bahader-edit-order-after-checkout-for-woocommerce' ), $refund->get_error_message() )
			);
		}

		// Review mode, or the refund could not run.
		$order->update_status( Bahader_OE_Status::CANCEL_REQ, $customer_label . ' ' . __( 'Please refund and cancel it.', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
		Bahader_OE_Window::notify_admin(
			$order,
			/* translators: %s: order number */
			sprintf( __( 'Order #%s: customer asked to cancel', 'bahader-edit-order-after-checkout-for-woocommerce' ), $order->get_order_number() ),
			__( 'The customer cancelled within the change window. Please refund the payment and set the order to Cancelled.', 'bahader-edit-order-after-checkout-for-woocommerce' )
		);
		wc_add_notice( __( 'Your cancellation request has been received. We will confirm your refund shortly.', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'success' );
	}

	/**
	 * Refund every line through the gateway and restock items.
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order_Refund|WP_Error
	 */
	protected static function full_refund( $order ) {
		$line_items = array();
		foreach ( $order->get_items( array( 'line_item', 'fee', 'shipping' ) ) as $item_id => $item ) {
			$taxes = $item->get_taxes();
			$line  = array(
				'refund_total' => (float) $item->get_total(),
				'refund_tax'   => isset( $taxes['total'] ) ? array_map( 'floatval', $taxes['total'] ) : array(),
			);
			if ( $item->is_type( 'line_item' ) ) {
				$line['qty'] = $item->get_quantity();
			}
			$line_items[ $item_id ] = $line;
		}

		return wc_create_refund(
			array(
				'amount'         => $order->get_total(),
				'reason'         => __( 'Cancelled by customer within the change window', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'order_id'       => $order->get_id(),
				'line_items'     => $line_items,
				'refund_payment' => true,
				'restock_items'  => true,
			)
		);
	}

	/**
	 * Add a "Change order" button to the My Account orders list.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function account_action( $actions, $order ) {
		if ( Bahader_OE_Window::is_open( $order ) && ( Bahader_OE_Window::on( 'allow_address' ) || Bahader_OE_Window::on( 'allow_cancel' ) ) ) {
			$actions['bahader_oe_change'] = array(
				'url'  => Bahader_OE_Window::edit_url( $order ),
				'name' => __( 'Change order', 'bahader-edit-order-after-checkout-for-woocommerce' ),
			);
		}
		return $actions;
	}

	/**
	 * Add the change link to the customer's order email.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the email goes to the admin.
	 * @param bool     $plain_text    Plain text email.
	 * @param WC_Email $email         Email object.
	 */
	public static function email_link( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( $sent_to_admin || ! Bahader_OE_Window::on( 'email_link' ) || ! Bahader_OE_Window::is_open( $order ) ) {
			return;
		}
		$ids = apply_filters( 'bahader_oe_email_ids', array( 'customer_processing_order', 'customer_on_hold_order' ) );
		if ( $email && isset( $email->id ) && ! in_array( $email->id, $ids, true ) ) {
			return;
		}

		$url   = Bahader_OE_Window::edit_url( $order );
		$until = Bahader_OE_Window::ends_label( $order );
		/* translators: %s: date and time */
		$text = sprintf( __( 'Need to fix your address or cancel? You can make changes until %s.', 'bahader-edit-order-after-checkout-for-woocommerce' ), $until );

		if ( $plain_text ) {
			echo "\n" . esc_html( $text ) . "\n" . esc_url_raw( $url ) . "\n\n";
			return;
		}
		echo '<p style="margin:16px 0;">' . esc_html( $text ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Change your order', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</a></p>';
	}
}
