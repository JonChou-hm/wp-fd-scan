<?php

namespace Heureka\Repositories;

use Heureka\Models\ProductModel;

/**
 * @method ProductModel|null get( $source = null )
 */
class ProductRepository extends \HeurekaDeps\Wpify\Model\ProductRepository {

	public function model(): string {
		return ProductModel::class;
	}
}
