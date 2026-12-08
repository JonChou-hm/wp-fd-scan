<?php
/**
 * Plugin Name:       Top Goalscorers Widget for Scoremer
 * Description:       Display Scoremer football statistics widgets on your WordPress site using a Gutenberg block or shortcode. Show top goalscorers.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Scoremer
 * Author URI:        https://www.scoremer.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       top-goalscorers-for-scoremer
 * Domain Path:       /languages
 *
 * @package TopGoalscorersForScoremer
 */

// If this file is called directly, abort.
if (!defined('ABSPATH')) {
	exit;
}

define('SCOREMER_TG_VERSION', '1.0.0');
define('SCOREMER_TG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SCOREMER_TG_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Register the Gutenberg block.
 */
function scoremer_tg_register_block()
{
	if (!function_exists('register_block_type')) {
		return;
	}

	wp_register_script(
		'top-goalscorers-for-scoremer-block-editor',
		SCOREMER_TG_PLUGIN_URL . 'assets/js/block.js',
		array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n'),
		SCOREMER_TG_VERSION,
		true
	);

	wp_register_style(
		'top-goalscorers-for-scoremer-block-editor',
		SCOREMER_TG_PLUGIN_URL . 'assets/css/editor.css',
		array('wp-edit-blocks'),
		SCOREMER_TG_VERSION
	);

	wp_register_style(
		'top-goalscorers-for-scoremer-block',
		SCOREMER_TG_PLUGIN_URL . 'assets/css/style.css',
		array(),
		SCOREMER_TG_VERSION
	);

	register_block_type(
		'top-goalscorers-for-scoremer/top-goalscorers',
		array(
			'editor_script' => 'top-goalscorers-for-scoremer-block-editor',
			'editor_style' => 'top-goalscorers-for-scoremer-block-editor',
			'style' => 'top-goalscorers-for-scoremer-block',
			'render_callback' => 'scoremer_tg_render_top_goalscorers',
			'attributes' => array(
				'backgroundColor' => array(
					'type' => 'string',
					'default' => '2F8162',
				),
				'fontColor' => array(
					'type' => 'string',
					'default' => 'FFF',
				),
				'language' => array(
					'type' => 'string',
					'default' => 'en',
				),
				'league' => array(
					'type' => 'string',
					'default' => 'All first divisions worldwide',
				),
				'height' => array(
					'type' => 'integer',
					'default' => 500,
				),
			),
		)
	);
}
add_action('init', 'scoremer_tg_register_block');

/**
 * Server-side render callback for the Top Goalscorers block.
 *
 * @param array $attributes Block attributes.
 * @return string Rendered HTML output.
 */
function scoremer_tg_render_top_goalscorers($attributes)
{
	$bg_color = isset($attributes['backgroundColor']) ? sanitize_hex_color_no_hash($attributes['backgroundColor']) : '2F8162';
	$font_color = isset($attributes['fontColor']) ? sanitize_hex_color_no_hash($attributes['fontColor']) : 'FFF';
	$language = isset($attributes['language']) ? sanitize_text_field($attributes['language']) : 'en';
	$league = isset($attributes['league']) ? sanitize_text_field($attributes['league']) : 'All first divisions worldwide';
	$height = isset($attributes['height']) ? absint($attributes['height']) : 500;

	$widget_url = add_query_arg(
		array(
			'c' => rawurlencode($bg_color),
			'f' => rawurlencode($font_color),
			'lang' => rawurlencode($language),
			'l' => rawurlencode($league),
		),
		'https://www.scoremer.com/widgets/top_goalscorers'
	);

	$output = '<div class="top-goalscorers-scoremer-wrapper">';
	$output .= '<iframe ';
	$output .= 'src="' . esc_url($widget_url) . '" ';
	$output .= 'style="height:' . esc_attr($height) . 'px;width:100%;border:0;" ';
	$output .= 'scrolling="auto" ';
	$output .= 'frameborder="0" ';
	$output .= 'title="' . esc_attr__('Top Goalscorers Widget for Scoremer', 'top-goalscorers-for-scoremer') . '">';
	$output .= '</iframe>';
	$output .= '</div>';

	return $output;
}

/**
 * Register the [scoremer_top_goalscorers] shortcode.
 *
 * Usage: [scoremer_top_goalscorers bg="2F8162" color="FFF" lang="en" league="All first divisions worldwide" height="500"]
 *
 * @param array $atts Shortcode attributes.
 * @return string Rendered HTML output.
 */
function scoremer_tg_shortcode($atts)
{
	$atts = shortcode_atts(
		array(
			'bg' => '2F8162',
			'color' => 'FFF',
			'lang' => 'en',
			'league' => 'All first divisions worldwide',
			'height' => '500',
		),
		$atts,
		'scoremer_top_goalscorers'
	);

	$attributes = array(
		'backgroundColor' => sanitize_hex_color_no_hash($atts['bg']),
		'fontColor' => sanitize_hex_color_no_hash($atts['color']),
		'language' => sanitize_key($atts['lang']),
		'league' => sanitize_text_field($atts['league']),
		'height' => absint($atts['height']),
	);

	return scoremer_tg_render_top_goalscorers($attributes);
}
add_shortcode('scoremer_top_goalscorers', 'scoremer_tg_shortcode');

/**
 * Activation hook — runs once when the plugin is first activated.
 */
function scoremer_tg_activate()
{
	// Nothing to do on activation currently.
}
register_activation_hook(__FILE__, 'scoremer_tg_activate');

/**
 * Deactivation hook.
 */
function scoremer_tg_deactivate()
{
	// Nothing to do on deactivation currently.
}
register_deactivation_hook(__FILE__, 'scoremer_tg_deactivate');
