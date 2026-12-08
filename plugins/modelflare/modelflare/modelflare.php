<?php
/**
 * Plugin Name:       Modelflare AI Provider
 * Plugin URI:        https://modelflare.dev/sign-up?utm_source=wordpress&utm_medium=plugin&utm_campaign=integrations
 * Description:       Adds Modelflare's OpenAI-compatible text models to the WordPress AI Client with one Smart API Key.
 * Version:           0.1.2
 * Requires at least: 7.0
 * Requires PHP:      8.0
 * Author:            Havenbyte LLC
 * Author URI:        https://modelflare.dev
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       modelflare
 *
 * @package Modelflare
 */

defined( 'ABSPATH' ) || exit;

define( 'MODELFLARE_VERSION', '0.1.2' );
define( 'MODELFLARE_PLUGIN_FILE', __FILE__ );

require_once __DIR__ . '/includes/settings.php';

/**
 * Registers the provider with the AI Client before the Connectors screen is
 * built, so WordPress creates the Modelflare connector and its API key field.
 */
function modelflare_register_provider(): void {
	if ( ! class_exists( \WordPress\AiClient\AiClient::class ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-modelflare-model-metadata-directory.php';
	require_once __DIR__ . '/includes/class-modelflare-text-generation-model.php';
	require_once __DIR__ . '/includes/class-modelflare-provider.php';

	$registry = \WordPress\AiClient\AiClient::defaultRegistry();
	if ( ! $registry->hasProvider( \Modelflare\ModelflareProvider::class ) ) {
		$registry->registerProvider( \Modelflare\ModelflareProvider::class );
	}
}
add_action( 'plugins_loaded', 'modelflare_register_provider' );
