<?php

namespace Heureka;

use Heureka\Settings\ConversionTrackingSettings;
use Heureka\Settings\CustomerVerifiedSettings;
use Heureka\Settings\FeedProductsCzSettings;
use Heureka\Settings\FeedProductsSkSettings;
use Heureka\Settings\FeedProductsSettings;
use Heureka\Settings\GeneralSettings;
use Heureka\Settings\MarketplaceSettings;
use Heureka\Settings\OrderStatusSettings;
use Heureka\Settings\PaymentSettings;
use Heureka\Settings\ProductSettings;
use Heureka\Settings\ShippingSettings;

/**
 * Class Settings
 *
 * @package  Wpify\Settings
 * @property Plugin $plugin
 */
class Settings {

	const SECTION_GENERAL = 'heureka_general';
	const SECTION_CUSTOMER_VERIFIED = 'heureka_customer_verified';
	const SECTION_CONVERSION_TRACKING = 'heureka_conversion_tracking';
	const SECTION_MARKETPLACE = 'heureka_marketplace';
	const SECTION_FEED_PRODUCTS = 'heureka_feed_products';
	const SECTION_FEED_PRODUCTS_CZ = 'heureka_feed_products_cz';
	const SECTION_FEED_PRODUCTS_SK = 'heureka_feed_products_sk';

	public function __construct(
		GeneralSettings $general,
		CustomerVerifiedSettings $customer_verified_settings,
		MarketplaceSettings $marketplace_settings,
		FeedProductsSettings $feed_products_settings,
		FeedProductsCzSettings $feed_products_cz_settings,
		FeedProductsSkSettings $feed_products_sk_settings,
		ProductSettings $product_settings,
		ConversionTrackingSettings $conversion_tracking_settings
	) {
		add_action(
			'admin_init',
			function () {
				if ( filter_input( INPUT_GET, 'tab' ) === 'heureka' && is_null( filter_input( INPUT_GET, 'section' ) ) ) {
					wp_redirect(
						add_query_arg(
							array(
								'page'    => 'wc-settings',
								'tab'     => 'heureka',
								'section' => self::SECTION_GENERAL,
							),
							admin_url( 'admin.php' )
						)
					);
					exit();
				}
			}
		);

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ), 20 );
	}

	/**
	 * Enqueue inline admin styles on WooCommerce settings page with Heureka tab.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_admin_styles( string $hook ): void {
		if ( 'woocommerce_page_wc-settings' !== $hook ) {
			return;
		}

		if ( filter_input( INPUT_GET, 'tab' ) !== 'heureka' ) {
			return;
		}

		$logo_url = plugins_url( 'assets/logo.svg', __FILE__ );

		wp_add_inline_style(
			'woocommerce_admin_styles',
			'
			body.woocommerce_page_wc-settings #mainform .subsubsub { padding: 1rem 2rem; background: white; border: 1px solid #ebebeb; border-bottom: none; width: calc(100% - 4rem - 2px); max-width: 1024px;}
			body.woocommerce_page_wc-settings #mainform .subsubsub::before { content: ""; display: block; width: 150px; height: 34px; background: url("' . esc_url( $logo_url ) . '") no-repeat 0 0 / contain; margin-bottom: 0.75rem; }
			#mainform .wpifycf-app-instance__fields { padding: 0 2rem 2rem 2rem; background: white; border: 1px solid #ebebeb; border-top: none; gap: 3rem; max-width: 1024px;}
			#mainform .wpifycf-app-instance__fields .wpifycf-field-multi-group__item-header { padding: 0.5rem; background: #f5f5f5;}
			#mainform .wpifycf-app-instance__fields .wpifycf-field-multi-group__title { padding: 0.5rem 0;}
			#mainform .wpifycf-app-instance__fields .wpifycf-field-multi-group__content { background: #f7fcff;}
			#mainform .wpifycf-app-instance__fields .wpifycf-field-group { padding: 1rem; gap: 2rem; max-width: calc(100% - 2rem - 2px);}
			#mainform .wpifycf-app-instance__fields input + .wpifycf-field__description { color: #707070; }'
		);
	}

}
