<?php
/**
 * Divi Theme Integration
 *
 * Divi renders search via ET_Builder_Module_Search, bypassing
 * get_search_form(). This module adds selectors for both the
 * Divi Builder search module and the header search icon overlay.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Divi {

	public static function init() {
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Add Divi-specific selectors for builder module and header search.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '.et_search_form_container form';
		$selectors[] = '.et_pb_search form';
		return $selectors;
	}
}
