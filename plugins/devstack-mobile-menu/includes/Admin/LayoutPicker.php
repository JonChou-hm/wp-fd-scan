<?php
/**
 * DS Mobile Menu — Layout Picker Admin Page
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Layout picker page renderer and data provider.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class LayoutPicker {

	/**
	 * Render the Layout Picker page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'devstack-mobile-menu' ) );
		}

		$template = DSMM_TEMPLATES_PATH . 'admin/layout-picker.php';

		if ( file_exists( $template ) ) {
			$active_layout = (string) get_option( 'dsmm_active_layout', 'modern' );
			$layouts       = self::get_layouts();
			include $template;
		}
	}

	/**
	 * Get all available layout definitions.
	 *
	 * @since  1.0.0
	 * @return array<string, array<string, string>>
	 */
	public static function get_layouts(): array {
		$layouts = array(
			'minimal'       => array(
				'label'       => esc_html__( 'Minimal', 'devstack-mobile-menu' ),
				'description' => esc_html__( 'Clean, flat navigation bar with no shadows. Pure simplicity.', 'devstack-mobile-menu' ),
				'badge'       => '',
				'gradient'    => 'linear-gradient(135deg, #6B7280 0%, #374151 100%)',
			),
			'modern'        => array(
				'label'       => esc_html__( 'Modern', 'devstack-mobile-menu' ),
				'description' => esc_html__( 'Card-elevated bar with soft shadow and smooth active indicator.', 'devstack-mobile-menu' ),
				'badge'       => esc_html__( 'Default', 'devstack-mobile-menu' ),
				'gradient'    => 'linear-gradient(135deg, #4F46E5 0%, #7C3AED 100%)',
			),
			'glassmorphism' => array(
				'label'       => esc_html__( 'Glassmorphism', 'devstack-mobile-menu' ),
				'description' => esc_html__( 'Frosted glass effect with backdrop blur and transparency.', 'devstack-mobile-menu' ),
				'badge'       => esc_html__( 'Premium', 'devstack-mobile-menu' ),
				'gradient'    => 'linear-gradient(135deg, rgba(255,255,255,0.3) 0%, rgba(99,102,241,0.4) 100%)',
			),
			'floating'      => array(
				'label'       => esc_html__( 'Floating', 'devstack-mobile-menu' ),
				'description' => esc_html__( 'Pill-shaped floating bar hovering above the viewport edge.', 'devstack-mobile-menu' ),
				'badge'       => '',
				'gradient'    => 'linear-gradient(135deg, #0EA5E9 0%, #6366F1 100%)',
			),
			'center-fab'    => array(
				'label'       => esc_html__( 'Center FAB', 'devstack-mobile-menu' ),
				'description' => esc_html__( 'Standard bar with an oversized center floating action button.', 'devstack-mobile-menu' ),
				'badge'       => '',
				'gradient'    => 'linear-gradient(135deg, #10B981 0%, #3B82F6 100%)',
			),
			'premium-app'   => array(
				'label'       => esc_html__( 'Premium App', 'devstack-mobile-menu' ),
				'description' => esc_html__( 'Native-app feel with animated active state and iPhone notch support.', 'devstack-mobile-menu' ),
				'badge'       => esc_html__( 'Pro Feel', 'devstack-mobile-menu' ),
				'gradient'    => 'linear-gradient(135deg, #F59E0B 0%, #EF4444 100%)',
			),
		);

		/**
		 * Filter the available layouts.
		 *
		 * @since 1.0.0
		 * @param array $layouts The array of layout presets.
		 */
		return (array) apply_filters( 'dsmm_layouts', $layouts );
	}
}

