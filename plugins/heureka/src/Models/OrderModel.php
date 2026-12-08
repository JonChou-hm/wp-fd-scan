<?php

namespace Heureka\Models;

use Heureka\Repositories\OrderRepository;
use HeurekaDeps\Wpify\Model\Attributes\Meta;
use HeurekaDeps\Wpify\Model\Order;

/**
 * @method OrderRepository model_repository()
 */
class OrderModel extends Order {

	#[Meta( '_heureka_id' )]
	public int $_heureka_id = 0;

}
