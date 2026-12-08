<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'HIDEPBL_Frontend' ) ) {

	class HIDEPBL_Frontend {

		private static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __clone() {}

		public function __wakeup() {}

		public function __construct() {
			add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'hidepbl_filter_price_html' ), 20, 2 );
			add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'hidepbl_filter_is_purchasable' ), 20, 2 );
			add_filter( 'woocommerce_loop_add_to_cart_link', array( __CLASS__, 'hidepbl_filter_loop_add_to_cart_link' ), 20, 2 );
			add_filter( 'woocommerce_variable_price_html', array( __CLASS__, 'hidepbl_filter_price_html' ), 20, 2 );
		}

		private static function hidepbl_should_hide_for_current_user() {
			$settings = HIDEPBL_Hide_Price_Button_Lite::hidepbl_get_settings();

			$is_guest      = ! is_user_logged_in();
			$matches_role  = false;
			$user          = $is_guest ? null : wp_get_current_user();

			if ( $user instanceof WP_User ) {
				if ( in_array( 'administrator', (array) $user->roles, true ) ) {
					// Never hide from administrators.
					return array(
						'hide_price'  => false,
						'hide_button' => false,
					);
				}
				$extra_role = isset( $settings['extra_role'] ) ? $settings['extra_role'] : '';
				if ( '' !== $extra_role && in_array( $extra_role, (array) $user->roles, true ) ) {
					$matches_role = true;
				}
			}

			$hide_price  = ( 'yes' === $settings['hide_prices_for_guests'] ) && ( $is_guest || $matches_role );
			$hide_button = ( 'yes' === $settings['hide_button_for_guests'] ) && ( $is_guest || $matches_role );

			return array(
				'hide_price'  => $hide_price,
				'hide_button' => $hide_button,
			);
		}

		public static function hidepbl_filter_price_html( $price, $product ) {
			if ( ! ( $product instanceof WC_Product ) ) {
				return $price;
			}
			$state = self::hidepbl_should_hide_for_current_user();
			if ( empty( $state['hide_price'] ) ) {
				return $price;
			}
			$settings    = HIDEPBL_Hide_Price_Button_Lite::hidepbl_get_settings();
			$replacement = isset( $settings['replacement_text'] ) ? $settings['replacement_text'] : '';
			if ( '' === $replacement ) {
				$replacement = __( 'Login to see price', 'hide-price-lite' );
			}
			return '<span class="hidepbl-replacement-price">' . esc_html( $replacement ) . '</span>';
		}

		public static function hidepbl_filter_is_purchasable( $purchasable, $product ) {
			if ( ! ( $product instanceof WC_Product ) ) {
				return $purchasable;
			}
			$state = self::hidepbl_should_hide_for_current_user();
			if ( ! empty( $state['hide_button'] ) ) {
				return false;
			}
			return $purchasable;
		}

		public static function hidepbl_filter_loop_add_to_cart_link( $button, $product ) {
			if ( ! ( $product instanceof WC_Product ) ) {
				return $button;
			}
			$state = self::hidepbl_should_hide_for_current_user();
			if ( ! empty( $state['hide_button'] ) ) {
				return '';
			}
			return $button;
		}
	}

	HIDEPBL_Frontend::instance();
}
