<?php
/**
 * Nederlands / Engels. De taal komt uit de link (?lang=en), zodat de cache van WP Rocket correct blijft werken.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Alle talen die de plugin kent: 7 in de gratis plugin, 17 met Pro. */
function zeplanix_langs_all() {
	/* 2.0.4: de gratis plugin heeft 7 talen; Zeplanix One Pro voegt de andere 10 toe (filter zeplanix_langs_all). */
	return (array) apply_filters(
		'zeplanix_langs_all',
		array(
			'nl' => 'Nederlands', 'fr' => 'Français', 'en' => 'English', 'de' => 'Deutsch', 'es' => 'Español',
			'it' => 'Italiano', 'pl' => 'Polski',
		)
	);
}

/** Pad naar een taalbestand ('languages/xx.php' of 'languages/admin/xx.php'): eerst de gratis plugin, dan Pro. */
function zeplanix_lang_path( $rel ) {
	$f = ZEPLANIX_DIR . $rel;
	return file_exists( $f ) ? $f : (string) apply_filters( 'zeplanix_lang_path', '', $rel );
}

/**
 * 2.0.0: van 31 naar 17 talen. Een taal die wegviel, gaat naar de buurtaal die men daar verstaat
 * (Slowaaks → Tsjechisch, Servisch/Sloveens → Kroatisch, Deens/Noors → Zweeds, Oekraïens/Bulgaars → Russisch);
 * zonder buurtaal → Engels. Ook voor websites die zo'n taal al gekozen hadden.
 */
function zeplanix_lang_alias( $l ) {
	$l = strtolower( (string) $l );
	if ( isset( zeplanix_langs_all()[ $l ] ) ) {
		return $l;
	}
	$map = array(
		'sk' => 'cs', 'sr' => 'hr', 'bs' => 'hr', 'sl' => 'hr', 'me' => 'hr',
		'da' => 'sv', 'nb' => 'sv', 'nn' => 'sv', 'no' => 'sv',
		'uk' => 'ru', 'bg' => 'ru', 'be' => 'ru', 'kk' => 'ru',
		'mo' => 'ro', 'gl' => 'es', 'ca' => 'es', 'lb' => 'de',
	);
	$t = isset( $map[ $l ] ) ? $map[ $l ] : 'en';
	/* 2.0.6: zonder Pro bestaan cs/hr/sv/ru/ro niet: dan Engels. */
	return isset( zeplanix_langs_all()[ $t ] ) ? $t : 'en';
}

/* ---------- 1.42.0: Nederlands voor België (standaard) of Nederland — de 32ste taalvariant ---------- */

/** 'be' of 'nl' (Functies › Talen). */
function zeplanix_nl_variant() {
	$r = (string) zeplanix_opt( 'nl_regio' );
	if ( '' === $r ) { // nog niet gekozen: volg het land uit de wizard (Nederland = auto, mobiel …)
		return 'NL' === strtoupper( (string) zeplanix_opt( 'land' ) ) ? 'nl' : 'be';
	}
	return 'nl' === $r ? 'nl' : 'be';
}

/** Taalcode voor Google en de browser (hreflang, lang): nl-BE of nl-NL; andere talen ongewijzigd. */
function zeplanix_lang_tag( $l ) {
	return 'nl' === $l ? ( 'nl' === zeplanix_nl_variant() ? 'nl-NL' : 'nl-BE' ) : $l;
}

/** Belgische woorden naar Nederlandse, alleen als heel woord (bestelwagen blijft bestelwagen). */
function zeplanix_nl_nl( $s ) {
	if ( 'nl' !== zeplanix_nl_variant() || ! is_string( $s ) || '' === $s ) {
		return $s;
	}
	static $map = array(
		'/\bwagens\b/u'        => "auto's",
		'/\bWagens\b/u'        => "Auto's",
		'/\bwagen\b/u'         => 'auto',
		'/\bWagen\b/u'         => 'Auto',
		'/\bgelijkaardige\b/u' => 'vergelijkbare',
		'/\bgelijkaardig\b/u'  => 'vergelijkbaar',
		'/\bgsm\b/u'           => 'mobiel',
		'/\bGsm\b/u'           => 'Mobiel',
	);
	return preg_replace( array_keys( $map ), array_values( $map ), $s );
}

/**
 * 2.2.20 – Verkoopt de dealer maar één soort voertuig (bv. alleen motoren), dan zeggen de teksten op de website
 * "motor" in plaats van "wagen" ("Wat is uw motor waard?", "84 motoren"). Alleen als heel woord, nooit in
 * samenstellingen (bestelwagen, wagenpagina) en nooit in "Car-Pass". Soorten met een andere lidwoordvorm volgen later.
 */
function zeplanix_vnoun( $s ) {
	if ( ! is_string( $s ) || '' === $s || ( is_admin() && ! wp_doing_ajax() ) || ! function_exists( 'zeplanix_wiz_naam' ) ) {
		return $s;
	}
	static $maps = null;
	if ( null === $maps ) {
		$maps = array();
		$wn   = zeplanix_wiz_naam();
		$on   = array_keys( zeplanix_soorten_on() );
		$k    = 'een' === $wn[0] && 1 === count( $on ) ? $on[0] : '';
		if ( ! $k && $on && ! array_diff( $on, array( 'motor', 'scooter' ) ) ) {
			$k = 'motor'; // 2.2.20: motor- én scooterdealer → motorwoorden
		}
		$w    = array(
			'motor'   => array(
				'nl' => array( 'wagens' => 'motoren', 'wagen' => 'motor', 'Wagens' => 'Motoren', 'Wagen' => 'Motor', "auto's" => 'motoren', "Auto's" => 'Motoren', 'autofinanciering' => 'financiering', 'Autofinanciering' => 'Financiering' ),
				'en' => array( 'cars' => 'motorbikes', 'car' => 'motorbike', 'Cars' => 'Motorbikes', 'Car' => 'Motorbike' ),
				'fr' => array( 'voitures' => 'motos', 'voiture' => 'moto', 'Voitures' => 'Motos', 'Voiture' => 'Moto' ),
				'de' => array( 'Autos' => 'Motorräder', 'Auto' => 'Motorrad' ),
				'es' => array( 'coches' => 'motos', 'Coches' => 'Motos' ),
			),
			'scooter' => array(
				'nl' => array( 'wagens' => 'scooters', 'wagen' => 'scooter', 'Wagens' => 'Scooters', 'Wagen' => 'Scooter', "auto's" => 'scooters', "Auto's" => 'Scooters', 'autofinanciering' => 'financiering', 'Autofinanciering' => 'Financiering' ),
				'en' => array( 'cars' => 'scooters', 'car' => 'scooter', 'Cars' => 'Scooters', 'Car' => 'Scooter' ),
				'fr' => array( 'voitures' => 'scooters', 'Voitures' => 'Scooters' ),
				'de' => array( 'Autos' => 'Roller', 'Auto' => 'Roller' ),
				'es' => array( 'coches' => 'scooters', 'Coches' => 'Scooters' ),
			),
		);
		$maps = isset( $w[ $k ] ) ? $w[ $k ] : array();
	}
	if ( ! $maps ) {
		return $s;
	}
	$l = zeplanix_lang();
	if ( ! isset( $maps[ $l ] ) ) {
		return $s;
	}
	static $rx = array();
	if ( ! isset( $rx[ $l ] ) ) {
		$rx[ $l ] = array();
		foreach ( $maps[ $l ] as $from => $to ) {
			$rx[ $l ][ '/(?<![\\p{L}\\-])' . preg_quote( $from, '/' ) . '(?![\\p{L}\\-])/u' ] = $to;
		}
	}
	return preg_replace( array_keys( $rx[ $l ] ), array_values( $rx[ $l ] ), $s );
}

/** Taal buiten NL/EN/FR/DE/ES: teksten komen uit languages/<taal>.php (Engelse bron → vertaling). */
function zeplanix_is_xlang( $l = null ) {
	$l = null === $l ? zeplanix_lang() : $l;
	return ! in_array( $l, array( 'nl', 'en', 'fr', 'de', 'es' ), true ) && isset( zeplanix_langs_all()[ $l ] );
}

/** Woordenboek van een extra taal. */
function zeplanix_xdict( $l ) {
	static $c = array();
	if ( ! isset( $c[ $l ] ) ) {
		$f       = zeplanix_lang_path( 'languages/' . sanitize_key( $l ) . '.php' );
		$c[ $l ] = $f && file_exists( $f ) ? (array) include $f : array();
	}
	return $c[ $l ];
}

/** Engelse tekst vertalen naar de huidige extra taal. {name} = bedrijfsnaam. Onbekend = Engels. */
function zeplanix_xl( $s ) {
	$l = zeplanix_lang();
	if ( ! is_string( $s ) || '' === $s || ! zeplanix_is_xlang( $l ) ) {
		return $s;
	}
	$d = zeplanix_xdict( $l );
	if ( isset( $d[ $s ] ) ) {
		return $d[ $s ];
	}
	if ( false !== strpos( $s, "\n" ) ) {
		return implode( "\n", array_map( 'zeplanix_xl', explode( "\n", $s ) ) );
	}
	$n = function_exists( 'zeplanix_name' ) ? zeplanix_name() : '';
	if ( '' !== $n && false !== strpos( $s, $n ) ) {
		$k = str_replace( $n, '{name}', $s );
		if ( isset( $d[ $k ] ) ) {
			return str_replace( '{name}', $n, $d[ $k ] );
		}
	}
	$t = trim( $s );
	if ( $t !== $s && isset( $d[ $t ] ) ) {
		return str_replace( $t, $d[ $t ], $s );
	}
	if ( defined( 'ZEPLANIX_XL_COLLECT' ) && ZEPLANIX_XL_COLLECT ) {
		$GLOBALS['zeplanix_xl_miss'][ $s ] = 1;
	}
	return $s;
}

/** Tekst of lijst in alle talen ( array( 'nl' => …, 'en' => …, … ) ) voor de huidige taal. */
function zeplanix_xa( $by ) {
	$l = zeplanix_lang();
	if ( isset( $by[ $l ] ) ) {
		return $by[ $l ];
	}
	if ( zeplanix_is_xlang( $l ) && isset( $by['en'] ) ) {
		return is_array( $by['en'] ) ? array_map( function ( $v ) { return is_array( $v ) ? array_map( 'zeplanix_xl', $v ) : zeplanix_xl( $v ); }, $by['en'] ) : zeplanix_xl( $by['en'] );
	}
	return isset( $by['nl'] ) ? $by['nl'] : ( isset( $by['en'] ) ? $by['en'] : '' );
}

/** Hoofdtaal van de website (zonder ?lang in de link). */
function zeplanix_lang_base() {
	$b = (string) zeplanix_opt( 'taal_basis' );
	if ( '' !== $b ) {
		return zeplanix_lang_alias( $b );
	}
	return function_exists( 'zeplanix_lang_default' ) ? zeplanix_lang_default() : 'nl';
}

/** Talen die aan staan op de website (hoofdtaal altijd eerst). */
function zeplanix_langs_on() {
	/* 2.1.5: meerdere talen werken ook zonder Pro (de talen die in deze plugin zitten). Pro voegt er 10 talen aan toe. */
	$raw = (string) zeplanix_opt( 'talen' );
	if ( '' === $raw ) {
		$raw = zeplanix_lang_base() . ( '1' === zeplanix_opt( 'engels' ) ? ',en' : '' );
	}
	$on = array( zeplanix_lang_base() );
	foreach ( explode( ',', $raw ) as $l ) {
		$l = trim( $l );
		$l = '' !== $l && function_exists( 'zeplanix_lang_alias' ) ? zeplanix_lang_alias( $l ) : $l; // weggevallen taal → buurtaal
		if ( isset( zeplanix_langs_all()[ $l ] ) && ! in_array( $l, $on, true ) ) {
			$on[] = $l;
		}
	}
	return (array) apply_filters( 'zeplanix_langs_on', $on );
}

/** Keuzevakjes voor extra talen (Functies en de installatiewizard), voor alle talen die deze website kent. */
function zeplanix_talen_vakjes( $on, $base, $cls = '' ) {
	$o = '';
	foreach ( zeplanix_langs_all() as $code => $nm ) {
		if ( $code === $base ) {
			continue;
		}
		$o .= '<label class="' . esc_attr( $cls ) . '" style="display:inline-flex;gap:6px;align-items:center;white-space:nowrap"><input type="checkbox" name="talen[]" value="' . esc_attr( $code ) . '"' . checked( in_array( $code, $on, true ), true, false ) . '> ' . esc_html( $nm ) . ' <small style="opacity:.55">' . esc_html( strtoupper( $code ) ) . '</small></label>';
	}
	return $o;
}

function zeplanix_lang() {
	if ( ! empty( $GLOBALS['zeplanix_lang_force'] ) ) {
		return $GLOBALS['zeplanix_lang_force'];
	}
	static $l = null;
	if ( null !== $l ) {
		return $l;
	}
	/* 2.2.27: de taalkeuze van de bezoeker (?lang=) komt via de WordPress-query (query var), niet uit $_GET.
	   Vóór WordPress de URL heeft gelezen: de standaardtaal, zonder ze te onthouden. */
	if ( ! did_action( 'parse_request' ) ) {
		return zeplanix_lang_base();
	}
	$l = zeplanix_lang_base();
	$wp = isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) ? $GLOBALS['wp'] : null;
	$g  = ( $wp && isset( $wp->query_vars['lang'] ) && is_scalar( $wp->query_vars['lang'] ) ) ? sanitize_key( (string) $wp->query_vars['lang'] ) : '';
	if ( '' !== $g && in_array( $g, zeplanix_langs_on(), true ) ) {
		$l = $g;
	}
	return $l;
}

/* 2.2.27: ?lang= als query var registreren (Polylang/WPML gebruiken dezelfde naam; dubbel registreren is onschadelijk). */
add_filter( 'query_vars', function ( $vars ) {
	if ( ! in_array( 'lang', $vars, true ) ) {
		$vars[] = 'lang';
	}
	return $vars;
} );

function zeplanix_is_en() {
	return 'en' === zeplanix_lang();
}

/** Link in de huidige (of opgegeven) taal. */
function zeplanix_lang_url( $url, $lang = null ) {
	$lang = $lang ? $lang : zeplanix_lang();
	$url  = remove_query_arg( 'lang', $url );
	return zeplanix_lang_base() === $lang ? $url : add_query_arg( 'lang', $lang, $url );
}

/** Taalknoppen (NL · FR · EN · DE) voor de huidige pagina; bij meer dan 5 talen een keuzelijst. */
function zeplanix_lang_switch( $url ) {
	$on = zeplanix_langs_on();
	if ( count( $on ) < 2 ) {
		return '';
	}
	if ( count( $on ) > 5 ) {
		$all = zeplanix_langs_all();
		$h   = '<label class="zeplanix-lang is-select"><span class="screen-reader-text">Language</span>' . zeplanix_icon( 'globe' ) . '<select data-zeplanix-golink aria-label="Language">';
		foreach ( $on as $l ) {
			$h .= '<option value="' . esc_url( zeplanix_lang_url( $url, $l ) ) . '"' . selected( zeplanix_lang(), $l, false ) . ' lang="' . esc_attr( $l ) . '">' . esc_html( strtoupper( $l ) . ' · ' . $all[ $l ] ) . '</option>';
		}
		return $h . '</select></label>';
	}
	$h = '<div class="zeplanix-lang" role="group" aria-label="' . esc_attr( zeplanix_l( 'Taal', 'Language', 'Langue', 'Sprache', 'Idioma' ) ) . '">';
	foreach ( $on as $l ) {
		$h .= '<a href="' . esc_url( zeplanix_lang_url( $url, $l ) ) . '" class="' . ( zeplanix_lang() === $l ? 'on' : '' ) . '" hreflang="' . esc_attr( zeplanix_lang_tag( $l ) ) . '" lang="' . esc_attr( zeplanix_lang_tag( $l ) ) . '">' . esc_html( strtoupper( $l ) ) . '</a>';
	}
	return $h . '</div>';
}

/* <html lang="…" dir="…"> volgt de taal van de bezoeker (Arabisch van rechts naar links). */
add_filter( 'language_attributes', function ( $out ) {
	if ( is_admin() ) {
		return $out;
	}
	$l   = zeplanix_lang();
	$out = preg_replace( '/\s*lang="[^"]*"/', '', $out );
	$out = preg_replace( '/\s*dir="[^"]*"/', '', $out );
	return trim( $out . ' lang="' . esc_attr( zeplanix_lang_tag( $l ) ) . '"' . ( 'ar' === $l ? ' dir="rtl"' : '' ) );
} );

function zeplanix_t( $key ) {
	static $s = null;
	if ( null === $s ) {
		$s = array(
			'home'          => array( 'Home', 'Home' ),
			'aanbod'        => array( 'Aanbod', 'Inventory' ),
			'te-koop'       => array( 'Te koop', 'For sale' ),
			'gereserveerd'  => array( 'Gereserveerd', 'Reserved' ),
			'verkocht'      => array( 'Verkocht', 'Sold' ),
			'op_aanvraag'   => array( 'Prijs op aanvraag', 'Price on request' ),
			'incl'          => array( 'Incl. garantie & dealerfactuur', 'Incl. warranty & dealer invoice' ),
			'aftrekbaar'    => array( 'BTW aftrekbaar', 'VAT deductible' ),
			'excl'          => array( 'Excl. BTW', 'Excl. VAT' ),
			'verkocht_sub'  => array( 'Zoekt u een gelijkaardige wagen? Wij zoeken graag mee.', 'Looking for a similar car? We are happy to help you find one.' ),
			'wa_cta'        => array( 'Interesse? WhatsApp ons', 'Interested? WhatsApp us' ),
			'wa_zoek'       => array( 'Zoek een gelijkaardige wagen', 'Find a similar car' ),
			'bellen'        => array( 'Bellen', 'Call' ),
			'proefrit'      => array( 'Proefrit aanvragen', 'Book a test drive' ),
			'garantie_def'  => array( '12 tot 24 maanden garantie', '12 to 24 months warranty' ),
			'factuur'       => array( 'Officiële dealerfactuur', 'Official dealer invoice' ),
			'carpass'       => array( 'Car-Pass', 'Car-Pass' ),
			'carpass_zie'   => array( 'bekijk het rapport', 'view the report' ),
			'carpass_def'   => array( 'Car-Pass bij elke wagen', 'Car-Pass with every car' ),
			'specs'         => array( 'Specificaties', 'Specifications' ),
			'opties'        => array( 'Opties & uitrusting', 'Options & equipment' ),
			'n_opties'      => array( '%d opties', '%d options' ),
			'toon_alle'     => array( 'Toon alle %d opties', 'Show all %d options' ),
			'toon_minder'   => array( 'Toon minder', 'Show less' ),
			'zoek_optie'    => array( 'Zoek een optie…', 'Search an option…' ),
			'highlights'    => array( 'Troeven', 'Highlights' ),
			'beschrijving'  => array( 'Beschrijving', 'Description' ),
			'lees_meer'     => array( 'Lees meer', 'Read more' ),
			'lees_minder'   => array( 'Lees minder', 'Read less' ),
			'belofte'       => array( 'Onze belofte', 'Our promise' ),
			'bekijk_ook'    => array( 'Bekijk ook', 'You may also like' ),
			'bekijk'        => array( 'Bekijk', 'View' ),
			'fotos'         => array( "Alle foto's", 'All photos' ),
			'video'         => array( 'Video', 'Video' ),
			'delen'         => array( 'Delen', 'Share' ),
			'gekopieerd'    => array( 'Link gekopieerd', 'Link copied' ),
			'sluiten'       => array( 'Sluiten', 'Close' ),
			'vorige'        => array( 'Vorige foto', 'Previous photo' ),
			'volgende'      => array( 'Volgende foto', 'Next photo' ),
			'zoom'          => array( 'Dubbelklik om in te zoomen', 'Double-click to zoom' ),
			'pk'            => array( 'pk', 'hp' ),
			/* proefrit */
			'pr_titel'      => array( 'Proefrit aanvragen', 'Book a test drive' ),
			'pr_sub'        => array( 'Kies een dag en een tijdstip. Wij bevestigen uw afspraak zo snel mogelijk.', 'Choose a day and time. We will confirm your appointment as soon as possible.' ),
			'pr_naam'       => array( 'Naam', 'Name' ),
			'pr_tel'        => array( 'Telefoon', 'Phone' ),
			'pr_mail'       => array( 'E-mail', 'Email' ),
			'pr_dag'        => array( 'Dag', 'Day' ),
			'pr_uur'        => array( 'Tijdstip', 'Time' ),
			'pr_bericht'    => array( 'Opmerking (optioneel)', 'Message (optional)' ),
			'pr_inruil'     => array( 'Ik heb een wagen om in te ruilen', 'I have a car to trade in' ),
			'pr_verstuur'   => array( 'Afspraak aanvragen', 'Request appointment' ),
			'pr_of'         => array( 'of liever via WhatsApp', 'or via WhatsApp' ),
			'pr_ok'         => array( 'Bedankt! Uw aanvraag is goed ontvangen. Wij bevestigen uw afspraak zo snel mogelijk.', 'Thank you! Your request has been received. We will confirm your appointment shortly.' ),
			'pr_fout'       => array( 'Er ging iets mis. Probeer opnieuw of stuur ons een WhatsApp.', 'Something went wrong. Please try again or send us a WhatsApp.' ),
			'pr_kies'       => array( 'Kies eerst een dag', 'Choose a day first' ),
			'pr_kies_uur'   => array( 'Kies nog een tijdstip', 'Now choose a time' ), // 2.2.6
			'pr_afspraak'   => array( 'Steeds op afspraak', 'By appointment only' ),
			/* aanbod */
			'ons_aanbod'    => array( 'Ons aanbod', 'Our inventory' ),
			'aanbod_sub'    => array( 'Zorgvuldig geselecteerde premium wagens, met garantie, dealerfactuur en Car-Pass.', 'Carefully selected premium cars, with warranty, dealer invoice and Car-Pass.' ),
			'n_wagens'      => array( '%d wagens', '%d cars' ),
			'zoeken'        => array( 'Zoek op merk, model of optie', 'Search by make, model or option' ),
			'alle_merken'   => array( 'Alle merken', 'All makes' ),
			'brandstof_all' => array( 'Alle brandstoffen', 'All fuels' ),
			'trans_all'     => array( 'Alle transmissies', 'All transmissions' ),
			'carr_all'      => array( 'Alle carrosserieën', 'All body types' ),
			'max_prijs'     => array( 'Max. prijs', 'Max. price' ),
			'min_jaar'      => array( 'Vanaf bouwjaar', 'From year' ),
			'max_km'        => array( 'Max. km', 'Max. km' ),
			'sorteer'       => array( 'Sorteren', 'Sort' ),
			's_nieuw'       => array( 'Nieuwste eerst', 'Newest first' ),
			's_prijs_l'     => array( 'Prijs: laag naar hoog', 'Price: low to high' ),
			's_prijs_h'     => array( 'Prijs: hoog naar laag', 'Price: high to low' ),
			's_km'          => array( 'Kilometerstand: laagste', 'Mileage: lowest' ),
			's_jaar'        => array( 'Bouwjaar: nieuwste', 'Year: newest' ),
			'wissen'        => array( 'Filters wissen', 'Clear filters' ),
			'filters'       => array( 'Filters', 'Filters' ),
			'toon'          => array( 'Toon %d wagens', 'Show %d cars' ),
			'nieuw_binnen'  => array( 'Nieuw binnen', 'Just arrived' ),
			'geen'          => array( 'Geen wagens gevonden met deze filters.', 'No cars match these filters.' ),
			'geen_sub'      => array( 'Laat ons weten wat u zoekt, wij zoeken mee in ons netwerk.', 'Tell us what you are looking for, we will search our network.' ),
			'zoekopdracht'  => array( 'Zoekopdracht doorgeven', 'Send your search request' ),
			'verkochte'     => array( 'Recent verkocht', 'Recently sold' ),
			'volledig'      => array( 'Bekijk volledig aanbod', 'View full inventory' ),
			'nieuw_binnen'  => array( 'Nieuw binnen', 'Just arrived' ),
		);
	}
	if ( ! isset( $s[ $key ] ) ) {
		return $key;
	}
	if ( 'carpass' === $key || 'carpass_def' === $key || 'aanbod_sub' === $key ) { // Car-Pass → rapport van het land (NAP, Histovec …)
		return zeplanix_rapport_txt( zeplanix_t_raw( $s, $key ) );
	}
	$l = zeplanix_lang();
	if ( 'nl' === $l ) {
		return zeplanix_nl_nl( zeplanix_vnoun( $s[ $key ][0] ) );
	}
	if ( zeplanix_is_xlang( $l ) ) {
		return zeplanix_xl( $s[ $key ][1] );
	}
	if ( 'en' !== $l ) {
		$x = zeplanix_t_extra( $l );
		if ( isset( $x[ $key ] ) ) {
			return zeplanix_vnoun( $x[ $key ] );
		}
	}
	return zeplanix_vnoun( $s[ $key ][1] );
}

/** Vertaling zonder extra bewerking (voor zeplanix_t). */
function zeplanix_t_raw( $s, $key ) {
	$l = zeplanix_lang();
	if ( 'nl' === $l ) {
		return zeplanix_nl_nl( $s[ $key ][0] );
	}
	if ( zeplanix_is_xlang( $l ) ) {
		return zeplanix_xl( $s[ $key ][1] );
	}
	if ( 'en' !== $l ) {
		$x = zeplanix_t_extra( $l );
		if ( isset( $x[ $key ] ) ) {
			return $x[ $key ];
		}
	}
	return $s[ $key ][1];
}

function zeplanix_e( $key ) {
	echo esc_html( zeplanix_t( $key ) );
}

/** Label van een veld in de juiste taal. Bij vermogen zonder "(kW)": de waarde toont de eenheid al. */
function zeplanix_label( $key ) {
	$lb = zeplanix_label_inner( $key );
	return in_array( $key, array( 'vermogen', 'lengte', 'breedte_m', 'laadvolume', 'laadvermogen' ), true ) ? preg_replace( '/\s*\(.*\)$/', '', $lb ) : $lb;
}

function zeplanix_label_inner( $key ) {
	$f = zeplanix_fields();
	if ( ! isset( $f[ $key ] ) ) {
		return $key;
	}
	$l = zeplanix_lang();
	if ( 'nl' === $l ) {
		return preg_replace( '/\s*\(.*\)$/', '', $f[ $key ][0] );
	}
	if ( zeplanix_is_xlang( $l ) ) {
		return zeplanix_xl( preg_replace( '/\s*\(.*\)$/', '', $f[ $key ][1] ) );
	}
	if ( 'en' !== $l && zeplanix_label_extra( $l, $key ) ) {
		return zeplanix_label_extra( $l, $key );
	}
	// 1.42.4: Engelse labels hebben '(€)'; toon de munt van de site (bv. '$' in de VS).
	return function_exists( 'zeplanix_valuta_sym' ) ? str_replace( '€', zeplanix_valuta_sym(), $f[ $key ][1] ) : $f[ $key ][1];
}

/** Waarden en opties vertalen naar het Engels (alleen als de pagina in het Engels staat). */
function zeplanix_tr( $value ) {
	if ( 'nl' === zeplanix_lang() || '' === $value ) {
		return $value;
	}
	if ( zeplanix_is_xlang() ) {
		$GLOBALS['zeplanix_lang_force'] = 'en';
		$en                        = zeplanix_tr( $value );
		unset( $GLOBALS['zeplanix_lang_force'] );
		return zeplanix_xl( $en );
	}
	if ( 'en' !== zeplanix_lang() ) {
		$x = zeplanix_tr_extra( zeplanix_lang() );
		$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $value ) ) : strtolower( trim( $value ) );
		return isset( $x[ $k ] ) ? $x[ $k ] : (string) apply_filters( 'zeplanix_tr_onbekend', $value, zeplanix_lang() ); // 2.2.21: Pro vult aan (DeepL)
	}
	static $map = null;
	if ( null === $map ) {
		$map = array(
			'benzine' => 'Petrol', 'diesel' => 'Diesel', 'elektrisch' => 'Electric', 'hybride' => 'Hybrid', 'plug-in hybride' => 'Plug-in hybrid', 'plug-in' => 'Plug-in', 'mild hybride' => 'Mild hybrid', 'hybride (benzine/elektrisch)' => 'Hybrid (petrol/electric)', 'hybride (diesel/elektrisch)' => 'Hybrid (diesel/electric)',
			'automaat' => 'Automatic', 'handgeschakeld' => 'Manual', 'gebruikt' => 'Used', 'nieuw' => 'New', 'demo' => 'Demo',
			'vierwielaandrijving' => 'All-wheel drive', 'achterwielaandrijving' => 'Rear-wheel drive', 'voorwielaandrijving' => 'Front-wheel drive', '4x4' => 'AWD',
			'break' => 'Estate', 'cabrio' => 'Convertible', 'coupé' => 'Coupe', 'sportwagen' => 'Sports car', 'bestelwagen' => 'Van', 'sport sedan' => 'Sport sedan',
			'zwart' => 'Black', 'wit' => 'White', 'grijs' => 'Grey', 'zilver' => 'Silver', 'blauw' => 'Blue', 'rood' => 'Red', 'groen' => 'Green', 'bruin' => 'Brown', 'beige' => 'Beige', 'geel' => 'Yellow', 'oranje' => 'Orange',
			'matte zilver of grijs' => 'Matte silver/grey',
			/* opties */
			'360° camera' => '360° camera', 'achteruitrijcamera' => 'Rear-view camera', 'adaptieve lichten' => 'Adaptive lights', 'airconditioning' => 'Air conditioning', 'alarm' => 'Alarm',
			'centrale vergrendeling' => 'Central locking', 'climate control' => 'Climate control', 'dodehoekdetectie' => 'Blind spot assist', 'elektrische buitenspiegels' => 'Electric mirrors',
			'elektrische koffer' => 'Electric tailgate', 'elektrische ramen' => 'Electric windows', 'elektrische stoelverstelling' => 'Electric seats', 'lane departure warning' => 'Lane departure warning',
			'lederen bekleding' => 'Leather upholstery', 'lichtmetalen velgen' => 'Alloy wheels', 'lichtsensor' => 'Light sensor', 'metaalkleur' => 'Metallic paint', 'navigatiesysteem' => 'Navigation',
			'open dak' => 'Sunroof', 'panoramadak' => 'Panoramic roof', 'parkeerassistent' => 'Park assist', 'parkeersensoren' => 'Parking sensors', 'sportpakket' => 'Sport package', 'sportstoelen' => 'Sport seats',
			'spraakbediening' => 'Voice control', 'start-stop-systeem' => 'Start-stop system', 'startonderbreker' => 'Immobiliser', 'stoelmassage' => 'Massage seats', 'stoelventilatie' => 'Ventilated seats',
			'stuurwielverwarming' => 'Heated steering wheel', 'stoelverwarming' => 'Heated seats', 'trekhaak' => 'Tow bar', 'verkeersbordherkenning' => 'Traffic sign recognition',
			'vermoeidheidsdetectie' => 'Driver fatigue detection', 'verwarmde buitenspiegels' => 'Heated mirrors', 'regensensor' => 'Rain sensor', 'boordcomputer' => 'On-board computer',
			'luchtvering' => 'Air suspension', 'sfeerverlichting' => 'Ambient lighting', 'draadloos laden' => 'Wireless charging', 'getinte ramen' => 'Tinted windows', 'head-up display' => 'Head-up display',
			'led verlichting' => 'LED lights', 'traction-control' => 'Traction control', 'turbo-engine' => 'Turbo engine', 'airbags' => 'Airbags', 'isofix' => 'Isofix', 'keyless entry' => 'Keyless entry',
		);
	}
	if ( ! isset( $map['__soort'] ) && function_exists( 'zeplanix_soort_termen_lang' ) ) {
		$map            = $map + zeplanix_soort_termen_lang( 'en', true ); // 2.0.1: types en opties van motoren, boten, …
		$map['__soort'] = '';
	}
	$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $value ) ) : strtolower( trim( $value ) );
	return isset( $map[ $k ] ) ? $map[ $k ] : (string) apply_filters( 'zeplanix_tr_onbekend', $value, zeplanix_lang() ); // 2.2.21: Pro vult aan (DeepL)
}
