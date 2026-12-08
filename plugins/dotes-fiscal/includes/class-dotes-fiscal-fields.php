<?php
/**
 * Fiscal fields of a product: definitions, sanitizing and the values in effect
 * (a variation uses its own value or, when empty, the value of its product).
 *
 * The meta keys are the ones Dotes NF-e has always used ("_dotes_nfe_*"), so
 * stores that already filled them keep their data.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fiscal fields.
 */
class Dotes_Fiscal_Fields {

	const NCM                = '_dotes_nfe_ncm';
	const ORIGEM             = '_dotes_nfe_origem';
	const CEST               = '_dotes_nfe_cest';
	const UNIDADE            = '_dotes_nfe_unidade';
	const GTIN               = '_dotes_nfe_gtin';
	const CFOP_INTERNO       = '_dotes_nfe_cfop_interno';
	const CFOP_INTERESTADUAL = '_dotes_nfe_cfop_interestadual';
	const CSOSN              = '_dotes_nfe_csosn';
	const FCP                = '_dotes_nfe_fcp';
	const CCLASSTRIB         = '_dotes_nfe_cclasstrib';

	/**
	 * Field definitions: key => meta key, type, label, help.
	 *
	 * @return array<string,array{meta:string,type:string,label:string,help:string,placeholder?:string}>
	 */
	public static function definitions() {
		return array(
			'ncm'                => array(
				'meta'        => self::NCM,
				'type'        => 'text',
				'label'       => __( 'NCM', 'dotes-fiscal' ),
				'help'        => __( 'Mercosur Common Nomenclature: 8 digits, with or without dots (for example 9405.29.00). Checked against the official table.', 'dotes-fiscal' ),
				'placeholder' => '0000.00.00',
			),
			'origem'             => array(
				'meta'  => self::ORIGEM,
				'type'  => 'select',
				'label' => __( 'Origin', 'dotes-fiscal' ),
				'help'  => __( 'Origin of the goods (0 = domestic). Use 3, 5 or 8 when the product has relevant imported content.', 'dotes-fiscal' ),
			),
			'cest'               => array(
				'meta'        => self::CEST,
				'type'        => 'text',
				'label'       => __( 'CEST', 'dotes-fiscal' ),
				'help'        => __( 'Tax substitution code: 7 digits. Only for products listed in the CEST table; leave empty otherwise.', 'dotes-fiscal' ),
				'placeholder' => '00.000.00',
			),
			'unidade'            => array(
				'meta'        => self::UNIDADE,
				'type'        => 'text',
				'label'       => __( 'Commercial unit', 'dotes-fiscal' ),
				'help'        => __( 'Unit of sale, up to 6 characters (UN, KG, M, CX...). Empty means UN.', 'dotes-fiscal' ),
				'placeholder' => 'UN',
			),
			'gtin'               => array(
				'meta'        => self::GTIN,
				'type'        => 'text',
				'label'       => __( 'GTIN / EAN', 'dotes-fiscal' ),
				'help'        => __( 'Barcode with 8, 12, 13 or 14 digits. Empty means the product has no barcode ("SEM GTIN").', 'dotes-fiscal' ),
			),
			'cfop_interno'       => array(
				'meta'        => self::CFOP_INTERNO,
				'type'        => 'text',
				'label'       => __( 'CFOP within the state', 'dotes-fiscal' ),
				'help'        => __( 'Only to override the default of your issuer for this product: 4 digits starting with 5 (for example 5102).', 'dotes-fiscal' ),
				'placeholder' => '5102',
			),
			'cfop_interestadual' => array(
				'meta'        => self::CFOP_INTERESTADUAL,
				'type'        => 'text',
				'label'       => __( 'CFOP to other states', 'dotes-fiscal' ),
				'help'        => __( 'Only to override the default of your issuer for this product: 4 digits starting with 6 (for example 6108).', 'dotes-fiscal' ),
				'placeholder' => '6108',
			),
			'csosn'              => array(
				'meta'  => self::CSOSN,
				'type'  => 'select',
				'label' => __( 'CSOSN', 'dotes-fiscal' ),
				'help'  => __( 'ICMS situation code for companies in the Simples Nacional. Empty uses the default of your issuer (usually 102).', 'dotes-fiscal' ),
			),
			'fcp'                => array(
				'meta'  => self::FCP,
				'type'  => 'checkbox',
				'label' => __( 'Subject to FCP', 'dotes-fiscal' ),
				'help'  => __( 'Check only if the law of the destination state lists this product as subject to the Poverty Fund (FCP). Confirm with your accountant.', 'dotes-fiscal' ),
			),
			'cclasstrib'         => array(
				'meta'        => self::CCLASSTRIB,
				'type'        => 'text',
				'label'       => __( 'cClassTrib (IBS/CBS)', 'dotes-fiscal' ),
				'help'        => __( 'cClassTrib of the tax reform: 6 digits from the official table of the Receita Federal (for example 000001, fully taxed). Optional for now. Some classifications only apply to certain NCM codes, and the plugin checks it.', 'dotes-fiscal' ),
				'placeholder' => '000001',
			),
		);
	}

	/**
	 * Origins of the goods (table A of the ICMS CST).
	 *
	 * @return array<string,string>
	 */
	public static function origins() {
		return array(
			'0' => __( '0 – Domestic, except codes 3, 4, 5 and 8', 'dotes-fiscal' ),
			'1' => __( '1 – Foreign, direct import, except code 6', 'dotes-fiscal' ),
			'2' => __( '2 – Foreign, bought in the domestic market, except code 7', 'dotes-fiscal' ),
			'3' => __( '3 – Domestic, imported content over 40% and up to 70%', 'dotes-fiscal' ),
			'4' => __( '4 – Domestic, made under the basic production processes (PPB)', 'dotes-fiscal' ),
			'5' => __( '5 – Domestic, imported content up to 40%', 'dotes-fiscal' ),
			'6' => __( '6 – Foreign, direct import, no domestic equivalent (CAMEX list)', 'dotes-fiscal' ),
			'7' => __( '7 – Foreign, bought in the domestic market, no domestic equivalent (CAMEX list)', 'dotes-fiscal' ),
			'8' => __( '8 – Domestic, imported content over 70%', 'dotes-fiscal' ),
		);
	}

	/**
	 * CSOSN codes (Simples Nacional).
	 *
	 * @return array<string,string>
	 */
	public static function csosn_codes() {
		return array(
			'101' => __( '101 – Taxed, with ICMS credit', 'dotes-fiscal' ),
			'102' => __( '102 – Taxed, without ICMS credit', 'dotes-fiscal' ),
			'103' => __( '103 – Exempt within the revenue range', 'dotes-fiscal' ),
			'201' => __( '201 – With credit and tax substitution (ST)', 'dotes-fiscal' ),
			'202' => __( '202 – Without credit and with tax substitution (ST)', 'dotes-fiscal' ),
			'203' => __( '203 – Exempt within the revenue range, with ST', 'dotes-fiscal' ),
			'300' => __( '300 – Immune', 'dotes-fiscal' ),
			'400' => __( '400 – Not taxed by the Simples Nacional', 'dotes-fiscal' ),
			'500' => __( '500 – ICMS already charged by ST or in advance', 'dotes-fiscal' ),
			'900' => __( '900 – Other', 'dotes-fiscal' ),
		);
	}

	/**
	 * Options of a select field.
	 *
	 * @param string $key Field key.
	 * @return array<string,string>
	 */
	public static function options( $key ) {
		return 'origem' === $key ? self::origins() : ( 'csosn' === $key ? self::csosn_codes() : array() );
	}

	/**
	 * Sanitizes a submitted value of a field. Returns the value to store and,
	 * by reference, a problem to show ('' when none).
	 *
	 * @param string $key     Field key.
	 * @param mixed  $value   Submitted value.
	 * @param string $problem Problem found (output).
	 * @return string
	 */
	public static function sanitize( $key, $value, &$problem = '' ) {
		$problem = '';
		$value   = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $value ) {
			return '';
		}

		switch ( $key ) {
			case 'ncm':
				$value = dotes_fiscal_digits( $value );
				$check = Dotes_Fiscal_Ncm::check( $value );
				if ( 'format' === $check ) {
					$problem = __( 'The NCM must have 8 digits.', 'dotes-fiscal' );
				} elseif ( 'unknown' === $check ) {
					$problem = __( 'This NCM is not in the official table in force. Check the code with your accountant.', 'dotes-fiscal' );
				}
				return $value;
			case 'origem':
			case 'csosn':
				$value = dotes_fiscal_digits( $value );
				return isset( self::options( $key )[ $value ] ) ? $value : '';
			case 'cest':
				$value = dotes_fiscal_digits( $value );
				if ( 7 !== strlen( $value ) ) {
					$problem = __( 'The CEST must have 7 digits.', 'dotes-fiscal' );
				}
				return $value;
			case 'unidade':
				return mb_substr( strtoupper( $value ), 0, 6 );
			case 'gtin':
				if ( 'SEM GTIN' === strtoupper( $value ) ) {
					return 'SEM GTIN';
				}
				$value = dotes_fiscal_digits( $value );
				if ( ! in_array( strlen( $value ), array( 8, 12, 13, 14 ), true ) ) {
					$problem = __( 'The GTIN must have 8, 12, 13 or 14 digits.', 'dotes-fiscal' );
				}
				return $value;
			case 'cfop_interno':
			case 'cfop_interestadual':
				$value = dotes_fiscal_digits( $value );
				$first = 'cfop_interno' === $key ? '5' : '6';
				if ( 4 !== strlen( $value ) || $first !== $value[0] ) {
					/* translators: %s: digit 5 or 6. */
					$problem = sprintf( __( 'The CFOP must have 4 digits and start with %s.', 'dotes-fiscal' ), $first );
				}
				return $value;
			case 'cclasstrib':
				$value = dotes_fiscal_digits( $value );
				if ( ! Dotes_Fiscal_Cclasstrib::is_well_formed( $value ) ) {
					$problem = __( 'The tax classification (cClassTrib) must have 6 digits.', 'dotes-fiscal' );
				}
				return $value;
			case 'fcp':
				return in_array( $value, array( 'yes', 'no' ), true ) ? $value : '';
		}
		return $value;
	}

	/**
	 * Whether an empty variation field uses the value of its product.
	 *
	 * @param string $key Field key.
	 * @return bool
	 */
	public static function inherits( $key ) {
		return 'gtin' !== $key;
	}

	/**
	 * Values stored on a product or variation (without inheritance).
	 *
	 * @param WC_Product $product Product.
	 * @return array<string,string>
	 */
	public static function own_values( $product ) {
		$values = array();
		foreach ( self::definitions() as $key => $field ) {
			$values[ $key ] = (string) $product->get_meta( $field['meta'], true, 'edit' );
		}
		return $values;
	}

	/**
	 * Values in effect: a variation inherits each empty field from its product,
	 * except the GTIN (each variation has its own barcode).
	 *
	 * @param WC_Product|int $product Product, variation or ID.
	 * @return array<string,string>|null Null when the product does not exist.
	 */
	public static function effective_values( $product ) {
		$product = $product instanceof WC_Product ? $product : wc_get_product( $product );
		if ( ! $product ) {
			return null;
		}
		$values = self::own_values( $product );
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				foreach ( self::own_values( $parent ) as $key => $value ) {
					if ( '' === $values[ $key ] && self::inherits( $key ) ) {
						$values[ $key ] = $value;
					}
				}
			}
		}
		return $values;
	}
}
