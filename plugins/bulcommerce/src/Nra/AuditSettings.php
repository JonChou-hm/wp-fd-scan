<?php
/**
 * Settings of the NRA audit file: e-shop registration data and how each
 * payment method is reported.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Nra;

final class AuditSettings {

	public const OPTION = 'bulcom_nra';

	/** Payment types of the audit file (приложение № 38, PAYM). */
	public static function payment_types(): array {
		return array(
			1 => __( '1 - exempt under Art. 3, without postal money transfer (e.g. bank transfer)', 'bulcommerce' ),
			2 => __( '2 - virtual POS', 'bulcommerce' ),
			3 => __( '3 - cash on delivery with postal money transfer', 'bulcommerce' ),
			4 => __( '4 - payment service provider', 'bulcommerce' ),
			5 => __( '5 - other payment not requiring a fiscal receipt', 'bulcommerce' ),
			6 => __( '6 - payment recorded with a fiscal receipt', 'bulcommerce' ),
		);
	}

	/** How money is returned (R_PAYM). */
	public static function refund_types(): array {
		return array(
			1 => __( '1 - to a payment account', 'bulcommerce' ),
			2 => __( '2 - to a card', 'bulcommerce' ),
			3 => __( '3 - in cash', 'bulcommerce' ),
			4 => __( '4 - other', 'bulcommerce' ),
		);
	}

	/**
	 * Codes for the gateways whose nature is known; card and other online
	 * gateways differ (virtual POS or payment service provider) and must be
	 * chosen by the merchant.
	 */
	private const KNOWN = array(
		'cod'             => array( 3, 1 ),
		// FluentCart's name for paying cash on delivery: "Pay with cash upon delivery".
		'offline_payment' => array( 3, 1 ),
		'bacs'            => array( 1, 1 ),
		'cheque'          => array( 5, 4 ),
		''                => array( 5, 4 ), // nothing to pay (e.g. a 100% coupon)
	);

	/** The gateways that mean the courier collects the money, whichever shop named them. */
	public static function is_cod_method( string $method ): bool {
		return in_array( $method, array( 'cod', 'offline_payment' ), true );
	}

	/** How the money goes back, as it is written on a credit note (Bulgarian by law). */
	public static function refund_text( int $code ): string {
		return array(
			1 => 'по платежна сметка',
			2 => 'по картата на клиента',
			3 => 'в брой',
			4 => 'по друг начин',
		)[ $code ] ?? '';
	}

	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'e_shop_n'    => '',
				'domain_name' => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'e_shop_type' => '1',
				'gateways'    => array(),
				'cod_couriers' => array(),
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * The codes of an order's payment. Cash on delivery depends on how its courier pays the money
	 * out: by postal money transfer (3, no fiscal receipt from the shop) or collected in cash (6,
	 * with the shop's fiscal receipt) — chosen per courier below, Speedy's from its own setting.
	 * A payment type set for cash on delivery in the payment methods list still decides.
	 *
	 * @return array{paym:int,r_paym:int,pos_n:string,proc_id:string}|null
	 */
	/** @param \WC_Order|\BulCommerce\Orders\SaleOrder $order */
	public static function for_order( $order, ?string $method = null, ?array $settings = null ): ?array {
		$settings = $settings ?? self::all();
		$method   = $method ?? $order->get_payment_method();
		$codes    = self::gateway( $method, $settings );
		if ( null === $codes || ! self::is_cod_method( $method ) || (int) ( $settings['gateways'][ $method ]['paym'] ?? 0 ) > 0 ) {
			return $codes;
		}
		$courier = \BulCommerce\Shipping\Delivery::from_order( $order )?->courier ?? '';
		if ( '' !== $courier ) {
			$codes['paym'] = self::cod_code( $courier, $settings );
		}
		return $codes;
	}

	/** How a courier's cash on delivery is reported: 3 (postal money transfer) or 6 (cash, fiscal receipt). */
	public static function cod_code( string $courier, ?array $settings = null ): int {
		$settings = $settings ?? self::all();
		$chosen   = (int) ( $settings['cod_couriers'][ $courier ] ?? 0 );
		if ( in_array( $chosen, array( 3, 6 ), true ) ) {
			return $chosen;
		}
		$profile = \BulCommerce\Shipping\CourierProfiles::all()[ $courier ] ?? null;
		if ( $profile && 'speedy' === $courier ) {
			return 'POSTAL_MONEY_TRANSFER' === $profile->get( 'cod_processing' ) ? 3 : 6;
		}
		return 3;
	}

	/**
	 * @return array{paym:int,r_paym:int,pos_n:string,proc_id:string}|null null when not set for a gateway of unknown nature
	 */
	public static function gateway( string $gateway, ?array $settings = null ): ?array {
		$settings = $settings ?? self::all();
		$stored   = is_array( $settings['gateways'][ $gateway ] ?? null ) ? $settings['gateways'][ $gateway ] : array();
		$known    = self::KNOWN[ $gateway ] ?? null;
		$paym     = (int) ( $stored['paym'] ?? 0 ) ?: ( $known[0] ?? 0 );
		if ( ! isset( self::payment_types()[ $paym ] ) ) {
			return null;
		}
		return array(
			'paym'    => $paym,
			'r_paym'  => (int) ( $stored['r_paym'] ?? 0 ) ?: ( $known[1] ?? ( 2 === $paym || 4 === $paym ? 2 : 4 ) ),
			'pos_n'   => trim( (string) ( $stored['pos_n'] ?? '' ) ),
			'proc_id' => trim( (string) ( $stored['proc_id'] ?? '' ) ),
		);
	}

	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array(
			'e_shop_n'    => substr( strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $input['e_shop_n'] ?? '' ) ) ), 0, 10 ),
			'domain_name' => mb_substr( sanitize_text_field( (string) ( $input['domain_name'] ?? '' ) ), 0, 200 ),
			'e_shop_type' => '2' === (string) ( $input['e_shop_type'] ?? '' ) ? '2' : '1',
			'gateways'    => array(),
			'cod_couriers' => array(),
		);
		foreach ( (array) ( $input['cod_couriers'] ?? array() ) as $courier => $code ) {
			$courier = sanitize_key( (string) $courier );
			if ( isset( \BulCommerce\Shipping\CourierProfiles::all()[ $courier ] ) && in_array( (int) $code, array( 3, 6 ), true ) ) {
				$out['cod_couriers'][ $courier ] = (int) $code;
			}
		}
		foreach ( (array) ( $input['gateways'] ?? array() ) as $id => $row ) {
			$id = sanitize_key( (string) $id );
			if ( ! is_array( $row ) ) {
				continue;
			}
			$paym   = (int) ( $row['paym'] ?? 0 );
			$r_paym = (int) ( $row['r_paym'] ?? 0 );
			$out['gateways'][ $id ] = array(
				'paym'    => isset( self::payment_types()[ $paym ] ) ? $paym : 0,
				'r_paym'  => isset( self::refund_types()[ $r_paym ] ) ? $r_paym : 0,
				'pos_n'   => mb_substr( sanitize_text_field( (string) ( $row['pos_n'] ?? '' ) ), 0, 200 ),
				'proc_id' => mb_substr( sanitize_text_field( (string) ( $row['proc_id'] ?? '' ) ), 0, 200 ),
			);
		}
		return $out;
	}
}
