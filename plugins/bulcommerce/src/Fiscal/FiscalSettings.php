<?php
/**
 * Settings of the fiscal printer integration (option bulcom_fiscal).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Fiscal;

final class FiscalSettings {

	public const OPTION = 'bulcom_fiscal';

	/** ErpNet.FP payment types (PROTOCOL.md). */
	public const PAYMENT_TYPES = array( 'cash', 'card', 'bank', 'check', 'coupons', 'ext-coupons' );

	public static function defaults(): array {
		return array(
			'enabled'           => 'no',
			'mode'              => 'browser',
			'server_url'        => 'http://localhost:8001',
			'printer_id'        => '',
			'device_serial'     => '',
			'text_max'          => '22',
			'pos_code'          => '0001',
			'operator'          => '',
			'operator_password' => '',
			'group_2000'        => '2',
			'group_900'         => '4',
			'group_0'           => '1',
			'group_nonvat'      => '1',
			'auto_status'       => 'manual',
			'payments'          => array(),
		);
	}

	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function enabled(): bool {
		return 'yes' === self::all()['enabled'];
	}

	/** @return array<int,int> rate bp => tax group */
	public static function tax_groups( array $s, bool $vat_registered ): array {
		if ( ! $vat_registered ) {
			return array( 0 => (int) $s['group_nonvat'] );
		}
		return array(
			2000 => (int) $s['group_2000'],
			900  => (int) $s['group_900'],
			0    => (int) $s['group_0'],
		);
	}

	public static function payment_type( array $s, string $gateway ): string {
		$mapped = (string) ( $s['payments'][ $gateway ] ?? '' );
		if ( in_array( $mapped, self::PAYMENT_TYPES, true ) ) {
			return $mapped;
		}
		return match ( $gateway ) {
			// FluentCart calls paying on delivery "offline_payment", and it means cash collected by the
			// courier - the same money the fiscal receipt records as cash.
			'cod', 'offline_payment' => 'cash',
			'bacs'                   => 'bank',
			'cheque'                 => 'check',
			default                  => 'card',
		};
	}

	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$group   = static fn( $v, string $d ): string => (string) max( 1, min( 8, (int) ( $v ?: $d ) ) );
		$out     = array(
			'enabled'           => \BulCommerce\Settings::ticked( $input['enabled'] ?? '' ) ? 'yes' : 'no',
			'mode'              => 'server' === ( $input['mode'] ?? '' ) ? 'server' : 'browser',
			'server_url'        => esc_url_raw( trim( (string) ( $input['server_url'] ?? '' ) ), array( 'http', 'https' ) ),
			'printer_id'        => sanitize_text_field( (string) ( $input['printer_id'] ?? '' ) ),
			'device_serial'     => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $input['device_serial'] ?? '' ) ) ),
			'text_max'          => (string) max( 10, min( 72, (int) ( $input['text_max'] ?? 22 ) ) ),
			'pos_code'          => strtoupper( substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $input['pos_code'] ?? '' ) ), 0, 4 ) ),
			'operator'          => sanitize_text_field( (string) ( $input['operator'] ?? '' ) ),
			'operator_password' => '' === (string) ( $input['operator_password'] ?? '' ) ? (string) $current['operator_password'] : sanitize_text_field( (string) $input['operator_password'] ),
			'group_2000'        => $group( $input['group_2000'] ?? '', '2' ),
			'group_900'         => $group( $input['group_900'] ?? '', '4' ),
			'group_0'           => $group( $input['group_0'] ?? '', '1' ),
			'group_nonvat'      => $group( $input['group_nonvat'] ?? '', '1' ),
			'auto_status'       => in_array( $input['auto_status'] ?? '', array( 'processing', 'completed' ), true ) ? (string) $input['auto_status'] : 'manual',
			'payments'          => array(),
		);
		foreach ( (array) ( $input['payments'] ?? array() ) as $gateway => $type ) {
			if ( in_array( $type, self::PAYMENT_TYPES, true ) ) {
				$out['payments'][ sanitize_key( (string) $gateway ) ] = $type;
			}
		}
		if ( 'yes' === $out['enabled'] && function_exists( 'add_settings_error' ) ) {
			if ( ! preg_match( '/^[A-Z]{2}[0-9]{6}$/', $out['device_serial'] ) ) {
				add_settings_error( self::OPTION, 'bulcom_fiscal_serial', __( 'The fiscal device serial number must be 2 letters and 6 digits (e.g. DT517985). Use "Find printers" to fill it in.', 'bulcommerce' ) );
			}
			if ( 4 !== strlen( $out['pos_code'] ) ) {
				add_settings_error( self::OPTION, 'bulcom_fiscal_pos', __( 'The point-of-sale code must be 4 letters or digits (e.g. 0001).', 'bulcommerce' ) );
			}
			if ( '' === $out['printer_id'] ) {
				add_settings_error( self::OPTION, 'bulcom_fiscal_printer', __( 'Choose the printer (its ID in ErpNet.FP).', 'bulcommerce' ) );
			}
		}
		if ( 'browser' === $out['mode'] ) {
			$out['auto_status'] = 'manual'; // printing from the browser needs someone at the order screen
		}
		return $out;
	}
}
