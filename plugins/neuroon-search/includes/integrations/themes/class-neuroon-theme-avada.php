<?php
/**
 * Avada Theme Integration
 *
 * Avada uses Fusion Builder for search rendering, bypassing
 * get_search_form(). This module adds selectors for the Fusion
 * search element and the main menu search dropdown.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Avada {

	public static function init() {
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Add Avada/Fusion-specific selectors.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '.fusion-search-form form';
		$selectors[] = '.fusion-main-menu-search form';
		return $selectors;
	}
}
