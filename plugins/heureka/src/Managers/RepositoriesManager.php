<?php

namespace Heureka\Managers;

use Heureka\Repositories\OrderRepository;
use Heureka\Repositories\ProductItemIdRepository;
use Heureka\Repositories\ProductRepository;
use HeurekaDeps\Wpify\Model\Manager;

final class RepositoriesManager {

	public function __construct(
		Manager $manager,
		ProductRepository $product_repository,
		OrderRepository $order_repository,
		ProductItemIdRepository $product_item_id_repository
	) {
		$manager->register_repository( $product_repository );
		$manager->register_repository( $order_repository );
		$manager->register_repository( $product_item_id_repository );
	}
}
