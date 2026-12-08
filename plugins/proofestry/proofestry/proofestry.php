<?php
/**
 * Plugin Name:       Proofestry
 * Description:       Removes location and device data from uploaded photos, scans uploaded files (up to 1 GiB) for hidden content, checks videos, PDFs and links, and marks AI-generated images with a disclosure, using the Proofestry API.
 * Version:           0.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Proofestry
 * Author URI:        https://www.proofestry.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       proofestry
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PROOFESTRY_VERSION', '0.2.0' );
define( 'PROOFESTRY_FILE', __FILE__ );
define( 'PROOFESTRY_DIR', plugin_dir_path( __FILE__ ) );

require_once PROOFESTRY_DIR . 'includes/class-proofestry-client.php';
require_once PROOFESTRY_DIR . 'includes/class-proofestry-settings.php';
require_once PROOFESTRY_DIR . 'includes/class-proofestry-tasks.php';
require_once PROOFESTRY_DIR . 'includes/class-proofestry-queue.php';
require_once PROOFESTRY_DIR . 'includes/class-proofestry-media.php';
require_once PROOFESTRY_DIR . 'includes/class-proofestry-tools.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once PROOFESTRY_DIR . 'includes/class-proofestry-cli.php';
}

/**
 * Start the plugin once all plugins are loaded.
 *
 * @return void
 */
function proofestry_boot() {
	( new Proofestry_Settings() )->hooks();
	( new Proofestry_Media() )->hooks();
	( new Proofestry_Tools() )->hooks();
	Proofestry_Queue::hooks();
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::add_command( 'proofestry', 'Proofestry_CLI' );
	}
}
add_action( 'plugins_loaded', 'proofestry_boot' );

/**
 * Suggested privacy policy text (shown under Settings, Privacy, Policy Guide).
 *
 * @return void
 */
function proofestry_privacy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$text = '<p>' . esc_html__( 'When you enable the Proofestry plugin, files you upload to the media library are sent to the Proofestry service (api.proofestry.dev) to remove metadata from images, to scan documents, images and videos for hidden content and private data, to check PDFs for redactions that can be undone, or, when you ask, to mark an image as AI-generated. Large files (up to 1 GiB) are uploaded for processing and deleted as soon as they have been processed. If you turn it on, the SHA-256 hash of an upload is sent to be timestamped (never the file), and the public web addresses linked from a post you publish are sent so their content can be recorded. Files are not kept by the service. A record (an identifier, a hash and a fingerprint of the image, not the image itself) is kept for images you mark. The plugin sends your Proofestry API key with each request.', 'proofestry' ) . '</p>'
		. '<p>' . sprintf(
			/* translators: 1: terms URL, 2: privacy URL */
			esc_html__( 'See the Proofestry terms (%1$s) and privacy policy (%2$s).', 'proofestry' ),
			'https://www.proofestry.com/terms/',
			'https://www.proofestry.com/privacy/'
		) . '</p>';
	wp_add_privacy_policy_content( 'Proofestry', wp_kses_post( $text ) );
}
add_action( 'admin_init', 'proofestry_privacy_content' );

/**
 * Settings link on the plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function proofestry_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=proofestry' ) ) . '">' . esc_html__( 'Settings', 'proofestry' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'proofestry_action_links' );
