<?php
/**
 * Read-only health check list inside the Customizer.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Health check control.
 */
class Nearmark_Health_Control extends WP_Customize_Control {

	/**
	 * Control type.
	 *
	 * @var string
	 */
	public $type = 'nearmark_health';

	/**
	 * Print the report.
	 */
	public function render_content() {
		echo '<p class="description">' . esc_html__( 'Based on the saved settings. Click Publish, then reload this panel to update it.', 'nearmark-local-seo' ) . '</p>';
		nearmark_print_health( true );
		echo '<p><a class="button" href="' . esc_url( admin_url( 'tools.php?page=nearmark-seo' ) ) . '" target="_top">' . esc_html__( 'Full report', 'nearmark-local-seo' ) . '</a></p>';
	}
}
