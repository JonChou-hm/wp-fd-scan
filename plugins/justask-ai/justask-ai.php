<?php
/**
 * Plugin Name:       JustAsk — AI Customer Support Assistant
 * Plugin URI:        https://justaskwp.com
 * Description:       Add a conversational customer support AI assistant to your WordPress site that answers visitor questions based on your content.
 * Version:           1.0.5
 * Requires at least: 6.2
 * Requires PHP:      8.2
 * Author:            Chatman Design
 * Author URI:        https://chatmandesign.com
 * License:           GPL v2 or later
 *
 * @package           ChatmanDesign\JustAskWP
 * @author            Chatman Design
 * @copyright         2026 Chatman Design
 * @wordpress-plugin
 */

namespace ChatmanDesign\JustAskWP;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Block direct access
}

define( __NAMESPACE__ . '\BASENAME', plugin_basename( __FILE__ ) );
define( __NAMESPACE__ . '\BASE_URL', untrailingslashit( plugin_dir_url( __FILE__ ) ) );
define( __NAMESPACE__ . '\BASE_PATH', __DIR__ );

require BASE_PATH . '/vendor/autoload.php';

Core::init( __FILE__ );
