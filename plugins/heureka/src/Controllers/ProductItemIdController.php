<?php

namespace Heureka\Controllers;

use Heureka\Repositories\ProductItemIdRepository;

class ProductItemIdController {

	private ProductItemIdRepository $product_item_id_repository;

	public function __construct(
		ProductItemIdRepository $product_item_id_repository
	) {
		$this->product_item_id_repository = $product_item_id_repository;
	}

	/**
	 * @param $ids
	 *
	 * @return array
	 */
	public function get_product_ids( $ids ): array {
		$product_ids = [];

		foreach ( $ids as $id ) {
			$product_ids[] = $this->get_product_id( $id );
		}

		return $product_ids;
	}

	/**
	 * @param $id
	 *
	 * @return int
	 */
	public function get_product_id( $id ): int {
		// Defensive: empty / 0 / non-scalar inputs never correspond to a WC product and
		// would trigger a SQL error in the custom-table repository.
		if ( ! is_scalar( $id ) ) {
			return 0;
		}
		$id_str = (string) $id;
		if ( '' === $id_str || '0' === $id_str ) {
			return 0;
		}

		$product_item_id = $this->product_item_id_repository->get_by_item_id( $id );

		return intval( ! is_null( $product_item_id ) ? $product_item_id->product_id : $id );
	}
}
