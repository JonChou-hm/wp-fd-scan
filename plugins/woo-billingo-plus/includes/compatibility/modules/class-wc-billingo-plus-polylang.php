<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

//Polylang Compatibility
class WC_Billingo_Plus_Polylang_Compatibility {

	public static function init() {
		add_filter( 'wc_billingo_plus_invoice', array( __CLASS__, 'change_language' ), 10, 2 );
		add_filter( 'wc_billingo_plus_invoice_line_item', array( __CLASS__, 'change_item_language'), 10, 4);
		add_filter( 'wc_billingo_plus_get_order_language', array( __CLASS__, 'get_language'), 10, 2);
	}
	public static function change_language( $invoice, $order ) {
		if($locale = pll_get_post_language($order->get_id(), 'slug')) {
			$locale = substr($locale, 0, 2);
			$supported_locales = WC_Billingo_Plus_Helpers::get_supported_languages();
			$supported_locales = array_keys($supported_locales);
			
			if($locale && in_array($locale, $supported_locales)) {
				$invoice['language'] = $locale;
			}
		}
		return $invoice;
	}

	public static function change_item_language($tetel, $order_item, $order, $szamla) {
		if($locale = pll_get_post_language($order->get_id(), 'slug')) {
			$tetel['name'] = htmlspecialchars_decode(wp_strip_all_tags(pll_translate_string((string)$tetel['name'], $locale)));
		}
		return $tetel;
	}
	public static function get_language($lang_code, $order) {
		if($locale = pll_get_post_language($order->get_id(), 'slug')) {
			$locale = substr($locale, 0, 2);
			$supported_locales = WC_Billingo_Plus_Helpers::get_supported_languages();
			$supported_locales = array_keys($supported_locales);
			if($locale && in_array($locale, $supported_locales)) {
				$lang_code = $locale;
			}
		}
		return $lang_code;
	}

}

WC_Billingo_Plus_Polylang_Compatibility::init();