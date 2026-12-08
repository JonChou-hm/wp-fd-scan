<?php
/**
 * Filtrage strict des passerelles de paiement WooCommerce (SEPA vs achats ponctuels).
 * Compatible avec WooCommerce Stripe 11.2+ (Block Checkout et Checkout classique).
 *
 * @package Sovrelis_Sepa_Subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sovrelis_Sepa_Gateway_Filter {

	/**
	 * Identifiants des passerelles SEPA WooCommerce Stripe.
	 *
	 * @var array<int, string>
	 */
	private const SEPA_GATEWAY_IDS = array(
		'stripe_sepa',
		'stripe_sepa_debit',
	);

	/**
	 * Initialise les filtres de passerelles et d'Express Checkout.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_gateways' ), 50 );
		add_filter( 'wc_stripe_express_checkout_params', array( __CLASS__, 'filter_stripe_express_params' ), 50 );
	}

	/**
	 * Verifie que WordPress/WooCommerce a termine wp_loaded et que l'on est sur un tunnel client.
	 */
	private static function is_customer_checkout_context(): bool {
		if ( ! did_action( 'wp_loaded' ) ) {
			return false;
		}
		if ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return false;
		}
		return true;
	}

	/**
	 * Retourne les identifiants de passerelles SEPA reconnus.
	 *
	 * @return array<int, string>
	 */
	public static function get_sepa_gateway_ids(): array {
		return (array) apply_filters( 'sovrelis_sepa_gateway_ids', self::SEPA_GATEWAY_IDS );
	}

	/**
	 * Filtre strictement les passerelles disponibles selon le contenu du panier.
	 *
	 * @param array<string, WC_Payment_Gateway> $available_gateways Passerelles actives.
	 * @return array<string, WC_Payment_Gateway>
	 */
	public static function filter_gateways( array $available_gateways ): array {
		if ( ! self::is_customer_checkout_context() ) {
			return $available_gateways;
		}

		$sepa_ids     = self::get_sepa_gateway_ids();
		$has_sub      = Sovrelis_Sepa_Cart_Guard::cart_has_subscription();
		$restrict_one = ( 'yes' === get_option( 'sovrelis_sepa_restrict_onetime_sepa', 'yes' ) );

		if ( $has_sub ) {
			// Panier d'abonnement : ne conserver que la passerelle SEPA.
			$filtered = array();
			foreach ( $available_gateways as $gateway_id => $gateway ) {
				if ( in_array( $gateway_id, $sepa_ids, true ) ) {
					$filtered[ $gateway_id ] = $gateway;
				}
			}

			return apply_filters( 'sovrelis_sepa_filtered_gateways', $filtered, true, $available_gateways );
		}

		if ( $restrict_one ) {
			// Achat ponctuel : masquer la passerelle SEPA et laisser CB/PayPal disponibles.
			foreach ( $sepa_ids as $sepa_id ) {
				unset( $available_gateways[ $sepa_id ] );
			}
		}

		return apply_filters( 'sovrelis_sepa_filtered_gateways', $available_gateways, false, $available_gateways );
	}

	/**
	 * Masque les boutons Express Checkout (Apple Pay / Google Pay / Link) sur un panier d'abonnement SEPA.
	 *
	 * @param array<string, mixed> $params Parametres Express Checkout.
	 * @return array<string, mixed>
	 */
	public static function filter_stripe_express_params( array $params ): array {
		if ( ! self::is_customer_checkout_context() ) {
			return $params;
		}

		if ( Sovrelis_Sepa_Cart_Guard::cart_has_subscription() && isset( $params['stripe'] ) && is_array( $params['stripe'] ) ) {
			$params['stripe']['is_express_checkout_enabled'] = false;
			$params['stripe']['is_link_enabled']             = false;
			$params['stripe']['is_apple_pay_enabled']        = false;
			$params['stripe']['is_google_pay_enabled']       = false;
			$params['stripe']['is_amazon_pay_enabled']       = false;
		}

		return $params;
	}
}

Sovrelis_Sepa_Gateway_Filter::init();