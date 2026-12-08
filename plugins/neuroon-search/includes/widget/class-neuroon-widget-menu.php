<?php
/**
 * Menu Integration
 *
 * Adds Neuroon Search to WordPress navigation menus.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Widget_Menu {

	const OPTION_ENABLED = 'neuroon_menu_enabled';
	const OPTION_LOCATIONS = 'neuroon_menu_locations';
	const OPTION_POSITION = 'neuroon_menu_position';
	const OPTION_LAYOUT = 'neuroon_menu_layout';
	const OPTION_PLACEHOLDER = 'neuroon_menu_placeholder';

	public static function init() {
		if ( ! self::is_enabled() ) {
			return;
		}

		if ( ! Neuroon_Widget_Token::is_valid_config() || Neuroon_Widget_Token::store_has_no_gem() ) {
			return;
		}

		add_filter( 'wp_nav_menu_items', array( __CLASS__, 'add_search_to_menu' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );

		if ( Neuroon_Search_Placement::is_block_hooks_enabled() && 'available' === Neuroon_Search_Placement::get_navigation_status() ) {
			add_filter( 'hooked_block_types', array( 'Neuroon_Search_Placement', 'add_search_block_to_navigation' ), 10, 3 );
			add_filter( 'hooked_block_' . Neuroon_Search_Placement::SEARCH_BLOCK, array( 'Neuroon_Search_Placement', 'configure_navigation_search_block' ), 10, 5 );
		}
	}

	public static function is_enabled() {
		return (bool) get_option( self::OPTION_ENABLED, false );
	}

	public static function get_enabled_locations() {
		$locations = get_option( self::OPTION_LOCATIONS, array() );
		return is_array( $locations ) ? $locations : array();
	}

	public static function get_position() {
		return get_option( self::OPTION_POSITION, 'end' );
	}

	public static function get_layout() {
		return get_option( self::OPTION_LAYOUT, 'icon' );
	}

	public static function get_theme() {
		return get_option( 'neuroon_widget_theme', 'auto' );
	}

	public static function get_placeholder() {
		return get_option( self::OPTION_PLACEHOLDER, '' );
	}

	public static function add_search_to_menu( $items, $args ) {
		$locations = self::get_enabled_locations();

		if ( empty( $args->theme_location ) ) {
			return $items;
		}

		if ( ! in_array( $args->theme_location, $locations, true ) ) {
			return $items;
		}

		$search_item = self::get_menu_item_html();
		$position = self::get_position();

		if ( 'start' === $position ) {
			return $search_item . $items;
		}

		return $items . $search_item;
	}

	private static function get_menu_item_html() {
		$layout      = self::get_layout();
		$theme       = self::get_theme();
		$placeholder = self::get_placeholder();

		$widget_args = array(
			'layout' => $layout,
			'theme'  => $theme,
			'class'  => 'neuroon-menu-widget',
		);

		if ( ! empty( $placeholder ) ) {
			$widget_args['placeholder'] = $placeholder;
		}

		$widget_html = wp_kses( Neuroon_Widget_Manager::render( $widget_args ), Neuroon_Widget_Manager::get_allowed_html() );

		return sprintf(
			'<li class="menu-item neuroon-menu-search neuroon-menu-layout-%s">%s</li>',
			esc_attr( $layout ),
			$widget_html
		);
	}

	public static function enqueue_styles() {
		if ( ! self::is_enabled() ) {
			return;
		}

		$locations = self::get_enabled_locations();
		if ( empty( $locations ) ) {
			return;
		}

		wp_enqueue_style( 'neuroon-widget-wrapper' );

		$css = '
			.neuroon-menu-search {
				display: flex;
				align-items: center;
			}
			.neuroon-menu-layout-icon .neuroon-widget-wrapper {
				max-width: 50px;
			}
			.neuroon-menu-layout-compact .neuroon-widget-wrapper {
				max-width: 300px;
			}
			.neuroon-menu-layout-minimal .neuroon-widget-wrapper {
				max-width: 200px;
			}
			.neuroon-menu-layout-full .neuroon-widget-wrapper {
				max-width: 100%;
				width: 100%;
			}
			@media (max-width: 768px) {
				.neuroon-menu-search {
					width: 100%;
					padding: 10px 0;
				}
				.neuroon-menu-search .neuroon-widget-wrapper {
					max-width: 100%;
				}
			}
		';

		wp_add_inline_style( 'neuroon-widget-wrapper', $css );
	}

	public static function save_settings( $data ) {
		$enabled = isset( $data['enabled'] ) && $data['enabled'];
		update_option( self::OPTION_ENABLED, $enabled );

		$locations = isset( $data['locations'] ) && is_array( $data['locations'] )
			? array_map( 'sanitize_text_field', $data['locations'] )
			: array();
		update_option( self::OPTION_LOCATIONS, $locations );

		$position = isset( $data['position'] ) ? sanitize_text_field( $data['position'] ) : 'end';
		if ( ! in_array( $position, array( 'start', 'end' ), true ) ) {
			$position = 'end';
		}
		update_option( self::OPTION_POSITION, $position );

		$layout = isset( $data['layout'] ) ? sanitize_text_field( $data['layout'] ) : 'icon';
		if ( ! in_array( $layout, array( 'icon', 'compact', 'minimal', 'full' ), true ) ) {
			$layout = 'icon';
		}
		update_option( self::OPTION_LAYOUT, $layout );

		$placeholder = isset( $data['placeholder'] ) ? sanitize_text_field( $data['placeholder'] ) : '';
		update_option( self::OPTION_PLACEHOLDER, $placeholder );

		return true;
	}

	public static function get_settings() {
		return array(
			'enabled'     => self::is_enabled(),
			'locations'   => self::get_enabled_locations(),
			'position'    => self::get_position(),
			'layout'      => self::get_layout(),
			'theme'       => self::get_theme(),
			'placeholder' => self::get_placeholder(),
		);
	}

	public static function get_available_locations() {
		$locations = get_registered_nav_menus();
		return $locations;
	}
}
