<?php
/**
 * Widget Template Functions
 *
 * Global functions for theme developers to render the Neuroon widget.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neuroon_search' ) ) {
	/**
	 * Display the Neuroon search widget.
	 *
	 * @param array $args Optional. Widget configuration options.
	 * @return void
	 */
	function neuroon_search( $args = array() ) {
		if ( ! class_exists( 'Neuroon_Widget_Manager' ) ) {
			return;
		}
		echo wp_kses( get_neuroon_search( $args ), Neuroon_Widget_Manager::get_allowed_html() );
	}
}

if ( ! function_exists( 'get_neuroon_search' ) ) {
	/**
	 * Get the Neuroon search widget HTML.
	 *
	 * @param array $args Optional. Widget configuration options.
	 * @return string Widget HTML.
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- public template tag documented for theme developers; prefixing breaks the public API
	function get_neuroon_search( $args = array() ) {
		if ( ! class_exists( 'Neuroon_Widget_Manager' ) ) {
			return '';
		}
		return Neuroon_Widget_Manager::render( $args );
	}
}

if ( ! function_exists( 'neuroon_search_is_active' ) ) {
	/**
	 * Check if Neuroon search widget is properly configured.
	 *
	 * @return bool True if widget can be used, false otherwise.
	 */
	function neuroon_search_is_active() {
		if ( ! class_exists( 'Neuroon_Widget_Token' ) ) {
			return false;
		}
		return Neuroon_Widget_Token::is_valid_config() && ! Neuroon_Widget_Token::store_has_no_gem();
	}
}
