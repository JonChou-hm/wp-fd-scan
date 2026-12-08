<?php
/**
 * Plugin Name:       Evaficy Roadmap Timeline
 * Plugin URI:        https://evaficy.com
 * Description:       A lightweight, accessible timeline and roadmap block for roadmaps, project schedules and milestones.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Evaficy
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       evaficy-roadmap-timeline
 *
 * @package EvaficyRoadmapTimeline
 */

defined( 'ABSPATH' ) || exit;

define( 'EVRT_VERSION', '1.0.0' );
define( 'EVRT_PATH', plugin_dir_path( __FILE__ ) );
define( 'EVRT_URL', plugin_dir_url( __FILE__ ) );

require_once EVRT_PATH . 'includes/post-types.php';
require_once EVRT_PATH . 'includes/meta-box.php';
require_once EVRT_PATH . 'includes/render.php';
require_once EVRT_PATH . 'includes/block.php';
require_once EVRT_PATH . 'includes/settings.php';
require_once EVRT_PATH . 'includes/general.php';

add_action( 'init', 'evrt_load_textdomain' );

/**
 * Loads the plugin translations.
 *
 * @return void
 */
function evrt_load_textdomain() {
	load_plugin_textdomain( 'evaficy-roadmap-timeline', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
