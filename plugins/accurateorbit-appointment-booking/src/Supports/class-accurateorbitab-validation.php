<?php
/**
 * Shared domain validation; never silently accepts invalid settings.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Validation {
	/**
	 * Sanitize the terms & conditions label, which may contain links and nothing else.
	 *
	 * Only <a> survives, with an http, https, mailto, site-relative or #anchor href. A link that
	 * opens a new tab always gets rel="noopener noreferrer"; every other attribute is dropped.
	 *
	 * @param string $accurateorbitab_html Submitted label.
	 * @return string|WP_Error Safe label HTML.
	 */
	public static function accurateorbitab_terms_label( string $accurateorbitab_html ) {
		if ( strlen( $accurateorbitab_html ) > 1000 ) {
			return self::accurateorbitab_error( __( 'Keep the terms label under 1,000 characters.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_protocols = array( 'http', 'https', 'mailto' );
		$accurateorbitab_clean     = wp_kses(
			$accurateorbitab_html,
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			),
			$accurateorbitab_protocols
		);
		$accurateorbitab_clean     = preg_replace_callback(
			'/<a\b([^>]*)>/i',
			static function ( array $accurateorbitab_match ) use ( $accurateorbitab_protocols ): string {
				$accurateorbitab_attributes = wp_kses_hair( $accurateorbitab_match[1], $accurateorbitab_protocols );
				$accurateorbitab_raw        = isset( $accurateorbitab_attributes['href'] ) ? trim( (string) $accurateorbitab_attributes['href']['value'] ) : '';
				// Keep only absolute web, mailto, site-relative or #anchor links; anything else loses its href.
				$accurateorbitab_href    = preg_match( '#^(https?://|mailto:|/|\#)#i', $accurateorbitab_raw ) ? esc_url( $accurateorbitab_raw, $accurateorbitab_protocols ) : '';
				$accurateorbitab_new_tab = isset( $accurateorbitab_attributes['target'] ) && '_blank' === strtolower( (string) $accurateorbitab_attributes['target']['value'] );
				if ( '' === $accurateorbitab_href ) {
					return '<a>';
				}
				return '<a href="' . $accurateorbitab_href . '"' . ( $accurateorbitab_new_tab ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>';
			},
			$accurateorbitab_clean
		);
		$accurateorbitab_clean     = trim( (string) $accurateorbitab_clean );
		$accurateorbitab_text      = trim( html_entity_decode( wp_strip_all_tags( $accurateorbitab_clean ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $accurateorbitab_text ) {
			return self::accurateorbitab_error( __( 'Enter the terms label.', 'accurateorbit-appointment-booking' ) );
		}
		if ( strlen( $accurateorbitab_text ) > 160 ) {
			return self::accurateorbitab_error( __( 'Keep the terms label text under 160 characters.', 'accurateorbit-appointment-booking' ) );
		}
		return $accurateorbitab_clean;
	}

	/**
	 * Build a safe validation error for API clients.
	 *
	 * @param string $accurateorbitab_message  message value.
	 * @return WP_Error Operation result.
	 */
	public static function accurateorbitab_error( string $accurateorbitab_message ): WP_Error {
		return new WP_Error( 'accurateorbitab_invalid', $accurateorbitab_message, array( 'status' => 400 ) );
	}

	/** Slot intervals through 24 hours, retaining existing shorter intervals. */
	public static function accurateorbitab_slot_steps(): array {
		return array_merge( array( 0, 5, 10, 15, 20, 30, 45 ), range( 60, 1440, 30 ) );
	}

	/**
	 * Shared booking windows; service modes explicitly inherit, override, or disable each limit.
	 *
	 * @param bool $accurateorbitab_service True for a service's fields, false for the general settings.
	 * @return array REST schema.
	 */
	public static function accurateorbitab_restriction_schema( bool $accurateorbitab_service = false ): array {
		$accurateorbitab_schema = array();
		foreach ( array( 'min', 'max' ) as $accurateorbitab_limit ) {
			$accurateorbitab_prefix = 'accurateorbitab_' . $accurateorbitab_limit . '_booking_';
			$accurateorbitab_schema[ $accurateorbitab_prefix . ( $accurateorbitab_service ? 'mode' : 'enabled' ) ] = $accurateorbitab_service ? array(
				'type' => 'string',
				'enum' => array( 'inherit', 'enabled', 'disabled' ),
			) : array( 'type' => 'boolean' );
			foreach ( array(
				'days'    => 365,
				'hours'   => 23,
				'minutes' => 59,
			) as $accurateorbitab_unit => $accurateorbitab_max ) {
				$accurateorbitab_schema[ $accurateorbitab_prefix . $accurateorbitab_unit ] = array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => $accurateorbitab_max,
				);
			}
		}
		if ( ! $accurateorbitab_service ) {
			$accurateorbitab_schema['accurateorbitab_cancel_cutoff'] = array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 8760,
			);
			$accurateorbitab_schema['accurateorbitab_cancel_unit']   = array(
				'type' => 'string',
				'enum' => array( 'hours', 'days' ),
			);
		}
		return $accurateorbitab_schema;
	}

	/**
	 * Default booking window values.
	 *
	 * @param bool $accurateorbitab_service True for a service's fields, false for the general settings.
	 * @return array Defaults.
	 */
	public static function accurateorbitab_restriction_defaults( bool $accurateorbitab_service = false ): array {
		$accurateorbitab_defaults = array();
		foreach ( array( 'min', 'max' ) as $accurateorbitab_limit ) {
			$accurateorbitab_prefix = 'accurateorbitab_' . $accurateorbitab_limit . '_booking_';
			$accurateorbitab_defaults[ $accurateorbitab_prefix . ( $accurateorbitab_service ? 'mode' : 'enabled' ) ] = $accurateorbitab_service ? 'inherit' : false;
			foreach ( array( 'days', 'hours', 'minutes' ) as $accurateorbitab_unit ) {
				$accurateorbitab_defaults[ $accurateorbitab_prefix . $accurateorbitab_unit ] = 0; }
		}
		if ( ! $accurateorbitab_service ) {
			$accurateorbitab_defaults['accurateorbitab_cancel_cutoff'] = 0;
			$accurateorbitab_defaults['accurateorbitab_cancel_unit']   = 'hours'; }
		return $accurateorbitab_defaults;
	}

	/**
	 * List ISO 4217 currencies that Stripe and/or PayPal can charge.
	 *
	 * Stripe's presentment list covers every PayPal currency. Amounts are stored with two decimals;
	 * a future gateway must convert them to its minor unit (zero-decimal JPY, three-decimal KWD, etc.).
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_currencies(): array {
		$accurateorbitab_codes = 'USD AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BGN BHD BIF BMD BND BOB '
			. 'BRL BSD BWP BYN BZD CAD CDF CHF CLP CNY COP CRC CVE CZK DJF DKK DOP DZD EGP ETB '
			. 'EUR FJD FKP GBP GEL GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR ISK JMD JOD '
			. 'JPY KES KGS KHR KMF KRW KWD KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK MNT '
			. 'MOP MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN '
			. 'PYG QAR RON RSD RUB RWF SAR SBD SCR SEK SGD SHP SLE SOS SRD SZL THB TJS TND TOP '
			. 'TRY TTD TWD TZS UAH UGX UYU UZS VND VUV WST XAF XCD XOF XPF YER ZAR ZMW';
		return explode( ' ', $accurateorbitab_codes );
	}

	/**
	 * Short symbol of a currency, such as "$" for USD. A currency without one keeps its code.
	 *
	 * The symbols are the short ("narrow") symbols browsers use, so the booking form, the admin
	 * screens and the emails show the same thing.
	 *
	 * @param string $accurateorbitab_currency Currency code; the site currency when empty.
	 * @return string Symbol.
	 */
	public static function accurateorbitab_currency_symbol( string $accurateorbitab_currency = '' ): string {
		if ( '' === $accurateorbitab_currency ) {
			$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
			$accurateorbitab_currency = is_array( $accurateorbitab_settings ) ? (string) ( $accurateorbitab_settings['accurateorbitab_currency'] ?? 'USD' ) : 'USD';
		}
		$accurateorbitab_currency = strtoupper( sanitize_text_field( $accurateorbitab_currency ) );
		$accurateorbitab_symbols  = array(
			'USD' => '$',
			'AFN' => '؋',
			'AMD' => '֏',
			'AOA' => 'Kz',
			'ARS' => '$',
			'AUD' => '$',
			'AZN' => '₼',
			'BAM' => 'KM',
			'BBD' => '$',
			'BDT' => '৳',
			'BMD' => '$',
			'BND' => '$',
			'BOB' => 'Bs',
			'BRL' => 'R$',
			'BSD' => '$',
			'BWP' => 'P',
			'BZD' => '$',
			'CAD' => '$',
			'CLP' => '$',
			'CNY' => '¥',
			'COP' => '$',
			'CRC' => '₡',
			'CZK' => 'Kč',
			'DKK' => 'kr',
			'DOP' => '$',
			'EGP' => 'E£',
			'EUR' => '€',
			'FJD' => '$',
			'FKP' => '£',
			'GBP' => '£',
			'GEL' => '₾',
			'GIP' => '£',
			'GNF' => 'FG',
			'GTQ' => 'Q',
			'GYD' => '$',
			'HKD' => '$',
			'HNL' => 'L',
			'HUF' => 'Ft',
			'IDR' => 'Rp',
			'ILS' => '₪',
			'INR' => '₹',
			'ISK' => 'kr',
			'JMD' => '$',
			'JPY' => '¥',
			'KGS' => '⃀',
			'KHR' => '៛',
			'KMF' => 'CF',
			'KRW' => '₩',
			'KYD' => '$',
			'KZT' => '₸',
			'LAK' => '₭',
			'LBP' => 'L£',
			'LKR' => 'Rs',
			'LRD' => '$',
			'MGA' => 'Ar',
			'MMK' => 'K',
			'MNT' => '₮',
			'MUR' => 'Rs',
			'MXN' => '$',
			'MYR' => 'RM',
			'NAD' => '$',
			'NGN' => '₦',
			'NIO' => 'C$',
			'NOK' => 'kr',
			'NPR' => 'Rs',
			'NZD' => '$',
			'PHP' => '₱',
			'PKR' => 'Rs',
			'PLN' => 'zł',
			'PYG' => '₲',
			'RON' => 'lei',
			'RUB' => '₽',
			'RWF' => 'RF',
			'SBD' => '$',
			'SEK' => 'kr',
			'SGD' => '$',
			'SHP' => '£',
			'SRD' => '$',
			'THB' => '฿',
			'TOP' => 'T$',
			'TRY' => '₺',
			'TTD' => '$',
			'TWD' => '$',
			'UAH' => '₴',
			'UYU' => '$',
			'VND' => '₫',
			'XAF' => 'FCFA',
			'XCD' => '$',
			'XOF' => 'F CFA',
			'XPF' => 'CFPF',
			'ZAR' => 'R',
			'ZMW' => 'ZK',
		);
		return $accurateorbitab_symbols[ $accurateorbitab_currency ] ?? $accurateorbitab_currency;
	}

	/**
	 * Currency formats offered in Settings > General and the setup wizard, keyed by stored value.
	 *
	 * Each example uses 117 US dollars. Only the display changes; prices are stored and
	 * calculated as plain numbers.
	 *
	 * @return array<string,string> Stored value => example.
	 */
	public static function accurateorbitab_currency_formats(): array {
		return array(
			'before_symbol'       => '$117',
			'symbol_code'         => '$117 USD',
			'before_code'         => 'USD 117',
			'after_code'          => '117 USD',
			'after_symbol'        => '117$',
			'before_symbol_space' => '$ 117',
			'after_symbol_space'  => '117 $',
		);
	}

	/**
	 * Thousands and decimal separators offered in Settings > General and the setup wizard.
	 *
	 * @return array<string,array{0:string,1:string}> Stored value => array( thousands, decimal ).
	 */
	public static function accurateorbitab_currency_separators(): array {
		return array(
			'comma_dot'   => array( ',', '.' ),
			'dot_comma'   => array( '.', ',' ),
			'space_dot'   => array( ' ', '.' ),
			'space_comma' => array( ' ', ',' ),
		);
	}

	/**
	 * The saved currency format, or the default.
	 *
	 * Sites saved before 2.0 have only the old "Currency position" setting: "after" showed "117 $",
	 * so it reads as the After Symbol space format until General settings are saved again.
	 *
	 * @param array|null $accurateorbitab_settings Settings; the saved settings when null.
	 * @return string One of the keys of accurateorbitab_currency_formats().
	 */
	public static function accurateorbitab_currency_format( ?array $accurateorbitab_settings = null ): string {
		if ( null === $accurateorbitab_settings ) {
			$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
			$accurateorbitab_settings = is_array( $accurateorbitab_settings ) ? $accurateorbitab_settings : array();
		}
		$accurateorbitab_format = (string) ( $accurateorbitab_settings['accurateorbitab_currency_format'] ?? '' );
		if ( isset( self::accurateorbitab_currency_formats()[ $accurateorbitab_format ] ) ) {
			return $accurateorbitab_format;
		}
		return 'after' === ( $accurateorbitab_settings['accurateorbitab_currency_position'] ?? '' ) ? 'after_symbol_space' : 'before_symbol';
	}

	/**
	 * The saved currency separator, or the default (Comma-Dot, 15,000.00).
	 *
	 * @param array|null $accurateorbitab_settings Settings; the saved settings when null.
	 * @return string One of the keys of accurateorbitab_currency_separators().
	 */
	public static function accurateorbitab_currency_separator( ?array $accurateorbitab_settings = null ): string {
		if ( null === $accurateorbitab_settings ) {
			$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
			$accurateorbitab_settings = is_array( $accurateorbitab_settings ) ? $accurateorbitab_settings : array();
		}
		$accurateorbitab_separator = (string) ( $accurateorbitab_settings['accurateorbitab_currency_separator'] ?? '' );
		return isset( self::accurateorbitab_currency_separators()[ $accurateorbitab_separator ] ) ? $accurateorbitab_separator : 'comma_dot';
	}

	/**
	 * An amount as every plugin screen and email shows it, using the Currency format and
	 * Currency separator from Settings > General, with two decimals.
	 *
	 * For display only: never pass the result back into a calculation, a stored price or a
	 * payment amount. Those always use the plain number.
	 *
	 * @param float|string $accurateorbitab_amount   Amount.
	 * @param string       $accurateorbitab_currency Currency code; the site currency when empty.
	 * @return string Formatted amount, such as "$15,000.00".
	 */
	public static function accurateorbitab_format_money( $accurateorbitab_amount, string $accurateorbitab_currency = '' ): string {
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		$accurateorbitab_settings = is_array( $accurateorbitab_settings ) ? $accurateorbitab_settings : array();
		if ( '' === $accurateorbitab_currency ) {
			$accurateorbitab_currency = (string) ( $accurateorbitab_settings['accurateorbitab_currency'] ?? 'USD' );
		}
		$accurateorbitab_code       = strtoupper( sanitize_text_field( $accurateorbitab_currency ) );
		$accurateorbitab_value      = is_numeric( $accurateorbitab_amount ) ? (float) $accurateorbitab_amount : 0.0;
		$accurateorbitab_marks      = self::accurateorbitab_currency_separators()[ self::accurateorbitab_currency_separator( $accurateorbitab_settings ) ];
		$accurateorbitab_thousands  = ' ' === $accurateorbitab_marks[0] ? "\u{00A0}" : $accurateorbitab_marks[0];
		$accurateorbitab_text       = number_format( abs( $accurateorbitab_value ), 2, $accurateorbitab_marks[1], $accurateorbitab_thousands );
		$accurateorbitab_symbol     = self::accurateorbitab_currency_symbol( $accurateorbitab_code );
		$accurateorbitab_sign       = $accurateorbitab_value < 0 ? '-' : '';
		$accurateorbitab_has_symbol = $accurateorbitab_symbol !== $accurateorbitab_code;
		switch ( self::accurateorbitab_currency_format( $accurateorbitab_settings ) ) {
			case 'symbol_code':
				$accurateorbitab_out = $accurateorbitab_has_symbol ? $accurateorbitab_symbol . $accurateorbitab_text . ' ' . $accurateorbitab_code : $accurateorbitab_code . ' ' . $accurateorbitab_text;
				break;
			case 'before_code':
				$accurateorbitab_out = $accurateorbitab_code . ' ' . $accurateorbitab_text;
				break;
			case 'after_code':
				$accurateorbitab_out = $accurateorbitab_text . ' ' . $accurateorbitab_code;
				break;
			case 'after_symbol':
				// A currency without a symbol (such as CHF) keeps a space before its code.
				$accurateorbitab_out = $accurateorbitab_text . ( $accurateorbitab_has_symbol ? '' : ' ' ) . $accurateorbitab_symbol;
				break;
			case 'before_symbol_space':
				$accurateorbitab_out = $accurateorbitab_symbol . ' ' . $accurateorbitab_text;
				break;
			case 'after_symbol_space':
				$accurateorbitab_out = $accurateorbitab_text . ' ' . $accurateorbitab_symbol;
				break;
			default:
				$accurateorbitab_out = $accurateorbitab_symbol . ( $accurateorbitab_has_symbol ? '' : ' ' ) . $accurateorbitab_text;
		}
		return $accurateorbitab_sign . $accurateorbitab_out;
	}

	/**
	 * Describe editable service fields using WordPress REST schemas.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_service_schema(): array {
		return array_merge(
			self::accurateorbitab_restriction_schema( true ),
			array(
				'accurateorbitab_name'               => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 160,
				),
				'accurateorbitab_description'        => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
				'accurateorbitab_category_id'        => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'accurateorbitab_image_id'           => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'accurateorbitab_price'              => array(
					'type'    => 'string',
					'pattern' => '^\\d{1,10}(\\.\\d{1,2})?$',
				),
				'accurateorbitab_duration_value'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 1440,
				),
				'accurateorbitab_duration_unit'      => array(
					'type' => 'string',
					'enum' => array( 'm', 'h', 'd' ),
				),
				'accurateorbitab_skip_days_off'      => array( 'type' => 'boolean' ),
				'accurateorbitab_buffer_before'      => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 1440,
				),
				'accurateorbitab_buffer_after'       => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 1440,
				),
				'accurateorbitab_buffer_booked_only' => array( 'type' => 'boolean' ),
				'accurateorbitab_slot_step'          => array(
					'type' => 'integer',
					'enum' => self::accurateorbitab_slot_steps(),
				),
				'accurateorbitab_color'              => array(
					'type'    => 'string',
					'pattern' => '^#[0-9a-fA-F]{6}$',
				),
				'accurateorbitab_status'             => array(
					'type' => 'string',
					'enum' => array( 'active', 'inactive', 'archived' ),
				),
				'accurateorbitab_sort_order'         => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 100000,
				),
			)
		);
	}

	/**
	 * Describe editable category fields using WordPress REST schemas.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_category_schema(): array {
		return array(
			'accurateorbitab_name'        => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 120,
			),
			'accurateorbitab_description' => array(
				'type'      => 'string',
				'maxLength' => 2000,
			),
			'accurateorbitab_color'       => array(
				'type'    => 'string',
				'pattern' => '^#[0-9a-fA-F]{6}$',
			),
			'accurateorbitab_sort_order'  => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 100000,
			),
		);
	}

	/**
	 * Describe business and appearance setup fields.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_settings_schema(): array {
		return array_merge(
			self::accurateorbitab_booking_label_schema(),
			self::accurateorbitab_restriction_schema( false ),
			array(
				'accurateorbitab_company_phone'            => array(
					'type'      => 'string',
					'maxLength' => 40,
					'pattern'   => '^[0-9+() .-]*$',
				),
				'accurateorbitab_company_address'          => array(
					'type'      => 'string',
					'maxLength' => 1000,
				),
				'accurateorbitab_week_start'               => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 6,
				),
				'accurateorbitab_date_format'              => array(
					'type' => 'string',
					'enum' => array( 'F j, Y', 'Y-m-d', 'm/d/Y', 'd/m/Y', 'd.m.Y' ),
				),
				'accurateorbitab_time_format'              => array(
					'type' => 'string',
					'enum' => array( 'h:i a', 'h:i A', 'H:i' ),
				),
				'accurateorbitab_default_status'           => array(
					'type' => 'string',
					'enum' => array( 'pending', 'confirmed' ),
				),
				'accurateorbitab_default_payment_status'   => array(
					'type' => 'string',
					'enum' => array( 'pending', 'paid' ),
				),
				'accurateorbitab_currency_format'          => array(
					'type' => 'string',
					'enum' => array_keys( self::accurateorbitab_currency_formats() ),
				),
				'accurateorbitab_currency_separator'       => array(
					'type' => 'string',
					'enum' => array_keys( self::accurateorbitab_currency_separators() ),
				),
				'accurateorbitab_default_phone_code'       => array(
					'type' => 'string',
					'enum' => array_values( array_unique( array_column( self::accurateorbitab_phone_codes(), 'accurateorbitab_code' ) ) ),
				),
				'accurateorbitab_booking_page_id'          => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'accurateorbitab_account_page_id'          => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'accurateorbitab_reschedule_page_id'       => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'accurateorbitab_reschedule_cutoff'        => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 8760,
				),
				'accurateorbitab_reschedule_unit'          => array(
					'type' => 'string',
					'enum' => array( 'hours', 'days' ),
				),
				'accurateorbitab_create_customer_user'     => array( 'type' => 'boolean' ),
				'accurateorbitab_shared_calendar'          => array( 'type' => 'boolean' ),
				'accurateorbitab_delete_data_on_uninstall' => array( 'type' => 'boolean' ),
				'accurateorbitab_panel_login_required'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_button'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_title'        => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_username'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_username_placeholder' => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_password'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_password_placeholder' => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_remember'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_submit'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_lost_password' => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_required_fields' => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_failed'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_login_success'      => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_title'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_username'    => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_placeholder' => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_submit'      => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_back'        => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_required'    => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_success'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_failed'      => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_forgot_not_found'   => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_no_customer_record' => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_search_appointments' => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_select_date'        => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_apply'              => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_id'                 => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_service'            => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_date'               => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_status'             => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_payment'            => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_payment_method'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_payment_details'    => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_total_amount'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_booking_id'         => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_time'               => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_service_details'    => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_other_services'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_sr'                 => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_price'              => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_book_again'         => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_cancel_confirm'     => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_yes'                => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_no'                 => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_first_name'         => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_last_name'          => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_email'              => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_phone'              => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_save'               => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_current_password'   => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_new_password'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_confirm_password'   => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_profile_updated'    => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_password_updated'   => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_cancelled_success'  => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_loading'            => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_save_new_time'      => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_close'              => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_title'              => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_appointments'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_edit_account'       => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_password'           => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_logout'             => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_cancel'             => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_reschedule'         => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_panel_empty'              => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_business_name'            => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 160,
				),
				'accurateorbitab_currency'                 => array(
					'type' => 'string',
					'enum' => self::accurateorbitab_currencies(),
				),
				'accurateorbitab_slot_step'                => array(
					'type' => 'integer',
					'enum' => self::accurateorbitab_slot_steps(),
				),
				'accurateorbitab_color'                    => array(
					'type'    => 'string',
					'pattern' => '^#[0-9a-fA-F]{6}$',
				),
				'accurateorbitab_font_size'                => array(
					'type'    => 'integer',
					'minimum' => 12,
					'maximum' => 20,
				),
				'accurateorbitab_from_name'                => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 160,
				),
				'accurateorbitab_admin_email'              => array(
					'type'      => 'string',
					'format'    => 'email',
					'maxLength' => 190,
				),
				'accurateorbitab_from_email'               => array(
					'type'      => 'string',
					'format'    => 'email',
					'maxLength' => 190,
				),
				'accurateorbitab_booking_form_type'        => array(
					'type' => 'string',
					'enum' => array( 'simple', 'steps' ),
				),
				'accurateorbitab_category_step'            => array(
					'type' => 'string',
					'enum' => array( 'accordion', 'auto', 'always', 'never' ),
				),
				'accurateorbitab_hide_price'               => array(
					'type' => 'boolean',
				),
				'accurateorbitab_hide_duration'            => array( 'type' => 'boolean' ),
				'accurateorbitab_hide_description'         => array( 'type' => 'boolean' ),
				'accurateorbitab_hide_payment_description' => array( 'type' => 'boolean' ),
				'accurateorbitab_show_booking_id'          => array( 'type' => 'boolean' ),
				'accurateorbitab_show_payment_gateway'     => array( 'type' => 'boolean' ),
				'accurateorbitab_hide_staff_admin'         => array( 'type' => 'boolean' ),
				'accurateorbitab_hide_book_another'        => array( 'type' => 'boolean' ),
				'accurateorbitab_hide_add_to_calendar'     => array( 'type' => 'boolean' ),
				'accurateorbitab_hide_print'               => array( 'type' => 'boolean' ),
				'accurateorbitab_show_staff_step'          => array( 'type' => 'boolean' ),
				'accurateorbitab_show_any_staff'           => array( 'type' => 'boolean' ),
				'accurateorbitab_form_primary_color'       => array(
					'type'    => 'string',
					'pattern' => '^#[0-9a-fA-F]{6}$',
				),
				'accurateorbitab_form_text_color'          => array(
					'type'    => 'string',
					'pattern' => '^#[0-9a-fA-F]{6}$',
				),
				'accurateorbitab_form_body_color'          => array(
					'type'    => 'string',
					'pattern' => '^#[0-9a-fA-F]{6}$',
				),
				'accurateorbitab_staff_after_slot'         => array(
					'type' => 'boolean',
				),
				'accurateorbitab_allow_cancel'             => array(
					'type' => 'boolean',
				),
				'accurateorbitab_allow_reschedule'         => array(
					'type' => 'boolean',
				),
				'accurateorbitab_mail_method'              => array(
					'type' => 'string',
					'enum' => array( 'wp_mail', 'smtp' ),
				),
				'accurateorbitab_smtp_host'                => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_smtp_port'                => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 65535,
				),
				'accurateorbitab_smtp_username'            => array(
					'type'      => 'string',
					'maxLength' => 190,
				),
				'accurateorbitab_smtp_password'            => array(
					'type'      => 'string',
					'maxLength' => 255,
				),
				'accurateorbitab_smtp_secure'              => array(
					'type' => 'string',
					'enum' => array( 'tls', 'ssl', 'none' ),
				),
			)
		);
	}

	/**
	 * General configuration defaults; do not overwrite saved options.
	 *
	 * @return array Default values.
	 */
	public static function accurateorbitab_general_defaults(): array {
		return array(
			'accurateorbitab_company_phone'               => '',
			'accurateorbitab_company_address'             => '',
			'accurateorbitab_week_start'                  => 1,
			'accurateorbitab_date_format'                 => 'F j, Y',
			'accurateorbitab_time_format'                 => 'h:i a',
			'accurateorbitab_default_status'              => 'pending',
			'accurateorbitab_default_payment_status'      => 'pending',
			'accurateorbitab_currency_format'             => 'before_symbol',
			'accurateorbitab_currency_separator'          => 'comma_dot',
			'accurateorbitab_default_phone_code'          => '+1',
			'accurateorbitab_booking_page_id'             => 0,
			'accurateorbitab_account_page_id'             => 0,
			'accurateorbitab_reschedule_page_id'          => 0,
			'accurateorbitab_reschedule_cutoff'           => 0,
			'accurateorbitab_reschedule_unit'             => 'hours',
			// On: guests get a customer account and the booking form offers "Already have an account?".
			'accurateorbitab_create_customer_user'        => true,
			// Without the Staff addon: true makes one booking block that time for every service.
			'accurateorbitab_shared_calendar'             => false,
			// Off: deleting the plugin keeps this site's bookings and settings (uninstall.php).
			'accurateorbitab_delete_data_on_uninstall'    => false,
			'accurateorbitab_panel_login_required'        => '',
			'accurateorbitab_panel_login_button'          => '',
			'accurateorbitab_panel_login_title'           => '',
			'accurateorbitab_panel_login_username'        => '',
			'accurateorbitab_panel_login_username_placeholder' => '',
			'accurateorbitab_panel_login_password'        => '',
			'accurateorbitab_panel_login_password_placeholder' => '',
			'accurateorbitab_panel_login_remember'        => '',
			'accurateorbitab_panel_login_submit'          => '',
			'accurateorbitab_panel_login_lost_password'   => '',
			'accurateorbitab_panel_login_required_fields' => '',
			'accurateorbitab_panel_login_failed'          => '',
			'accurateorbitab_panel_login_success'         => '',
			'accurateorbitab_panel_forgot_title'          => '',
			'accurateorbitab_panel_forgot_username'       => '',
			'accurateorbitab_panel_forgot_placeholder'    => '',
			'accurateorbitab_panel_forgot_submit'         => '',
			'accurateorbitab_panel_forgot_back'           => '',
			'accurateorbitab_panel_forgot_required'       => '',
			'accurateorbitab_panel_forgot_success'        => '',
			'accurateorbitab_panel_forgot_failed'         => '',
			'accurateorbitab_panel_forgot_not_found'      => '',
			'accurateorbitab_panel_no_customer_record'    => '',
			'accurateorbitab_panel_search_appointments'   => '',
			'accurateorbitab_panel_select_date'           => '',
			'accurateorbitab_panel_apply'                 => '',
			'accurateorbitab_panel_id'                    => '',
			'accurateorbitab_panel_service'               => '',
			'accurateorbitab_panel_date'                  => '',
			'accurateorbitab_panel_status'                => '',
			'accurateorbitab_panel_payment'               => '',
			'accurateorbitab_panel_payment_method'        => '',
			'accurateorbitab_panel_payment_details'       => '',
			'accurateorbitab_panel_total_amount'          => '',
			'accurateorbitab_panel_booking_id'            => '',
			'accurateorbitab_panel_time'                  => '',
			'accurateorbitab_panel_service_details'       => '',
			'accurateorbitab_panel_other_services'        => '',
			'accurateorbitab_panel_sr'                    => '',
			'accurateorbitab_panel_price'                 => '',
			'accurateorbitab_panel_book_again'            => '',
			'accurateorbitab_panel_cancel_confirm'        => '',
			'accurateorbitab_panel_yes'                   => '',
			'accurateorbitab_panel_no'                    => '',
			'accurateorbitab_panel_first_name'            => '',
			'accurateorbitab_panel_last_name'             => '',
			'accurateorbitab_panel_email'                 => '',
			'accurateorbitab_panel_phone'                 => '',
			'accurateorbitab_panel_save'                  => '',
			'accurateorbitab_panel_current_password'      => '',
			'accurateorbitab_panel_new_password'          => '',
			'accurateorbitab_panel_confirm_password'      => '',
			'accurateorbitab_panel_profile_updated'       => '',
			'accurateorbitab_panel_password_updated'      => '',
			'accurateorbitab_panel_cancelled_success'     => '',
			'accurateorbitab_panel_loading'               => '',
			'accurateorbitab_panel_save_new_time'         => '',
			'accurateorbitab_panel_close'                 => '',
			'accurateorbitab_panel_title'                 => '',
			'accurateorbitab_panel_appointments'          => '',
			'accurateorbitab_panel_edit_account'          => '',
			'accurateorbitab_panel_password'              => '',
			'accurateorbitab_panel_logout'                => '',
			'accurateorbitab_panel_cancel'                => '',
			'accurateorbitab_panel_reschedule'            => '',
			'accurateorbitab_panel_empty'                 => '',
		);
	}

	/**
	 * Empty overrides preserve translated booking labels.
	 *
	 * @return array Booking label defaults.
	 */
	/** Translated fallback copy; never saved as an override. */
	public static function accurateorbitab_booking_translations(): array {
		$accurateorbitab_translations = array(
			'accurateorbitab_booking_label_unable_to_load_please_try_again' => __( 'Unable to load. Please try again.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_pending'        => __( 'Pending', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_approved'       => __( 'Approved', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_cancelled'      => __( 'Cancelled', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_completed'      => __( 'Completed', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_no_show'        => __( 'No show', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_retry'          => __( 'Retry', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_sign_in_with_your_wordpress_account_to_securely_manage_your_bookings' => __( 'Sign in with your WordPress account to securely manage your bookings.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_sign_in'        => __( 'Sign in', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_loading_booking_steps' => __( 'Loading booking steps…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_loading_booking_form' => __( 'Loading booking form…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_loading_your_bookings' => __( 'Loading your bookings…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_booking_progress' => __( 'Booking progress', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_choose_a_category' => __( 'Choose a category', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_services_count' => __( 'services', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_available_services' => __( 'Available Services', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_service_categories' => __( 'Service categories', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_all'            => __( 'All', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_no_services_are_available_yet' => __( 'No services are available yet.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_staff_member'   => __( 'Staff member', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_choose_staff'   => __( 'Choose staff', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_date_time'      => __( 'Date & Time', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_previous_month' => __( 'Previous month', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_next_month'     => __( 'Next month', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_choose_a_date'  => __( 'Choose a date', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_finding_available_dates' => __( 'Finding available dates…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_pick_a_slot_for' => __( 'Choose an available time', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_finding_available_times' => __( 'Finding available times…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_next_day'       => __( '(Next Day)', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_previous_day'   => __( '(Previous Day)', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_no_available_times_choose_another_date_or_staff_member' => __( 'No available times. Choose another date or staff member.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_no_available_times_choose_another_date' => __( 'No available times. Choose another date.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_select_an_option' => __( 'Select an option', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_customer_information' => __( 'Customer Information', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_name'           => __( 'Name', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_phone'          => __( 'Phone', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_email'          => __( 'Email', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_notes'          => __( 'Notes', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_booking_summary' => __( 'Booking summary', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_summary'        => __( 'Summary', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_price'          => __( 'Price', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_staff'          => __( 'Staff', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_total_duration' => __( 'Total duration', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_total_price'    => __( 'Total Price', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_back'           => __( '← Back', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_next'           => __( 'Next →', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_any_staff'      => __( 'Any staff', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_choose_a_staff_member' => __( 'Choose a staff member', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_payment'        => __( 'Payment', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_pay_on_arrival' => __( 'Pay on arrival', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_pay_at_your_appointment_no_online_payment_will_be_collected' => __( 'Pay at your appointment. No online payment will be collected.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_pay_now_by_debit_or_credit_card' => __( 'Pay now by debit or credit card.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_card_details'   => __( 'Card details', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_your_card_details_go_straight_to_stripe_and_are_not_stored_on_this_site' => __( 'Your card details go straight to Stripe and are not stored on this site.', 'accurateorbit-appointment-booking' ),
			/* translators: %s: amount to pay, for example $50.00. */
			'accurateorbitab_booking_label_pay_s_and_confirm' => __( 'Pay %s and confirm', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_processing_payment' => __( 'Processing payment…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_continue_to_checkout' => __( 'Continue to checkout', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_appointment_details' => __( 'Appointment details', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_saving'         => __( 'Saving…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_confirm_booking' => __( 'Confirm booking', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_your_booking_is_saved' => __( 'Your booking is saved', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_booking_request_received' => __( 'Your Order is Confirmed!', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_pay_on_arrival_no_online_payment_has_been_collected' => __( 'Pay on arrival. No online payment has been collected.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_my_bookings'    => __( 'My Bookings', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_book_another_appointment' => __( 'Book another appointment', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_saving_your_booking' => __( 'Saving your booking…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_close_booking_form' => __( 'Close booking form', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_close'          => __( 'Close', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_country_calling_code' => __( 'Country calling code', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_digits'         => __( 'digits', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_e_g'            => __( 'e.g.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_search_country_or_code' => __( 'Search country or code', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_new_customer'   => __( 'New Customer', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_already_have_an_account' => __( 'Already have an account?', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_login_intro'    => __( 'Log in to fill in your details automatically.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_email_address'  => __( 'Email address', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_password'       => __( 'Password', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_log_in'         => __( 'Log In', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_forgot_password' => __( 'Forgot Password?', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_login_required_fields' => __( 'Enter your email address and password.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_login_failed'   => __( 'The email address or password is incorrect.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_logged_in_success' => __( 'You are logged in. Your details have been filled in.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_forgot_password_intro' => __( 'Enter your email address and we will send you a link to reset your password.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_send_reset_link' => __( 'Send reset link', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_back_to_log_in' => __( 'Back to log in', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_enter_your_email_address' => __( 'Enter your email address.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_reset_link_sent' => __( 'If an account matches, a password reset link has been emailed to you.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_i_agree_with'   => __( 'I agree with', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_terms_conditions' => __( 'terms & conditions', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_terms_conditions_2' => __( 'Terms & Conditions', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_read_full_terms_conditions' => __( 'Read full terms & conditions', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_pay_at_your_appointment' => __( 'Pay at your appointment.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_your_appointment_is_booked' => __( 'Your appointment is booked!', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_thank_you_your_booking_has_been_saved' => __( 'Thank you! Your booking has been saved.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_we_will_confirm_your_appointment_soon' => __( 'Your services are successfully booked.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_booking_id'     => __( 'Booking ID', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_add_to_calendar' => __( 'Add to Calendar', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_print'          => __( 'Print', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_appointment_details_qr_code' => __( 'Appointment details QR code', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_hide_qr'        => __( 'Hide QR', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_show_qr'        => __( 'Show QR', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_appointment_details_2' => __( 'Appointment Details', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_status'         => __( 'Status', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_paid'           => __( 'Paid', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_no_countries_found' => __( 'No countries found.', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_categories'     => __( 'Categories', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_services'       => __( 'Services', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_information'    => __( 'Information', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_complete'       => __( 'Complete', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_sun'            => __( 'Sun', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_mon'            => __( 'Mon', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_tue'            => __( 'Tue', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_wed'            => __( 'Wed', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_thu'            => __( 'Thu', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_fri'            => __( 'Fri', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_sat'            => __( 'Sat', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_hour'           => __( 'Hour', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_hours'          => __( 'Hours', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_day'            => __( 'Day', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_days'           => __( 'Days', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_all_day'        => __( 'All day', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_minute'         => __( 'Minute', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_minutes'        => __( 'Minutes', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_loading'        => __( 'Loading…', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_other_services' => __( 'Other Services', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_payment_summary' => __( 'Payment summary', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_payment_method' => __( 'Payment method', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_payment_status' => __( 'Payment status', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_cost_breakdown' => __( 'Cost breakdown', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_payments_received' => __( 'Payments received', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_booking_label_balance_due'    => __( 'Balance due', 'accurateorbit-appointment-booking' ),
		);
		return $accurateorbitab_translations + array_filter( self::accurateorbitab_extension_labels() );
	}

	/**
	 * Every booking form label setting, empty (empty means the translated default text).
	 *
	 * @return array Label settings.
	 */
	public static function accurateorbitab_booking_label_defaults(): array {
		static $accurateorbitab_defaults = null;
		if ( null === $accurateorbitab_defaults ) {
			// Reads a JSON file shipped with the plugin (a local path, never a URL).
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled file; wp_remote_get() is for remote URLs.
			$accurateorbitab_definitions = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/resources/js/booking-labels.json' ), true );
			$accurateorbitab_definitions = is_array( $accurateorbitab_definitions ) ? $accurateorbitab_definitions : array();
			$accurateorbitab_defaults    = array();
			foreach ( $accurateorbitab_definitions as $accurateorbitab_definition ) {
				$accurateorbitab_defaults[ 'accurateorbitab_booking_label_' . $accurateorbitab_definition['accurateorbitab_key'] ] = '';
			}
		}
		return $accurateorbitab_defaults + array_fill_keys( array_keys( self::accurateorbitab_extension_labels() ), '' );
	}

	/**
	 * Extend editable labels with a map of settings keys to translated defaults.
	 * Use an empty default to preserve a dormant setting without enabling its preview pencil.
	 *
	 * @return array
	 */
	private static function accurateorbitab_extension_labels(): array {
		return (array) apply_filters( 'accurateorbitab_extension_labels', array() );
	}

	/**
	 * Validate every editable booking label as plain text.
	 *
	 * @return array Label schema.
	 */
	public static function accurateorbitab_booking_label_schema(): array {
		return array_fill_keys(
			array_keys( self::accurateorbitab_booking_label_defaults() ),
			array(
				'type'      => 'string',
				'maxLength' => 500,
			)
		);
	}

	/**
	 * Expose only label overrides, with a translation integration filter.
	 *
	 * @param array $accurateorbitab_settings Saved settings.
	 * @return array Public plain-text labels.
	 */
	public static function accurateorbitab_booking_labels( array $accurateorbitab_settings ): array {
		$accurateorbitab_labels = self::accurateorbitab_booking_label_defaults();
		foreach ( $accurateorbitab_labels as $accurateorbitab_key => $accurateorbitab_default ) {
			$accurateorbitab_value                          = $accurateorbitab_settings[ $accurateorbitab_key ] ?? '';
			$accurateorbitab_value                          = is_string( $accurateorbitab_value ) ? $accurateorbitab_value : '';
			$accurateorbitab_labels[ $accurateorbitab_key ] = sanitize_text_field( apply_filters( 'accurateorbitab_booking_label_text', $accurateorbitab_value, $accurateorbitab_key ) );
		}
		return $accurateorbitab_labels;
	}

	/**
	 * Defaults for the booking form settings.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_booking_form_defaults(): array {
		return array_merge(
			self::accurateorbitab_booking_label_defaults(),
			self::accurateorbitab_restriction_defaults( false ),
			array(
				'accurateorbitab_booking_form_type'        => 'simple',
				'accurateorbitab_category_step'            => 'auto',
				'accurateorbitab_hide_price'               => false,
				'accurateorbitab_hide_duration'            => false,
				'accurateorbitab_hide_description'         => false,
				// Payment step: hide the line under each payment option ("Pay at your appointment…").
				'accurateorbitab_hide_payment_description' => false,
				// Complete step: booking ID under the QR code, payment method row, staff and customer lines.
				'accurateorbitab_show_booking_id'          => false,
				'accurateorbitab_show_payment_gateway'     => false,
				'accurateorbitab_hide_staff_admin'         => false,
				// Complete step buttons: shown unless hidden here.
				'accurateorbitab_hide_book_another'        => false,
				'accurateorbitab_hide_add_to_calendar'     => false,
				'accurateorbitab_hide_print'               => false,
				'accurateorbitab_staff_after_slot'         => true,
				'accurateorbitab_show_staff_step'          => true,
				'accurateorbitab_show_any_staff'           => true,
				'accurateorbitab_form_primary_color'       => '#1e7bff',
				'accurateorbitab_form_text_color'          => '#101114',
				// Descriptions and other secondary text. The default keeps the form's own greys.
				'accurateorbitab_form_body_color'          => '#64748b',
				'accurateorbitab_allow_cancel'             => false,
				'accurateorbitab_allow_reschedule'         => false,
			)
		);
	}

	/**
	 * Defaults for how appointment email is delivered.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_mail_defaults(): array {
		return array(
			'accurateorbitab_admin_email'   => get_option( 'admin_email' ),
			'accurateorbitab_mail_method'   => 'wp_mail',
			'accurateorbitab_smtp_host'     => '',
			'accurateorbitab_smtp_port'     => 587,
			'accurateorbitab_smtp_username' => '',
			'accurateorbitab_smtp_password' => '',
			'accurateorbitab_smtp_secure'   => 'tls',
		);
	}

	/**
	 * Require a real host when SMTP is the selected method.
	 *
	 * @param array $accurateorbitab_settings  settings value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_mail_check( array $accurateorbitab_settings ) {
		if ( 'smtp' !== ( $accurateorbitab_settings['accurateorbitab_mail_method'] ?? 'wp_mail' ) ) {
			return $accurateorbitab_settings;
		}
		$accurateorbitab_host = (string) ( $accurateorbitab_settings['accurateorbitab_smtp_host'] ?? '' );
		$accurateorbitab_name = (bool) preg_match( '/^(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)*[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?$/', $accurateorbitab_host );
		if ( ! $accurateorbitab_name && ! filter_var( $accurateorbitab_host, FILTER_VALIDATE_IP ) ) {
			return self::accurateorbitab_error( __( 'Enter a valid SMTP host.', 'accurateorbit-appointment-booking' ) );
		}
		return $accurateorbitab_settings;
	}

	/**
	 * Fields accepted when creating or editing a staff profile.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_staff_schema(): array {
		return array(
			'accurateorbitab_name'        => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 100,
			),
			'accurateorbitab_email'       => array(
				'type'      => 'string',
				'format'    => 'email',
				'maxLength' => 100,
			),
			'accurateorbitab_phone_code'  => array(
				'type'      => 'string',
				'maxLength' => 8,
			),
			'accurateorbitab_phone'       => array(
				'type'    => 'string',
				'pattern' => '^[0-9]{0,20}$',
			),
			'accurateorbitab_position'    => array(
				'type'      => 'string',
				'maxLength' => 100,
			),
			'accurateorbitab_bio'         => array(
				'type'      => 'string',
				'maxLength' => 500,
			),
			'accurateorbitab_image_id'    => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'accurateorbitab_status'      => array(
				'type' => 'string',
				'enum' => array( 'active', 'inactive' ),
			),
			'accurateorbitab_service_ids' => array(
				'type'     => 'array',
				'maxItems' => 100,
				'items'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);
	}

	/**
	 * Country calling codes the staff phone field can store.
	 *
	 * @return array<int, array<string, int|string>> Operation result.
	 */
	public static function accurateorbitab_phone_codes(): array {
		$accurateorbitab_codes = array(
			array( 'US', '+1', 'United States / Canada', 10, '201 555 0123' ),
			array( 'GB', '+44', 'United Kingdom', 10, '7400 123456' ),
			array( 'IN', '+91', 'India', 10, '98765 43210' ),
			array( 'AU', '+61', 'Australia', 9, '412 345 678' ),
			array( 'NZ', '+64', 'New Zealand', 9, '21 123 4567' ),
			array( 'AE', '+971', 'United Arab Emirates', 9, '50 123 4567' ),
			array( 'SA', '+966', 'Saudi Arabia', 9, '51 234 5678' ),
			array( 'QA', '+974', 'Qatar', 8, '3312 3456' ),
			array( 'KW', '+965', 'Kuwait', 8, '5012 3456' ),
			array( 'OM', '+968', 'Oman', 8, '9212 3456' ),
			array( 'BH', '+973', 'Bahrain', 8, '3600 1234' ),
			array( 'SG', '+65', 'Singapore', 8, '8123 4567' ),
			array( 'MY', '+60', 'Malaysia', 9, '12 345 6789' ),
			array( 'PH', '+63', 'Philippines', 10, '917 123 4567' ),
			array( 'ID', '+62', 'Indonesia', 10, '812 3456 7890' ),
			array( 'TH', '+66', 'Thailand', 9, '81 234 5678' ),
			array( 'VN', '+84', 'Vietnam', 9, '91 234 5678' ),
			array( 'JP', '+81', 'Japan', 10, '90 1234 5678' ),
			array( 'KR', '+82', 'South Korea', 10, '10 1234 5678' ),
			array( 'CN', '+86', 'China', 11, '131 2345 6789' ),
			array( 'HK', '+852', 'Hong Kong', 8, '5123 4567' ),
			array( 'DE', '+49', 'Germany', 10, '1512 3456789' ),
			array( 'FR', '+33', 'France', 9, '6 12 34 56 78' ),
			array( 'IT', '+39', 'Italy', 10, '312 345 6789' ),
			array( 'ES', '+34', 'Spain', 9, '612 34 56 78' ),
			array( 'NL', '+31', 'Netherlands', 9, '6 12345678' ),
			array( 'SE', '+46', 'Sweden', 9, '70 123 45 67' ),
			array( 'NO', '+47', 'Norway', 8, '406 12 345' ),
			array( 'DK', '+45', 'Denmark', 8, '20 12 34 56' ),
			array( 'CH', '+41', 'Switzerland', 9, '78 123 45 67' ),
			array( 'AT', '+43', 'Austria', 10, '664 1234567' ),
			array( 'BE', '+32', 'Belgium', 9, '470 12 34 56' ),
			array( 'IE', '+353', 'Ireland', 9, '85 012 3456' ),
			array( 'PT', '+351', 'Portugal', 9, '91 234 5678' ),
			array( 'PL', '+48', 'Poland', 9, '512 345 678' ),
			array( 'TR', '+90', 'Turkey', 10, '501 234 56 78' ),
			array( 'ZA', '+27', 'South Africa', 9, '71 123 4567' ),
			array( 'NG', '+234', 'Nigeria', 10, '802 123 4567' ),
			array( 'KE', '+254', 'Kenya', 9, '712 345678' ),
			array( 'EG', '+20', 'Egypt', 10, '100 123 4567' ),
			array( 'PK', '+92', 'Pakistan', 10, '300 1234567' ),
			array( 'BD', '+880', 'Bangladesh', 10, '1812 345678' ),
			array( 'LK', '+94', 'Sri Lanka', 9, '71 234 5678' ),
			array( 'NP', '+977', 'Nepal', 10, '984 1234567' ),
			array( 'BR', '+55', 'Brazil', 11, '11 91234 5678' ),
			array( 'MX', '+52', 'Mexico', 10, '55 1234 5678' ),
			array( 'AR', '+54', 'Argentina', 10, '11 2345 6789' ),
		);
		$accurateorbitab_items = array();
		foreach ( $accurateorbitab_codes as $accurateorbitab_code ) {
			$accurateorbitab_flag    = '';
			$accurateorbitab_letters = strtoupper( $accurateorbitab_code[0] );
			if ( function_exists( 'mb_chr' ) && 2 === strlen( $accurateorbitab_letters ) ) {
				$accurateorbitab_flag = mb_chr( 127397 + ord( $accurateorbitab_letters[0] ), 'UTF-8' ) . mb_chr( 127397 + ord( $accurateorbitab_letters[1] ), 'UTF-8' );
			}
			$accurateorbitab_items[] = array(
				'accurateorbitab_flag'     => $accurateorbitab_flag,
				'accurateorbitab_flag_url' => ACCURATEORBITAB_PLUGIN_URL . 'public/build/flags/' . $accurateorbitab_code[0] . '.svg',
				'accurateorbitab_code'     => $accurateorbitab_code[1],
				'accurateorbitab_label'    => $accurateorbitab_code[2],
				'accurateorbitab_digits'   => $accurateorbitab_code[3],
				'accurateorbitab_example'  => $accurateorbitab_code[4],
			);
		}
		return $accurateorbitab_items;
	}

	/**
	 * Validate a staff profile. Omitted optional fields stay unchanged on update.
	 *
	 * @param array $accurateorbitab_input input value.
	 * @return array|WP_Error Operation result.
	 */
	public static function accurateorbitab_staff( array $accurateorbitab_input ) {
		$accurateorbitab_clean = self::accurateorbitab_clean( $accurateorbitab_input, self::accurateorbitab_staff_schema() );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		if ( ! isset( $accurateorbitab_clean['accurateorbitab_name'], $accurateorbitab_clean['accurateorbitab_email'] ) || ! is_email( $accurateorbitab_clean['accurateorbitab_email'] ) ) {
			return self::accurateorbitab_error( __( 'Enter the staff name and a valid email address.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_clean['accurateorbitab_email'] = sanitize_email( $accurateorbitab_clean['accurateorbitab_email'] );
		if ( isset( $accurateorbitab_clean['accurateorbitab_phone_code'] ) && '' !== $accurateorbitab_clean['accurateorbitab_phone_code'] ) {
			$accurateorbitab_known = array();
			foreach ( self::accurateorbitab_phone_codes() as $accurateorbitab_code ) {
				$accurateorbitab_known[] = $accurateorbitab_code['accurateorbitab_code'];
			}
			if ( ! in_array( $accurateorbitab_clean['accurateorbitab_phone_code'], $accurateorbitab_known, true ) ) {
				return self::accurateorbitab_error( __( 'Choose a country code for the phone number.', 'accurateorbit-appointment-booking' ) );
			}
		}
		if ( ! empty( $accurateorbitab_clean['accurateorbitab_phone'] ) && empty( $accurateorbitab_clean['accurateorbitab_phone_code'] ) ) {
			return self::accurateorbitab_error( __( 'Choose a country code for the phone number.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_image_id = (int) ( $accurateorbitab_clean['accurateorbitab_image_id'] ?? 0 );
		if ( $accurateorbitab_image_id ) {
			if ( ! wp_attachment_is_image( $accurateorbitab_image_id ) || ! in_array( get_post_mime_type( $accurateorbitab_image_id ), array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || ! current_user_can( 'edit_post', $accurateorbitab_image_id ) ) {
				return self::accurateorbitab_error( __( 'Choose an accessible JPG, PNG, or WebP image from the media library.', 'accurateorbit-appointment-booking' ) );
			}
		}
		if ( isset( $accurateorbitab_clean['accurateorbitab_service_ids'] ) ) {
			if ( ! is_array( $accurateorbitab_clean['accurateorbitab_service_ids'] ) ) {
				return self::accurateorbitab_error( __( 'Choose services that still exist.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_keys = array_keys( $accurateorbitab_clean['accurateorbitab_service_ids'] );
			if ( array() !== $accurateorbitab_keys && range( 0, count( $accurateorbitab_clean['accurateorbitab_service_ids'] ) - 1 ) !== $accurateorbitab_keys ) {
				return self::accurateorbitab_error( __( 'Choose services that still exist.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_ids = array();
			foreach ( $accurateorbitab_clean['accurateorbitab_service_ids'] as $accurateorbitab_service_id ) {
				$accurateorbitab_service_id = (int) $accurateorbitab_service_id;
				if ( $accurateorbitab_service_id < 1 ) {
					return self::accurateorbitab_error( __( 'Choose services that still exist.', 'accurateorbit-appointment-booking' ) );
				}
				$accurateorbitab_ids[ $accurateorbitab_service_id ] = $accurateorbitab_service_id;
			}
			$accurateorbitab_clean['accurateorbitab_service_ids'] = array_values( $accurateorbitab_ids );
		}
		return $accurateorbitab_clean;
	}

	/**
	 * Validate and sanitize only explicitly supported domain fields.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @param array $accurateorbitab_schema  schema value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_clean( array $accurateorbitab_input, array $accurateorbitab_schema ) {
		$accurateorbitab_output = array();
		foreach ( $accurateorbitab_input as $accurateorbitab_key => $accurateorbitab_value ) {
			if ( ! isset( $accurateorbitab_schema[ $accurateorbitab_key ] ) ) {
				return self::accurateorbitab_error( __( 'An unsupported field was submitted.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_valid = rest_validate_value_from_schema( $accurateorbitab_value, $accurateorbitab_schema[ $accurateorbitab_key ], $accurateorbitab_key );
			if ( is_wp_error( $accurateorbitab_valid ) ) {
				return self::accurateorbitab_error( $accurateorbitab_valid->get_error_message() );
			}
			if ( 'string' === $accurateorbitab_schema[ $accurateorbitab_key ]['type'] ) {
				if ( 'accurateorbitab_smtp_password' === $accurateorbitab_key ) {
					$accurateorbitab_value = str_replace( array( "\r", "\n", "\0" ), '', wp_strip_all_tags( (string) $accurateorbitab_value ) );
				} else {
					$accurateorbitab_value = str_contains( $accurateorbitab_key, 'description' ) || str_contains( $accurateorbitab_key, 'bio' ) ? sanitize_textarea_field( $accurateorbitab_value ) : sanitize_text_field( $accurateorbitab_value );
				}
				if ( isset( $accurateorbitab_schema[ $accurateorbitab_key ]['minLength'] ) && '' === trim( $accurateorbitab_value ) ) {
					return self::accurateorbitab_error( __( 'A name cannot be empty.', 'accurateorbit-appointment-booking' ) );
				}
			}
			$accurateorbitab_output[ $accurateorbitab_key ] = $accurateorbitab_value;
		}
		return $accurateorbitab_output;
	}

	/**
	 * Read a service and normalize database field types.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @param array $accurateorbitab_existing  existing value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_service( array $accurateorbitab_input, array $accurateorbitab_existing = array() ) {
		$accurateorbitab_clean = self::accurateorbitab_clean( $accurateorbitab_input, self::accurateorbitab_service_schema() );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		$accurateorbitab_default_category = accurateorbitab_Service_Repository::accurateorbitab_default_category();
		$accurateorbitab_output           = array_merge(
			self::accurateorbitab_restriction_defaults( true ),
			array(
				'accurateorbitab_name'               => '',
				'accurateorbitab_description'        => '',
				'accurateorbitab_category_id'        => $accurateorbitab_default_category,
				'accurateorbitab_image_id'           => 0,
				'accurateorbitab_price'              => '0.00',
				'accurateorbitab_duration_value'     => 30,
				'accurateorbitab_duration_unit'      => 'm',
				'accurateorbitab_skip_days_off'      => false,
				'accurateorbitab_buffer_before'      => 0,
				'accurateorbitab_buffer_after'       => 0,
				'accurateorbitab_buffer_booked_only' => true,
				'accurateorbitab_slot_step'          => 0,
				'accurateorbitab_color'              => '#3560fb',
				'accurateorbitab_status'             => 'active',
				'accurateorbitab_sort_order'         => 0,
			),
			array_intersect_key( $accurateorbitab_existing, self::accurateorbitab_service_schema() ),
			$accurateorbitab_clean
		);
		if ( '' === trim( $accurateorbitab_output['accurateorbitab_name'] ) ) {
			return self::accurateorbitab_error( __( 'Service name is required.', 'accurateorbit-appointment-booking' ) );
		}
		if ( 'h' === $accurateorbitab_output['accurateorbitab_duration_unit'] && $accurateorbitab_output['accurateorbitab_duration_value'] > 24 ) {
			return self::accurateorbitab_error( __( 'Appointment duration cannot exceed 24 hours.', 'accurateorbit-appointment-booking' ) );
		}
		// Day services are booked by whole days, 1 to 30 days per booking.
		if ( 'd' === $accurateorbitab_output['accurateorbitab_duration_unit'] && $accurateorbitab_output['accurateorbitab_duration_value'] > accurateorbitab_Service_Repository::ACCURATEORBITAB_MAX_DAYS ) {
			return self::accurateorbitab_error(
				sprintf(
					/* translators: %d: largest number of days a day service can last. */
					__( 'A day service can last at most %d days.', 'accurateorbit-appointment-booking' ),
					accurateorbitab_Service_Repository::ACCURATEORBITAB_MAX_DAYS
				)
			);
		}
		// "Skip days off" only applies to day services that last more than one day.
		$accurateorbitab_output['accurateorbitab_skip_days_off'] = 'd' === $accurateorbitab_output['accurateorbitab_duration_unit'] && $accurateorbitab_output['accurateorbitab_duration_value'] > 1 && ! empty( $accurateorbitab_output['accurateorbitab_skip_days_off'] );
		$accurateorbitab_image_id                                = (int) $accurateorbitab_output['accurateorbitab_image_id'];
		if ( $accurateorbitab_image_id && ( ! wp_attachment_is_image( $accurateorbitab_image_id ) || ! in_array( get_post_mime_type( $accurateorbitab_image_id ), array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || ! current_user_can( 'edit_post', $accurateorbitab_image_id ) ) ) {
			return self::accurateorbitab_error( __( 'Choose an accessible JPG, PNG, or WebP image from the media library.', 'accurateorbit-appointment-booking' ) );
		}
		// Normalize decimal strings without floating-point arithmetic.
		$accurateorbitab_parts                           = explode( '.', (string) $accurateorbitab_output['accurateorbitab_price'] );
		$accurateorbitab_whole                           = ltrim( $accurateorbitab_parts[0], '0' );
		$accurateorbitab_output['accurateorbitab_price'] = ( '' === $accurateorbitab_whole ? '0' : $accurateorbitab_whole ) . '.' . str_pad( $accurateorbitab_parts[1] ?? '', 2, '0' );
		return $accurateorbitab_output;
	}
}
