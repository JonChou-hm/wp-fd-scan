<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ZeroCookiePC_Stripe_Checkout {
	const ACTION = 'zerocookiepc_start_checkout';
	const NONCE_ACTION = 'zerocookiepc_start_checkout_nonce';

	private $api_base_url;

	public function __construct( $api_base_url ) {
		$this->api_base_url = untrailingslashit( (string) $api_base_url );
	}

	public function init() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_checkout_start' ) );
	}

	public function handle_checkout_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}

		check_admin_referer( self::NONCE_ACTION );

		$domain = zerocookiepc_get_license_domain();
		$email  = get_option( 'admin_email' );
		$plan   = isset( $_POST['plan'] ) ? sanitize_text_field( wp_unslash( $_POST['plan'] ) ) : 'basic';
		$manage_payments = isset( $_POST['manage_payments'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['manage_payments'] ) );

		if ( empty( $domain ) || empty( $email ) ) {
			$this->redirect_back_with_error( 'Missing domain or email' );
		}

		if ( ! $manage_payments && empty( get_option( 'zerocookiepc_billing_secret' ) ) ) {
			if ( ! zerocookiepc_register_site( $plan ) ) {
				$this->redirect_back_with_error( 'Site registration failed' );
			}
		}

		$response = wp_remote_post(
			$this->api_base_url . '/create-checkout-session',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'domain'          => $domain,
						'email'           => $email,
						'plan'            => $plan,
						'manage_payments' => $manage_payments,
						'success_url'     => home_url( '/?zerocookiepc_checkout=success' ),
						'cancel_url'      => home_url( '/?zerocookiepc_checkout=cancel' ),
						'return_url'      => admin_url( 'admin.php?page=zerocookiepc-plugin&tab=subscription' ),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->redirect_back_with_error( $response->get_error_message() );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$body = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) || empty( $body['url'] ) ) {
			$message = ( is_array( $body ) && ! empty( $body['error'] ) ) ? (string) $body['error'] : 'Stripe session request failed';
			$this->redirect_back_with_error( $message );
		}

		add_filter( 'allowed_redirect_hosts', array( $this, 'allow_stripe_redirect_host' ) );

		wp_safe_redirect( esc_url_raw( $body['url'] ) );
		exit;
	}

	public function allow_stripe_redirect_host( $hosts ) {
		$hosts[] = 'checkout.stripe.com';
		$hosts[] = 'billing.stripe.com';
		return array_unique( $hosts );
	}

	private function redirect_back_with_error( $message ) {
		$url = add_query_arg(
			array(
				'page'           => 'zerocookiepc-plugin',
				'tab'            => 'subscription',
				'checkout_error' => rawurlencode( (string) $message ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
