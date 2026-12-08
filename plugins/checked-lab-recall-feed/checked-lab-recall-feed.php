<?php
/**
 * Plugin Name:       Checked Lab Recall Feed
 * Plugin URI:        https://www.checkedlab.com/recall-news/
 * Description:       Shows the latest product recall news from Checked Lab (CPSC and Health Canada notices) with a shortcode and a classic widget.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Checked Lab, Winnipeg
 * Author URI:        https://www.checkedlab.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       checked-lab-recall-feed
 *
 * @package CheckedLabRecallFeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CHECKEDLAB_RECALL_FEED_VERSION', '1.0.0' );
define( 'CHECKEDLAB_RECALL_FEED_URL', 'https://www.checkedlab.com/recall-news/feed.xml' );
define( 'CHECKEDLAB_RECALL_FEED_HOST', 'www.checkedlab.com' );

require_once __DIR__ . '/includes/render.php';
require_once __DIR__ . '/includes/class-checkedlab-recall-widget.php';

/**
 * Register the shortcode.
 */
function checkedlab_recall_register_shortcode() {
	add_shortcode( 'checkedlab_recalls', 'checkedlab_recall_shortcode' );
}
add_action( 'init', 'checkedlab_recall_register_shortcode' );

/**
 * Shortcode callback: [checkedlab_recalls count="5" show_date="yes"].
 *
 * @param array|string $atts Shortcode attributes.
 * @return string HTML (already escaped).
 */
function checkedlab_recall_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'count'     => 5,
			'show_date' => 'yes',
		),
		$atts,
		'checkedlab_recalls'
	);

	$count     = (int) $atts['count'];
	$show_date = ( 'no' !== strtolower( (string) $atts['show_date'] ) );

	return checkedlab_recall_render( $count, $show_date );
}

/**
 * Register the widget.
 */
function checkedlab_recall_register_widget() {
	register_widget( 'Checkedlab_Recall_Widget' );
}
add_action( 'widgets_init', 'checkedlab_recall_register_widget' );

/**
 * Suggested privacy policy text for the site owner.
 */
function checkedlab_recall_privacy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$content = '<p>' . esc_html__( 'This site uses the Checked Lab Recall Feed plugin. When a page that shows the recall list is generated, the server requests the public feed at https://www.checkedlab.com/recall-news/feed.xml (at most about once an hour, cached). No visitor data is sent in that request. Visitors who click a recall link go to checkedlab.com, which has its own privacy policy at https://www.checkedlab.com/privacy/.', 'checked-lab-recall-feed' ) . '</p>';
	wp_add_privacy_policy_content( 'Checked Lab Recall Feed', wp_kses_post( wpautop( $content, false ) ) );
}
add_action( 'admin_init', 'checkedlab_recall_privacy_content' );
