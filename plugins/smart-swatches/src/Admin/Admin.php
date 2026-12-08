<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://shapedplugin.com
 * @since      1.0.0
 *
 * @package    smart-swatches
 * @subpackage smart-swatches/Admin
 */

namespace ShapedPlugin\SmartSwatches\Admin;

use ShapedPlugin\SmartSwatches\Core\Edition;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Plugin list links, the review request and the WooCommerce attribute type labels.
 */
class Admin {

	/**
	 * Register hooks.
	 */
	public function __construct() {
		new Swatch_Review();

		add_filter( 'plugin_action_links_' . SMART_SWATCHES_BASE, array( $this, 'add_plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_row_meta' ), 10, 2 );
		add_filter( 'admin_footer_text', array( $this, 'admin_footer' ), 1 );
	}

	/**
	 * "Settings" and "Go Pro" links on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function add_plugin_action_links( $links ) {
		$new_links = array(
			sprintf( '<a href="%s">%s</a>', esc_url( Menu::url() ), esc_html__( 'Settings', 'smart-swatches' ) ),
		);
		if ( ! Edition::is_pro() ) {
			$new_links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer" style="color:#1da867;font-weight:600;">%s</a>',
				esc_url( Edition::upgrade_url() ),
				esc_html__( 'Go Pro!', 'smart-swatches' )
			);
		}
		return array_merge( $new_links, $links );
	}

	/**
	 * Support and documentation links under the plugin description.
	 *
	 * @param array  $meta Row meta.
	 * @param string $file Plugin file.
	 * @return array
	 */
	public function add_plugin_row_meta( $meta, $file ) {
		if ( SMART_SWATCHES_BASE !== $file ) {
			return $meta;
		}
		$meta[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( 'https://wordpress.org/support/plugin/smart-swatches/' ), esc_html__( 'Support', 'smart-swatches' ) );
		$meta[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( 'https://docs.shapedplugin.com/docs/smart-swatches-pro/overview/' ), esc_html__( 'Docs', 'smart-swatches' ) );
		return $meta;
	}

	/**
	 * Review request in the footer of the settings screen.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public function admin_footer( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'toplevel_page_' . Menu::SLUG === $screen->id ) {
			$url  = 'https://wordpress.org/support/plugin/smart-swatches/reviews/';
			$text = sprintf(
				/* translators: 1: opening strong tag, 2: closing strong tag, 3: review link */
				__( 'If you like %1$sSmart Swatches%2$s, please leave us a %3$s rating. Your review is very important to us as it helps us grow.', 'smart-swatches' ),
				'<strong>',
				'</strong>',
				'<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">&#9733;&#9733;&#9733;&#9733;&#9733;</a>'
			);
		}
		return $text;
	}
}
