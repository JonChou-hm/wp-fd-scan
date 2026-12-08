<?php
/**
 * Creator Assistant Hub
 *
 * @package           CreatorAssistantHub
 * @author            Alessandro Lioce
 * @copyright         2025 Alessandro Lioce
 * @license           GPL-2.0+
 *
 * @wordpress-plugin
 * Plugin Name: Creator Assistant Hub
 * Plugin URI: https://www.creator-assistant.it
 * Description: The AI infrastructure for your WordPress content.
 * Version: 1.4.0
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * Author: Alessandro Lioce
 * Author URI: https://alessandrolioce.it/
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: creator-assistant-hub
 * Domain Path: /languages
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || die( 'Silence is Golden' );

define( 'CREATOR_ASSISTANT_HUB_IS_DEV', true === filter_var( getenv( 'CREATOR_ASSISTANT_HUB_IS_DEV' ), FILTER_VALIDATE_BOOLEAN ) );

// The clustering trigger Lambda shared by every add-on that clusters a
// collection (see Clients\Clustering_Client). An environment variable or a
// define() in wp-config.php (which loads first) lets a test or a staging site
// point somewhere else.
if ( ! defined( 'CREATOR_ASSISTANT_HUB_CLUSTERING_LAMBDA_URL' ) ) {
	define(
		'CREATOR_ASSISTANT_HUB_CLUSTERING_LAMBDA_URL',
		getenv( 'CREATOR_ASSISTANT_HUB_CLUSTERING_LAMBDA_URL' )
			? (string) getenv( 'CREATOR_ASSISTANT_HUB_CLUSTERING_LAMBDA_URL' )
			: 'https://t3us7tihinw7a5oqug2vvltp6a0jbqww.lambda-url.eu-north-1.on.aws/'
	);
}

require_once plugin_dir_path( __FILE__ ) . 'includes/class-plugin.php';
require __DIR__ . '/vendor/autoload.php';

use CreatorAssistantHub\Assets\Backend;
use CreatorAssistantHub\Editor;
use CreatorAssistantHub\Features;
use CreatorAssistantHub\Plugin;

Plugin::autoload_register( 'CreatorAssistantHub', __FILE__ );

add_action(
	'plugins_loaded',
	function () {
		do_action( 'creator_assistant_hub_loaded' );
	}
);

Editor::init( __FILE__ );
Features::init( __FILE__ );
Backend::init();
