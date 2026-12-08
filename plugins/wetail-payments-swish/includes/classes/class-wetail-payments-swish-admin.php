<?php
/**
 * Admin logic
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use WC_Order;

defined( __NAMESPACE__ . '\PATH' ) || die();

if ( class_exists( __NAMESPACE__ . '\Wetail_Payments_Swish_Admin' ) ) {
	return;
}

/**
 * Handles the initialization of hooks and the integration of the WeTail Swish Payment Gateway into WooCommerce.
 */
final class Wetail_Payments_Swish_Admin {
    const refund_check_interval = 300;

	private static $northmill_ref_url = 'https://northmill.com/se/foretag/app/partner/login?services=swishhandel&code=WETAIL25';

	/**
	 * Init hooks
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'wetail_swish_payment_gateway_init' ) );
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'wetail_add_swish_payment_gateway' ) );


		/**
		 * Onboarding popup
		 */
		add_action( 'wp_ajax_wetail_swish_popup_submit', [ __CLASS__, 'submit_swish_popup_form' ] );
		add_action( 'admin_notices', [ __CLASS__, 'admin_notices' ] );
		//add_action( 'admin_notices', [ __CLASS__, 'maybe_notice_if_dependency_missing_or_has_invalid_version' ] );
		add_action( 'admin_footer', [ __CLASS__, 'print_onboarding_popup' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_enqueue_scripts' ] );
        add_action( Wetail_Payments_Swish_Utils::prefix( 'check_swish_refund_status' ), array(
            __CLASS__,
            'check_swish_refund_status'
        ), 10, 2 );

        // Register WooCommerce Blocks support
        add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_blocks' ) );
        add_action( 'before_woocommerce_init', array( __CLASS__, 'wetail_swish_declare_blocks_compatibility' ) );


		//region CU-869abk9kc
		/**
		 * Personal data export and removal for WooCommerce orders
		 *
		 * @since TBA
		 * @clickup https://app.clickup.com/t/869abk9kc
		 */
		add_filter( 'woocommerce_privacy_export_order_personal_data', array(
			__CLASS__,
			'woocommerce_privacy_export_order_personal_data_filter'
		), 10, 2 );
		add_filter( 'woocommerce_privacy_remove_order_personal_data', array(
			__CLASS__,
			'woocommerce_privacy_remove_order_personal_data_handler'
		), 10, 2 );
		//endregion
	}

	//region CU-869abk9kc

	/**
	 * Filters the personal data exported for WooCommerce orders to include
	 * the Swish phone number metadata, if available.
	 *
	 * @param array $export_data The array of personal data to be exported.
	 * @param int|\WC_Order $order The order object or order ID for which personal data is being exported.
	 *
	 * @return array The filtered export data including Swish phone number if present.
	 *
	 * @since TBA
	 * @clickup https://app.clickup.com/t/869abk9kc
	 */
	public static function woocommerce_privacy_export_order_personal_data_filter( $export_data, $order ) {
		$order = wc_get_order( $order );
		if ( ! $order ) {
			return $export_data;
		}
		$blocks_phone_number = $order->get_meta( '_wc_other/namespace/wetail_swish_phone' );
		if ( $blocks_phone_number ) {
			$export_data[] = array(
				'name'  => __( 'Swish number', 'wetail-payments-swish' ),
				'value' => $blocks_phone_number,
			);
		}

		return $export_data;
	}

	/**
	 * Handles the removal of personal data associated with a WooCommerce order
	 * for privacy-related requests. Deletes specific order meta data.
	 *
	 * @param int|\WC_Order $order The order object or order ID to process.
	 *
	 * @return void
	 *
	 * @since TBA
	 * @clickup https://app.clickup.com/t/869abk9kc
	 */
	public static function woocommerce_privacy_remove_order_personal_data_handler( $order ) {
		$order = wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		$order->delete_meta_data( '_wc_other/namespace/wetail_swish_phone' );
		$order->save();
	}
	//endregion



	public static function register_blocks(): void {
        if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
            return;
        }

        if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry' ) ) {
            return;
        }

        require_once PATH . '/includes/classes/class-wetail-payments-swish-blocks.php';

        add_action(
            'woocommerce_blocks_payment_method_type_registration',
            function ( PaymentMethodRegistry $payment_method_registry ) {
                $payment_method_registry->register( new Wetail_Payments_Swish_Blocks() );
            }
        );
    }

    public static function wetail_swish_declare_blocks_compatibility(): void {
        if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__  );
        }
    }

    /**
     * Checks the status of a Swish refund and handles it accordingly.
     * Logs refund status, updates the order notes, and schedules further checks if necessary.
     *
     * @param int $order_id The ID of the order associated with the refund.
     * @param int $refund_id The ID of the refund to check.
     *
     * @return void
     */
    public static function check_swish_refund_status( $order_id, $refund_id ) {
        Wetail_Payments_Swish::log( func_get_args(), \WC_Log_Levels::INFO );

        $refund = wc_get_order( $refund_id );
        if ( ! $refund ) {
            Wetail_Payments_Swish::log( 'Could not find refund with ID: ' . $refund_id, \WC_Log_Levels::ERROR );

            return;
        }

        $refund_request_uuid = $refund->get_meta( Wetail_Payments_Swish_Utils::prefix( 'refund_uuid' ) );
        if ( empty( $refund_request_uuid ) ) {
            // Not our refund?
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            Wetail_Payments_Swish::log( 'Could not find order with ID: ' . $order_id, \WC_Log_Levels::ERROR );

            return;
        }

        $payment_method_instance = wc_get_payment_gateway_by_order( $order );
        if ( ! $payment_method_instance || ! is_a( $payment_method_instance, WC_Wetail_Payments_Swish_Gateway::class ) ) {
            Wetail_Payments_Swish::log( 'Unexpected payment method class: ' . get_class( $payment_method_instance ), \WC_Log_Levels::WARNING );

            return;
        }

        $get_result = $payment_method_instance->get_refund( $refund_request_uuid );

        if ( is_wp_error( $get_result ) ) {
            Wetail_Payments_Swish::log( 'Postponed refund status check failed: ' . $get_result->get_error_message(), \WC_Log_Levels::ERROR );
            $order->add_order_note( 'Postponed refund status check failed: ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $get_result->get_error_message() ) );

            return;
        }

        Wetail_Payments_Swish_Refund_Processor::process_refund_status( $get_result, $refund );

    }

	public static function sanitize_productcategory_option( $value, $option, $raw_value ): array {
		$value = array_filter( array_map( 'wc_clean', (array) $raw_value ) );

		return $value;
	}

	public static function get_nortnmill_ref_url() {
		return esc_url( self::$northmill_ref_url );
	}

	/**
	 * Initializes the WeTail Swish Payment Gateway by loading the necessary text domain
	 * for translations and including the required gateway class file.
	 *
	 * @return void
	 */
	public static function wetail_swish_payment_gateway_init() {
		$locale = ( is_admin() && function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale() );
		load_textdomain( 'wetail-payments-swish', PATH . '/languages/wetail-payments-swish-' . $locale . '.mo' );

		require_once PATH . '/includes/classes/class-wc-wetail-payments-swish-gateway.php';
	}

	/**
	 * Adds the WeTail Swish Payment Gateway class to the list of available payment methods in WooCommerce.
	 *
	 * @param array $methods An array of existing payment gateway method class names.
	 *
	 * @return array The updated array of payment gateway method class names, including the WeTail Swish Payment Gateway.
	 */
	public static function wetail_add_swish_payment_gateway( $methods ) {
		$methods[] = WC_Wetail_Payments_Swish_Gateway::class;

		return $methods;
	}

	public static function admin_enqueue_scripts(): void {
		$is_onboarding_popup_active = get_option( 'wetail_swish_show_activation_popup', 'no' ) === 'yes';

		wp_enqueue_script( 'jquery-ui-tooltip' );

		wp_enqueue_script( SLUG . '-admin', URL . '/assets/js/admin.min.js', [ 'jquery', 'jquery-ui-tooltip' ], VERSION . '-' . filemtime( PATH . '/assets/js/admin.min.js' ) );
		wp_localize_script( SLUG . '-admin', '__wetail_swish_admin', array(
			'ajax_url'                   => admin_url( 'admin-ajax.php' ),
			'action'                     => 'wetail_swish_popup_submit',
			'northmill_account_url'      => self::get_nortnmill_ref_url(),
			'is_onboarding_popup_active' => $is_onboarding_popup_active,
			'i18n'                       => array(
				'merchant_id_error_message'         => __( 'Enter a valid swish number', 'wetail-payments-swish' ),
				'northmill_client_id_error_message' => sprintf(__( 'Enter a valid Northmill Swish contract ID or %s', 'wetail-payments-swish' ), '<a target="_blank" href="' . Wetail_Payments_Swish_Admin::get_nortnmill_ref_url() . '">' . __('create an account with Northmill', 'wetail-payments-swish') . '</a>'),
				'phone_error_message'               => __( 'Please enter a valid Swedish phone number.', 'wetail-payments-swish' ),
				'email_error_message'               => __( 'Please enter a valid email.', 'wetail-payments-swish' ),
				'field_empty_error_message'         => __( 'This field is required.', 'wetail-payments-swish' ),
			)
		) );

		wp_enqueue_style(
			SLUG . '-wetail-icons',
			URL . '/assets/fonts/wetail-icons/styles.css',
			[],
			VERSION . '_' . filemtime( PATH . '/assets/fonts/wetail-icons/styles.css' )
		);

		wp_enqueue_style( SLUG . '-admin', URL . '/assets/css/admin.min.css', array( SLUG . '-wetail-icons' ), VERSION . '-' . filemtime( PATH . '/assets/css/admin.min.css' ) );
	}

	public static function maybe_notice_if_dependency_missing_or_has_invalid_version() {
		if ( ! Wetail_Payments_Swish_Utils::check_if_dns_resolution_available() ) {
			echo '
			<div class="notice notice-error woocommerce-message wetail-swish-notice wetail-swish-notice-error" style="display: flex; align-items: center; padding: 15px;">
		        <img src="' . URL . '/assets/images/swish/swish-onboarding.svg" alt="Swish" style="height: 58px; margin-right: 28px;">
		        <div>
		            <p style="margin: 0; padding: 0; font-size: 14px;">' . __( 'This environment does not support DNS resolution and swish plugin cannot be used.', 'wetail-payments-swish' ) . '</p>
		        </div>
		    </div>
			';
		}
	}

	public static function admin_notices(): void {
		$is_onboarding_popup_active = get_option( 'wetail_swish_show_activation_popup', 'no' ) === 'yes';

		if ( $is_onboarding_popup_active ) {
			update_option( 'wetail_swish_show_activation_popup', 'no' );

			return;
		}

		if ( self::is_onboarding_fields_setup() ) {
			return;
		}

		echo '
		    <div class="notice notice-info woocommerce-message wetail-swish-notice wetail-swish-notice-info" style="display: flex; align-items: center; padding: 15px;">
		        <img src="' . URL . '/assets/images/swish/swish-onboarding.svg" alt="Swish" style="height: 58px; margin-right: 28px;">
		        <div>
		            <p style="margin: 0; padding: 0; font-size: 14px;">' . __( 'Complete your onboarding to receive payments with Swish', 'wetail-payments-swish' ) . '</p>
		            <a href="#" class="button button-primary wetail-swish-popup__open-btn" style="margin-top: 10px;">' . __( 'Open Wizard', 'wetail-payments-swish' ) . '</a>
		        </div>
		    </div>
	    ';
	}

	public static function is_onboarding_fields_setup(): bool {
		$required_options = [
			'wetail_swish_company_name',
			'wetail_swish_organization_number',
			'wetail_swish_email_contact',
			'wetail_swish_phone_contact'
		];

		// Check each general option
		foreach ( $required_options as $option ) {
			if ( empty( get_option( $option ) ) ) {
				return false;
			}
		}

		$payment_settings = get_option( 'woocommerce_wetail_swish_settings', array() );

		if ( empty( $payment_settings[ 'northmill_client_id' ] ) || empty( $payment_settings[ 'merchant_id' ] ) ) {
			return false;
		}

		return true;

	}

	public static function print_onboarding_popup(): void {
		if ( self::is_onboarding_fields_setup() ) {
			return;
		}

		include_once PATH . '/includes/templates/swish-onboarding-popup.php';
	}

	public static function submit_swish_popup_form(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid operation.', 'wetail-payments-swish' ),
			] );
		}

		$do = sanitize_text_field( $_POST[ 'do' ] ?? '' );

		$required_fields = [];

		if ( $do === 'onboarding' ) {
			$required_fields = [
				'company_name',
				'organization_number',
				'email_contact',
				'phone_contact',
				'northmill_account',
			];
		} elseif ( $do === 'northmill' ) {
			$required_fields = [
				'northmill_client_id',
				'merchant_id',
			];
		} else {
			wp_send_json_error( [
				'message' => __( 'Invalid operation.', 'wetail-payments-swish' ),
			] );
		}

		$errors         = [];
		$sanitized_data = [];

		foreach ( $required_fields as $field ) {
			if ( ! isset( $_POST[ $field ] ) || empty( trim( $_POST[ $field ] ) ) ) {
				$errors[] = sprintf(
					__( 'Missing required field: %s', 'wetail-payments-swish' ),
					$field
				);
			} else {
				$sanitized_data[ $field ] = sanitize_text_field( $_POST[ $field ] );
			}
		}

		if ( $do === 'onboarding' && isset( $sanitized_data[ 'email_contact' ] ) ) {
			if ( ! is_email( $sanitized_data[ 'email_contact' ] ) ) {
				$errors[] = __( 'Invalid email format.', 'wetail-payments-swish' );
			}
		}

		if ( $do === 'onboarding' && isset( $sanitized_data[ 'phone_contact' ] ) ) {
			if ( ! self::is_valid_sweden_phone( $sanitized_data[ 'phone_contact' ] ) ) {
				$errors[] = __( 'Invalid Swedish phone number. Use +46 followed by 8–10 digits.', 'wetail-payments-swish' );
			}
		}

		if ( ! empty( $errors ) ) {
			wp_send_json_error( [
				'message' => __( 'Validation failed.', 'wetail-payments-swish' ),
				'errors'  => $errors,
			] );
		}

		self::submit_data_to_intermediary(
			array(
				'company_name'           => sanitize_text_field( $_POST[ 'company_name' ] ),
				'organisation_number'    => sanitize_text_field( $_POST[ 'organization_number' ] ),
				'email_contact_person'   => sanitize_email( $_POST[ 'email_contact' ] ),
				'phone_contact_person'   => wc_sanitize_phone_number( $_POST[ 'phone_contact' ] ),
				'needs_northmil_account' => $_POST[ 'northmill_account' ] === 'need',
			)
		);

		if ( $do === 'onboarding' ) {
			update_option( 'wetail_swish_company_name', sanitize_text_field( $_POST[ 'company_name' ] ) );
			update_option( 'wetail_swish_organization_number', sanitize_text_field( $_POST[ 'organization_number' ] ) );
			update_option( 'wetail_swish_email_contact', sanitize_email( $_POST[ 'email_contact' ] ) );
			update_option( 'wetail_swish_phone_contact', wc_sanitize_phone_number( $_POST[ 'phone_contact' ] ) );

			wp_send_json_success( [
				'message' => __( 'Form data validated and received successfully.', 'wetail-payments-swish' ),
				'do'      => 'onboarding',
				'data'    => $sanitized_data,
			] );
		}

		if ( $do === 'northmill' ) {
			$payment_settings                          = get_option( 'woocommerce_wetail_swish_settings', array() );
			$payment_settings[ 'northmill_client_id' ] = sanitize_text_field( $_POST[ 'northmill_client_id' ] );
			$payment_settings[ 'merchant_id' ]         = sanitize_text_field( $_POST[ 'merchant_id' ] );
			update_option( 'woocommerce_wetail_swish_settings', $payment_settings );

			wp_send_json_success( [
				'message' => __( 'Form data validated and received successfully.', 'wetail-payments-swish' ),
				'do'      => 'northmill',
				'data'    => $sanitized_data,
			] );
		}

		wp_send_json_error( [
			'message' => __( 'Something was wrong', 'wetail-payments-swish' ),
			'data'    => $sanitized_data,
		] );
	}


	public static function is_valid_sweden_phone( $phone ) {
		return preg_match( '/^(\+46)?([0-9]{7,12})$/', $phone );
	}

	/**
	 * Submits merchant data to an intermediary service via a POST request.
	 *
	 * @param array $array The associative array of merchant data to be submitted.
	 *
	 * @return void
	 */
	private static function submit_data_to_intermediary( array $array ) {
		$url    = SWISH_API_BASEURL_PRODUCTION . '/internal/merchant_data';
		Wetail_Payments_Swish::debug('Payload to be submitted: ' . json_encode($array));
		$result = wp_remote_post(
			$url,
			array(
				'method'      => 'POST',
				'headers'     => array(
					'Content-Type' => 'application/json',
				),
				'body'        => wp_json_encode( $array ),
				'data_format' => 'body',
				'sslverify'   => true,
				'curl_ssl_version' => CURL_SSLVERSION_TLSv1_2,
			)
		);
		if ( is_wp_error( $result ) ) {
			Wetail_Payments_Swish::log( 'Error submitting merchant data: ' . $result->get_error_message() );
		} else {
			$code = wp_remote_retrieve_response_code( $result );
			if ( 200 === $code || 201 === $code ) {
				Wetail_Payments_Swish::log( 'Merchant data submitted successfully' );
			} else {
				Wetail_Payments_Swish::log( 'Error submitting merchant data: ' . wp_remote_retrieve_response_message( $result ) );
			}
		}
	}
}
