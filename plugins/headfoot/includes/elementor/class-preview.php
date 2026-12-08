<?php
/**
 * Single view and editor preview of a template.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Elementor;

use HeadFoot\Post_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a template alone, without the theme header and footer.
 */
class Preview {

	/**
	 * Adds the hooks.
	 */
	public function __construct() {
		add_filter( 'single_template', [ $this, 'use_canvas' ] );
	}

	/**
	 * Uses the Elementor Canvas template for the single view of a template.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public function use_canvas( $template ) {
		if ( ! is_singular( Post_Type::POST_TYPE ) || ! defined( 'ELEMENTOR_PATH' ) ) {
			return $template;
		}

		$canvas = ELEMENTOR_PATH . 'modules/page-templates/templates/canvas.php';

		return file_exists( $canvas ) ? $canvas : $template;
	}
}
