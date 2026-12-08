<?php
/**
 * Alle velden van een wagen: sleutel => [label NL, label EN, type, keuzes, groep].
 * Keuzes zijn suggesties (je kunt ook iets anders typen).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function zeplanix_fields() {
	static $f = null;
	if ( null !== $f ) {
		return $f;
	}
	$f = array(
		/* verkoop */
		'modus'       => array( 'Werkwijze', 'Mode', 'select', zeplanix_modi(), 'verkoop' ),
		'status'      => array( 'Status', 'Status', 'select', array( 'te-koop' => 'Te koop', 'gereserveerd' => 'Gereserveerd', 'verkocht' => 'Verkocht' ), 'verkoop' ),
		'prijs'       => array( 'Prijs (' . ( function_exists( 'zeplanix_valuta_sym' ) ? zeplanix_valuta_sym() : '€' ) . ')', 'Price (€)', 'number', null, 'verkoop' ),
		'oude_prijs'  => array( 'Oude prijs (€, doorstreept)', 'Old price (€)', 'number', null, 'verkoop' ),
		'btw'         => array( 'BTW', 'VAT', 'select', array( '' => 'Incl. BTW / marge', 'aftrekbaar' => 'BTW aftrekbaar', 'excl' => 'Excl. BTW' ), 'verkoop' ),
		'garantie'    => array( 'Garantie', 'Warranty', 'text', null, 'verkoop' ),
		'uitgelicht'  => array( 'Uitgelicht (bovenaan tonen)', 'Featured', 'checkbox', null, 'verkoop' ),
		'stock'       => array( 'Stocknummer (intern)', 'Stock no.', 'text', null, 'verkoop' ),
		/* intern (nooit zichtbaar voor bezoekers) */
		'vin'         => array( 'Chassisnummer (VIN)', 'VIN', 'text', null, 'ident' ),
		'kenteken'    => array( 'Kenteken / registratienummer', 'Registration', 'text', null, 'ident' ),
		/* wagen */
		'soort'       => array( 'Soort voertuig', 'Vehicle type', 'select', zeplanix_soort_keuzes(), 'wagen' ),
		'merk'        => array( 'Merk', 'Make', 'list', function_exists( 'zeplanix_brands' ) ? zeplanix_brands() : array(), 'wagen' ),
		'model'       => array( 'Model', 'Model', 'text', null, 'wagen' ),
		'uitvoering'  => array( 'Uitvoering', 'Version', 'text', null, 'wagen' ),
		'bouwjaar'    => array( 'Bouwjaar', 'Year', 'number', null, 'wagen' ),
		'inschrijving' => array( 'Eerste inschrijving', 'First registration', 'text', null, 'wagen' ),
		'km'          => array( 'Kilometerstand' . ( function_exists( 'zeplanix_mi' ) && zeplanix_mi() ? ' (mijl)' : '' ), 'Mileage', 'number', null, 'wagen' ),
		'brandstof'   => array( 'Brandstof', 'Fuel', 'list', array( 'Benzine', 'Diesel', 'Elektrisch', 'Hybride', 'Plug-in hybride', 'Mild hybride', 'LPG', 'CNG' ), 'wagen' ),
		'transmissie' => array( 'Transmissie', 'Transmission', 'list', array( 'Automaat', 'Handgeschakeld' ), 'wagen' ),
		'carrosserie' => array( 'Carrosserie', 'Body', 'list', array( 'Sedan', 'Break', 'SUV', 'Coupé', 'Cabrio', 'Hatchback', 'Shooting Brake', 'MPV', 'Sportwagen', 'Pick-up', 'Bestelwagen' ), 'wagen' ),
		'aandrijving' => array( 'Aandrijving', 'Drivetrain', 'list', array( 'Vierwielaandrijving', 'Achterwielaandrijving', 'Voorwielaandrijving' ), 'wagen' ),
		'conditie'    => array( 'Conditie', 'Condition', 'list', array( 'Gebruikt', 'Nieuw', 'Demo' ), 'wagen' ),
		/* techniek */
		'vermogen'    => array( 'Vermogen (kW)', 'Power (kW)', 'number', null, 'techniek' ),
		'motorinhoud' => array( 'Motorinhoud (cc)', 'Engine (cc)', 'number', null, 'techniek' ),
		'batterij'    => array( 'Batterij (kWh)', 'Battery (kWh)', 'number', null, 'techniek' ),
		'bereik'      => array( 'Actieradius (km)', 'Range (km)', 'number', null, 'techniek' ),
		'co2'         => array( 'CO2 (g/km)', 'CO2 (g/km)', 'number', null, 'techniek' ),
		'euronorm'    => array( 'Euronorm', 'Emission class', 'list', array( 'Euro 6d', 'Euro 6d-TEMP', 'Euro 6', 'Euro 5' ), 'techniek' ),
		'kleur'       => array( 'Kleur', 'Colour', 'text', null, 'techniek' ),
		'interieur'   => array( 'Interieur', 'Interior', 'text', null, 'techniek' ),
		'deuren'      => array( 'Deuren', 'Doors', 'number', null, 'techniek' ),
		'zitplaatsen' => array( 'Zitplaatsen', 'Seats', 'number', null, 'techniek' ),
		'slaapplaatsen' => array( 'Slaapplaatsen', 'Berths', 'number', null, 'techniek' ), // 2.0.5: camper, caravan
		'laadvolume'  => array( 'Laadvolume (m³)', 'Load volume (m³)', 'number', null, 'techniek' ), // 2.0.5: bestel, vracht, aanhangwagen
		'laadvermogen' => array( 'Laadvermogen (kg)', 'Payload (kg)', 'number', null, 'techniek' ),
		'eigenaars'   => array( 'Vorige eigenaars', 'Previous owners', 'number', null, 'techniek' ),
		'onderhoud'   => array( 'Volledige onderhoudshistoriek', 'Full service history', 'checkbox', null, 'techniek' ),
		'ongevalvrij' => array( 'Ongevalvrij', 'Accident-free', 'checkbox', null, 'techniek' ),
		'rijklaar'    => array( 'Rijklaar (gekeurd en klaar voor aflevering)', 'Ready to drive', 'checkbox', null, 'techniek' ),
		/* boot */
		'lengte'      => array( 'Lengte (m)', 'Length (m)', 'number', null, 'boot' ),
		'breedte_m'   => array( 'Breedte (m)', 'Beam (m)', 'number', null, 'boot' ),
		'uren'        => array( 'Draaiuren', 'Engine hours', 'number', null, 'boot' ),
		'motoren'     => array( 'Motoren (bv. 2 × MAN 1.400 pk)', 'Engines', 'text', null, 'boot' ),
		'gasten'      => array( 'Gasten', 'Guests', 'number', null, 'boot' ),
		'hutten'      => array( 'Hutten', 'Cabins', 'number', null, 'boot' ),
		'ligplaats'   => array( 'Ligplaats (haven)', 'Berth', 'text', null, 'boot' ),
		/* media en links */
		'carpass'     => array( 'Link historiekrapport (Car-Pass, NAP …)', 'History report link', 'url', null, 'media' ),
		'video'       => array( 'Video (YouTube-link)', 'Video (YouTube)', 'url', null, 'media' ),
	);
	$f = (array) apply_filters( 'zeplanix_fields', $f ); // Zeplanix One Pro: financiering, vestiging, stock en consignatie
	return $f;
}

/** Specificaties die op de autopagina komen, in deze volgorde, met icoon. */
function zeplanix_spec_keys() {
	return array(
		'merk' => 'car', 'model' => 'tag', 'uitvoering' => 'tag', 'bouwjaar' => 'calendar', 'inschrijving' => 'calendar', 'km' => 'gauge',
		'brandstof' => 'fuel', 'transmissie' => 'gear', 'vermogen' => 'bolt', 'motorinhoud' => 'engine', 'batterij' => 'battery',
		'bereik' => 'route', 'carrosserie' => 'car', 'aandrijving' => 'wheel', 'conditie' => 'check', 'kleur' => 'drop',
		'interieur' => 'seat', 'deuren' => 'door', 'zitplaatsen' => 'seat', 'slaapplaatsen' => 'home', 'laadvolume' => 'layers', 'laadvermogen' => 'gauge', 'eigenaars' => 'user', 'co2' => 'leaf', 'euronorm' => 'leaf',
		'lengte' => 'route', 'breedte_m' => 'route', 'uren' => 'clock', 'motoren' => 'engine', 'gasten' => 'user', 'hutten' => 'seat', 'ligplaats' => 'pin',
	);
}

/** Waarde lezen (met fallback naar de Motors-velden zolang er nog niet geïmporteerd is). */
function zeplanix_get( $id, $key ) {
	$v = get_post_meta( $id, '_zeplanix_' . $key, true );
	if ( '' !== $v && null !== $v ) {
		return is_admin() ? $v : zeplanix_clean_value( $key, $v );
	}
	return '';
}

/** Overgenomen (Motors-)waarden netjes tonen op de website. */
function zeplanix_clean_value( $key, $v ) {
	if ( ! is_string( $v ) && ! is_numeric( $v ) ) {
		return $v;
	}
	$v = trim( (string) $v );
	if ( 'brandstof' === $key ) {
		$l = strtolower( $v );
		if ( false !== strpos( $l, 'hybr' ) ) {
			if ( false !== strpos( $l, 'plug' ) ) {
				return 'Plug-in hybride';
			}
			if ( false !== strpos( $l, 'mild' ) ) {
				return 'Mild hybride';
			}
			if ( false !== strpos( $l, 'diesel' ) ) {
				return 'Hybride (diesel/elektrisch)';
			}
			if ( false !== strpos( $l, 'benz' ) ) {
				return 'Hybride (benzine/elektrisch)';
			}
			return 'Hybride';
		}
		return ucfirst( $v );
	}
	if ( 'motorinhoud' === $key && is_numeric( str_replace( array( '.', ' ' ), '', $v ) ) && (int) str_replace( array( '.', ' ' ), '', $v ) < 500 ) {
		return '';
	}
	if ( 'aandrijving' === $key && is_numeric( $v ) ) {
		return '';
	}
	return $v;
}

function zeplanix_gallery_ids( $id ) {
	$ids = get_post_meta( $id, '_zeplanix_gallery', true );
	$ids = is_array( $ids ) ? $ids : array_filter( array_map( 'absint', explode( ',', (string) $ids ) ) );
	$thumb = get_post_thumbnail_id( $id );
	if ( ! $ids && $thumb ) {
		$ids = array( $thumb );
	}
	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

function zeplanix_options_list( $id ) {
	$o = (string) get_post_meta( $id, '_zeplanix_opties', true );
	$o = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $o ) ) );
	return array_values( array_unique( $o ) );
}

function zeplanix_extra_specs( $id ) {
	$x = get_post_meta( $id, '_zeplanix_extra', true );
	$x = is_array( $x ) ? $x : array();
	if ( ! is_admin() ) {
		foreach ( $x as $l => $v ) {
			/* dubbele of onlogische regels uit de Motors-overname verbergen (bv. "Motorinhoud: 100 KW") */
			if ( preg_match( '/motorinhoud|vermogen/i', (string) $l ) && preg_match( '/kw|pk/i', (string) $v ) && zeplanix_get( $id, 'vermogen' ) ) {
				unset( $x[ $l ] );
			}
		}
	}
	return $x;
}

/** Alle gangbare automerken in Europa (voor logo's en keuzelijsten). */
function zeplanix_brands() {
	return array( 'Abarth', 'Alfa Romeo', 'Alpine', 'Aston Martin', 'Audi', 'Bentley', 'BMW', 'BYD', 'Bugatti', 'Cadillac', 'Chevrolet', 'Chrysler', 'Citroën', 'Cupra', 'Dacia', 'Dodge', 'DS', 'Ferrari', 'Fiat', 'Fisker', 'Ford', 'Genesis', 'Honda', 'Hyundai', 'Ineos', 'Infiniti', 'Jaguar', 'Jeep', 'Kia', 'Lamborghini', 'Lancia', 'Land Rover', 'Lexus', 'Lotus', 'Lucid', 'Lynk & Co', 'Maserati', 'Mazda', 'McLaren', 'Mercedes-AMG', 'Mercedes-Benz', 'MG', 'Mini', 'Mitsubishi', 'Nissan', 'Opel', 'Peugeot', 'Polestar', 'Porsche', 'Renault', 'Rolls-Royce', 'Saab', 'SEAT', 'Škoda', 'Smart', 'SsangYong', 'Subaru', 'Suzuki', 'Tesla', 'Toyota', 'Volkswagen', 'Volvo', 'XPeng', 'Zeekr' );
}

/** Is dit voertuig een boot? */
function zeplanix_is_boot( $id ) {
	return 'boot' === zeplanix_get( $id, 'soort' );
}

/** Tekst voor de afspraakknop: proefrit (auto/motor) of bezichtiging (boot). */
function zeplanix_afspraak_txt( $id, $lang_kort = true ) {
	if ( zeplanix_is_boot( $id ) || in_array( zeplanix_soort( $id ), array( 'caravan', 'aanhanger' ), true ) ) { // 2.0.1: geen proefrit met een caravan of aanhangwagen
		return $lang_kort ? zeplanix_l( 'Bezichtiging', 'Viewing', 'Visite', 'Besichtigung', 'Visita' ) : zeplanix_l( 'Bezichtiging aanvragen', 'Book a viewing', 'Demander une visite', 'Besichtigung anfragen', 'Solicitar una visita' );
	}
	return $lang_kort ? zeplanix_l( 'Proefrit', 'Test drive', 'Essai', 'Probefahrt', 'Prueba' ) : zeplanix_t( 'pr_titel' );
}

/**
 * Alle voertuigsoorten (masterplan 2027: één slim voertuigmodel).
 * sleutel => [ meervoud nl, en, fr, de, es, enkelvoud nl, meeteenheid ('km', 'uren' of '') ]
 * 'auto' wordt opgeslagen als '' (zoals vroeger). Filter 'zeplanix_soorten' voor eigen categorieën.
 */
function zeplanix_soorten() {
	return (array) apply_filters(
		'zeplanix_soorten',
		array(
			'auto'      => array( "Auto's", 'Cars', 'Voitures', 'Autos', 'Coches', 'Auto', 'km' ),
			'motor'     => array( 'Motoren', 'Motorbikes', 'Motos', 'Motorräder', 'Motos', 'Motor', 'km' ),
			'scooter'   => array( 'Scooters', 'Scooters', 'Scooters', 'Roller', 'Scooters', 'Scooter', 'km' ),
			'bestel'    => array( 'Bestelwagens', 'Vans', 'Utilitaires', 'Transporter', 'Furgonetas', 'Bestelwagen', 'km' ),
			'vracht'    => array( 'Vrachtwagens', 'Trucks', 'Camions', 'Lkw', 'Camiones', 'Vrachtwagen', 'km' ),
			'camper'    => array( 'Campers', 'Motorhomes', 'Camping-cars', 'Wohnmobile', 'Autocaravanas', 'Camper', 'km' ),
			'caravan'   => array( 'Caravans', 'Caravans', 'Caravanes', 'Wohnwagen', 'Caravanas', 'Caravan', '' ),
			'aanhanger' => array( 'Aanhangwagens', 'Trailers', 'Remorques', 'Anhänger', 'Remolques', 'Aanhangwagen', '' ),
			'boot'      => array( 'Boten en jachten', 'Boats & yachts', 'Bateaux et yachts', 'Boote & Yachten', 'Barcos y yates', 'Boot', 'uren' ),
			'landbouw'  => array( 'Landbouwvoertuigen', 'Agricultural vehicles', 'Véhicules agricoles', 'Landmaschinen', 'Vehículos agrícolas', 'Landbouwvoertuig', 'uren' ),
			'bouw'      => array( 'Bouwmachines', 'Construction machinery', 'Engins de chantier', 'Baumaschinen', 'Maquinaria de construcción', 'Bouwmachine', 'uren' ),
			'overig'    => array( 'Overige voertuigen', 'Other vehicles', 'Autres véhicules', 'Sonstige Fahrzeuge', 'Otros vehículos', 'Ander voertuig', 'km' ),
		)
	);
}

/** Soorten die deze dealer aanbiedt (installatiewizard / Instellingen). Leeg = alle. */
function zeplanix_soorten_on() {
	$all = zeplanix_soorten();
	$raw = function_exists( 'zeplanix_opt' ) ? (string) zeplanix_opt( 'soorten' ) : '';
	$on  = array();
	foreach ( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) as $k ) {
		if ( isset( $all[ $k ] ) ) {
			$on[ $k ] = $all[ $k ];
		}
	}
	return $on ? $on : $all;
}

/** Keuzelijst voor het veld Soort ('' = auto). Toont de aangeboden soorten, plus de huidige waarde. */
function zeplanix_soort_keuzes( $cur = null ) {
	$o = array();
	foreach ( zeplanix_soorten_on() as $k => $d ) {
		$o[ 'auto' === $k ? '' : $k ] = $d[5];
	}
	$all = zeplanix_soorten();
	if ( null !== $cur && '' !== $cur && ! isset( $o[ $cur ] ) && isset( $all[ $cur ] ) ) {
		$o[ $cur ] = $all[ $cur ][5];
	}
	if ( ! isset( $o[''] ) && ( null === $cur || '' === $cur ) && ! $o ) {
		$o[''] = $all['auto'][5];
	}
	return $o;
}

/** Soort als filterwaarde: auto, motor, boot, bestel … */
function zeplanix_soort( $id ) {
	$s = (string) zeplanix_get( $id, 'soort' );
	if ( '' === $s && function_exists( 'zeplanix_soort_standaard' ) ) { // 2.2.22: leeg = de standaardsoort van de zaak (motorzaak: motor, niet auto)
		$s = zeplanix_soort_standaard();
	}
	return '' !== $s && 'auto' !== $s && isset( zeplanix_soorten()[ $s ] ) ? $s : 'auto';
}

/** Naam van een soort (meervoud) in de taal van de bezoeker. */
function zeplanix_soort_naam( $s ) {
	$all = zeplanix_soorten();
	$d   = isset( $all[ $s ] ) ? $all[ $s ] : $all['auto'];
	return zeplanix_l( $d[0], $d[1], $d[2], $d[3], $d[4] );
}

/**
 * 2.2.2 – Tekst van de teller op het aanbod ("%d auto's", "%d motoren", "%d voertuigen"), volgens de soorten in de lijst.
 * Zonder lijst: de soorten die de dealer aanbiedt.
 */
function zeplanix_count_fmt( $posts = null ) {
	$types = array();
	foreach ( is_array( $posts ) ? $posts : array() as $p ) {
		$types[ zeplanix_soort( is_object( $p ) ? $p->ID : (int) $p ) ] = 1;
	}
	if ( ! $types ) {
		$types = array_fill_keys( array_keys( zeplanix_soorten_on() ), 1 );
	}
	$types = array_keys( $types );
	if ( array( 'auto' ) === $types ) {
		return zeplanix_t( 'n_wagens' );
	}
	if ( 1 === count( $types ) ) {
		$naam = zeplanix_soort_naam( $types[0] );
		$l    = zeplanix_lang();
		if ( in_array( $l, array( 'nl', 'en', 'fr', 'es' ), true ) ) {
			return '%d ' . ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $naam ) : strtolower( $naam ) );
		}
		return 'de' === $l ? '%d ' . $naam : $naam . ': %d';
	}
	return zeplanix_l( '%d voertuigen', '%d vehicles', '%d véhicules', '%d Fahrzeuge', '%d vehículos' );
}

/** Teller als tekst, met enkelvoud bij 1 (zelfde regels als fmt() in zeplanix.js). */
function zeplanix_count_txt( $fmt, $n ) {
	$s = sprintf( $fmt, (int) $n );
	if ( 1 !== (int) $n ) {
		return $s;
	}
	return (string) preg_replace( array( '/wagens\b/u', '/\bcars\b/u', "/auto's/u", '/voertuigen\b/u', '/\bvehicles\b/u', '/véhicules/u', '/Fahrzeuge\b/u', '/vehículos/u', '/motorbikes\b/u', '/\bmotoren\b/u' ), array( 'wagen', 'car', 'auto', 'voertuig', 'vehicle', 'véhicule', 'Fahrzeug', 'vehículo', 'motorbike', 'motor' ), $s );
}

/** Telt dit voertuig in draaiuren (boten, landbouw, bouw) in plaats van kilometers? */
function zeplanix_uses_hours( $id ) {
	$all = zeplanix_soorten();
	$s   = zeplanix_soort( $id );
	return isset( $all[ $s ] ) && 'uren' === $all[ $s ][6];
}

/** Heeft dit voertuig een teller (km of uren)? Caravans en aanhangwagens niet. */
function zeplanix_has_meter( $id ) {
	$all = zeplanix_soorten();
	$s   = zeplanix_soort( $id );
	return ! isset( $all[ $s ] ) || '' !== $all[ $s ][6];
}

/**
 * Werkwijze per voertuig (masterplan 2027): verkopen, verhuren, beide of tijdelijk niet beschikbaar.
 * '' = verkopen (zoals vroeger). Verhuren kan alleen met Zeplanix Rent.
 */
function zeplanix_modi() {
	$m = array( '' => 'Verkopen' );
	if ( function_exists( 'zeplanix_has_rent' ) && zeplanix_has_rent() ) {
		$m['verhuur'] = 'Verhuren';
		$m['beide']   = 'Verkopen en verhuren';
	}
	$m['pauze'] = 'Tijdelijk niet beschikbaar';
	return $m;
}

/** Werkwijze van een voertuig (zonder Rent valt verhuur terug op verkopen). */
function zeplanix_modus( $id ) {
	$m = (string) zeplanix_get( $id, 'modus' );
	if ( in_array( $m, array( 'verhuur', 'beide' ), true ) && ! ( function_exists( 'zeplanix_has_rent' ) && zeplanix_has_rent() ) ) {
		return 'verhuur' === $m ? 'pauze' : '';
	}
	return in_array( $m, array( 'verhuur', 'beide', 'pauze' ), true ) ? $m : '';
}

/** Wordt dit voertuig te koop aangeboden? */
function zeplanix_for_sale( $id ) {
	return in_array( zeplanix_modus( $id ), array( '', 'beide' ), true );
}

/** Wordt dit voertuig verhuurd? */
function zeplanix_for_rent( $id ) {
	return in_array( zeplanix_modus( $id ), array( 'verhuur', 'beide' ), true );
}
