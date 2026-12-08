<?php
/**
 * Garde-fou panier : identification des produits d'abonnement SEPA et blocage des paniers mixtes.
 *
 * @package Sovrelis_Sepa_Subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sovrelis_Sepa_Cart_Guard {

	/**
	 * Initialise les hooks de validation du panier.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add_to_cart' ), 20, 4 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart_consistency' ), 20 );
	}

	/**
	 * Verifie si un produit (ou sa variation parente) est configure en abonnement SEPA.
	 *
	 * @param int|WC_Product $product Produit ou identifiant produit.
	 */
	public static function is_subscription_product( $product ): bool {
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( (int) $product );
		}
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		if ( 'yes' === $product->get_meta( '_sovrelis_sepa_enabled' ) ) {
			return true;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent instanceof WC_Product && 'yes' === $parent->get_meta( '_sovrelis_sepa_enabled' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Indique si le panier WooCommerce actif contient au moins un abonnement SEPA.
	 */
	public static function cart_has_subscription(): bool {
		if ( ! did_action( 'wp_loaded' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( $product instanceof WC_Product && self::is_subscription_product( $product ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Indique si le panier WooCommerce actif contient au moins un produit ponctuel (hors abonnement).
	 */
	public static function cart_has_onetime_product(): bool {
		if ( ! did_action( 'wp_loaded' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( $product instanceof WC_Product && ! self::is_subscription_product( $product ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Empeche d'ajouter un abonnement et un achat ponctuel dans le meme panier.
	 *
	 * @param bool $passed       Resultat de validation precedent.
	 * @param int  $product_id   ID du produit ajoute.
	 * @param int  $quantity     Quantite ajoutee.
	 * @param int  $variation_id ID de variation eventuel.
	 */
	public static function validate_add_to_cart( bool $passed, int $product_id, int $quantity, int $variation_id = 0 ): bool {
		if ( ! $passed || 'yes' !== get_option( 'sovrelis_sepa_block_mixed_cart', 'yes' ) ) {
			return $passed;
		}

		if ( ! did_action( 'wp_loaded' ) || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $passed;
		}

		$target_id     = $variation_id > 0 ? $variation_id : $product_id;
		$adding_sub    = self::is_subscription_product( $target_id );
		$cart_has_sub  = self::cart_has_subscription();
		$cart_has_once = self::cart_has_onetime_product();

		if ( ( $adding_sub && $cart_has_once ) || ( ! $adding_sub && $cart_has_sub ) ) {
			$default_message = __( 'Your cart already contains an incompatible item: SEPA Direct Debit subscriptions must be ordered separately from one-time purchases.', 'sovrelis-subscriptions-sepa' );
			$message         = (string) apply_filters( 'sovrelis_sepa_mixed_cart_error_message', $default_message, $adding_sub );
			wc_add_notice( $message, 'error' );
			return false;
		}

		return $passed;
	}

	/**
	 * Double verification de coherence avant validation du checkout (panier persistant).
	 */
	public static function check_cart_consistency(): void {
		if ( 'yes' !== get_option( 'sovrelis_sepa_block_mixed_cart', 'yes' ) ) {
			return;
		}

		if ( self::cart_has_subscription() && self::cart_has_onetime_product() ) {
			$default_message = __( 'Your cart mixes a SEPA subscription with a one-time purchase. Please order them separately.', 'sovrelis-subscriptions-sepa' );
			$message         = (string) apply_filters( 'sovrelis_sepa_mixed_cart_error_message', $default_message, true );
			wc_add_notice( $message, 'error' );
		}
	}
}

Sovrelis_Sepa_Cart_Guard::init();