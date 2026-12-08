<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\Identity\Identity;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class OrderPayloads {
	private const ATTRIBUTION = array(
		'utmSource'   => '_wc_order_attribution_utm_source',
		'utmMedium'   => '_wc_order_attribution_utm_medium',
		'utmCampaign' => '_wc_order_attribution_utm_campaign',
		'utmContent'  => '_wc_order_attribution_utm_content',
		'utmTerm'     => '_wc_order_attribution_utm_term',
	);

	private const MAX_COUPONS        = 10;
	private const COUPON_LENGTH      = 50;
	private const ATTRIBUTION_LENGTH = 100;

	private $identity;
	private $snapshots;
	private $payment;
	private $lines;

	public function __construct( Identity $identity, OrderSnapshot $snapshots, PaymentState $payment, OrderLines $lines ) {
		$this->identity  = $identity;
		$this->snapshots = $snapshots;
		$this->payment   = $payment;
		$this->lines     = $lines;
	}

	public static function normalize_currency( string $raw ): ?string {
		$currency = strtoupper( trim( $raw ) );
		return 1 === preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : null;
	}

	public function placed( $order ): ?array {
		$created  = $order->get_date_created();
		$currency = self::normalize_currency( (string) $order->get_currency() );
		if ( null === $created || null === $currency ) {
			return null;
		}
		$head     = array(
			'contract'   => 'plugin-order/1',
			'orderId'    => (string) $order->get_id(),
			'total'      => max( 0.0, round( (float) $order->get_total(), 2 ) ),
			'currency'   => $currency,
			'occurredAt' => self::instant( $created ),
			'visitorId'  => $this->snapshots->visitor_id( $order ),
		);
		$extra    = $this->extra( $order );
		$tail     = array(
			'payment'  => array(
				'confirmed' => $this->payment->confirmed( $order ),
				'method'    => $this->payment->method( $order ),
			),
			'consent'  => $this->snapshots->consent_block( $order ),
			'producer' => self::producer(),
		);
		$customer = $this->customer( $order );
		if ( array() === $customer ) {
			return array_merge( $head, $extra, $tail );
		}
		return array_merge( $head, $extra, array( 'customer' => $customer ), $tail );
	}

	public function lines_omitted( $order ): int {
		return $this->lines->omitted( $order );
	}

	public function paid( $order ): array {
		return array(
			'contract' => 'plugin-order-paid/1',
			'paidAt'   => $this->payment->paid_at( $order ),
			'consent'  => $this->snapshots->consent_block( $order ),
			'producer' => self::producer(),
		);
	}

	private function extra( $order ): array {
		$extra = array(
			'shopCurrency'    => self::shop_currency(),
			'discountTotal'   => self::amount( $order->get_discount_total() ),
			'shippingTotal'   => self::amount( $order->get_shipping_total() ),
			'taxTotal'        => self::amount( $order->get_total_tax() ),
			'billingCountry'  => self::country( $order->get_billing_country() ),
			'shippingCountry' => self::country( $order->get_shipping_country() ),
			'couponCodes'     => self::coupons( $order->get_coupon_codes() ),
		);
		foreach ( self::ATTRIBUTION as $key => $meta ) {
			$value = self::free_text( $order->get_meta( $meta ), self::ATTRIBUTION_LENGTH );
			if ( null !== $value && '(none)' !== $value ) {
				$extra[ $key ] = $value;
			}
		}
		$extra['lines'] = $this->lines->of( $order );
		return $extra;
	}

	private function customer( $order ): array {
		$id    = $this->identity->customer_id_of_order( $order );
		$email = $this->identity->customer_email_of_order( $order );
		if ( null === $id && null === $email ) {
			return array();
		}
		return array(
			'externalCustomerId' => $id,
			'email'              => $email,
		);
	}

	private static function shop_currency(): ?string {
		return function_exists( 'get_woocommerce_currency' ) ? self::normalize_currency( (string) get_woocommerce_currency() ) : null;
	}

	private static function amount( $raw ): float {
		return max( 0.0, round( (float) $raw, 2 ) );
	}

	private static function country( $raw ): ?string {
		$country = strtoupper( trim( (string) $raw ) );
		return 1 === preg_match( '/^[A-Z]{2}$/', $country ) ? $country : null;
	}

	private static function coupons( $codes ): array {
		$kept = array();
		foreach ( (array) $codes as $code ) {
			$text = self::free_text( $code, self::COUPON_LENGTH );
			if ( null !== $text ) {
				$kept[] = $text;
			}
			if ( count( $kept ) >= self::MAX_COUPONS ) {
				break;
			}
		}
		return $kept;
	}

	private static function free_text( $raw, int $limit ): ?string {
		$text = trim( sanitize_text_field( (string) $raw ) );
		if ( '' === $text || 1 === preg_match( '/[@\x00-\x1F\x7F]/', $text ) || OrderLines::length( $text ) > $limit ) {
			return null;
		}
		return $text;
	}

	private static function producer(): array {
		return array(
			'connector' => Version::CURRENT,
			'plugin'    => 'neuroon-connector',
		);
	}

	private static function instant( $moment ): string {
		return ( new \DateTimeImmutable( '@' . $moment->getTimestamp() ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}
}
