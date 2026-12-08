<?php
/**
 * Read-only "what Pro adds" box in the Customizer.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pro information control.
 */
class Nearmark_Pro_Control extends WP_Customize_Control {

	/**
	 * Control type.
	 *
	 * @var string
	 */
	public $type = 'nearmark_pro';

	/**
	 * Print the list.
	 */
	public function render_content() {
		nearmark_print_pro_offer( true );
	}
}
