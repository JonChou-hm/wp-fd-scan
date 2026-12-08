<?php

namespace Heureka\Enums;

use HeurekaDeps\Hcapi\Codes\PaymentType;

class PaymentTypes {

	public static function get() {
		return array(
			array(
				'label' => __( 'Cash on delivery', 'heureka' ) . ' (' . PaymentType::PAYMENT_CASH_ON_DELIVERY . ')',
				'value' => PaymentType::PAYMENT_CASH_ON_DELIVERY,
			),
			array(
				'label' => __( 'Cash', 'heureka' ) . ' (' . PaymentType::PAYMENT_CASH . ')',
				'value' => PaymentType::PAYMENT_CASH,
			),
			array(
				'label' => __( 'Credit Card', 'heureka' ) . ' (' . PaymentType::PAYMENT_CREDIT_CARD . ')',
				'value' => PaymentType::PAYMENT_CREDIT_CARD,
			),
			array(
				'label' => __( 'Bank Transfer', 'heureka' ) . ' (' . PaymentType::PAYMENT_BANK_TRANSFER . ')',
				'value' => PaymentType::PAYMENT_BANK_TRANSFER,
			),
		);
	}
}
