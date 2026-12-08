<?php
/**
 * Company billing details stored on an order.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Company;

final class BuyerDetails {

	public const WANTS_INVOICE = '_bulcom_wants_invoice';
	public const COMPANY_NAME  = '_bulcom_company_name';
	public const EIK           = '_bulcom_eik';
	public const VAT_NUMBER    = '_bulcom_vat_number';
	public const MOL           = '_bulcom_mol';
	public const ADDRESS       = '_bulcom_company_address';
	public const VIES          = '_bulcom_vies';

	public function __construct(
		public bool $wants_invoice,
		public string $company_name,
		public string $eik,
		public string $vat_number,
		public string $mol,
		public string $address,
		public ?ViesResult $vies
	) {}

	/** Order meta WooCommerce uses for the block checkout's additional fields (editable in the order screen). */
	private const BLOCK_META = array(
		'wants_invoice' => '_wc_other/bulcom/wants-invoice',
		'company_name'  => '_wc_other/bulcom/company-name',
		'eik'           => '_wc_other/bulcom/eik',
		'vat_number'    => '_wc_other/bulcom/vat-number',
		'mol'           => '_wc_other/bulcom/mol',
		'address'       => '_wc_other/bulcom/company-address',
	);

	/** @param \WC_Order|\BulCommerce\Orders\SaleOrder $order either shop's order: both answer about their own meta */
	public static function from_order( $order ): self {
		if ( $order->meta_exists( self::BLOCK_META['wants_invoice'] ) ) {
			// Block checkout: WooCommerce's own field values are the source of truth,
			// because the merchant can correct them on the order screen.
			$get          = static fn( string $key ): string => trim( (string) $order->get_meta( self::BLOCK_META[ $key ] ) );
			$vat          = VatNumber::parse( $get( 'vat_number' ) );
			$values       = array(
				'wants_invoice' => in_array( strtolower( $get( 'wants_invoice' ) ), array( '1', 'yes', 'true', 'on' ), true ),
				'company_name'  => $get( 'company_name' ),
				'eik'           => EikValidator::normalize( $get( 'eik' ) ),
				'vat_number'    => $vat ? (string) $vat : $get( 'vat_number' ),
				'mol'           => $get( 'mol' ),
				'address'       => $get( 'address' ),
			);
		} else {
			$values = array(
				'wants_invoice' => 'yes' === $order->get_meta( self::WANTS_INVOICE ),
				'company_name'  => (string) $order->get_meta( self::COMPANY_NAME ),
				'eik'           => (string) $order->get_meta( self::EIK ),
				'vat_number'    => (string) $order->get_meta( self::VAT_NUMBER ),
				'mol'           => (string) $order->get_meta( self::MOL ),
				'address'       => (string) $order->get_meta( self::ADDRESS ),
			);
		}

		// A VIES result only counts for the number that was actually checked.
		$vies_meta = $order->get_meta( self::VIES );
		$vies      = null;
		if ( is_array( $vies_meta ) && ( ! isset( $vies_meta['number'] ) || $vies_meta['number'] === $values['vat_number'] ) ) {
			$vies = ViesResult::from_array( $vies_meta );
		}

		return new self( $values['wants_invoice'], $values['company_name'], $values['eik'], $values['vat_number'], $values['mol'], $values['address'], $vies );
	}

	/**
	 * Validate submitted values. Returns error messages keyed by field, and
	 * the normalised values ready to store.
	 *
	 * A Bulgarian buyer (billing country BG or unknown) must give a valid EIK; a
	 * company from another country gives its EU VAT number instead.
	 *
	 * @param array{wants_invoice:bool,company_name:string,eik:string,vat_number:string,mol:string,address:string,country?:string} $input
	 * @return array{errors:array<string,string>,values:array<string,string>,vies:?ViesResult}
	 */
	public static function validate( array $input, ?ViesClient $vies_client = null ): array {
		$errors = array();
		$values = array(
			self::WANTS_INVOICE => $input['wants_invoice'] ? 'yes' : 'no',
			self::COMPANY_NAME  => trim( $input['company_name'] ),
			self::EIK           => EikValidator::normalize( $input['eik'] ),
			self::VAT_NUMBER    => '',
			self::MOL           => trim( $input['mol'] ),
			self::ADDRESS       => trim( $input['address'] ),
		);
		if ( ! $input['wants_invoice'] ) {
			return array(
				'errors' => array(),
				'values' => array( self::WANTS_INVOICE => 'no' ),
				'vies'   => null,
			);
		}

		if ( '' === $values[ self::COMPANY_NAME ] ) {
			$errors['company_name'] = __( 'Please enter the company name for the invoice.', 'bulcommerce' );
		}
		// A person registered for VAT without an EIK (e.g. a freelancer) has "BG" + their 10-digit
		// personal number as VAT number: that number stands in for the EIK.
		$typed_vat = '' !== trim( $input['vat_number'] ) ? VatNumber::parse( $input['vat_number'] ) : null;
		// A company with a VAT number of another country has no EIK, even when the billing country is
		// Bulgaria (a checkout that does not ask for the country).
		$domestic = in_array( strtoupper( (string) ( $input['country'] ?? '' ) ), array( '', 'BG' ), true ) && ! ( $typed_vat && 'BG' !== $typed_vat->country );
		$personal  = $typed_vat && 'BG' === $typed_vat->country && 10 === strlen( $typed_vat->number ) ? $typed_vat->number : '';
		if ( '' === $values[ self::EIK ] ) {
			if ( $domestic && '' === $personal ) {
				$errors['eik'] = __( 'Please enter the company EIK / UIC.', 'bulcommerce' );
			} elseif ( '' === trim( $input['vat_number'] ) ) {
				$errors['vat_number'] = __( 'Please enter the company\'s EU VAT number.', 'bulcommerce' );
			}
		} elseif ( ! EikValidator::is_valid( $values[ self::EIK ] ) && ( '' === $personal || $values[ self::EIK ] !== $personal ) ) {
			$errors['eik'] = __( 'The EIK / UIC is not valid. Please check the number.', 'bulcommerce' );
		}
		if ( '' === $values[ self::ADDRESS ] ) {
			$errors['address'] = __( 'Please enter the company registered address.', 'bulcommerce' );
		}
		if ( '' === $values[ self::MOL ] && \BulCommerce\Settings::yes( 'mol_required' ) ) {
			$errors['mol'] = __( 'Please enter the managing person (MOL).', 'bulcommerce' );
		}
		if ( '' === trim( $input['vat_number'] ) && \BulCommerce\Settings::yes( 'vat_number_required' ) ) {
			$errors['vat_number'] = __( 'Please enter the company VAT number.', 'bulcommerce' );
		}

		$vies = null;
		if ( '' !== trim( $input['vat_number'] ) ) {
			$vat = VatNumber::parse( $input['vat_number'] );
			if ( ! $vat ) {
				$errors['vat_number'] = __( 'The VAT number format is not valid (e.g. BG123456789).', 'bulcommerce' );
			} elseif ( 'BG' === $vat->country && strlen( $values[ self::EIK ] ) >= 9 && 9 === strlen( $vat->number ) && substr( $values[ self::EIK ], 0, 9 ) !== $vat->number ) {
				$errors['vat_number'] = __( 'A Bulgarian company VAT number is "BG" followed by its EIK, but the numbers entered differ.', 'bulcommerce' );
			} else {
				$values[ self::VAT_NUMBER ] = (string) $vat;
				if ( $vies_client && ! $errors && \BulCommerce\Settings::yes( 'vies_check' ) ) {
					$vies = $vies_client->check( $vat );
					if ( ViesResult::INVALID === $vies->status ) {
						$errors['vat_number'] = __( 'The EU VIES system reports this VAT number as not valid.', 'bulcommerce' );
					} elseif ( ViesResult::UNAVAILABLE === $vies->status && \BulCommerce\Settings::VIES_OUTAGE_BLOCK === \BulCommerce\Settings::get( 'vies_on_outage' ) ) {
						$errors['vat_number'] = __( 'The EU VIES system is temporarily unavailable, so the VAT number cannot be verified. Please try again in a few minutes.', 'bulcommerce' );
					}
				}
			}
		}

		return array(
			'errors' => $errors,
			'values' => $values,
			'vies'   => $vies,
		);
	}

	/** Store validated values on an order that may not be saved yet. */
	public static function store( \WC_Order $order, array $values, ?ViesResult $vies ): void {
		foreach ( $values as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}
		if ( $vies ) {
			$order->update_meta_data(
				self::VIES,
				$vies->to_array() + array(
					'number'     => $values[ self::VAT_NUMBER ] ?? '',
					'checked_at' => time(),
				)
			);
		}
	}

	/** After the order is saved: make an unverified VAT number visible to the merchant. */
	public static function flag_unverified( \WC_Order $order ): void {
		$details = self::from_order( $order );
		if ( ! $details->vies || ViesResult::UNAVAILABLE !== $details->vies->status || $order->get_meta( '_bulcom_vies_flagged' ) ) {
			return;
		}
		$order->update_meta_data( '_bulcom_vies_flagged', 'yes' );
		$order->save();
		\BulCommerce\Support\Alerts::raise(
			sprintf(
				/* translators: 1: VAT number, 2: technical detail */
				__( 'VAT number %1$s was accepted without VIES verification because VIES was unavailable (%2$s). Verify it before issuing the invoice.', 'bulcommerce' ),
				$details->vat_number,
				$details->vies->detail
			),
			$order
		);
	}
}
