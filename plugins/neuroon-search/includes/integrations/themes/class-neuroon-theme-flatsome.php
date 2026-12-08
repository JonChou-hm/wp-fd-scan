<?php
/**
 * Flatsome Theme Integration
 *
 * Flatsome renders its header search via UX Builder elements.
 * With WooCommerce active it calls get_product_search_form(),
 * which is now filtered in the base seamless class.
 * This module adds Flatsome-specific selectors for the header
 * search form and the Magnific Popup search lightbox.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Flatsome {

	public static function init() {
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Add Flatsome-specific selectors.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '.header-search-form .searchform';
		$selectors[] = '.search-lightbox .searchform';
		return $selectors;
	}
}
