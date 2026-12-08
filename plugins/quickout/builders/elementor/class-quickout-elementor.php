<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Quickout_Elementor {

	public static function init() {
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ) );
	}

	public static function register_category( $elements_manager ) {
		$elements_manager->add_category(
			'quickout',
			array(
				'title' => __( 'Quickout', 'quickout' ),
				'icon'  => 'eicon-cart',
			)
		);
	}

	public static function register_widgets( $widgets_manager ) {
		require_once QUICKOUT_PATH . 'builders/elementor/widgets/class-widget-checkout-form.php';
		require_once QUICKOUT_PATH . 'builders/elementor/widgets/class-widget-next-step-button.php';
		require_once QUICKOUT_PATH . 'builders/elementor/widgets/class-widget-product-buybox.php';
		require_once QUICKOUT_PATH . 'builders/elementor/widgets/class-widget-funnel-landing.php';

		$widgets_manager->register( new Quickout_Widget_Checkout_Form() );
		$widgets_manager->register( new Quickout_Widget_Next_Step_Button() );
		$widgets_manager->register( new Quickout_Widget_Product_BuyBox() );
		$widgets_manager->register( new Quickout_Widget_Funnel_Landing() );
	}
}
