<?php
/**
 * Zeplanix Migration Studio (1.42.0) — veilig overstappen van een andere plugin, Excel of voorraadsysteem.
 *
 * Werkwijze (masterplan 2027, hoofdstuk 9):
 *  1. bestand kiezen (CSV; met Zeplanix One Pro ook XML en JSON)  2. velden koppelen  3. proefimport: voorbeeld,
 *  dubbele voertuigen, ontbrekende gegevens  4. bevestigen  5. import in veilige porties met voortgang
 *  6. eindrapport  7. terugdraaien (Zeplanix One Pro).
 * Er wordt nooit iets verwijderd of stil overschreven: bestaande voertuigen worden overgeslagen,
 * tenzij de dealer zelf "bijwerken" of "aanvullen" kiest. Export naar CSV: zodat niemand ooit vastzit.
 * Automatisch bijwerken via een feed zit in Zeplanix One Pro.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! function_exists( 'zeplanix_csv_import_fields' ) ) {
	require_once ZEPLANIX_DIR . 'includes/csv-import.php'; // ook nodig voor de feed via WP-Cron (buiten het beheer)
}

/* ===================================================================== grenzen */

/** Wat kan deze website: formaten, rijen, bestandsgrootte en extra's. Zeplanix One Pro voegt XML, JSON, terugdraaien en de feed toe; de code daarvan zit enkel in Pro. */
function zeplanix_mig_limits() {
	return (array) apply_filters(
		'zeplanix_mig_limits',
		array(
			'formats'  => array( 'csv' ),
			'rows'     => 2000, // 2.1.5: geen kunstmatige grenzen meer in de gratis plugin (WordPress.org, regel 5)
			'bytes'    => 20 * MB_IN_BYTES,
			'merge'    => true, // "alleen lege velden aanvullen" zit in deze plugin en werkt dus ook zonder Pro
			'rollback' => false,
			'feed'     => false,
			'photos'   => 20,    // foto's per voertuig
		)
	);
}

/* ===================================================================== inlezen */

/**
 * Bestand inlezen naar een tabel: [ 'headers' => [...], 'rows' => [ [kolomnr => waarde], ... ] ].
 *
 * @return array|WP_Error
 */
function zeplanix_mig_parse( $raw, $ext ) {
	$raw = zeplanix_csv_to_utf8( (string) $raw );
	if ( '' === trim( $raw ) ) {
		return new WP_Error( 'zeplanix_mig_empty', 'Het bestand is leeg.' );
	}
	$other = apply_filters( 'zeplanix_mig_parse_ext', null, $raw, $ext ); // Zeplanix One Pro: XML en JSON
	if ( null !== $other ) {
		return $other;
	}
	return zeplanix_mig_parse_csv( $raw );
}

function zeplanix_mig_parse_csv( $raw ) {
	$raw   = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $raw );
	$delim = zeplanix_csv_delim( $raw );
	$all   = zeplanix_csv_split( $raw, $delim );
	$headers = $all ? array_shift( $all ) : null;
	if ( ! is_array( $headers ) || ! array_filter( $headers, 'strlen' ) ) {
		return new WP_Error( 'zeplanix_mig_head', 'De kolomkoppen konden niet worden gelezen. De eerste regel moet de kolomnamen bevatten.' );
	}
	$rows = array();
	foreach ( $all as $r ) {
		if ( 1 === count( $r ) && '' === trim( (string) $r[0] ) ) {
			continue;
		}
		$rows[] = array_slice( array_pad( $r, count( $headers ), '' ), 0, count( $headers ) );
	}
	return zeplanix_mig_clean_table( $headers, $rows );
}

function zeplanix_mig_clean_table( $headers, $rows ) {
	if ( count( $headers ) > 120 ) {
		return new WP_Error( 'zeplanix_mig_cols', 'Het bestand heeft meer dan 120 kolommen. Laat overbodige kolommen weg en probeer opnieuw.' );
	}
	$headers = array_map( function ( $x ) {
		return mb_substr( sanitize_text_field( (string) $x ), 0, 100 );
	}, $headers );
	foreach ( $rows as &$r ) {
		$r = array_map( function ( $c ) {
			return mb_substr( (string) $c, 0, 20000 );
		}, $r );
	}
	unset( $r );
	$rows = array_values( array_filter( $rows, function ( $r ) {
		return '' !== trim( implode( '', $r ) );
	} ) );
	if ( ! $rows ) {
		return new WP_Error( 'zeplanix_mig_norows', 'Er staan geen voertuigen in het bestand.' );
	}
	return array( 'headers' => array_values( $headers ), 'rows' => $rows );
}

/* ===================================================================== koppelen en normaliseren */

/** Velden die we kunnen vullen, in een logische volgorde voor het scherm. */
function zeplanix_mig_fields() {
	return zeplanix_csv_import_fields();
}

/** Koppeling herkennen: ook kolommen als "engine.kw" of "vehicle/make" (laatste deel telt). */
function zeplanix_mig_detect( $headers ) {
	$map = zeplanix_csv_detect_mapping( $headers );
	$short = array();
	foreach ( $headers as $i => $h ) {
		$p         = preg_split( '/[.\/:]/', (string) $h );
		$short[ $i ] = (string) end( $p );
	}
	foreach ( zeplanix_mig_fields() as $f => $def ) {
		if ( isset( $map[ $f ] ) ) {
			continue;
		}
		$aliases = array_map( 'zeplanix_csv_header_key', $def[1] );
		foreach ( $short as $i => $h ) {
			if ( in_array( zeplanix_csv_header_key( ltrim( $h, '@' ) ), $aliases, true ) && ! in_array( $i, $map, true ) ) {
				$map[ $f ] = (int) $i;
				break;
			}
		}
	}
	return $map;
}

/** Ruwe waarden van één rij volgens de koppeling. */
function zeplanix_mig_row_values( $row, $mapping ) {
	$v = array();
	foreach ( $mapping as $f => $col ) {
		$v[ $f ] = isset( $row[ $col ] ) ? trim( (string) $row[ $col ] ) : '';
	}
	return $v;
}

/** Woorden uit andere systemen en talen omzetten naar de waarden van de plugin. */
function zeplanix_mig_norm( $field, $value ) {
	$k = zeplanix_csv_header_key( $value );
	switch ( $field ) {
		case 'brandstof':
			$m = array( 'regularunleaded' => 'Benzine', 'premiumunleaded' => 'Benzine', 'unleaded' => 'Benzine', 'petrol' => 'Benzine', 'gasoline' => 'Benzine', 'gas' => 'Benzine', 'essence' => 'Benzine', 'benzin' => 'Benzine', 'benzine' => 'Benzine', 'gasolina' => 'Benzine', 'diesel' => 'Diesel', 'gasoil' => 'Diesel', 'gazole' => 'Diesel', 'electric' => 'Elektrisch', 'electrique' => 'Elektrisch', 'elektro' => 'Elektrisch', 'elektrisch' => 'Elektrisch', 'ev' => 'Elektrisch', 'bev' => 'Elektrisch', 'hybrid' => 'Hybride', 'hybride' => 'Hybride', 'hev' => 'Hybride', 'pluginhybrid' => 'Plug-in hybride', 'pluginhybride' => 'Plug-in hybride', 'phev' => 'Plug-in hybride', 'hybriderechargeable' => 'Plug-in hybride', 'mildhybrid' => 'Mild hybride', 'mildhybride' => 'Mild hybride', 'mhev' => 'Mild hybride', 'lpg' => 'LPG', 'gpl' => 'LPG', 'cng' => 'CNG' );
			return isset( $m[ $k ] ) ? $m[ $k ] : sanitize_text_field( $value );
		case 'aandrijving': // 1.44.0: Engelse, Franse en Duitse benamingen uit andere plugins
			$m = array( 'fwd' => 'Voorwielaandrijving', 'frontwheeldrive' => 'Voorwielaandrijving', 'front' => 'Voorwielaandrijving', 'traction' => 'Voorwielaandrijving', 'tractionavant' => 'Voorwielaandrijving', 'frontantrieb' => 'Voorwielaandrijving', 'voorwielaandrijving' => 'Voorwielaandrijving', 'rwd' => 'Achterwielaandrijving', 'rearwheeldrive' => 'Achterwielaandrijving', 'rear' => 'Achterwielaandrijving', 'propulsion' => 'Achterwielaandrijving', 'heckantrieb' => 'Achterwielaandrijving', 'achterwielaandrijving' => 'Achterwielaandrijving', 'awd' => 'Vierwielaandrijving', '4wd' => 'Vierwielaandrijving', '4x4' => 'Vierwielaandrijving', 'allwheeldrive' => 'Vierwielaandrijving', 'fourwheeldrive' => 'Vierwielaandrijving', 'quattro' => 'Vierwielaandrijving', 'xdrive' => 'Vierwielaandrijving', '4motion' => 'Vierwielaandrijving', 'allrad' => 'Vierwielaandrijving', 'integrale' => 'Vierwielaandrijving', 'vierwielaandrijving' => 'Vierwielaandrijving', '4fd' => 'Vierwielaandrijving', '4rd' => 'Vierwielaandrijving' );
			return isset( $m[ $k ] ) ? $m[ $k ] : sanitize_text_field( $value );
		case 'carrosserie':
			$m = array( 'estate' => 'Break', 'wagon' => 'Break', 'stationwagon' => 'Break', 'stationwagen' => 'Break', 'stationcar' => 'Break', 'familiale' => 'Break', 'tourer' => 'Break', 'sportstourer' => 'Break', 'sportbreak' => 'Break', 'sw' => 'Break', 'variant' => 'Break', 'touring' => 'Break', 'avant' => 'Break', 'kombi' => 'Break', 'combi' => 'Break', 'break' => 'Break', 'sedan' => 'Sedan', 'saloon' => 'Sedan', 'berline' => 'Sedan', 'limousine' => 'Sedan', 'suv' => 'SUV', 'crossover' => 'SUV', 'coupe' => 'Coupé', 'coup' => 'Coupé', 'sportwagen' => 'Sportwagen', 'sportscar' => 'Sportwagen', 'sportscars' => 'Sportwagen', 'supercar' => 'Sportwagen', 'shootingbreak' => 'Shooting Brake', 'bestelwagen' => 'Bestelwagen', 'bestelauto' => 'Bestelwagen', 'monovolume' => 'MPV', 'ludospace' => 'MPV', 'citadine' => 'Hatchback', 'compact' => 'Hatchback', 'toutterrain' => 'SUV', 'offroad' => 'SUV', 'gelandewagen' => 'SUV', 'cabrio' => 'Cabrio', 'cabriolet' => 'Cabrio', 'convertible' => 'Cabrio', 'roadster' => 'Cabrio', 'hatchback' => 'Hatchback', 'hatch' => 'Hatchback', 'mpv' => 'MPV', 'minivan' => 'MPV', 'van' => 'Bestelwagen', 'pickup' => 'Pick-up', 'pickuptruck' => 'Pick-up', 'shootingbrake' => 'Shooting Brake' );
			return isset( $m[ $k ] ) ? $m[ $k ] : sanitize_text_field( $value );
		case 'transmissie':
			$m = array( 'automatic' => 'Automaat', 'auto' => 'Automaat', 'automaat' => 'Automaat', 'automatique' => 'Automaat', 'automatik' => 'Automaat', 'automatico' => 'Automaat', 'at' => 'Automaat', 'dsg' => 'Automaat', 'cvt' => 'Automaat', 'manual' => 'Handgeschakeld', 'manueel' => 'Handgeschakeld', 'handgeschakeld' => 'Handgeschakeld', 'manuelle' => 'Handgeschakeld', 'schaltgetriebe' => 'Handgeschakeld', 'manuell' => 'Handgeschakeld', 'mt' => 'Handgeschakeld' );
			return isset( $m[ $k ] ) ? $m[ $k ] : sanitize_text_field( $value );
		case 'soort':
			$m = array( 'auto' => '', 'car' => '', 'cars' => '', 'voiture' => '', 'pkw' => '', 'personenwagen' => '', 'wagen' => '', 'motor' => 'motor', 'motorcycle' => 'motor', 'motorbike' => 'motor', 'moto' => 'motor', 'motorrad' => 'motor', 'motorfiets' => 'motor', 'scooter' => 'scooter', 'roller' => 'scooter', 'bestelwagen' => 'bestel', 'van' => 'bestel', 'utilitaire' => 'bestel', 'transporter' => 'bestel', 'lcv' => 'bestel', 'truck' => 'vracht', 'vrachtwagen' => 'vracht', 'lkw' => 'vracht', 'camion' => 'vracht', 'camper' => 'camper', 'motorhome' => 'camper', 'campingcar' => 'camper', 'wohnmobil' => 'camper', 'caravan' => 'caravan', 'wohnwagen' => 'caravan', 'caravane' => 'caravan', 'trailer' => 'aanhanger', 'aanhanger' => 'aanhanger', 'aanhangwagen' => 'aanhanger', 'remorque' => 'aanhanger', 'anhanger' => 'aanhanger', 'boat' => 'boot', 'boot' => 'boot', 'yacht' => 'boot', 'jacht' => 'boot', 'bateau' => 'boot', 'tractor' => 'landbouw', 'agricultural' => 'landbouw', 'landbouw' => 'landbouw', 'construction' => 'bouw', 'bouw' => 'bouw', 'bouwmachine' => 'bouw', 'machine' => 'bouw' );
			if ( isset( $m[ $k ] ) ) {
				return $m[ $k ];
			}
			return isset( zeplanix_soorten()[ $k ] ) ? ( 'auto' === $k ? '' : $k ) : '';
		case 'modus':
			$m = array( 'verkoop' => '', 'verkopen' => '', 'sale' => '', 'sell' => '', 'forsale' => '', 'vente' => '', 'verhuur' => 'verhuur', 'verhuren' => 'verhuur', 'rent' => 'verhuur', 'rental' => 'verhuur', 'location' => 'verhuur', 'miete' => 'verhuur', 'beide' => 'beide', 'both' => 'beide', 'saleandrent' => 'beide', 'pauze' => 'pauze', 'unavailable' => 'pauze', 'paused' => 'pauze', 'nietbeschikbaar' => 'pauze' );
			return isset( $m[ $k ] ) ? $m[ $k ] : '';
		case 'status':
			$m = array( 'salepending' => 'gereserveerd', 'pending' => 'gereserveerd', 'sold' => 'verkocht', 'verkocht' => 'verkocht', 'vendu' => 'verkocht', 'verkauft' => 'verkocht', 'reserved' => 'gereserveerd', 'gereserveerd' => 'gereserveerd', 'reserve' => 'gereserveerd', 'reserviert' => 'gereserveerd', 'available' => 'te-koop', 'beschikbaar' => 'te-koop', 'tekoop' => 'te-koop', 'forsale' => 'te-koop', 'disponible' => 'te-koop', 'verfugbar' => 'te-koop', 'active' => 'te-koop', 'instock' => 'te-koop' );
			return isset( $m[ $k ] ) ? $m[ $k ] : '';
	}
	return $value;
}

/** Ruwe waarden → schone waarden per veld (zoals de assistent ze opslaat). '' = niets meegeven. */
function zeplanix_mig_clean( $vals ) {
	$out     = array();
	$numeric = array( 'bouwjaar', 'km', 'motorinhoud', 'uren', 'deuren', 'zitplaatsen', 'co2' );
	foreach ( $vals as $f => $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			continue;
		}
		switch ( $f ) {
			case 'title':
			case 'beschrijving':
			case 'opties':
			case 'foto':
				$out[ $f ] = $v;
				break;
			case 'prijs':
			case 'oude_prijs':
			case 'vermogen':
			case 'lengte':
				$a = zeplanix_csv_amount( $v );
				if ( '' !== $a ) {
					$out[ $f ] = $a;
				}
				break;
			case 'vermogen_pk':
				$a = zeplanix_csv_amount( $v );
				if ( '' !== $a && (float) $a > 0 ) {
					$out['vermogen_pk'] = (string) round( (float) $a / 1.35962 ); // de plugin bewaart kW
				}
				break;
			case 'carpass':
			case 'video':
				$u = esc_url_raw( $v );
				if ( $u ) {
					$out[ $f ] = $u;
				}
				break;
			case 'brandstof':
			case 'transmissie':
			case 'aandrijving':
			case 'carrosserie':
				$out[ $f ] = zeplanix_mig_norm( $f, $v );
				break;
			case 'soort':
			case 'modus':
			case 'status':
				$n = zeplanix_mig_norm( $f, $v );
				if ( '' !== $n || in_array( $f, array( 'soort', 'modus' ), true ) ) {
					$out[ $f ] = $n;
				}
				break;
			case 'vin':
				$out[ $f ] = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $v ) );
				break;
			default:
				$out[ $f ] = in_array( $f, $numeric, true ) ? preg_replace( '/[^0-9]/', '', $v ) : sanitize_text_field( $v );
		}
		if ( isset( $out[ $f ] ) && '' === $out[ $f ] && ! in_array( $f, array( 'soort', 'modus' ), true ) ) {
			unset( $out[ $f ] );
		}
	}
	if ( isset( $out['vermogen_pk'] ) ) {
		if ( ! isset( $out['vermogen'] ) ) {
			$out['vermogen'] = $out['vermogen_pk'];
		}
		unset( $out['vermogen_pk'] );
	}
	return $out;
}

/** Foto-URL's uit een cel ("a|b|c", ook met komma, puntkomma of nieuwe regels). Alleen http(s). */
function zeplanix_mig_photo_urls( $cell ) {
	$urls = array();
	foreach ( preg_split( '/\s*[|\r\n;]\s*|\s*,\s*(?=https?:)/i', (string) $cell ) as $u ) {
		$u = trim( $u );
		if ( '' !== $u && preg_match( '#^https?://#i', $u ) && wp_http_validate_url( $u ) ) {
			$urls[] = esc_url_raw( $u );
		}
	}
	return array_values( array_unique( $urls ) );
}

/** Titel voor een rij. */
function zeplanix_mig_title( $c ) {
	if ( ! empty( $c['title'] ) ) {
		return sanitize_text_field( $c['title'] );
	}
	return trim( implode( ' ', array_filter( array( isset( $c['merk'] ) ? $c['merk'] : '', isset( $c['model'] ) ? $c['model'] : '', isset( $c['uitvoering'] ) ? $c['uitvoering'] : '' ) ) ) );
}

/** Bestaand voertuig zoeken: eerst bron-ID, dan stocknummer, dan VIN. Geeft [ids, waarop]. */
function zeplanix_mig_match( $c ) {
	foreach ( array( 'bron_id' => '_zeplanix_bron_id', 'stock' => '_zeplanix_stock', 'vin' => '_zeplanix_vin' ) as $f => $meta ) {
		if ( empty( $c[ $f ] ) ) {
			continue;
		}
		$ids = get_posts(
			array(
				'post_type'              => ZEPLANIX_PT,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'         => 2,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- finds an existing vehicle or photo by its import key during an import (meta key is indexed).
				'meta_query'             => array( array( 'key' => $meta, 'value' => (string) $c[ $f ] ) ),
			)
		);
		if ( $ids ) {
			return array( array_map( 'intval', $ids ), $f );
		}
	}
	return array( array(), '' );
}

/* ===================================================================== proefimport */

/**
 * Proefimport: wat zou er gebeuren, per rij? Er wordt niets gewijzigd.
 * Acties: new · update · merge · skip · dup (dubbel in bestand) · multi (meerdere bestaande) · error
 */
function zeplanix_mig_analyse( $rows, $mapping, $opts ) {
	$plan = array();
	$keys = array();
	foreach ( $rows as $i => $row ) {
		$c = zeplanix_mig_clean( zeplanix_mig_row_values( $row, $mapping ) );
		foreach ( array( 'bron_id', 'stock', 'vin' ) as $f ) {
			if ( ! empty( $c[ $f ] ) ) {
				$keys[ $f . ':' . strtolower( $c[ $f ] ) ][] = $i; // elke sleutel apart: dubbel op één ervan = dubbel
			}
		}
	}
	foreach ( $rows as $i => $row ) {
		$rv     = zeplanix_mig_row_values( $row, $mapping );
		$c      = zeplanix_mig_clean( $rv );
		$title  = zeplanix_mig_title( $c );
		$issues = array();
		$act    = 'new';
		$id     = 0;
		$on     = '';
		if ( '' === $title ) {
			$act      = 'error';
			$issues[] = 'Geen titel, merk of model';
		}
		$k = '';
		foreach ( array( 'bron_id', 'stock', 'vin' ) as $f ) {
			if ( empty( $c[ $f ] ) ) {
				continue;
			}
			$kk = $f . ':' . strtolower( $c[ $f ] );
			$k  = $k ? $k : $kk;
			if ( 'error' !== $act && 'dup' !== $act && count( $keys[ $kk ] ) > 1 ) {
				$act      = 'dup';
				$issues[] = 'Zelfde ' . zeplanix_mig_key_label( $f ) . ' als rij ' . implode( ', ', array_map( function ( $x ) { return $x + 2; }, array_diff( $keys[ $kk ], array( $i ) ) ) );
			}
		}
		if ( 'new' === $act ) {
			list( $ids, $on ) = zeplanix_mig_match( $c );
			if ( count( $ids ) > 1 ) {
				$act      = 'multi';
				$issues[] = 'Meerdere bestaande voertuigen met hetzelfde ' . zeplanix_mig_key_label( $on );
			} elseif ( $ids ) {
				$id  = $ids[0];
				$act = 'skip' === $opts['existing'] ? 'skip' : $opts['existing'];
			}
		}
		if ( ! $k && 'error' !== $act ) {
			$issues[] = 'Geen ID, stocknummer of VIN: kan bij een volgende import niet herkend worden';
		}
		if ( empty( $c['prijs'] ) && 'error' !== $act ) {
			$issues[] = 'Geen prijs (toont "Prijs op aanvraag")';
		}
		if ( isset( $rv['status'] ) && '' !== $rv['status'] && empty( $c['status'] ) && 'error' !== $act ) { // 2.2.7: niet stil "te koop" maken
			$issues[] = 'Status "' . mb_substr( sanitize_text_field( $rv['status'] ), 0, 40 ) . '" niet herkend: wordt "te koop"';
		}
		$photos = isset( $c['foto'] ) ? zeplanix_mig_photo_urls( $c['foto'] ) : array();
		if ( isset( $c['foto'] ) && ! $photos ) {
			$issues[] = 'Foto-adressen zijn ongeldig of niet veilig';
		}
		$plan[ $i ] = array( 'a' => $act, 'id' => $id, 'on' => $on, 't' => $title, 'p' => count( $photos ), 'i' => $issues, 'price' => isset( $c['prijs'] ) ? $c['prijs'] : '' );
	}
	return $plan;
}

function zeplanix_mig_key_label( $f ) {
	$l = array( 'bron_id' => 'bron-ID', 'stock' => 'stocknummer', 'vin' => 'chassisnummer (VIN)' );
	return isset( $l[ $f ] ) ? $l[ $f ] : $f;
}

function zeplanix_mig_action_badge( $a ) {
	$b = array(
		'new'   => array( 'is-new', 'Nieuw' ),
		'update'=> array( 'is-upd', 'Bijwerken' ),
		'merge' => array( 'is-upd', 'Aanvullen' ),
		'skip'  => array( 'is-skip', 'Overslaan: bestaat al' ),
		'dup'   => array( 'is-warn', 'Overslaan: dubbel' ),
		'multi' => array( 'is-warn', 'Overslaan: niet eenduidig' ),
		'error' => array( 'is-err', 'Fout' ),
		'done_new' => array( 'is-new', 'Toegevoegd' ),
		'done_update' => array( 'is-upd', 'Bijgewerkt' ),
	);
	$x = isset( $b[ $a ] ) ? $b[ $a ] : array( '', $a );
	return '<span class="zst-badge ' . esc_attr( $x[0] ) . '">' . esc_html( $x[1] ) . '</span>';
}

/* ===================================================================== importeren */

/** Eén voertuig wegschrijven volgens het plan. Werkt $run bij. */
function zeplanix_mig_apply( $row, $mapping, $plan, $opts, &$run, $i ) {
	$a = $plan['a'];
	if ( ! in_array( $a, array( 'new', 'update', 'merge' ), true ) ) {
		$run['counts']['skipped']++;
		if ( 'error' === $a || 'dup' === $a || 'multi' === $a ) {
			$run['errors'][] = 'Rij ' . ( $i + 2 ) . ': ' . implode( '; ', $plan['i'] );
		}
		return;
	}
	$c   = zeplanix_mig_clean( zeplanix_mig_row_values( $row, $mapping ) );
	$id  = (int) $plan['id'];
	$new = 'new' === $a;
	if ( ! $new && $id && 'trash' === get_post_status( $id ) ) {
		$run['counts']['skipped']++;
		return;
	}
	if ( ! $new && empty( $run['snap'][ $id ] ) ) {
		do_action( 'zeplanix_mig_before_update', $id, $run['id'] ); // 2.2.4: Zeplanix One Pro bewaart hier een kopie om te kunnen terugdraaien
		$run['snap'][ $id ] = 1;
	}
	$post = array( 'post_type' => ZEPLANIX_PT );
	if ( $new ) {
		$post['post_title']   = zeplanix_mig_title( $c );
		$post['post_content'] = isset( $c['beschrijving'] ) ? wp_kses_post( $c['beschrijving'] ) : '';
		$post['post_status']  = $opts['publish'] ? 'publish' : 'draft';
		$res                  = wp_insert_post( $post, true );
	} else {
		$post['ID'] = $id;
		$cur        = get_post( $id );
		if ( ! empty( $c['title'] ) && ( 'update' === $a || '' === trim( (string) $cur->post_title ) ) ) {
			$post['post_title'] = sanitize_text_field( $c['title'] );
		}
		if ( isset( $c['beschrijving'] ) && ( 'update' === $a || '' === trim( (string) $cur->post_content ) ) ) {
			$post['post_content'] = wp_kses_post( $c['beschrijving'] );
		}
		$res = count( $post ) > 2 ? wp_update_post( $post, true ) : $id;
	}
	if ( is_wp_error( $res ) || ! $res ) {
		$run['counts']['skipped']++;
		$run['errors'][] = 'Rij ' . ( $i + 2 ) . ': het voertuig kon niet worden opgeslagen.';
		return;
	}
	$id = (int) $res;
	if ( $new && $opts['publish'] && 'publish' !== get_post_status( $id ) ) {
		$run['counts']['limited']++;
	}
	foreach ( $c as $f => $v ) {
		if ( in_array( $f, array( 'title', 'beschrijving', 'foto', 'opties' ), true ) ) {
			continue;
		}
		$key = '_zeplanix_' . $f;
		if ( 'merge' === $a && '' !== (string) get_post_meta( $id, $key, true ) ) {
			continue;
		}
		if ( 'modus' === $f && in_array( $v, array( 'verhuur', 'beide' ), true ) && ! zeplanix_has_rent() ) {
			$v = 'verhuur' === $v ? 'pauze' : '';
		}
		update_post_meta( $id, $key, $v );
	}
	if ( ! empty( $c['opties'] ) && ( 'merge' !== $a || '' === (string) get_post_meta( $id, '_zeplanix_opties', true ) ) ) {
		$items = array_filter( array_map( 'sanitize_text_field', preg_split( '/[\r\n|;]+|(?<!\d),|,(?!\d)/', $c['opties'] ) ) );
		if ( $items ) {
			update_post_meta( $id, '_zeplanix_opties', implode( "\n", array_unique( $items ) ) );
		}
	}
	update_post_meta( $id, '_zeplanix_ok', '1' );
	do_action( 'zeplanix_mig_applied', $id, $c, $a, $opts ); // 2.1.0: Pro onthoudt welke velden uit de feed komen
	if ( ! empty( $opts['feed'] ) ) {
		update_post_meta( $id, '_zeplanix_feed', (string) $opts['feed'] );
	}
	if ( $opts['photos'] && ! empty( $c['foto'] ) ) {
		zeplanix_mig_photos( $id, zeplanix_mig_photo_urls( $c['foto'] ), $run, $opts );
	}
	if ( apply_filters( 'zeplanix_auto_translate_on', false ) ) {
		$run['translate'] = true; // niet stil honderden teksten naar DeepL sturen tijdens een bulkimport
	} else {
		do_action( 'zeplanix_car_saved', $id );
	}
	if ( $new ) {
		$run['created'][] = $id;
		$run['counts']['created']++;
	} else {
		$run['updated'][] = $id;
		$run['counts']['updated']++;
	}
}

/** Toestand van een bestaand voertuig bewaren, zodat de import terug te draaien is. */

/**
 * Foto's ophalen (veilig: alleen openbare http(s)-adressen, geen interne netwerken, max. 15 MB per foto).
 * Al eerder opgehaalde adressen worden hergebruikt, niet opnieuw gedownload.
 */
function zeplanix_mig_photos( $id, $urls, &$run, $opts ) {
	$gal = zeplanix_gallery_ids( $id );
	if ( $gal && empty( $opts['photos_add'] ) ) {
		return; // voertuig heeft al foto's: niets dubbel toevoegen
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$max  = zeplanix_mig_limits()['photos'];
	$cap  = isset( $opts['photo_budget'] ) ? (int) $opts['photo_budget'] : PHP_INT_MAX;
	$args = function ( $a ) {
		$a['timeout']             = 20;
		$a['redirection']         = 3;
		$a['reject_unsafe_urls']  = true;
		$a['limit_response_size'] = 15 * MB_IN_BYTES;
		return $a;
	};
	add_filter( 'http_request_args', $args, 10, 1 );
	foreach ( array_slice( $urls, 0, $max ) as $u ) {
		if ( count( $gal ) >= $max || $run['counts']['photos'] >= $cap ) {
			break;
		}
		$local = attachment_url_to_postid( $u ); // 1.44.0: foto uit de eigen mediabibliotheek: hergebruiken, niet opnieuw downloaden
		if ( $local ) {
			if ( ! in_array( (int) $local, $gal, true ) ) {
				$gal[] = (int) $local;
			}
			continue;
		}
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- finds an existing vehicle or photo by its import key during an import (meta key is indexed).
		$known = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_zeplanix_src_url', 'meta_value' => $u ) );
		if ( $known ) {
			if ( ! in_array( (int) $known[0], $gal, true ) ) {
				$gal[] = (int) $known[0];
			}
			continue;
		}
		$aid = media_sideload_image( $u, $id, null, 'id' );
		if ( is_wp_error( $aid ) ) {
			$run['photo_errors']++;
			continue;
		}
		update_post_meta( (int) $aid, '_zeplanix_src_url', $u );
		$gal[]                   = (int) $aid;
		$run['attachments'][]    = (int) $aid;
		$run['counts']['photos']++;
	}
	remove_filter( 'http_request_args', $args, 10 );
	if ( $gal ) {
		update_post_meta( $id, '_zeplanix_gallery', array_values( array_unique( $gal ) ) );
		if ( ! has_post_thumbnail( $id ) ) {
			set_post_thumbnail( $id, $gal[0] );
		}
	}
}

/* ===================================================================== runs, rapport en terugdraaien */

function zeplanix_mig_new_run( $source, $opts ) {
	return array(
		'id'           => gmdate( 'YmdHis' ) . wp_rand( 100, 999 ),
		'time'         => time(),
		'user'         => get_current_user_id(),
		'source'       => sanitize_text_field( $source ),
		'opts'         => $opts,
		'counts'       => array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'photos' => 0, 'limited' => 0 ),
		'photo_errors' => 0,
		'created'      => array(),
		'updated'      => array(),
		'attachments'  => array(),
		'snap'         => array(),
		'errors'       => array(),
		'translate'    => false,
		'status'       => 'bezig',
	);
}

function zeplanix_mig_save_run( $run ) {
	$run['errors'] = array_slice( $run['errors'], 0, 300 );
	update_option( 'zeplanix_mig_run_' . $run['id'], $run, false );
	$idx = get_option( 'zeplanix_mig_runs', array() );
	$idx = is_array( $idx ) ? $idx : array();
	$idx[ $run['id'] ] = array( 'time' => $run['time'], 'source' => $run['source'], 'counts' => $run['counts'], 'status' => $run['status'] );
	krsort( $idx );
	foreach ( array_slice( array_keys( $idx ), 25 ) as $old ) { // bewaar de laatste 25
		unset( $idx[ $old ] );
		delete_option( 'zeplanix_mig_run_' . $old );
	}
	update_option( 'zeplanix_mig_runs', $idx, false );
}

function zeplanix_mig_get_run( $id ) {
	$r = get_option( 'zeplanix_mig_run_' . preg_replace( '/[^0-9]/', '', (string) $id ) );
	return is_array( $r ) ? $r : null;
}

/* ===================================================================== export */

/** Kolommen van de export: dezelfde Engelse namen die de import herkent, zodat je terug kan importeren. */
function zeplanix_export_columns() {
	return array(
		'id' => 'ID', 'stock' => 'stock', 'make' => 'merk', 'model' => 'model', 'version' => 'uitvoering', 'title' => '#title',
		'type' => 'soort', 'mode' => 'modus', 'status' => 'status', 'year' => 'bouwjaar', 'first_registration' => 'inschrijving',
		'mileage' => 'km', 'hours' => 'uren', 'price' => 'prijs', 'old_price' => 'oude_prijs', 'fuel' => 'brandstof',
		'gearbox' => 'transmissie', 'body' => 'carrosserie', 'drive' => 'aandrijving', 'power_kw' => 'vermogen', 'engine_cc' => 'motorinhoud',
		'colour' => 'kleur', 'interior' => 'interieur', 'condition' => 'conditie', 'doors' => 'deuren', 'seats' => 'zitplaatsen',
		'co2' => 'co2', 'euronorm' => 'euronorm', 'length' => 'lengte', 'vin' => 'vin', 'plate' => 'kenteken',
		'history_report' => 'carpass', 'video' => 'video', 'options' => '#opties', 'description' => '#content', 'photos' => '#photos', 'url' => '#url',
	);
}

add_action( 'admin_post_zeplanix_export', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.', 403 );
	}
	check_admin_referer( 'zeplanix_export' );
	$delim  = isset( $_POST['delim'] ) && ',' === sanitize_text_field( wp_unslash( $_POST['delim'] ) ) ? ',' : ';';
	$which  = isset( $_POST['which'] ) ? sanitize_key( wp_unslash( $_POST['which'] ) ) : 'all';
	$status = 'online' === $which ? array( 'publish' ) : array( 'publish', 'draft', 'pending', 'private' );
	$ids    = get_posts( array( 'post_type' => ZEPLANIX_PT, 'post_status' => $status, 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="voorraad-' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$csv  = "\xEF\xBB\xBF"; // Excel herkent zo UTF-8 (ë, €)
	$cols = zeplanix_export_columns();
	$csv .= zeplanix_csv_line( array_keys( $cols ), $delim );
	foreach ( $ids as $id ) {
		$line = array();
		foreach ( $cols as $src ) {
			switch ( $src ) {
				case 'ID':
					$v = $id;
					break;
				case '#title':
					$v = get_the_title( $id );
					break;
				case '#content':
					$v = wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) );
					break;
				case '#opties':
					$v = implode( '|', array_filter( array_map( 'trim', explode( "\n", (string) get_post_meta( $id, '_zeplanix_opties', true ) ) ) ) );
					break;
				case '#photos':
					$v = implode( '|', array_filter( array_map( 'wp_get_attachment_url', zeplanix_gallery_ids( $id ) ) ) );
					break;
				case '#url':
					$v = get_permalink( $id );
					break;
				case 'soort':
					$v = zeplanix_soort( $id );
					break;
				default:
					$v = (string) get_post_meta( $id, '_zeplanix_' . $src, true );
			}
			$v      = (string) $v;
			$line[] = preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v; // geen formules in Excel (CSV-injectie)
		}
		$csv .= zeplanix_csv_line( $line, $delim );
	}
	zeplanix_send_download( $csv );
	exit;
} );

/* ===================================================================== acties (formulieren) */

function zeplanix_mig_url( $args = array() ) {
	$url = add_query_arg( array_merge( array( 'post_type' => ZEPLANIX_PT, 'page' => 'zeplanix-migration' ), $args ), admin_url( 'edit.php' ) );
	/* 2.2.27: elke URL met een tabblad, stap, taak of rapport krijgt een nonce (zeplanix_get_arg bij het lezen). */
	return $args ? zeplanix_view_url( $url, 'zeplanix_mig_view' ) : $url;
}

function zeplanix_mig_job_get( $token ) {
	$job = get_transient( 'zeplanix_mig_job_' . sanitize_key( $token ) );
	return is_array( $job ) && (int) $job['owner'] === get_current_user_id() ? $job : null;
}

function zeplanix_mig_job_set( $token, $job ) {
	set_transient( 'zeplanix_mig_job_' . sanitize_key( $token ), $job, 2 * HOUR_IN_SECONDS );
}

/* 1. bestand ontvangen */
add_action( 'admin_post_zeplanix_mig_upload', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.', 403 );
	}
	check_admin_referer( 'zeplanix_mig_upload' );
	$lim  = zeplanix_mig_limits();
	$fail = function ( $msg ) {
		set_transient( 'zeplanix_mig_err_' . get_current_user_id(), $msg, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( zeplanix_mig_url() );
		exit;
	};
	$f = null;
	if ( isset( $_FILES['zeplanix_mig_file']['tmp_name'], $_FILES['zeplanix_mig_file']['name'], $_FILES['zeplanix_mig_file']['size'], $_FILES['zeplanix_mig_file']['error'] ) && is_string( $_FILES['zeplanix_mig_file']['tmp_name'] ) && is_string( $_FILES['zeplanix_mig_file']['name'] ) ) {
		$f = array(
			'tmp_name' => sanitize_text_field( $_FILES['zeplanix_mig_file']['tmp_name'] ), // tijdelijk pad van PHP; is_uploaded_file() controleert het
			'name'     => sanitize_file_name( $_FILES['zeplanix_mig_file']['name'] ),
			'size'     => absint( $_FILES['zeplanix_mig_file']['size'] ),
			'error'    => absint( $_FILES['zeplanix_mig_file']['error'] ),
		);
	}
	if ( ! $f || ! isset( $f['tmp_name'], $f['error'], $f['name'], $f['size'] ) || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
		$fail( 'Het bestand kon niet worden ontvangen. Kies het opnieuw.' );
	}
	$ext = strtolower( pathinfo( sanitize_file_name( (string) $f['name'] ), PATHINFO_EXTENSION ) );
	$ext = 'txt' === $ext || 'tsv' === $ext ? 'csv' : $ext;
	if ( ! in_array( $ext, array( 'csv', 'xml', 'json' ), true ) ) {
		$fail( 'Gebruik een CSV-, XML- of JSON-bestand. Sla een Excel-bestand eerst op als CSV.' );
	}
	if ( ! in_array( $ext, $lim['formats'], true ) ) {
		$fail( 'Gebruik een CSV-bestand. Sla een Excel-bestand eerst op als CSV.' );
	}
	if ( (int) $f['size'] > $lim['bytes'] ) {
		$fail( sprintf( 'Het bestand is te groot (maximaal %d MB).', $lim['bytes'] / MB_IN_BYTES ) );
	}
	$tab = zeplanix_mig_parse( (string) zeplanix_read_local_file( $f['tmp_name'] ), $ext );
	if ( is_wp_error( $tab ) ) {
		$fail( $tab->get_error_message() );
	}
	if ( count( $tab['rows'] ) > $lim['rows'] ) {
		$fail( sprintf( 'Het bestand bevat %d voertuigen; per import kan je er %d importeren. Splits het bestand op.', count( $tab['rows'] ), $lim['rows'] ) );
	}
	$token = strtolower( wp_generate_password( 20, false, false ) );
	zeplanix_mig_job_set( $token, array( 'owner' => get_current_user_id(), 'file' => sanitize_file_name( (string) $f['name'] ), 'ext' => $ext, 'headers' => $tab['headers'], 'rows' => $tab['rows'], 'mapping' => zeplanix_mig_detect( $tab['headers'] ) ) );
	wp_safe_redirect( zeplanix_mig_url( array( 'job' => $token, 'stap' => 'koppelen' ) ) );
	exit;
} );

/* 2. koppeling en keuzes → proefimport */
add_action( 'admin_post_zeplanix_mig_plan', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.', 403 );
	}
	check_admin_referer( 'zeplanix_mig_plan' );
	$token = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '';
	$job   = zeplanix_mig_job_get( $token );
	if ( ! $job ) {
		zeplanix_flag_set( 'mig_verlopen' );
		wp_safe_redirect( zeplanix_mig_url() );
		exit;
	}
	$lim = zeplanix_mig_limits();
	$map = array();
	$in  = isset( $_POST['map'] ) ? (array) map_deep( wp_unslash( $_POST['map'] ), 'sanitize_textarea_field' ) : array();
	foreach ( zeplanix_mig_fields() as $f => $unused ) {
		if ( isset( $in[ $f ] ) && 1 === preg_match( '/^\d+$/', (string) $in[ $f ] ) && (int) $in[ $f ] < count( $job['headers'] ) ) {
			$map[ $f ] = (int) $in[ $f ];
		}
	}
	$ex = isset( $_POST['existing'] ) ? sanitize_key( wp_unslash( $_POST['existing'] ) ) : 'skip';
	if ( ! in_array( $ex, array( 'skip', 'update', 'merge' ), true ) || ( 'merge' === $ex && ! $lim['merge'] ) ) {
		$ex = 'skip';
	}
	$job['mapping'] = $map;
	$job['opts']    = array( 'existing' => $ex, 'publish' => ! empty( $_POST['publish'] ), 'photos' => ! empty( $_POST['photos'] ) );
	if ( ! isset( $map['title'] ) && ! ( isset( $map['merk'] ) && isset( $map['model'] ) ) ) {
		zeplanix_mig_job_set( $token, $job );
		zeplanix_flag_set( 'mig_titel' );
		wp_safe_redirect( zeplanix_mig_url( array( 'job' => $token, 'stap' => 'koppelen' ) ) );
		exit;
	}
	$job['plan'] = zeplanix_mig_analyse( $job['rows'], $map, $job['opts'] );
	zeplanix_mig_job_set( $token, $job );
	wp_safe_redirect( zeplanix_mig_url( array( 'job' => $token, 'stap' => 'controle' ) ) );
	exit;
} );

/* 3. importeren in porties (AJAX) */
add_action( 'wp_ajax_zeplanix_mig_batch', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'msg' => zeplanix_admin_tr( 'Geen toegang.' ) ), 403 );
	}
	check_ajax_referer( 'zeplanix_mig_batch' );
	$token = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '';
	$job   = zeplanix_mig_job_get( $token );
	if ( ! $job || empty( $job['plan'] ) ) {
		wp_send_json_error( array( 'msg' => zeplanix_admin_tr( 'De importgegevens zijn verlopen. Begin opnieuw met het bestand.' ) ) );
	}
	if ( get_transient( 'zeplanix_mig_lock_' . $token ) ) {
		wp_send_json_success( array( 'wait' => true ) );
	}
	set_transient( 'zeplanix_mig_lock_' . $token, 1, 5 * MINUTE_IN_SECONDS );
	if ( empty( $job['run'] ) ) {
		$job['run']    = zeplanix_mig_new_run( $job['file'], $job['opts'] );
		$job['offset'] = 0;
	}
	$run   = $job['run'];
	$total = count( $job['rows'] );
	$size  = $job['opts']['photos'] ? 4 : 25;
	/* 2.2.27: geen set_time_limit meer: binnen het tijdsbudget zoveel rijen als lukt (minstens één);
	   de browser vraagt daarna zelf het volgende stuk op. */
	$started = microtime( true );
	$budget  = zeplanix_time_budget();
	$end     = min( $total, $job['offset'] + $size );
	$i       = $job['offset'];
	while ( $i < $end ) {
		zeplanix_mig_apply( $job['rows'][ $i ], $job['mapping'], $job['plan'][ $i ], $job['opts'], $run, $i );
		++$i;
		if ( ( microtime( true ) - $started ) >= $budget ) {
			break;
		}
	}
	$job['offset'] = $i;
	$done          = $i >= $total;
	if ( $done ) {
		$run['status'] = 'klaar';
		if ( function_exists( 'rocket_clean_domain' ) && ( $run['counts']['created'] || $run['counts']['updated'] ) ) {
			rocket_clean_domain();
		}
		do_action( 'zeplanix_csv_import_completed', $run['counts'] );
	}
	zeplanix_mig_save_run( $run );
	$job['run'] = $run;
	if ( $done ) {
		delete_transient( 'zeplanix_mig_job_' . $token );
	} else {
		zeplanix_mig_job_set( $token, $job );
	}
	delete_transient( 'zeplanix_mig_lock_' . $token );
	wp_send_json_success( array( 'done' => $done, 'offset' => $i, 'total' => $total, 'counts' => $run['counts'], 'report' => $done ? zeplanix_mig_url( array( 'run' => $run['id'], 'stap' => 'rapport' ) ) : '' ) );
} );

/* terugdraaien */

/* ===================================================================== scherm */

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Migration Studio', 'Migration Studio', 'manage_options', 'zeplanix-migration', 'zeplanix_migration_page' );
}, 22 );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false !== strpos( (string) $hook, 'zeplanix-migration' ) ) {
		wp_enqueue_style( 'zeplanix-studio', ZEPLANIX_URL . 'assets/studio.css', array(), ZEPLANIX_VERSION );
	}
} );

function zeplanix_migration_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$lim  = zeplanix_mig_limits();
	$tab  = sanitize_key( (string) zeplanix_get_arg( 'tab', 'zeplanix_mig_view' ) );
	$tab  = '' !== $tab ? $tab : 'import';
	$stap = sanitize_key( (string) zeplanix_get_arg( 'stap', 'zeplanix_mig_view' ) );
	if ( $stap ) {
		$tab = 'rapport' === $stap ? 'history' : 'import';
	}
	$msg = get_transient( 'zeplanix_mig_msg_' . get_current_user_id() );
	if ( $msg ) {
		delete_transient( 'zeplanix_mig_msg_' . get_current_user_id() );
	}
	echo '<div class="wrap zst"><div class="zst-head"><div><span class="zst-kick">' . esc_html( zeplanix_brand() ) . '</span><h1>Migration Studio</h1><p>Neem je voorraad over uit een andere plugin, Excel of je voorraadsysteem. Je ziet eerst wat er gebeurt; bestaande voertuigen worden nooit stil overschreven of verwijderd.</p></div></div>';
	$tabs = (array) apply_filters( 'zeplanix_mig_tabs', array( 'import' => 'Importeren', 'export' => 'Exporteren', 'history' => 'Geschiedenis' ) ); // 2.2.4: Zeplanix One Pro voegt "Automatisch bijwerken" toe
	echo '<nav class="zst-tabs" aria-label="Migration Studio">';
	foreach ( $tabs as $k => $l ) {
		echo '<a href="' . esc_url( zeplanix_mig_url( array( 'tab' => $k ) ) ) . '"' . ( $k === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $l ) . '</a>';
	}
	echo '</nav>';
	if ( $msg ) {
		echo '<p class="zst-note is-ok" role="status">' . esc_html( $msg ) . '</p>';
	}
	if ( 'export' === $tab ) {
		zeplanix_mig_screen_export();
	} elseif ( has_action( 'zeplanix_mig_screen_' . $tab ) ) {
		do_action( 'zeplanix_mig_screen_' . $tab );
	} elseif ( 'history' === $tab ) {
		zeplanix_mig_screen_history( $stap );
	} else {
		zeplanix_mig_screen_import( $stap );
	}
	echo '</div>';
}

/** 2.1.4: de drie stappen van een import, zodat je altijd ziet waar je bent en wat er nog komt. */
function zeplanix_mig_steps( $cur ) {
	$o = '<ol class="zst-steps">';
	foreach ( array( 1 => 'Bestand kiezen', 2 => 'Velden koppelen', 3 => 'Controleren en importeren' ) as $n => $l ) {
		$o .= '<li class="' . ( $n === $cur ? 'is-on' : ( $n < $cur ? 'is-done' : '' ) ) . '"' . ( $n === $cur ? ' aria-current="step"' : '' ) . '><i>' . (int) $n . '</i><span>' . esc_html( $l ) . '</span></li>';
	}
	return $o . '</ol>';
}

function zeplanix_mig_screen_import( $stap ) {
	$lim   = zeplanix_mig_limits();
	$token = sanitize_key( (string) zeplanix_get_arg( 'job', 'zeplanix_mig_view' ) );
	$job   = $token ? zeplanix_mig_job_get( $token ) : null;
	if ( $stap && ! $job ) {
		echo '<p class="zst-note is-warn">De importgegevens zijn verlopen (na 2 uur). Kies het bestand opnieuw.</p>';
		$stap = '';
	}
	if ( '' !== zeplanix_flag_take( 'mig_verlopen' ) ) {
		echo '<p class="zst-note is-warn">De importgegevens zijn verlopen. Kies het bestand opnieuw.</p>';
	}
	$e = get_transient( 'zeplanix_mig_err_' . get_current_user_id() ); // 2.2.6: foutmelding per gebruiker, niet via de URL
	if ( $e ) {
		delete_transient( 'zeplanix_mig_err_' . get_current_user_id() );
		echo '<p class="zst-note is-err" role="alert">' . esc_html( $e ) . '</p>';
	}
	if ( ! $stap ) {
		$fmt = strtoupper( implode( ', ', $lim['formats'] ) );
		echo wp_kses( zeplanix_mig_steps( 1 ), zeplanix_kses_html() );
		echo '<form class="zst-card" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="zeplanix_mig_upload">';
		wp_nonce_field( 'zeplanix_mig_upload' );
		echo '<h2>1. Kies je bestand</h2><p>Een export uit je huidige systeem of een Excel-bestand opgeslagen als CSV. Eén rij of één element per voertuig.</p>';
		echo '<label class="zst-drop" id="zst-drop"><b>Sleep je bestand hierheen of kies een bestand</b><span>' . esc_html( $fmt ) . ' · maximaal ' . (int) ( $lim['bytes'] / MB_IN_BYTES ) . ' MB en ' . (int) $lim['rows'] . ' voertuigen per keer</span><span class="zst-pick"><span class="zst-btn">Bestand kiezen</span><em data-zst-file>Nog geen bestand gekozen</em></span><input class="zst-file" type="file" name="zeplanix_mig_file" accept="' . esc_attr( '.' . implode( ',.', $lim['formats'] ) . ( in_array( 'csv', $lim['formats'], true ) ? ',.txt,.tsv,text/csv' : '' ) ) . '" required></label>';
		echo '<div class="zst-actions"><button class="zst-btn is-primary" type="submit" id="zst-up">Uploaden en verder <span aria-hidden="true">›</span></button><span class="zst-muted">Er wordt nog niets geïmporteerd.</span><a class="zst-btn is-end" href="' . esc_url( ZEPLANIX_URL . 'assets/voorbeeld-voorraad.csv' ) . '" download>Voorbeeldbestand (CSV, opent in Excel)</a></div>';
		echo '<details class="zst-more zst-uitleg"><summary>Meer uitleg voor je bestand</summary><p class="zst-note">Herkende kolomnamen, ook in het Engels: <code>make</code> <code>model</code> <code>version</code> <code>year</code> <code>mileage</code> <code>price</code> <code>fuel</code> <code>gearbox</code> <code>power_kw</code> <code>colour</code> <code>vin</code> <code>description</code> <code>photos</code>. Zet in <code>photos</code> de foto-adressen, gescheiden door een verticale streep <code>|</code>.</p></details></form>';
		zeplanix_admin_inline_js( '(function(){var d=document.getElementById("zst-drop");if(!d)return;["dragenter","dragover"].forEach(function(e){d.addEventListener(e,function(ev){ev.preventDefault();d.classList.add("is-over");});});["dragleave","drop"].forEach(function(e){d.addEventListener(e,function(ev){d.classList.remove("is-over");});});var i=d.querySelector("input[type=file]"),f=d.querySelector("[data-zst-file]"),u=document.getElementById("zst-up");function upd(){var ok=i.files&&i.files.length;if(ok){f.textContent=i.files[0].name;d.classList.add("has-file");}if(u){u.disabled=!ok;}}if(u){u.disabled=true;}d.addEventListener("drop",function(ev){ev.preventDefault();if(ev.dataTransfer.files.length){i.files=ev.dataTransfer.files;upd();}});i.addEventListener("change",upd);})();' );
		zeplanix_mig_plugin_card(); // 1.44.0: Auto Listings, Inventory Presser en Motors
		return;
	}
	if ( 'koppelen' === $stap ) {
		$fields = zeplanix_mig_fields();
		$map    = $job['mapping'];
		$opts   = isset( $job['opts'] ) ? $job['opts'] : array( 'existing' => 'skip', 'publish' => false, 'photos' => isset( $map['foto'] ) );
		if ( '' !== zeplanix_flag_take( 'mig_titel' ) ) {
			echo '<p class="zst-note is-err" role="alert">Koppel minstens de titel, of zowel merk als model.</p>';
		}
		echo wp_kses( zeplanix_mig_steps( 2 ), zeplanix_kses_html() );
		echo '<form class="zst-card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="zeplanix_mig_plan"><input type="hidden" name="job" value="' . esc_attr( $token ) . '">';
		wp_nonce_field( 'zeplanix_mig_plan' );
		echo '<h2>2. Koppel de velden</h2><p>' . esc_html( sprintf( '%s · %d voertuigen · %d kolommen. We herkenden %d velden automatisch; controleer ze en vul aan waar nodig.', $job['file'], count( $job['rows'] ), count( $job['headers'] ), count( $map ) ) ) . '</p>';
		echo '<div class="zst-map"><span class="h">Veld in Zeplanix</span><span class="h">Kolom in je bestand</span><span class="h">Voorbeeld</span>';
		$first = $job['rows'][0];
		$rest  = array();
		foreach ( $fields as $f => $def ) {
			$req = in_array( $f, array( 'title', 'merk', 'model' ), true );
			if ( ! isset( $map[ $f ] ) && ! $req ) {
				$rest[ $f ] = $def; // niet herkend: onder "Andere velden"
			}
		}
		foreach ( array( 'main', 'rest' ) as $grp ) {
			if ( 'rest' === $grp ) {
				if ( ! $rest ) {
					break;
				}
				echo '</div><details class="zst-more" style="margin-top:14px"><summary style="cursor:pointer;font-weight:600;padding:8px 0">' . esc_html( sprintf( 'Andere velden koppelen (%d)', count( $rest ) ) ) . '</summary><div class="zst-map" style="margin-top:10px">';
			}
		foreach ( ( 'rest' === $grp ? $rest : array_diff_key( $fields, $rest ) ) as $f => $def ) {
			$sel = isset( $map[ $f ] ) ? $map[ $f ] : '';
			$req = in_array( $f, array( 'title', 'merk', 'model' ), true );
			echo '<label for="zst-m-' . esc_attr( $f ) . '"' . ( $req ? ' class="is-req"' : '' ) . '>' . esc_html( $def[0] ) . '</label><select id="zst-m-' . esc_attr( $f ) . '" name="map[' . esc_attr( $f ) . ']" data-ex><option value="">— niet importeren —</option>';
			foreach ( $job['headers'] as $ci => $h ) {
				echo '<option data-zeplanix-notr value="' . (int) $ci . '"' . selected( (string) $sel, (string) $ci, false ) . '>' . esc_html( '' !== $h ? $h : 'Kolom ' . ( $ci + 1 ) ) . '</option>';
			}
			echo '</select><span class="ex" data-zeplanix-notr data-for="zst-m-' . esc_attr( $f ) . '">' . esc_html( '' !== (string) $sel && isset( $first[ $sel ] ) ? mb_substr( (string) $first[ $sel ], 0, 80 ) : '–' ) . '</span>';
		}
		}
		echo '</div>' . ( $rest ? '</details>' : '' );
		zeplanix_admin_inline_js( '(function(){var R=' . wp_json_encode( array_map( function ( $x ) { return mb_substr( (string) $x, 0, 80 ); }, $first ) ) . ';document.querySelectorAll("[data-ex]").forEach(function(s){s.addEventListener("change",function(){var e=document.querySelector("[data-for=\'"+s.id+"\']");if(e)e.textContent=s.value!==""&&R[s.value]!==undefined&&R[s.value]!==""?R[s.value]:"–";});});})();' );
		echo '<h3>Bestaande voertuigen</h3><p class="zst-muted">Herkend op ID in het bronsysteem, stocknummer of chassisnummer (VIN), in die volgorde.</p><div class="zst-grid">';
		$ex = array(
			'skip'   => array( 'Overslaan', 'Bestaande voertuigen blijven precies zoals ze zijn. Veiligste keuze.', true ),
			'update' => array( 'Bijwerken', 'Gegevens uit het bestand vervangen de huidige. Lege cellen wissen niets.', true ),
			'merge'  => array( 'Alleen aanvullen', 'Vult enkel velden in die nu nog leeg zijn.', $lim['merge'] ),
		);
		foreach ( $ex as $k => $d ) {
			if ( ! $d[2] ) {
				continue; // 2.2.4: keuzes van Zeplanix One Pro alleen met Pro
			}
			echo '<label class="zst-opt"><input type="radio" name="existing" value="' . esc_attr( $k ) . '"' . checked( $opts['existing'], $k, false ) . disabled( ! $d[2], true, false ) . '><span><b>' . esc_html( $d[0] ) . '</b><small>' . esc_html( $d[1] ) . '</small></span></label>';
		}
		echo '</div><h3>Nieuwe voertuigen</h3><div class="zst-grid">';
		echo '<label class="zst-opt"><input type="checkbox" name="publish" value="1"' . checked( $opts['publish'], true, false ) . '><span><b>Meteen publiceren</b><small>Anders worden ze als concept bewaard, zodat je ze eerst kan nakijken.' . '</small></span></label>';
		echo '<label class="zst-opt"><input type="checkbox" name="photos" value="1"' . checked( $opts['photos'], true, false ) . '><span><b>Foto\'s ophalen</b><small>Tot ' . (int) $lim['photos'] . ' foto\'s per voertuig, alleen van openbare webadressen. Al opgehaalde foto\'s worden hergebruikt.</small></span></label>';
		echo '</div><div class="zst-actions"><a class="zst-btn" href="' . esc_url( zeplanix_mig_url() ) . '"><span aria-hidden="true">‹</span> Ander bestand kiezen</a><button class="zst-btn is-primary is-end" type="submit">Verder naar controleren <span aria-hidden="true">›</span></button></div><p class="zst-note">Er wordt nog niets geïmporteerd. In de volgende stap zie je precies wat er gebeurt.</p></form>';
		return;
	}
	if ( 'controle' === $stap ) {
		$plan = $job['plan'];
		$cnt  = array_count_values( wp_list_pluck( $plan, 'a' ) );
		$get  = function ( $k ) use ( $cnt ) {
			return isset( $cnt[ $k ] ) ? (int) $cnt[ $k ] : 0;
		};
		$ph   = array_sum( wp_list_pluck( $plan, 'p' ) );
		echo wp_kses( zeplanix_mig_steps( 3 ), zeplanix_kses_html() );
		echo '<div class="zst-card"><h2>3. Controleren en importeren</h2><p>Zo zal de import verlopen. Er is nog niets gewijzigd.</p><div class="zst-stats">';
		echo '<div class="is-ok"><b>' . (int) $get( 'new' ) . '</b><span>nieuwe voertuigen</span></div>';
		echo '<div><b>' . (int) ( $get( 'update' ) + $get( 'merge' ) ) . '</b><span>' . ( 'merge' === $job['opts']['existing'] ? 'aan te vullen' : 'bij te werken' ) . '</span></div>';
		echo '<div><b>' . (int) $get( 'skip' ) . '</b><span>bestaan al (overslaan)</span></div>';
		echo '<div class="' . ( $get( 'dup' ) + $get( 'multi' ) ? 'is-warn' : '' ) . '"><b>' . (int) ( $get( 'dup' ) + $get( 'multi' ) ) . '</b><span>dubbel of niet eenduidig</span></div>';
		echo '<div class="' . ( $get( 'error' ) ? 'is-err' : '' ) . '"><b>' . (int) $get( 'error' ) . '</b><span>met fouten</span></div>';
		echo '<div><b>' . (int) ( $job['opts']['photos'] ? $ph : 0 ) . '</b><span>foto\'s op te halen</span></div></div>';
		echo '<div class="zst-table-wrap" style="max-height:460px"><table class="zst-table"><thead><tr><th>Rij</th><th>Voertuig</th><th>Wat gebeurt er</th><th class="is-num">Prijs</th><th class="is-num">Foto\'s</th><th>Aandachtspunten</th></tr></thead><tbody>';
		foreach ( $plan as $i => $p ) {
			echo wp_kses( '<tr><td>' . (int) ( $i + 2 ) . '</td><td><b>' . esc_html( '' !== $p['t'] ? $p['t'] : '–' ) . '</b>' . ( $p['id'] ? '<br><small><a href="' . esc_url( get_edit_post_link( $p['id'] ) ) . '" target="_blank" rel="noopener">bestaand voertuig #' . (int) $p['id'] . '</a> · via ' . esc_html( zeplanix_mig_key_label( $p['on'] ) ) . '</small>' : '' ) . '</td><td>' . zeplanix_mig_action_badge( $p['a'] ) . '</td><td class="is-num">' . esc_html( '' !== $p['price'] ? zeplanix_price( $p['price'] ) : '–' ) . '</td><td class="is-num">' . (int) $p['p'] . '</td><td><small>' . esc_html( implode( ' · ', $p['i'] ) ) . '</small></td></tr>', zeplanix_kses_html() );
		}
		echo '</tbody></table></div>';
		$todo = $get( 'new' ) + $get( 'update' ) + $get( 'merge' );
		echo '<div id="zst-run" hidden><div class="zst-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></div><p class="zst-muted" id="zst-run-t">Bezig…</p></div>';
		echo '<div class="zst-actions"><a class="zst-btn" href="' . esc_url( zeplanix_mig_url( array( 'job' => $token, 'stap' => 'koppelen' ) ) ) . '"><span aria-hidden="true">‹</span> Terug naar velden koppelen</a><button class="zst-btn is-primary is-end" type="button" id="zst-go"' . disabled( 0 === $todo, true, false ) . '>' . esc_html( sprintf( 1 === $todo ? '%d voertuig importeren' : '%d voertuigen importeren', $todo ) ) . '</button></div>';
		echo '<noscript><p class="zst-note is-warn">Zet JavaScript aan om te importeren.</p></noscript>';
		echo '<p class="zst-note">' . ( zeplanix_mig_limits()['rollback'] ? 'Na de import kan je alles in één klik terugdraaien bij Geschiedenis.' : 'Bestaande voertuigen worden nooit verwijderd.' ) . ' Laat dit venster open tot de import klaar is.</p></div>';
		wp_enqueue_script( 'zeplanix-migration-run', ZEPLANIX_URL . 'assets/migration-run.js', array(), ZEPLANIX_VERSION, true );
		wp_localize_script(
			'zeplanix-migration-run',
			'zeplanixMigRun',
			array(
				'v0' => $token,
				'v1' => wp_create_nonce( 'zeplanix_mig_batch' ),
				'v2' => zeplanix_admin_txt( 'Er ging iets mis. Probeer opnieuw.' ),
				'v3' => zeplanix_admin_txt( '{n} van {n} rijen verwerkt · {n} nieuw, {n} bijgewerkt, {n} foto\'s' ),
				'v4' => zeplanix_admin_txt( 'De verbinding viel weg. Klik opnieuw op importeren om verder te gaan; reeds geïmporteerde rijen worden niet dubbel verwerkt.' ),
				'v5' => zeplanix_admin_txt( 'De import loopt nog.' ),
			)
		);
	}
}

function zeplanix_mig_screen_history( $stap ) {
	$lim = zeplanix_mig_limits();
	$rid = preg_replace( '/[^0-9]/', '', (string) zeplanix_get_arg( 'run', 'zeplanix_mig_view' ) );
	$run = $rid ? zeplanix_mig_get_run( $rid ) : null;
	if ( $run ) {
		$c = $run['counts'];
		echo '<div class="zst-card"><h2>' . ( 'teruggedraaid' === $run['status'] ? 'Import teruggedraaid' : 'Import afgerond' ) . '</h2><p>' . esc_html( $run['source'] . ' · ' . wp_date( 'j F Y, H:i', $run['time'] ) ) . '</p><div class="zst-stats">';
		echo '<div class="is-ok"><b>' . (int) $c['created'] . '</b><span>toegevoegd</span></div><div><b>' . (int) $c['updated'] . '</b><span>bijgewerkt</span></div><div><b>' . (int) $c['skipped'] . '</b><span>overgeslagen</span></div><div><b>' . (int) $c['photos'] . '</b><span>foto\'s opgehaald</span></div>';
		if ( $run['photo_errors'] ) {
			echo '<div class="is-warn"><b>' . (int) $run['photo_errors'] . '</b><span>foto\'s niet bereikbaar</span></div>';
		}
		echo '</div>';
		if ( $run['errors'] ) {
			echo '<h3>Overgeslagen rijen en fouten</h3><div class="zst-table-wrap" style="max-height:260px"><table class="zst-table"><tbody>';
			foreach ( $run['errors'] as $e ) {
				echo '<tr><td>' . esc_html( $e ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		if ( ! empty( $run['translate'] ) ) {
			echo '<p class="zst-note">DeepL-vertalingen zijn niet automatisch gestart tijdens deze import. Gebruik de knop voor bestaande voertuigen bij Functies › Vertalen.</p>';
		}
		echo '<div class="zst-actions"><a class="zst-btn is-primary" href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT ) ) . '">Naar de voorraad</a><a class="zst-btn" href="' . esc_url( zeplanix_mig_url() ) . '">Nog een bestand importeren</a>';
		if ( 'teruggedraaid' !== $run['status'] && ( $run['created'] || $run['updated'] ) ) {
			do_action( 'zeplanix_mig_run_actions', $run ); // Zeplanix One Pro: import terugdraaien
		}
		echo '</div></div>';
	}
	$idx = get_option( 'zeplanix_mig_runs', array() );
	echo '<div class="zst-card"><h2>Geschiedenis</h2>';
	if ( ! $idx ) {
		echo '<p>Nog geen imports.</p></div>';
		return;
	}
	echo '<div class="zst-table-wrap"><table class="zst-table"><thead><tr><th>Wanneer</th><th>Bron</th><th class="is-num">Nieuw</th><th class="is-num">Bijgewerkt</th><th class="is-num">Overgeslagen</th><th>Status</th></tr></thead><tbody>';
	foreach ( $idx as $id => $r ) {
		echo '<tr><td><a href="' . esc_url( zeplanix_mig_url( array( 'run' => $id, 'stap' => 'rapport' ) ) ) . '">' . esc_html( wp_date( 'j M Y, H:i', $r['time'] ) ) . '</a></td><td>' . esc_html( $r['source'] ) . '</td><td class="is-num">' . (int) $r['counts']['created'] . '</td><td class="is-num">' . (int) $r['counts']['updated'] . '</td><td class="is-num">' . (int) $r['counts']['skipped'] . '</td><td>' . ( 'teruggedraaid' === $r['status'] ? '<span class="zst-badge is-skip">Teruggedraaid</span>' : ( 'klaar' === $r['status'] ? '<span class="zst-badge is-upd">Klaar</span>' : '<span class="zst-badge is-warn">Onderbroken</span>' ) ) . '</td></tr>';
	}
	echo '</tbody></table></div></div>';
}

function zeplanix_mig_screen_export() {
	$n = wp_count_posts( ZEPLANIX_PT );
	$t = (int) ( isset( $n->publish ) ? $n->publish : 0 ) + (int) ( isset( $n->draft ) ? $n->draft : 0 ) + (int) ( isset( $n->pending ) ? $n->pending : 0 ) + (int) ( isset( $n->private ) ? $n->private : 0 );
	echo '<form class="zst-card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="zeplanix_export">';
	wp_nonce_field( 'zeplanix_export' );
	echo '<h2>Exporteer je voorraad</h2><p>Een CSV-bestand met al je voertuigen, gegevens, opties en foto-adressen. Je kan het openen in Excel of terug importeren op een andere website: je gegevens blijven van jou.</p><div class="zst-grid">';
	echo '<label class="zst-opt"><input type="radio" name="which" value="all" checked><span><b>Alle voertuigen (' . (int) $t . ')</b><small>Ook concepten en verkochte voertuigen.</small></span></label>';
	echo '<label class="zst-opt"><input type="radio" name="which" value="online"><span><b>Alleen online (' . (int) ( isset( $n->publish ) ? $n->publish : 0 ) . ')</b><small>Gepubliceerde voertuigen.</small></span></label>';
	echo '</div><h3>Scheidingsteken</h3><div class="zst-grid">';
	echo '<label class="zst-opt"><input type="radio" name="delim" value=";" checked><span><b>Puntkomma (;)</b><small>Voor Excel in België, Nederland, Frankrijk en Duitsland.</small></span></label>';
	echo '<label class="zst-opt"><input type="radio" name="delim" value=","><span><b>Komma (,)</b><small>Voor Google Sheets, Engelstalige Excel en andere systemen.</small></span></label>';
	echo '</div><div class="zst-actions"><button class="zst-btn is-primary" type="submit">CSV downloaden</button></div></form>';
}

