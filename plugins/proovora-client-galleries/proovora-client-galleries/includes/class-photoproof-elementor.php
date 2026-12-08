<?php
/**
 * Elementor integration. Loaded only when Elementor is active.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "photoproof.io gallery" widget when Elementor is there.
 */
final class Photoproof_Elementor {

	/**
	 * Hook in only if Elementor has loaded.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widget' ) );
	}

	/**
	 * Register the widget.
	 *
	 * @param \Elementor\Widgets_Manager $manager Elementor's widget manager.
	 * @return void
	 */
	public static function register_widget( $manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once PHOTOPROOF_DIR . 'elementor/class-photoproof-elementor-widget.php';
		$manager->register( new Photoproof_Elementor_Widget() );
	}
}
