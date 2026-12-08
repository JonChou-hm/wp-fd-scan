<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Consent {

	const META_KEY = '_neuroon_visitor_consent';
	const GRANTED  = 'granted';
	const DENIED   = 'denied';

	public static function buyer_is_present() {
		if ( ! Neuroon_Conversion_Tracking::is_visitor_request() || ! function_exists( 'WC' ) ) {
			return false;
		}

		$woocommerce = WC();
		if ( ! $woocommerce || empty( $woocommerce->session ) ) {
			return false;
		}

		return false !== $woocommerce->session->get_session_cookie();
	}

	public static function capture( $order ) {
		if ( ! self::buyer_is_present() ) {
			return;
		}

		$stored   = (string) $order->get_meta( self::META_KEY );
		$decision = Neuroon_Widget_Config::is_visitor_tracking_allowed() ? self::GRANTED : self::DENIED;

		if ( '' === $stored ) {
			$order->update_meta_data( self::META_KEY, $decision );
		} elseif ( self::GRANTED === $stored && self::DENIED === $decision ) {
			$order->update_meta_data( self::META_KEY, self::DENIED );
		} else {
			return;
		}

		$order->save();
	}

	public static function allows_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return null;
		}

		return self::decision_allows( (string) $order->get_meta( self::META_KEY ) );
	}

	private static function decision_allows( $stored ) {
		if ( self::GRANTED === $stored ) {
			return true;
		}
		if ( self::DENIED === $stored ) {
			return false;
		}

		return null;
	}
}
