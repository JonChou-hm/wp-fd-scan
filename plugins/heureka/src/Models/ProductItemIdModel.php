<?php

namespace Heureka\Models;

use HeurekaDeps\Wpify\Model\Attributes\Column;
use HeurekaDeps\Wpify\Model\Model;

class ProductItemIdModel extends Model {

	#[Column( type: Column::INT, primary_key: true, auto_increment: true )]
	public int $id = 0;

	#[Column( type: Column::INT )]
	public int $product_id = 0;

	#[Column( type: Column::VARCHAR )]
	public string $item_id = '';

	#[Column( type: Column::VARCHAR )]
	public string $meta_key = '';

	#[Column( type: 'datetime', default: 'CURRENT_TIMESTAMP' )]
	public string $created_at = '';

	#[Column( type: 'datetime', nullable: true )]
	public string $updated_at = '';

	#[Column( type: 'datetime', nullable: true )]
	public string $deleted_at = '';

}
