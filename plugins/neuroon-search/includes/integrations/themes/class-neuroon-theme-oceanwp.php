<?php
/**
 * OceanWP Theme Integration
 *
 * OceanWP uses get_search_form() for inline search but renders its
 * dropdown and overlay search forms via custom templates. This module
 * adds selectors for both the dropdown and overlay variants.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Oceanwp {

	public static function init() {
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Add OceanWP-specific selectors for dropdown and overlay search.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '#searchform-dropdown form';
		$selectors[] = '#searchform-overlay form';
		$selectors[] = '.header-searchform-wrap form';
		return $selectors;
	}
}
