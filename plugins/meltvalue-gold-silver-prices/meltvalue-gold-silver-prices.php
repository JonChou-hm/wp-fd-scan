<?php
/**
 * Plugin Name:       MeltValue Gold & Silver Prices
 * Description:       Show live gold, silver, platinum and palladium spot prices anywhere on your site with a block, a shortcode or a widget. Prices come from MeltValue.com and refresh automatically.
 * Version:           1.0.0
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Author:            MeltValue.com
 * Author URI:        https://meltvalue.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       meltvalue-gold-silver-prices
 *
 * @package MeltValue_Prices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MVGSP_VERSION', '1.0.0' );
define( 'MVGSP_FILE', __FILE__ );
define( 'MVGSP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MVGSP_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'MVGSP_API_URL' ) ) {
	define( 'MVGSP_API_URL', 'https://meltvalue.com/api/v1/spot' );
}

require_once MVGSP_DIR . 'includes/class-mvgsp-settings.php';
require_once MVGSP_DIR . 'includes/class-mvgsp-api.php';
require_once MVGSP_DIR . 'includes/class-mvgsp-render.php';
require_once MVGSP_DIR . 'includes/class-mvgsp-widget.php';

/**
 * Wires up the plugin.
 */
final class MVGSP_Plugin {

	/**
	 * Hooks everything in.
	 */
	public static function init() {
		MVGSP_Settings::init();

		add_shortcode( 'meltvalue_prices', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ) );
		// Registered early on init so block.json can reference the style handle.
		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
		add_filter( 'plugin_action_links_' . plugin_basename( MVGSP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Registers the front-end stylesheet and the optional live-refresh script.
	 * They are enqueued only on pages that actually show the prices.
	 */
	public static function register_assets() {
		wp_register_style( 'mvgsp-prices', MVGSP_URL . 'assets/css/prices.css', array(), MVGSP_VERSION );
		wp_register_script(
			'mvgsp-live',
			MVGSP_URL . 'assets/js/live.js',
			array(),
			MVGSP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * [meltvalue_prices] shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$defaults = MVGSP_Settings::get();
		$atts     = shortcode_atts(
			array(
				'metals'      => implode( ',', $defaults['metals'] ),
				'unit'        => $defaults['unit'],
				'show_change' => $defaults['show_change'] ? 'yes' : 'no',
				'theme'       => $defaults['theme'],
				'title'       => $defaults['title'],
			),
			$atts,
			'meltvalue_prices'
		);

		$html = MVGSP_Render::render(
			array(
				'metals'      => array_map( 'trim', explode( ',', (string) $atts['metals'] ) ),
				'unit'        => $atts['unit'],
				'show_change' => in_array( strtolower( (string) $atts['show_change'] ), array( '1', 'yes', 'true', 'on' ), true ),
				'theme'       => $atts['theme'],
				'title'       => $atts['title'],
			)
		);
		return wp_kses( $html, MVGSP_Render::allowed_html() );
	}

	/**
	 * Registers the block from block.json. The block renders on the server
	 * through the same renderer as the shortcode.
	 */
	public static function register_block() {
		register_block_type( MVGSP_DIR . 'blocks/prices' );
	}

	/**
	 * Registers the classic widget.
	 */
	public static function register_widget() {
		register_widget( 'MVGSP_Widget' );
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . MVGSP_Settings::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'meltvalue-gold-silver-prices' ) . '</a>' );
		return $links;
	}
}

MVGSP_Plugin::init();

register_activation_hook(
	__FILE__,
	static function () {
		set_transient( 'mvgsp_activated', 1, MINUTE_IN_SECONDS );
	}
);
