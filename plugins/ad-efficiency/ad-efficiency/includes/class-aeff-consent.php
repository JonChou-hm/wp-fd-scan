<?php
/**
 * Google consent mode v2 defaults.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the gtag('consent', 'default', ...) commands printed before the
 * Tag Manager snippet.
 */
class AEFF_Consent {

	/**
	 * The four consent mode v2 types this plugin sets.
	 */
	const TYPES = array( 'ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage' );

	/**
	 * Regions where the "regional" mode denies by default: the EEA, the UK and
	 * Switzerland (the area covered by Google's EU user consent policy), as
	 * ISO 3166-1 alpha-2 codes. This is the one place the list is kept.
	 *
	 * EU outermost regions and Aland have their own ISO codes and are listed
	 * too, because IP geolocation can report them instead of the member state.
	 * Greece is GR (ISO), not EL.
	 *
	 * @return string[]
	 */
	public static function denied_regions() {
		$regions = array(
			// EU member states.
			'AT', // Austria.
			'BE', // Belgium.
			'BG', // Bulgaria.
			'HR', // Croatia.
			'CY', // Cyprus.
			'CZ', // Czechia.
			'DK', // Denmark.
			'EE', // Estonia.
			'FI', // Finland.
			'FR', // France.
			'DE', // Germany.
			'GR', // Greece.
			'HU', // Hungary.
			'IE', // Ireland.
			'IT', // Italy.
			'LV', // Latvia.
			'LT', // Lithuania.
			'LU', // Luxembourg.
			'MT', // Malta.
			'NL', // Netherlands.
			'PL', // Poland.
			'PT', // Portugal.
			'RO', // Romania.
			'SK', // Slovakia.
			'SI', // Slovenia.
			'ES', // Spain.
			'SE', // Sweden.
			// EU territories with their own ISO 3166-1 code.
			'AX', // Aland Islands (Finland).
			'GF', // French Guiana.
			'GP', // Guadeloupe.
			'MQ', // Martinique.
			'YT', // Mayotte.
			'RE', // Reunion.
			'MF', // Saint Martin (French part).
			// EEA members outside the EU.
			'IS', // Iceland.
			'LI', // Liechtenstein.
			'NO', // Norway.
			// Also covered by Google's EU user consent policy.
			'GB', // United Kingdom.
			'CH', // Switzerland.
		);

		/**
		 * Filters the regions that get "denied" defaults in the regional mode.
		 *
		 * @param string[] $regions ISO 3166-1 alpha-2 (or ISO 3166-2) codes.
		 */
		$regions = apply_filters( 'aeff_consent_regions', $regions );

		$clean = array();
		foreach ( (array) $regions as $code ) {
			$code = strtoupper( (string) $code );
			if ( preg_match( '/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/', $code ) ) {
				$clean[] = $code;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * The gtag() calls to print, as lists of arguments.
	 *
	 * @param array $settings Plugin settings.
	 * @return array[] Each entry is the argument list of one gtag() call.
	 */
	public static function commands( array $settings ) {
		$mode = isset( $settings['consent_mode'] ) ? $settings['consent_mode'] : AEFF_Settings::CONSENT_REGIONAL;
		if ( AEFF_Settings::CONSENT_OFF === $mode ) {
			return array();
		}

		$wait    = isset( $settings['wait_for_update'] ) ? (int) $settings['wait_for_update'] : 0;
		$denied  = array_fill_keys( self::TYPES, 'denied' );
		$granted = array_fill_keys( self::TYPES, 'granted' );
		if ( $wait > 0 ) {
			$denied['wait_for_update']  = $wait;
			$granted['wait_for_update'] = $wait;
		}

		$commands = array();
		if ( AEFF_Settings::CONSENT_DENIED === $mode ) {
			$commands[] = array( 'consent', 'default', $denied );
		} else {
			$regions = self::denied_regions();
			if ( $regions ) {
				$regional           = $denied;
				$regional['region'] = $regions;
				$commands[]         = array( 'consent', 'default', $regional );
			}
			// No region: covers every visitor the regional default does not.
			$commands[] = array( 'consent', 'default', $granted );
		}

		if ( ! empty( $settings['ads_data_redaction'] ) ) {
			$commands[] = array( 'set', 'ads_data_redaction', true );
		}
		if ( ! empty( $settings['url_passthrough'] ) ) {
			$commands[] = array( 'set', 'url_passthrough', true );
		}
		return $commands;
	}
}
