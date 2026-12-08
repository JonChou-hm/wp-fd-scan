<?php

namespace Heureka\Enums;

use HeurekaDeps\Hcapi\Codes\DeliveryType;

class DeliveryTypes {

	static function get() {
		return array(
			array(
				'label' => __( 'Personal pickup', 'heureka' ) . ' (' . DeliveryType::DELIVERY_TYPE_PERSONAL_PICKUP . ')',
				'value' => DeliveryType::DELIVERY_TYPE_PERSONAL_PICKUP,
			),
			array(
				'label' => __( 'Czech post', 'heureka' ) . ' (' . DeliveryType::DELIVERY_TYPE_CZECH_POST . ')',
				'value' => DeliveryType::DELIVERY_TYPE_CZECH_POST,
			),
			array(
				'label' => __( 'PPL / DPD / Přepravní služba', 'heureka' ) . ' (' . DeliveryType::DELIVERY_TYPE_PPL_DPD . ')',
				'value' => DeliveryType::DELIVERY_TYPE_PPL_DPD,
			),
			array(
				'label' => __( 'Express delivery', 'heureka' ) . ' (' . DeliveryType::DELIVERY_TYPE_EXPRESS . ')',
				'value' => DeliveryType::DELIVERY_TYPE_EXPRESS,
			),
			array(
				'label' => __( 'Special delivery', 'heureka' ) . ' (' . DeliveryType::DELIVERY_TYPE_SPECIAL . ')',
				'value' => DeliveryType::DELIVERY_TYPE_SPECIAL,
			),
			array(
				'label' => __( 'Depot API Delivery', 'heureka' ) . ' (9)',
				'value' => 9,
			),
		);
	}
}
