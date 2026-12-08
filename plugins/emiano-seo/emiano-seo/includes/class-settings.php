<?php
/**
 * Shared settings and page types.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shared settings. */
class EMIANO_SEO_Settings {
	/**
	 * Sanitize template text while preserving percent signs.
	 *
	 * @param string $value     Unslashed template text.
	 * @param bool   $multiline Whether to preserve line breaks.
	 * @return string Sanitized template text.
	 */
	public static function sanitize_template( $value, $multiline = false ) {
		$placeholder = 'EMIANOSEOPERCENTPLACEHOLDER';
		while ( false !== strpos( $value, $placeholder ) ) {
			$placeholder .= 'X';
		}
		$value = str_replace( '%', $placeholder, $value );
		$value = $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		return str_replace( $placeholder, '%', $value );
	}

	/** Return template variables and their translated descriptions.
	 *
	 * @return array Descriptions keyed by variable.
	 */
	public static function variables() {
		return array(
			'%title%'            => __( 'Page title', 'emiano-seo' ),
			'%sitename%'         => __( 'Site name', 'emiano-seo' ),
			'%catchphrase%'      => __( 'Site tagline', 'emiano-seo' ),
			'%sep%'              => __( 'Separator', 'emiano-seo' ),
			'%excerpt%'          => __( 'Post excerpt', 'emiano-seo' ),
			'%category%'         => __( 'Category name', 'emiano-seo' ),
			'%term_description%' => __( 'Term description', 'emiano-seo' ),
			'%author%'           => __( 'Author display name', 'emiano-seo' ),
			'%date%'             => __( 'Publication date', 'emiano-seo' ),
			'%page%'             => __( 'Page number after the first page', 'emiano-seo' ),
			'%search%'           => __( 'Search query', 'emiano-seo' ),
		);
	}

	/** Return saved settings with general defaults. */
	public static function get() {
		$saved = get_option( 'emiano_seo_settings', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$lengths = self::length_defaults();
		foreach ( array( 'title_length', 'description_length' ) as $field ) {
			if ( ! array_key_exists( $field . '_min', $saved ) && array_key_exists( $field, $saved ) && '' !== $saved[ $field ] && $lengths[ $field . '_min' ] > $saved[ $field ] ) {
				$lengths[ $field . '_min' ] = '';
			}
		}
		return wp_parse_args( is_array( $saved ) ? $saved : array(), array( 'output_description' => true, 'output_social' => true, 'output_canonical' => true, 'output_schema' => true, 'separator' => str_starts_with( get_locale(), 'ja' ) ? '｜' : '|', 'templates' => array(), 'x_card' => 'summary_large_image', 'x_site' => '', 'default_image' => 0, 'image_fallback' => 'default', 'org_type' => 'Organization', 'org_name' => '', 'org_logo' => 0, 'org_logo_url' => '', 'org_alternate_name' => '', 'org_legal_name' => '', 'org_same_as' => array(), 'org_address' => array(), 'parent_type' => 'Corporation', 'parent_name' => '', 'parent_url' => '', 'parent_alternate_name' => '', 'parent_legal_name' => '', 'parent_same_as' => array(), 'parent_address' => array(), 'parent_logo' => 0, 'parent_logo_url' => '', 'schema_article_types' => array(), 'schema_article_authors' => array(), 'breadcrumb_home' => '', 'breadcrumb_separator' => '›', 'breadcrumb_author_page' => 0, 'schema_breadcrumb' => true, 'robots_noindex' => array( 'author', 'date', 'search', '404' ), 'robots_paged_noindex' => false, 'sitemap_users' => false, 'sitemap_lastmod' => 'modified', 'sitemap_lastmod_field' => '' ) + $lengths );
	}

	/** Return length guideline defaults for the site language. */
	public static function length_defaults() {
		return str_starts_with( get_locale(), 'ja' )
			? array( 'title_length_min' => 25, 'title_length' => 35, 'description_length_min' => 80, 'description_length' => 120 )
			: array( 'title_length_min' => 40, 'title_length' => 60, 'description_length_min' => 120, 'description_length' => 160 );
	}

	/**
	 * Return ISO 3166-1 alpha-2 countries sorted by translated name.
	 *
	 * @return array Country names keyed by two-letter code.
	 */
	public static function countries() {
		$countries = array(
			'AD' => __( 'Andorra', 'emiano-seo' ),
			'AE' => __( 'United Arab Emirates', 'emiano-seo' ),
			'AF' => __( 'Afghanistan', 'emiano-seo' ),
			'AG' => __( 'Antigua and Barbuda', 'emiano-seo' ),
			'AI' => __( 'Anguilla', 'emiano-seo' ),
			'AL' => __( 'Albania', 'emiano-seo' ),
			'AM' => __( 'Armenia', 'emiano-seo' ),
			'AO' => __( 'Angola', 'emiano-seo' ),
			'AQ' => __( 'Antarctica', 'emiano-seo' ),
			'AR' => __( 'Argentina', 'emiano-seo' ),
			'AS' => __( 'American Samoa', 'emiano-seo' ),
			'AT' => __( 'Austria', 'emiano-seo' ),
			'AU' => __( 'Australia', 'emiano-seo' ),
			'AW' => __( 'Aruba', 'emiano-seo' ),
			'AX' => __( 'Åland Islands', 'emiano-seo' ),
			'AZ' => __( 'Azerbaijan', 'emiano-seo' ),
			'BA' => __( 'Bosnia and Herzegovina', 'emiano-seo' ),
			'BB' => __( 'Barbados', 'emiano-seo' ),
			'BD' => __( 'Bangladesh', 'emiano-seo' ),
			'BE' => __( 'Belgium', 'emiano-seo' ),
			'BF' => __( 'Burkina Faso', 'emiano-seo' ),
			'BG' => __( 'Bulgaria', 'emiano-seo' ),
			'BH' => __( 'Bahrain', 'emiano-seo' ),
			'BI' => __( 'Burundi', 'emiano-seo' ),
			'BJ' => __( 'Benin', 'emiano-seo' ),
			'BL' => __( 'Saint Barthélemy', 'emiano-seo' ),
			'BM' => __( 'Bermuda', 'emiano-seo' ),
			'BN' => __( 'Brunei', 'emiano-seo' ),
			'BO' => __( 'Bolivia', 'emiano-seo' ),
			'BQ' => __( 'Caribbean Netherlands', 'emiano-seo' ),
			'BR' => __( 'Brazil', 'emiano-seo' ),
			'BS' => __( 'Bahamas', 'emiano-seo' ),
			'BT' => __( 'Bhutan', 'emiano-seo' ),
			'BV' => __( 'Bouvet Island', 'emiano-seo' ),
			'BW' => __( 'Botswana', 'emiano-seo' ),
			'BY' => __( 'Belarus', 'emiano-seo' ),
			'BZ' => __( 'Belize', 'emiano-seo' ),
			'CA' => __( 'Canada', 'emiano-seo' ),
			'CC' => __( 'Cocos (Keeling) Islands', 'emiano-seo' ),
			'CD' => __( 'Democratic Republic of the Congo', 'emiano-seo' ),
			'CF' => __( 'Central African Republic', 'emiano-seo' ),
			'CG' => __( 'Republic of the Congo', 'emiano-seo' ),
			'CH' => __( 'Switzerland', 'emiano-seo' ),
			'CI' => __( 'Côte d\'Ivoire', 'emiano-seo' ),
			'CK' => __( 'Cook Islands', 'emiano-seo' ),
			'CL' => __( 'Chile', 'emiano-seo' ),
			'CM' => __( 'Cameroon', 'emiano-seo' ),
			'CN' => __( 'China', 'emiano-seo' ),
			'CO' => __( 'Colombia', 'emiano-seo' ),
			'CR' => __( 'Costa Rica', 'emiano-seo' ),
			'CU' => __( 'Cuba', 'emiano-seo' ),
			'CV' => __( 'Cape Verde', 'emiano-seo' ),
			'CW' => __( 'Curaçao', 'emiano-seo' ),
			'CX' => __( 'Christmas Island', 'emiano-seo' ),
			'CY' => __( 'Cyprus', 'emiano-seo' ),
			'CZ' => __( 'Czechia', 'emiano-seo' ),
			'DE' => __( 'Germany', 'emiano-seo' ),
			'DJ' => __( 'Djibouti', 'emiano-seo' ),
			'DK' => __( 'Denmark', 'emiano-seo' ),
			'DM' => __( 'Dominica', 'emiano-seo' ),
			'DO' => __( 'Dominican Republic', 'emiano-seo' ),
			'DZ' => __( 'Algeria', 'emiano-seo' ),
			'EC' => __( 'Ecuador', 'emiano-seo' ),
			'EE' => __( 'Estonia', 'emiano-seo' ),
			'EG' => __( 'Egypt', 'emiano-seo' ),
			'EH' => __( 'Western Sahara', 'emiano-seo' ),
			'ER' => __( 'Eritrea', 'emiano-seo' ),
			'ES' => __( 'Spain', 'emiano-seo' ),
			'ET' => __( 'Ethiopia', 'emiano-seo' ),
			'FI' => __( 'Finland', 'emiano-seo' ),
			'FJ' => __( 'Fiji', 'emiano-seo' ),
			'FK' => __( 'Falkland Islands', 'emiano-seo' ),
			'FM' => __( 'Micronesia', 'emiano-seo' ),
			'FO' => __( 'Faroe Islands', 'emiano-seo' ),
			'FR' => __( 'France', 'emiano-seo' ),
			'GA' => __( 'Gabon', 'emiano-seo' ),
			'GB' => __( 'United Kingdom', 'emiano-seo' ),
			'GD' => __( 'Grenada', 'emiano-seo' ),
			'GE' => __( 'Georgia', 'emiano-seo' ),
			'GF' => __( 'French Guiana', 'emiano-seo' ),
			'GG' => __( 'Guernsey', 'emiano-seo' ),
			'GH' => __( 'Ghana', 'emiano-seo' ),
			'GI' => __( 'Gibraltar', 'emiano-seo' ),
			'GL' => __( 'Greenland', 'emiano-seo' ),
			'GM' => __( 'Gambia', 'emiano-seo' ),
			'GN' => __( 'Guinea', 'emiano-seo' ),
			'GP' => __( 'Guadeloupe', 'emiano-seo' ),
			'GQ' => __( 'Equatorial Guinea', 'emiano-seo' ),
			'GR' => __( 'Greece', 'emiano-seo' ),
			'GS' => __( 'South Georgia and the South Sandwich Islands', 'emiano-seo' ),
			'GT' => __( 'Guatemala', 'emiano-seo' ),
			'GU' => __( 'Guam', 'emiano-seo' ),
			'GW' => __( 'Guinea-Bissau', 'emiano-seo' ),
			'GY' => __( 'Guyana', 'emiano-seo' ),
			'HK' => __( 'Hong Kong', 'emiano-seo' ),
			'HM' => __( 'Heard Island and McDonald Islands', 'emiano-seo' ),
			'HN' => __( 'Honduras', 'emiano-seo' ),
			'HR' => __( 'Croatia', 'emiano-seo' ),
			'HT' => __( 'Haiti', 'emiano-seo' ),
			'HU' => __( 'Hungary', 'emiano-seo' ),
			'ID' => __( 'Indonesia', 'emiano-seo' ),
			'IE' => __( 'Ireland', 'emiano-seo' ),
			'IL' => __( 'Israel', 'emiano-seo' ),
			'IM' => __( 'Isle of Man', 'emiano-seo' ),
			'IN' => __( 'India', 'emiano-seo' ),
			'IO' => __( 'British Indian Ocean Territory', 'emiano-seo' ),
			'IQ' => __( 'Iraq', 'emiano-seo' ),
			'IR' => __( 'Iran', 'emiano-seo' ),
			'IS' => __( 'Iceland', 'emiano-seo' ),
			'IT' => __( 'Italy', 'emiano-seo' ),
			'JE' => __( 'Jersey', 'emiano-seo' ),
			'JM' => __( 'Jamaica', 'emiano-seo' ),
			'JO' => __( 'Jordan', 'emiano-seo' ),
			'JP' => __( 'Japan', 'emiano-seo' ),
			'KE' => __( 'Kenya', 'emiano-seo' ),
			'KG' => __( 'Kyrgyzstan', 'emiano-seo' ),
			'KH' => __( 'Cambodia', 'emiano-seo' ),
			'KI' => __( 'Kiribati', 'emiano-seo' ),
			'KM' => __( 'Comoros', 'emiano-seo' ),
			'KN' => __( 'Saint Kitts and Nevis', 'emiano-seo' ),
			'KP' => __( 'North Korea', 'emiano-seo' ),
			'KR' => __( 'South Korea', 'emiano-seo' ),
			'KW' => __( 'Kuwait', 'emiano-seo' ),
			'KY' => __( 'Cayman Islands', 'emiano-seo' ),
			'KZ' => __( 'Kazakhstan', 'emiano-seo' ),
			'LA' => __( 'Laos', 'emiano-seo' ),
			'LB' => __( 'Lebanon', 'emiano-seo' ),
			'LC' => __( 'Saint Lucia', 'emiano-seo' ),
			'LI' => __( 'Liechtenstein', 'emiano-seo' ),
			'LK' => __( 'Sri Lanka', 'emiano-seo' ),
			'LR' => __( 'Liberia', 'emiano-seo' ),
			'LS' => __( 'Lesotho', 'emiano-seo' ),
			'LT' => __( 'Lithuania', 'emiano-seo' ),
			'LU' => __( 'Luxembourg', 'emiano-seo' ),
			'LV' => __( 'Latvia', 'emiano-seo' ),
			'LY' => __( 'Libya', 'emiano-seo' ),
			'MA' => __( 'Morocco', 'emiano-seo' ),
			'MC' => __( 'Monaco', 'emiano-seo' ),
			'MD' => __( 'Moldova', 'emiano-seo' ),
			'ME' => __( 'Montenegro', 'emiano-seo' ),
			'MF' => __( 'Saint Martin', 'emiano-seo' ),
			'MG' => __( 'Madagascar', 'emiano-seo' ),
			'MH' => __( 'Marshall Islands', 'emiano-seo' ),
			'MK' => __( 'North Macedonia', 'emiano-seo' ),
			'ML' => __( 'Mali', 'emiano-seo' ),
			'MM' => __( 'Myanmar', 'emiano-seo' ),
			'MN' => __( 'Mongolia', 'emiano-seo' ),
			'MO' => __( 'Macau', 'emiano-seo' ),
			'MP' => __( 'Northern Mariana Islands', 'emiano-seo' ),
			'MQ' => __( 'Martinique', 'emiano-seo' ),
			'MR' => __( 'Mauritania', 'emiano-seo' ),
			'MS' => __( 'Montserrat', 'emiano-seo' ),
			'MT' => __( 'Malta', 'emiano-seo' ),
			'MU' => __( 'Mauritius', 'emiano-seo' ),
			'MV' => __( 'Maldives', 'emiano-seo' ),
			'MW' => __( 'Malawi', 'emiano-seo' ),
			'MX' => __( 'Mexico', 'emiano-seo' ),
			'MY' => __( 'Malaysia', 'emiano-seo' ),
			'MZ' => __( 'Mozambique', 'emiano-seo' ),
			'NA' => __( 'Namibia', 'emiano-seo' ),
			'NC' => __( 'New Caledonia', 'emiano-seo' ),
			'NE' => __( 'Niger', 'emiano-seo' ),
			'NF' => __( 'Norfolk Island', 'emiano-seo' ),
			'NG' => __( 'Nigeria', 'emiano-seo' ),
			'NI' => __( 'Nicaragua', 'emiano-seo' ),
			'NL' => __( 'Netherlands', 'emiano-seo' ),
			'NO' => __( 'Norway', 'emiano-seo' ),
			'NP' => __( 'Nepal', 'emiano-seo' ),
			'NR' => __( 'Nauru', 'emiano-seo' ),
			'NU' => __( 'Niue', 'emiano-seo' ),
			'NZ' => __( 'New Zealand', 'emiano-seo' ),
			'OM' => __( 'Oman', 'emiano-seo' ),
			'PA' => __( 'Panama', 'emiano-seo' ),
			'PE' => __( 'Peru', 'emiano-seo' ),
			'PF' => __( 'French Polynesia', 'emiano-seo' ),
			'PG' => __( 'Papua New Guinea', 'emiano-seo' ),
			'PH' => __( 'Philippines', 'emiano-seo' ),
			'PK' => __( 'Pakistan', 'emiano-seo' ),
			'PL' => __( 'Poland', 'emiano-seo' ),
			'PM' => __( 'Saint Pierre and Miquelon', 'emiano-seo' ),
			'PN' => __( 'Pitcairn Islands', 'emiano-seo' ),
			'PR' => __( 'Puerto Rico', 'emiano-seo' ),
			'PS' => __( 'Palestine', 'emiano-seo' ),
			'PT' => __( 'Portugal', 'emiano-seo' ),
			'PW' => __( 'Palau', 'emiano-seo' ),
			'PY' => __( 'Paraguay', 'emiano-seo' ),
			'QA' => __( 'Qatar', 'emiano-seo' ),
			'RE' => __( 'Réunion', 'emiano-seo' ),
			'RO' => __( 'Romania', 'emiano-seo' ),
			'RS' => __( 'Serbia', 'emiano-seo' ),
			'RU' => __( 'Russia', 'emiano-seo' ),
			'RW' => __( 'Rwanda', 'emiano-seo' ),
			'SA' => __( 'Saudi Arabia', 'emiano-seo' ),
			'SB' => __( 'Solomon Islands', 'emiano-seo' ),
			'SC' => __( 'Seychelles', 'emiano-seo' ),
			'SD' => __( 'Sudan', 'emiano-seo' ),
			'SE' => __( 'Sweden', 'emiano-seo' ),
			'SG' => __( 'Singapore', 'emiano-seo' ),
			'SH' => __( 'Saint Helena', 'emiano-seo' ),
			'SI' => __( 'Slovenia', 'emiano-seo' ),
			'SJ' => __( 'Svalbard and Jan Mayen', 'emiano-seo' ),
			'SK' => __( 'Slovakia', 'emiano-seo' ),
			'SL' => __( 'Sierra Leone', 'emiano-seo' ),
			'SM' => __( 'San Marino', 'emiano-seo' ),
			'SN' => __( 'Senegal', 'emiano-seo' ),
			'SO' => __( 'Somalia', 'emiano-seo' ),
			'SR' => __( 'Suriname', 'emiano-seo' ),
			'SS' => __( 'South Sudan', 'emiano-seo' ),
			'ST' => __( 'Sao Tome and Principe', 'emiano-seo' ),
			'SV' => __( 'El Salvador', 'emiano-seo' ),
			'SX' => __( 'Sint Maarten', 'emiano-seo' ),
			'SY' => __( 'Syria', 'emiano-seo' ),
			'SZ' => __( 'Eswatini', 'emiano-seo' ),
			'TC' => __( 'Turks and Caicos Islands', 'emiano-seo' ),
			'TD' => __( 'Chad', 'emiano-seo' ),
			'TF' => __( 'French Southern Territories', 'emiano-seo' ),
			'TG' => __( 'Togo', 'emiano-seo' ),
			'TH' => __( 'Thailand', 'emiano-seo' ),
			'TJ' => __( 'Tajikistan', 'emiano-seo' ),
			'TK' => __( 'Tokelau', 'emiano-seo' ),
			'TL' => __( 'Timor-Leste', 'emiano-seo' ),
			'TM' => __( 'Turkmenistan', 'emiano-seo' ),
			'TN' => __( 'Tunisia', 'emiano-seo' ),
			'TO' => __( 'Tonga', 'emiano-seo' ),
			'TR' => __( 'Türkiye', 'emiano-seo' ),
			'TT' => __( 'Trinidad and Tobago', 'emiano-seo' ),
			'TV' => __( 'Tuvalu', 'emiano-seo' ),
			'TW' => __( 'Taiwan', 'emiano-seo' ),
			'TZ' => __( 'Tanzania', 'emiano-seo' ),
			'UA' => __( 'Ukraine', 'emiano-seo' ),
			'UG' => __( 'Uganda', 'emiano-seo' ),
			'UM' => __( 'United States Minor Outlying Islands', 'emiano-seo' ),
			'US' => __( 'United States', 'emiano-seo' ),
			'UY' => __( 'Uruguay', 'emiano-seo' ),
			'UZ' => __( 'Uzbekistan', 'emiano-seo' ),
			'VA' => __( 'Vatican City', 'emiano-seo' ),
			'VC' => __( 'Saint Vincent and the Grenadines', 'emiano-seo' ),
			'VE' => __( 'Venezuela', 'emiano-seo' ),
			'VG' => __( 'British Virgin Islands', 'emiano-seo' ),
			'VI' => __( 'U.S. Virgin Islands', 'emiano-seo' ),
			'VN' => __( 'Vietnam', 'emiano-seo' ),
			'VU' => __( 'Vanuatu', 'emiano-seo' ),
			'WF' => __( 'Wallis and Futuna', 'emiano-seo' ),
			'WS' => __( 'Samoa', 'emiano-seo' ),
			'YE' => __( 'Yemen', 'emiano-seo' ),
			'YT' => __( 'Mayotte', 'emiano-seo' ),
			'ZA' => __( 'South Africa', 'emiano-seo' ),
			'ZM' => __( 'Zambia', 'emiano-seo' ),
			'ZW' => __( 'Zimbabwe', 'emiano-seo' ),
		);
		asort( $countries );
		$locale_parts       = explode( '_', get_locale() );
		$language_countries = array( 'ja' => 'JP' );
		$country            = isset( $locale_parts[1] ) ? substr( $locale_parts[1], 0, 2 ) : ( $language_countries[ $locale_parts[0] ] ?? '' );
		if ( isset( $countries[ $country ] ) ) {
			$countries = array( $country => $countries[ $country ] ) + $countries;
		}
		return $countries;
	}

	/** Return structured data article choices. */
	public static function article_types() {
		return array( 'Article' => __( 'Article', 'emiano-seo' ), 'NewsArticle' => __( 'NewsArticle', 'emiano-seo' ), 'BlogPosting' => __( 'BlogPosting', 'emiano-seo' ), 'none' => __( 'None', 'emiano-seo' ) );
	}

	/** Return public post types for article settings. */
	public static function article_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/** Resolve the configured article type.
	 * @param string $type Post type name.
	 */
	public static function article_type( $type ) {
		$settings = self::get();
		$value = isset( $settings['schema_article_types'][ $type ] ) ? $settings['schema_article_types'][ $type ] : '';
		return isset( self::article_types()[ $value ] ) ? $value : ( 'post' === $type ? 'Article' : 'none' );
	}

	/** Resolve the configured article author.
	 * @param string $type Post type name.
	 */
	public static function article_author( $type ) {
		$settings = self::get();
		$value = isset( $settings['schema_article_authors'][ $type ] ) ? $settings['schema_article_authors'][ $type ] : '';
		if ( 'select' === $value && ! class_exists( 'EMIANO_SEO_Authors' ) ) {
			return 'author';
		}
		return in_array( $value, array( 'author', 'publisher', 'select' ), true ) ? $value : 'author';
	}

	/** Resolve the effective article author without changing the stored post.
	 * @param WP_Post|int $post Post object or ID.
	 * @return int Author ID.
	 */
	public static function effective_author_id( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return 0;
		}
		if ( class_exists( 'EMIANO_SEO_Authors' ) ) {
			return EMIANO_SEO_Authors::effective_author_id( $post );
		}
		return (int) $post->post_author;
	}

	/** Validate an X account, returning null for invalid input.
	 * @param mixed $value Submitted account.
	 */
	public static function x_account( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = preg_replace( '/^@/', '', trim( $value ) );
		return preg_match( '/^[A-Za-z0-9_]{0,15}$/D', $value ) ? $value : null;
	}

	/** Validate an image attachment ID.
	 * @param mixed $value Submitted ID.
	 */
	public static function image_id( $value ) {
		$id = is_scalar( $value ) ? filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) : false;
		return $id && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) ? (int) $id : 0;
	}

	/** Render a media selector.
	 * @param string $name        Input name.
	 * @param int    $id          Image attachment ID.
	 * @param string $description Optional field description.
	 * @param array  $logo_url    Optional logo URL input name, ID and value.
	 */
	public static function image_field( $name, $id, $description = '', $logo_url = array() ) {
		$image = wp_get_attachment_image_url( $id, 'medium' );
		if ( ! $id && ! empty( $logo_url['value'] ) ) {
			$image = $logo_url['value'];
		}
		?>
		<div class="emiano-seo-image-field">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $id ); ?>">
			<div class="emiano-seo-image-controls">
				<button type="button" class="button emiano-seo-image-select"><?php esc_html_e( 'Select image', 'emiano-seo' ); ?></button>
				<button type="button" class="button emiano-seo-image-remove" <?php if ( ! $id ) : ?>hidden<?php endif; ?>><?php esc_html_e( 'Remove image', 'emiano-seo' ); ?></button>
				<?php if ( $logo_url ) : ?>
					<p><label for="<?php echo esc_attr( $logo_url['id'] ); ?>"><?php esc_html_e( 'Logo URL', 'emiano-seo' ); ?></label><br><input type="text" inputmode="url" class="regular-text emiano-seo-logo-url" id="<?php echo esc_attr( $logo_url['id'] ); ?>" name="<?php echo esc_attr( $logo_url['name'] ); ?>" value="<?php echo esc_attr( $logo_url['value'] ); ?>" aria-describedby="<?php echo esc_attr( $logo_url['id'] . '-warning' ); ?>"></p>
					<p class="description emiano-seo-profile-urls-warning" id="<?php echo esc_attr( $logo_url['id'] . '-warning' ); ?>" aria-live="polite" hidden><?php esc_html_e( 'This is not a valid URL. It will be removed when you save.', 'emiano-seo' ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</div>
			<div class="emiano-seo-image-preview<?php echo $image ? ' has-image' : ''; ?>">
				<img src="<?php echo esc_url( $image ? $image : '' ); ?>" alt="" width="150" height="150" <?php if ( ! $image ) : ?>hidden<?php endif; ?>>
				<span class="dashicons dashicons-format-image" aria-hidden="true" <?php if ( $image ) : ?>hidden<?php endif; ?>></span>
			</div>
		</div>
		<?php
	}

	/** Return editable public taxonomies. */
	public static function taxonomies() {
		$types = get_taxonomies( array( 'public' => true, 'show_ui' => true ), 'objects' );
		unset( $types['post_format'] );
		return $types;
	}

	/** Return supported page labels. */
	public static function types() {
		$types = array( 'home' => __( 'Homepage', 'emiano-seo' ), 'post' => __( 'Posts', 'emiano-seo' ), 'page' => __( 'Pages', 'emiano-seo' ) );
		foreach ( get_post_types( array( 'public' => true, 'show_ui' => true ), 'objects' ) as $name => $type ) {
			if ( in_array( $name, array( 'post', 'page', 'attachment' ), true ) ) {
				continue;
			}
			$types[ 'pt_' . $name ] = $type->labels->name;
			if ( $type->has_archive ) {
				/* translators: %s: Post type name. */
				$types[ 'pta_' . $name ] = sprintf( __( '%s archive', 'emiano-seo' ), $type->labels->name );
			}
		}
		foreach ( self::taxonomies() as $name => $type ) {
			$types[ in_array( $name, array( 'category', 'post_tag' ), true ) ? $name : 'tax_' . $name ] = $type->labels->name;
		}
		return $types + array( 'author' => __( 'Author archives', 'emiano-seo' ), 'date' => __( 'Date archives', 'emiano-seo' ), 'search' => __( 'Search results', 'emiano-seo' ), '404' => __( 'Page not found', 'emiano-seo' ) );
	}

	/** Return a template, constructing translated defaults at runtime.
	 * @param string $type Page type.
	 * @param string $field Template field.
	 */
	public static function template( $type, $field ) {
		$type = (string) $type;
		$settings = self::get();
		if ( isset( $settings['templates'][ $type ][ $field ] ) && is_string( $settings['templates'][ $type ][ $field ] ) ) {
			return $settings['templates'][ $type ][ $field ];
		}
		if ( 'title' === $field ) {
			if ( 'home' === $type ) {
				return '%sitename% %sep% %catchphrase%';
			}
			if ( 'search' === $type ) {
				/* translators: %s: Search query placeholder. */
				return sprintf( __( 'Search results for %s', 'emiano-seo' ), '%search%' ) . ' %sep% %sitename%';
			}
			if ( '404' === $type ) {
				return __( 'Page not found', 'emiano-seo' ) . ' %sep% %sitename%';
			}
			return '%title% %page% %sep% %sitename%';
		}
		if ( 'home' === $type ) {
			return '%catchphrase%';
		}
		if ( in_array( $type, array( 'post', 'page' ), true ) || str_starts_with( $type, 'pt_' ) ) {
			return '%excerpt%';
		}
		if ( in_array( $type, array( 'category', 'post_tag' ), true ) || str_starts_with( $type, 'tax_' ) ) {
			return '%term_description%';
		}
		return '';
	}

	/** Determine the supported current page type. */
	public static function current_type() {
		$type = '';
		if ( is_front_page() ) {
			$type = 'home';
		} elseif ( is_home() ) {
			$type = 'page';
		} elseif ( is_singular() ) {
			$name = get_post_type();
			$type = in_array( $name, array( 'post', 'page' ), true ) ? $name : 'pt_' . $name;
		} elseif ( is_category() ) {
			$type = 'category';
		} elseif ( is_tag() ) {
			$type = 'post_tag';
		} elseif ( is_tax() ) {
			$type = 'tax_' . get_queried_object()->taxonomy;
		} elseif ( is_post_type_archive() ) {
			$type = 'pta_' . get_queried_object()->name;
		} elseif ( is_author() ) {
			$type = 'author';
		} elseif ( is_date() ) {
			$type = 'date';
		} elseif ( is_search() ) {
			$type = 'search';
		} elseif ( is_404() ) {
			$type = '404';
		}
		return isset( self::types()[ $type ] ) ? $type : '';
	}
}
