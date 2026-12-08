<?php
namespace WooTrendyolSync\Api;

/**
 * What the Lite plugin needs from Trendyol: stock updates and batch results.
 * The Pro add-on extends the HTTP client with product, order and claim endpoints.
 */
interface TrendyolClientInterface {
	/**
	 * POST /integration/inventory/sellers/{sellerId}/products/price-and-inventory
	 * @param array<int,array{barcode:string,quantity?:int,salePrice?:float,listPrice?:float}> $items max 1000
	 * @return string batchRequestId
	 */
	public function update_price_and_inventory( array $items );

	/** GET /integration/product/sellers/{sellerId}/products/batch-requests/{id} */
	public function get_batch_request( $batch_request_id );
}
