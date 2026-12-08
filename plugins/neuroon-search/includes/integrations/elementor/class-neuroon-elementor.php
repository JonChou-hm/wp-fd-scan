<?php
/**
 * Elementor Integration
 *
 * Handles Elementor plugin integration and widget registration.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Elementor_Integration {

	public static function init() {
		if ( ! self::is_elementor_active() ) {
			return;
		}

		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'add_widget_category' ) );
	}

	public static function is_elementor_active() {
		return did_action( 'elementor/loaded' );
	}

	public static function register_widgets( $widgets_manager ) {
		require_once NEUROON_PLUGIN_DIR . 'includes/integrations/elementor/class-neuroon-elementor-widget.php';

		$widgets_manager->register( new Neuroon_Elementor_Widget() );
	}

	public static function add_widget_category( $elements_manager ) {
		$elements_manager->add_category(
			'neuroon',
			array(
				'title' => __( 'Neuroon', 'neuroon-search' ),
				'icon'  => 'eicon-search',
			)
		);
	}
}
