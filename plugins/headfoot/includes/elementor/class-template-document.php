<?php
/**
 * Elementor document class for templates.
 *
 * @package HeadFoot
 */

namespace HeadFoot\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the Elementor editor that a template is a template and not a page.
 */
class Template_Document extends \Elementor\Core\DocumentTypes\Post {

	/**
	 * Returns the document type name.
	 *
	 * @return string
	 */
	public static function get_type() {
		return 'headfoot-template';
	}

	/**
	 * Returns the document title.
	 *
	 * @return string
	 */
	public static function get_title() {
		return esc_html__( 'Header / Footer Template', 'headfoot' );
	}

	/**
	 * Returns the plural document title.
	 *
	 * @return string
	 */
	public static function get_plural_title() {
		return esc_html__( 'Header / Footer Templates', 'headfoot' );
	}

	/**
	 * Returns the document properties.
	 *
	 * @return array
	 */
	public static function get_properties() {
		$properties = parent::get_properties();

		$properties['cpt']                       = [ 'headfoot_template' ];
		$properties['support_kit']               = true;
		$properties['support_wp_page_templates'] = false;
		$properties['support_site_editor']       = false;

		return $properties;
	}
}
