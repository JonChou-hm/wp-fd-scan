<?php
/**
 * The raw `pegfx_currencies` option.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * Reads and updates the store's extra currency inside the `pegfx_currencies` option.
 *
 * The option is a list of currency rows. Peg FX offers the base currency plus the first row,
 * its extra currency. Other rows, and fields of a row that Currency_Config does not read,
 * belong to code that extends Peg FX through its hooks: saving the extra currency keeps them,
 * so a store that adds or removes such code keeps its data.
 */
final class Currency_Rows {

	/**
	 * The extra currency, or null when there is none, its row is invalid, or it is the base currency.
	 *
	 * @param mixed  $raw  Raw option value.
	 * @param string $base Store base currency code.
	 * @return Currency_Config|null
	 */
	public static function first( $raw, string $base ): ?Currency_Config {
		$rows   = self::rows( $raw );
		$config = array() === $rows ? null : Currency_Config::from_array( $rows[0] );
		return null === $config || $config->code === $base ? null : $config;
	}

	/**
	 * The stored row for $code, offered or not, or null when no valid row holds it.
	 *
	 * Orders placed in a currency the store no longer offers still read their stored settings,
	 * such as decimals, from here.
	 *
	 * @param mixed  $raw  Raw option value.
	 * @param string $code Currency code.
	 * @return Currency_Config|null
	 */
	public static function find( $raw, string $code ): ?Currency_Config {
		foreach ( self::rows( $raw ) as $row ) {
			$config = Currency_Config::from_array( $row );
			if ( null !== $config && $config->code === $code ) {
				return $config;
			}
		}
		return null;
	}

	/**
	 * The raw option with $config as the extra currency.
	 *
	 * A row that already holds $config's code moves to the front and keeps its other fields.
	 * When the extra currency changes to another code, the previous one stays in the list,
	 * disabled, so no configured currency is lost and none is offered without being chosen.
	 *
	 * @param mixed           $raw    Raw option value.
	 * @param Currency_Config $config New extra currency.
	 * @return array<int, mixed>
	 */
	public static function with_first( $raw, Currency_Config $config ): array {
		$rows = self::rows( $raw );

		$row = array();
		foreach ( $rows as $index => $candidate ) {
			if ( is_array( $candidate ) && Currency_Config::normalize_code( $candidate['code'] ?? '' ) === $config->code ) {
				$row = $candidate;
				unset( $rows[ $index ] );
				break;
			}
		}

		$first = array( $config->to_array() + $row );
		if ( isset( $rows[0] ) ) {
			$previous = $rows[0];
			unset( $rows[0] );
			if ( null !== Currency_Config::from_array( $previous ) ) {
				$previous['enabled'] = false;
				$first[]             = $previous;
			}
		}

		return array_merge( $first, array_values( $rows ) );
	}

	/**
	 * The option's rows as a list.
	 *
	 * @param mixed $raw Raw option value.
	 * @return array<int, mixed>
	 */
	private static function rows( $raw ): array {
		return is_array( $raw ) ? array_values( $raw ) : array();
	}
}
