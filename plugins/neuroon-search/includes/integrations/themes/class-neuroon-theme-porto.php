<?php
/**
 * Porto Theme Integration
 *
 * Porto exposes porto_search_form and porto_search_form_content filters,
 * allowing PHP-level search form replacement (similar to Electro).
 * This module replaces Porto's search form server-side (no FOUC)
 * and adds a fallback selector for the popup search variant.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Porto {

	public static function init() {
		add_filter( 'porto_search_form', array( __CLASS__, 'replace_search_form' ), 999 );
		add_filter( 'porto_search_form_content', array( __CLASS__, 'replace_search_form' ), 999 );
		add_filter( 'neuroon_seamless_selectors', array( __CLASS__, 'add_selectors' ) );
	}

	/**
	 * Replace Porto's search form with Neuroon widget via filter.
	 *
	 * @param string $form Original form HTML.
	 * @return string Neuroon widget HTML.
	 */
	public static function replace_search_form( $form ) {
		if ( ! class_exists( 'Neuroon_Widget_Manager' ) ) {
			return $form;
		}

		// Guard against double replacement (filter can fire multiple times)
		if ( strpos( $form, 'neuroon-widget-wrapper' ) !== false ) {
			return $form;
		}

		static $count = 0;
		$count++;

		return wp_kses(
			Neuroon_Widget_Manager::render( array(
				'layout' => Neuroon_Widget_Seamless::get_layout(),
				'theme'  => Neuroon_Widget_Seamless::get_theme(),
				'id'     => 'neuroon-porto-search-' . $count,
				'class'  => 'neuroon-seamless-replacement neuroon-theme-porto',
			) ),
			Neuroon_Widget_Manager::get_allowed_html()
		);
	}

	/**
	 * Add Porto-specific selectors as fallback.
	 *
	 * @param array $selectors Current selector list.
	 * @return array
	 */
	public static function add_selectors( $selectors ) {
		$selectors[] = '.searchform-popup .searchform';
		return $selectors;
	}
}
