<?php

namespace Neuroon\Connector\Orders;

defined( 'ABSPATH' ) || exit;

interface OrderGateway {
	public function find( string $order_id );

	public function ids_where( array $meta, int $limit, int $offset = 0 ): array;

	public function count_where( array $meta ): int;

	public function created_between( \DateTimeImmutable $from, \DateTimeImmutable $to, array $meta, int $limit ): array;
}
