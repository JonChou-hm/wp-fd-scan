<?php
/**
 * Boots the plugin pieces.
 *
 * @package InsightPricelist
 */

namespace InsightPricelist;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {
	public static function boot() {
		Post_Type::hooks();
		Admin::hooks();
		add_filter( 'plugin_action_links_' . plugin_basename( IPLST_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			$links = array();
		}
		$links[] = '<a href="' . esc_url( IPLST_PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Pro', 'insight-pricelist' ) . '</a>';
		return $links;
	}
}
