<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', function () {
	register_setting(
		'zeplanix_settings_group',
		'zeplanix_logos',
		array(
			'type'              => 'array',
			'sanitize_callback' => function ( $in ) {
				$out = array();
				foreach ( (array) $in as $k => $v ) {
					$k = sanitize_title( $k );
					if ( is_numeric( $v ) && (int) $v > 0 ) {
						$out[ $k ] = (int) $v;
					} elseif ( $v && filter_var( $v, FILTER_VALIDATE_URL ) ) {
						$out[ $k ] = esc_url_raw( $v );
					}
				}
				return $out;
			},
		)
	);
	register_setting(
		'zeplanix_settings_group',
		'zeplanix_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'zeplanix_sanitize_settings',
		)
	);
} );

function zeplanix_sanitize_settings( $in ) {
	$out = array();
	$d   = zeplanix_defaults();
	$cb  = ( is_array( $in ) && isset( $in['_cb'] ) && is_array( $in['_cb'] ) ) ? array_map( 'sanitize_key', $in['_cb'] ) : null; // 2.2.23: checkboxen op het verstuurde formulier
	foreach ( $d as $k => $v ) {
		if ( null !== $cb && ! in_array( $k, $cb, true ) && in_array( $k, array( 'rapport_altijd', 'toon_factuur', 'sjabloon', 'engels', 'header', 'menu_lijsten', 'beveiliging', 'statistieken', 'cookiebanner', 'cookie_marketing', 'usp_inspectie', 'op_afspraak', 'foutmeldingen', 'data_wissen' ), true ) ) {
			$old = get_option( 'zeplanix_settings', array() );
			if ( is_array( $old ) && isset( $old[ $k ] ) ) {
				$out[ $k ] = $old[ $k ]; /* niet op dit formulier: niet uitzetten */
			}
			continue;
		}
		if ( in_array( $k, array( 'rapport_altijd', 'toon_factuur', 'sjabloon', 'engels', 'header', 'menu_lijsten', 'beveiliging', 'statistieken', 'cookiebanner', 'cookie_marketing', 'usp_inspectie', 'op_afspraak', 'foutmeldingen', 'data_wissen' ), true ) ) {
			$out[ $k ] = empty( $in[ $k ] ) ? '0' : '1';
			continue;
		}
		if ( ! isset( $in[ $k ] ) ) {
			$old = get_option( 'zeplanix_settings', array() );
			if ( is_array( $old ) && isset( $old[ $k ] ) ) {
				$out[ $k ] = $old[ $k ]; /* niet op dit formulier: bestaande waarde behouden */
			}
			continue;
		}
		if ( in_array( $k, array( 'belofte', 'belofte_tekst', 'uren', 'hero_tekst', 'seo_omschrijving' ), true ) ) {
			$out[ $k ] = sanitize_textarea_field( wp_unslash( $in[ $k ] ) );
		} elseif ( in_array( $k, array( 'aanbod_url', 'carpass_logo', 'logo', 'contact_url', 'hero_beeld', 'instagram', 'facebook', 'privacy_url' ), true ) ) {
			$out[ $k ] = esc_url_raw( wp_unslash( $in[ $k ] ) );
		} elseif ( 'email' === $k ) {
			$raw       = trim( sanitize_text_field( wp_unslash( $in[ $k ] ) ) );
			$out[ $k ] = sanitize_email( $raw );
			if ( '' !== $raw && ( '' === $out[ $k ] || ! is_email( $out[ $k ] ) ) ) { // 2.2.6: ongeldig adres niet stil leegmaken; het vorige adres blijft
				$old       = get_option( 'zeplanix_settings', array() );
				$out[ $k ] = is_array( $old ) && isset( $old[ $k ] ) ? (string) $old[ $k ] : '';
				add_settings_error( 'zeplanix_settings', 'zeplanix_email', 'Dat e-mailadres klopt niet. Controleer het even.' );
			}
		} elseif ( in_array( $k, array( 'valuta', 'afstand', 'vermogen_toon', 'rapport' ), true ) ) {
			$out[ $k ] = array_key_exists( (string) $in[ $k ], zeplanix_markt_keuzes( $k ) ) ? (string) $in[ $k ] : '';
		} elseif ( 'land' === $k ) {
			$out[ $k ] = array_key_exists( (string) $in[ $k ], zeplanix_landen() ) ? (string) $in[ $k ] : zeplanix_land_default();
		} elseif ( 'weergave' === $k ) {
			$out[ $k ] = 'raster' === $in[ $k ] ? 'raster' : 'lijst';
		} elseif ( 'breedte' === $k ) {
			$out[ $k ] = array_key_exists( (string) $in[ $k ], zeplanix_breedte_keuzes() ) ? (string) $in[ $k ] : 'auto';
		} elseif ( 'lettertype' === $k ) {
			$out[ $k ] = array_key_exists( (string) $in[ $k ], zeplanix_lettertype_keuzes() ) ? (string) $in[ $k ] : 'thema';
		} elseif ( 0 === strpos( $k, 'vakje_' ) ) { // 2.2.13: gegevensvakjes
			$vv        = (string) $in[ $k ];
			$out[ $k ] = ( 'geen' === $vv || ( function_exists( 'zeplanix_vakjes_keuzes' ) && array_key_exists( $vv, zeplanix_vakjes_keuzes() ) ) ) ? $vv : '';
		} elseif ( 'thema_accent' === $k ) { // 2.2.28: alleen een sleutel uit het accentpalet
			$pal       = zeplanix_accent_palet_clean( sanitize_key( wp_unslash( $in[ $k ] ) ) );
			$out[ $k ] = null !== $pal ? $pal : (string) $v;
		} elseif ( 'nl_regio' === $k ) { // 2.2.29: alleen België of Nederland
			$r         = sanitize_key( wp_unslash( $in[ $k ] ) );
			$out[ $k ] = in_array( $r, array( 'be', 'nl' ), true ) ? $r : (string) $v;
		} elseif ( 'vakjes' === $k ) {
			$out[ $k ] = function_exists( 'zeplanix_vakjes_stijlen' ) && array_key_exists( $in[ $k ], zeplanix_vakjes_stijlen() ) ? $in[ $k ] : 'licht';
		} elseif ( in_array( $k, array( 'accent', 'accent_app', 'vakjes_bg', 'vakjes_tekst', 'vakjes_icoon' ), true ) ) {
			$c         = sanitize_hex_color( wp_unslash( $in[ $k ] ) );
			$out[ $k ] = $c ? $c : $v;
		} else {
			$out[ $k ] = sanitize_text_field( wp_unslash( $in[ $k ] ) );
		}
	}
	return $out;
}
