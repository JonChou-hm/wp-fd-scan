<?php
/**
 * GeneratePress Theme Integration
 *
 * GeneratePress uses standard get_search_form() which is already
 * filtered by the base seamless class. This module adds the
 * navigation search selector for GP's inline header search.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Generatepress {

	public static function init() {
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Add GeneratePress navigation search selector.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '.navigation-search form';
		return $selectors;
	}
}
