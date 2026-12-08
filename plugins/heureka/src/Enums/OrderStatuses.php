<?php

namespace Heureka\Enums;

use HeurekaDeps\Hcapi\Codes\OrderStatus;

class OrderStatuses {

	public static function get() {
		return array(
			array(
				'label' => __( 'Shipped — sent to customer', 'heureka' ) . ' (' . OrderStatus::STATUS_SHIPPED . ')',
				'value' => OrderStatus::STATUS_SHIPPED,
			),
			array(
				'label' => __( 'Sent to shop', 'heureka' ) . ' (' . OrderStatus::STATUS_SENT_TO_SHOP . ')',
				'value' => OrderStatus::STATUS_SENT_TO_SHOP,
			),
			array(
				'label' => __( 'Partially completed', 'heureka' ) . ' (' . OrderStatus::STATUS_PARTIALLY_COMPLETED . ')',
				'value' => OrderStatus::STATUS_PARTIALLY_COMPLETED,
			),
			array(
				'label' => __( 'Shop confirmed — in progress', 'heureka' ) . ' (' . OrderStatus::STATUS_SHOP_CONFIRMED . ')',
				'value' => OrderStatus::STATUS_SHOP_CONFIRMED,
			),
			array(
				'label' => __( 'Cancelled by shop', 'heureka' ) . ' (' . OrderStatus::STATUS_CANCEL_SHOP . ')',
				'value' => OrderStatus::STATUS_CANCEL_SHOP,
			),
			array(
				'label' => __( 'Cancelled by customer', 'heureka' ) . ' (' . OrderStatus::STATUS_CANCEL_CUSTOMER . ')',
				'value' => OrderStatus::STATUS_CANCEL_CUSTOMER,
			),
			array(
				'label' => __( 'Cancelled — unpaid', 'heureka' ) . ' (' . OrderStatus::STATUS_CANCEL_UNPAID . ')',
				'value' => OrderStatus::STATUS_CANCEL_UNPAID,
			),
			array(
				'label' => __( 'Returned', 'heureka' ) . ' (' . OrderStatus::STATUS_RETURNED . ')',
				'value' => OrderStatus::STATUS_RETURNED,
			),
			array(
				'label' => __( 'Completed on Heureka', 'heureka' ) . ' (' . OrderStatus::STATUS_COMPLETED_ON_HEUREKA . ')',
				'value' => OrderStatus::STATUS_COMPLETED_ON_HEUREKA,
			),
			array(
				'label' => __( 'Delivered + paid — final completion', 'heureka' ) . ' (' . OrderStatus::STATUS_DELIVERED . ')',
				'value' => OrderStatus::STATUS_DELIVERED,
			),
			array(
				'label' => __( 'Ready for pickup', 'heureka' ) . ' (' . OrderStatus::STATUS_READY_FOR_PICKUP . ')',
				'value' => OrderStatus::STATUS_READY_FOR_PICKUP,
			),
			array(
				'label' => __( 'Shipped to external pickup point', 'heureka' ) . ' (' . OrderStatus::STATUS_SHIPPED_TO_EXTERNAL_POINT . ')',
				'value' => OrderStatus::STATUS_SHIPPED_TO_EXTERNAL_POINT,
			),
		);
	}
}
