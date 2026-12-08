<?php
/**
 * DS Mobile Menu — Customizer (Appearance) Admin Page
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Appearance/Customizer page renderer.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class Customizer {

	/**
	 * Render the Customizer page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'devstack-mobile-menu' ) );
		}

		$template = DSMM_TEMPLATES_PATH . 'admin/customizer.php';

		if ( file_exists( $template ) ) {
			$style_settings = (array) get_option( 'dsmm_style_settings', array() );
			$general        = (array) get_option( 'dsmm_general_settings', array() );
			include $template;
		}
	}

	/**
	 * Get a GDPR-friendly list of Google Font families for the font picker.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_font_families(): array {
		$fonts = array(
			'inherit'                                                    => esc_html__( 'Inherit from Theme', 'devstack-mobile-menu' ),
			'system-ui, -apple-system, sans-serif'                       => 'System UI',
			"-apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"  => 'Apple System UI',
			"'Inter', sans-serif"                                        => 'Inter',
			"'Roboto', sans-serif"                                       => 'Roboto',
			"'Poppins', sans-serif"                                      => 'Poppins',
			"'Outfit', sans-serif"                                       => 'Outfit',
			"'Nunito', sans-serif"                                       => 'Nunito',
			"'DM Sans', sans-serif"                                      => 'DM Sans',
			"'Plus Jakarta Sans', sans-serif"                            => 'Plus Jakarta Sans',
		);

		/**
		 * Filter the available font families.
		 *
		 * @since 1.0.0
		 * @param array $fonts The array of fonts.
		 */
		return (array) apply_filters( 'dsmm_font_families', $fonts );
	}

	/**
	 * Get box shadow preset options.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_shadow_presets(): array {
		$presets = array(
			'none'                              => esc_html__( 'None', 'devstack-mobile-menu' ),
			'0 -2px 20px rgba(0,0,0,0.08)'      => esc_html__( 'Subtle', 'devstack-mobile-menu' ),
			'0 -4px 24px rgba(0,0,0,0.14)'      => esc_html__( 'Medium', 'devstack-mobile-menu' ),
			'0 -8px 32px rgba(0,0,0,0.22)'      => esc_html__( 'Strong', 'devstack-mobile-menu' ),
			'0 -2px 40px rgba(79,70,229,0.22)'  => esc_html__( 'Colored (Primary)', 'devstack-mobile-menu' ),
			'0 -4px 60px rgba(124,58,237,0.20)' => esc_html__( 'Colored (Secondary)', 'devstack-mobile-menu' ),
		);

		/**
		 * Filter the available box shadow presets.
		 *
		 * @since 1.0.0
		 * @param array $presets Array of shadows.
		 */
		return (array) apply_filters( 'dsmm_shadow_presets', $presets );
	}

	/**
	 * Get transition easing options.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_easing_options(): array {
		$easings = array(
			'ease'        => 'ease',
			'ease-in'     => 'ease-in',
			'ease-out'    => 'ease-out',
			'ease-in-out' => 'ease-in-out',
			'linear'      => 'linear',
		);

		/**
		 * Filter the available CSS transition easings.
		 *
		 * @since 1.0.0
		 * @param array $easings Array of easings.
		 */
		return (array) apply_filters( 'dsmm_transition_easings', $easings );
	}

	/**
	 * Get border style options.
	 *
	 * @since  1.0.0
	 * @return array<string, string>
	 */
	public static function get_border_styles(): array {
		$styles = array(
			'none'   => esc_html__( 'None', 'devstack-mobile-menu' ),
			'solid'  => esc_html__( 'Solid', 'devstack-mobile-menu' ),
			'dashed' => esc_html__( 'Dashed', 'devstack-mobile-menu' ),
			'dotted' => esc_html__( 'Dotted', 'devstack-mobile-menu' ),
		);

		/**
		 * Filter the available border styles.
		 *
		 * @since 1.0.0
		 * @param array $styles Array of border styles.
		 */
		return (array) apply_filters( 'dsmm_border_styles', $styles );
	}
}

