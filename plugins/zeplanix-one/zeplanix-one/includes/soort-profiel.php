<?php
/**
 * Profiel per voertuigsoort (2.0.1 / master 1.47.4).
 *
 * De assistent "Voertuig toevoegen" past zich hiermee aan de gekozen soort aan: merken, modellen, type (carrosserie),
 * brandstof, transmissie, aandrijving, opties, labels en welke velden zichtbaar zijn.
 * Waarden blijven in het Nederlands opgeslagen (zoals altijd); de vertaling gebeurt bij het tonen.
 * Filter 'zeplanix_soort_profielen' om profielen aan te passen of een eigen soort toe te voegen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Alle profielen. Sleutel = soort ('auto' voor auto's, opgeslagen als ''). */
function zeplanix_soort_profielen() {
	static $p = null;
	if ( null !== $p ) {
		return $p;
	}
	$f        = function_exists( 'zeplanix_fields' ) ? zeplanix_fields() : array();
	$auto_opt = array( 'Panoramadak', 'Head-up display', '360° camera', 'Achteruitrijcamera', 'Adaptive Cruise Control', 'Keyless entry', 'Luchtvering', 'Burmester', 'Harman Kardon', 'Bang & Olufsen', 'Stoelverwarming', 'Stoelventilatie', 'Stoelmassage', 'Stuurwielverwarming', 'Elektrische koffer', 'Trekhaak', 'Sfeerverlichting', 'Apple Carplay', 'Android Auto', 'Draadloos laden', 'Navigatiesysteem', 'LED verlichting', 'Matrix LED', 'Lederen bekleding', 'Sportpakket', 'AMG Line', 'M Sport', 'S-line', 'Dodehoekdetectie', 'Lane Keeping Assist', 'Parkeersensoren', 'Parkeerassistent', 'Getinte ramen', 'Lichtmetalen velgen', 'Elektrische stoelverstelling', 'Memory-zetels', 'Climate control', 'Verwarmde voorruit', 'Night pakket', 'Soft-close deuren' );
	$auto     = array(
		'top'         => array( 'Mercedes-Benz', 'BMW', 'Audi', 'Porsche', 'Volkswagen', 'Volvo', 'Tesla', 'Polestar', 'Land Rover' ),
		'merken'      => function_exists( 'zeplanix_brands' ) ? zeplanix_brands() : array(),
		'carrosserie' => isset( $f['carrosserie'][3] ) ? $f['carrosserie'][3] : array(),
		'brandstof'   => isset( $f['brandstof'][3] ) ? $f['brandstof'][3] : array(),
		'transmissie' => isset( $f['transmissie'][3] ) ? $f['transmissie'][3] : array(),
		'aandrijving' => isset( $f['aandrijving'][3] ) ? $f['aandrijving'][3] : array(),
		'opties'      => $auto_opt,
		'verberg'     => array(),
		'labels'      => array(),
		'ph'          => array( 'uitvoering' => 'AMG Line 4MATIC', 'titel' => 'Mercedes-Benz GLC 300 e AMG Line | Pano | Burmester' ),
	);
	$geen_motor = array( 'brandstof', 'transmissie', 'aandrijving', 'vermogen', 'motorinhoud', 'batterij', 'bereik', 'co2', 'euronorm' );

	$p = array(
		'auto'      => $auto,
		'motor'     => array(
			'top'         => array( 'BMW', 'Ducati', 'Harley-Davidson', 'Honda', 'Kawasaki', 'KTM', 'Triumph', 'Yamaha', 'Suzuki' ),
			'merken'      => array( 'Aprilia', 'Benelli', 'Beta', 'Bimota', 'BMW', 'Brixton', 'CFMoto', 'Ducati', 'Energica', 'Fantic', 'GasGas', 'Harley-Davidson', 'Honda', 'Husqvarna', 'Indian', 'Kawasaki', 'KTM', 'Kymco', 'LiveWire', 'Moto Guzzi', 'Moto Morini', 'MV Agusta', 'Norton', 'Piaggio', 'Royal Enfield', 'Sherco', 'Suzuki', 'SWM', 'Triumph', 'Voge', 'Yamaha', 'Zero' ),
			'carrosserie' => array( 'Naked', 'Sport', 'Sport-touring', 'Touring', 'Adventure', 'Cruiser', 'Chopper', 'Custom', 'Enduro', 'Cross', 'Supermoto', 'Scrambler', 'Café racer', 'Classic', 'Trial' ),
			'brandstof'   => array( 'Benzine', 'Elektrisch', 'Hybride' ),
			'transmissie' => array( 'Handgeschakeld', 'Automaat', 'DCT' ),
			'aandrijving' => array( 'Ketting', 'Riem', 'Cardan' ),
			'opties'      => array( 'ABS', 'Bocht-ABS', 'Tractiecontrole', 'Quickshifter', 'Cruise control', 'Rijmodi', 'Elektronische vering', 'TFT-display', 'Navigatiesysteem', 'Bluetooth', 'Keyless', 'Handvatverwarming', 'Zadelverwarming', 'Zijkoffers', 'Topkoffer', 'Tanktas', 'Windscherm', 'Valbeugels', 'Sportuitlaat', 'LED verlichting', 'Bochtverlichting', 'Bandenspanningscontrole', 'USB-aansluiting', 'Hoofdstandaard', 'Alarm', 'A2-geschikt (35 kW)', 'Verlaagd zadel' ),
			'verberg'     => array( 'deuren', 'zitplaatsen', 'interieur' ),
			'labels'      => array( 'carrosserie' => 'Type', 'aandrijving' => 'Eindaandrijving' ),
			'ph'          => array( 'uitvoering' => 'Adventure, Rally, SP', 'titel' => 'BMW R 1300 GS Adventure' ),
		),
		'scooter'   => array(
			'top'         => array( 'Vespa', 'Piaggio', 'Kymco', 'SYM', 'Yamaha', 'Honda', 'Peugeot', 'NIU', 'Silence' ),
			'merken'      => array( 'Aprilia', 'Askoll', 'BMW', 'Gilera', 'Honda', 'Kymco', 'Mash', 'NIU', 'Peugeot', 'Piaggio', 'Segway', 'Silence', 'Super Soco', 'Suzuki', 'SYM', 'Vespa', 'Yadea', 'Yamaha' ),
			'carrosserie' => array( 'Klasse A (25 km/u)', 'Klasse B (45 km/u)', '125 cc', 'Maxi-scooter', 'Driewieler' ),
			'brandstof'   => array( 'Benzine', 'Elektrisch' ),
			'transmissie' => array( 'Automaat', 'Handgeschakeld' ),
			'aandrijving' => array(),
			'opties'      => array( 'ABS', 'Topkoffer', 'Windscherm', 'Alarm', 'Keyless', 'Bluetooth', 'USB-aansluiting', 'LED verlichting', 'Handvatverwarming', 'Beenkleed', 'Uitneembare batterij', 'Snellader', 'Opbergruimte onder zadel' ),
			'verberg'     => array( 'aandrijving', 'deuren', 'zitplaatsen', 'interieur', 'co2' ),
			'labels'      => array( 'carrosserie' => 'Type' ),
			'ph'          => array( 'uitvoering' => 'Primavera 50, GTS 300', 'titel' => 'Vespa GTS 300 Super Sport' ),
		),
		'bestel'    => array(
			'top'         => array( 'Mercedes-Benz', 'Volkswagen', 'Ford', 'Renault', 'Peugeot', 'Citroën', 'Fiat', 'Opel', 'Iveco' ),
			'merken'      => array( 'Citroën', 'Dacia', 'Farizon', 'Fiat', 'Ford', 'Hyundai', 'Isuzu', 'Iveco', 'Kia', 'MAN', 'Maxus', 'Mercedes-Benz', 'Mitsubishi', 'Nissan', 'Opel', 'Peugeot', 'Renault', 'Toyota', 'Volkswagen' ),
			'carrosserie' => array( 'Gesloten bestelwagen', 'Dubbele cabine', 'Pick-up', 'Open laadbak', 'Kipper', 'Bakwagen', 'Koelwagen', 'Chassis-cabine', 'Minibus' ),
			'brandstof'   => array( 'Diesel', 'Benzine', 'Elektrisch', 'Hybride', 'Plug-in hybride', 'CNG', 'LPG' ),
			'transmissie' => array( 'Handgeschakeld', 'Automaat' ),
			'aandrijving' => array( 'Voorwielaandrijving', 'Achterwielaandrijving', 'Vierwielaandrijving' ),
			'opties'      => array( 'Trekhaak', 'Airconditioning', 'Cruise control', 'Achteruitrijcamera', 'Parkeersensoren', 'Navigatiesysteem', 'Apple Carplay', 'Android Auto', 'Bluetooth', 'Bijrijdersbank (2 plaatsen)', 'Scheidingswand', 'Schuifdeur links', 'Schuifdeur rechts', 'Dubbele achterdeuren', 'Laadruimtebetimmering', 'Imperiaal', 'Laadklep', 'Standverwarming', 'Hoog dak', 'Lang chassis' ),
			'verberg'     => array(),
			'labels'      => array(),
			'ph'          => array( 'uitvoering' => 'L2H2 Trend', 'titel' => 'Ford Transit Custom L2H1 Trend' ),
		),
		'vracht'    => array(
			'top'         => array( 'DAF', 'Scania', 'Volvo', 'Mercedes-Benz', 'MAN', 'Iveco', 'Renault Trucks' ),
			'merken'      => array( 'DAF', 'Ford Trucks', 'Isuzu', 'Iveco', 'MAN', 'Mercedes-Benz', 'Mitsubishi Fuso', 'Renault Trucks', 'Scania', 'Tesla', 'Volvo' ),
			'carrosserie' => array( 'Trekker', 'Bakwagen', 'Huifwagen', 'Kipper', 'Koelwagen', 'Containerwagen', 'Kraanwagen', 'Tankwagen', 'Betonmixer', 'Takelwagen' ),
			'brandstof'   => array( 'Diesel', 'Elektrisch', 'LNG', 'CNG', 'HVO', 'Waterstof' ),
			'transmissie' => array( 'Automaat', 'Handgeschakeld' ),
			'aandrijving' => array( '4x2', '4x4', '6x2', '6x4', '6x6', '8x4' ),
			'opties'      => array( 'Retarder', 'Slaapcabine', 'Standairco', 'Standverwarming', 'Koelkast', 'Airconditioning', 'Adaptive Cruise Control', 'Lane Keeping Assist', 'Navigatiesysteem', 'Laadklep', 'Kraan', 'Luchtvering', 'Aftakas (PTO)', 'Digitale tachograaf', 'ADR-uitrusting', 'Hydraulische installatie', 'Lichtmetalen velgen', 'Achteruitrijcamera' ),
			'verberg'     => array( 'deuren', 'bereik' ),
			'labels'      => array( 'carrosserie' => 'Type', 'aandrijving' => 'Asconfiguratie' ),
			'ph'          => array( 'uitvoering' => '480 Space Cab', 'titel' => 'DAF XG 480 FT Space Cab' ),
		),
		'camper'    => array(
			'top'         => array( 'Hymer', 'Knaus', 'Adria', 'Bürstner', 'Dethleffs', 'Carado', 'Pössl', 'Volkswagen', 'Westfalia' ),
			'merken'      => array( 'Adria', 'Benimar', 'Bürstner', 'Carado', 'Carthago', 'Challenger', 'Chausson', 'Concorde', 'Dethleffs', 'Etrusco', 'Fiat', 'Font Vendôme', 'Ford', 'Frankia', 'Hobby', 'Hymer', 'Itineo', 'Knaus', 'Laika', 'LMC', 'Malibu', 'McLouis', 'Mercedes-Benz', 'Morelo', 'Niesmann+Bischoff', 'Pilote', 'Pössl', 'Rapido', 'Roller Team', 'Sunlight', 'Volkswagen', 'Weinsberg', 'Westfalia' ),
			'carrosserie' => array( 'Integraal', 'Halfintegraal', 'Alkoof', 'Buscamper', 'Compacte camper' ),
			'brandstof'   => array( 'Diesel', 'Benzine', 'Elektrisch', 'Hybride' ),
			'transmissie' => array( 'Handgeschakeld', 'Automaat' ),
			'aandrijving' => array( 'Voorwielaandrijving', 'Achterwielaandrijving', 'Vierwielaandrijving' ),
			'opties'      => array( 'Luifel', 'Fietsenrek', 'Zonnepaneel', 'Omvormer', 'Lithiumaccu', 'Airconditioning', 'Woonruimte-airco', 'Standverwarming', 'Truma-verwarming', 'Douche', 'Toilet', 'Koelkast', 'Vast bed', 'Hefbed', 'Queensbed', 'Satelliet-tv', 'Garage', 'Levelsysteem', 'Achteruitrijcamera', 'Cruise control', 'Trekhaak', 'Navigatiesysteem' ),
			'verberg'     => array(),
			'labels'      => array( 'carrosserie' => 'Type' ),
			'ph'          => array( 'uitvoering' => 'B-Klasse MasterLine T 780', 'titel' => 'Hymer B-Klasse MasterLine T 780' ),
		),
		'caravan'   => array(
			'top'         => array( 'Hobby', 'Knaus', 'Adria', 'Fendt', 'Tabbert', 'Dethleffs', 'Bürstner', 'Weinsberg', 'LMC' ),
			'merken'      => array( 'Adria', 'Bürstner', 'Caravelair', 'Dethleffs', 'Eriba', 'Fendt', 'Hobby', 'Kabe', 'Kip', 'Knaus', 'LMC', 'Polar', 'Sprite', 'Sterckeman', 'Sun Living', 'Swift', 'T@B', 'Tabbert', 'Weinsberg' ),
			'carrosserie' => array( 'Toercaravan', 'Vouwwagen', 'Stacaravan', 'Teardrop' ),
			'brandstof'   => array(),
			'transmissie' => array(),
			'aandrijving' => array(),
			'opties'      => array( 'Mover', 'Voortent', 'Luifel', 'Fietsenrek', 'Airconditioning', 'Truma-verwarming', 'Boiler', 'Douche', 'Toilet', 'Koelkast', 'Vast bed', 'Stapelbed', 'Rondzit', 'Zonnepaneel', 'Dakraam', 'Stabilisatorkoppeling' ),
			'verberg'     => array_merge( $geen_motor, array( 'deuren' ) ),
			'labels'      => array( 'carrosserie' => 'Type' ),
			'ph'          => array( 'uitvoering' => '560 KMFe', 'titel' => 'Hobby De Luxe 560 KMFe' ),
		),
		'aanhanger' => array(
			'top'         => array( 'Anssems', 'Hapert', 'Humbaur', 'Ifor Williams', 'Brian James', 'Saris', 'Böckmann', 'Stema', 'Eduard' ),
			'merken'      => array( 'Anssems', 'Atec', 'Böckmann', 'Brian James', 'Debon', 'Eduard', 'Hapert', 'Henra', 'Hulco', 'Humbaur', 'Ifor Williams', 'Martz', 'Pongratz', 'Proline', 'Respo', 'Saris', 'Stema', 'Variant' ),
			'carrosserie' => array( 'Bakaanhanger', 'Plateauwagen', 'Gesloten aanhangwagen', 'Autotransporter', 'Kipper', 'Paardentrailer', 'Boottrailer', 'Machinetransporter', 'Motortrailer', 'Huifwagen' ),
			'brandstof'   => array(),
			'transmissie' => array(),
			'aandrijving' => array(),
			'opties'      => array( 'Geremd', 'Huif', 'Afdekzeil', 'Oprijplaten', 'Neuswiel', 'Lier', 'Kantelbaar', 'Reservewiel', 'Verhoogde borden', 'Hydraulisch kippen', 'Steunpoten' ),
			'verberg'     => array_merge( $geen_motor, array( 'deuren', 'zitplaatsen', 'interieur' ) ),
			'labels'      => array( 'carrosserie' => 'Type' ),
			'ph'          => array( 'uitvoering' => '251x130 cm, 750 kg', 'titel' => 'Anssems GTB 750.251x130' ),
		),
		'boot'      => array(
			'top'         => array( 'Sunseeker', 'Princess', 'Azimut', 'Riva', 'Beneteau', 'Jeanneau', 'Bavaria', 'Sea Ray', 'Quicksilver' ),
			'merken'      => array( 'Absolute', 'Axopar', 'Azimut', 'Bavaria', 'Bayliner', 'Beneteau', 'Boston Whaler', 'Dufour', 'Fairline', 'Ferretti', 'Fountaine Pajot', 'Frauscher', 'Galeon', 'Hanse', 'Jeanneau', 'Lagoon', 'Linssen', 'Nimbus', 'Pershing', 'Prestige', 'Princess', 'Quicksilver', 'Riva', 'Saxdor', 'Sea Ray', 'Sea-Doo', 'Sunseeker', 'Williams', 'Yamaha', 'Zodiac' ),
			'carrosserie' => array( 'Motorjacht', 'Zeiljacht', 'Catamaran', 'Sloep', 'Speedboot', 'RIB', 'Kajuitboot', 'Sportvisboot', 'Jetski' ),
			'brandstof'   => array( 'Diesel', 'Benzine', 'Elektrisch', 'Hybride', 'Geen motor' ),
			'transmissie' => array(),
			'aandrijving' => array( 'Binnenboordmotor', 'Buitenboordmotor', 'Hekaandrijving', 'IPS', 'Waterjet', 'Saildrive' ),
			'opties'      => array( 'Boegschroef', 'Hekschroef', 'Generator', 'Airconditioning', 'Autopilot', 'Kaartplotter', 'Radar', 'Echolood', 'VHF-radio', 'Bimini', 'Teakdek', 'Zwemplatform', 'Tender', 'Watermaker', 'Stabilisatoren', 'Ankerlier', 'Walstroom', 'Verwarming', 'Koelkast', 'Douche', 'Toilet', 'Trailer' ),
			'verberg'     => array( 'transmissie', 'inschrijving', 'deuren', 'zitplaatsen', 'bereik', 'co2', 'euronorm' ),
			'labels'      => array( 'carrosserie' => 'Type' ),
			'ph'          => array( 'uitvoering' => 'Fly, HT', 'titel' => 'Princess F50 Flybridge' ),
		),
		'landbouw'  => array(
			'top'         => array( 'John Deere', 'Fendt', 'Claas', 'New Holland', 'Case IH', 'Massey Ferguson', 'Deutz-Fahr', 'Valtra', 'Kubota' ),
			'merken'      => array( 'Amazone', 'Antonio Carraro', 'Case IH', 'Claas', 'Deutz-Fahr', 'Fendt', 'JCB', 'John Deere', 'Joskin', 'Krone', 'Kubota', 'Kuhn', 'Landini', 'Lemken', 'Manitou', 'Massey Ferguson', 'McCormick', 'Merlo', 'New Holland', 'Pöttinger', 'Same', 'Steyr', 'Valtra', 'Zetor' ),
			'carrosserie' => array( 'Tractor', 'Minitractor', 'Maaidorser', 'Hakselaar', 'Verreiker', 'Shovel', 'Werktuig', 'Landbouwaanhanger' ),
			'brandstof'   => array( 'Diesel', 'Elektrisch', 'HVO', 'Benzine' ),
			'transmissie' => array( 'Traploos (CVT)', 'Powershift', 'Handgeschakeld', 'Hydrostatisch' ),
			'aandrijving' => array( 'Vierwielaandrijving', 'Tweewielaandrijving', 'Rupsen' ),
			'opties'      => array( 'Fronthef', 'Frontaftakas', 'Voorlader', 'GPS-besturing', 'ISOBUS', 'Luchtremmen', 'Voorasvering', 'Cabinevering', 'Airconditioning', 'LED-werklampen', 'Hydraulische ventielen', 'Kruipversnelling', 'Dubbellucht', 'Trekhaak' ),
			'verberg'     => array( 'deuren', 'zitplaatsen', 'interieur', 'bereik', 'co2' ),
			'labels'      => array( 'carrosserie' => 'Type' ),
			'ph'          => array( 'uitvoering' => '6R 250', 'titel' => 'John Deere 6R 250' ),
		),
		'bouw'      => array(
			'top'         => array( 'Caterpillar', 'Komatsu', 'Volvo', 'JCB', 'Liebherr', 'Hitachi', 'Kubota', 'Takeuchi', 'Bobcat' ),
			'merken'      => array( 'Atlas', 'Avant', 'Bobcat', 'Bomag', 'Case', 'Caterpillar', 'Develon', 'Doosan', 'Genie', 'Hamm', 'Haulotte', 'Hitachi', 'Hyundai', 'JCB', 'JLG', 'Kobelco', 'Komatsu', 'Kramer', 'Kubota', 'Liebherr', 'Linde', 'Manitou', 'Mecalac', 'Sany', 'Takeuchi', 'Volvo', 'Wacker Neuson', 'Weidemann', 'XCMG', 'Yanmar' ),
			'carrosserie' => array( 'Rupsgraafmachine', 'Bandengraafmachine', 'Minigraver', 'Wiellader', 'Schranklader', 'Dumper', 'Verreiker', 'Bulldozer', 'Wals', 'Hoogwerker', 'Heftruck' ),
			'brandstof'   => array( 'Diesel', 'Elektrisch', 'HVO', 'Benzine' ),
			'transmissie' => array( 'Hydrostatisch', 'Powershift', 'Automaat', 'Handgeschakeld' ),
			'aandrijving' => array( 'Rupsen', 'Banden', 'Vierwielaandrijving' ),
			'opties'      => array( 'Snelwissel', 'Tiltrotator', 'Hamerleiding', 'Extra hydrauliek', 'Centrale smering', 'Dieplepelbak', 'Slotenbak', 'Sorteergrijper', 'Verstelgiek', 'Zwenkgiek', 'Schuifblad', 'Rubberen rupsen', 'GPS-machinebesturing', 'Overlastbeveiliging', 'Airconditioning', 'Achteruitrijcamera', 'LED-werklampen' ),
			'verberg'     => array( 'deuren', 'zitplaatsen', 'interieur', 'bereik', 'co2' ),
			'labels'      => array( 'carrosserie' => 'Type' ),
			'ph'          => array( 'uitvoering' => '320 GC', 'titel' => 'Caterpillar 320 GC' ),
		),
		'overig'    => array_merge( $auto, array( 'ph' => array( 'uitvoering' => '', 'titel' => '' ) ) ),
	);
	$p = (array) apply_filters( 'zeplanix_soort_profielen', $p );
	return $p;
}

/** Profiel van één soort ('' en onbekend = auto). */
function zeplanix_soort_profiel( $s ) {
	$all = zeplanix_soort_profielen();
	$s   = ( '' === (string) $s ) ? 'auto' : (string) $s;
	return isset( $all[ $s ] ) ? $all[ $s ] : $all['auto'];
}

/** Velden die bij deze soort niet horen (verborgen in de assistent, leeg bij opslaan). */
function zeplanix_soort_verberg( $s ) {
	$p = zeplanix_soort_profiel( $s );
	$v = isset( $p['verberg'] ) ? (array) $p['verberg'] : array();
	/* 2.0.5: velden die alleen bij bepaalde soorten horen */
	$s = '' === (string) $s ? 'auto' : (string) $s;
	if ( ! in_array( $s, array( 'camper', 'caravan' ), true ) ) {
		$v[] = 'slaapplaatsen';
	}
	if ( ! in_array( $s, array( 'bestel', 'vracht', 'aanhanger' ), true ) ) {
		$v[] = 'laadvolume';
		$v[] = 'laadvermogen';
	}
	return array_values( array_unique( $v ) );
}

/** Keuzelijst van een veld voor een soort (merk, carrosserie, brandstof, transmissie, aandrijving). */
function zeplanix_soort_lijst( $s, $key ) {
	$p = zeplanix_soort_profiel( $s );
	if ( 'merk' === $key ) {
		return isset( $p['merken'] ) ? (array) $p['merken'] : array();
	}
	return isset( $p[ $key ] ) ? (array) $p[ $key ] : array();
}

/** Modellen per soort en merk (voor de assistent). Auto en Overige gebruiken de grote automodellenlijst. */
function zeplanix_models_db_soort() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$m = array(
		'motor'    => array(
			'Aprilia'         => array( 'RS 457', 'RS 660', 'RSV4', 'Tuono 660', 'Tuono V4', 'Tuareg 660' ),
			'BMW'             => array( 'G 310 R', 'G 310 GS', 'F 800 GS', 'F 900 R', 'F 900 XR', 'F 900 GS', 'R 1250 GS', 'R 1250 GS Adventure', 'R 1250 RT', 'R 1300 GS', 'R 1300 GS Adventure', 'R 1300 R', 'R 1300 RT', 'R 18', 'R nineT', 'S 1000 R', 'S 1000 RR', 'S 1000 XR', 'M 1000 RR', 'K 1600 GT', 'CE 04' ),
			'Ducati'          => array( 'Panigale V2', 'Panigale V4', 'Streetfighter V2', 'Streetfighter V4', 'Monster', 'Multistrada V2', 'Multistrada V4', 'DesertX', 'Diavel V4', 'XDiavel', 'Hypermotard 950', 'Scrambler Icon', 'Scrambler Full Throttle', 'SuperSport 950' ),
			'Harley-Davidson' => array( 'Nightster', 'Sportster S', 'Street Bob', 'Low Rider S', 'Fat Bob', 'Fat Boy', 'Breakout', 'Heritage Classic', 'Street Glide', 'Road Glide', 'Road King', 'Pan America 1250', 'X 350', 'X 500' ),
			'Honda'           => array( 'CB125R', 'CB500 Hornet', 'CB650R', 'CB750 Hornet', 'CB1000 Hornet', 'CBR500R', 'CBR650R', 'CBR1000RR-R Fireblade', 'NC750X', 'XL750 Transalp', 'CRF1100L Africa Twin', 'NT1100', 'Rebel 500', 'Rebel 1100', 'Gold Wing', 'X-ADV', 'Forza 125', 'Forza 750' ),
			'Husqvarna'       => array( 'Svartpilen 401', 'Vitpilen 401', 'Svartpilen 801', 'Vitpilen 801', 'Norden 901', '701 Enduro', '701 Supermoto' ),
			'Indian'          => array( 'Scout', 'Scout Bobber', 'Chief', 'Chief Bobber', 'Chieftain', 'Challenger', 'Roadmaster', 'FTR' ),
			'Kawasaki'        => array( 'Z500', 'Z650', 'Z900', 'Z900RS', 'Z H2', 'Ninja 500', 'Ninja 650', 'Ninja ZX-6R', 'Ninja ZX-10R', 'Ninja 1000SX', 'Ninja H2', 'Versys 650', 'Versys 1000', 'Vulcan S', 'KLR 650' ),
			'KTM'             => array( '125 Duke', '390 Duke', '790 Duke', '990 Duke', '1390 Super Duke R', 'RC 390', '390 Adventure', '890 Adventure', '1290 Super Adventure', '1390 Super Adventure', '690 SMC R', '690 Enduro R', 'EXC' ),
			'Moto Guzzi'      => array( 'V7', 'V85 TT', 'V100 Mandello', 'Stelvio' ),
			'MV Agusta'       => array( 'Brutale', 'Dragster', 'F3', 'Superveloce', 'Turismo Veloce', 'Enduro Veloce' ),
			'Royal Enfield'   => array( 'Hunter 350', 'Classic 350', 'Bullet 350', 'Meteor 350', 'Himalayan', 'Interceptor 650', 'Continental GT 650', 'Super Meteor 650', 'Shotgun 650' ),
			'Suzuki'          => array( 'GSX-8S', 'GSX-8R', 'GSX-S1000', 'GSX-S1000GT', 'GSX-R1000', 'Hayabusa', 'SV650', 'V-Strom 650', 'V-Strom 800DE', 'V-Strom 1050', 'Katana', 'Burgman 400' ),
			'Triumph'         => array( 'Speed 400', 'Scrambler 400 X', 'Trident 660', 'Tiger Sport 660', 'Street Triple', 'Speed Triple 1200', 'Tiger 900', 'Tiger 1200', 'Bonneville T100', 'Bonneville T120', 'Speed Twin', 'Thruxton RS', 'Scrambler 1200', 'Rocket 3', 'Daytona 660' ),
			'Yamaha'          => array( 'MT-03', 'MT-07', 'MT-09', 'MT-10', 'R3', 'R7', 'R1', 'XSR700', 'XSR900', 'Tracer 7', 'Tracer 9', 'Ténéré 700', 'Niken', 'TMAX', 'XMAX' ),
			'Zero'            => array( 'S', 'SR', 'SR/F', 'SR/S', 'DS', 'DSR/X', 'FX' ),
		),
		'scooter'  => array(
			'Vespa'   => array( 'Primavera 50', 'Primavera 125', 'Sprint 50', 'Sprint 125', 'GTS 125', 'GTS 300', 'GTV 300', 'Elettrica' ),
			'Piaggio' => array( 'Zip', 'Liberty 50', 'Liberty 125', 'Medley 125', 'Beverly 300', 'Beverly 400', 'MP3 300', 'MP3 530', '1' ),
			'Kymco'   => array( 'Agility 50', 'Agility 125', 'Like 125', 'People S 125', 'X-Town 125', 'DTX 360', 'AK 550' ),
			'SYM'     => array( 'Fiddle', 'Mio', 'Symphony', 'Jet 14', 'ADX 125', 'Cruisym 300', 'Joymax Z+', 'Maxsym TL 508' ),
			'Yamaha'  => array( 'Neo\'s', 'D\'elight 125', 'NMAX 125', 'XMAX 125', 'XMAX 300', 'TMAX' ),
			'Honda'   => array( 'Vision 110', 'SH125i', 'SH350i', 'PCX 125', 'Forza 125', 'Forza 350', 'ADV350', 'X-ADV' ),
			'Peugeot' => array( 'Kisbee', 'Streetzone', 'Django', 'Tweet', 'Pulsion', 'Metropolis', 'e-Streetzone' ),
			'NIU'     => array( 'NQi', 'MQi+', 'UQi', 'MQi GT', 'NQi GT' ),
			'Silence' => array( 'S01', 'S02', 'S01+' ),
		),
		'bestel'   => array(
			'Mercedes-Benz' => array( 'Citan', 'Vito', 'eVito', 'Sprinter', 'eSprinter' ),
			'Volkswagen'    => array( 'Caddy Cargo', 'Transporter', 'Crafter', 'ID. Buzz Cargo', 'Amarok' ),
			'Ford'          => array( 'Transit Courier', 'Transit Connect', 'Transit Custom', 'E-Transit Custom', 'Transit', 'E-Transit', 'Ranger' ),
			'Renault'       => array( 'Kangoo Van', 'Trafic', 'Master', 'E-Tech Master' ),
			'Peugeot'       => array( 'Partner', 'Expert', 'Boxer' ),
			'Citroën'       => array( 'Berlingo Van', 'Jumpy', 'Jumper' ),
			'Fiat'          => array( 'Doblò', 'Scudo', 'Ducato', 'E-Ducato' ),
			'Opel'          => array( 'Combo', 'Vivaro', 'Movano' ),
			'Iveco'         => array( 'Daily', 'eDaily' ),
			'Toyota'        => array( 'Proace City', 'Proace', 'Proace Max', 'Hilux' ),
			'Nissan'        => array( 'Townstar', 'Primastar', 'Interstar', 'Navara' ),
			'MAN'           => array( 'TGE', 'eTGE' ),
		),
		'vracht'   => array(
			'DAF'            => array( 'XB', 'XD', 'XF', 'XG', 'XG+', 'CF', 'LF' ),
			'Scania'         => array( 'L-serie', 'P-serie', 'G-serie', 'R-serie', 'S-serie' ),
			'Volvo'          => array( 'FL', 'FE', 'FM', 'FMX', 'FH', 'FH16', 'FH Electric' ),
			'Mercedes-Benz'  => array( 'Atego', 'Arocs', 'Actros', 'Actros L', 'eActros', 'Econic' ),
			'MAN'            => array( 'TGL', 'TGM', 'TGS', 'TGX', 'eTGX' ),
			'Iveco'          => array( 'Eurocargo', 'S-Way', 'X-Way', 'T-Way' ),
			'Renault Trucks' => array( 'D', 'D Wide', 'C', 'K', 'T', 'T High', 'E-Tech' ),
		),
		'camper'   => array(
			'Hymer'      => array( 'B-Klasse MasterLine', 'B-Klasse ModernComfort', 'ML-T', 'Exsis', 'Free', 'Grand Canyon S' ),
			'Knaus'      => array( 'Sky TI', 'Van TI', 'Live TI', 'BoxStar', 'Sun TI' ),
			'Adria'      => array( 'Coral', 'Matrix', 'Sonic', 'Twin', 'Compact' ),
			'Bürstner'   => array( 'Lyseo', 'Ixeo', 'Elegance', 'Campeo' ),
			'Dethleffs'  => array( 'Trend', 'Just Go', 'Pulse', 'Globebus', 'Esprit' ),
			'Carado'     => array( 'T-serie', 'I-serie', 'V-serie' ),
			'Pössl'      => array( 'Summit', '2Win', 'Roadcamp', 'D-Line' ),
			'Volkswagen' => array( 'California', 'Grand California' ),
			'Westfalia'  => array( 'Club Joker', 'Columbus', 'Kepler', 'Amundsen' ),
			'Mercedes-Benz' => array( 'Marco Polo' ),
		),
		'caravan'  => array(
			'Hobby'     => array( 'De Luxe', 'Excellent', 'Prestige', 'Premium', 'Maxia', 'Beachy', 'OnTour' ),
			'Knaus'     => array( 'Sport', 'Südwind', 'Sport&Fun', 'Deseo' ),
			'Adria'     => array( 'Aviva', 'Altea', 'Adora', 'Alpina', 'Action' ),
			'Fendt'     => array( 'Bianco', 'Saphir', 'Tendenza', 'Opal', 'Diamant' ),
			'Tabbert'   => array( 'Rossini', 'Da Vinci', 'Pantera', 'Cellini', 'Puccini' ),
			'Dethleffs' => array( 'Camper', 'Nomad', 'c\'go', 'Beduin' ),
		),
		'boot'     => array(
			'Sunseeker'   => array( 'Predator', 'Manhattan', 'Superhawk', 'Ocean' ),
			'Princess'    => array( 'F-serie', 'S-serie', 'V-serie', 'Y-serie', 'X-serie' ),
			'Azimut'      => array( 'Atlantis', 'Flybridge', 'S-serie', 'Magellano', 'Grande' ),
			'Riva'        => array( 'Aquariva', 'Iseo', 'Rivamare', 'Dolceriva', '76\' Perseo' ),
			'Beneteau'    => array( 'Oceanis', 'First', 'Antares', 'Flyer', 'Gran Turismo', 'Swift Trawler' ),
			'Jeanneau'    => array( 'Sun Odyssey', 'Jeanneau Yachts', 'Merry Fisher', 'Cap Camarat', 'Leader', 'NC' ),
			'Bavaria'     => array( 'C-serie', 'Cruiser', 'SR', 'Vida' ),
			'Sea Ray'     => array( 'SPX', 'SDX', 'SLX', 'Sundancer' ),
			'Quicksilver' => array( 'Activ Open', 'Activ Cruiser', 'Activ Sundeck', 'Activ Pilothouse' ),
		),
		'landbouw' => array(
			'John Deere'      => array( '5R', '6M', '6R', '7R', '8R', '9R', 'T-serie', 'S-serie' ),
			'Fendt'           => array( '200 Vario', '300 Vario', '500 Vario', '700 Vario', '900 Vario', '1000 Vario', 'Katana' ),
			'Claas'           => array( 'Arion', 'Axion', 'Xerion', 'Lexion', 'Trion', 'Jaguar', 'Scorpion' ),
			'New Holland'     => array( 'T5', 'T6', 'T7', 'T8', 'CR', 'CX', 'FR' ),
			'Case IH'         => array( 'Farmall', 'Maxxum', 'Puma', 'Optum', 'Magnum', 'Quadtrac', 'Axial-Flow' ),
			'Massey Ferguson' => array( '5S', '6S', '7S', '8S', '9S', 'Activa' ),
			'Kubota'          => array( 'B-serie', 'L-serie', 'M-serie', 'M7' ),
		),
		'bouw'     => array(
			'Caterpillar' => array( '301.5', '302.7', '305', '308', '320', '320 GC', '330', '336', '950', '966', 'D6' ),
			'Komatsu'     => array( 'PC55MR', 'PC138US', 'PC210', 'PC290', 'WA320', 'WA380', 'D61' ),
			'Volvo'       => array( 'EC18', 'ECR25', 'ECR88', 'EC220', 'EW160', 'L60', 'L90', 'L120', 'A30G' ),
			'JCB'         => array( '3CX', '4CX', '19C-1', '86C-2', '220X', '540-140', '541-70', '419S' ),
			'Liebherr'    => array( 'A 914', 'A 918', 'R 920', 'R 930', 'L 526', 'L 550', 'TL 435' ),
			'Hitachi'     => array( 'ZX19-6', 'ZX55U-6', 'ZX85US-6', 'ZX135US-7', 'ZX210-7', 'ZW220' ),
			'Kubota'      => array( 'KX019-4', 'U27-4', 'KX057-6', 'KX080-4', 'R070' ),
			'Takeuchi'    => array( 'TB216', 'TB235-2', 'TB260', 'TB290', 'TL8' ),
			'Bobcat'      => array( 'E10z', 'E27z', 'E35z', 'E55z', 'S70', 'T590', 'TL38.70' ),
		),
	);
	$m = (array) apply_filters( 'zeplanix_models_db_soort', $m );
	return $m;
}

/**
 * Vertaling van de nieuwe termen: NL => [EN, FR, DE, ES].
 * Gebruikt door de website (zeplanix_tr) en door het beheer (zeplanix_admin_dict). Andere talen: via het Engels.
 * Termen die in elke taal gelijk zijn (Naked, Cruiser, RIB, 4x2 …) staan hier niet.
 */
function zeplanix_soort_termen() {
	return array(
		/* type / carrosserie */
		'Sport-touring' => array( 'Sport touring', 'Sport-GT', 'Sporttourer', 'Sport-turismo' ),
		'Touring' => array( 'Touring', 'Routière', 'Tourer', 'Turismo' ),
		'Adventure' => array( 'Adventure', 'Trail', 'Reiseenduro', 'Trail' ),
		'Cross' => array( 'Motocross', 'Motocross', 'Motocross', 'Motocross' ),
		'Classic' => array( 'Classic', 'Classique', 'Klassiker', 'Clásica' ),
		'Klasse A (25 km/u)' => array( 'Class A (25 km/h)', 'Classe A (25 km/h)', 'Klasse A (25 km/h)', 'Clase A (25 km/h)' ),
		'Klasse B (45 km/u)' => array( 'Class B (45 km/h)', 'Classe B (45 km/h)', 'Klasse B (45 km/h)', 'Clase B (45 km/h)' ),
		'Maxi-scooter' => array( 'Maxi scooter', 'Maxi-scooter', 'Maxi-Roller', 'Maxiscooter' ),
		'Driewieler' => array( 'Three-wheeler', 'Trois-roues', 'Dreirad', 'Triciclo' ),
		'Gesloten bestelwagen' => array( 'Panel van', 'Fourgon', 'Kastenwagen', 'Furgón' ),
		'Dubbele cabine' => array( 'Double cab', 'Double cabine', 'Doppelkabine', 'Doble cabina' ),
		'Open laadbak' => array( 'Dropside', 'Plateau à ridelles', 'Pritsche', 'Caja abierta' ),
		'Kipper' => array( 'Tipper', 'Benne', 'Kipper', 'Volquete' ),
		'Bakwagen' => array( 'Box van', 'Caisse', 'Kofferaufbau', 'Caja cerrada' ),
		'Koelwagen' => array( 'Refrigerated', 'Frigorifique', 'Kühlfahrzeug', 'Frigorífico' ),
		'Chassis-cabine' => array( 'Chassis cab', 'Châssis-cabine', 'Fahrgestell', 'Chasis cabina' ),
		'Minibus' => array( 'Minibus', 'Minibus', 'Kleinbus', 'Minibús' ),
		'Trekker' => array( 'Tractor unit', 'Tracteur', 'Sattelzugmaschine', 'Cabeza tractora' ),
		'Huifwagen' => array( 'Curtainsider', 'Bâché', 'Planenaufbau', 'Lona' ),
		'Containerwagen' => array( 'Container truck', 'Porte-conteneur', 'Containerfahrzeug', 'Portacontenedores' ),
		'Kraanwagen' => array( 'Crane truck', 'Camion-grue', 'Kranwagen', 'Camión grúa' ),
		'Tankwagen' => array( 'Tanker', 'Citerne', 'Tankwagen', 'Cisterna' ),
		'Betonmixer' => array( 'Concrete mixer', 'Toupie béton', 'Betonmischer', 'Hormigonera' ),
		'Takelwagen' => array( 'Tow truck', 'Dépanneuse', 'Abschleppwagen', 'Grúa de remolque' ),
		'Integraal' => array( 'A-class', 'Intégral', 'Integriert', 'Integral' ),
		'Halfintegraal' => array( 'Semi-integrated', 'Profilé', 'Teilintegriert', 'Perfilada' ),
		'Alkoof' => array( 'Over-cab', 'Capucine', 'Alkoven', 'Capuchina' ),
		'Buscamper' => array( 'Campervan', 'Fourgon aménagé', 'Campervan', 'Camper van' ),
		'Compacte camper' => array( 'Compact motorhome', 'Camping-car compact', 'Kompaktes Wohnmobil', 'Autocaravana compacta' ),
		'Toercaravan' => array( 'Touring caravan', 'Caravane', 'Wohnwagen', 'Caravana' ),
		'Vouwwagen' => array( 'Folding camper', 'Tente-remorque', 'Klappwohnwagen', 'Remolque tienda' ),
		'Stacaravan' => array( 'Static caravan', 'Mobil-home', 'Mobilheim', 'Mobil home' ),
		'Bakaanhanger' => array( 'Box trailer', 'Remorque à benne', 'Kastenanhänger', 'Remolque de caja' ),
		'Plateauwagen' => array( 'Flatbed trailer', 'Remorque plateau', 'Plateauanhänger', 'Remolque plataforma' ),
		'Gesloten aanhangwagen' => array( 'Enclosed trailer', 'Remorque fermée', 'Kofferanhänger', 'Remolque cerrado' ),
		'Autotransporter' => array( 'Car transporter', 'Porte-voiture', 'Autotransporter', 'Portacoches' ),
		'Paardentrailer' => array( 'Horse trailer', 'Van à chevaux', 'Pferdeanhänger', 'Remolque para caballos' ),
		'Boottrailer' => array( 'Boat trailer', 'Remorque à bateau', 'Bootsanhänger', 'Remolque para barco' ),
		'Machinetransporter' => array( 'Plant trailer', 'Porte-engins', 'Maschinentransporter', 'Portamáquinas' ),
		'Motortrailer' => array( 'Motorbike trailer', 'Remorque moto', 'Motorradanhänger', 'Remolque para motos' ),
		'Motorjacht' => array( 'Motor yacht', 'Yacht à moteur', 'Motoryacht', 'Yate a motor' ),
		'Zeiljacht' => array( 'Sailing yacht', 'Voilier', 'Segelyacht', 'Velero' ),
		'Catamaran' => array( 'Catamaran', 'Catamaran', 'Katamaran', 'Catamarán' ),
		'Sloep' => array( 'Sloop', 'Chaloupe', 'Schaluppe', 'Chalupa' ),
		'Speedboot' => array( 'Speedboat', 'Bateau rapide', 'Sportboot', 'Lancha rápida' ),
		'Kajuitboot' => array( 'Cabin cruiser', 'Cabin-cruiser', 'Kajütboot', 'Cabinada' ),
		'Sportvisboot' => array( 'Sport fishing boat', 'Bateau de pêche', 'Angelboot', 'Barco de pesca' ),
		'Jetski' => array( 'Jet ski', 'Jet-ski', 'Jetski', 'Moto de agua' ),
		'Tractor' => array( 'Tractor', 'Tracteur', 'Traktor', 'Tractor' ),
		'Minitractor' => array( 'Compact tractor', 'Micro-tracteur', 'Kompakttraktor', 'Minitractor' ),
		'Maaidorser' => array( 'Combine harvester', 'Moissonneuse-batteuse', 'Mähdrescher', 'Cosechadora' ),
		'Hakselaar' => array( 'Forage harvester', 'Ensileuse', 'Feldhäcksler', 'Picadora' ),
		'Verreiker' => array( 'Telehandler', 'Chariot télescopique', 'Teleskoplader', 'Manipulador telescópico' ),
		'Shovel' => array( 'Loader', 'Chargeuse', 'Lader', 'Pala cargadora' ),
		'Werktuig' => array( 'Implement', 'Outil', 'Anbaugerät', 'Apero' ),
		'Landbouwaanhanger' => array( 'Farm trailer', 'Remorque agricole', 'Landwirtschaftlicher Anhänger', 'Remolque agrícola' ),
		'Rupsgraafmachine' => array( 'Crawler excavator', 'Pelle sur chenilles', 'Kettenbagger', 'Excavadora de cadenas' ),
		'Bandengraafmachine' => array( 'Wheeled excavator', 'Pelle sur pneus', 'Mobilbagger', 'Excavadora de ruedas' ),
		'Minigraver' => array( 'Mini excavator', 'Mini-pelle', 'Minibagger', 'Miniexcavadora' ),
		'Wiellader' => array( 'Wheel loader', 'Chargeuse sur pneus', 'Radlader', 'Cargadora de ruedas' ),
		'Schranklader' => array( 'Skid steer', 'Chargeuse compacte', 'Kompaktlader', 'Minicargadora' ),
		'Wals' => array( 'Roller', 'Compacteur', 'Walze', 'Rodillo' ),
		'Hoogwerker' => array( 'Aerial platform', 'Nacelle', 'Hubarbeitsbühne', 'Plataforma elevadora' ),
		'Heftruck' => array( 'Forklift', 'Chariot élévateur', 'Gabelstapler', 'Carretilla elevadora' ),
		/* brandstof, transmissie, aandrijving */
		'Waterstof' => array( 'Hydrogen', 'Hydrogène', 'Wasserstoff', 'Hidrógeno' ),
		'Geen motor' => array( 'No engine', 'Sans moteur', 'Ohne Motor', 'Sin motor' ),
		'Traploos (CVT)' => array( 'Continuously variable (CVT)', 'Variation continue (CVT)', 'Stufenlos (CVT)', 'Variable continua (CVT)' ),
		'Hydrostatisch' => array( 'Hydrostatic', 'Hydrostatique', 'Hydrostatisch', 'Hidrostática' ),
		'Ketting' => array( 'Chain', 'Chaîne', 'Kette', 'Cadena' ),
		'Riem' => array( 'Belt', 'Courroie', 'Riemen', 'Correa' ),
		'Cardan' => array( 'Shaft', 'Cardan', 'Kardan', 'Cardán' ),
		'Binnenboordmotor' => array( 'Inboard', 'In-bord', 'Innenborder', 'Intraborda' ),
		'Buitenboordmotor' => array( 'Outboard', 'Hors-bord', 'Außenborder', 'Fueraborda' ),
		'Hekaandrijving' => array( 'Sterndrive', 'Z-drive', 'Z-Antrieb', 'Cola Z' ),
		'Tweewielaandrijving' => array( 'Two-wheel drive', 'Deux roues motrices', 'Zweiradantrieb', 'Tracción a dos ruedas' ),
		'Rupsen' => array( 'Tracks', 'Chenilles', 'Raupen', 'Orugas' ),
		'Banden' => array( 'Wheels', 'Pneus', 'Räder', 'Ruedas' ),
		/* opties */
		'Bocht-ABS' => array( 'Cornering ABS', 'ABS en virage', 'Kurven-ABS', 'ABS en curva' ),
		'Tractiecontrole' => array( 'Traction control', 'Contrôle de traction', 'Traktionskontrolle', 'Control de tracción' ),
		'Cruise control' => array( 'Cruise control', 'Régulateur de vitesse', 'Tempomat', 'Control de crucero' ),
		'Rijmodi' => array( 'Riding modes', 'Modes de conduite', 'Fahrmodi', 'Modos de conducción' ),
		'Elektronische vering' => array( 'Electronic suspension', 'Suspension électronique', 'Elektronisches Fahrwerk', 'Suspensión electrónica' ),
		'TFT-display' => array( 'TFT display', 'Écran TFT', 'TFT-Display', 'Pantalla TFT' ),
		'Keyless' => array( 'Keyless', 'Démarrage sans clé', 'Keyless', 'Sin llave' ),
		'Handvatverwarming' => array( 'Heated grips', 'Poignées chauffantes', 'Griffheizung', 'Puños calefactables' ),
		'Zadelverwarming' => array( 'Heated seat', 'Selle chauffante', 'Sitzheizung', 'Asiento calefactable' ),
		'Zijkoffers' => array( 'Side cases', 'Valises latérales', 'Seitenkoffer', 'Maletas laterales' ),
		'Topkoffer' => array( 'Top case', 'Top case', 'Topcase', 'Baúl' ),
		'Tanktas' => array( 'Tank bag', 'Sacoche de réservoir', 'Tankrucksack', 'Bolsa de depósito' ),
		'Windscherm' => array( 'Windscreen', 'Bulle', 'Windschild', 'Cúpula' ),
		'Valbeugels' => array( 'Crash bars', 'Pare-carters', 'Sturzbügel', 'Defensas' ),
		'Sportuitlaat' => array( 'Sport exhaust', 'Échappement sport', 'Sportauspuff', 'Escape deportivo' ),
		'Bochtverlichting' => array( 'Cornering lights', 'Éclairage en virage', 'Kurvenlicht', 'Luces de curva' ),
		'Bandenspanningscontrole' => array( 'Tyre pressure monitoring', 'Contrôle de pression des pneus', 'Reifendruckkontrolle', 'Control de presión de neumáticos' ),
		'USB-aansluiting' => array( 'USB socket', 'Prise USB', 'USB-Anschluss', 'Toma USB' ),
		'Hoofdstandaard' => array( 'Centre stand', 'Béquille centrale', 'Hauptständer', 'Caballete central' ),
		'A2-geschikt (35 kW)' => array( 'A2 compatible (35 kW)', 'Compatible A2 (35 kW)', 'A2-tauglich (35 kW)', 'Apta A2 (35 kW)' ),
		'Verlaagd zadel' => array( 'Lowered seat', 'Selle basse', 'Tiefer Sitz', 'Asiento rebajado' ),
		'Beenkleed' => array( 'Leg cover', 'Tablier', 'Beinschutzdecke', 'Cubrepiernas' ),
		'Uitneembare batterij' => array( 'Removable battery', 'Batterie amovible', 'Herausnehmbarer Akku', 'Batería extraíble' ),
		'Snellader' => array( 'Fast charger', 'Chargeur rapide', 'Schnellladegerät', 'Cargador rápido' ),
		'Opbergruimte onder zadel' => array( 'Under-seat storage', 'Coffre sous la selle', 'Helmfach', 'Hueco bajo el asiento' ),
		'Bijrijdersbank (2 plaatsen)' => array( 'Double passenger seat', 'Banquette passager 2 places', 'Doppelbeifahrersitz', 'Banco doble acompañante' ),
		'Scheidingswand' => array( 'Bulkhead', 'Cloison de séparation', 'Trennwand', 'Mampara' ),
		'Schuifdeur links' => array( 'Sliding door left', 'Porte latérale gauche', 'Schiebetür links', 'Puerta corredera izquierda' ),
		'Schuifdeur rechts' => array( 'Sliding door right', 'Porte latérale droite', 'Schiebetür rechts', 'Puerta corredera derecha' ),
		'Dubbele achterdeuren' => array( 'Twin rear doors', 'Portes arrière battantes', 'Flügeltüren hinten', 'Puertas traseras dobles' ),
		'Laadruimtebetimmering' => array( 'Load area lining', 'Habillage de la zone de chargement', 'Laderaumverkleidung', 'Revestimiento de carga' ),
		'Imperiaal' => array( 'Roof rack', 'Galerie de toit', 'Dachgepäckträger', 'Baca' ),
		'Laadklep' => array( 'Tail lift', 'Hayon élévateur', 'Ladebordwand', 'Plataforma elevadora trasera' ),
		'Standverwarming' => array( 'Parking heater', 'Chauffage stationnaire', 'Standheizung', 'Calefacción estacionaria' ),
		'Hoog dak' => array( 'High roof', 'Toit surélevé', 'Hochdach', 'Techo alto' ),
		'Lang chassis' => array( 'Long wheelbase', 'Empattement long', 'Langer Radstand', 'Batalla larga' ),
		'Retarder' => array( 'Retarder', 'Ralentisseur', 'Retarder', 'Retarder' ),
		'Slaapcabine' => array( 'Sleeper cab', 'Cabine couchette', 'Schlafkabine', 'Cabina litera' ),
		'Standairco' => array( 'Parking air conditioning', 'Climatisation de parking', 'Standklimaanlage', 'Climatización estacionaria' ),
		'Koelkast' => array( 'Fridge', 'Réfrigérateur', 'Kühlschrank', 'Nevera' ),
		'Kraan' => array( 'Crane', 'Grue', 'Ladekran', 'Grúa' ),
		'Aftakas (PTO)' => array( 'PTO', 'Prise de force', 'Nebenabtrieb', 'Toma de fuerza' ),
		'Digitale tachograaf' => array( 'Digital tachograph', 'Chronotachygraphe numérique', 'Digitaler Fahrtenschreiber', 'Tacógrafo digital' ),
		'ADR-uitrusting' => array( 'ADR equipment', 'Équipement ADR', 'ADR-Ausrüstung', 'Equipamiento ADR' ),
		'Hydraulische installatie' => array( 'Hydraulic system', 'Installation hydraulique', 'Hydraulikanlage', 'Instalación hidráulica' ),
		'Luifel' => array( 'Awning', 'Store', 'Markise', 'Toldo' ),
		'Fietsenrek' => array( 'Bike rack', 'Porte-vélos', 'Fahrradträger', 'Portabicicletas' ),
		'Zonnepaneel' => array( 'Solar panel', 'Panneau solaire', 'Solarpanel', 'Panel solar' ),
		'Omvormer' => array( 'Inverter', 'Convertisseur', 'Wechselrichter', 'Inversor' ),
		'Lithiumaccu' => array( 'Lithium battery', 'Batterie lithium', 'Lithiumbatterie', 'Batería de litio' ),
		'Woonruimte-airco' => array( 'Living area air conditioning', 'Climatisation de la cellule', 'Wohnraum-Klimaanlage', 'Aire acondicionado vivienda' ),
		'Truma-verwarming' => array( 'Truma heating', 'Chauffage Truma', 'Truma-Heizung', 'Calefacción Truma' ),
		'Douche' => array( 'Shower', 'Douche', 'Dusche', 'Ducha' ),
		'Toilet' => array( 'Toilet', 'Toilettes', 'Toilette', 'WC' ),
		'Vast bed' => array( 'Fixed bed', 'Lit fixe', 'Festbett', 'Cama fija' ),
		'Hefbed' => array( 'Drop-down bed', 'Lit pavillon', 'Hubbett', 'Cama elevable' ),
		'Queensbed' => array( 'Island bed', 'Lit central', 'Queensbett', 'Cama isla' ),
		'Satelliet-tv' => array( 'Satellite TV', 'TV satellite', 'Sat-TV', 'TV por satélite' ),
		'Garage' => array( 'Rear garage', 'Soute garage', 'Heckgarage', 'Garaje' ),
		'Levelsysteem' => array( 'Levelling system', 'Vérins de stabilisation', 'Niveauregulierung', 'Sistema de nivelación' ),
		'Mover' => array( 'Mover', 'Mover', 'Rangierhilfe', 'Mover' ),
		'Voortent' => array( 'Awning tent', 'Auvent', 'Vorzelt', 'Avance' ),
		'Boiler' => array( 'Water heater', 'Chauffe-eau', 'Boiler', 'Calentador de agua' ),
		'Stapelbed' => array( 'Bunk beds', 'Lits superposés', 'Stockbetten', 'Literas' ),
		'Rondzit' => array( 'Wraparound seating', 'Salon en U', 'Rundsitzgruppe', 'Salón en U' ),
		'Dakraam' => array( 'Roof window', 'Lanterneau', 'Dachfenster', 'Claraboya' ),
		'Stabilisatorkoppeling' => array( 'Stabiliser hitch', 'Attelage stabilisateur', 'Stabilisierungskupplung', 'Enganche estabilizador' ),
		'Geremd' => array( 'Braked', 'Freinée', 'Gebremst', 'Con freno' ),
		'Huif' => array( 'Cover', 'Bâche', 'Plane', 'Lona' ),
		'Afdekzeil' => array( 'Tarpaulin', 'Bâche plate', 'Flachplane', 'Lona plana' ),
		'Oprijplaten' => array( 'Loading ramps', 'Rampes de chargement', 'Auffahrrampen', 'Rampas' ),
		'Neuswiel' => array( 'Jockey wheel', 'Roue jockey', 'Stützrad', 'Rueda jockey' ),
		'Lier' => array( 'Winch', 'Treuil', 'Seilwinde', 'Cabrestante' ),
		'Kantelbaar' => array( 'Tilting', 'Basculante', 'Kippbar', 'Basculante' ),
		'Reservewiel' => array( 'Spare wheel', 'Roue de secours', 'Ersatzrad', 'Rueda de repuesto' ),
		'Verhoogde borden' => array( 'Raised sides', 'Ridelles rehaussées', 'Bordwanderhöhung', 'Laterales elevados' ),
		'Hydraulisch kippen' => array( 'Hydraulic tipping', 'Benne hydraulique', 'Hydraulisch kippbar', 'Volquete hidráulico' ),
		'Steunpoten' => array( 'Support legs', 'Béquilles', 'Stützen', 'Patas de apoyo' ),
		'Boegschroef' => array( 'Bow thruster', 'Propulseur d\'étrave', 'Bugstrahlruder', 'Hélice de proa' ),
		'Hekschroef' => array( 'Stern thruster', 'Propulseur arrière', 'Heckstrahlruder', 'Hélice de popa' ),
		'Generator' => array( 'Generator', 'Groupe électrogène', 'Generator', 'Generador' ),
		'Autopilot' => array( 'Autopilot', 'Pilote automatique', 'Autopilot', 'Piloto automático' ),
		'Kaartplotter' => array( 'Chartplotter', 'Traceur de cartes', 'Kartenplotter', 'Plotter' ),
		'Echolood' => array( 'Depth sounder', 'Sondeur', 'Echolot', 'Sonda' ),
		'VHF-radio' => array( 'VHF radio', 'Radio VHF', 'UKW-Funk', 'Radio VHF' ),
		'Bimini' => array( 'Bimini top', 'Bimini', 'Bimini', 'Bimini' ),
		'Teakdek' => array( 'Teak deck', 'Pont en teck', 'Teakdeck', 'Cubierta de teca' ),
		'Zwemplatform' => array( 'Swim platform', 'Plateforme de bain', 'Badeplattform', 'Plataforma de baño' ),
		'Tender' => array( 'Tender', 'Annexe', 'Beiboot', 'Auxiliar' ),
		'Watermaker' => array( 'Watermaker', 'Dessalinisateur', 'Wassermacher', 'Potabilizadora' ),
		'Stabilisatoren' => array( 'Stabilisers', 'Stabilisateurs', 'Stabilisatoren', 'Estabilizadores' ),
		'Ankerlier' => array( 'Anchor windlass', 'Guindeau', 'Ankerwinde', 'Molinete' ),
		'Walstroom' => array( 'Shore power', 'Prise de quai', 'Landstrom', 'Toma de tierra' ),
		'Verwarming' => array( 'Heating', 'Chauffage', 'Heizung', 'Calefacción' ),
		'Trailer' => array( 'Trailer', 'Remorque', 'Trailer', 'Remolque' ),
		'Fronthef' => array( 'Front linkage', 'Relevage avant', 'Fronthydraulik', 'Elevador delantero' ),
		'Frontaftakas' => array( 'Front PTO', 'Prise de force avant', 'Frontzapfwelle', 'Toma de fuerza delantera' ),
		'Voorlader' => array( 'Front loader', 'Chargeur frontal', 'Frontlader', 'Pala frontal' ),
		'GPS-besturing' => array( 'GPS steering', 'Guidage GPS', 'GPS-Lenksystem', 'Guiado GPS' ),
		'Luchtremmen' => array( 'Air brakes', 'Freinage pneumatique', 'Druckluftbremse', 'Frenos neumáticos' ),
		'Voorasvering' => array( 'Front axle suspension', 'Pont avant suspendu', 'Vorderachsfederung', 'Suspensión del eje delantero' ),
		'Cabinevering' => array( 'Cab suspension', 'Cabine suspendue', 'Kabinenfederung', 'Suspensión de cabina' ),
		'LED-werklampen' => array( 'LED work lights', 'Phares de travail LED', 'LED-Arbeitsscheinwerfer', 'Luces de trabajo LED' ),
		'Hydraulische ventielen' => array( 'Hydraulic valves', 'Distributeurs hydrauliques', 'Steuergeräte', 'Válvulas hidráulicas' ),
		'Kruipversnelling' => array( 'Creeper gear', 'Super-réducteur', 'Kriechgang', 'Superreductora' ),
		'Dubbellucht' => array( 'Dual wheels', 'Roues jumelées', 'Zwillingsbereifung', 'Ruedas gemelas' ),
		'Snelwissel' => array( 'Quick coupler', 'Attache rapide', 'Schnellwechsler', 'Enganche rápido' ),
		'Tiltrotator' => array( 'Tiltrotator', 'Tiltrotateur', 'Tiltrotator', 'Tiltrotator' ),
		'Hamerleiding' => array( 'Hammer lines', 'Circuit marteau', 'Hammerhydraulik', 'Circuito de martillo' ),
		'Extra hydrauliek' => array( 'Auxiliary hydraulics', 'Hydraulique auxiliaire', 'Zusatzhydraulik', 'Hidráulica auxiliar' ),
		'Centrale smering' => array( 'Central lubrication', 'Graissage centralisé', 'Zentralschmierung', 'Engrase centralizado' ),
		'Dieplepelbak' => array( 'Digging bucket', 'Godet de terrassement', 'Tieflöffel', 'Cazo de excavación' ),
		'Slotenbak' => array( 'Ditching bucket', 'Godet de curage', 'Grabenräumlöffel', 'Cazo de limpieza' ),
		'Sorteergrijper' => array( 'Sorting grab', 'Pince de tri', 'Sortiergreifer', 'Pinza de selección' ),
		'Verstelgiek' => array( 'Adjustable boom', 'Flèche réglable', 'Verstellausleger', 'Pluma ajustable' ),
		'Zwenkgiek' => array( 'Swing boom', 'Flèche déportée', 'Schwenkausleger', 'Pluma basculante' ),
		'Schuifblad' => array( 'Dozer blade', 'Lame niveleuse', 'Planierschild', 'Hoja dozer' ),
		'Rubberen rupsen' => array( 'Rubber tracks', 'Chenilles caoutchouc', 'Gummiketten', 'Orugas de goma' ),
		'GPS-machinebesturing' => array( 'GPS machine control', 'Guidage d\'engin GPS', 'GPS-Maschinensteuerung', 'Control de máquina GPS' ),
		'Overlastbeveiliging' => array( 'Overload protection', 'Sécurité de surcharge', 'Überlastwarnung', 'Protección contra sobrecarga' ),
		/* labels */
		'Type' => array( 'Type', 'Type', 'Typ', 'Tipo' ),
		'Eindaandrijving' => array( 'Final drive', 'Transmission finale', 'Endantrieb', 'Transmisión final' ),
		'Asconfiguratie' => array( 'Axle configuration', 'Configuration des essieux', 'Achskonfiguration', 'Configuración de ejes' ),
	);
}

/** Termen voor één taal: NL => vertaling. $lower = sleutels in kleine letters (website). */
function zeplanix_soort_termen_lang( $lang, $lower = false ) {
	static $c = array();
	$ck = $lang . ( $lower ? '1' : '0' );
	if ( isset( $c[ $ck ] ) ) {
		return $c[ $ck ];
	}
	$i   = array_search( $lang, array( 'en', 'fr', 'de', 'es' ), true );
	$i   = false === $i ? 0 : $i;
	$out = array();
	foreach ( zeplanix_soort_termen() as $nl => $t ) {
		$v = isset( $t[ $i ] ) && '' !== $t[ $i ] ? $t[ $i ] : $t[0];
		$k = $lower ? ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $nl ) : strtolower( $nl ) ) : $nl;
		$out[ $k ] = $v;
	}
	$c[ $ck ] = $out;
	return $out;
}

/** Label van een veld op de website, rekening houdend met de soort (bv. "Type" i.p.v. "Carrosserie" bij motoren). */
function zeplanix_label_soort( $key, $id ) {
	$p = zeplanix_soort_profiel( zeplanix_soort( $id ) );
	if ( empty( $p['labels'][ $key ] ) ) {
		return zeplanix_label( $key );
	}
	$nl = $p['labels'][ $key ];
	$t  = zeplanix_soort_termen();
	if ( ! isset( $t[ $nl ] ) ) {
		return $nl;
	}
	return zeplanix_l( $nl, $t[ $nl ][0], $t[ $nl ][1], $t[ $nl ][2], $t[ $nl ][3] );
}

/**
 * Naam voor de assistent: 'auto' (alleen auto's), 'een' (één andere soort) of 'meer' (meerdere soorten).
 * Geeft [modus, enkelvoud NL].
 */
function zeplanix_wiz_naam() {
	$on = array_keys( zeplanix_soorten_on() );
	if ( 1 === count( $on ) ) {
		$all = zeplanix_soorten();
		return 'auto' === $on[0] ? array( 'auto', 'Wagen' ) : array( 'een', $all[ $on[0] ][5] );
	}
	return array( 'meer', 'Voertuig' );
}

/** Tekst van de knop boven de lijst met voertuigen. */
function zeplanix_wiz_knop() {
	$wn = zeplanix_wiz_naam();
	$t  = 'auto' === $wn[0] ? '★ Wagen toevoegen (assistent)' : ( 'een' === $wn[0] ? '★ ' . $wn[1] . ' toevoegen (assistent)' : '★ Voertuig toevoegen (assistent)' );
	return function_exists( 'zeplanix_admin_tr' ) ? zeplanix_admin_tr( $t ) : $t;
}

/** Gegevens voor assets/wizard.js: modellen, merken, verborgen velden, labels en voorbeelden per soort. */
function zeplanix_wiz_data() {
	$tr     = function ( $s ) {
		return function_exists( 'zeplanix_admin_tr' ) ? zeplanix_admin_tr( $s ) : $s;
	};
	$auto   = function_exists( 'zeplanix_models_db' ) ? zeplanix_models_db() : array();
	$models = array_merge( array( 'auto' => $auto, 'overig' => $auto ), zeplanix_models_db_soort() );
	$prof   = array();
	foreach ( zeplanix_soorten() as $sk => $sd ) {
		$p   = zeplanix_soort_profiel( $sk );
		$lbl = array();
		foreach ( (array) $p['labels'] as $k => $l ) {
			$lbl[ $k ] = $tr( $l );
		}
		$ph = array();
		foreach ( (array) $p['ph'] as $k => $x ) {
			$ph[ $k ] = '' === $x ? '' : $tr( 'bv. ' . $x );
		}
		$prof[ $sk ] = array(
			'verberg' => array_values( (array) $p['verberg'] ),
			'lbl'     => (object) $lbl,
			'ph'      => (object) $ph,
			'eenheid' => isset( $sd[6] ) ? $sd[6] : 'km',
			'merken'  => array_values( (array) $p['merken'] ),
		);
	}
	return array(
		'ajax'   => admin_url( 'admin-ajax.php' ),
		'nonce'  => wp_create_nonce( 'zeplanix_upload' ),
		'models' => $models,
		'prof'   => $prof,
	);
}

/* ===================================================================== 2.2.22: één bron voor elk scherm */

/** Standaardsoort van deze zaak ('' = auto). Biedt de zaak één soort aan, of geen auto's, dan is dat de standaard. */
function zeplanix_soort_standaard() {
	$on = array_keys( zeplanix_soorten_on() );
	$s  = ( in_array( 'auto', $on, true ) && count( $on ) > 1 ) ? 'auto' : (string) reset( $on );
	$s  = (string) apply_filters( 'zeplanix_soort_standaard', $s, $on );
	return 'auto' === $s ? '' : $s;
}

/** Icoon-sleutel voor een soort, of (zonder argument) voor het hele aanbod: car, moto, truck, boat, tractor, trailer, camper. */
function zeplanix_soort_icoon( $s = null ) {
	$map = array( 'motor' => 'moto', 'scooter' => 'moto', 'bestel' => 'truck', 'vracht' => 'truck', 'boot' => 'boat', 'landbouw' => 'tractor', 'bouw' => 'tractor', 'aanhanger' => 'trailer', 'caravan' => 'camper', 'camper' => 'camper' );
	if ( null === $s ) {
		$ic = array();
		foreach ( array_keys( zeplanix_soorten_on() ) as $k ) {
			$ic[ isset( $map[ $k ] ) ? $map[ $k ] : 'car' ] = 1;
		}
		$r = 1 === count( $ic ) ? (string) key( $ic ) : 'car';
	} else {
		$s = '' === (string) $s ? 'auto' : (string) $s;
		$r = isset( $map[ $s ] ) ? $map[ $s ] : 'car';
	}
	return (string) apply_filters( 'zeplanix_soort_icoon', $r, $s );
}

/** Velden die bij deze soort weg moeten in een formulier: het profiel plus de bootvelden bij alles wat geen boot is. */
function zeplanix_soort_verberg_alles( $s ) {
	$v = zeplanix_soort_verberg( $s );
	if ( 'boot' !== (string) $s && function_exists( 'zeplanix_fields' ) ) {
		foreach ( zeplanix_fields() as $k => $f ) {
			if ( isset( $f[4] ) && 'boot' === $f[4] ) {
				$v[] = $k;
			}
		}
	}
	return array_values( array_unique( $v ) );
}

/** Label van een veld voor een soort, in de huidige taal (bv. "Type" i.p.v. "Carrosserie" bij motoren). Leeg = standaardlabel. */
function zeplanix_soort_label( $s, $key ) {
	$p = zeplanix_soort_profiel( $s );
	if ( empty( $p['labels'][ $key ] ) ) {
		return '';
	}
	$nl = $p['labels'][ $key ];
	$t  = zeplanix_soort_termen();
	return isset( $t[ $nl ] ) ? zeplanix_l( $nl, $t[ $nl ][0], $t[ $nl ][1], $t[ $nl ][2], $t[ $nl ][3] ) : $nl;
}

/**
 * Alles wat een formulier per aangeboden soort moet weten (dashboard, eigen schermen van uitbreidingen).
 * sleutel ('auto', 'motor' …) => [ verberg, labels, lijsten (merk, carrosserie, brandstof, transmissie, aandrijving), opties, icoon ]
 */
function zeplanix_soort_ui( $cur = null ) {
	$keys = array();
	foreach ( array_keys( zeplanix_soort_keuzes( $cur ) ) as $k ) {
		$keys[] = '' === (string) $k ? 'auto' : (string) $k;
	}
	$out = array();
	foreach ( $keys as $s ) {
		$p   = zeplanix_soort_profiel( $s );
		$lbl = array();
		foreach ( array_keys( (array) $p['labels'] ) as $lk ) {
			$lbl[ $lk ] = zeplanix_soort_label( $s, $lk );
		}
		$lst = array();
		foreach ( array( 'merk', 'carrosserie', 'brandstof', 'transmissie', 'aandrijving' ) as $lk ) {
			$lst[ $lk ] = array_values( zeplanix_soort_lijst( $s, $lk ) );
		}
		$out[ $s ] = array(
			'verberg' => zeplanix_soort_verberg_alles( $s ),
			'labels'  => $lbl,
			'lijsten' => $lst,
			'opties'  => array_values( (array) $p['opties'] ),
			'icoon'   => zeplanix_soort_icoon( $s ),
		);
	}
	return (array) apply_filters( 'zeplanix_soort_ui', $out, $cur );
}
