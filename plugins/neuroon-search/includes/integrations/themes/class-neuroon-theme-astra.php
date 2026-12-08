<?php
/**
 * Astra Theme Integration
 *
 * Astra wraps get_search_form() via astra_get_search_form(), so the
 * base seamless filter already catches widget/sidebar search forms.
 * This module adds the header search icon dropdown selector which
 * Astra renders outside the standard get_search_form() flow.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Astra {

	public static function init() {
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Add Astra-specific selectors for the header search icon dropdown.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '.ast-search-menu-icon .search-form';
		$selectors[] = '.ast-header-search';
		return $selectors;
	}
}
