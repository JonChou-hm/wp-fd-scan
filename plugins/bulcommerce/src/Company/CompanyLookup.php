<?php
/**
 * Company details for an EIK, to pre-fill the invoice fields at checkout.
 *
 * The free source is VIES: a Bulgarian VAT number is "BG" + the company's
 * 9-digit EIK, and VIES returns the registered name and address of VAT-registered
 * companies. Companies that are not VAT-registered are not in VIES; other
 * sources can answer through the "bulcommerce_company_lookup" filter. The buyer can
 * always correct what was filled in.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Company;

final class CompanyLookup {

	public const FOUND          = 'found';
	public const NOT_REGISTERED = 'not_vat_registered';
	public const INVALID_EIK    = 'invalid_eik';
	public const UNAVAILABLE    = 'unavailable';

	/** @param \Closure(VatNumber):ViesResult|null $vies */
	public function __construct( private ?\Closure $vies = null ) {}

	/** Removes the empty entrance / floor / flat markers VIES leaves in Bulgarian addresses ("вх.. ет.. ап.."). */
	public static function tidy_address( string $address ): string {
		$address = (string) preg_replace( '/(?<![\p{L}\p{N}])(вх|ет|ап)\.(?=\s*(\.|,|$|вх\.|ет\.|ап\.|обл\.|гр\.|с\.))\.?/u', '', $address );
		$address = (string) preg_replace( array( '/\s+,/u', '/\s{2,}/u', '/,\s*,/u' ), array( ',', ' ', ',' ), $address );
		return trim( $address, " ,\t" );
	}

	/** @return array{status:string,name:string,address:string,vat_number:string,source:string} */
	public function lookup( string $eik ): array {
		$eik = EikValidator::normalize( $eik );
		$out = array(
			'status'     => self::INVALID_EIK,
			'name'       => '',
			'address'    => '',
			'vat_number' => '',
			'source'     => '',
		);
		if ( ! preg_match( '/^(\d{9}|\d{13})$/', $eik ) || ! EikValidator::is_valid( $eik ) ) {
			return $out;
		}

		$vat    = VatNumber::parse( 'BG' . substr( $eik, 0, 9 ) );
		$checks = ! function_exists( 'get_option' ) || \BulCommerce\Settings::yes( 'vies_check' );
		$result = $vat && $checks ? ( $this->vies ? ( $this->vies )( $vat ) : ( new ViesClient() )->check( $vat ) ) : ViesResult::unavailable( $checks ? 'No VAT number.' : 'VIES checks are turned off.' );
		if ( ViesResult::VALID === $result->status ) {
			$out = array(
				'status'     => self::FOUND,
				'name'       => $result->name,
				'address'    => self::tidy_address( $result->address ),
				'vat_number' => (string) $vat,
				'source'     => 'vies',
			);
		} else {
			$out['status'] = ViesResult::INVALID === $result->status ? self::NOT_REGISTERED : self::UNAVAILABLE;
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Company details for an EIK from another source (e.g. a paid registry API).
			 * Return the array with status "found" and at least a name to fill the fields.
			 *
			 * @param array  $out Result so far.
			 * @param string $eik Normalised, valid EIK.
			 */
			$filtered = apply_filters( 'bulcommerce_company_lookup', $out, $eik );
			if ( is_array( $filtered ) ) {
				$out = array_map( static fn( $v ) => is_scalar( $v ) ? trim( (string) $v ) : '', array_intersect_key( $filtered + $out, $out ) );
			}
		}
		return $out;
	}
}
