<?php
namespace WooTrendyolSync\Mapping;

/**
 * Turns plain product rows into Trendyol price-and-inventory items.
 * Pure PHP (no WP calls) so it can be unit-tested.
 *
 * Input row: ['barcode'=>string,'stock'=>?int,'manage_stock'=>bool,'in_stock'=>bool,'regular_price'=>?float,'sale_price'=>?float]
 */
class PriceInventoryMapper {
	const MAX_ITEMS    = 1000;   // per request (documented)
	const MAX_QUANTITY = 20000;  // per product (documented)

	/** @var bool */
	private $include_price;
	/** @var float multiplier applied to WC prices, e.g. 1.15 for +15% marketplace markup */
	private $price_multiplier;
	/** @var int stock to send for in-stock products that do not manage stock */
	private $unmanaged_stock;

	public function __construct( $include_price = false, $price_multiplier = 1.0, $unmanaged_stock = 0 ) {
		$this->include_price    = (bool) $include_price;
		$this->price_multiplier = (float) $price_multiplier > 0 ? (float) $price_multiplier : 1.0;
		$this->unmanaged_stock  = max( 0, (int) $unmanaged_stock );
	}

	/** @return array|null null when the row cannot be synced (no barcode) */
	public function map_row( array $row ) {
		$barcode = isset( $row['barcode'] ) ? trim( (string) $row['barcode'] ) : '';
		if ( '' === $barcode ) {
			return null;
		}
		$item = array(
			'barcode'  => $barcode,
			'quantity' => $this->quantity( $row ),
		);
		if ( $this->include_price ) {
			$prices = $this->prices( $row );
			if ( $prices ) {
				$item += $prices;
			}
		}
		return $item;
	}

	public function quantity( array $row ) {
		if ( empty( $row['manage_stock'] ) ) {
			return ! empty( $row['in_stock'] ) ? min( self::MAX_QUANTITY, $this->unmanaged_stock ) : 0;
		}
		$q = isset( $row['stock'] ) ? (int) $row['stock'] : 0;
		return max( 0, min( self::MAX_QUANTITY, $q ) );
	}

	/** listPrice = crossed-out original, salePrice = selling price; listPrice >= salePrice is required. */
	public function prices( array $row ) {
		$regular = isset( $row['regular_price'] ) && '' !== $row['regular_price'] ? (float) $row['regular_price'] : null;
		$sale    = isset( $row['sale_price'] ) && '' !== $row['sale_price'] ? (float) $row['sale_price'] : null;
		if ( null === $regular && null === $sale ) {
			return array();
		}
		$list    = null !== $regular ? $regular : $sale;
		$selling = null !== $sale ? $sale : $list;
		$list    = round( $list * $this->price_multiplier, 2 );
		$selling = round( $selling * $this->price_multiplier, 2 );
		if ( $selling <= 0 ) {
			return array();
		}
		return array(
			'salePrice' => $selling,
			'listPrice' => max( $list, $selling ),
		);
	}

	/**
	 * @param iterable<array> $rows
	 * @return array{batches: array<int,array>, skipped: string[]}
	 */
	public function map_all( $rows ) {
		$items   = array();
		$skipped = array();
		foreach ( $rows as $row ) {
			$item = $this->map_row( $row );
			if ( null === $item ) {
				$skipped[] = isset( $row['id'] ) ? (string) $row['id'] : '?';
				continue;
			}
			$items[ $item['barcode'] ] = $item; // dedupe by barcode, last wins
		}
		return array(
			'batches' => array_chunk( array_values( $items ), self::MAX_ITEMS ),
			'skipped' => $skipped,
		);
	}
}
