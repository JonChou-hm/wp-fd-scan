<?php
/**
 * Payment gateway
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

use MaxMind\Db\Reader\Util;
use WC_Payment_Gateway;
use WC_Admin_Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Swish Payment Gateway
 *
 * Handles all payment processing and integration with the Swish mobile payment system.
 *
 * @since 1.0.0
 */
class WC_Wetail_Payments_Swish_Gateway extends WC_Payment_Gateway {
    private static array $runtime_data = array();

	/**
	 * Swish merchant id
	 *
	 * @var string SWISH merchant ID
	 */
	private $merchant_id;

	/**
	 * API endpoint baseurl
	 *
	 * @var string API endpoint baseurl
	 */
	private $api_base_url;

	/**
	 * API interface instance
	 *
	 * @var Wetail_Payments_Swish_API interface instance
	 */
	private $api_intrerface;

	/**
	 * Array of endpoint URLs for specific api type
	 *
	 * @var array of endpoint URLs for specific api type
	 */
	private $endpoints = array();
//		'msc'   => SWISH_API_BASEURL_STAGE,
//		'stage' => SWISH_API_BASEURL_STAGE,
//		'live'  => SWISH_API_BASEURL_STAGE,
		// phpcs:ignore Squiz.PHP.CommentedOutCode.Found
		// 'stage' => SWISH_API_BASEURL_STAGE,
		// phpcs:ignore Squiz.PHP.CommentedOutCode.Found
		// 'live'  => SWISH_API_BASEURL_LIVE,
//	);

	/**
	 * Active API type
	 *
	 * @var string api type
	 */
	private $api_type;
	private array $blocks_checkout;

	/**
	 * Constructor method for initializing the payment gateway.
	 *
	 * Sets up the gateway ID, title, description, supported features, configuration settings,
	 * API endpoint, and initializes the API interface. It also handles saving the settings
	 * and enqueues custom admin styles.
	 *
	 * @return void
	 *
	 * @throws \Exception If the provided API type is invalid.
	 */
	public function __construct() {
		$this->id         = 'wetail_swish';
		$this->icon       = '';
		$this->has_fields = true;

		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
		$this->method_title = __( 'Swish payments', 'wetail-payments-swish' );
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
		$this->method_description = __( 'Allow customers to pay with Swish commerce', 'wetail-payments-swish' );

		$this->supports = array(
			'products',
			'refunds',
		);

		// Load settings.
		$this->init_form_fields();
		$this->init_settings();

		$this->enabled     = $this->get_option( 'enabled' );
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->merchant_id = $this->get_option( 'merchant_id' );
		$this->northmill_client_id = $this->get_option( 'northmill_client_id' );
		$this->api_type    = $this->get_option( 'api_type' );
		$this->endpoints = Wetail_Payments_Swish_Utils::get_endpoints();

		if ( ! array_key_exists( $this->api_type, $this->endpoints ) ) {
			throw new \Exception( 'Invalid API type: ' . $this->api_type, 500 );
		}
		$this->api_base_url = $this->endpoints[ $this->api_type ];

		$this->api_intrerface = Wetail_Payments_Swish_API::instance( $this->api_base_url, $this->merchant_id );



		// Save settings.
		add_action(
			'woocommerce_update_options_payment_gateways_' . $this->id,
			array(
				$this,
				'process_admin_options',
			)
		);

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'add_payments_scripts' ) );
	}


    /**
     * Processes a refund for a given order.
     *
     * @param  int        $order_id Order ID.
     * @param  float|null $amount Refund amount.
     * @param  string     $reason Refund reason.
     * @return bool|\WP_Error True or false based on success, or a WP_Error object.
     */
    public function process_refund( $order_id, $amount = null, $reason = '' ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            Wetail_Payments_Swish::log( 'Somehow order not found', \WC_Log_Levels::ERROR );

	        return new \WP_Error( 'error', __( 'Order not found', 'wetail-payments-swish' ) );
        }

        //region date check
        // Check if the payment date allows for a refund.
        $payment_date = $order->get_date_paid();
        if ( ! $payment_date ) {
            Wetail_Payments_Swish::log( 'Order does not have a payment date', \WC_Log_Levels::WARNING );
            $order->add_order_note( 'Refund failed: Payment date is missing.' );

			return new \WP_Error( 'error', __( 'Refund failed: Payment date is missing.', 'wetail-payments-swish' ) );
        }

        $current_date = new \DateTime();
        $payment_date = new \DateTime( $payment_date );
        $interval     = $payment_date->diff( $current_date );

        // Calculate total months
        $total_months = ( $interval->y * 12 ) + $interval->m;

        if ( $total_months > 13 ) {
            Wetail_Payments_Swish::log( 'Refund not allowed: Payment exceeds 13 months limit', \WC_Log_Levels::WARNING );
            $order->add_order_note( 'Refund failed: Payment exceeds the 13 months limit.' );

			return new \WP_Error( 'error', __( 'Refund failed: Payment exceeds the 13 months limit.', 'wetail-payments-swish' ) );
        }
        //endregion

        //region original payment reference check
        if ( ! $order->get_meta( Wetail_Payments_Swish_Utils::prefix( 'payment_request_uuid' ) ) ) {
            Wetail_Payments_Swish::log( 'Refund not allowed: Missing original payment reference', \WC_Log_Levels::WARNING );
            $order->add_order_note( 'Refund failed: Missing Swish payment reference.' );

			return new \WP_Error( 'error', __( 'Refund failed: Missing Swish payment reference.', 'wetail-payments-swish' ) );
        }
        //endregion

        //region refund total check
        // Check if the refund amount is valid (positive and not greater than the original payment)
        if ( $amount <= 1 ) {
            Wetail_Payments_Swish::log( 'Refund not allowed: Invalid amount', \WC_Log_Levels::WARNING );
            $order->add_order_note( 'Refund failed: Amount must be greater or equal than 1 SEK.' );

			return new \WP_Error( 'error', __( 'Refund failed: Amount must be greater or equal than 1 SEK.', 'wetail-payments-swish' ) );
        }

        // Get total refunded amount so far
        $total_refunded = floatval( $order->get_total_refunded() );
        $order_total    = $order->get_total();

        // Check if this refund would exceed the original payment amount
        if ( $total_refunded > $order_total ) {
			//total_refunded already includes current refund, so we check only total_refunded but not sum of total_refunded and amount
            Wetail_Payments_Swish::log( 'Refund not allowed: Total refund amount would exceed original payment', \WC_Log_Levels::WARNING );
	        Wetail_Payments_Swish::log( 'Numbers were: $total_refunded: ' . $total_refunded . ', $amount: ' . $amount . ', $order_total: ' . $order_total, \WC_Log_Levels::DEBUG );
            $order->add_order_note( 'Refund failed: Total refund amount would exceed original payment.' );

			return new \WP_Error( 'error', __( 'Refund failed: Total refund amount would exceed original payment.', 'wetail-payments-swish' ) );
        }
        //endregion

        //region currency check
        // Check if the currency matches (Swish only supports SEK)
        if ( $order->get_currency() !== 'SEK' ) {
            Wetail_Payments_Swish::log( 'Refund not allowed: Invalid currency', \WC_Log_Levels::WARNING );
            $order->add_order_note( 'Refund failed: Swish only supports SEK currency.' );

			return new \WP_Error( 'error', __( 'Refund failed: Swish only supports SEK currency.', 'wetail-payments-swish' ) );
        }
        //endregion

        $create_result = $this->api_intrerface->create_refund_from_order( $order, $amount, $reason );

        if ( is_wp_error( $create_result ) ) {
            Wetail_Payments_Swish::log( $create_result->get_error_message(), \WC_Log_Levels::ERROR );
            $order->add_order_note( 'Refund creation failed while creating: ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $create_result->get_error_message() ) );

			return new \WP_Error( 'error', sprintf( __( 'Refund creation failed while creating: %s', 'wetail-payments-swish' ), $create_result->get_error_message() ) );
        }

        $refund_request_uuid = $create_result[ 'uuid' ];
        $get_result       = $this->api_intrerface->get_refund_request( $refund_request_uuid );

        if ( is_wp_error( $get_result ) ) {
            Wetail_Payments_Swish::log( 'Error getting refund request: ' . $get_result->get_error_message(), \WC_Log_Levels::ERROR );
            $order->add_order_note( 'Refund creation failed while getting: ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $get_result->get_error_message() ) );

			return new \WP_Error( 'error', sprintf( __( 'Refund creation failed while getting: %s', 'wetail-payments-swish' ), $get_result->get_error_message() ) );
        }

        Wetail_Payments_Swish::debug( $get_result );
        $status = $get_result[ 'status' ];
        if ( 'ERROR' === $status ) {
            $error_code    = Wetail_Payments_Swish_Utils::sanitize_error_code_for_note($get_result[ 'errorCode' ] ?? 'Unknown code');
            $error_message = $get_result[ 'errorMessage' ] ?? 'Unknown message';
            Wetail_Payments_Swish::log( 'Refund creation failed with error code: ' . $error_code . ' and message: ' . $error_message, \WC_Log_Levels::ERROR );
            $order->add_order_note( 'Refund creation failed with error code: ' . Wetail_Payments_Swish_Utils::sanitize_error_code_for_note( $error_code ) . ' and message: ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $error_message ) );

			return new \WP_Error( 'error', __( 'Refund creation failed with error code: ' . $error_code . ' and message: ' . $error_message, 'wetail-payments-swish' ) );
        }

        if ( 'PAID' === $status ) {
            Wetail_Payments_Swish::log( 'Refund created successfully with UUID ' . $refund_request_uuid );
            $order->add_order_note( 'Refund created successfully with UUID ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $refund_request_uuid ) );
        } else {
            Wetail_Payments_Swish::log( 'Refund created successfully with UUID ' . $refund_request_uuid . ', but not yet completed' );
            $order->add_order_note( 'Refund created successfully with UUID ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $refund_request_uuid ) . ', but not yet completed' );
        }


        if ( ! is_array( self::$runtime_data ) ) {
            self::$runtime_data = array();
        }
        self::$runtime_data[ $order_id ] = array(
            'create_result' => $create_result,
            'get_result'    => $get_result,
        );
        add_action( 'woocommerce_order_refunded', array( __CLASS__, 'enrich_order_refund_with_meta' ), 10, 2 );
//		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'check_swish_refund_status' ), 10, 2 );

        return true;
    }


    /**
     * Enriches a refund associated with an order by adding specific meta data.
     * Logs actions and ensures the specified refund is updated with the required information.
     * This method is intended to execute immediately and manages runtime data.
     *
     * @param int $order_id The ID of the order associated with the refund.
     * @param int $refund_id The ID of the refund to be enriched with meta data.
     *
     * @return void
     */
    public static function enrich_order_refund_with_meta( $order_id, $refund_id ) {
        //this supposed to be executed immediately
        Wetail_Payments_Swish::log( func_get_args(), \WC_Log_Levels::INFO );
        remove_action( 'woocommerce_order_refunded', array( __CLASS__, 'enrich_order_refund_with_meta' ), 10 );

        if ( ! in_array( $order_id, array_keys( self::$runtime_data ) ) ) {
            Wetail_Payments_Swish::log( 'order_id not found in runtime data', \WC_Log_Levels::WARNING );

            return;
        }

        $refund = wc_get_order($refund_id);
        if($refund){
            $refund->add_meta_data( Wetail_Payments_Swish_Utils::prefix( 'refund_uuid' ), self::$runtime_data[ $order_id ][ 'create_result' ][ 'uuid' ] );
            $refund->save_meta_data();
            Wetail_Payments_Swish::log( 'Refund enriched with meta.', \WC_Log_Levels::INFO );
            as_schedule_single_action( time() + Wetail_Payments_Swish_Admin::refund_check_interval, Wetail_Payments_Swish_Utils::prefix( 'check_swish_refund_status' ), array(
                $order_id,
                $refund_id
            ) );
            return;
        }
        Wetail_Payments_Swish::log( 'Refund not found in order.', \WC_Log_Levels::WARNING );
    }

    /**
     * Retrieves the refund details for a given refund request UUID.
     *
     * @param string $refund_request_uuid The unique identifier of the refund request to retrieve.
     *
     * @return array|\WP_Error The decoded refund request data as an associative array, or a WP_Error object on failure.
     */
    public function get_refund( $refund_request_uuid ) {
        return $this->api_intrerface->get_refund_request( $refund_request_uuid );
    }

	/**
	 * Sets the blocks checkout context with the provided parameters.
	 *
	 * @param mixed $context The context data related to the blocks checkout.
	 * @param mixed $result The result or status to be stored in the checkout context.
	 * @param mixed $blocks_gw The data associated with the blocks gateway.
	 *
	 * @return void
	 */
	public function set_blocks_checkout_context( $context, $result, $blocks_gw ) {
		$this->blocks_checkout = array(
			'context' => $context,
			'result'  => $result,
			'gw'      => $blocks_gw,
		);
	}

	public function payment_fields() {
		include PATH . '/includes/templates/swish-payment-fields.php';
	}

	/**
	 * Determines if the setup is required by checking if the merchant ID is not set.
	 *
	 * @return bool Returns true if the merchant ID is empty, indicating setup is needed; otherwise, false.
	 */
	public function needs_setup() {
		return empty( $this->merchant_id );
	}

	public function admin_options() {
		echo '<div class="wetail-swish-settings-wrapper">';

		echo '<div class="wetail-swish-settings__main">';
		parent::admin_options();
		echo '</div>';

		echo '<div class="wetail-swish-settings__sidebar">';
		$this->render_sidebar();
		echo '</div>';

		echo '</div>';
	}

	public function render_sidebar(): void {
		require_once PATH . '/includes/templates/swish-payments-sidebar.php';
	}

	/**
	 * Initializes the form fields for the payment gateway settings.
	 *
	 * @return void Does not return any value. Configures the form fields with predefined settings.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'                 => array(
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'title'       => __( 'Enable/Disable', 'wetail-payments-swish' ),
				'type'        => 'checkbox',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'label'       => __( 'Enable Swish payments', 'wetail-payments-swish' ),
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'description' => __( 'Turn on or off Swish payments', 'wetail-payments-swish' ),
				'default'     => 'no',
				'desc_tip'    => true,
			),
			'enable_debug'            => array(
				'title'       => __( 'Enable debug logging', 'wetail-payments-swish' ),
				'type'        => 'checkbox',
				'label'       => __( 'Activate debug', 'wetail-payments-swish' ),
				'description' => __( 'Activate debug logging for troubleshooting', 'wetail-payments-swish' ),
				'default'     => 'no',
				'desc_tip'    => true
			),
			'api_type'                => array(
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'title'       => __( 'Live or test mode', 'wetail-payments-swish' ),
				'type'        => 'select',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'description' => __(
					'Merchant Swish Simulator = Just simulating the purchase<br>Stage = Test mode (Test with test Swish-app and test BankID)<br>Live = Receive live payments from customers',
					'wetail-payments-swish'
				),
				'default'     => 'msc',
				'options'     => array(
					'msc'        => __( 'Merchant Swish Simulator (Test purchases)', 'wetail-payments-swish' ),
					'stage'      => __( 'Stage', 'wetail-payments-swish' ),
					'production' => __( 'Live', 'wetail-payments-swish' ),
				),
				'desc_tip'    => true,
			),
			'northmill_client_id'     => array(
				'title'       => __( 'Northmill Swish contract ID', 'wetail-payments-swish' ),
				'type'        => 'text',
				'description' => __('The contract ID starts with B2B and is referred to as application ID in your welcome email. You can log in to the Northmill portal and download the Swish contract under Documents. The filename of the downloaded contract is your contract ID!', 'wetail-payments-swish', 'wetail-payments-swish' ),
				'default'     => '',
				'desc_tip'    => true
			),
			'merchant_id'             => array(
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'title'       => __( 'Swish number', 'wetail-payments-swish' ),
				'type'        => 'text',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'description' => __( 'Your public Swish number', 'wetail-payments-swish' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'title'                   => array(
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'title'       => __( 'Title', 'wetail-payments-swish' ),
				'type'        => 'text',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'description' => __( 'Give the payments option a name.', 'wetail-payments-swish' ),
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'default'     => __( 'Pay with Swish', 'wetail-payments-swish' ),
				'desc_tip'    => true,
			),
			'description'             => array(
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'title'       => __( 'Description', 'wetail-payments-swish' ),
				'type'        => 'textarea',
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				'description' => __( 'Add custom additional description for the payment option.', 'wetail-payments-swish' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'section_settings'        => array(
				'title'       => __( 'Settings', 'wetail-payments-swish' ),
				'type'        => 'title',
				'description' => '',
			),
			'mobile_payment_settings' => array(
				'title'       => __( 'Mobile payment settings', 'wetail-payments-swish' ),
				'type'        => 'select',
				'description' => __( 'Select how mobile payments behave.', 'wetail-payments-swish' ),
				'default'     => 'app',
				'options'     => array(
					'app'  => __( 'Show Open Swish App Button (Recommended)', 'wetail-payments-swish' ),
					'none' => __( 'Do nothing', 'wetail-payments-swish' ),
				),
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Adds custom inline styles for WooCommerce admin fields on the checkout settings page.
	 *
	 * This method applies specific styles to input and textarea fields in the WooCommerce admin checkout
	 * settings section for better formatting based on design requirements.
	 *
	 * @return void
	 */
	public static function add_payments_scripts(): void {
		if ( ! is_admin() ) {
			return;
		}

		if ( empty( $_GET[ 'page' ] ) || empty( $_GET[ 'tab' ] ) || empty( $_GET[ 'section' ] ) ) {
			return;
		}

		if ( 'wc-settings' === $_GET[ 'page' ] && 'checkout' === $_GET[ 'tab' ] && 'wetail_swish' === $_GET[ 'section' ] ) {
			/**
			 * Styles according to design for input and textarea
			 */

			wp_enqueue_style( SLUG . '-admin-payments', URL . '/assets/css/admin-payments.min.css', null, VERSION . '-' . filemtime( PATH . '/assets/css/admin-payments.min.css' ) );
		}
	}

	/**
	 * Validates the merchant ID field by checking its validity and returning an appropriate result.
	 *
	 * @param string $key The key of the field being validated.
	 * @param string $value The value of the merchant ID to validate.
	 *
	 * @return string Returns the valid merchant ID value if validation is successful, otherwise an empty string.
	 */
	public function validate_merchant_id_field( $key, $value ) {
		$result = $this->validate_swish_merchant_id( $value );

		if ( ! $result[ 'valid' ] ) {
			WC_Admin_Settings::add_error( $result[ 'error' ] );

			return '';
		}

		return $value;
	}

	public function validate_northmill_client_id_field( $key, $value ) {
		// Trim the value to remove any whitespace
		$value = trim( $value );

		if ( empty( $value ) ) {
			WC_Admin_Settings::add_error( __( 'Northmill Swish contract ID is required.', 'wetail-payments-swish' ) );
			return '';
		}

		// Check if the format matches B2B0000 followed by digits
		if ( ! preg_match( '/^B2B0000\d+$/', $value ) ) {
			WC_Admin_Settings::add_error(
				sprintf(__( 'Enter a valid Northmill Swish contract ID or %s', 'wetail-payments-swish' ), '<a target="_blank" href="' . Wetail_Payments_Swish_Admin::get_nortnmill_ref_url() . '">' . __('create an account with Northmill', 'wetail-payments-swish') . '</a>')
			);
			return '';
		}

		return $value;

	}


	/**
	 * Validates the Swish Merchant ID.
	 *
	 * @param string $swish_merchant_id Merchant ID to validate.
	 *
	 * @return array Validation result with 'valid' and 'error' keys.
	 */
	private function validate_swish_merchant_id( string $swish_merchant_id ): array {
		if ( preg_match( '/^\d+$/', $swish_merchant_id ) !== 1 ) {
			return array(
				'valid' => false,
				'error' => __('Swish number must contain only numbers with no letters or special characters.', 'wetail-payments-swish'),
			);
		}

		// Ensure it is exactly 10 digits long.
		if ( strlen( $swish_merchant_id ) !== 10 ) {
			return array(
				'valid' => false,
				'error' => __('Invalid format for swish number. Expected 10 digits.', 'wetail-payments-swish'),
			);
		}

		// Validate the Merchant ID using the Luhn algorithm.
		if ( ! self::is_valid_luhn( $swish_merchant_id ) ) {
			return array(
				'valid' => false,
				'error' => __('Invalid check digit. Please verify your Swish number.', 'wetail-payments-swish'),
			);
		}

		return array( 'valid' => true );
	}

	/**
	 * Validates the number against the Luhn algorithm.
	 *
	 * @param string $num Number to validate.
	 *
	 * @return bool True if valid according to Luhn's algorithm.
	 */
	private static function is_valid_luhn( string $num ): bool {
		$sum    = 0;
		$digits = str_split( $num );
		$length = count( $digits );

		for ( $i = 0; $i < $length; $i ++ ) {
			$digit = (int) $digits[ $length - 1 - $i ];
			if ( ( $i % 2 ) === 1 ) {
				$digit *= 2;
				if ( $digit > 9 ) {
					$digit -= 9;
				}
			}
			$sum += $digit;
		}

		return ( $sum % 10 ) === 0;
	}

	/**
	 * Creates a payment request based on the given order details.
	 *
	 * @param mixed $order The order object or order ID to create a payment request for.
	 *
	 * @return mixed The response from the API interface after creating the payment request.
	 */
	public function create_payment_request( $order, $swish_number = false ) {
		$order = wc_get_order( $order );

		return $this->api_intrerface->create_payment_request_from_order( $order, $swish_number );
	}

	/**
	 * Processes payment by validating and creating a Swish payment request.
	 *
	 * @param int $order_id The ID of the WooCommerce order to process payment for.
	 *
	 * @return array An associative array containing the result of the payment process:
	 *               'result' can be 'success' or 'failure'.
	 *               'redirect' contains the payment page URL if successful.
	 *               'message' contains an error message in case of failure.
	 * @throws \Exception for woocommerce <9.7.0 if blocks checkout is used and error in payment flow
	 */
	public function process_payment( $order_id ) {
		$swish_number = isset( $_POST[ 'wetail_swish_phone' ] ) ? sanitize_text_field( $_POST[ 'wetail_swish_phone' ] ) : '';
		$is_blocks_checkout = false;
		if ( ! $swish_number ) {
			if ( doing_action( 'woocommerce_rest_checkout_process_payment_with_context' ) ) {
				$order               = wc_get_order( $order_id );
				$blocks_phone_number = $order->get_meta( '_wc_other/namespace/wetail_swish_phone' );
				if ( $blocks_phone_number ) {
					Wetail_Payments_Swish::log( 'Using phone number because of woocommerce blocks context.' );
					$swish_number = $blocks_phone_number;
					$is_blocks_checkout = true;
				}
			}
		}

		if(!\WC_Blocks_Utils::has_block_in_page( wc_get_page_id('checkout'), 'woocommerce/checkout' ) && !$swish_number){
			$message = __( 'Please enter your phone number used for Swish.', 'wetail-payments-swish' );
			if ( version_compare( WC()->version, '9.7.0', '<' ) && $is_blocks_checkout ) {
				Wetail_Payments_Swish::log( 'Backward WC compatibility (installed: ' . WC()->version . '), throw message to display.' );
				throw new \Exception( $message, 400 );
			}
			Wetail_Payments_Swish_Utils::maybe_wc_add_notice( $message, 'error' );
			return array(
				'result' => 'failure',
				'message' => __( 'Please enter your phone number used for Swish.', 'wetail-payments-swish' ),
			);
		}

		// Validate Swedish phone format here (not at field registration) so the
		// check only applies when Swish is the chosen payment method.
		$swish_number = preg_replace( '/\s+/', '', trim( (string) $swish_number ) );
		if ( $swish_number && ! Wetail_Payments_Swish_Checkout::is_swedish_phone_valid( $swish_number ) ) {
			$message = __( 'Please provide a valid Swedish phone number. Accepted formats: +46701234567 or 0701234567.', 'wetail-payments-swish' );
			if ( version_compare( WC()->version, '9.7.0', '<' ) && $is_blocks_checkout ) {
				Wetail_Payments_Swish::log( 'Backward WC compatibility (installed: ' . WC()->version . '), throw message to display.' );
				throw new \Exception( $message, 400 );
			}
			Wetail_Payments_Swish_Utils::maybe_wc_add_notice( $message, 'error' );
			return array(
				'result'  => 'failure',
				'message' => $message,
			);
		}

		$payment_request = $this->create_payment_request( $order_id, $swish_number );

		if ( is_wp_error( $payment_request ) ) {
			Wetail_Payments_Swish::log( $payment_request->get_error_message(), \WC_Log_Levels::ERROR );
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
			$data = $payment_request->get_error_data();
			$message = '';
			if ( is_array( $data ) && isset( $data[ 'swish_code' ] ) && $data[ 'swish_code' ] && $explained = Wetail_Payments_Swish_Utils::explain_error_code( $data[ 'swish_code' ], true ) ) {
				$message = $explained;
				//Wetail_Swish::log('Explained.');
			} else {
				$message = __( 'Something went wrong, please try again.', 'wetail-payments-swish' );
				//Wetail_Swish::log('Default.');
			}
			Wetail_Payments_Swish_Utils::maybe_wc_add_notice( $message, 'error' );


			if ( version_compare( WC()->version, '9.7.0', '<' ) && $is_blocks_checkout ) {
				Wetail_Payments_Swish::log( 'Backward WC compatibility (installed: ' . WC()->version . '), throw message to display.' );
				throw new \Exception( $message, 400 );
			}

			return array(
				'result' => 'failure',
				'message' => $message, // used in wc >=9.7.0
			);
		}

		return array(
			'result'   => 'success',
			'redirect' => $this->get_payment_page( $order_id ),
		);
	}

	/**
	 * Generates the payment page URL for a given order ID.
	 *
	 * @param int $order_id The ID of the order for which the payment page URL is to be generated.
	 *
	 * @return string The URL of the payment page corresponding to the specified order ID.
	 */
	private function get_payment_page( int $order_id ) {
		$nonce = wp_create_nonce( Wetail_Payments_Swish_Utils::prefix( 'swish-payment-nonce-' . $order_id ) );

		return home_url( '/wetail-payments-swish/?order_id=' . $order_id . '&nonce=' . $nonce );
	}

	/**
	 * Retrieves the payment request for the specified order.
	 *
	 * @param mixed $order The order object or ID for which the payment request is being retrieved.
	 *
	 * @return mixed The payment request data obtained through the API interface.
	 */
	public function get_payment_request( $order ) {
		$order = wc_get_order( $order );
		$uuid  = $order->get_meta( Wetail_Payments_Swish_Utils::prefix( 'payment_request_uuid' ) );

		return $this->api_intrerface->get_payment_request( $uuid );
	}

	/**
	 * Retrieves the payment request status for a given order.
	 *
	 * @param mixed $order The order for which the payment request status is being retrieved.
	 *
	 * @return string Returns the status of the payment request if available; otherwise, 'UNKNOWN'.
	 */
	public function get_payment_request_status( $order ) {
		$request = $this->get_payment_request( $order );
		if ( is_wp_error( $request ) || ! isset( $request[ 'status' ] ) ) {
			Wetail_Payments_Swish::log( $request->get_error_message(), \WC_Log_Levels::ERROR );

			return 'UNKNOWN';
		}

		return $request[ 'status' ];
	}

	/**
	 * Checks if the payment for a given order has been completed.
	 *
	 * @param mixed $order The order object or identifier for which the payment status needs to be checked.
	 *
	 * @return bool Returns true if the payment status is 'PAID'; otherwise, false.
	 */
	public function is_payment_completed( $order ) {
		$status = $this->get_payment_request_status( $order );

		return 'PAID' === $status;
	}

	public function generate_test_configuration_button_html(): string {
		ob_start();

		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<?php _e( 'Test Swish Configuration', 'wetail-payments-swish' ); ?>
			</th>
			<td class="forminp">
				<button type="button" class="button button-secondary" id="test-swish-configuration">
					<?php _e( 'Test configuration', 'wetail-payments-swish' ); ?>
				</button>
				<span id="swish-test-result" style="margin-left: 10px;"></span>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}
}
