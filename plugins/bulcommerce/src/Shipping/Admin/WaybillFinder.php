<?php
/**
 * Waybills made outside this plugin — in the courier's own system, or by the plugin a shop
 * used before — found at the courier and put on their orders: one order from its screen, or
 * a whole selection from the orders list. A waybill is added only when exactly one of the
 * account's shipments matches the order (same receiver phone, and the order's amount to collect —
 * nothing for a paid order); anything less certain is left for the merchant to choose.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\ListsShipments;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\WaybillService;

final class WaybillFinder {

	private const ACTION = 'bulcom_find_waybills';

	public function __construct( private ?WaybillService $service = null ) {}

	/** Built on first use, so constructing the finder (on every admin screen) never builds the service. */
	private function service(): WaybillService {
		return $this->service ??= new WaybillService();
	}

	public function register(): void {
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( $this, 'bulk_action' ) );
			add_filter( 'handle_bulk_actions-' . $screen, array( $this, 'handle_bulk' ), 10, 3 );
		}
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/** Couriers whose account can be searched, ready to be asked. @return string[] */
	public static function searchable(): array {
		$ids = array();
		foreach ( CourierProfiles::enabled() as $id => $profile ) {
			if ( $profile->courier() instanceof ListsShipments && $profile->has_credentials() ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	/** @param array<string,string> $actions */
	public function bulk_action( $actions ) {
		if ( self::searchable() && current_user_can( 'edit_shop_orders' ) ) {
			$actions[ self::ACTION ] = __( 'Find their waybills at the courier', 'bulcommerce' );
		}
		return $actions;
	}

	/**
	 * @param string $redirect
	 * @param string $action
	 * @param int[]  $ids
	 */
	public function handle_bulk( $redirect, $action, $ids ) {
		if ( self::ACTION !== $action || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect;
		}
		$result = $this->find_for( array_map( 'absint', (array) $ids ) );
		set_transient( 'bulcom_waybill_finder_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
		return $redirect;
	}

	/**
	 * @param int[] $ids
	 * @return array{added:int,unsure:int,none:int,had:int,failed:string,unchecked:int}
	 */
	public function find_for( array $ids ): array {
		$result   = array( 'added' => 0, 'unsure' => 0, 'none' => 0, 'had' => 0, 'failed' => '', 'unchecked' => 0 );
		$ids      = array_values( array_unique( $ids ) );
		$deadline = microtime( true ) + 20; // well inside PHP's time limit: the rest is left for another run
		foreach ( $ids as $i => $id ) {
			if ( $i >= 200 || microtime( true ) > $deadline ) {
				$result['unchecked'] = count( $ids ) - $i;
				break;
			}
			$order = wc_get_order( $id );
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			if ( WaybillService::active( $order ) ) {
				++$result['had'];
				continue;
			}
			$found  = array();
			$asked  = false;
			foreach ( self::searchable() as $courier ) {
				try {
					foreach ( $this->service()->find_at_courier( $order, $courier ) as $shipment ) {
						$found[] = array( $courier, $shipment );
					}
					$asked = true;
				} catch ( CourierError $e ) {
					$result['failed'] = $e->getMessage();
				}
			}
			if ( ! $asked ) {
				++$result['unchecked']; // no courier could be asked: not the same as nothing found
				continue;
			}
			// Added only when certain: one waybill to this buyer, with the order's amount to collect.
			$sure = array_values( array_filter( $found, static fn( array $f ) => $f[1]['amount_ok'] ) );
			if ( 1 !== count( $found ) || 1 !== count( $sure ) ) {
				++$result[ $found ? 'unsure' : 'none' ];
				continue;
			}
			[ $courier, $shipment ] = $sure[0];
			try {
				$this->service()->attach( $order, $courier, $shipment['number'], $shipment['tracking'] instanceof TrackingStatus ? $shipment['tracking'] : null, (int) ( $shipment['cod_minor'] ?? 0 ) );
				++$result['added'];
			} catch ( CourierError $e ) {
				++$result['unsure'];
				$result['failed'] = $e->getMessage();
			}
		}
		return $result;
	}

	public function notice(): void {
		$key    = 'bulcom_waybill_finder_' . get_current_user_id();
		$result = get_transient( $key );
		if ( ! is_array( $result ) ) {
			return;
		}
		delete_transient( $key );
		$parts = array(
			/* translators: %d: number of orders */
			sprintf( _n( 'Waybill added to %d order.', 'Waybills added to %d orders.', (int) $result['added'], 'bulcommerce' ), (int) $result['added'] ),
		);
		if ( $result['unsure'] ) {
			/* translators: %d: number of orders */
			$parts[] = sprintf( _n( '%d order has a possible waybill that is not certain (several, or another amount): choose it on the order.', '%d orders have possible waybills that are not certain (several, or another amount): choose them on each order.', (int) $result['unsure'], 'bulcommerce' ), (int) $result['unsure'] );
		}
		if ( $result['none'] ) {
			/* translators: %d: number of orders */
			$parts[] = sprintf( _n( 'No waybill was found at the courier for %d order.', 'No waybill was found at the courier for %d orders.', (int) $result['none'], 'bulcommerce' ), (int) $result['none'] );
		}
		if ( ! empty( $result['unchecked'] ) ) {
			/* translators: %d: number of orders */
			$parts[] = sprintf( _n( '%d order was not checked: select it again.', '%d orders were not checked: select them again.', (int) $result['unchecked'], 'bulcommerce' ), (int) $result['unchecked'] );
		}
		if ( $result['had'] ) {
			/* translators: %d: number of orders */
			$parts[] = sprintf( _n( '%d order already had a waybill.', '%d orders already had a waybill.', (int) $result['had'], 'bulcommerce' ), (int) $result['had'] );
		}
		if ( '' !== $result['failed'] ) {
			/* translators: %s: courier error */
			$parts[] = sprintf( __( 'The courier answered: %s', 'bulcommerce' ), $result['failed'] );
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', $result['added'] ? 'success' : 'warning', esc_html( implode( ' ', $parts ) ) );
	}
}
