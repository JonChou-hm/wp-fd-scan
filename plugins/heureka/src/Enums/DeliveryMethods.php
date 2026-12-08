<?php

namespace Heureka\Enums;

/**
 * Heureka DELIVERY_ID codes per country.
 *
 * Sync source:
 * - CZ: https://sluzby.heureka.cz/napoveda/xml-feed/#DELIVERY
 * - SK: https://sluzby.heureka.sk/napoveda/xml-feed/#DELIVERY
 *
 * Last sync: 2026-04-21
 *
 * Heureka does NOT publish a machine-readable endpoint — update this file
 * manually against the spec pages above.
 */
class DeliveryMethods {

	/**
	 * Delivery methods for Heureka CZ feed.
	 *
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function cz(): array {
		return array(
			// Home delivery (Doručení na adresu)
			array( 'label' => 'Česká pošta - Balík Do ruky', 'value' => 'CESKA_POSTA' ),
			array( 'label' => 'Česká pošta - Doporučená zásilka', 'value' => 'CESKA_POSTA_DOPORUCENA_ZASILKA' ),
			array( 'label' => 'ČSAD Logistik Ostrava', 'value' => 'CSAD_LOGISTIK_OSTRAVA' ),
			array( 'label' => 'DPD', 'value' => 'DPD' ),
			array( 'label' => 'DHL', 'value' => 'DHL' ),
			array( 'label' => 'DSV', 'value' => 'DSV' ),
			array( 'label' => 'FOFR', 'value' => 'FOFR' ),
			array( 'label' => 'Gebrüder Weiss', 'value' => 'GEBRUDER_WEISS' ),
			array( 'label' => 'Geis', 'value' => 'GEIS' ),
			array( 'label' => 'GLS', 'value' => 'GLS' ),
			array( 'label' => 'PPL', 'value' => 'PPL' ),
			array( 'label' => 'Seegmuller', 'value' => 'SEEGMULLER' ),
			array( 'label' => 'TOPTRANS', 'value' => 'TOPTRANS' ),
			array( 'label' => 'UPS', 'value' => 'UPS' ),
			array( 'label' => 'FedEX', 'value' => 'FEDEX' ),
			array( 'label' => 'Raben Logistics', 'value' => 'RABEN_LOGISTICS' ),
			array( 'label' => 'Zásilkovna na adresu', 'value' => 'ZASILKOVNA_NA_ADRESU' ),
			array( 'label' => 'One Courier', 'value' => 'ONE_COURIER' ),
			array( 'label' => 'Rhenus Logistics', 'value' => 'RHENUS_LOGISTICS' ),
			array( 'label' => 'MESSENGER', 'value' => 'MESSENGER' ),
			array( 'label' => 'Balíkovna na adresu', 'value' => 'BALIKOVNA_NA_ADRESU' ),
			array( 'label' => 'QDL', 'value' => 'QDL' ),
			array( 'label' => 'DB SCHENKER', 'value' => 'DB_SCHENKER' ),
			array( 'label' => 'EMONS', 'value' => 'EMONS' ),

			// Pickup points (Výdejní místa)
			array( 'label' => 'Zásilkovna', 'value' => 'ZASILKOVNA' ),
			array( 'label' => 'DPD Pickup', 'value' => 'DPD_PICKUP' ),
			array( 'label' => 'Balíkovna', 'value' => 'BALIKOVNA_DEPOTAPI' ),
			array( 'label' => 'One Point', 'value' => 'ONE_POINT' ),
			array( 'label' => 'PPL Parcelshop', 'value' => 'PPL_PARCELSHOP' ),
			array( 'label' => 'GLS ParcelShop', 'value' => 'GLS_PARCELSHOP' ),
			array( 'label' => 'AlzaPoint', 'value' => 'ALZAPOINT' ),
			array( 'label' => 'UPS Access Point', 'value' => 'UPS_ACCESS_POINT' ),

			// Pickup boxes (Výdejní boxy)
			array( 'label' => 'DPD Box', 'value' => 'DPD_BOX' ),
			array( 'label' => 'Z-BOX', 'value' => 'Z_BOX' ),
			array( 'label' => 'One Box', 'value' => 'ONE_BOX' ),
			array( 'label' => 'PPL Parcelbox', 'value' => 'PPL_PARCELBOX' ),
			array( 'label' => 'Balíkovna-BOX', 'value' => 'BALIKOVNA_BOX' ),
			array( 'label' => 'AlzaBox', 'value' => 'ALZABOX' ),
			array( 'label' => 'GLS Parcelbox', 'value' => 'GLS_PARCELBOX' ),

			// Other (Ostatní)
			array( 'label' => 'Online doručení', 'value' => 'ONLINE' ),
			array( 'label' => 'Vlastní přeprava', 'value' => 'VLASTNI_PREPRAVA' ),
		);
	}

	/**
	 * Delivery methods for Heureka SK feed.
	 *
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function sk(): array {
		return array(
			// Home delivery (Doručenie na adresu)
			array( 'label' => 'Slovenská pošta - Balík na adresu', 'value' => 'SLOVENSKA_POSTA' ),
			array( 'label' => 'DPD', 'value' => 'DPD' ),
			array( 'label' => 'DHL', 'value' => 'DHL' ),
			array( 'label' => 'DSV', 'value' => 'DSV' ),
			array( 'label' => 'Expres Kuriér', 'value' => 'EXPRES_KURIER' ),
			array( 'label' => 'Gebrüder Weiss', 'value' => 'GEBRUDER_WEISS' ),
			array( 'label' => 'Geis', 'value' => 'GEIS' ),
			array( 'label' => 'GLS', 'value' => 'GLS' ),
			array( 'label' => 'Express One', 'value' => 'EXPRESS_ONE' ),
			array( 'label' => 'TOPTRANS', 'value' => 'TOPTRANS' ),
			array( 'label' => 'UPS', 'value' => 'UPS' ),
			array( 'label' => 'FedEX', 'value' => 'FEDEX' ),
			array( 'label' => 'Raben Logistics', 'value' => 'RABEN_LOGISTICS' ),
			array( 'label' => 'SDS', 'value' => 'SDS' ),
			array( 'label' => 'SPS', 'value' => 'SPS' ),
			array( 'label' => 'Packeta domov', 'value' => 'PACKETA_DOMOV' ),
			array( 'label' => 'PaletExpress', 'value' => 'PALETEXPRESS' ),
			array( 'label' => 'WE|DO HOME', 'value' => 'WEDO_HOME' ),
			array( 'label' => 'Rhenus Logistics', 'value' => 'RHENUS_LOGISTICS' ),
			array( 'label' => 'MESSENGER', 'value' => 'MESSENGER' ),
			array( 'label' => 'DEPO', 'value' => 'DEPO' ),
			array( 'label' => 'DACHSER', 'value' => 'DACHSER' ),
			array( 'label' => 'QDL', 'value' => 'QDL' ),
			array( 'label' => 'FOFR', 'value' => 'FOFR' ),
			array( 'label' => 'GO4', 'value' => 'GO4' ),
			array( 'label' => 'DB SCHENKER', 'value' => 'DB_SCHENKER' ),
			array( 'label' => 'EMONS', 'value' => 'EMONS' ),

			// Pickup points (Výdajné miesta)
			array( 'label' => 'Slovenská pošta - Balík na poštu', 'value' => 'SLOVENSKA_POSTA_NAPOSTU_DEPOTAPI' ),
			array( 'label' => 'Packeta', 'value' => 'PACKETA' ),
			array( 'label' => 'DPD Pickup', 'value' => 'DPD_PICKUP' ),
			array( 'label' => 'WE|DO POINT', 'value' => 'WEDO_POINT' ),
			array( 'label' => 'Balíkovo', 'value' => 'BALIKOVO' ),
			array( 'label' => 'GLS ParcelShop', 'value' => 'GLS_PARCELSHOP' ),
			array( 'label' => 'AlzaPoint', 'value' => 'ALZAPOINT' ),
			array( 'label' => 'Pošta Point', 'value' => 'POSTA_POINT' ),
			array( 'label' => 'GLS Depo', 'value' => 'GLS_DEPO' ),
			array( 'label' => 'PPL Parcelshop', 'value' => 'PPL_PARCELSHOP' ),

			// Pickup boxes (Výdajné boxy)
			array( 'label' => 'DPD Box', 'value' => 'DPD_BOX' ),
			array( 'label' => 'Z-BOX', 'value' => 'Z_BOX' ),
			array( 'label' => 'WE|DO BOX', 'value' => 'WEDO_BOX' ),
			array( 'label' => 'BalíkoBOX', 'value' => 'BALIKOBOX' ),
			array( 'label' => 'GLS Balikomat', 'value' => 'GLS_BALIKOMAT' ),
			array( 'label' => 'AlzaBox', 'value' => 'ALZABOX' ),
			array( 'label' => 'Balíkovo Box', 'value' => 'BALIKOVO_BOX' ),
			array( 'label' => 'PPL Parcelbox', 'value' => 'PPL_PARCELBOX' ),

			// Other (Ostatné)
			array( 'label' => 'Online doručenie', 'value' => 'ONLINE' ),
			array( 'label' => 'Vlastná preprava', 'value' => 'VLASTNA_PREPRAVA' ),
		);
	}

	/**
	 * Merged CZ + SK methods, deduplicated by value.
	 *
	 * Used for per-product overrides where the product may appear in both feeds.
	 *
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function get(): array {
		$merged = array();
		foreach ( array_merge( self::cz(), self::sk() ) as $method ) {
			$merged[ $method['value'] ] = $method;
		}

		return array_values( $merged );
	}

	/**
	 * List of valid delivery method codes for the given country.
	 *
	 * @param string $lang 'cs' or 'sk'.
	 * @return array<int, string>
	 */
	public static function valid_codes( string $lang ): array {
		$methods = 'sk' === $lang ? self::sk() : self::cz();

		return array_column( $methods, 'value' );
	}
}
