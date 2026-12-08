<?php
/**
 * Handles WooCommerce My Account integrations.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/public
 */

namespace Auctvibe\Public_Area;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Public_Account {


	/**
	 * Register the custom WooCommerce endpoint.
	 *
	 * Flushes rewrite rules once when the endpoint is first registered or
	 * after a plugin version change, so the endpoint resolves correctly
	 * even if activation/deactivation hooks did not run (e.g. after a manual
	 * file replacement or after a theme/permalinks change).
	 */
	public function add_my_bids_endpoint() {
		add_rewrite_endpoint( 'my-bids', EP_ROOT | EP_PAGES );

		$flushed_for_version = get_option( 'auctvibe_my_bids_endpoint_version', '' );
		if ( AUCTVIBE_VERSION !== $flushed_for_version ) {
			flush_rewrite_rules( false );
			update_option( 'auctvibe_my_bids_endpoint_version', AUCTVIBE_VERSION, false );
		}
	}

	/**
	 * Register the custom endpoint query var.
	 */
	public function add_my_bids_query_vars( $vars ) {
		$vars[] = 'my-bids';
		return $vars;
	}

	/**
	 * Add 'My Bids' to the physical native My Account menu precisely after Orders.
	 */
	public function add_my_bids_menu_item( $items ) {
		$new_items = array();
		foreach ( $items as $key => $item ) {
			$new_items[ $key ] = $item;
			if ( 'orders' === $key ) {
				$new_items['my-bids'] = __( 'My Bids', 'auctionvibe-for-woocommerce' );
			}
		}

		// Fallback appendage
		if ( ! array_key_exists( 'my-bids', $new_items ) ) {
			if ( isset( $items['customer-logout'] ) ) {
				$logout = $items['customer-logout'];
				unset( $items['customer-logout'] );
				$items['my-bids']         = __( 'My Bids', 'auctionvibe-for-woocommerce' );
				$items['customer-logout'] = $logout;
				return $items;
			}
			$items['my-bids'] = __( 'My Bids', 'auctionvibe-for-woocommerce' );
			return $items;
		}

		return $new_items;
	}

	/**
	 * Render the endpoint template.
	 */
	public function render_my_bids_endpoint_content() {
		wc_get_template(
			'myaccount/my-bids.php',
			array(),
			'',
			AUCTVIBE_PLUGIN_DIR . 'templates/'
		);
	}
}
