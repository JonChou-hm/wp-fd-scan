<?php
/**
 * Suggested text for the site's privacy policy (Settings → Privacy → Policy Guide).
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Describes what the plugin sends to TagDuck, for site owners who write their own privacy policy.
 */
class PrivacyPolicy {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add_content' ) );
	}

	/**
	 * Registers the suggested text.
	 *
	 * @return void
	 */
	public function add_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'TagDuck', wp_kses_post( $this->content() ) );
	}

	/**
	 * The suggested policy text (HTML).
	 *
	 * @return string
	 */
	public function content(): string {
		$paragraphs = array(
			'<h2>' . esc_html__( 'TagDuck (image descriptions)', 'tagduck' ) . '</h2>',
			esc_html__( 'This site uses the TagDuck plugin to describe images with the TagDuck service (https://tagduck.io). TagDuck only receives data when a person with access starts a job: describing images from the Media Library, or processing new photos with Add images with TagDuck.', 'tagduck' ),
			esc_html__( 'For each image that is processed, the plugin sends the image file, the context text, keywords and language chosen for the batch, and a reference number. The file can contain metadata such as camera data or GPS location if the file has it. For new photos, the chosen location and licensing are sent as well, and so are the descriptions, keywords and file names a person edits while reviewing them. Cancelling a job sends a cancel request. If the site uses WooCommerce, the name, category and variant of a product can be sent with its images. The request also carries the site address, the plugin version and the IP address of the server. Visitors\' and customers\' personal data are not sent by the plugin.', 'tagduck' ),
			esc_html__( 'TagDuck passes the images and texts to AI providers to create the descriptions. How TagDuck handles this data is described in its privacy policy: https://tagduck.io/privacy/wordpress', 'tagduck' ),
			esc_html__( 'On the Add images with TagDuck screen and in the settings for the default location, the person\'s browser loads map data from OpenFreeMap (https://openfreemap.org), which sees the browser\'s IP address.', 'tagduck' ),
			esc_html__( 'Suggestions, previous texts and the product text that was sent are stored in the site\'s database next to the image and removed when the plugin is uninstalled.', 'tagduck' ),
		);

		return '<div class="wp-suggested-text">' . wpautop( implode( "\n\n", $paragraphs ) ) . '</div>';
	}
}
