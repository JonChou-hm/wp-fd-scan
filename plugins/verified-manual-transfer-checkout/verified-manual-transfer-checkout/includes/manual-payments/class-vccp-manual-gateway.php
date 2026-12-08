<?php
/**
 * WooCommerce gateway classes for manual Zelle, Cash App, Venmo and PayPal payments.
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 */

defined( 'ABSPATH' ) || exit;

abstract class VVZC_Manual_Gateway extends WC_Payment_Gateway {
	/** @var array Service definition from VVZC_Manual_Payments::service(). */
	protected $svc = array();

	/** @var string */
	protected $service_name = '';

	/**
	 * Complete shared gateway construction after the child sets $this->id.
	 *
	 * @return void
	 */
	protected function initialize_gateway() {
		$this->svc          = VVZC_Manual_Payments::service( $this->id );
		$this->service_name = $this->svc['name'];

		$this->has_fields         = true;
		$this->supports           = array( 'products' );
		$this->method_title       = sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'VERIFIED Payments — %s', 'verified-manual-transfer-checkout' ), $this->service_name );
		$this->method_description = sprintf(
			/* translators: 1: payment method, 2: currency code such as USD or CAD */
			__( 'Accept manual %1$s payments without API access. Orders stay on hold until you confirm the money arrived, using WooCommerce → VERIFIED Payments or the box on each order. Available for stores that use %2$s. VERIFIED charges no checkout fee for these payments.', 'verified-manual-transfer-checkout' ),
			$this->service_name,
			$this->svc['currency']
		);

		$this->init_form_fields();
		$this->init_settings();

		$this->enabled     = $this->get_option( 'enabled', 'no' );
		$this->title       = sanitize_text_field( (string) $this->get_option( 'title' ) );
		$this->description = wp_kses_post( (string) $this->get_option( 'description' ) );
		$this->icon        = '';

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Shared merchant settings.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable/Disable', 'verified-manual-transfer-checkout' ),
				'type'    => 'checkbox',
				'label'   => sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Enable manual %s payments', 'verified-manual-transfer-checkout' ), $this->service_name ),
				'default' => 'no',
			),
			'recipient' => array(
				'title'       => sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( '%s receiving account', 'verified-manual-transfer-checkout' ), $this->service_name ),
				'type'        => 'text',
				'description' => $this->svc['recipient_help'],
				'default'     => '',
				'placeholder' => $this->placeholder_for( 'recipient' ),
			),
			'compliance_note' => array(
				'type' => 'vccp_compliance_note',
			),
			'title' => array(
				'title'       => __( 'Checkout title', 'verified-manual-transfer-checkout' ),
				'type'        => 'text',
				'description' => __( 'The payment-method name customers see at checkout.', 'verified-manual-transfer-checkout' ),
				'default'     => sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Pay with %s', 'verified-manual-transfer-checkout' ), $this->service_name ),
				'desc_tip'    => true,
			),
			'description' => array(
				'title'       => __( 'Checkout description', 'verified-manual-transfer-checkout' ),
				'type'        => 'textarea',
				'description' => __( 'Shown when the customer selects this method. The recipient and unique memo are shown only after the order is placed.', 'verified-manual-transfer-checkout' ),
				'default'     => VVZC_Manual_Payments::PAYPAL_ID === $this->id
					? __( 'Place your order, then send the exact amount with PayPal using the payment memo we give you. In PayPal, choose "Paying for an item or service", not "Friends and Family". We ship once the payment arrives.', 'verified-manual-transfer-checkout' )
					: sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Place your order, then send the exact amount with %s using the payment memo we give you. We ship once the payment arrives.', 'verified-manual-transfer-checkout' ), $this->service_name ),
				'desc_tip'    => true,
			),
			'instructions' => array(
				'title'       => __( 'Additional payment instructions', 'verified-manual-transfer-checkout' ),
				'type'        => 'textarea',
				'description' => __( 'Optional store-specific instructions shown after the order is placed. Never ask for passwords, PINs, security codes, or banking credentials.', 'verified-manual-transfer-checkout' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'limits_title' => array(
				'title'       => __( 'Limits and timing', 'verified-manual-transfer-checkout' ),
				'type'        => 'title',
				'description' => '',
			),
			'min_amount' => array(
				/* translators: %s: currency code such as USD or CAD */
				'title'             => sprintf( __( 'Minimum order total (%s)', 'verified-manual-transfer-checkout' ), $this->svc['currency'] ),
				'type'              => 'price',
				'description'       => __( 'Hide this method below this order total. Leave blank for no minimum.', 'verified-manual-transfer-checkout' ),
				'default'           => '',
				'desc_tip'          => true,
			),
			'max_amount' => array(
				/* translators: %s: currency code such as USD or CAD */
				'title'             => sprintf( __( 'Maximum order total (%s)', 'verified-manual-transfer-checkout' ), $this->svc['currency'] ),
				'type'              => 'price',
				'description'       => VVZC_Manual_Payments::INTERAC_ID === $this->id
					? __( 'Hide this method above this order total. Banks cap how much a customer can send by Interac e-Transfer, often $3,000 or less per transfer, so set this at or below what your customers can send. Leave blank for no maximum.', 'verified-manual-transfer-checkout' )
					: __( 'Hide this method above this order total. Useful to stay under your bank, Cash App or Venmo limits and to cap risk. Leave blank for no maximum.', 'verified-manual-transfer-checkout' ),
				'default'           => '',
				'desc_tip'          => true,
			),
			'payment_window' => array(
				'title'             => __( 'Payment window (hours)', 'verified-manual-transfer-checkout' ),
				'type'              => 'number',
				'description'       => __( 'How long customers have to send payment. Shown as a deadline on the order page. 0 hides the deadline.', 'verified-manual-transfer-checkout' ),
				'default'           => '24',
				'custom_attributes' => array( 'min' => '0', 'max' => '720', 'step' => '1' ),
				'desc_tip'          => true,
			),
			'auto_cancel' => array(
				'title'       => __( 'Expire unpaid orders', 'verified-manual-transfer-checkout' ),
				'type'        => 'checkbox',
				'label'       => __( 'Cancel orders automatically when the payment window passes and the customer has not reported paying (returns stock)', 'verified-manual-transfer-checkout' ),
				'description' => __( 'Off by default. Orders the customer reported as sent are never cancelled automatically.', 'verified-manual-transfer-checkout' ),
				'default'     => 'no',
			),
			'matching_title' => array(
				'title'       => __( 'Matching and notifications', 'verified-manual-transfer-checkout' ),
				'type'        => 'title',
				'description' => '',
			),
			'reference_prefix' => array(
				'title'             => __( 'Payment memo prefix', 'verified-manual-transfer-checkout' ),
				'type'              => 'text',
				'description'       => __( 'Up to six letters or numbers. The order ID and a random code are added automatically, e.g. VZL-1847-X7KQ.', 'verified-manual-transfer-checkout' ),
				'default'           => $this->svc['prefix'],
				'custom_attributes' => array( 'maxlength' => '6' ),
				'desc_tip'          => true,
			),
			'require_sender_identifier' => array(
				'title'   => __( 'Sender details', 'verified-manual-transfer-checkout' ),
				'type'    => 'checkbox',
				'label'   => __( 'Require the customer’s sending account (recommended — makes matching much easier)', 'verified-manual-transfer-checkout' ),
				// Interac shows the merchant the sender's legal name, which checkout already
				// asks for, and many customers do not know which email their bank uses.
				'default' => VVZC_Manual_Payments::INTERAC_ID === $this->id ? 'no' : 'yes',
			),
			'require_acknowledgement' => array(
				'title'   => __( 'Manual-payment acknowledgement', 'verified-manual-transfer-checkout' ),
				'type'    => 'checkbox',
				'label'   => __( 'Require the customer to tick a box confirming they understand the order is not paid until you confirm receipt', 'verified-manual-transfer-checkout' ),
				'default' => 'yes',
			),
			'emails_title' => array(
				'title'       => __( 'Emails', 'verified-manual-transfer-checkout' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: link to WooCommerce email settings */
					__( 'Customer instructions, reminder and “payment not found” emails, and your “new order” and “customer says they paid” emails, are edited under %s (look for “VERIFIED Payments”).', 'verified-manual-transfer-checkout' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ) . '">' . esc_html__( 'WooCommerce → Settings → Emails', 'verified-manual-transfer-checkout' ) . '</a>'
				),
			),
		);
		if ( $this->svc['app_link'] ) {
			$paypal = VVZC_Manual_Payments::PAYPAL_ID === $this->id;
			// Cash App and Venmo always showed the link before this setting existed, so it
			// defaults to on for them (an unsaved setting reads as "yes", see
			// VVZC_Manual_Payments::show_app_link()). PayPal is opt-in.
			$this->form_fields['show_app_link'] = array(
				'title'       => __( 'Payment app link', 'verified-manual-transfer-checkout' ),
				'type'        => 'checkbox',
				'label'       => __( 'Show a payment app link and a desktop QR code in customer payment instructions', 'verified-manual-transfer-checkout' ),
				'default'     => $paypal ? 'no' : 'yes',
				'description' => $paypal
					? __( 'PayPal links need a PayPal.Me username in the receiving account above; an email address cannot produce one. PayPal.Me cannot prefill the note, so the instructions still ask the customer to paste the memo, and to choose "Paying for an item or service".', 'verified-manual-transfer-checkout' )
					: '',
				'desc_tip'    => false,
			);
		}
		if ( VVZC_Manual_Payments::INTERAC_ID === $this->id ) {
			$this->add_interac_fields();
		}
	}

	/**
	 * Interac e-Transfer settings: Autodeposit, the security question used without
	 * it, the name the bank shows customers, and a sales tax reminder. Inserted right
	 * after the receiving account so they read in the order a merchant sets them up.
	 *
	 * @return void
	 */
	protected function add_interac_fields() {
		$fields = array(
			'autodeposit'       => array(
				'title'       => __( 'Autodeposit', 'verified-manual-transfer-checkout' ),
				'type'        => 'select',
				'default'     => 'yes',
				'options'     => array(
					'yes' => __( 'On: payments go straight into my account (recommended)', 'verified-manual-transfer-checkout' ),
					'no'  => __( 'Off: customers set a security question I answer to deposit each payment', 'verified-manual-transfer-checkout' ),
				),
				'description' => __( 'Register the receiving email or mobile number for Autodeposit in your bank’s Interac e-Transfer settings. With Autodeposit there is no security question to share, nobody else can claim the money, and you do not have to accept each payment.', 'verified-manual-transfer-checkout' ),
			),
			'registered_name'   => array(
				'title'       => __( 'Name your bank shows for Autodeposit (optional)', 'verified-manual-transfer-checkout' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'With Autodeposit, the customer’s bank shows the account holder’s name before they send. Enter that name (for example your business name) and the instructions tell customers to check it.', 'verified-manual-transfer-checkout' ),
				'desc_tip'    => true,
			),
			'security_question' => array(
				'title'             => __( 'Security question (without Autodeposit)', 'verified-manual-transfer-checkout' ),
				'type'              => 'text',
				'default'           => '',
				'placeholder'       => __( 'Store payment word', 'verified-manual-transfer-checkout' ),
				'description'       => __( 'Only used when Autodeposit is off. Every customer is shown this question and answer, so use them for this store only, change them if you suspect misuse, and turn on Autodeposit if you can.', 'verified-manual-transfer-checkout' ),
				'custom_attributes' => array( 'maxlength' => '40' ),
			),
			'security_answer'   => array(
				'title'             => __( 'Security answer (without Autodeposit)', 'verified-manual-transfer-checkout' ),
				'type'              => 'text',
				'default'           => '',
				'description'       => __( '6 to 23 letters or numbers, with no spaces or symbols, so every Canadian bank accepts it.', 'verified-manual-transfer-checkout' ),
				'custom_attributes' => array(
					'maxlength'    => '23',
					'autocomplete' => 'off',
				),
			),
			'tax_note'          => array(
				'type' => 'vccp_tax_note',
			),
		);
		$ordered = array();
		foreach ( $this->form_fields as $key => $field ) {
			$ordered[ $key ] = $field;
			if ( 'recipient' === $key ) {
				$ordered = array_merge( $ordered, $fields );
			}
		}
		$this->form_fields = $ordered;
	}

	/**
	 * Read-only note about sales tax: the customer sends the order total, which
	 * includes whatever GST, HST, PST or QST WooCommerce added. The plugin does not
	 * calculate tax; it shows where tax is set and whether it is on.
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_vccp_tax_note_html( $key, $data ) {
		unset( $key, $data );
		$on   = function_exists( 'wc_tax_enabled' ) && wc_tax_enabled();
		$link = '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=tax' ) ) . '">' . esc_html__( 'WooCommerce → Settings → Tax', 'verified-manual-transfer-checkout' ) . '</a>';
		$text = $on
			/* translators: %s: link to the WooCommerce tax settings */
			? __( 'Sales tax: taxes are on in this store. Customers are asked to send the order total, which includes the GST, HST, PST or QST that WooCommerce adds. Check your Canadian rates in %s.', 'verified-manual-transfer-checkout' )
			/* translators: %s: link to the WooCommerce tax settings */
			: __( 'Sales tax: taxes are off in this store, so order totals include no GST, HST, PST or QST. If you need to charge them, turn taxes on and add your rates in %s. Customers always send the order total.', 'verified-manual-transfer-checkout' );
		return '<tr valign="top"><th scope="row">' . esc_html__( 'Sales tax', 'verified-manual-transfer-checkout' ) . '</th><td class="forminp"><p class="description">'
			. wp_kses( sprintf( $text, $link ), array( 'a' => array( 'href' => array() ) ) )
			. '</p></td></tr>';
	}

	/**
	 * The tax note has no value to save.
	 *
	 * @return string
	 */
	public function validate_vccp_tax_note_field() {
		return '';
	}

	/**
	 * Example values for the receiving-account and sender fields.
	 *
	 * @param string $which recipient|sender.
	 * @return string
	 */
	protected function placeholder_for( $which ) {
		if ( VVZC_Manual_Payments::CASH_APP_ID === $this->id ) {
			return 'recipient' === $which ? '$YourStore' : '$YourCashtag';
		}
		if ( VVZC_Manual_Payments::VENMO_ID === $this->id ) {
			return 'recipient' === $which ? '@YourStore' : '@your-username';
		}
		if ( VVZC_Manual_Payments::PAYPAL_ID === $this->id ) {
			return 'recipient' === $which ? 'payments@yourstore.com' : 'you@example.com';
		}
		if ( VVZC_Manual_Payments::INTERAC_ID === $this->id ) {
			return 'recipient' === $which ? 'payments@yourstore.ca' : 'you@example.ca';
		}
		return 'recipient' === $which ? 'payments@yourstore.com' : '';
	}

	/**
	 * Admin error for an invalid receiving account.
	 *
	 * @return string
	 */
	protected function invalid_recipient_message() {
		if ( VVZC_Manual_Payments::CASH_APP_ID === $this->id ) {
			return __( 'The Cash App receiving account must be a $Cashtag (1–20 letters or numbers). Cash App will stay hidden at checkout until this is fixed.', 'verified-manual-transfer-checkout' );
		}
		if ( VVZC_Manual_Payments::VENMO_ID === $this->id ) {
			return __( 'The Venmo receiving account must be a Venmo username (5–30 letters, numbers, - or _). Venmo will stay hidden at checkout until this is fixed.', 'verified-manual-transfer-checkout' );
		}
		if ( VVZC_Manual_Payments::PAYPAL_ID === $this->id ) {
			return __( 'The PayPal receiving account must be an email address or a PayPal.Me username (up to 20 letters or numbers). PayPal will stay hidden at checkout until this is fixed.', 'verified-manual-transfer-checkout' );
		}
		if ( VVZC_Manual_Payments::INTERAC_ID === $this->id ) {
			return __( 'The Interac e-Transfer receiving account must be an email address or a 10-digit Canadian mobile number. Interac e-Transfer will stay hidden at checkout until this is fixed.', 'verified-manual-transfer-checkout' );
		}
		return __( 'The Zelle receiving account must be an email address or a 10-digit U.S. mobile number. Zelle will stay hidden at checkout until this is fixed.', 'verified-manual-transfer-checkout' );
	}

	/**
	 * Neutral compliance note under the receiving account. The plugin does not ask
	 * or assume what kind of account the merchant uses.
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_vccp_compliance_note_html( $key, $data ) {
		unset( $key, $data );
		return '<tr valign="top"><th scope="row"></th><td class="forminp"><p class="description vccp-mp-compliance-note">'
			. esc_html__( 'Note: Please ensure your payment account is eligible for its intended use and complies with your payment provider\'s applicable terms.', 'verified-manual-transfer-checkout' )
			. '</p></td></tr>';
	}

	/**
	 * The note row has no value to save.
	 *
	 * @return string
	 */
	public function validate_vccp_compliance_note_field() {
		return '';
	}

	/**
	 * Currency the customer will pay in: the order's own currency on the pay-for-order
	 * page (an order can be in a currency other than the store's), otherwise the store's.
	 *
	 * @return string
	 */
	protected function checkout_currency() {
		$order_id = absint( get_query_var( 'order-pay' ) );
		if ( $order_id && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				return (string) $order->get_currency();
			}
		}
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}

	/**
	 * Only show a fully configured manual method in the currency it takes (USD, or CAD
	 * for Interac e-Transfer) and within the configured limits.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		if ( ! VVZC_Manual_Payments::currency_ok( $this->id, $this->checkout_currency() ) ) {
			return false;
		}
		if ( ! VVZC_Manual_Payments::is_valid_identifier( $this->id, VVZC_Manual_Payments::recipient( $this->id ) ) ) {
			return false;
		}
		// Without Autodeposit, customers cannot send until the merchant has set a
		// usable security question and answer.
		if ( VVZC_Manual_Payments::INTERAC_ID === $this->id && ! VVZC_Manual_Payments::interac_autodeposit() && ! VVZC_Manual_Payments::interac_security() ) {
			return false;
		}

		// Min/max only make sense when there is a cart or a pay-for-order total.
		$has_total = ( function_exists( 'WC' ) && WC()->cart ) || absint( get_query_var( 'order-pay' ) );
		if ( $has_total && ! is_admin() ) {
			$total = (float) $this->get_order_total();
			$min   = (float) wc_format_decimal( $this->get_option( 'min_amount', '' ) );
			$max   = (float) wc_format_decimal( $this->get_option( 'max_amount', '' ) );
			if ( $min > 0 && $total < $min ) {
				return false;
			}
			if ( $max > 0 && $total > $max ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Classic Checkout fields. Blocks has an isolated React implementation.
	 *
	 * @return void
	 */
	public function payment_fields() {
		if ( $this->description ) {
			echo wp_kses_post( wpautop( $this->description ) );
		}
		?>
		<p class="vccp-manual-checkout-note">
			<?php echo esc_html__( 'After you place the order you’ll get the exact amount, where to send it, and a unique payment memo. Please don’t send money before you have that memo.', 'verified-manual-transfer-checkout' ); ?>
		</p>
		<?php

		$payer_default = $this->posted_value( 'payer_name' );
		if ( '' === $payer_default && function_exists( 'WC' ) && WC()->customer ) {
			$payer_default = trim( WC()->customer->get_billing_first_name() . ' ' . WC()->customer->get_billing_last_name() );
		}

		woocommerce_form_field(
			$this->field_name( 'payer_name' ),
			array(
				'type'              => 'text',
				'label'             => __( 'Name on the account you’re paying from', 'verified-manual-transfer-checkout' ),
				'required'          => true,
				'class'             => array( 'form-row-wide', 'vccp-manual-field' ),
				'input_class'       => array( 'vccp-manual-payer-name' ),
				'custom_attributes' => array(
					'maxlength'    => '100',
					'autocomplete' => 'name',
				),
			),
			$payer_default
		);

		$identifier_required = 'yes' === $this->get_option( 'require_sender_identifier', 'yes' );
		woocommerce_form_field(
			$this->field_name( 'sender_identifier' ),
			array(
				'type'              => 'text',
				'label'             => $this->svc['sender_label'],
				'description'       => $this->svc['sender_help'],
				'required'          => $identifier_required,
				'class'             => array( 'form-row-wide', 'vccp-manual-field' ),
				'input_class'       => array( 'vccp-manual-sender-identifier' ),
				'placeholder'       => $this->placeholder_for( 'sender' ),
				'custom_attributes' => array(
					'maxlength'      => '190',
					'autocomplete'   => 'off',
					'autocapitalize' => 'off',
					'spellcheck'     => 'false',
				),
			),
			$this->posted_value( 'sender_identifier' )
		);

		if ( 'yes' === $this->get_option( 'require_acknowledgement', 'yes' ) ) {
			woocommerce_form_field(
				$this->field_name( 'acknowledgement' ),
				array(
					'type'     => 'checkbox',
					'label'    => __( 'I understand my order isn’t paid until the store confirms my payment arrived.', 'verified-manual-transfer-checkout' ),
					'required' => true,
					'class'    => array( 'form-row-wide', 'vccp-manual-field', 'vccp-manual-ack' ),
				),
				$this->posted_value( 'acknowledgement' )
			);
		}
	}

	/**
	 * Validate customer-supplied reconciliation fields (Classic and Blocks — Blocks
	 * payment data is copied into $_POST by WooCommerce before process_payment()).
	 *
	 * @return bool
	 */
	public function validate_fields() {
		$payer_name = $this->posted_value( 'payer_name' );
		$identifier = $this->posted_value( 'sender_identifier' );
		$valid      = true;
		$len        = function_exists( 'mb_strlen' ) ? mb_strlen( $payer_name ) : strlen( $payer_name );

		if ( $len < 2 || $len > 100 ) {
			wc_add_notice( __( 'Enter the name on the account you’ll pay from.', 'verified-manual-transfer-checkout' ), 'error' );
			$valid = false;
		}

		$required = 'yes' === $this->get_option( 'require_sender_identifier', 'yes' );
		if ( ( $required || '' !== $identifier ) && ! VVZC_Manual_Payments::is_valid_identifier( $this->id, $identifier ) ) {
			wc_add_notice( $this->svc['sender_error'], 'error' );
			$valid = false;
		}

		if ( 'yes' === $this->get_option( 'require_acknowledgement', 'yes' ) && ! in_array( $this->posted_value( 'acknowledgement' ), array( 'yes', '1', 'true' ), true ) ) {
			wc_add_notice( __( 'Please tick the box to confirm you understand this is a manual payment.', 'verified-manual-transfer-checkout' ), 'error' );
			$valid = false;
		}

		return $valid;
	}

	/**
	 * Place an unpaid order on hold and persist reconciliation data.
	 * Never calls payment_complete() — only the merchant confirmation does that.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $this->validate_fields() ) {
			return array( 'result' => 'failure' );
		}

		$payer_name = $this->posted_value( 'payer_name' );
		$payer_name = function_exists( 'mb_substr' ) ? mb_substr( $payer_name, 0, 100 ) : substr( $payer_name, 0, 100 );
		$identifier = substr( $this->posted_value( 'sender_identifier' ), 0, 190 );
		if ( '' !== $identifier ) {
			$identifier = VVZC_Manual_Payments::normalize_identifier( $this->id, $identifier );
		}

		$order->update_meta_data( '_vccp_manual_payer_name', $payer_name );
		$order->update_meta_data( '_vccp_manual_sender_identifier', $identifier );
		$order->update_meta_data( '_vccp_manual_payment_state', 'awaiting' );
		$order->update_meta_data( '_vccp_manual_service', $this->service_name );
		$order->update_meta_data( '_vccp_manual_created_at', time() );
		$order->save();

		$reference = VVZC_Manual_Payments::get_or_create_reference( $order );
		wc_maybe_reduce_stock_levels( $order_id );
		$order->update_status(
			'on-hold',
			sprintf(
				/* translators: 1: service 2: memo 3: payer 4: sender id */
				__( 'Awaiting manual %1$s payment. Memo: %2$s. Expected sender: %3$s (%4$s).', 'verified-manual-transfer-checkout' ),
				$this->service_name,
				$reference,
				$payer_name,
				'' !== $identifier ? $identifier : __( 'not provided', 'verified-manual-transfer-checkout' )
			)
		);
		VVZC_Manual_Payments::flush_counts();

		// Customer "payment instructions" + merchant "new order awaiting payment" emails.
		do_action( VVZC_Manual_Emails::ACTION_PLACED, $order_id );

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Save settings, normalise the receiving account and surface unsafe/incomplete configuration.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();

		$recipient = trim( (string) $this->get_option( 'recipient', '' ) );
		if ( '' !== $recipient ) {
			$normalized = VVZC_Manual_Payments::normalize_identifier( $this->id, $recipient );
			if ( $normalized !== $recipient ) {
				$this->update_option( 'recipient', $normalized );
				$recipient = $normalized;
			}
		}
		$prefix = substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $this->get_option( 'reference_prefix', '' ) ) ), 0, 6 );
		if ( $prefix !== $this->get_option( 'reference_prefix', '' ) ) {
			$this->update_option( 'reference_prefix', '' !== $prefix ? $prefix : $this->svc['prefix'] );
		}

		if ( 'yes' === $this->get_option( 'enabled', 'no' ) ) {
			if ( '' === $recipient ) {
				WC_Admin_Settings::add_error( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( '%s will not appear at checkout until you enter a receiving account.', 'verified-manual-transfer-checkout' ), $this->service_name ) );
			} elseif ( ! VVZC_Manual_Payments::is_valid_identifier( $this->id, $recipient ) ) {
				WC_Admin_Settings::add_error(
					$this->invalid_recipient_message()
				);
			}
			if ( ! VVZC_Manual_Payments::currency_ok( $this->id ) ) {
				WC_Admin_Settings::add_error(
					'CAD' === $this->svc['currency']
						? sprintf( /* translators: %s: payment method */ __( '%s manual checkout only works in stores that use Canadian dollars and will stay hidden for the current store currency.', 'verified-manual-transfer-checkout' ), $this->service_name )
						: sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( '%s manual checkout only works in stores that use U.S. dollars and will stay hidden for the current store currency.', 'verified-manual-transfer-checkout' ), $this->service_name )
				);
			}
			if ( VVZC_Manual_Payments::INTERAC_ID === $this->id && 'no' === $this->get_option( 'autodeposit', 'yes' ) ) {
				$question = trim( (string) $this->get_option( 'security_question', '' ) );
				$answer   = trim( (string) $this->get_option( 'security_answer', '' ) );
				if ( '' === $question || ! VVZC_Manual_Payments::is_valid_interac_answer( $answer ) ) {
					WC_Admin_Settings::add_error( __( 'Interac e-Transfer will stay hidden at checkout until you turn on Autodeposit, or enter a security question and an answer of 6 to 23 letters or numbers with no spaces.', 'verified-manual-transfer-checkout' ) );
				} elseif ( VVZC_Manual_Payments::text_length( $question ) > 40 ) {
					WC_Admin_Settings::add_error( __( 'Your Interac security question is longer than 40 characters, which many banks do not accept. Interac e-Transfer stays hidden at checkout until you shorten it.', 'verified-manual-transfer-checkout' ) );
				} elseif ( false !== stripos( $question, $answer ) ) {
					WC_Admin_Settings::add_error( __( 'Your Interac security question contains its own answer. Choose a question that does not give the answer away.', 'verified-manual-transfer-checkout' ) );
				}
			}
		}

		$min = (float) wc_format_decimal( $this->get_option( 'min_amount', '' ) );
		$max = (float) wc_format_decimal( $this->get_option( 'max_amount', '' ) );
		if ( $min > 0 && $max > 0 && $min > $max ) {
			WC_Admin_Settings::add_error( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( '%s: the minimum order total is higher than the maximum, so the method will never appear.', 'verified-manual-transfer-checkout' ), $this->service_name ) );
		}

		VVZC_Manual_Payments::maybe_schedule_expiry();
		return $saved;
	}

	/**
	 * Convert a logical field key into this gateway's request key.
	 *
	 * @param string $key Logical field key.
	 * @return string
	 */
	protected function field_name( $key ) {
		return $this->svc['field_prefix'] . '_' . $key;
	}

	/**
	 * Read and sanitize a posted Classic/Blocks payment-data value.
	 *
	 * @param string $key Logical field key.
	 * @return string
	 */
	protected function posted_value( $key ) {
		$name = $this->field_name( $key );
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout request.
			return '';
		}
		return trim( sanitize_text_field( (string) wp_unslash( $_POST[ $name ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout request.
	}
}

final class VVZC_Manual_Gateway_Zelle extends VVZC_Manual_Gateway {
	public function __construct() {
		$this->id = VVZC_Manual_Payments::ZELLE_ID;
		$this->initialize_gateway();
	}
}

final class VVZC_Manual_Gateway_Cash_App extends VVZC_Manual_Gateway {
	public function __construct() {
		$this->id = VVZC_Manual_Payments::CASH_APP_ID;
		$this->initialize_gateway();
	}
}

final class VVZC_Manual_Gateway_Venmo extends VVZC_Manual_Gateway {
	public function __construct() {
		$this->id = VVZC_Manual_Payments::VENMO_ID;
		$this->initialize_gateway();
	}
}

final class VVZC_Manual_Gateway_PayPal extends VVZC_Manual_Gateway {
	public function __construct() {
		$this->id = VVZC_Manual_Payments::PAYPAL_ID;
		$this->initialize_gateway();
	}
}

final class VVZC_Manual_Gateway_Interac extends VVZC_Manual_Gateway {
	public function __construct() {
		$this->id = VVZC_Manual_Payments::INTERAC_ID;
		$this->initialize_gateway();
	}
}
