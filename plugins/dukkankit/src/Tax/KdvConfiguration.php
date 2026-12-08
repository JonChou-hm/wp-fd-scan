<?php
/**
 * Türkiye KDV configuration rules.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Tax;

final class KdvConfiguration {
	/** @return array<int, array{enabled: bool, rate: string, name: string, shipping: bool, class: string, class_name: string}> */
	public static function defaults(): array {
		return array(
			'20' => array(
				'enabled'    => true,
				'rate'       => '20.0000',
				'name'       => 'KDV',
				'shipping'   => true,
				'class'      => 'standard',
				'class_name' => 'Standard',
			),
			'10' => array(
				'enabled'    => true,
				'rate'       => '10.0000',
				'name'       => 'KDV',
				'shipping'   => true,
				'class'      => 'kdv-10',
				'class_name' => 'KDV 10',
			),
			'1'  => array(
				'enabled'    => true,
				'rate'       => '1.0000',
				'name'       => 'KDV',
				'shipping'   => true,
				'class'      => 'kdv-1',
				'class_name' => 'KDV 1',
			),
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $settings Saved settings indexed by default rate.
	 * @return array<int, array{enabled: bool, rate: string, name: string, shipping: bool, class: string, class_name: string}>
	 */
	public static function from_settings( array $settings ): array {
		$configuration = self::defaults();
		foreach ( $configuration as $key => $defaults ) {
			$values = $settings[ $key ] ?? array();
			$rate   = str_replace( ',', '.', trim( (string) ( $values['rate'] ?? $defaults['rate'] ) ) );
			$name   = preg_replace( '/\s+/u', ' ', trim( (string) ( $values['name'] ?? $defaults['name'] ) ) );
			if ( ! is_numeric( $rate ) || (float) $rate < 0 || (float) $rate > 100 ) {
				$rate = $defaults['rate'];
			}
			if ( '' === $name || strlen( $name ) > 200 ) {
				$name = $defaults['name'];
			}
			$configuration[ $key ] = array_merge(
				$defaults,
				array(
					'enabled'  => 'yes' === ( $values['enabled'] ?? 'yes' ),
					'rate'     => number_format( (float) $rate, 4, '.', '' ),
					'name'     => $name,
					'shipping' => 'yes' === ( $values['shipping'] ?? 'yes' ),
				)
			);
		}
		return $configuration;
	}
}
