<?php
/**
 * Elementor Integration — registers custom widget category and widgets.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes/elementor
 */

namespace Auctvibe\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Elementor {


	/**
	 * Initialize Elementor integration.
	 * Hooked into `plugins_loaded` so Elementor classes are available.
	 */
	public function init() {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}

		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
	}

	/**
	 * Register a custom Elementor widget category for AuctionVibe.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
	 */
	public function register_category( $elements_manager ) {
		$elements_manager->add_category(
			'auctionvibe-for-woocommerce',
			array(
				'title' => __( 'auctionvibe-for-woocommerce', 'auctionvibe-for-woocommerce' ),
				'icon'  => 'eicon-products',
			)
		);
	}

	/**
	 * Register custom Elementor widgets.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	public function register_widgets( $widgets_manager ) {
		include_once AUCTVIBE_PLUGIN_DIR . 'includes/elementor/widgets/class-auctvibe-auction-grid-widget.php';

		$widgets_manager->register( new Widgets\Auctvibe_Auction_Grid_Widget() );
	}
}
