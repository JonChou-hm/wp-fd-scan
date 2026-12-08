<?php
/**
 * Helper functions and backward-compatible public API.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'ifw_flag_countries' ) ) {
	/**
	 * Country names used for the invoice flag setting. The stored option value is the
	 * country name (kept for backward compatibility with existing installs).
	 *
	 * @return array<string,string> Country code => name.
	 */
	function ifw_flag_countries() {
		return array(
			'AF' => 'Afghanistan',
			'AX' => 'Aland Islands',
			'AL' => 'Albania',
			'DZ' => 'Algeria',
			'AS' => 'American Samoa',
			'AD' => 'Andorra',
			'AO' => 'Angola',
			'AI' => 'Anguilla',
			'AQ' => 'Antarctica',
			'AG' => 'Antigua And Barbuda',
			'AR' => 'Argentina',
			'AM' => 'Armenia',
			'AW' => 'Aruba',
			'AU' => 'Australia',
			'AT' => 'Austria',
			'AZ' => 'Azerbaijan',
			'BS' => 'Bahamas',
			'BH' => 'Bahrain',
			'BD' => 'Bangladesh',
			'BB' => 'Barbados',
			'BY' => 'Belarus',
			'BE' => 'Belgium',
			'BZ' => 'Belize',
			'BJ' => 'Benin',
			'BM' => 'Bermuda',
			'BT' => 'Bhutan',
			'BO' => 'Bolivia',
			'BA' => 'Bosnia And Herzegovina',
			'BW' => 'Botswana',
			'BV' => 'Bouvet Island',
			'BR' => 'Brazil',
			'BN' => 'Brunei Darussalam',
			'BG' => 'Bulgaria',
			'BF' => 'Burkina Faso',
			'BI' => 'Burundi',
			'KH' => 'Cambodia',
			'CM' => 'Cameroon',
			'CA' => 'Canada',
			'CV' => 'Cape Verde',
			'KY' => 'Cayman Islands',
			'CF' => 'Central African Republic',
			'TD' => 'Chad',
			'CL' => 'Chile',
			'CN' => 'China',
			'CX' => 'Christmas Island',
			'CC' => 'Cook Islands',
			'CO' => 'Colombia',
			'KM' => 'Comoros',
			'CG' => 'Congo',
			'CK' => 'Cook Islands',
			'CR' => 'Costa Rica',
			'CI' => 'Cote DIvoire',
			'HR' => 'Croatia',
			'CU' => 'Cuba',
			'CY' => 'Cyprus',
			'CZ' => 'Czech Republic',
			'DK' => 'Denmark',
			'DJ' => 'Djibouti',
			'DM' => 'Dominica',
			'DO' => 'Dominican Republic',
			'EC' => 'Ecuador',
			'EG' => 'Egypt',
			'SV' => 'El Salvador',
			'GQ' => 'Equatorial Guinea',
			'ER' => 'Eritrea',
			'EE' => 'Estonia',
			'ET' => 'Ethiopia',
			'FK' => 'Falkland Islands (Malvinas)',
			'FO' => 'Faroe Islands',
			'FJ' => 'Fiji',
			'FI' => 'Finland',
			'FR' => 'France',
			'GF' => 'French Guiana',
			'PF' => 'French Polynesia',
			'TF' => 'French Southern Territories',
			'GA' => 'Gabon',
			'GM' => 'Gambia',
			'GE' => 'Georgia',
			'DE' => 'Germany',
			'GH' => 'Ghana',
			'GI' => 'Gibraltar',
			'GR' => 'Greece',
			'GL' => 'Greenland',
			'GD' => 'Grenada',
			'GP' => 'Guadeloupe',
			'GU' => 'Guam',
			'GT' => 'Guatemala',
			'GG' => 'Guernsey',
			'GN' => 'Guinea',
			'GW' => 'Guinea-Bissau',
			'GY' => 'Guyana',
			'HT' => 'Haiti',
			'HM' => 'Heard Island and Mcdonald Islands',
			'HN' => 'Honduras',
			'HK' => 'Hong Kong',
			'HU' => 'Hungary',
			'IS' => 'Iceland',
			'IN' => 'India',
			'ID' => 'Indonesia',
			'IR' => 'Iran',
			'IQ' => 'Iraq',
			'IE' => 'Ireland',
			'IM' => 'Isle Of Man',
			'IL' => 'Israel',
			'IT' => 'Italy',
			'JM' => 'Jamaica',
			'JP' => 'Japan',
			'JE' => 'Jersey',
			'JO' => 'Jordan',
			'KZ' => 'Kazakhstan',
			'KE' => 'Kenya',
			'KI' => 'Kiribati',
			'KR' => 'Korea',
			'KW' => 'Kuwait',
			'KG' => 'Kyrgyzstan',
			'LA' => 'Laos',
			'LV' => 'Latvia',
			'LB' => 'Lebanon',
			'LS' => 'Lesotho',
			'LR' => 'Liberia',
			'LY' => 'Libyan Arab Jamahiriya',
			'LI' => 'Liechtenstein',
			'LT' => 'Lithuania',
			'LU' => 'Luxembourg',
			'MO' => 'Macao',
			'MK' => 'Macedonia',
			'MG' => 'Madagascar',
			'MW' => 'Malawi',
			'MY' => 'Malaysia',
			'MV' => 'Maldives',
			'ML' => 'Mali',
			'MT' => 'Malta',
			'MH' => 'Marshall Islands',
			'MQ' => 'Martinique',
			'MR' => 'Mauritania',
			'MU' => 'Mauritius',
			'YT' => 'Mayotte',
			'MX' => 'Mexico',
			'FM' => 'Micronesia',
			'MD' => 'Moldova',
			'MC' => 'Monaco',
			'MN' => 'Mongolia',
			'ME' => 'Montenegro',
			'MS' => 'Montserrat',
			'MA' => 'Morocco',
			'MZ' => 'Mozambique',
			'MM' => 'Myanmar',
			'NA' => 'Namibia',
			'NR' => 'Nauru',
			'NP' => 'Nepal',
			'NL' => 'Netherlands',
			'NC' => 'New Caledonia',
			'NZ' => 'New Zealand',
			'NI' => 'Nicaragua',
			'NE' => 'Niger',
			'NG' => 'Nigeria',
			'NU' => 'Niue',
			'NF' => 'Norfolk Island',
			'MP' => 'Northern Mariana Islands',
			'NO' => 'Norway',
			'OM' => 'Oman',
			'PK' => 'Pakistan',
			'PW' => 'Palau',
			'PS' => 'Palestinian',
			'PA' => 'Panama',
			'PG' => 'Papua New Guinea',
			'PY' => 'Paraguay',
			'PE' => 'Peru',
			'PH' => 'Philippines',
			'PN' => 'Pitcairn',
			'PL' => 'Poland',
			'PT' => 'Portugal',
			'PR' => 'Puerto Rico',
			'QA' => 'Qatar',
			'RE' => 'Reunion',
			'RO' => 'Romania',
			'RU' => 'Russia',
			'RW' => 'Rwanda',
			'BL' => 'Saint Barthelemy',
			'SH' => 'Saint Helena',
			'KN' => 'Saint Kitts And Nevis',
			'LC' => 'Saint Lucia',
			'MF' => 'Saint Martin',
			'PM' => 'Saint Pierre And Miquelon',
			'VC' => 'Saint Vincent And Grenadines',
			'WS' => 'Samoa',
			'SM' => 'San Marino',
			'ST' => 'Sao Tome And Principe',
			'SA' => 'Saudi Arabia',
			'SN' => 'Senegal',
			'RS' => 'Serbia',
			'SC' => 'Seychelles',
			'SL' => 'Sierra Leone',
			'SG' => 'Singapore',
			'SK' => 'Slovakia',
			'SI' => 'Slovenia',
			'SB' => 'Solomon Islands',
			'SO' => 'Somalia',
			'ZA' => 'South Africa',
			'GS' => 'South Georgia And Sandwich Isl',
			'ES' => 'Spain',
			'LK' => 'Sri Lanka',
			'SD' => 'Sudan',
			'SR' => 'Suriname',
			'SJ' => 'Svalbard And Jan Mayen',
			'SZ' => 'Swaziland',
			'SE' => 'Sweden',
			'CH' => 'Switzerland',
			'SY' => 'Syrian',
			'TW' => 'Taiwan',
			'TJ' => 'Tajikistan',
			'TZ' => 'Tanzania',
			'TH' => 'Thailand',
			'TL' => 'Timor-Leste',
			'TG' => 'Togo',
			'TK' => 'Tokelau',
			'TO' => 'Tonga',
			'TT' => 'Trinidad And Tobago',
			'TN' => 'Tunisia',
			'TR' => 'Turkey',
			'TM' => 'Turkmenistan',
			'TC' => 'Turks And Caicos Islands',
			'TV' => 'Tuvalu',
			'UG' => 'Uganda',
			'UA' => 'Ukraine',
			'AE' => 'United Arab Emirates',
			'GB' => 'United Kingdom',
			'US' => 'United States',
			'UM' => 'United States Outlying Islands',
			'UY' => 'Uruguay',
			'UZ' => 'Uzbekistan',
			'VU' => 'Vanuatu',
			'VE' => 'Venezuela',
			'VN' => 'Vietnam',
			'VG' => 'Virgin Islands British',
			'VI' => 'Virgin Islands US',
			'WF' => 'Wallis And Futuna',
			'EH' => 'Western Sahara',
			'YE' => 'Yemen',
			'ZM' => 'Zambia',
			'ZW' => 'Zimbabwe',
		);
	}
}

if ( ! function_exists( 'ifw_flag_url' ) ) {
	/**
	 * Resolve the flag image URL for a stored country name.
	 *
	 * @param string $country_name Country name as saved in the "countries_flag" option.
	 * @return string Flag URL or empty string.
	 */
	function ifw_flag_url( $country_name ) {
		$country_name = (string) $country_name;
		if ( '' === $country_name || ! in_array( $country_name, ifw_flag_countries(), true ) ) {
			return '';
		}
		static $files = null;
		if ( null === $files ) {
			$files = array();
			foreach ( (array) glob( IFW_DIR . 'assets/flags/*.jpg' ) as $file ) {
				$base                           = basename( $file, '.jpg' );
				$files[ strtolower( $base ) ] = $base;
			}
		}
		$key = strtolower( str_replace( array( ' ', '-' ), '_', $country_name ) );
		if ( ! isset( $files[ $key ] ) ) {
			return '';
		}
		return IFW_URL . 'assets/flags/' . rawurlencode( $files[ $key ] ) . '.jpg';
	}
}

if ( ! function_exists( 'ifw_eu_countries' ) ) {
	/**
	 * EU member states (WooCommerce country codes) plus Northern Ireland (XI) for VAT purposes.
	 *
	 * @return string[]
	 */
	function ifw_eu_countries() {
		return apply_filters(
			'ifw_eu_countries',
			array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' )
		);
	}
}

if ( ! function_exists( 'invoice_for_woocommerce_isEU' ) ) {
	/**
	 * Backward compatible: check whether a country code (WooCommerce code or VAT prefix) is in the EU.
	 *
	 * @param string $countrycode Country code.
	 * @return bool
	 */
	function invoice_for_woocommerce_isEU( $countrycode ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName
		$countrycode = strtoupper( (string) $countrycode );
		if ( in_array( $countrycode, array( 'EL', 'XI' ), true ) ) {
			return true;
		}
		return in_array( $countrycode, ifw_eu_countries(), true );
	}
}

if ( ! function_exists( 'ifw_invoices_dir' ) ) {
	/**
	 * Directory where invoice PDF files are stored.
	 *
	 * @return string Absolute path with trailing slash.
	 */
	function ifw_invoices_dir() {
		$upload = wp_upload_dir( null, false );
		return trailingslashit( $upload['basedir'] ) . 'invoices/';
	}
}

if ( ! function_exists( 'invoice_for_woocommerce_get_invoice_path' ) ) {
	/**
	 * Get the stored PDF path for an order invoice (it may not exist yet).
	 *
	 * File names contain a random token so they cannot be guessed, even on servers
	 * that ignore .htaccess (e.g. Nginx).
	 *
	 * @param int|WC_Order $order Order or order ID.
	 * @param string       $lang  Empty for the main invoice or "lang" for the second-language invoice.
	 * @return string Absolute path, or empty string if the order does not exist.
	 */
	function invoice_for_woocommerce_get_invoice_path( $order, $lang = '' ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return '';
		}
		$meta_key = 'lang' === $lang ? '_ifw_invoice_file_lang' : '_ifw_invoice_file';
		$file     = (string) $order->get_meta( $meta_key );
		if ( '' === $file || basename( $file ) !== $file ) {
			$file = $order->get_id() . ( 'lang' === $lang ? '_lang' : '' ) . '-' . wp_generate_password( 20, false, false ) . '.pdf';
			$order->update_meta_data( $meta_key, $file );
			$order->save_meta_data();
		}
		return ifw_invoices_dir() . $file;
	}
}

if ( ! function_exists( 'ifw_format_amount' ) ) {
	/**
	 * Format an amount the same way as earlier versions (2 decimals, dot separator).
	 *
	 * @param mixed $amount Amount.
	 * @return string
	 */
	function ifw_format_amount( $amount ) {
		return number_format( (float) $amount, 2, '.', '' );
	}
}

if ( ! function_exists( 'invoice_for_woocommerce_missing_wc_notice' ) ) {
	/**
	 * Admin notice shown when WooCommerce is not active.
	 */
	function invoice_for_woocommerce_missing_wc_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p>
				<?php esc_html_e( 'Invoice for WooCommerce requires WooCommerce to be installed and active.', 'invoice-for-woocommerce' ); ?>
				<a target="_blank" rel="noopener noreferrer" href="https://wordpress.org/plugins/woocommerce/"><?php esc_html_e( 'Download WooCommerce', 'invoice-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}
}
