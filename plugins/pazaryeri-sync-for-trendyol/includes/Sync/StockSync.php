<?php
namespace WooTrendyolSync\Sync;

use WooTrendyolSync\Api\TrendyolClientInterface;
use WooTrendyolSync\Features;
use WooTrendyolSync\Logger;
use WooTrendyolSync\Mapping\PriceInventoryMapper;
use WooTrendyolSync\Settings;


class StockSync {
	private $client;
	private $features;

	public function __construct( TrendyolClientInterface $client, Features $features ) {
		$this->client   = $client;
		$this->features = $features;
	}

	/**
	 * Rows for every published simple product and variation, or only for $only_ids.
	 * @param int[]|null $only_ids
	 */
	public function rows( ?array $only_ids = null ) {
		$source = Settings::get( 'barcode_source' );
		$ids    = null !== $only_ids ? $only_ids : wc_get_products(
			array(
				'type'   => array( 'simple', 'variation' ),
				'status' => 'publish',
				'limit'  => -1,
				'return' => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			switch ( $source ) {
				case 'sku':
					$barcode = $p->get_sku();
					break;
				case 'gtin':
					$barcode = method_exists( $p, 'get_global_unique_id' ) ? $p->get_global_unique_id() : '';
					break;
				default:
					$barcode = $p->get_meta( '_trendyol_barcode' );
			}
			yield array(
				'id'            => $id,
				'barcode'       => apply_filters( 'tysync_product_barcode', $barcode, $p ),
				'stock'         => $p->get_stock_quantity(),
				'manage_stock'  => $p->managing_stock(),
				'in_stock'      => $p->is_in_stock(),
				'regular_price' => $p->get_regular_price(),
				'sale_price'    => $p->is_on_sale() ? $p->get_sale_price() : '',
			);
		}
	}

	/** Stock, plus prices when "Sync prices" is on. Add-ons may swap the mapper (filter `tysync_inventory_mapper`). */
	public function mapper() {
		$default = new PriceInventoryMapper( (bool) Settings::get( 'sync_prices' ), (float) Settings::get( 'price_multiplier' ), (int) Settings::get( 'unmanaged_stock' ) );
		$mapper  = apply_filters( 'tysync_inventory_mapper', $default, $this->features );
		return $mapper instanceof PriceInventoryMapper ? $mapper : $default;
	}

	/** Map products into batches of max 1000 items. @param int[]|null $only_ids */
	public function batches( ?array $only_ids = null ) {
		$result = $this->mapper()->map_all( $this->rows( $only_ids ) );
		if ( $result['skipped'] ) {
			Logger::info( 'stock', sprintf( '%d products skipped (no barcode): %s', count( $result['skipped'] ), implode( ',', array_slice( $result['skipped'], 0, 50 ) ) ) );
		}
		return array_map(
			function ( $items ) {
				return apply_filters( 'tysync_inventory_batch', $items );
			},
			$result['batches']
		);
	}

	/** Send one batch. @return string batchRequestId ('' on failure) */
	public function send( array $items ) {
		try {
			$id = $this->client->update_price_and_inventory( $items );
			Logger::info( 'stock', sprintf( 'Sent %d items, batchRequestId=%s', count( $items ), $id ) );
			$this->remember_batch( $id );
			return $id;
		} catch ( \Throwable $e ) {
			Logger::error( 'stock', $e->getMessage() );
			throw $e;
		}
	}

	private function remember_batch( $id ) {
		if ( '' === (string) $id ) {
			return;
		}
		$all   = (array) get_option( 'tysync_last_batches', array() );
		$all[] = $id;
		update_option( 'tysync_last_batches', array_slice( array_values( array_unique( $all ) ), -50 ), false );
	}

	/** Full sync, sent inline (WP-Cron / "Sync now"). */
	public function run() {
		update_option( 'tysync_last_batches', array(), false );
		$batches = array();
		foreach ( $this->batches() as $items ) {
			try {
				$batches[] = $this->send( $items );
			} catch ( \Throwable $e ) {
				continue; // already logged
			}
		}
		return $batches;
	}

	/** Check queued batch results and log item failures. */
	public function check_batches() {
		foreach ( (array) get_option( 'tysync_last_batches', array() ) as $id ) {
			try {
				$r = $this->client->get_batch_request( $id );
				foreach ( isset( $r['items'] ) ? $r['items'] : array() as $item ) {
					if ( isset( $item['status'] ) && 'SUCCESS' !== $item['status'] ) {
						$bc = $item['requestItem']['barcode'] ?? '?';
						Logger::error( 'batch', sprintf( '%s: %s %s', $bc, $item['status'], implode( '; ', (array) ( $item['failureReasons'] ?? array() ) ) ) );
					}
				}
			} catch ( \Throwable $e ) {
				Logger::error( 'batch', $e->getMessage() );
			}
		}
	}
}
