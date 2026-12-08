<?php
/**
 * WooCommerce hooks: automatic printing on status changes and HPOS compatibility.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Integrations;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;
use Flowvia\AutoPrintPackingSlips\Services\PrintService;

defined( 'ABSPATH' ) || exit;

final class WooCommerce {

	public function __construct( private Plugin $plugin, private PrintService $printing ) {}

	public function register(): void {
		add_action(
			'before_woocommerce_init',
			function (): void {
				if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $this->plugin->file(), true );
				}
			}
		);

		add_action( 'woocommerce_order_status_changed', array( $this, 'status_changed' ), 20, 4 );
	}

	/** Never lets a printing problem break checkout or an order update. */
	public function status_changed( int $order_id, string $from, string $to, mixed $order = null ): void {
		try {
			$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
			if ( $order instanceof \WC_Order && 'shop_order' === $order->get_type() ) {
				$this->printing->on_status( $order, $to );
			}
		} catch ( \Throwable $e ) {
			$this->plugin->logger()->error(
				'Could not queue order {order}.',
				array(
					'order'     => $order_id,
					'exception' => $e,
				)
			);
		}
	}
}
