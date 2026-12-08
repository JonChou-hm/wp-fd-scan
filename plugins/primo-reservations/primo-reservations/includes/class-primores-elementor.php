<?php
defined( 'ABSPATH' ) || exit;

class Primores_Elementor {

	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'elementor/elements/categories_registered', function ( $manager ) {
			$manager->add_category( 'primores', array( 'title' => __( 'Primo Reservations', 'primo-reservations' ), 'icon' => 'eicon-calendar' ) );
		} );
	}

	public static function register( $widgets_manager ) {
		require_once PRIMORES_DIR . 'includes/elementor/class-primores-booking-widget.php';
		$widgets_manager->register( new Primores_Booking_Widget() );
		do_action( 'primores_elementor_widgets', $widgets_manager ); // Add-ons register their widgets here.
	}
}
