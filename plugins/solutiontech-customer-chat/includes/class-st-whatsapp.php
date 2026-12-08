<?php
/**
 * Main coordinator class for Solutiontech Whatsapp.
 *
 * @package Solutiontech_WhatsApp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Solutiontech_WhatsApp
 */
class Solutiontech_WhatsApp {

	/**
	 * Singleton instance.
	 *
	 * @var Solutiontech_WhatsApp|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Solutiontech_WhatsApp
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init_components();
		$this->register_shortcodes();
	}

	/**
	 * Initialize plugin components.
	 */
	private function init_components() {
		// Admin panel.
		if ( is_admin() ) {
			Solutiontech_WhatsApp_Admin::get_instance();
		}

		// Public frontend widget.
		Solutiontech_WhatsApp_Frontend::get_instance();

		// WooCommerce Integration.
		if ( class_exists( 'WooCommerce' ) ) {
			Solutiontech_WhatsApp_WooCommerce::get_instance();
		}
	}

	/**
	 * Register Shortcodes.
	 */
	private function register_shortcodes() {
		add_shortcode( 'solutiontech_whatsapp', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Render [solutiontech_whatsapp] shortcode.
	 *
	 * Attributes:
	 *  - phone: custom phone number
	 *  - text: button label
	 *  - message: custom message
	 *  - color: custom button color
	 *  - class: custom CSS classes
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_shortcode( $atts ) {
		$settings = Solutiontech_WhatsApp_Helpers::get_settings();

		$a = shortcode_atts(
			array(
				'phone'   => ! empty( $settings['phone_number'] ) ? $settings['phone_number'] : '',
				'text'    => __( 'Chatear por WhatsApp', 'solutiontech-customer-chat' ),
				'message' => ! empty( $settings['default_message'] ) ? $settings['default_message'] : '',
				'color'   => ! empty( $settings['primary_color'] ) ? $settings['primary_color'] : '#25D366',
				'class'   => '',
			),
			$atts,
			'solutiontech_whatsapp'
		);

		if ( empty( $a['phone'] ) ) {
			return '';
		}

		$formatted_message = Solutiontech_WhatsApp_Helpers::replace_tags( $a['message'] );
		$url = Solutiontech_WhatsApp_Helpers::build_whatsapp_url( $a['phone'], $formatted_message );

		$icon_svg = Solutiontech_WhatsApp_Helpers::get_whatsapp_icon_svg();

		$style = 'background-color:' . esc_attr( $a['color'] ) . ';';

		return sprintf(
			'<a href="%s" class="st-wa-shortcode-btn %s" style="%s" target="_blank" rel="noopener noreferrer" data-agent="%s" data-source="shortcode">%s <span>%s</span></a>',
			esc_url( $url ),
			esc_attr( $a['class'] ),
			esc_attr( $style ),
			esc_attr( $a['phone'] ),
			$icon_svg, // Non-escaped SVG because it is generated internally by helper.
			esc_html( $a['text'] )
		);
	}
}
