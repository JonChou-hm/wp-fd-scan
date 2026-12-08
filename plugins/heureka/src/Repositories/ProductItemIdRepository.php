<?php

namespace Heureka\Repositories;

use Heureka\Models\ProductItemIdModel;
use HeurekaDeps\Wpify\Model\CustomTableRepository;

class ProductItemIdRepository extends CustomTableRepository {

	public function table_name(): string {
		return 'heureka_product_item_ids';
	}

	public function model(): string {
		return ProductItemIdModel::class;
	}

	/**
	 * @param $post_id
	 *
	 * @return ProductItemIdModel|null
	 */
	public function get_by_product_id( $post_id ): ?ProductItemIdModel {
		$data = $this->find( array(
			'where' => array( 'product_id' => $post_id ),
			'limit' => 1,
		) );

		return ! empty( $data ) ? $data[0] : null;
	}

	/**
	 * @param $item_id
	 *
	 * @return ProductItemIdModel|null
	 */
	public function get_by_item_id( $item_id ): ?ProductItemIdModel {
		$data = $this->find( array(
			'where' => array( 'item_id' => $item_id ),
			'limit' => 1,
		) );

		return ! empty( $data ) ? $data[0] : null;
	}
}
