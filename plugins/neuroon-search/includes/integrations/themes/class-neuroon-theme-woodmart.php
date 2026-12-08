<?php
/**
 * Woodmart Theme Integration
 *
 * Woodmart has its own AJAX search system without a PHP hook for
 * third-party replacement. Integration is via CSS selectors targeting
 * Woodmart's custom search form classes.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Woodmart {

	public static function init() {
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Add Woodmart-specific selectors.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '.wd-search-form';
		$selectors[] = '.woodmart-search-form';
		$selectors[] = '.wd-search-full-screen';
		return $selectors;
	}
}
