<?php
/**
 * Manual payment orchestration for Zelle, Cash App, Venmo and PayPal.
 *
 * Records reconciliation details, creates a unique order memo, and places
 * orders on hold for the merchant to confirm receipt.
 *
 * Keep the existing gateway IDs and metadata keys so settings and orders
 * from the bundled manual payments feature continue to work.
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

final class VVZC_Manual_Payments {
	const ZELLE_ID    = 'vccp-manual-zelle';
	const CASH_APP_ID = 'vccp-manual-cash-app';
	const VENMO_ID    = 'vccp-manual-venmo';
	const PAYPAL_ID   = 'vccp-manual-paypal';
	const INTERAC_ID  = 'vccp-manual-interac';


	/** Hourly cron: sends due payment reminders and (optionally) expires unpaid orders. */
	const SWEEP_HOOK = 'vccp_manual_hourly_sweep';

	/** Transient that caches the "customer reported, awaiting verification" count. */
	const COUNT_TRANSIENT = 'vccp_manual_reported_count';

	/** Characters used in the random memo suffix (no 0/O, 1/I/L — easy to read aloud and retype). */
	const MEMO_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

	/**
	 * Version of the public Manual Payments API (mark_verified(), mark_unverified() and
	 * the vccp_manual_* hooks) that add-ons such as VERIFIED Auto-Match build on.
	 * Bump only when that contract changes.
	 *
	 * @since 1.1.0
	 */
	const API_VERSION = 1;

	/**
	 * Register hooks that do not depend on gateway classes being loaded.
	 *
	 * @return void
	 */
	public static function bootstrap() {
		add_action( 'plugins_loaded', array( __CLASS__, 'load_gateways' ), 12 );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::load_blocks_integration();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'load_blocks_integration' ) );
		}

		add_action( 'admin_post_vccp_manual_report_payment', array( __CLASS__, 'handle_payment_report' ) );
		add_action( 'admin_post_nopriv_vccp_manual_report_payment', array( __CLASS__, 'handle_payment_report' ) );

		add_action( 'woocommerce_thankyou_' . self::ZELLE_ID, array( __CLASS__, 'render_thankyou' ) );
		add_action( 'woocommerce_thankyou_' . self::CASH_APP_ID, array( __CLASS__, 'render_thankyou' ) );
		add_action( 'woocommerce_thankyou_' . self::VENMO_ID, array( __CLASS__, 'render_thankyou' ) );
		add_action( 'woocommerce_thankyou_' . self::PAYPAL_ID, array( __CLASS__, 'render_thankyou' ) );
		add_action( 'woocommerce_thankyou_' . self::INTERAC_ID, array( __CLASS__, 'render_thankyou' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_account_order' ) );
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'render_email_instructions' ), 20, 4 );
		add_filter( 'woocommerce_email_order_meta_fields', array( __CLASS__, 'add_email_meta_fields' ), 20, 3 );

		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'record_manual_verification_status' ), 20, 4 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_customer_assets' ), 40 );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );

		// Privacy: include/erase reconciliation data with WooCommerce's order exporter/eraser.
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( __CLASS__, 'privacy_export' ), 10, 2 );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( __CLASS__, 'privacy_erase' ) );

		// Hourly sweep: payment reminders + optional expiry of unpaid, unreported orders.
		add_action( 'init', array( __CLASS__, 'maybe_schedule_expiry' ) );
		add_action( self::SWEEP_HOOK, array( __CLASS__, 'run_hourly_sweep' ) );

		// Customer + merchant WooCommerce emails (WooCommerce → Settings → Emails).
		require_once __DIR__ . '/class-vccp-manual-emails.php';
		VVZC_Manual_Emails::bootstrap();

		if ( is_admin() ) {
			require_once __DIR__ . '/class-vccp-manual-admin.php';
			VVZC_Manual_Payments_Admin::bootstrap();
			require_once __DIR__ . '/class-vccp-manual-orders-list.php';
			VVZC_Manual_Orders_List::bootstrap();
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Configuration
	|--------------------------------------------------------------------------
	*/

	/**
	 * Single source of truth for per-service labels and defaults. Shared by the
	 * Classic gateway, the Blocks integration, emails and admin screens so the
	 * two checkout flavours can never drift apart.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return array
	 */
	public static function service( $gateway_id ) {
		if ( self::VENMO_ID === $gateway_id ) {
			return array(
				'id'             => self::VENMO_ID,
				'name'           => 'Venmo',
				'prefix'         => 'VVM',
				'field_prefix'   => 'vccp_manual_venmo',
				'sender_label'   => __( 'Your Venmo username', 'verified-manual-transfer-checkout' ),
				'sender_help'    => __( 'The @username you will pay from, so the merchant can match your payment.', 'verified-manual-transfer-checkout' ),
				'sender_error'   => __( 'Enter a valid Venmo username (5–30 letters, numbers, - or _), for example @Jane-Doe.', 'verified-manual-transfer-checkout' ),
				'recipient_help' => __( 'The Venmo @username that receives payments, for example @YourStore.', 'verified-manual-transfer-checkout' ),
				'memo_field'     => __( 'the note (“What’s this for?”)', 'verified-manual-transfer-checkout' ),
				'currency'       => 'USD',
				'app_link'       => true,
			);
		}
		if ( self::CASH_APP_ID === $gateway_id ) {
			return array(
				'id'             => self::CASH_APP_ID,
				'name'           => 'Cash App',
				'prefix'         => 'VCA',
				'field_prefix'   => 'vccp_manual_cash_app',
				'sender_label'   => __( 'Your Cash App $Cashtag', 'verified-manual-transfer-checkout' ),
				'sender_help'    => __( 'The $Cashtag you will pay from, so the merchant can match your payment.', 'verified-manual-transfer-checkout' ),
				'sender_error'   => __( 'Enter a valid Cash App $Cashtag (for example $JaneDoe).', 'verified-manual-transfer-checkout' ),
				'recipient_help' => __( 'The $Cashtag that receives payments, for example $YourStore.', 'verified-manual-transfer-checkout' ),
				'memo_field'     => __( 'the “For” note', 'verified-manual-transfer-checkout' ),
				'currency'       => 'USD',
				'app_link'       => true,
			);
		}
		if ( self::PAYPAL_ID === $gateway_id ) {
			return array(
				'id'             => self::PAYPAL_ID,
				'name'           => 'PayPal',
				'prefix'         => 'VPP',
				'field_prefix'   => 'vccp_manual_paypal',
				'sender_label'   => __( 'The PayPal email or PayPal.Me link you will pay from', 'verified-manual-transfer-checkout' ),
				'sender_help'    => __( 'The email address on the PayPal account sending payment, so the merchant can match it.', 'verified-manual-transfer-checkout' ),
				'sender_error'   => __( 'Enter the email address or PayPal.Me username of the PayPal account you are paying from.', 'verified-manual-transfer-checkout' ),
				'recipient_help' => __( 'The PayPal email address, or PayPal.Me username, that receives payments — for example payments@yourstore.com or YourStore.', 'verified-manual-transfer-checkout' ),
				'memo_field'     => __( 'the note / message to the seller', 'verified-manual-transfer-checkout' ),
				'currency'       => 'USD',
				'app_link'       => true,
			);
		}
		if ( self::INTERAC_ID === $gateway_id ) {
			return array(
				'id'             => self::INTERAC_ID,
				// Interac's French name is "Virement Interac", so the name is translatable.
				'name'           => __( 'Interac e-Transfer', 'verified-manual-transfer-checkout' ),
				'prefix'         => 'VIN',
				'field_prefix'   => 'vccp_manual_interac',
				'sender_label'   => __( 'Email or mobile number you will send the e-Transfer from', 'verified-manual-transfer-checkout' ),
				'sender_help'    => __( 'The email address or Canadian mobile number on your Interac e-Transfer profile, so the merchant can match your payment.', 'verified-manual-transfer-checkout' ),
				'sender_error'   => __( 'Enter an email address or a 10-digit Canadian mobile number.', 'verified-manual-transfer-checkout' ),
				'recipient_help' => __( 'The email address (or Canadian mobile number) that receives Interac e-Transfer payments. Register it for Autodeposit with your bank so payments go straight into your account.', 'verified-manual-transfer-checkout' ),
				'memo_field'     => __( 'the message field', 'verified-manual-transfer-checkout' ),
				'currency'       => 'CAD',
				'app_link'       => false,
			);
		}
		return array(
			'id'             => self::ZELLE_ID,
			'name'           => 'Zelle',
			'prefix'         => 'VZL',
			'field_prefix'   => 'vccp_manual_zelle',
			'sender_label'   => __( 'Zelle email or mobile number you will pay from', 'verified-manual-transfer-checkout' ),
			'sender_help'    => __( 'The email or U.S. mobile number enrolled in Zelle on the account sending payment.', 'verified-manual-transfer-checkout' ),
			'sender_error'   => __( 'Enter the email address or 10-digit U.S. mobile number enrolled in Zelle.', 'verified-manual-transfer-checkout' ),
			'recipient_help' => __( 'The email address or U.S. mobile number enrolled in Zelle on the account that receives payments.', 'verified-manual-transfer-checkout' ),
			'memo_field'     => __( 'the memo / message field', 'verified-manual-transfer-checkout' ),
			'currency'       => 'USD',
			'app_link'       => false,
		);
	}

	/**
	 * The currency a method takes payments in. Zelle, Cash App, Venmo and PayPal
	 * here are U.S. dollar services; Interac e-Transfer moves Canadian dollars.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string ISO 4217 code.
	 */
	public static function currency( $gateway_id ) {
		$service = self::service( $gateway_id );
		return $service['currency'];
	}

	/**
	 * Whether the store's checkout currency is the one this method takes.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @param string $currency   Currency to test; the store currency when omitted.
	 * @return bool
	 */
	public static function currency_ok( $gateway_id, $currency = null ) {
		if ( null === $currency ) {
			$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		}
		return self::currency( $gateway_id ) === strtoupper( (string) $currency );
	}

	/**
	 * Whether Interac payments go straight into the merchant's account (Autodeposit)
	 * rather than waiting for the merchant to answer a security question.
	 *
	 * @return bool
	 */
	public static function interac_autodeposit() {
		return 'no' !== self::setting( self::INTERAC_ID, 'autodeposit', 'yes' );
	}

	/**
	 * Length in characters (multibyte-safe when mbstring is available).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function text_length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * The security question and answer customers use when the merchant's Interac
	 * email is not registered for Autodeposit, or an empty array with Autodeposit.
	 *
	 * @return array{question:string,answer:string}|array
	 */
	public static function interac_security() {
		if ( self::interac_autodeposit() ) {
			return array();
		}
		$question = trim( (string) self::setting( self::INTERAC_ID, 'security_question', '' ) );
		$answer   = trim( (string) self::setting( self::INTERAC_ID, 'security_answer', '' ) );
		// The same rules as saving: a usable answer that the question does not give away.
		if ( '' === $question || self::text_length( $question ) > 40 || ! self::is_valid_interac_answer( $answer ) || false !== stripos( $question, $answer ) ) {
			return array();
		}
		return array(
			'question' => $question,
			'answer'   => $answer,
		);
	}

	/**
	 * The name the merchant's bank shows customers for an Autodeposit email, if the
	 * merchant entered it. Customers see it in their banking app before they send,
	 * so telling them what to expect helps them spot a wrong recipient.
	 *
	 * @return string
	 */
	public static function interac_registered_name() {
		if ( ! self::interac_autodeposit() ) {
			return '';
		}
		return trim( sanitize_text_field( (string) self::setting( self::INTERAC_ID, 'registered_name', '' ) ) );
	}

	/**
	 * Who the "VERIFIED is not affiliated with ..." line names: the company for
	 * Interac (Interac Corp.), the service name for the others.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function affiliation_name( $gateway_id ) {
		return self::INTERAC_ID === $gateway_id ? 'Interac Corp' : self::service_name( $gateway_id );
	}

	/**
	 * Trademark notice shown under Interac instructions.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string Empty for every other method.
	 */
	public static function trademark_notice( $gateway_id ) {
		if ( self::INTERAC_ID !== $gateway_id ) {
			return '';
		}
		return __( 'Interac and Interac e-Transfer are trademarks of Interac Corp.', 'verified-manual-transfer-checkout' );
	}

	/**
	 * Interac-only lines for the customer's instructions, in order: what the bank
	 * will show, and the security question when Autodeposit is off.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string[]
	 */
	public static function interac_instruction_lines( $gateway_id ) {
		if ( self::INTERAC_ID !== $gateway_id ) {
			return array();
		}
		$lines    = array();
		$security = self::interac_security();
		if ( $security ) {
			$lines[] = sprintf(
				/* translators: 1: security question, 2: security answer */
				__( 'When your bank asks for a security question, use “%1$s” with the answer %2$s. Never put the answer in the message.', 'verified-manual-transfer-checkout' ),
				$security['question'],
				$security['answer']
			);
		} elseif ( self::interac_autodeposit() ) {
			$name    = self::interac_registered_name();
			$lines[] = '' !== $name
				? sprintf( /* translators: %s: name registered for Autodeposit */ __( 'This store receives e-Transfers by Autodeposit, so there is no security question. Your bank should show the recipient as %s before you send.', 'verified-manual-transfer-checkout' ), $name )
				: __( 'This store receives e-Transfers by Autodeposit, so there is no security question.', 'verified-manual-transfer-checkout' );
		}
		return $lines;
	}

	/**
	 * An Interac security answer that every Canadian bank accepts: 6 to 23 letters or
	 * numbers, no spaces or symbols. Banks differ (3-25 characters at some), so this
	 * is the range they all allow.
	 *
	 * @param string $answer Answer.
	 * @return bool
	 */
	public static function is_valid_interac_answer( $answer ) {
		return (bool) preg_match( '/^[A-Za-z0-9]{6,23}$/', (string) $answer );
	}

	/**
	 * Interac e-Transfer recipients are an email address or a Canadian (NANP) mobile number.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_valid_interac_token( $value ) {
		// Same shape as a Zelle token: an email address, or ten digits with an optional
		// leading 1. Canadian and U.S. numbers share the North American numbering plan.
		return self::is_valid_zelle_token( $value );
	}

	/**
	 * Load the WooCommerce Payment Gateway API classes.
	 *
	 * @return void
	 */
	public static function load_gateways() {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		require_once __DIR__ . '/class-vccp-manual-gateway.php';
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register_gateways' ), 30 );
	}

	/**
	 * Register gateway class names with WooCommerce.
	 *
	 * @param array $gateways Gateway class names.
	 * @return array
	 */
	public static function register_gateways( $gateways ) {
		$gateways[] = 'VVZC_Manual_Gateway_Zelle';
		$gateways[] = 'VVZC_Manual_Gateway_Cash_App';
		$gateways[] = 'VVZC_Manual_Gateway_Venmo';
		$gateways[] = 'VVZC_Manual_Gateway_PayPal';
		$gateways[] = 'VVZC_Manual_Gateway_Interac';
		return $gateways;
	}

	/**
	 * Load Blocks-only registration after WooCommerce Blocks is ready.
	 *
	 * @return void
	 */
	public static function load_blocks_integration() {
		if ( ! class_exists( '\\Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once __DIR__ . '/class-vccp-manual-blocks.php';
	}

	/**
	 * Whether an ID belongs to one of the isolated manual gateways.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return bool
	 */
	public static function is_manual_gateway( $gateway_id ) {
		return in_array( (string) $gateway_id, self::gateway_ids(), true );
	}

	/**
	 * All manual gateway IDs.
	 *
	 * @return string[]
	 */
	public static function gateway_ids() {
		return array( self::ZELLE_ID, self::CASH_APP_ID, self::VENMO_ID, self::PAYPAL_ID, self::INTERAC_ID );
	}

	/**
	 * Human-readable service name.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function service_name( $gateway_id ) {
		$service = self::service( $gateway_id );
		return $service['name'];
	}

	/**
	 * Read saved settings without requiring a gateway instance.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return array
	 */
	public static function settings( $gateway_id ) {
		$settings = get_option( 'woocommerce_' . $gateway_id . '_settings', array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Read one saved setting with a fallback.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @param string $key        Setting key.
	 * @param mixed  $default    Default.
	 * @return mixed
	 */
	public static function setting( $gateway_id, $key, $default = '' ) {
		$settings = self::settings( $gateway_id );
		return ( isset( $settings[ $key ] ) && '' !== $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Configured receiving account, normalised for display.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function recipient( $gateway_id ) {
		$recipient = trim( (string) self::setting( $gateway_id, 'recipient', '' ) );
		if ( self::CASH_APP_ID === $gateway_id ) {
			return self::normalize_cashtag( $recipient );
		}
		if ( self::VENMO_ID === $gateway_id ) {
			return self::normalize_venmo( $recipient );
		}
		if ( self::PAYPAL_ID === $gateway_id ) {
			return self::normalize_paypal( $recipient );
		}
		return $recipient;
	}





	/*
	|--------------------------------------------------------------------------
	| Validation helpers (used by Classic, Blocks server side and admin)
	|--------------------------------------------------------------------------
	*/

	/**
	 * Normalise a $Cashtag: trim, drop spaces, ensure exactly one leading "$".
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize_cashtag( $value ) {
		$value = preg_replace( '/\s+/', '', (string) $value );
		$value = ltrim( $value, '$' );
		return '' === $value ? '' : '$' . $value;
	}

	/**
	 * Cash App $Cashtags are 1–20 letters/numbers and contain at least one letter.
	 *
	 * @param string $value Value (with or without leading $).
	 * @return bool
	 */
	public static function is_valid_cashtag( $value ) {
		return (bool) preg_match( '/^\$(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]{1,20}$/', self::normalize_cashtag( $value ) );
	}

	/**
	 * Normalise a Venmo username: trim, drop spaces, ensure exactly one leading "@".
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize_venmo( $value ) {
		$value = preg_replace( '/\s+/', '', (string) $value );
		$value = ltrim( $value, '@' );
		return '' === $value ? '' : '@' . $value;
	}

	/**
	 * Venmo usernames are 5–30 characters: letters, numbers, hyphens and underscores.
	 *
	 * @param string $value Value (with or without leading @).
	 * @return bool
	 */
	public static function is_valid_venmo( $value ) {
		return (bool) preg_match( '/^@[A-Za-z0-9_-]{5,30}$/', self::normalize_venmo( $value ) );
	}

	/**
	 * Normalise a PayPal receiving account. An email address is kept as typed; anything
	 * else is treated as a PayPal.Me username and stripped of the URL, scheme and any
	 * leading "@" so "paypal.me/YourStore", "@YourStore" and "YourStore" all agree.
	 * The Blocks checkout script mirrors this (normalizePaypal()).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize_paypal( $value ) {
		$value = trim( (string) $value );
		if ( is_email( $value ) ) {
			return $value;
		}
		$value = preg_replace( '#^https?://#i', '', $value );
		$value = preg_replace( '#^(?:www\.)?paypal\.me/#i', '', (string) $value );
		$value = preg_replace( '#^(?:www\.)?paypal\.com/paypalme/#i', '', (string) $value );
		$value = ltrim( (string) $value, '@' );
		return trim( (string) preg_replace( '#/.*$#', '', $value ) );
	}

	/**
	 * A PayPal receiving account is an email address or a PayPal.Me username.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_valid_paypal( $value ) {
		$value = self::normalize_paypal( $value );
		if ( is_email( $value ) ) {
			return true;
		}
		return (bool) preg_match( '/^[A-Za-z0-9]{1,20}$/', $value );
	}

	/**
	 * Customer instruction for PayPal payments, shown wherever payment instructions
	 * appear (order page, emails, checkout description), whatever the recipient type:
	 * pay as goods and services, not as a personal transfer. Empty for other methods.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function goods_and_services_note( $gateway_id ) {
		if ( self::PAYPAL_ID !== $gateway_id ) {
			return '';
		}
		return __( 'In PayPal, choose "Paying for an item or service", not "Friends and Family".', 'verified-manual-transfer-checkout' );
	}

	/**
	 * Whether the payment app link (and its desktop QR code) is shown for a method.
	 *
	 * Cash App and Venmo always showed the link before this setting existed, so a store
	 * that has never saved the setting keeps seeing it (missing key = "yes"). PayPal is
	 * opt-in (missing key = "no"). Zelle has no app link.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return bool
	 */
	public static function show_app_link( $gateway_id ) {
		if ( self::CASH_APP_ID === $gateway_id || self::VENMO_ID === $gateway_id ) {
			return 'no' !== self::setting( $gateway_id, 'show_app_link', 'yes' );
		}
		if ( self::PAYPAL_ID === $gateway_id ) {
			return 'yes' === self::setting( $gateway_id, 'show_app_link', 'no' );
		}
		return false;
	}

	/**
	 * True when the configured PayPal account is a PayPal.Me username rather than an
	 * email address. Only a PayPal.Me account can produce a payment link.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_paypal_me( $value ) {
		$value = self::normalize_paypal( $value );
		return '' !== $value && ! is_email( $value ) && (bool) preg_match( '/^[A-Za-z0-9]{1,20}$/', $value );
	}

	/**
	 * PayPal.Me payment URL for an order, or '' when the account cannot produce one.
	 *
	 * PayPal.Me cannot prefill a note, and the payer chooses goods-and-services or a
	 * personal transfer in PayPal's own screen - the instructions tell them which to use.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function paypal_me_url( $order ) {
		$recipient = self::recipient( self::PAYPAL_ID );
		if ( ! self::is_paypal_me( $recipient ) ) {
			return '';
		}
		if ( 'USD' !== $order->get_currency() ) {
			return '';
		}
		return 'https://www.paypal.com/paypalme/' . rawurlencode( $recipient ) . '/' . rawurlencode( (string) $order->get_total() );
	}

	/**
	 * Zelle tokens are an email address or a U.S. mobile number.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_valid_zelle_token( $value ) {
		$value = trim( (string) $value );
		if ( is_email( $value ) ) {
			return true;
		}
		$digits = preg_replace( '/\D+/', '', $value );
		if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
			$digits = substr( $digits, 1 );
		}
		return 10 === strlen( $digits ) && (bool) preg_match( '/^[0-9()+.\-\s]+$/', $value );
	}

	/**
	 * Normalise a sender/recipient identifier for display and storage.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @param string $value      Value.
	 * @return string
	 */
	public static function normalize_identifier( $gateway_id, $value ) {
		if ( self::CASH_APP_ID === $gateway_id ) {
			return self::normalize_cashtag( $value );
		}
		if ( self::VENMO_ID === $gateway_id ) {
			return self::normalize_venmo( $value );
		}
		if ( self::PAYPAL_ID === $gateway_id ) {
			return self::normalize_paypal( $value );
		}
		return trim( (string) $value );
	}

	/**
	 * Validate a sender/recipient identifier for the given service.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @param string $value      Value.
	 * @return bool
	 */
	public static function is_valid_identifier( $gateway_id, $value ) {
		if ( self::CASH_APP_ID === $gateway_id ) {
			return self::is_valid_cashtag( $value );
		}
		if ( self::VENMO_ID === $gateway_id ) {
			return self::is_valid_venmo( $value );
		}
		if ( self::PAYPAL_ID === $gateway_id ) {
			return self::is_valid_paypal( $value );
		}
		if ( self::INTERAC_ID === $gateway_id ) {
			return self::is_valid_interac_token( $value );
		}
		return self::is_valid_zelle_token( $value );
	}

	/*
	|--------------------------------------------------------------------------
	| Order helpers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Return the stored reference without creating one (safe for read-only views).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function get_reference( $order ) {
		return trim( (string) $order->get_meta( '_vccp_manual_reference', true ) );
	}

	/**
	 * Create or return the immutable reconciliation reference for an order.
	 *
	 * Format: {PREFIX}-{ORDER_ID}-{4 random chars}, e.g. VZL-1847-X7KQ.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public static function get_or_create_reference( $order ) {
		$reference = self::get_reference( $order );
		if ( '' !== $reference ) {
			return $reference;
		}

		$gateway_id = (string) $order->get_payment_method();
		$service    = self::service( $gateway_id );
		$prefix     = strtoupper( (string) self::setting( $gateway_id, 'reference_prefix', $service['prefix'] ) );
		$prefix     = substr( preg_replace( '/[^A-Z0-9]/', '', $prefix ), 0, 6 );
		if ( '' === $prefix ) {
			$prefix = $service['prefix'];
		}

		$suffix = '';
		$max    = strlen( self::MEMO_ALPHABET ) - 1;
		for ( $i = 0; $i < 4; $i++ ) {
			$suffix .= self::MEMO_ALPHABET[ wp_rand( 0, $max ) ];
		}

		$reference = sprintf( '%s-%d-%s', $prefix, (int) $order->get_id(), $suffix );

		// Never write to an order that is not in the database (e.g. the dummy order
		// WooCommerce builds for its email-preview screen) — saving it would create junk rows.
		if ( ! self::is_persisted( $order ) ) {
			return $reference;
		}

		$order->update_meta_data( '_vccp_manual_reference', $reference );
		$order->save();

		return $reference;
	}

	/**
	 * Whether the order object corresponds to a real stored order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_persisted( $order ) {
		if ( ! $order || ! $order->get_id() ) {
			return false;
		}
		$stored = wc_get_order( $order->get_id() );
		return $stored && $stored->get_order_key() === $order->get_order_key();
	}

	/**
	 * Plain numeric amount (e.g. "25.00") — what customers type into Zelle / Cash App / Venmo.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function amount_number( $order ) {
		return number_format( (float) $order->get_total(), wc_get_price_decimals(), '.', '' );
	}

	/**
	 * Human amount with currency code, entity-decoded (e.g. "$25.00 USD").
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function amount_display( $order ) {
		$price = html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
		return trim( $price ) . ' ' . $order->get_currency();
	}

	/**
	 * Cash App web link that opens the pay screen with recipient and amount filled in.
	 * Cash App does not support pre-filling the note, so the memo is still copied by the customer.
	 *
	 * @param WC_Order $order Order.
	 * @return string Empty when not applicable.
	 */
	public static function cash_app_pay_url( $order ) {
		if ( self::CASH_APP_ID !== $order->get_payment_method() ) {
			return '';
		}
		$recipient = self::recipient( self::CASH_APP_ID );
		if ( ! self::is_valid_cashtag( $recipient ) ) {
			return '';
		}
		return 'https://cash.app/' . $recipient . '/' . self::amount_number( $order );
	}

	/**
	 * "Open the app" link for the order's service, if one exists.
	 *  - Cash App: https://cash.app/$Tag/25.00 fills recipient + amount (not the note).
	 *  - Venmo: https://venmo.com/Username?txn=pay&amount=25.00&note=MEMO — widely used but
	 *    not officially documented by Venmo; treated as best-effort (customers are still
	 *    told to check the note).
	 *  - Zelle: no universal link.
	 *
	 * @param WC_Order $order Order.
	 * @return array{url:string,label:string,hint:string}|array Empty when none.
	 */
	public static function app_link( $order ) {
		$gateway_id = (string) $order->get_payment_method();
		if ( ! self::show_app_link( $gateway_id ) ) {
			return array();
		}
		if ( self::CASH_APP_ID === $gateway_id ) {
			$url = self::cash_app_pay_url( $order );
			return $url ? array(
				'url'   => $url,
				'label' => __( 'Open Cash App', 'verified-manual-transfer-checkout' ),
				'short' => __( 'Open Cash App', 'verified-manual-transfer-checkout' ),
				'hint'  => __( 'Check the amount and paste the payment memo into the note.', 'verified-manual-transfer-checkout' ),
			) : array();
		}
		if ( self::PAYPAL_ID === $gateway_id ) {
			$url = self::paypal_me_url( $order );
			return $url ? array(
				'url'   => $url,
				'label' => __( 'Open PayPal', 'verified-manual-transfer-checkout' ),
				'short' => __( 'Open PayPal', 'verified-manual-transfer-checkout' ),
				'hint'  => __( 'Choose "Paying for an item or service", check the amount, and paste the payment memo into the note.', 'verified-manual-transfer-checkout' ),
			) : array();
		}
		if ( self::VENMO_ID === $gateway_id ) {
			$recipient = self::recipient( self::VENMO_ID );
			if ( ! self::is_valid_venmo( $recipient ) ) {
				return array();
			}
			$url = add_query_arg(
				array(
					'txn'    => 'pay',
					'amount' => self::amount_number( $order ),
					'note'   => rawurlencode( self::get_or_create_reference( $order ) ),
				),
				'https://venmo.com/' . rawurlencode( ltrim( $recipient, '@' ) )
			);
			return array(
				'url'   => $url,
				'label' => __( 'Open Venmo', 'verified-manual-transfer-checkout' ),
				'short' => __( 'Open Venmo', 'verified-manual-transfer-checkout' ),
				'hint'  => __( 'Check the amount and add the payment memo if Venmo leaves it blank.', 'verified-manual-transfer-checkout' ),
			);
		}
		return array();
	}

	/**
	 * Whether the order still expects the customer to send money.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_awaiting_payment( $order ) {
		return ! $order->is_paid() && $order->has_status( array( 'on-hold', 'pending' ) );
	}

	/**
	 * Clear the cached admin count after any state change.
	 *
	 * @return void
	 */
	public static function flush_counts() {
		delete_transient( self::COUNT_TRANSIENT );
	}

	/*
	|--------------------------------------------------------------------------
	| Customer-facing pages
	|--------------------------------------------------------------------------
	*/

	/**
	 * Show the customer panel on the order-received page.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function render_thankyou( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::render_customer_panel( $order );
		}
	}

	/**
	 * Show the customer panel in My Account > View order (and on order-received when
	 * a theme omits the gateway-specific thank-you hook).
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public static function render_account_order( $order ) {
		if ( is_object( $order ) && self::is_manual_gateway( $order->get_payment_method() ) ) {
			self::render_customer_panel( $order );
		}
	}

	/**
	 * Render payment directions and the post-payment report form once per order.
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	private static function render_customer_panel( $order ) {
		static $rendered = array();
		$order_id        = (int) $order->get_id();
		if ( isset( $rendered[ $order_id ] ) || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return;
		}
		$rendered[ $order_id ] = true;

		$gateway_id = (string) $order->get_payment_method();
		$service    = self::service_name( $gateway_id );
		$svc        = self::service( $gateway_id );
		$state      = (string) $order->get_meta( '_vccp_manual_payment_state', true );

		// Paid: short confirmation only.
		if ( $order->is_paid() ) {
			?>
			<section class="vccp-manual-payment-panel is-paid">
				<h2><?php echo esc_html( sprintf( /* translators: %s: Zelle, Cash App or Venmo */ __( '%s payment received', 'verified-manual-transfer-checkout' ), $service ) ); ?></h2>
				<p><?php echo esc_html__( 'The merchant has confirmed receipt of your payment. Thank you!', 'verified-manual-transfer-checkout' ); ?></p>
			</section>
			<?php
			return;
		}

		// Cancelled / failed / refunded: never show where to send money.
		if ( ! self::is_awaiting_payment( $order ) ) {
			?>
			<section class="vccp-manual-payment-panel is-closed">
				<h2><?php echo esc_html__( 'This order is not awaiting payment', 'verified-manual-transfer-checkout' ); ?></h2>
				<p><?php echo esc_html( sprintf( /* translators: %s: order status */ __( 'Order status: %s. Please do not send a payment for this order. Contact the store if you believe this is a mistake.', 'verified-manual-transfer-checkout' ), wc_get_order_status_name( $order->get_status() ) ) ); ?></p>
			</section>
			<?php
			return;
		}

		$recipient = self::recipient( $gateway_id );
		$reference = self::get_or_create_reference( $order );
		$window    = absint( self::setting( $gateway_id, 'payment_window', 24 ) );
		$amount    = self::amount_display( $order );
		$amount_n  = self::amount_number( $order );
		$app       = self::app_link( $order );
		$instr     = (string) self::setting( $gateway_id, 'instructions', '' );

		if ( isset( $_GET['vccp_manual_reported'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['vccp_manual_reported'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wc_print_notice( esc_html__( 'Thanks — we let the merchant know you sent the payment. Your order stays on hold until they confirm it arrived.', 'verified-manual-transfer-checkout' ), 'success' );
		}
		?>
		<section class="vccp-manual-payment-panel" aria-labelledby="vccp-manual-heading-<?php echo esc_attr( $order_id ); ?>">
			<h2 id="vccp-manual-heading-<?php echo esc_attr( $order_id ); ?>">
				<?php
				echo esc_html(
					'reported' === $state
						? sprintf( /* translators: %s: Zelle, Cash App or Venmo */ __( 'Your %s payment is being verified', 'verified-manual-transfer-checkout' ), $service )
						: sprintf( /* translators: %s: Zelle, Cash App or Venmo */ __( 'Complete your %s payment', 'verified-manual-transfer-checkout' ), $service )
				);
				?>
			</h2>

			<?php if ( 'reported' === $state ) : ?>
				<p class="vccp-manual-status is-reported"><?php echo esc_html__( 'You reported this payment as sent. The merchant will confirm once it arrives — no further action is needed.', 'verified-manual-transfer-checkout' ); ?></p>
			<?php else : ?>
				<p class="vccp-manual-status"><?php echo esc_html__( 'Your order is reserved but not yet paid. Send the exact amount below and put the payment memo in the note so we can match it to your order.', 'verified-manual-transfer-checkout' ); ?></p>
			<?php endif; ?>

			<dl class="vccp-manual-payment-details">
				<div>
					<dt><?php echo esc_html__( 'Send to', 'verified-manual-transfer-checkout' ); ?></dt>
					<dd>
						<span class="vccp-manual-value"><code><?php echo esc_html( $recipient ); ?></code> <small><?php echo esc_html( $service ); ?></small></span>
						<?php self::render_copy_button( $recipient, __( 'Copy recipient', 'verified-manual-transfer-checkout' ) ); ?>
					</dd>
				</div>
				<div>
					<dt><?php echo esc_html__( 'Exact amount', 'verified-manual-transfer-checkout' ); ?></dt>
					<dd>
						<span class="vccp-manual-value"><code><?php echo esc_html( $amount ); ?></code></span>
						<?php self::render_copy_button( $amount_n, __( 'Copy amount', 'verified-manual-transfer-checkout' ) ); ?>
					</dd>
				</div>
				<div class="is-memo">
					<dt><?php echo esc_html__( 'Payment memo', 'verified-manual-transfer-checkout' ); ?></dt>
					<dd>
						<span class="vccp-manual-value"><code><?php echo esc_html( $reference ); ?></code></span>
						<?php self::render_copy_button( $reference, __( 'Copy memo', 'verified-manual-transfer-checkout' ) ); ?>
					</dd>
				</div>
				<?php $vvzc_security = self::INTERAC_ID === $gateway_id ? self::interac_security() : array(); ?>
				<?php if ( $vvzc_security && 'reported' !== $state ) : ?>
				<div>
					<dt><?php echo esc_html__( 'Security question', 'verified-manual-transfer-checkout' ); ?></dt>
					<dd><span class="vccp-manual-value"><?php echo esc_html( $vvzc_security['question'] ); ?></span></dd>
				</div>
				<div>
					<dt><?php echo esc_html__( 'Security answer', 'verified-manual-transfer-checkout' ); ?></dt>
					<dd>
						<span class="vccp-manual-value"><code><?php echo esc_html( $vvzc_security['answer'] ); ?></code></span>
						<?php self::render_copy_button( $vvzc_security['answer'], __( 'Copy answer', 'verified-manual-transfer-checkout' ) ); ?>
					</dd>
				</div>
				<?php endif; ?>
			</dl>

			<?php if ( 'reported' !== $state ) : ?>
				<ol class="vccp-manual-steps">
					<?php if ( self::ZELLE_ID === $gateway_id ) : ?>
					<li><?php echo esc_html( sprintf( /* translators: 1: amount, 2: recipient */ __( 'Open your banking app, choose Zelle, and send %1$s to %2$s.', 'verified-manual-transfer-checkout' ), $amount, $recipient ) ); ?></li>
					<?php elseif ( self::PAYPAL_ID === $gateway_id ) : ?>
					<li><?php echo esc_html( sprintf( /* translators: 1: amount, 2: recipient */ __( 'Open PayPal and send %1$s to %2$s, choosing “Paying for an item or service”.', 'verified-manual-transfer-checkout' ), $amount, $recipient ) ); ?></li>
					<?php elseif ( self::INTERAC_ID === $gateway_id ) : ?>
					<li><?php echo esc_html( sprintf( /* translators: 1: amount, 2: recipient */ __( 'Sign in to your bank’s app or online banking, choose Interac e-Transfer, and send %1$s to %2$s.', 'verified-manual-transfer-checkout' ), $amount, $recipient ) ); ?></li>
					<?php else : ?>
					<li><?php echo esc_html( sprintf( /* translators: 1: service, 2: amount, 3: recipient */ __( 'Open %1$s and send %2$s to %3$s.', 'verified-manual-transfer-checkout' ), $service, $amount, $recipient ) ); ?></li>
					<?php endif; ?>
					<li><?php echo esc_html( sprintf( /* translators: 1: memo, 2: memo field name */ __( 'Paste %1$s into %2$s. Without it, your payment may be delayed.', 'verified-manual-transfer-checkout' ), $reference, $svc['memo_field'] ) ); ?></li>
					<?php foreach ( self::interac_instruction_lines( $gateway_id ) as $vvzc_line ) : ?>
					<li><?php echo esc_html( $vvzc_line ); ?></li>
					<?php endforeach; ?>
					<li><?php echo esc_html__( 'Come back here and tap “I sent the payment”.', 'verified-manual-transfer-checkout' ); ?></li>
				</ol>
				<?php if ( $app ) : ?>
					<p class="vccp-manual-open-app">
						<a class="button wp-element-button vccp-manual-open-app-button" href="<?php echo esc_url( $app['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $app['label'] ); ?></a>
						<small><?php echo esc_html( $app['hint'] ); ?></small>
					</p>
					<?php
					wp_enqueue_script(
						'vvzc-qrcode-generator',
						plugin_dir_url( VVZC_PLUGIN_FILE ) . 'assets/js/vendor/qrcode-generator.js',
						array(),
						'1.4.4',
						true
					);
					wp_enqueue_script(
						'vvzc-payment-qr',
						plugin_dir_url( VVZC_PLUGIN_FILE ) . 'assets/js/vvzc-payment-qr.js',
						array( 'vvzc-qrcode-generator' ),
						VVZC_PLUGIN_VERSION,
						true
					);
					?>
					<div class="vccp-manual-qr" data-vvzc-qr-url="<?php echo esc_url( $app['url'] ); ?>">
						<div class="vccp-manual-qr-code" role="img" aria-label="<?php echo esc_attr__( 'Phone-scannable payment link', 'verified-manual-transfer-checkout' ); ?>"></div>
						<p><?php echo esc_html( sprintf( /* translators: %s: Cash App or Venmo */ __( 'Scan with your phone camera to open %s. Check the recipient, amount and memo before sending.', 'verified-manual-transfer-checkout' ), $service ) ); ?></p>
					</div>
				<?php endif; ?>
				<?php if ( $window > 0 ) : ?>
					<p class="vccp-manual-payment-window">
						<?php
						$deadline = $order->get_date_created() ? $order->get_date_created()->getTimestamp() + ( $window * HOUR_IN_SECONDS ) : 0;
						echo esc_html(
							$deadline
								? sprintf( /* translators: %s: date and time */ __( 'Please send payment by %s.', 'verified-manual-transfer-checkout' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $deadline ) )
								: sprintf( _n( 'Please send payment within %d hour.', 'Please send payment within %d hours.', $window, 'verified-manual-transfer-checkout' ), $window )
						);
						if ( 'yes' === self::setting( $gateway_id, 'auto_cancel', 'no' ) ) {
							echo ' ' . esc_html__( 'Unpaid orders are cancelled after this time.', 'verified-manual-transfer-checkout' );
						}
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( '' !== trim( $instr ) ) : ?>
				<div class="vccp-manual-custom-instructions"><?php echo wp_kses_post( wpautop( $instr ) ); ?></div>
			<?php endif; ?>

			<?php
			if ( 'reported' !== $state ) {
				self::render_report_form( $order );
			}
			?>

			<p class="vccp-manual-disclaimer">
				<?php echo esc_html( sprintf( /* translators: %s: Zelle, Cash App or Venmo */ __( 'This is a manual payment directly to the merchant. VERIFIED provides checkout software only and does not process, receive, hold, transmit, or verify this payment. VERIFIED is not affiliated with %s.', 'verified-manual-transfer-checkout' ), self::affiliation_name( $gateway_id ) ) ); ?>
				<?php echo esc_html( self::trademark_notice( $gateway_id ) ); ?>
			</p>
		</section>
		<?php
	}

	/**
	 * Render an accessible copy button. The copied text comes from data-copy-value,
	 * so we can show "$25.00 USD" but copy "25.00".
	 *
	 * @param string $value Text to copy.
	 * @param string $label Accessible label.
	 * @return void
	 */
	private static function render_copy_button( $value, $label ) {
		?>
		<button type="button" class="button vccp-manual-copy" data-vccp-copy-value="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" data-copy-label="<?php echo esc_attr__( 'Copy', 'verified-manual-transfer-checkout' ); ?>" data-copied-label="<?php echo esc_attr__( 'Copied', 'verified-manual-transfer-checkout' ); ?>"><?php echo esc_html__( 'Copy', 'verified-manual-transfer-checkout' ); ?></button>
		<?php
	}

	/**
	 * Render the customer report form after the order exists.
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	private static function render_report_form( $order ) {
		$id = (int) $order->get_id();
		?>
		<form class="vccp-manual-report-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h3><?php echo esc_html__( 'Already sent it?', 'verified-manual-transfer-checkout' ); ?></h3>
			<p><?php echo esc_html__( 'Let the merchant know so they can look for it. This does not mark the order as paid — the merchant confirms that.', 'verified-manual-transfer-checkout' ); ?></p>
			<p class="form-row form-row-wide">
				<label for="vccp-manual-transaction-reference-<?php echo esc_attr( $id ); ?>"><?php echo esc_html__( 'Confirmation number from your app (optional)', 'verified-manual-transfer-checkout' ); ?></label>
				<input type="text" class="input-text" maxlength="100" id="vccp-manual-transaction-reference-<?php echo esc_attr( $id ); ?>" name="transaction_reference" autocomplete="off" />
			</p>
			<p class="form-row form-row-wide vccp-manual-confirm-row">
				<label><input type="checkbox" name="sent_confirm" value="yes" required /> <span><?php echo esc_html__( 'I sent the exact amount to the recipient above and included the payment memo.', 'verified-manual-transfer-checkout' ); ?></span></label>
			</p>
			<input type="hidden" name="action" value="vccp_manual_report_payment" />
			<input type="hidden" name="order_id" value="<?php echo esc_attr( $id ); ?>" />
			<input type="hidden" name="order_key" value="<?php echo esc_attr( $order->get_order_key() ); ?>" />
			<?php wp_nonce_field( 'vccp_manual_report_' . $id, 'vccp_manual_nonce' ); ?>
			<button type="submit" class="button alt wp-element-button"><?php echo esc_html__( 'I sent the payment', 'verified-manual-transfer-checkout' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Accept a customer report while keeping the order unpaid/on hold.
	 *
	 * Authorisation is the WooCommerce order key (unguessable, per order);
	 * the nonce is CSRF protection.
	 *
	 * @return void
	 */
	public static function handle_payment_report() {
		$order_id  = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order     = $order_id ? wc_get_order( $order_id ) : false;
		$nonce     = isset( $_POST['vccp_manual_nonce'] ) && is_scalar( $_POST['vccp_manual_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['vccp_manual_nonce'] ) ) : '';
		$order_key = isset( $_POST['order_key'] ) && is_scalar( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';

		if ( ! $order || ! wp_verify_nonce( $nonce, 'vccp_manual_report_' . $order_id ) ) {
			wp_die( esc_html__( 'This payment report form has expired. Please go back, refresh the page, and try again.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 403, 'back_link' => true ) );
		}
		if ( ! hash_equals( (string) $order->get_order_key(), (string) $order_key ) || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			wp_die( esc_html__( 'You are not authorized to update this order.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 403 ) );
		}
		if ( $order->is_paid() ) {
			self::redirect_to_order( $order, 'already-paid' );
		}
		if ( 'reported' === $order->get_meta( '_vccp_manual_payment_state', true ) ) {
			self::redirect_to_order( $order, 'reported' );
		}
		if ( ! $order->has_status( array( 'on-hold', 'pending' ) ) ) {
			wp_die( esc_html__( 'This order is not currently eligible for a payment report.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		if ( empty( $_POST['sent_confirm'] ) || ! is_scalar( $_POST['sent_confirm'] ) || 'yes' !== sanitize_text_field( wp_unslash( $_POST['sent_confirm'] ) ) ) {
			wp_die( esc_html__( 'Please tick the box to confirm that the payment was sent.', 'verified-manual-transfer-checkout' ), '', array( 'response' => 400, 'back_link' => true ) );
		}

		$transaction_reference = isset( $_POST['transaction_reference'] ) && is_scalar( $_POST['transaction_reference'] ) ? sanitize_text_field( wp_unslash( $_POST['transaction_reference'] ) ) : '';
		$transaction_reference = function_exists( 'mb_substr' ) ? mb_substr( $transaction_reference, 0, 100 ) : substr( $transaction_reference, 0, 100 );

		$order->update_meta_data( '_vccp_manual_payment_state', 'reported' );
		$order->update_meta_data( '_vccp_manual_reported_at', time() );
		$order->update_meta_data( '_vccp_manual_customer_transaction_reference', $transaction_reference );
		$note = __( 'Customer reported the manual payment as sent. Merchant verification is still required.', 'verified-manual-transfer-checkout' );
		if ( '' !== $transaction_reference ) {
			$note .= ' ' . sprintf( /* translators: %s: reference */ __( 'Customer-provided reference: %s', 'verified-manual-transfer-checkout' ), $transaction_reference );
		}
		$order->add_order_note( $note );
		$order->save();
		self::flush_counts();

		do_action( VVZC_Manual_Emails::ACTION_REPORTED, $order->get_id() ); // Merchant email (WooCommerce → Settings → Emails).
		do_action( 'vccp_manual_payment_reported', $order, $transaction_reference );

		self::redirect_to_order( $order, 'reported' );
	}

	/**
	 * Redirect back to a safe WooCommerce order URL.
	 *
	 * @param WC_Order $order  Order object.
	 * @param string   $result Result marker.
	 * @return void
	 */
	private static function redirect_to_order( $order, $result ) {
		$url = $order->get_checkout_order_received_url();
		if ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) {
			$url = $order->get_view_order_url();
		}
		if ( 'reported' === $result ) {
			$url = add_query_arg( 'vccp_manual_reported', '1', $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/*
	|--------------------------------------------------------------------------
	| Emails
	|--------------------------------------------------------------------------
	*/

	/**
	 * Add payment instructions to WooCommerce emails while the order awaits payment.
	 *
	 * @param WC_Order $order         Order object.
	 * @param bool     $sent_to_admin Whether the email is for an admin.
	 * @param bool     $plain_text    Whether this is plain text.
	 * @param WC_Email $email         Email object.
	 * @return void
	 */
	public static function render_email_instructions( $order, $sent_to_admin, $plain_text, $email = null ) {
		// Our own manual-payment emails already contain a richer version of this block.
		if ( is_object( $email ) && isset( $email->id ) && 0 === strpos( (string) $email->id, 'vccp_manual_' ) ) {
			return;
		}
		if ( ! is_object( $order ) || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return;
		}
		if ( ! self::is_awaiting_payment( $order ) ) {
			return;
		}

		$gateway_id = (string) $order->get_payment_method();
		$service    = self::service_name( $gateway_id );
		$svc        = self::service( $gateway_id );
		$recipient  = self::recipient( $gateway_id );
		$reference  = self::get_or_create_reference( $order );
		$amount     = self::amount_display( $order );
		$app        = self::app_link( $order );
		$goods_note = self::goods_and_services_note( $gateway_id );

		if ( $sent_to_admin ) {
			$line = sprintf(
				/* translators: 1: service 2: amount 3: memo */
				__( 'Awaiting manual %1$s payment of %2$s with memo %3$s. Do not fulfill until you confirm cleared funds.', 'verified-manual-transfer-checkout' ),
				$service,
				$amount,
				$reference
			);
			if ( $plain_text ) {
				echo "\n" . wp_kses( wp_strip_all_tags( $line ), array() ) . "\n\n";
			} else {
				echo '<p><strong>' . esc_html( $line ) . '</strong></p>';
			}
			return;
		}

		if ( $plain_text ) {
			echo wp_kses( "\n" . wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'How to pay with %s', 'verified-manual-transfer-checkout' ), $service ) ) . "\n", array() );
			echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Send to: %s', 'verified-manual-transfer-checkout' ), $recipient ) ) . "\n", array() );
			echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Exact amount: %s', 'verified-manual-transfer-checkout' ), $amount ) ) . "\n", array() );
			echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %1$s, %2$s: order, payment or service details filled in at runtime */ __( 'Payment memo (paste into %1$s): %2$s', 'verified-manual-transfer-checkout' ), $svc['memo_field'], $reference ) ) . "\n", array() );
			if ( '' !== $goods_note ) {
				echo wp_kses( wp_strip_all_tags( $goods_note ) . "\n", array() );
			}
			foreach ( self::interac_instruction_lines( $gateway_id ) as $line ) {
				echo wp_kses( wp_strip_all_tags( $line ) . "\n", array() );
			}
			if ( $app ) {
				echo wp_kses( wp_strip_all_tags( $app['short'] . ': ' . esc_url_raw( $app['url'] ) ) . "\n", array() );
			}
			echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'After paying, tell us here: %s', 'verified-manual-transfer-checkout' ), esc_url_raw( $order->get_checkout_order_received_url() ) ) ) . "\n", array() );
			echo wp_kses( wp_strip_all_tags( __( 'Your order stays on hold until the merchant confirms the payment arrived.', 'verified-manual-transfer-checkout' ) ) . "\n\n", array() );
			return;
		}

		$td = 'padding:6px 12px 6px 0;vertical-align:top;';
		?>
		<h2><?php echo esc_html( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'How to pay with %s', 'verified-manual-transfer-checkout' ), $service ) ); ?></h2>
		<table cellspacing="0" cellpadding="0" style="margin:0 0 16px;border:0;">
			<tr><th style="<?php echo esc_attr( $td ); ?>text-align:left;"><?php echo esc_html__( 'Send to', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $td ); ?>"><strong><?php echo esc_html( $recipient ); ?></strong></td></tr>
			<tr><th style="<?php echo esc_attr( $td ); ?>text-align:left;"><?php echo esc_html__( 'Exact amount', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $td ); ?>"><strong><?php echo esc_html( $amount ); ?></strong></td></tr>
			<tr><th style="<?php echo esc_attr( $td ); ?>text-align:left;"><?php echo esc_html__( 'Payment memo', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $td ); ?>"><strong style="font-family:monospace;font-size:1.1em;"><?php echo esc_html( $reference ); ?></strong><br /><small><?php echo esc_html( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Paste this into %s.', 'verified-manual-transfer-checkout' ), $svc['memo_field'] ) ); ?></small></td></tr>
		</table>
		<?php if ( '' !== $goods_note ) : ?>
			<p><strong><?php echo esc_html( $goods_note ); ?></strong></p>
		<?php endif; ?>
		<?php foreach ( self::interac_instruction_lines( $gateway_id ) as $line ) : ?>
			<p><?php echo esc_html( $line ); ?></p>
		<?php endforeach; ?>
		<p>
			<?php if ( $app ) : ?>
				<a href="<?php echo esc_url( $app['url'] ); ?>"><?php echo esc_html( $app['label'] ); ?></a> &middot;
			<?php endif; ?>
			<a href="<?php echo esc_url( $order->get_checkout_order_received_url() ); ?>"><?php echo esc_html__( 'Tell us once you have paid', 'verified-manual-transfer-checkout' ); ?></a>
		</p>
		<p><?php echo esc_html__( 'Your order stays on hold until the merchant confirms the payment arrived.', 'verified-manual-transfer-checkout' ); ?></p>
		<p><small><?php echo esc_html( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'VERIFIED provides checkout software only and does not process, receive, hold, transmit, or verify this payment. VERIFIED is not affiliated with %s.', 'verified-manual-transfer-checkout' ), self::affiliation_name( $gateway_id ) ) ); ?> <?php echo esc_html( self::trademark_notice( $gateway_id ) ); ?></small></p>
		<?php
	}

	/**
	 * Add reconciliation data to order emails.
	 *
	 * @param array    $fields        Existing email fields.
	 * @param bool     $sent_to_admin Whether sent to admin.
	 * @param WC_Order $order         Order object.
	 * @return array
	 */
	public static function add_email_meta_fields( $fields, $sent_to_admin, $order ) {
		if ( ! is_object( $order ) || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return $fields;
		}
		$fields['vccp_manual_payer_name'] = array(
			'label' => __( 'Paying from (name)', 'verified-manual-transfer-checkout' ),
			'value' => (string) $order->get_meta( '_vccp_manual_payer_name', true ),
		);
		$sender = (string) $order->get_meta( '_vccp_manual_sender_identifier', true );
		if ( '' !== $sender ) {
			$fields['vccp_manual_sender_identifier'] = array(
				'label' => __( 'Paying from (account)', 'verified-manual-transfer-checkout' ),
				'value' => $sender,
			);
		}
		if ( $sent_to_admin ) {
			$state  = (string) $order->get_meta( '_vccp_manual_payment_state', true );
			$labels = array(
				'awaiting' => __( 'Awaiting customer payment', 'verified-manual-transfer-checkout' ),
				'reported' => __( 'Customer reported sent — verify manually', 'verified-manual-transfer-checkout' ),
				'verified' => __( 'Verified by merchant', 'verified-manual-transfer-checkout' ),
			);
			$fields['vccp_manual_state'] = array(
				'label' => __( 'Manual verification', 'verified-manual-transfer-checkout' ),
				'value' => isset( $labels[ $state ] ) ? $labels[ $state ] : $labels['awaiting'],
			);
		}
		return $fields;
	}

	/*
	|--------------------------------------------------------------------------
	| Status bookkeeping
	|--------------------------------------------------------------------------
	*/

	/**
	 * Public API: mark a manual (Zelle / Cash App / Venmo) order as paid.
	 *
	 * Used by the "Confirm payment received" actions and by add-ons (VERIFIED Auto-Match).
	 * It never runs on its own: something must call it.
	 *
	 * @since 1.1.0
	 *
	 * @param WC_Order $order Order.
	 * @param array    $args {
	 *     @type string $merchant_reference Transaction ID from the receiving account (optional).
	 *     @type int    $verified_by        User ID that confirmed (0 = automated; default current user).
	 *     @type string $source             manual | auto-match | other add-on key. Default manual.
	 *     @type string $note               Order note. Default: the standard "confirmed by" note.
	 * }
	 * @return bool True when the order was marked paid.
	 */
	public static function mark_verified( $order, array $args = array() ) {
		if ( ! $order instanceof WC_Order || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return false;
		}
		// A merchant click and an add-on can confirm the same order at the same moment:
		// take a per-order lock and re-read the order, so only the first one confirms.
		$lock = self::lock_order( $order->get_id() );
		if ( 'busy' === $lock['state'] ) {
			return false; // Someone else is changing this order right now: no change, try again.
		}
		try {
			// Re-read and re-check everything after waiting for the lock.
			$order = self::fresh_order( $order );
			if ( ! $order || ! self::is_manual_gateway( $order->get_payment_method() ) || $order->is_paid() || ! $order->has_status( array( 'on-hold', 'pending' ) ) ) {
				return false;
			}
			return self::mark_verified_locked( $order, $args );
		} finally {
			self::unlock_order( $lock );
		}
	}

	/**
	 * @param WC_Order $order Order (lock held).
	 * @param array    $args  Args.
	 * @return bool
	 */
	private static function mark_verified_locked( WC_Order $order, array $args ) {
		$args   = wp_parse_args(
			$args,
			array(
				'merchant_reference' => '',
				'verified_by'        => get_current_user_id(),
				'source'             => 'manual',
				'note'               => '',
			)
		);
		$source = sanitize_key( (string) $args['source'] );
		$source = '' !== $source ? $source : 'manual';
		$ref    = substr( sanitize_text_field( (string) $args['merchant_reference'] ), 0, 100 );

		if ( '' !== $ref ) {
			$order->update_meta_data( '_vccp_manual_merchant_transaction_reference', $ref );
		}
		// Mark verified BEFORE payment_complete() so the status-change hook does not log
		// this as a "status dropdown" verification.
		$order->update_meta_data( '_vccp_manual_payment_state', 'verified' );
		$order->update_meta_data( '_vccp_manual_verified_at', time() );
		$order->update_meta_data( '_vccp_manual_verified_by', absint( $args['verified_by'] ) );
		$order->update_meta_data( '_vccp_manual_verified_source', $source );
		$order->save();

		$note = (string) $args['note'];
		if ( '' === $note ) {
			$user = absint( $args['verified_by'] ) ? get_userdata( absint( $args['verified_by'] ) ) : false;
			$note = sprintf(
				/* translators: 1: user, 2: reference */
				__( 'Manual payment receipt confirmed by %1$s after checking the receiving account.%2$s', 'verified-manual-transfer-checkout' ),
				$user && $user->exists() ? $user->display_name : __( 'an administrator', 'verified-manual-transfer-checkout' ),
				'' !== $ref ? ' ' . sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Transaction ID: %s.', 'verified-manual-transfer-checkout' ), $ref ) : ''
			);
		}
		$order->add_order_note( $note );
		if ( ! $order->payment_complete( $ref ) || ! $order->is_paid() ) {
			return false;
		}
		self::flush_counts();

		/**
		 * A manual payment was confirmed.
		 *
		 * @param WC_Order $order     Order.
		 * @param string   $reference Merchant transaction reference ('' if none).
		 * @param string   $source    manual | auto-match | status-change | add-on key.
		 */
		do_action( 'vccp_manual_payment_verified', $order, $ref, $source );
		return true;
	}

	/**
	 * Public API: undo a confirmation (returns the order to On hold, awaiting payment).
	 *
	 * @since 1.1.0
	 *
	 * @param WC_Order $order Order.
	 * @param array    $args { @type string $note Order note; @type string $source Who undid it. }
	 * @return bool
	 */
	public static function mark_unverified( $order, array $args = array() ) {
		if ( ! $order instanceof WC_Order || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return false;
		}
		$lock = self::lock_order( $order->get_id() );
		if ( 'busy' === $lock['state'] ) {
			return false;
		}
		try {
			$order = self::fresh_order( $order );
			if ( ! $order || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
				return false;
			}
			return self::mark_unverified_locked( $order, $args );
		} finally {
			self::unlock_order( $lock );
		}
	}

	/**
	 * @param WC_Order $order Order (lock held).
	 * @param array    $args  Args.
	 * @return bool
	 */
	private static function mark_unverified_locked( WC_Order $order, array $args ) {
		// Only a confirmed, currently paid order can be returned to On hold. Refunded,
		// cancelled, failed or never-confirmed orders are left exactly as they are.
		if ( 'verified' !== $order->get_meta( '_vccp_manual_payment_state', true ) || ! $order->is_paid() || ! $order->has_status( array( 'processing', 'completed' ) ) ) {
			return false;
		}
		$args = wp_parse_args( $args, array( 'note' => '', 'source' => 'manual' ) );
		// The order is no longer paid: clear WooCommerce's paid date and transaction ID.
		// The previous values stay in the order note for the audit trail; stock is not
		// changed (On hold keeps it reserved).
		$old_txn  = (string) $order->get_transaction_id();
		$old_paid = $order->get_date_paid();
		$order->set_transaction_id( '' );
		$order->set_date_paid( null );
		$order->update_meta_data( '_vccp_manual_payment_state', 'awaiting' );
		$order->delete_meta_data( '_vccp_manual_merchant_transaction_reference' );
		$order->delete_meta_data( '_vccp_manual_verified_at' );
		$order->delete_meta_data( '_vccp_manual_verified_by' );
		$order->delete_meta_data( '_vccp_manual_verified_source' );
		$order->save();
		$note = '' !== (string) $args['note'] ? (string) $args['note'] : __( 'Manual payment confirmation undone. The order is waiting for payment again.', 'verified-manual-transfer-checkout' );
		if ( '' !== $old_txn || $old_paid ) {
			/* translators: 1: transaction ID, 2: date */
			$note .= ' ' . sprintf( __( '(Previously recorded: transaction ID %1$s, paid %2$s.)', 'verified-manual-transfer-checkout' ), '' !== $old_txn ? $old_txn : '-', $old_paid ? $old_paid->date_i18n( 'Y-m-d H:i' ) : '-' );
		}
		$order->update_status( 'on-hold', $note );
		self::flush_counts();
		do_action( 'vccp_manual_payment_unverified', $order, sanitize_key( (string) $args['source'] ) );
		return true;
	}

	/**
	 * Per-order lock for confirm/undo, with three outcomes:
	 *  - acquired:    MySQL/MariaDB GET_LOCK, held by this connection and released
	 *                 automatically if the request dies;
	 *  - busy:        another request holds it for more than 10 seconds; the caller
	 *                 makes no change and returns false (retry later);
	 *  - unsupported: the database has no GET_LOCK (e.g. SQLite test installs); the
	 *                 caller proceeds and relies on re-reading the order.
	 *
	 * @param int $order_id Order ID.
	 * @return array{state:string,name:string}
	 */
	private static function lock_order( $order_id ) {
		global $wpdb;
		$name     = 'vccp_mv_' . substr( md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $wpdb->prefix . '|' . (int) $order_id ), 0, 40 );
		$suppress = $wpdb->suppress_errors( true );
		$got      = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 10 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks use this database connection and cannot be cached.
		$wpdb->suppress_errors( $suppress );
		if ( '1' === (string) $got ) {
			return array( 'state' => 'acquired', 'name' => $name );
		}
		return array( 'state' => self::is_sqlite() ? 'unsupported' : 'busy', 'name' => '' );
	}

	/**
	 * @return bool
	 */
	private static function is_sqlite() {
		return ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) || class_exists( 'WP_SQLite_DB', false ) || class_exists( 'WP_SQLite_Driver', false );
	}

	/**
	 * @param array $lock From lock_order().
	 * @return void
	 */
	private static function unlock_order( array $lock ) {
		global $wpdb;
		if ( 'acquired' === $lock['state'] && '' !== $lock['name'] ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock['name'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the lock on this database connection.
		}
	}

	/**
	 * The order as currently saved (not a copy loaded earlier in this request).
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order|false
	 */
	private static function fresh_order( WC_Order $order ) {
		$id = $order->get_id();
		if ( class_exists( 'Automattic\\WooCommerce\\Caches\\OrderCache' ) && function_exists( 'wc_get_container' ) ) {
			try {
				wc_get_container()->get( 'Automattic\\WooCommerce\\Caches\\OrderCache' )->remove( $id );
			} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Cache not available: fall through to a normal load.
			}
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'orders' );
		return wc_get_order( $id );
	}

	/**
	 * Keep the manual state in sync when a merchant changes the order status directly
	 * (e.g. the status dropdown or bulk actions) instead of using the Confirm button.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $old      Old status.
	 * @param string   $new      New status.
	 * @param WC_Order $order    Order object.
	 * @return void
	 */
	public static function record_manual_verification_status( $order_id, $old, $new, $order ) {
		unset( $order_id );
		if ( ! is_object( $order ) || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return;
		}
		self::flush_counts();

		$paid_statuses = wc_get_is_paid_statuses();
		if ( in_array( $new, $paid_statuses, true ) && ! in_array( $old, $paid_statuses, true ) && 'verified' !== $order->get_meta( '_vccp_manual_payment_state', true ) ) {
			$user_id = get_current_user_id();
			$order->update_meta_data( '_vccp_manual_payment_state', 'verified' );
			$order->update_meta_data( '_vccp_manual_verified_at', time() );
			$order->update_meta_data( '_vccp_manual_verified_source', 'status-change' );
			if ( $user_id ) {
				$order->update_meta_data( '_vccp_manual_verified_by', $user_id );
			}
			$order->save_meta_data();
			$user = $user_id ? get_userdata( $user_id ) : false;
			$order->add_order_note(
				sprintf(
					/* translators: %s: user display name or "system" */
					__( 'Manual payment marked as received by changing the order status (by %s) rather than the “Confirm payment received” action.', 'verified-manual-transfer-checkout' ),
					$user ? $user->display_name : __( 'system', 'verified-manual-transfer-checkout' )
				)
			);
			/** This action is documented in mark_verified(). */
			do_action( 'vccp_manual_payment_verified', $order, '', 'status-change' );
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Optional expiry of unpaid orders
	|--------------------------------------------------------------------------
	*/

	/**
	 * Schedule the hourly sweep while at least one manual gateway is enabled.
	 *
	 * @return void
	 */
	public static function maybe_schedule_expiry() {
		$needed = false;
		foreach ( self::gateway_ids() as $gateway_id ) {
			if ( 'yes' === self::setting( $gateway_id, 'enabled', 'no' ) ) {
				$needed = true;
				break;
			}
		}
		$next = wp_next_scheduled( self::SWEEP_HOOK );
		if ( $needed && ! $next ) {
			wp_schedule_event( time() + 300, 'hourly', self::SWEEP_HOOK );
		} elseif ( ! $needed && $next ) {
			wp_clear_scheduled_hook( self::SWEEP_HOOK );
		}
	}

	/**
	 * Every open (On hold / Pending) order of one manual method in a date range.
	 *
	 * Collects all matching order IDs in ONE query ordered by ID (unique and stable),
	 * before any order is changed, so nothing is skipped by page offsets or by
	 * orders sharing the same creation time. IDs are cheap; orders are loaded one by
	 * one by the caller.
	 *
	 * @param string $gateway_id   Manual gateway ID.
	 * @param string $date_created wc_get_orders() date_created expression.
	 * @return int[]
	 */
	protected static function open_order_ids_for_sweep( $gateway_id, $date_created ) {
		$ids = wc_get_orders(
			array(
				'limit'          => -1,
				'return'         => 'ids',
				'status'         => array( 'wc-on-hold', 'wc-pending' ),
				'payment_method' => $gateway_id,
				'date_created'   => $date_created,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		return array_map( 'absint', (array) $ids );
	}

	/**
	 * Hourly job.
	 *
	 * @return void
	 */
	public static function run_hourly_sweep() {
		self::send_due_reminders();
		self::expire_unpaid_orders();
	}

	/**
	 * Send the one-time "still waiting for payment" email to customers who have
	 * neither paid nor reported paying after N hours (N is set on the email).
	 *
	 * @return void
	 */
	public static function send_due_reminders() {
		if ( ! class_exists( 'VVZC_Manual_Emails' ) || ! VVZC_Manual_Emails::is_enabled( 'vccp_manual_customer_reminder' ) ) {
			return;
		}
		$email_settings = VVZC_Manual_Emails::settings( 'vccp_manual_customer_reminder' );
		$hours          = max( 1, absint( isset( $email_settings['hours_after'] ) ? $email_settings['hours_after'] : 12 ) );
		$now            = time();

		foreach ( self::gateway_ids() as $gateway_id ) {
			if ( 'yes' !== self::setting( $gateway_id, 'enabled', 'no' ) ) {
				continue;
			}
			$window = absint( self::setting( $gateway_id, 'payment_window', 24 ) );
			foreach ( self::open_order_ids_for_sweep( $gateway_id, ( $now - 30 * DAY_IN_SECONDS ) . '...' . ( $now - $hours * HOUR_IN_SECONDS ) ) as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					continue;
				}
				if ( ! self::is_manual_gateway( $order->get_payment_method() ) || ! self::is_awaiting_payment( $order ) ) {
					continue;
				}
				if ( 'awaiting' !== $order->get_meta( '_vccp_manual_payment_state', true ) || $order->get_meta( '_vccp_manual_reminder_sent', true ) ) {
					continue;
				}
				$created = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : $now;
				if ( $window > 0 && $now > $created + $window * HOUR_IN_SECONDS ) {
					continue; // Deadline already passed — a reminder would be confusing.
				}
				/**
				 * Skip the payment reminder for an order (e.g. an add-on already saw the payment).
				 *
				 * @since 1.1.0
				 * @param bool     $send  Send the reminder.
				 * @param WC_Order $order Order.
				 */
				if ( ! apply_filters( 'vccp_manual_send_reminder', true, $order ) ) {
					continue;
				}
				$order->update_meta_data( '_vccp_manual_reminder_sent', $now );
				$order->save_meta_data();
				$order->add_order_note( __( 'Payment reminder email sent to the customer.', 'verified-manual-transfer-checkout' ) );
				do_action( VVZC_Manual_Emails::ACTION_REMINDER, $order->get_id() );
			}
		}
	}

	/**
	 * Cancel manual orders that were never reported as paid within the payment window.
	 * Orders the customer ever reported as sent are NEVER auto-cancelled - a person decides.
	 * Cancelling restores stock through WooCommerce's normal cancel flow.
	 *
	 * @return void
	 */
	public static function expire_unpaid_orders() {
		foreach ( self::gateway_ids() as $gateway_id ) {
			if ( 'yes' !== self::setting( $gateway_id, 'auto_cancel', 'no' ) ) {
				continue;
			}
			$window = absint( self::setting( $gateway_id, 'payment_window', 24 ) );
			if ( $window < 1 ) {
				continue;
			}
			foreach ( self::open_order_ids_for_sweep( $gateway_id, '<' . ( time() - $window * HOUR_IN_SECONDS ) ) as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					continue;
				}
				if ( ! self::is_manual_gateway( $order->get_payment_method() ) || $order->is_paid() ) {
					continue;
				}
				if ( in_array( $order->get_meta( '_vccp_manual_payment_state', true ), array( 'reported', 'verified' ), true ) ) {
					continue;
				}
				// Once the customer has ever said they paid (even if the merchant later
				// clicked "Payment not found"), a person decides - a delayed transfer may
				// still arrive.
				if ( $order->get_meta( '_vccp_manual_reported_at', true ) || $order->get_meta( '_vccp_manual_not_found_at', true ) ) {
					continue;
				}
				/**
				 * Allow an add-on to keep an unpaid order open past its payment window, for
				 * example when it has already seen part or all of the payment.
				 *
				 * @since 1.1.0
				 * @param bool     $cancel Cancel this expired order.
				 * @param WC_Order $order  Order.
				 */
				if ( ! apply_filters( 'vccp_manual_auto_cancel', true, $order ) ) {
					continue;
				}
				$order->update_status(
					'cancelled',
					sprintf(
						/* translators: %d: hours */
						__( 'Manual payment window of %d hours expired without a payment report. Order cancelled automatically; stock returned.', 'verified-manual-transfer-checkout' ),
						$window
					)
				);
			}
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Assets and privacy
	|--------------------------------------------------------------------------
	*/

	/**
	 * Load lightweight copy/form styling on checkout and order pages.
	 *
	 * @return void
	 */
	public static function enqueue_customer_assets() {
		$is_order_page = function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'view-order' ) );
		if ( ! function_exists( 'is_checkout' ) || ( ! is_checkout() && ! $is_order_page ) ) {
			return;
		}

		$base_path = plugin_dir_path( VVZC_PLUGIN_FILE );
		$base_url  = plugin_dir_url( VVZC_PLUGIN_FILE );
		$js_path   = $base_path . 'assets/js/vccp-manual-payments.js';
		$css_path  = $base_path . 'assets/css/vccp-manual-payments.css';
		wp_enqueue_script( 'vccp-manual-payments', $base_url . 'assets/js/vccp-manual-payments.js', array(), file_exists( $js_path ) ? (string) filemtime( $js_path ) : VVZC_PLUGIN_VERSION, true );
		wp_enqueue_style( 'vccp-manual-payments', $base_url . 'assets/css/vccp-manual-payments.css', array(), file_exists( $css_path ) ? (string) filemtime( $css_path ) : VVZC_PLUGIN_VERSION );
	}

	/**
	 * Explain manual-payment data processing in WordPress's privacy guide.
	 *
	 * @return void
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'When a customer chooses a manual Zelle, Cash App, Venmo, PayPal or Interac e-Transfer payment, the store records the payer name, sender identifier (Zelle or Interac email/phone, Cash App $Cashtag, Venmo username or PayPal email), a unique order reference, any confirmation number the customer provides, and reporting timestamps with the WooCommerce order. The merchant uses this information solely to match a payment received outside the website. This information is included in WooCommerce personal-data exports and removed by WooCommerce order erasure. If the store enables a Cash App, Venmo or PayPal shortcut, the provider receives the recipient and amount when the customer opens the link. The Venmo link also includes the order memo. The same link is available as a locally generated desktop QR code. The merchant verifies the payment.', 'verified-manual-transfer-checkout' ) . '</p>';
		wp_add_privacy_policy_content( __( 'VERIFIED manual payments', 'verified-manual-transfer-checkout' ), wp_kses_post( $content ) );
	}

	/**
	 * Add manual-payment fields to WooCommerce's per-order personal data export.
	 *
	 * @param array    $personal_data Export rows.
	 * @param WC_Order $order         Order.
	 * @return array
	 */
	public static function privacy_export( $personal_data, $order ) {
		if ( ! is_object( $order ) || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return $personal_data;
		}
		$map = array(
			'_vccp_manual_payer_name'                     => __( 'Manual payment: payer name', 'verified-manual-transfer-checkout' ),
			'_vccp_manual_sender_identifier'              => __( 'Manual payment: sender identifier', 'verified-manual-transfer-checkout' ),
			'_vccp_manual_customer_transaction_reference' => __( 'Manual payment: customer confirmation number', 'verified-manual-transfer-checkout' ),
		);
		foreach ( $map as $key => $label ) {
			$value = (string) $order->get_meta( $key, true );
			if ( '' !== $value ) {
				$personal_data[] = array(
					'name'  => $label,
					'value' => $value,
				);
			}
		}
		return $personal_data;
	}

	/**
	 * Remove manual-payment personal data when WooCommerce erases an order's personal data.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function privacy_erase( $order ) {
		if ( ! is_object( $order ) || ! self::is_manual_gateway( $order->get_payment_method() ) ) {
			return;
		}
		foreach ( array( '_vccp_manual_payer_name', '_vccp_manual_sender_identifier', '_vccp_manual_customer_transaction_reference' ) as $key ) {
			$order->delete_meta_data( $key );
		}
		$order->save_meta_data();
	}
}
