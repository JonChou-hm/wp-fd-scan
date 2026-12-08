<?php
/**
 * Electro Theme Integration
 *
 * Replaces Electro's navbar search with the Neuroon widget using
 * theme-native hooks. No CSS selectors or JS hacks needed.
 *
 * Hooks used:
 * - electro_use_third_party_navbar_search (filter) — tells Electro to yield the navbar search slot
 * - electro_navbar_search_third_party (action) — renders custom search form in that slot
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Electro {

	/**
	 * Initialize Electro integration.
	 */
	public static function init() {
		add_filter( 'electro_use_third_party_navbar_search', '__return_true', 10 );
		add_action( 'electro_navbar_search_third_party', array( __CLASS__, 'render_search' ), 10 );
	}

	/**
	 * Render Neuroon search widget in Electro's navbar search slot.
	 */
	public static function render_search() {
		if ( ! class_exists( 'Neuroon_Widget_Manager' ) ) {
			return;
		}

		echo wp_kses( Neuroon_Widget_Manager::render( array(
			'layout' => Neuroon_Widget_Seamless::get_layout(),
			'theme'  => Neuroon_Widget_Seamless::get_theme(),
			'id'     => 'neuroon-electro-navbar',
			'class'  => 'neuroon-seamless-replacement neuroon-theme-electro',
		) ), Neuroon_Widget_Manager::get_allowed_html() );
	}
}
