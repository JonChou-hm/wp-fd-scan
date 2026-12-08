<?php
/**
 * Plugin Name: Payment Gateway Zeus for WooCommerce
 * Plugin URI: https://www.wpmarket.jp/product/wc_zeus_gateway/
 * Description: Take Zeus payments on your store using Zeus for WooCommerce.
 * Author: Hiroaki Miyashita
 * Author URI: https://www.wpmarket.jp/
 * Version: 0.4
 * Requires at least: 5.0
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * WC requires at least: 8.3
 * WC tested up to: 10.9.1
 * Requires Plugins: woocommerce
 * Text Domain: wc-zeus-gateway
 * Domain Path: /
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'before_woocommerce_init', 'wc_zeus_gateway_declare_woocommerce_compatibility' );
add_action( 'plugins_loaded', 'wc_zeus_gateway_plugins_loaded' );
add_filter( 'woocommerce_payment_gateways', 'wc_zeus_gateway_woocommerce_payment_gateways' );
add_action( 'woocommerce_blocks_loaded', 'wc_zeus_gateway_woocommerce_blocks_loaded' );
add_filter( 'woocommerce_order_email_verification_required', 'wc_zeus_gateway_maybe_disable_order_verification', 10, 2 );
add_filter( 'woocommerce_order_received_verify_known_shoppers', 'wc_zeus_gateway_maybe_disable_order_verification', 10, 2 );

function wc_zeus_gateway_declare_woocommerce_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}

function wc_zeus_gateway_definitions() {
	return array(
		'zeus_credit' => array(
			'class' => 'WC_Gateway_Zeus_Credit',
			'registered' => true,
			'method_title' => __( 'Zeus - Credit Card', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the credit card payment by Zeus. You can change whole IP Codes and other settings here.', 'wc-zeus-gateway' ),
			'default_title' => __( 'Credit Card', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with your credit card', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_credit',
			'action' => 'https://linkpt.cardservice.co.jp/cgi-bin/credit/order.cgi',
			'return_mode' => 'success_failure',
			'webhook_type' => 'credit',
		),
		'zeus_cvs' => array(
			'class' => 'WC_Gateway_Zeus_Cvs',
			'registered' => true,
			'method_title' => __( 'Zeus - CVS', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the CVS payment by Zeus.', 'wc-zeus-gateway' ),
			'default_title' => __( 'CVS', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with CVS', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_cvs',
			'action' => 'https://linkpt.cardservice.co.jp/cgi-bin/cvs.cgi',
			'act' => true,
			'return_mode' => 'site',
			'webhook_type' => 'cvs',
		),
		'zeus_ebank' => array(
			'class' => 'WC_Gateway_Zeus_Ebank',
			'registered' => true,
			'method_title' => __( 'Zeus - Money Omakase Service', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the Money Omakase Service payment by Zeus.', 'wc-zeus-gateway' ),
			'default_title' => __( 'Money Omakase Service', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with a bank transfer', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_ebank',
			'action' => 'https://linkpt.cardservice.co.jp/cgi-bin/ebank.cgi',
			'act' => true,
			'return_mode' => 'site',
			'webhook_type' => 'ebank',
			'min_amount' => 200,
		),
		'zeus_payeasy' => array(
			'class' => 'WC_Gateway_Zeus_Payeasy',
			'registered' => true,
			'method_title' => __( 'Zeus - Payeasy', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the Payeasy payment by Zeus.', 'wc-zeus-gateway' ),
			'default_title' => __( 'Payeasy', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with Payeasy', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_payeasy',
			'action' => 'https://linkpt.cardservice.co.jp/cgi-bin/cvs.cgi',
			'act' => true,
			'return_mode' => 'site',
			'webhook_type' => 'payeasy',
			'min_amount' => 200,
		),
		'zeus_kfgw' => array(
			'class' => 'WC_Gateway_Zeus_Kfgw',
			'registered' => true,
			'method_title' => __( 'Zeus - Account Transfer', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the account transfer payment by Zeus.', 'wc-zeus-gateway' ),
			'default_title' => __( 'Account Transfer', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with an account transfer', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_kfgw',
			'action' => 'https://linkpt.cardservice.co.jp/cgi-bin/kfgw/order.cgi',
			'act' => true,
			'return_mode' => 'success_failure',
			'webhook_type' => 'kfgw',
		),
		'zeus_carrier' => array(
			'class' => 'WC_Gateway_Zeus_Carrier',
			'registered' => true,
			'method_title' => __( 'Zeus - Carrier', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the Carrier payment by Zeus.', 'wc-zeus-gateway' ),
			'default_title' => __( 'Carrier', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with your Carrier', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_carrier',
			'action' => 'https://linkpt.cardservice.co.jp/cgi-bin/carrier/order.cgi',
			'return_mode' => 'success_failure',
			'webhook_type' => 'carrier',
		),
		'zeus_edy' => array(
			'class' => 'WC_Gateway_Zeus_Edy',
			'registered' => true,
			'method_title' => __( 'Zeus - Edy', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the Edy payment by Zeus.', 'wc-zeus-gateway' ),
			'default_title' => __( 'Edy', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with your Edy', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_edy',
			'action' => 'https://linkpt.cardservice.co.jp/cgi-bin/edy.cgi',
			'act' => true,
			'return_mode' => 'success_failure',
			'webhook_type' => 'edy',
			'min_amount' => 100,
		),
		'zeus_chocom' => array(
			'class' => 'WC_Gateway_Zeus_Chocom',
			'registered' => true,
			'method_title' => __( 'Zeus - Chocom', 'wc-zeus-gateway' ),
			'method_description' => __( 'Enable the Chocom payment by Zeus.', 'wc-zeus-gateway' ),
			'default_title' => __( 'Chocom', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with your Chocom', 'wc-zeus-gateway' ),
			'clientip_key' => 'clientip_chocom',
			'action' => 'https://linkpt.cardservice.co.jp/cgibin/chocom.cgi?orders',
			'return_mode' => 'none',
			'charset' => false,
			'webhook_type' => 'chocom',
		),
	);
}

function wc_zeus_gateway_plugins_loaded() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wc_zeus_gateway_missing_admin_notices' );
		return;
	}

	$zeus_option = wc_zeus_gateway_get_credit_settings();
	if ( empty( $zeus_option['authentication_key'] ) ) {
		add_action( 'admin_notices', 'wc_zeus_gateway_mode_admin_notices' );
	}

	if ( ! class_exists( 'WC_Zeus_Gateway_Base' ) ) {
		class WC_Zeus_Gateway_Base extends WC_Payment_Gateway {
			protected $zeus_definition = array();
			public $status = '';
			public $logging = 'no';
			public $authentication_key = '';

			public function __construct( $method_id ) {
				$definitions = wc_zeus_gateway_definitions();
				$this->zeus_definition = isset( $definitions[ $method_id ] ) ? $definitions[ $method_id ] : array();
				$this->id = $method_id;
				$this->method_title = isset( $this->zeus_definition['method_title'] ) ? $this->zeus_definition['method_title'] : $method_id;
				$this->method_description = isset( $this->zeus_definition['method_description'] ) ? $this->zeus_definition['method_description'] : '';
				$this->has_fields = false;
				$this->supports = array( 'products' );
				$this->init_form_fields();
				$this->init_settings();
				$this->enabled = $this->get_option( 'enabled' );
				$this->title = $this->get_option( 'title' );
				$this->description = $this->get_option( 'description' );
				$this->status = $this->get_option( 'status' );
				$this->logging = $this->get_option( 'logging' );
				$this->authentication_key = $this->get_option( 'authentication_key' );
				add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
				add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
			}

			public function init_form_fields() {
				$this->form_fields = 'zeus_credit' === $this->id ? wc_zeus_gateway_credit_form_fields() : wc_zeus_gateway_method_form_fields( $this->zeus_definition );
			}

			public function process_payment( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					return array( 'result' => 'failure' );
				}
				if ( ! wc_zeus_gateway_has_authentication_key() ) {
					wc_add_notice( __( 'In order to use Zeus, you have to purchase the authentication key.', 'wc-zeus-gateway' ), 'error' );
					return array( 'result' => 'failure' );
				}
				$min_amount = isset( $this->zeus_definition['min_amount'] ) ? (float) $this->zeus_definition['min_amount'] : 0;
				if ( $min_amount > 0 && (float) $order->get_total() < $min_amount ) {
					wc_add_notice( wc_zeus_gateway_min_amount_message( $min_amount ), 'error' );
					return array( 'result' => 'failure' );
				}
				if ( $order->has_status( array( 'failed', 'cancelled' ) ) ) {
					$order->update_status( 'pending', __( 'Zeus payment restarted.', 'wc-zeus-gateway' ) );
				}
				return array(
					'result' => 'success',
					'redirect' => $order->get_checkout_payment_url( true ),
				);
			}

			public function receipt_page( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					wc_print_notice( __( 'Order not found.', 'wc-zeus-gateway' ), 'error' );
					return;
				}
				$settings = wc_zeus_gateway_get_credit_settings();
				$clientip_key = isset( $this->zeus_definition['clientip_key'] ) ? $this->zeus_definition['clientip_key'] : '';
				$clientip = $clientip_key && ! empty( $settings[ $clientip_key ] ) ? $settings[ $clientip_key ] : '';
				if ( '' === $clientip ) {
					wc_print_notice( __( 'Zeus IP Code is not configured.', 'wc-zeus-gateway' ), 'error' );
					return;
				}
				if ( function_exists( 'WC' ) && WC()->cart ) {
					WC()->cart->empty_cart();
				}
				wc_enqueue_js( 'jQuery( "#submit-form" ).trigger( "click" );' );
				echo '<p>' . esc_html__( 'Redirecting automatically to the payment screen by Zeus. If not, please push the following submit button.', 'wc-zeus-gateway' ) . '</p>';
				wc_zeus_gateway_render_payment_form( $order, $this->zeus_definition, $clientip, $this );
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Credit' ) ) {
		class WC_Gateway_Zeus_Credit extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_credit' );
			}

			public function process_admin_options() {
				$this->init_settings();
				$post_data = $this->get_post_data();
				$auth_key = isset( $post_data['woocommerce_zeus_credit_authentication_key'] ) ? $post_data['woocommerce_zeus_credit_authentication_key'] : '';
				$check_value = wc_zeus_gateway_check_authentication_key( $auth_key );
				if ( false === $check_value ) {
					$_POST['woocommerce_zeus_credit_authentication_key'] = '';
				}
				return parent::process_admin_options();
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Cvs' ) ) {
		class WC_Gateway_Zeus_Cvs extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_cvs' );
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Ebank' ) ) {
		class WC_Gateway_Zeus_Ebank extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_ebank' );
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Payeasy' ) ) {
		class WC_Gateway_Zeus_Payeasy extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_payeasy' );
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Kfgw' ) ) {
		class WC_Gateway_Zeus_Kfgw extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_kfgw' );
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Carrier' ) ) {
		class WC_Gateway_Zeus_Carrier extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_carrier' );
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Edy' ) ) {
		class WC_Gateway_Zeus_Edy extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_edy' );
			}
		}
	}

	if ( ! class_exists( 'WC_Gateway_Zeus_Chocom' ) ) {
		class WC_Gateway_Zeus_Chocom extends WC_Zeus_Gateway_Base {
			public function __construct() {
				parent::__construct( 'zeus_chocom' );
			}
		}
	}

	add_action( 'woocommerce_api_wc_zeus', 'wc_zeus_gateway_handle_webhook' );
}

function wc_zeus_gateway_woocommerce_blocks_loaded() {
	if ( ! class_exists( \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class ) ) {
		return;
	}

	if ( ! class_exists( 'WC_Zeus_Gateway_Blocks_Support' ) ) {
		class WC_Zeus_Gateway_Blocks_Support extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
			protected $name = '';
			protected $settings = array();
			private $definition = array();

			public function __construct( $name ) {
				$this->name = $name;
				$definitions = wc_zeus_gateway_definitions();
				$this->definition = isset( $definitions[ $name ] ) ? $definitions[ $name ] : array();
			}

			public function initialize() {
				$settings = get_option( 'woocommerce_' . $this->name . '_settings', array() );
				$this->settings = is_array( $settings ) ? $settings : array();
			}

			public function is_active() {
				return 'yes' === $this->get_setting( 'enabled', 'no' ) && wc_zeus_gateway_has_authentication_key();
			}

			public function get_payment_method_script_handles() {
				$path = plugin_dir_path( __FILE__ ) . 'assets/js/blocks/zeus.js';
				$version = file_exists( $path ) ? (string) filemtime( $path ) : '0.4.0';
				wp_register_script( 'wc-zeus-gateway-blocks', plugins_url( 'assets/js/blocks/zeus.js', __FILE__ ), array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ), $version, true );
				return array( 'wc-zeus-gateway-blocks' );
			}

			public function get_payment_method_script_handles_for_admin() {
				return $this->get_payment_method_script_handles();
			}

			public function get_payment_method_data() {
				return array(
					'name' => $this->name,
					'title' => $this->get_setting( 'title', isset( $this->definition['default_title'] ) ? $this->definition['default_title'] : $this->name ),
					'description' => $this->get_setting( 'description', isset( $this->definition['default_description'] ) ? $this->definition['default_description'] : '' ),
					'supports' => array( 'products' ),
				);
			}
		}
	}

	add_action( 'woocommerce_blocks_payment_method_type_registration', function( $payment_method_registry ) {
		foreach ( wc_zeus_gateway_definitions() as $id => $definition ) {
			if ( ! empty( $definition['registered'] ) ) {
				$payment_method_registry->register( new WC_Zeus_Gateway_Blocks_Support( $id ) );
			}
		}
	} );
}

function wc_zeus_gateway_missing_admin_notices() {
	$message = esc_html__( 'Zeus requires WooCommerce to be installed and active. You can download', 'wc-zeus-gateway' ) . ' <a href="https://woocommerce.com/" target="_blank">WooCommerce</a> ' . esc_html__( 'here.', 'wc-zeus-gateway' );
	echo '<div class="error"><p><strong>' . wp_kses_post( $message ) . '</strong></p></div>';
}

function wc_zeus_gateway_mode_admin_notices() {
	echo '<div class="error"><p><strong><a href="https://www.wpmarket.jp/product/wc_zeus_gateway/?domain=' . esc_attr( wc_zeus_gateway_current_host() ) . '" target="_blank">' . esc_html__( 'In order to use Zeus, you have to purchase the authentication key at the following site.', 'wc-zeus-gateway' ) . '</a></strong></p></div>';
}

function wc_zeus_gateway_get_credit_settings() {
	$settings = get_option( 'woocommerce_zeus_credit_settings', array() );
	return is_array( $settings ) ? $settings : array();
}

function wc_zeus_gateway_current_host() {
	$host = filter_input( INPUT_SERVER, 'HTTP_HOST', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
	if ( empty( $host ) ) {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
	}
	return sanitize_text_field( (string) $host );
}

function wc_zeus_gateway_has_authentication_key() {
	$settings = wc_zeus_gateway_get_credit_settings();
	return ! empty( $settings['authentication_key'] );
}

function wc_zeus_gateway_get_query_data() {
	$data = filter_input_array( INPUT_GET, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
	return is_array( $data ) ? $data : array();
}

function wc_zeus_gateway_min_amount_message( $amount ) {
	return __( 'It is available if the total amount is over', 'wc-zeus-gateway' ) . ' ' . wc_zeus_gateway_format_amount( $amount ) . ' ' . __( 'Yen.', 'wc-zeus-gateway' );
}

function wc_zeus_gateway_note_with_details( $message, $details = array() ) {
	$parts = array();
	foreach ( $details as $label => $value ) {
		$value = sanitize_text_field( (string) $value );
		if ( '' !== $value ) {
			$parts[] = sanitize_text_field( (string) $label ) . ': ' . $value;
		}
	}
	return empty( $parts ) ? $message . '.' : $message . ' (' . implode( ', ', $parts ) . ').';
}

function wc_zeus_gateway_note_completed( $details = array() ) {
	return wc_zeus_gateway_note_with_details( __( 'Zeus settlement completed', 'wc-zeus-gateway' ), $details );
}

function wc_zeus_gateway_note_failed( $details = array() ) {
	return wc_zeus_gateway_note_with_details( __( 'Zeus settlement failed', 'wc-zeus-gateway' ), $details );
}

function wc_zeus_gateway_note_displayed( $details = array() ) {
	return wc_zeus_gateway_note_with_details( __( 'Zeus settlement displayed', 'wc-zeus-gateway' ), $details );
}

function wc_zeus_gateway_note_label_order_no() {
	return __( 'Order No', 'wc-zeus-gateway' );
}

function wc_zeus_gateway_note_label_detail() {
	return __( 'Detail', 'wc-zeus-gateway' );
}

function wc_zeus_gateway_note_label_status() {
	return __( 'Status', 'wc-zeus-gateway' );
}

function wc_zeus_gateway_note_label_error_code() {
	return __( 'Error Code', 'wc-zeus-gateway' );
}

function wc_zeus_gateway_note_label_tracking_no() {
	return __( 'Tracking No', 'wc-zeus-gateway' );
}

function wc_zeus_gateway_note_label_account_name() {
	return __( 'Account Name', 'wc-zeus-gateway' );
}


function wc_zeus_gateway_credit_form_fields() {
	$host = wc_zeus_gateway_current_host();
	return array_merge(
		wc_zeus_gateway_method_form_fields( array(
			'default_title' => __( 'Credit Card', 'wc-zeus-gateway' ),
			'default_description' => __( 'Pay with your credit card', 'wc-zeus-gateway' ),
			'method_title' => __( 'Zeus - Credit Card', 'wc-zeus-gateway' ),
		) ),
		array(
			'clientip_credit' => array(
				'title' => __( 'IP Code (Credit)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'clientip_cvs' => array(
				'title' => __( 'IP Code (CVS)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'clientip_ebank' => array(
				'title' => __( 'IP Code (Money Omakase Service)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'clientip_payeasy' => array(
				'title' => __( 'IP Code (Payeasy)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'clientip_kfgw' => array(
				'title' => __( 'IP Code (Account Transfer)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'clientip_carrier' => array(
				'title' => __( 'IP Code (Carrier)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'clientip_edy' => array(
				'title' => __( 'IP Code (Edy)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'clientip_chocom' => array(
				'title' => __( 'IP Code (Chocom)', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
			),
			'logging' => array(
				'title' => __( 'Logging', 'wc-zeus-gateway' ),
				'label' => __( 'Log debug messages', 'wc-zeus-gateway' ),
				'type' => 'checkbox',
				'description' => __( 'Save debug messages to the WooCommerce System Status log.', 'wc-zeus-gateway' ),
				'default' => 'no',
				'desc_tip' => true,
			),
			'authentication_key' => array(
				'title' => __( 'Authentication Key', 'wc-zeus-gateway' ),
				'type' => 'text',
				'default' => '',
				'description' => '<a href="https://www.wpmarket.jp/product/wc_zeus_gateway/?domain=' . esc_attr( $host ) . '" target="_blank">' . esc_html__( 'In order to use Zeus, you have to purchase the authentication key at the following site.', 'wc-zeus-gateway' ) . '</a>',
			),
		)
	);
}

function wc_zeus_gateway_method_form_fields( $definition ) {
	return array(
		'enabled' => array(
			'title' => __( 'Enable/Disable', 'wc-zeus-gateway' ),
			'label' => __( 'Enable', 'wc-zeus-gateway' ) . ' ' . ( isset( $definition['method_title'] ) ? $definition['method_title'] : __( 'Zeus', 'wc-zeus-gateway' ) ),
			'type' => 'checkbox',
			'description' => '',
			'default' => 'no',
		),
		'title' => array(
			'title' => __( 'Title', 'wc-zeus-gateway' ),
			'type' => 'text',
			'description' => __( 'This controls the title which the user sees during checkout.', 'wc-zeus-gateway' ),
			'default' => isset( $definition['default_title'] ) ? $definition['default_title'] : __( 'Zeus', 'wc-zeus-gateway' ),
			'desc_tip' => true,
		),
		'description' => array(
			'title' => __( 'Description', 'wc-zeus-gateway' ),
			'type' => 'text',
			'description' => __( 'This controls the description which the user sees during checkout.', 'wc-zeus-gateway' ),
			'default' => isset( $definition['default_description'] ) ? $definition['default_description'] : '',
			'desc_tip' => true,
		),
		'status' => array(
			'title' => __( 'Status', 'wc-zeus-gateway' ),
			'type' => 'select',
			'desc_tip' => true,
			'default' => '',
			'options' => array(
				'processing' => __( 'Processing', 'wc-zeus-gateway' ),
				'completed' => __( 'Completed', 'wc-zeus-gateway' ),
			),
		),
	);
}

function wc_zeus_gateway_render_payment_form( $order, $definition, $clientip, $gateway ) {
	$fields = array(
		'clientip' => $clientip,
	);
	if ( ! empty( $definition['act'] ) ) {
		$fields['act'] = 'order';
	}
	$fields['money'] = wc_zeus_gateway_format_amount( $order->get_total() );
	$fields['telno'] = $order->get_billing_phone();
	$fields['email'] = $order->get_billing_email();
	$fields['sendid'] = $order->get_id();
	$return_mode = isset( $definition['return_mode'] ) ? $definition['return_mode'] : 'success_failure';
	if ( 'success_failure' === $return_mode ) {
		$fields['success_url'] = $gateway->get_return_url( $order );
		$fields['success_str'] = __( 'Go back to the site', 'wc-zeus-gateway' );
		$fields['failure_url'] = $order->get_checkout_payment_url( false );
		$fields['failure_str'] = __( 'Go back to the site', 'wc-zeus-gateway' );
	} elseif ( 'site' === $return_mode ) {
		$fields['siteurl'] = $gateway->get_return_url( $order );
		$fields['sitestr'] = __( 'Go back to the site', 'wc-zeus-gateway' );
	}
	$charset = ! array_key_exists( 'charset', $definition ) || false !== $definition['charset'];
	$action = isset( $definition['action'] ) ? $definition['action'] : '';
	echo '<form action="' . esc_url( $action ) . '" method="post"' . ( $charset ? ' accept-charset="Shift_JIS"' : '' ) . '>';
	foreach ( $fields as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
	echo '<div class="btn-submit-payment"><input type="submit" id="submit-form" value="' . esc_attr__( 'To the payment screen', 'wc-zeus-gateway' ) . '"></div></form>';
}

function wc_zeus_gateway_check_authentication_key( $auth_key ) {
	$auth_key = sanitize_text_field( $auth_key );
	$request = wp_remote_get( add_query_arg( array(
		'gateway' => 'zeus',
		'domain' => wc_zeus_gateway_current_host(),
		'auth_key' => $auth_key,
	), 'https://www.wpmarket.jp/auth/' ), array( 'timeout' => 15 ) );
	if ( ! is_wp_error( $request ) && 200 === (int) wp_remote_retrieve_response_code( $request ) ) {
		return '1' === trim( (string) wp_remote_retrieve_body( $request ) );
	}
	return false;
}

function wc_zeus_gateway_handle_webhook() {
	$allowed_ips = apply_filters( 'wc_zeus_gateway_webhook_allowed_ips', array( '210.164.6.67', '202.221.139.50' ) );
	$remote_addr = filter_input( INPUT_SERVER, 'REMOTE_ADDR', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
	$remote_addr = sanitize_text_field( (string) $remote_addr );
	if ( ! in_array( $remote_addr, $allowed_ips, true ) ) {
		exit;
	}
	$query_data = wc_zeus_gateway_get_query_data();
	if ( empty( $query_data['clientip'] ) || empty( $query_data['sendid'] ) ) {
		exit;
	}
	$response = wc_zeus_gateway_clean_request( $query_data );
	$settings = wc_zeus_gateway_get_credit_settings();
	wc_zeus_gateway_logging( $response, isset( $settings['logging'] ) ? $settings['logging'] : 'no' );
	$order_id = isset( $response['sendid'] ) ? absint( $response['sendid'] ) : 0;
	$order = $order_id ? wc_get_order( $order_id ) : null;
	if ( ! $order || ! wc_zeus_gateway_is_zeus_payment_method( $order->get_payment_method() ) ) {
		exit;
	}
	$definition = wc_zeus_gateway_definition_from_clientip( isset( $response['clientip'] ) ? $response['clientip'] : '', $settings );
	if ( empty( $definition['webhook_type'] ) ) {
		exit;
	}
	wc_zeus_gateway_apply_webhook_status( $order, $response, $definition );
	exit;
}

function wc_zeus_gateway_clean_request( $data ) {
	$data = wp_unslash( $data );
	$data = wc_zeus_gateway_convert_encoding_recursive( $data, 'UTF-8', 'SJIS-win' );
	return function_exists( 'wc_clean' ) ? wc_clean( $data ) : wc_zeus_gateway_sanitize_recursive( $data );
}

function wc_zeus_gateway_sanitize_recursive( $data ) {
	if ( is_array( $data ) ) {
		foreach ( $data as $key => $value ) {
			$data[ $key ] = wc_zeus_gateway_sanitize_recursive( $value );
		}
		return $data;
	}
	return is_scalar( $data ) ? sanitize_text_field( $data ) : '';
}

function wc_zeus_gateway_convert_encoding_recursive( $data, $to_encoding, $from_encoding ) {
	if ( is_string( $data ) ) {
		return function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $data, $to_encoding, $from_encoding ) : $data;
	}
	if ( is_array( $data ) ) {
		foreach ( $data as $key => $value ) {
			$data[ $key ] = wc_zeus_gateway_convert_encoding_recursive( $value, $to_encoding, $from_encoding );
		}
		return $data;
	}
	return $data;
}

function wc_zeus_gateway_definition_from_clientip( $clientip, $settings ) {
	foreach ( wc_zeus_gateway_definitions() as $definition ) {
		$key = isset( $definition['clientip_key'] ) ? $definition['clientip_key'] : '';
		if ( $key && ! empty( $settings[ $key ] ) && hash_equals( (string) $settings[ $key ], (string) $clientip ) ) {
			return $definition;
		}
	}
	return array();
}

function wc_zeus_gateway_apply_webhook_status( $order, $response, $definition ) {
	$type = isset( $definition['webhook_type'] ) ? $definition['webhook_type'] : '';
	switch ( $type ) {
		case 'credit':
			wc_zeus_gateway_apply_credit_webhook_status( $order, $response );
			break;
		case 'cvs':
			wc_zeus_gateway_apply_cvs_webhook_status( $order, $response );
			break;
		case 'ebank':
			wc_zeus_gateway_apply_tracking_webhook_status( $order, $response, '03', 'zeus_ebank', true );
			break;
		case 'payeasy':
			wc_zeus_gateway_apply_simple_webhook_status( $order, $response, '05', 'order_no', '' );
			break;
		case 'kfgw':
			wc_zeus_gateway_apply_kfgw_webhook_status( $order, $response );
			break;
		case 'carrier':
			wc_zeus_gateway_apply_carrier_webhook_status( $order, $response );
			break;
		case 'edy':
			wc_zeus_gateway_apply_tracking_webhook_status( $order, $response, '04', 'zeus_edy', false );
			break;
	}
}

function wc_zeus_gateway_apply_credit_webhook_status( $order, $response ) {
	$order_no = wc_zeus_gateway_value( $response, 'ordd', wc_zeus_gateway_value( $response, 'order_no', '' ) );
	if ( isset( $response['result'] ) && 'OK' === $response['result'] ) {
		wc_zeus_gateway_mark_order_paid( $order, wc_zeus_gateway_status_for_method( 'zeus_credit' ), wc_zeus_gateway_note_completed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) ), $order_no );
	} else {
		wc_zeus_gateway_mark_order_failed( $order, wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) ) );
	}
}

function wc_zeus_gateway_apply_cvs_webhook_status( $order, $response ) {
	$status = wc_zeus_gateway_value( $response, 'status', '' );
	$order_no = wc_zeus_gateway_value( $response, 'order_no', '' );
	if ( '01' === $status ) {
		$detail = wc_zeus_gateway_detail_from_keys( $response, array( 'pay_cvs', 'pay_no1', 'pay_no2' ) );
		wc_zeus_gateway_mark_order_on_hold( $order, wc_zeus_gateway_note_displayed( array( wc_zeus_gateway_note_label_order_no() => $order_no, wc_zeus_gateway_note_label_detail() => $detail ) ), $order_no );
	} elseif ( in_array( $status, array( '04', '05' ), true ) ) {
		wc_zeus_gateway_mark_order_paid( $order, wc_zeus_gateway_status_for_method( 'zeus_cvs' ), wc_zeus_gateway_note_completed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) ), $order_no );
	} else {
		wc_zeus_gateway_mark_order_failed( $order, wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no, wc_zeus_gateway_note_label_status() => $status, wc_zeus_gateway_note_label_error_code() => wc_zeus_gateway_value( $response, 'error_code', '' ) ) ) );
	}
}


function wc_zeus_gateway_apply_tracking_webhook_status( $order, $response, $success_status, $method_id, $include_error ) {
	$status = wc_zeus_gateway_value( $response, 'status', '' );
	$order_no = wc_zeus_gateway_value( $response, 'order_no', '' );
	$tracking_no = wc_zeus_gateway_value( $response, 'tracking_no', '' );
	if ( $success_status === $status ) {
		wc_zeus_gateway_mark_order_paid( $order, wc_zeus_gateway_status_for_method( $method_id ), wc_zeus_gateway_note_completed( array( wc_zeus_gateway_note_label_order_no() => $order_no, wc_zeus_gateway_note_label_tracking_no() => $tracking_no ) ), $tracking_no );
	} else {
		$error = $include_error ? wc_zeus_gateway_value( $response, 'error_message', '' ) : '';
		$note = $error ? wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no, wc_zeus_gateway_note_label_error_code() => $error ) ) : wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) );
		wc_zeus_gateway_mark_order_failed( $order, $note );
	}
}

function wc_zeus_gateway_apply_simple_webhook_status( $order, $response, $success_status, $transaction_key, $error_key ) {
	$status = wc_zeus_gateway_value( $response, 'status', '' );
	$order_no = wc_zeus_gateway_value( $response, 'order_no', '' );
	$transaction_id = $transaction_key ? wc_zeus_gateway_value( $response, $transaction_key, $order_no ) : $order_no;
	if ( $success_status === $status ) {
		wc_zeus_gateway_mark_order_paid( $order, wc_zeus_gateway_status_for_method( $order->get_payment_method() ), wc_zeus_gateway_note_completed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) ), $transaction_id );
	} else {
		$error = $error_key ? wc_zeus_gateway_value( $response, $error_key, '' ) : '';
		$note = $error ? wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no, wc_zeus_gateway_note_label_error_code() => $error ) ) : wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) );
		wc_zeus_gateway_mark_order_failed( $order, $note );
	}
}

function wc_zeus_gateway_apply_kfgw_webhook_status( $order, $response ) {
	$status = wc_zeus_gateway_value( $response, 'status', '' );
	$order_no = wc_zeus_gateway_value( $response, 'order_no', '' );
	if ( '02' === $status ) {
		$note = wc_zeus_gateway_note_completed( array( wc_zeus_gateway_note_label_order_no() => $order_no, wc_zeus_gateway_note_label_tracking_no() => wc_zeus_gateway_value( $response, 'tracking_no', '' ), wc_zeus_gateway_note_label_account_name() => wc_zeus_gateway_value( $response, 'acc_name', '' ) ) );
		wc_zeus_gateway_mark_order_paid( $order, wc_zeus_gateway_status_for_method( 'zeus_kfgw' ), $note, wc_zeus_gateway_value( $response, 'tracking_no', $order_no ) );
	} else {
		wc_zeus_gateway_mark_order_failed( $order, wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) ) );
	}
}

function wc_zeus_gateway_apply_carrier_webhook_status( $order, $response ) {
	$status = wc_zeus_gateway_value( $response, 'status', '' );
	$order_no = wc_zeus_gateway_value( $response, 'order_no', '' );
	if ( in_array( $status, array( '03', '07' ), true ) ) {
		wc_zeus_gateway_mark_order_paid( $order, wc_zeus_gateway_status_for_method( 'zeus_carrier' ), wc_zeus_gateway_note_completed( array( wc_zeus_gateway_note_label_order_no() => $order_no ) ), $order_no );
	} else {
		wc_zeus_gateway_mark_order_failed( $order, wc_zeus_gateway_note_failed( array( wc_zeus_gateway_note_label_order_no() => $order_no, wc_zeus_gateway_note_label_error_code() => wc_zeus_gateway_value( $response, 'error_code', '' ) ) ) );
	}
}

function wc_zeus_gateway_mark_order_on_hold( $order, $note, $transaction_id = '' ) {
	wc_zeus_gateway_set_transaction_id( $order, $transaction_id );
	if ( $order->is_paid() ) {
		$order->add_order_note( $note );
		return;
	}
	if ( $order->has_status( 'on-hold' ) ) {
		$order->add_order_note( $note );
		return;
	}
	$order->update_status( 'on-hold', $note );
}

function wc_zeus_gateway_mark_order_paid( $order, $status, $note, $transaction_id = '' ) {
	wc_zeus_gateway_set_transaction_id( $order, $transaction_id );
	$status = in_array( $status, array( 'processing', 'completed' ), true ) ? $status : 'processing';
	if ( $order->has_status( $status ) ) {
		$order->add_order_note( $note );
		return;
	}
	$order->update_status( $status, $note );
}

function wc_zeus_gateway_mark_order_failed( $order, $note ) {
	if ( $order->is_paid() || $order->has_status( array( 'processing', 'completed' ) ) ) {
		$order->add_order_note( __( 'Zeus failure notification ignored because the order is already paid.', 'wc-zeus-gateway' ) . ' ' . $note );
		return;
	}
	if ( $order->has_status( 'failed' ) ) {
		$order->add_order_note( $note );
		return;
	}
	$order->update_status( 'failed', $note );
}

function wc_zeus_gateway_set_transaction_id( $order, $transaction_id ) {
	$transaction_id = sanitize_text_field( (string) $transaction_id );
	if ( '' !== $transaction_id && method_exists( $order, 'get_transaction_id' ) && '' === (string) $order->get_transaction_id() ) {
		$order->set_transaction_id( $transaction_id );
		$order->save();
	}
}

function wc_zeus_gateway_value( $data, $key, $default = '' ) {
	return isset( $data[ $key ] ) ? sanitize_text_field( (string) $data[ $key ] ) : $default;
}

function wc_zeus_gateway_detail_from_keys( $data, $keys ) {
	$values = array();
	foreach ( $keys as $key ) {
		$value = wc_zeus_gateway_value( $data, $key, '' );
		if ( '' !== $value ) {
			$values[] = $value;
		}
	}
	return implode( ' ', $values );
}

function wc_zeus_gateway_status_for_method( $method_id ) {
	$settings = get_option( 'woocommerce_' . $method_id . '_settings', array() );
	$status = is_array( $settings ) && isset( $settings['status'] ) ? $settings['status'] : '';
	return in_array( $status, array( 'processing', 'completed' ), true ) ? $status : 'processing';
}

function wc_zeus_gateway_is_zeus_payment_method( $method_id ) {
	$definitions = wc_zeus_gateway_definitions();
	return isset( $definitions[ $method_id ] );
}

function wc_zeus_gateway_maybe_disable_order_verification( $required, $order = null ) {
	if ( ! $order instanceof WC_Order && ! empty( $order ) ) {
		$order = wc_get_order( $order );
	}
	if ( ! $order instanceof WC_Order && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) {
		$query_data = wc_zeus_gateway_get_query_data();
		if ( ! empty( $query_data['key'] ) ) {
			$order_id = wc_get_order_id_by_order_key( sanitize_text_field( (string) $query_data['key'] ) );
			$order = $order_id ? wc_get_order( $order_id ) : null;
		}
	}
	if ( $order instanceof WC_Order && wc_zeus_gateway_is_zeus_payment_method( $order->get_payment_method() ) ) {
		return false;
	}
	return $required;
}

function wc_zeus_gateway_format_amount( $amount ) {
	return (string) absint( round( (float) $amount ) );
}

function wc_zeus_gateway_logging( $error, $logging = false ) {
	if ( 'yes' === $logging || true === $logging || '1' === $logging || 1 === $logging ) {
		$logger = wc_get_logger();
		$logger->debug( wc_print_r( $error, true ), array( 'source' => 'wc-zeus-gateway' ) );
	}
}

function wc_zeus_gateway_woocommerce_payment_gateways( $methods ) {
	foreach ( wc_zeus_gateway_definitions() as $definition ) {
		if ( ! empty( $definition['registered'] ) && ! empty( $definition['class'] ) ) {
			$methods[] = $definition['class'];
		}
	}
	return $methods;
}
