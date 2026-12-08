<?php
/**
 * Plugin Name:       DZIEWA Publications Planner and Organiser
 * Description:       Week view (Mon–Sun) of scheduled posts with categories and tags. Completely free—no paid version, subscriptions, or in-plugin upsells.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Rafał Dziewa
 * Author URI:        https://dziewa.pl
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dziewa-publications-planner-and-organiser
 * Domain Path:       /languages
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION', '1.0.0' );
define( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_FILE', __FILE__ );
define( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH', plugin_dir_path( __FILE__ ) );
define( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL', plugin_dir_url( __FILE__ ) );
define( 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_AUTHOR_URL', 'https://dziewa.pl' );

require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/dziewa-publications-planner-and-organiser-locale.php';
require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-plugin.php';

DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Plugin::instance();
