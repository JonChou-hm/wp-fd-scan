<?php
/**
 * Persistence boundary for complete DükkanKit data cleanup.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

interface DataCleanupRepository {
	/** @return array<int, int> */
	public function managed_tax_rate_ids(): array;

	public function delete_tax_rate( int $id ): void;

	/** @param array<int, int> $ids */
	public function store_managed_tax_rate_ids( array $ids ): void;

	/** @return array<int, int> */
	public function order_ids( int $page, int $limit ): array;

	/** @param array<int, string> $keys */
	public function delete_order_meta( int $order_id, array $keys ): void;

	/** @param array<int, string> $names */
	public function delete_options( array $names ): int;
}
