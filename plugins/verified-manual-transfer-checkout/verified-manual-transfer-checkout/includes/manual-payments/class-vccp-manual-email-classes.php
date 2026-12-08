<?php
/**
 * WC_Email subclasses for manual Zelle, Cash App and Venmo payments.
 * Loaded lazily from the woocommerce_email_classes filter (WC_Email exists by then).
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour: one template pair, shared placeholders, an editable intro paragraph.
 */
abstract class VVZC_Manual_Email extends WC_Email {

	/** @var string Which section set the template renders: instructions|reminder|not_found|admin_new|admin_reported. */
	public $kind = '';

	/** @var bool Offer the "replace WooCommerce's core email" checkbox. */
	protected $offers_replace_core = false;

	/** @var string Label of the core email this one replaces. */
	protected $replaces_label = '';

	/**
	 * Shared constructor tail. Children set id/title/description/kind first.
	 */
	public function __construct() {
		$this->template_base  = plugin_dir_path( VVZC_PLUGIN_FILE ) . 'templates/';
		$this->template_html  = 'emails/vccp-manual-payment.php';
		$this->template_plain = 'emails/plain/vccp-manual-payment.php';
		$this->placeholders   = array(
			'{order_number}'  => '',
			'{order_date}'    => '',
			'{service}'       => '',
			'{amount}'        => '',
			'{memo}'          => '',
			'{customer_name}' => '',
			'{deadline}'      => '',
		);

		parent::__construct();
	}

	/**
	 * Load an order and fill placeholders.
	 *
	 * @param int|WC_Order $order_or_id Order.
	 * @return bool True when the order is a manual-payment order.
	 */
	protected function setup_order( $order_or_id ) {
		$order = is_a( $order_or_id, 'WC_Order' ) ? $order_or_id : wc_get_order( absint( $order_or_id ) );
		if ( ! $order || ! VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) ) {
			return false;
		}
		$this->object = $order;
		$this->fill_placeholders( $order );
		return true;
	}

	/**
	 * WooCommerce's email-preview screen sets a dummy order directly (no trigger),
	 * so fill the placeholders here too.
	 *
	 * @param mixed $object Email object.
	 * @return void
	 */
	public function set_object( $object ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.objectFound
		if ( method_exists( 'WC_Email', 'set_object' ) ) {
			parent::set_object( $object );
		} else {
			$this->object = $object;
		}
		if ( is_a( $object, 'WC_Order' ) ) {
			$this->fill_placeholders( $object );
		}
	}

	/**
	 * Fill placeholder values from an order.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	protected function fill_placeholders( $order ) {
		$ctx = VVZC_Manual_Emails::context( $order );

		$this->placeholders['{order_number}']  = $order->get_order_number();
		$this->placeholders['{order_date}']    = $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
		$this->placeholders['{service}']       = $ctx['service'];
		$this->placeholders['{amount}']        = $ctx['amount'];
		$this->placeholders['{memo}']          = $ctx['memo'];
		$this->placeholders['{customer_name}'] = trim( $order->get_billing_first_name() ) ?: __( 'there', 'verified-manual-transfer-checkout' );
		$this->placeholders['{deadline}']      = $ctx['deadline'];
	}

	/**
	 * Default intro paragraph (merchant can edit it in the email settings).
	 *
	 * @return string
	 */
	abstract public function get_default_intro();

	/**
	 * Intro with placeholders replaced.
	 *
	 * @return string
	 */
	public function get_intro() {
		$intro = $this->get_option( 'intro', $this->get_default_intro() );
		return $this->format_string( '' !== trim( (string) $intro ) ? $intro : $this->get_default_intro() );
	}

	/**
	 * Template args.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	protected function template_args( $plain ) {
		return array(
			'order'              => $this->object,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'intro'              => $this->get_intro(),
			'kind'               => $this->kind,
			'ctx'                => VVZC_Manual_Emails::context( $this->object ),
			'sent_to_admin'      => ! $this->is_customer_email(),
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	/**
	 * HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain-text body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	/**
	 * Settings shown under WooCommerce → Settings → Emails.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		parent::init_form_fields();

		$placeholder_text = sprintf(
			/* translators: %s: list of placeholders */
			__( 'Available placeholders: %s', 'verified-manual-transfer-checkout' ),
			'<code>' . implode( '</code>, <code>', array_merge( array( '{site_title}' ), array_keys( $this->placeholders ) ) ) . '</code>'
		);

		$fields = array();
		foreach ( $this->form_fields as $key => $field ) {
			if ( 'additional_content' === $key ) {
				$fields['intro'] = array(
					'title'       => __( 'Intro text', 'verified-manual-transfer-checkout' ),
					'description' => __( 'Shown above the payment details.', 'verified-manual-transfer-checkout' ) . ' ' . $placeholder_text,
					'css'         => 'width:400px; height: 90px;',
					'placeholder' => $this->get_default_intro(),
					'type'        => 'textarea',
					'default'     => $this->get_default_intro(),
					'desc_tip'    => false,
				);
			}
			$fields[ $key ] = $field;
			if ( in_array( $key, array( 'subject', 'heading' ), true ) && isset( $fields[ $key ]['description'] ) ) {
				$fields[ $key ]['description'] = $placeholder_text;
			}
		}

		if ( ! $this->is_customer_email() ) {
			$fields = array_merge(
				array_slice( $fields, 0, 1, true ),
				array(
					'recipient' => array(
						'title'       => __( 'Recipient(s)', 'verified-manual-transfer-checkout' ),
						'type'        => 'text',
						/* translators: %s: admin email */
						'description' => sprintf( __( 'Comma-separated. Defaults to %s.', 'verified-manual-transfer-checkout' ), '<code>' . esc_html( get_option( 'admin_email' ) ) . '</code>' ),
						'placeholder' => '',
						'default'     => '',
						'desc_tip'    => false,
					),
				),
				array_slice( $fields, 1, null, true )
			);
		}

		if ( $this->offers_replace_core ) {
			$fields['replace_core'] = array(
				'title'   => __( 'Replace standard email', 'verified-manual-transfer-checkout' ),
				'type'    => 'checkbox',
				/* translators: %s: name of a WooCommerce email */
				'label'   => sprintf( __( 'Send this instead of WooCommerce’s “%s” email for VERIFIED Payments orders (avoids two emails for one order)', 'verified-manual-transfer-checkout' ), $this->replaces_label ),
				'default' => 'yes',
			);
		}

		$this->form_fields = $fields;
	}
}

/*
|--------------------------------------------------------------------------
| Customer emails
|--------------------------------------------------------------------------
*/

class VVZC_Manual_Email_Customer_Instructions extends VVZC_Manual_Email {
	public function __construct() {
		$this->id                  = 'vccp_manual_customer_instructions';
		$this->customer_email      = true;
		$this->title               = __( 'VERIFIED Payments — payment instructions', 'verified-manual-transfer-checkout' );
		$this->description         = __( 'Sent to the customer right after they place an order paid by Zelle, Cash App, Venmo, PayPal or Interac e-Transfer: where to send the money, the exact amount, and their unique payment memo.', 'verified-manual-transfer-checkout' );
		$this->kind                = 'instructions';
		$this->offers_replace_core = true;
		$this->replaces_label      = __( 'Order on-hold', 'verified-manual-transfer-checkout' );
		add_action( VVZC_Manual_Emails::ACTION_PLACED . '_notification', array( $this, 'trigger' ), 10, 1 );
		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Action needed: send your {service} payment for order #{order_number}', 'verified-manual-transfer-checkout' );
	}

	public function get_default_heading() {
		return __( 'Complete your {service} payment', 'verified-manual-transfer-checkout' );
	}

	public function get_default_intro() {
		return __( 'Hi {customer_name}, thanks for your order! It’s reserved for you but not paid yet. Send {amount} with {service} using the details below — and remember to include the payment memo so we can match it to your order.', 'verified-manual-transfer-checkout' );
	}

	public function get_default_additional_content() {
		return __( 'We’ll email you again as soon as your payment arrives.', 'verified-manual-transfer-checkout' );
	}

	/**
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function trigger( $order_id ) {
		$this->setup_locale();
		if ( $this->setup_order( $order_id ) ) {
			$this->recipient = $this->object->get_billing_email();
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
		}
		$this->restore_locale();
	}
}

class VVZC_Manual_Email_Customer_Reminder extends VVZC_Manual_Email {
	public function __construct() {
		$this->id             = 'vccp_manual_customer_reminder';
		$this->customer_email = true;
		$this->title          = __( 'VERIFIED Payments — payment reminder', 'verified-manual-transfer-checkout' );
		$this->description    = __( 'Sent once to customers who have not paid or reported paying after the number of hours set below. Includes the payment details again.', 'verified-manual-transfer-checkout' );
		$this->kind           = 'reminder';
		add_action( VVZC_Manual_Emails::ACTION_REMINDER . '_notification', array( $this, 'trigger' ), 10, 1 );
		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Reminder: your order #{order_number} is waiting for payment', 'verified-manual-transfer-checkout' );
	}

	public function get_default_heading() {
		return __( 'Your order is still waiting for payment', 'verified-manual-transfer-checkout' );
	}

	public function get_default_intro() {
		return __( 'Hi {customer_name}, we haven’t received your {service} payment for order #{order_number} yet. If you’ve already sent it, just tap “I sent the payment” below. Otherwise, here are the details again.', 'verified-manual-transfer-checkout' );
	}

	public function get_default_additional_content() {
		return __( 'Changed your mind? No action is needed — just reply to this email and we’ll cancel the order.', 'verified-manual-transfer-checkout' );
	}

	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array_slice( $this->form_fields, 0, 1, true ),
			array(
				'hours_after' => array(
					'title'             => __( 'Send after (hours)', 'verified-manual-transfer-checkout' ),
					'type'              => 'number',
					'description'       => __( 'Hours after the order was placed. Only sent if the customer has not reported paying and the payment window has not ended.', 'verified-manual-transfer-checkout' ),
					'default'           => '12',
					'custom_attributes' => array( 'min' => '1', 'max' => '720', 'step' => '1' ),
					'desc_tip'          => false,
				),
			),
			array_slice( $this->form_fields, 1, null, true )
		);
	}

	/**
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function trigger( $order_id ) {
		$this->setup_locale();
		if ( $this->setup_order( $order_id ) ) {
			$this->recipient = $this->object->get_billing_email();
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
		}
		$this->restore_locale();
	}
}

class VVZC_Manual_Email_Customer_Not_Found extends VVZC_Manual_Email {
	public function __construct() {
		$this->id             = 'vccp_manual_customer_not_found';
		$this->customer_email = true;
		$this->title          = __( 'VERIFIED Payments — payment not found', 'verified-manual-transfer-checkout' );
		$this->description    = __( 'Sent when you click “Payment not found” on an order the customer reported as paid (only if “Email the customer” is ticked).', 'verified-manual-transfer-checkout' );
		$this->kind           = 'not_found';
		add_action( VVZC_Manual_Emails::ACTION_NOT_FOUND . '_notification', array( $this, 'trigger' ), 10, 1 );
		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'We couldn’t find your {service} payment for order #{order_number}', 'verified-manual-transfer-checkout' );
	}

	public function get_default_heading() {
		return __( 'We couldn’t find your payment yet', 'verified-manual-transfer-checkout' );
	}

	public function get_default_intro() {
		return __( 'Hi {customer_name}, thanks for letting us know you paid. We checked our {service} account but couldn’t find a payment of {amount} with memo {memo}. Please check that it was sent to the account below for the exact amount, with the memo included. If you’ve double-checked, reply to this email with your confirmation number.', 'verified-manual-transfer-checkout' );
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function trigger( $order_id ) {
		$this->setup_locale();
		if ( $this->setup_order( $order_id ) ) {
			$this->recipient = $this->object->get_billing_email();
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
		}
		$this->restore_locale();
	}
}

/*
|--------------------------------------------------------------------------
| Merchant emails
|--------------------------------------------------------------------------
*/

abstract class VVZC_Manual_Admin_Email extends VVZC_Manual_Email {
	/**
	 * Recipient: saved setting, else admin email.
	 *
	 * @return void
	 */
	protected function init_admin_recipient() {
		$this->recipient = $this->get_option( 'recipient', '' );
		if ( '' === trim( (string) $this->recipient ) ) {
			$this->recipient = get_option( 'admin_email' );
		}
	}

	/**
	 * Reply-To the customer so the merchant can answer quickly.
	 *
	 * @return string
	 */
	public function get_headers() {
		$headers = parent::get_headers();
		if ( $this->object && is_email( $this->object->get_billing_email() ) ) {
			$name     = trim( $this->object->get_billing_first_name() . ' ' . $this->object->get_billing_last_name() );
			$headers .= 'Reply-to: ' . ( $name ? $name . ' ' : '' ) . '<' . $this->object->get_billing_email() . ">\r\n";
		}
		return $headers;
	}

	/**
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function trigger( $order_id ) {
		$this->setup_locale();
		if ( $this->setup_order( $order_id ) && $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}
}

class VVZC_Manual_Email_Admin_New_Order extends VVZC_Manual_Admin_Email {
	public function __construct() {
		$this->id                  = 'vccp_manual_admin_new_order';
		$this->title               = __( 'VERIFIED Payments — new order awaiting payment (merchant)', 'verified-manual-transfer-checkout' );
		$this->description         = __( 'Sent to you when a customer places an order paid by Zelle, Cash App, Venmo, PayPal or Interac e-Transfer. Shows exactly what to look for in your account (amount, memo, sender) and how to confirm the payment.', 'verified-manual-transfer-checkout' );
		$this->kind                = 'admin_new';
		$this->offers_replace_core = true;
		$this->replaces_label      = __( 'New order', 'verified-manual-transfer-checkout' );
		add_action( VVZC_Manual_Emails::ACTION_PLACED . '_notification', array( $this, 'trigger' ), 10, 1 );
		parent::__construct();
		$this->init_admin_recipient();
	}

	public function get_default_subject() {
		return __( '[{site_title}] New {service} order #{order_number} — {amount} awaiting payment', 'verified-manual-transfer-checkout' );
	}

	public function get_default_heading() {
		return __( 'New {service} order — awaiting payment', 'verified-manual-transfer-checkout' );
	}

	public function get_default_intro() {
		return __( 'Order #{order_number} was placed with {service}. It is on hold and NOT paid yet. When the money arrives in your {service} account, match it using the details below and confirm it on the order.', 'verified-manual-transfer-checkout' );
	}

	public function get_default_additional_content() {
		return '';
	}
}

class VVZC_Manual_Email_Admin_Reported extends VVZC_Manual_Admin_Email {
	public function __construct() {
		$this->id          = 'vccp_manual_admin_reported';
		$this->title       = __( 'VERIFIED Payments — customer says they paid (merchant)', 'verified-manual-transfer-checkout' );
		$this->description = __( 'Sent to you when a customer taps “I sent the payment”. Check your account for the memo, then confirm the payment on the order.', 'verified-manual-transfer-checkout' );
		$this->kind        = 'admin_reported';
		add_action( VVZC_Manual_Emails::ACTION_REPORTED . '_notification', array( $this, 'trigger' ), 10, 1 );
		parent::__construct();
		$this->init_admin_recipient();
	}

	public function get_default_subject() {
		return __( '[{site_title}] Check for a {service} payment: {amount}, memo {memo} (order #{order_number})', 'verified-manual-transfer-checkout' );
	}

	public function get_default_heading() {
		return __( 'Customer says they sent a {service} payment', 'verified-manual-transfer-checkout' );
	}

	public function get_default_intro() {
		return __( 'The customer for order #{order_number} says they sent {amount} with {service}. Look for it in your account using the details below. Do not ship until you see the money.', 'verified-manual-transfer-checkout' );
	}

	public function get_default_additional_content() {
		return '';
	}
}
