<?php
/**
 * Elementor Pro theme builder detection.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Asks Elementor Pro whether it renders a theme builder template for a location.
 */
class Pro {

	/**
	 * Tells whether Pro renders a template for the location on this request.
	 *
	 * @param string $location Template type. Only header and footer exist in Pro.
	 * @return bool
	 */
	public static function has_location( $location ) {
		// Pro has the locations header and footer. The section types never collide with it.
		if ( ! in_array( $location, [ 'header', 'footer' ], true ) ) {
			return false;
		}

		if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
			return false;
		}

		$module = \ElementorPro\Modules\ThemeBuilder\Module::instance();

		if ( ! is_object( $module ) || ! method_exists( $module, 'get_conditions_manager' ) ) {
			return false;
		}

		$conditions = $module->get_conditions_manager();

		if ( ! is_object( $conditions ) || ! method_exists( $conditions, 'get_documents_for_location' ) ) {
			return false;
		}

		$documents = $conditions->get_documents_for_location( $location );

		return ! empty( $documents );
	}
}
