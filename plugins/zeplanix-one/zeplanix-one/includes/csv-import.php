<?php
/**
 * CSV-voorraadimport met voorbeeldweergave en instelbare kolomkoppeling.
 * Bestaande wagens worden alleen aangepast als de beheerder dat expliciet kiest.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Voorraad importeren', 'Voorraad importeren', 'manage_options', 'zeplanix-csv-import', 'zeplanix_csv_import_page' );
}, 22 );

define( 'ZEPLANIX_CSV_MAX_BYTES', 5 * MB_IN_BYTES );
define( 'ZEPLANIX_CSV_MAX_ROWS', 200 );
define( 'ZEPLANIX_CSV_MAX_PHOTOS', 10 );

function zeplanix_csv_import_fields() {
	return array(
		'title'       => array( 'Advertentietitel', array( 'title', 'naam', 'name', 'advertentietitel', 'advertentienaam', 'titel', 'titeladvertentie' ) ),
		'merk'        => array( 'Merk', array( 'merk', 'make', 'brand' ) ),
		'model'       => array( 'Model', array( 'model', 'serie', 'series' ) ),
		'uitvoering'  => array( 'Uitvoering', array( 'uitvoering', 'trim', 'version', 'variant' ) ),
		'stock'       => array( 'Stocknummer', array( 'stock', 'stocknummer', 'stocknumber', 'stockno', 'voorraadnummer', 'referentie', 'referentienummer', 'reference' ) ),
		'prijs'       => array( 'Prijs', array( 'prijs', 'price', 'askingprice', 'verkoopprijs', 'vraagprijs' ) ),
		'oude_prijs'  => array( 'Oude prijs', array( 'oudeprijs', 'oldprice', 'previousprice', 'wasprice' ) ),
		'bouwjaar'    => array( 'Bouwjaar', array( 'bouwjaar', 'year', 'ca-year', 'registrationyear' ) ),
		'km'          => array( 'Kilometerstand', array( 'km', 'kilometerstand', 'kilometerstandkm', 'mileage', 'kilometers' ) ),
		'brandstof'   => array( 'Brandstof', array( 'brandstof', 'fuel', 'fueltype' ) ),
		'transmissie' => array( 'Transmissie', array( 'transmissie', 'transmission', 'gearbox', 'boite', 'getriebe' ) ),
		'carrosserie' => array( 'Carrosserie', array( 'carrosserie', 'body', 'bodytype', 'bodystyle' ) ),
		'aandrijving' => array( 'Aandrijving', array( 'aandrijving', 'drive', 'drivetrain' ) ),
		'vermogen'    => array( 'Vermogen (kW)', array( 'vermogen', 'power', 'kw', 'powerkw', 'vermogenkw', 'kilowatt' ) ),
		'motorinhoud' => array( 'Motorinhoud (cc)', array( 'motorinhoud', 'engine', 'enginecc', 'enginecapacity', 'cc', 'displacement' ) ),
		'kleur'       => array( 'Kleur', array( 'kleur', 'color', 'colour', 'exteriorcolor' ) ),
		'interieur'   => array( 'Interieur', array( 'interieur', 'interior', 'interiorcolor' ) ),
		'conditie'    => array( 'Conditie', array( 'conditie', 'condition' ) ),
		'status'      => array( 'Status', array( 'status', 'availability', 'verkoopstatus' ) ),
		'carpass'     => array( 'Car-Pass link', array( 'carpass', 'carpasslink', 'historylink' ) ),
		'video'       => array( 'YouTube-link', array( 'video', 'videolink', 'youtube' ) ),
		'opties'      => array( 'Opties', array( 'opties', 'options', 'features', 'equipment' ) ),
		'beschrijving'=> array( 'Beschrijving', array( 'beschrijving', 'omschrijving', 'description', 'advertisement' ) ),
		'foto'        => array( "Foto's (URL's, gescheiden door |)", array( 'photos', 'fotos', 'foto', 'foto_url', 'fotolink', 'images', 'image', 'imageurl', 'imageurls', 'image1', 'photo', 'photourl', 'photo1', 'pictures', 'picture', 'afbeelding', 'afbeeldingen', 'afbeeldingurl', 'media' ) ),
		/* 1.42.0: Migration Studio — extra velden en Engelse kolomnamen (zie de handleiding op zeplanix.com) */
		'bron_id'     => array( 'ID in het bronsysteem', array( 'id', 'bronid', 'sourceid', 'externalid', 'externid', 'listingid', 'vehicleid', 'adid', 'advertid' ) ),
		'soort'       => array( 'Soort voertuig', array( 'soort', 'type', 'vehicletype', 'category', 'categorie', 'kind', 'art' ) ),
		'modus'       => array( 'Werkwijze (verkopen/verhuren)', array( 'modus', 'mode', 'werkwijze', 'offertype', 'listingtype' ) ),
		'vin'         => array( 'Chassisnummer (VIN)', array( 'vin', 'chassis', 'chassisnummer', 'chassisnumber', 'fin' ) ),
		'kenteken'    => array( 'Kenteken', array( 'kenteken', 'plate', 'licenseplate', 'registration', 'nummerplaat', 'immatriculation', 'kennzeichen' ) ),
		'uren'        => array( 'Draaiuren', array( 'uren', 'hours', 'enginehours', 'draaiuren', 'motoruren', 'betriebsstunden' ) ),
		'vermogen_pk' => array( 'Vermogen (pk)', array( 'pk', 'hp', 'ps', 'horsepower', 'cv', 'powerhp' ) ),
		'inschrijving'=> array( 'Eerste inschrijving', array( 'inschrijving', 'firstregistration', 'eersteinschrijving', 'registrationdate' ) ),
		'deuren'      => array( 'Deuren', array( 'deuren', 'doors' ) ),
		'zitplaatsen' => array( 'Zitplaatsen', array( 'zitplaatsen', 'seats' ) ),
		'co2'         => array( 'CO2 (g/km)', array( 'co2', 'co2emission', 'emissions' ) ),
		'euronorm'    => array( 'Euronorm', array( 'euronorm', 'emissionclass', 'euro' ) ),
		'lengte'      => array( 'Lengte (m)', array( 'lengte', 'length', 'loa' ) ),
	);
}

function zeplanix_csv_header_key( $value ) {
	$value = remove_accents( strtolower( trim( (string) $value ) ) );
	return preg_replace( '/[^a-z0-9]+/', '', $value );
}

function zeplanix_csv_detect_mapping( $headers ) {
	$mapping = array();
	foreach ( zeplanix_csv_import_fields() as $field => $definition ) {
		$aliases = array_map( 'zeplanix_csv_header_key', $definition[1] );
		foreach ( $headers as $index => $header ) {
			if ( in_array( zeplanix_csv_header_key( $header ), $aliases, true ) ) {
				$mapping[ $field ] = (int) $index;
				break;
			}
		}
	}
	return $mapping;
}

/**
 * 2.2.7: de aanroeper (met nonce-controle) geeft de opgeschoonde uploadgegevens door.
 *
 * @param array|null $file [ 'tmp_name', 'name', 'size', 'error' ].
 */
function zeplanix_csv_read_upload( $file ) {
	if ( ! is_array( $file ) ) {
		return new WP_Error( 'zeplanix_csv_upload', 'Kies een CSV-bestand om verder te gaan.' );
	}
	if ( ! isset( $file['tmp_name'], $file['error'], $file['name'], $file['size'] ) || ! is_string( $file['tmp_name'] ) || ! is_string( $file['name'] ) || ! is_scalar( $file['size'] ) || ! is_scalar( $file['error'] ) || '' === $file['tmp_name'] || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'zeplanix_csv_upload', 'Het CSV-bestand kon niet worden ontvangen. Kies het bestand opnieuw.' );
	}
	if ( (int) $file['size'] < 1 || (int) $file['size'] > ZEPLANIX_CSV_MAX_BYTES ) {
		return new WP_Error( 'zeplanix_csv_size', 'Het CSV-bestand mag maximaal 5 MB groot zijn.' );
	}
	if ( 'csv' !== strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) ) ) {
		return new WP_Error( 'zeplanix_csv_type', 'Gebruik een CSV-bestand. Sla Excel-bestanden eerst op als CSV.' );
	}
	$raw = zeplanix_read_local_file( $file['tmp_name'] );
	if ( false === $raw ) {
		return new WP_Error( 'zeplanix_csv_read', 'Het CSV-bestand kon niet worden gelezen.' );
	}
	$raw  = preg_replace( '/^\xEF\xBB\xBF/', '', zeplanix_csv_to_utf8( $raw ) );
	if ( '' === trim( $raw ) ) {
		return new WP_Error( 'zeplanix_csv_empty', 'Het CSV-bestand is leeg.' );
	}
	$delimiter = zeplanix_csv_delim( $raw, array( ';', ',', "\t" ) );
	$all       = zeplanix_csv_split( $raw, $delimiter, ZEPLANIX_CSV_MAX_ROWS + 1 );
	$headers   = array_shift( $all );
	if ( ! is_array( $headers ) ) {
		return new WP_Error( 'zeplanix_csv_header', 'De kolomkoppen konden niet worden gelezen.' );
	}
	$headers = array_map( function ( $header ) {
		return mb_substr( sanitize_text_field( (string) $header ), 0, 100 );
	}, $headers );
	if ( count( $headers ) > 40 || ! array_filter( $headers ) ) {
		return new WP_Error( 'zeplanix_csv_columns', 'Het bestand moet kolomkoppen bevatten en mag maximaal 40 kolommen hebben.' );
	}
	$rows = array();
	foreach ( $all as $row ) {
		if ( 1 === count( $row ) && '' === trim( (string) $row[0] ) ) {
			continue;
		}
		$row    = array_slice( array_pad( $row, count( $headers ), '' ), 0, count( $headers ) );
		$rows[] = array_map( function ( $cell ) {
			return mb_substr( (string) $cell, 0, 20000 );
		}, $row );
		if ( count( $rows ) > ZEPLANIX_CSV_MAX_ROWS ) {
			return new WP_Error( 'zeplanix_csv_rows', 'Importeer maximaal ' . ZEPLANIX_CSV_MAX_ROWS . ' wagens per bestand.' );
		}
	}
	if ( ! $rows ) {
		return new WP_Error( 'zeplanix_csv_no_rows', 'Er staan geen wagens onder de kolomkoppen.' );
	}
	return array( 'headers' => $headers, 'rows' => $rows );
}

/**
 * Excel bewaart CSV vaak niet in UTF-8 (Windows-1252, of UTF-16 bij "Unicode-tekst").
 * Zet alles om naar UTF-8, anders gaan letters als ë, Š en het €-teken verloren.
 */
function zeplanix_csv_to_utf8( $raw ) {
	$raw = (string) $raw;
	if ( "\xFF\xFE" === substr( $raw, 0, 2 ) ) {
		return zeplanix_convert_encoding( substr( $raw, 2 ), 'UTF-16LE' );
	}
	if ( "\xFE\xFF" === substr( $raw, 0, 2 ) ) {
		return zeplanix_convert_encoding( substr( $raw, 2 ), 'UTF-16BE' );
	}
	if ( "\xEF\xBB\xBF" === substr( $raw, 0, 3 ) ) {
		$raw = substr( $raw, 3 );
	}
	if ( 1 === preg_match( '//u', $raw ) ) { // 2.2.31: geldige UTF-8, zonder mbstring nodig te hebben
		return $raw;
	}
	return zeplanix_convert_encoding( $raw, 'Windows-1252' );
}

/**
 * 2.2.31: naar UTF-8 omzetten met mbstring of iconv; ontbreken beide (zeldzaam), dan zet de plugin het zelf om.
 */
function zeplanix_convert_encoding( $raw, $from ) {
	if ( function_exists( 'mb_convert_encoding' ) ) {
		return (string) mb_convert_encoding( $raw, 'UTF-8', $from );
	}
	if ( function_exists( 'iconv' ) ) {
		$out = iconv( $from, 'UTF-8//IGNORE', $raw );
		if ( false !== $out ) {
			return $out;
		}
	}
	/* Zonder mbstring en iconv: zelf omzetten (UTF-16 en Windows-1252 zijn de enige twee die Excel gebruikt). */
	$cps = array();
	if ( 'UTF-16LE' === $from || 'UTF-16BE' === $from ) {
		$units = array_values( (array) unpack( 'UTF-16LE' === $from ? 'v*' : 'n*', strlen( $raw ) % 2 ? substr( $raw, 0, -1 ) : $raw ) );
		for ( $i = 0, $n = count( $units ); $i < $n; $i++ ) {
			$u = $units[ $i ];
			if ( $u >= 0xD800 && $u <= 0xDBFF && isset( $units[ $i + 1 ] ) ) {
				$u = 0x10000 + ( ( $u - 0xD800 ) << 10 ) + ( $units[ ++$i ] - 0xDC00 );
			}
			$cps[] = $u;
		}
	} else {
		$w1252 = array( 0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021, 0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152, 0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A, 0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178 );
		foreach ( (array) unpack( 'C*', $raw ) as $b ) {
			$cps[] = isset( $w1252[ $b ] ) ? $w1252[ $b ] : $b;
		}
	}
	$out = '';
	foreach ( $cps as $c ) {
		if ( $c < 0x80 ) {
			$out .= chr( $c );
		} elseif ( $c < 0x800 ) {
			$out .= chr( 0xC0 | ( $c >> 6 ) ) . chr( 0x80 | ( $c & 0x3F ) );
		} elseif ( $c < 0x10000 ) {
			$out .= chr( 0xE0 | ( $c >> 12 ) ) . chr( 0x80 | ( ( $c >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $c & 0x3F ) );
		} else {
			$out .= chr( 0xF0 | ( $c >> 18 ) ) . chr( 0x80 | ( ( $c >> 12 ) & 0x3F ) ) . chr( 0x80 | ( ( $c >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $c & 0x3F ) );
		}
	}
	return $out;
}

function zeplanix_csv_cell( $row, $mapping, $field ) {
	if ( ! isset( $mapping[ $field ] ) || ! array_key_exists( $mapping[ $field ], $row ) ) {
		return '';
	}
	return trim( (string) $row[ $mapping[ $field ] ] );
}

function zeplanix_csv_amount( $value ) {
	$value = (string) preg_replace( '/[^0-9,.\-]/u', '', str_replace( '−', '-', (string) $value ) );
	$comma = strrpos( $value, ',' );
	$dot   = strrpos( $value, '.' );
	if ( false !== $comma && false !== $dot ) {
		if ( $comma > $dot ) {
			$value = str_replace( '.', '', $value );
			$value = str_replace( ',', '.', $value );
		} else {
			$value = str_replace( ',', '', $value );
		}
	} elseif ( false !== $comma ) {
		$decimals = strlen( $value ) - $comma - 1;
		$value    = $decimals > 0 && $decimals <= 2 ? str_replace( ',', '.', $value ) : str_replace( ',', '', $value );
	} elseif ( false !== $dot ) {
		$decimals = strlen( $value ) - $dot - 1;
		if ( 3 === $decimals ) {
			$value = str_replace( '.', '', $value );
		}
	}
	return is_numeric( $value ) && (float) $value >= 0 ? (string) (float) $value : '';
}

function zeplanix_csv_existing_car( $stock ) {
	if ( '' === $stock ) {
		return array();
	}
	return get_posts( array(
		'post_type'              => ZEPLANIX_PT,
		'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
		'posts_per_page'         => 2,
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- finds an existing vehicle by its stock number during an import (meta key is indexed).
		'meta_query'             => array( array( 'key' => '_zeplanix_stock', 'value' => $stock ) ),
	) );
}

function zeplanix_csv_import_rows( $rows, $mapping, $update_existing, $publish, $download_photos ) {
	$counts = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'photos' => 0, 'translations_deferred' => false, 'errors' => array() );
	$numeric = array( 'prijs', 'oude_prijs', 'bouwjaar', 'km', 'vermogen', 'motorinhoud' );
	$photo_attempts = 0;
	$counts['photos_limit'] = 0;
	/* 2.2.27: geen set_time_limit meer; foto's alleen binnen het tijdsbudget, de rest krijgt de bestaande melding. */
	$started = microtime( true );
	$budget  = zeplanix_time_budget();
	$seen_stock = array();
	$stock_counts = array();
	foreach ( $rows as $row ) {
		$stock = strtolower( sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'stock' ) ) );
		if ( '' !== $stock ) {
			$stock_counts[ $stock ] = isset( $stock_counts[ $stock ] ) ? $stock_counts[ $stock ] + 1 : 1;
		}
	}
	foreach ( $rows as $index => $row ) {
		$number = $index + 2;
		$stock  = sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'stock' ) );
		$stock_key = strtolower( $stock );
		if ( '' !== $stock_key && ( ( $stock_counts[ $stock_key ] ?? 0 ) > 1 || isset( $seen_stock[ $stock_key ] ) ) ) {
			$counts['skipped']++;
			$counts['errors'][] = 'Rij ' . $number . ': dit stocknummer komt meer dan één keer in het CSV-bestand voor.';
			$seen_stock[ $stock_key ] = true;
			continue;
		}
		if ( '' !== $stock_key ) {
			$seen_stock[ $stock_key ] = true;
		}
		$matches = zeplanix_csv_existing_car( $stock );
		if ( count( $matches ) > 1 ) {
			$counts['skipped']++;
			$counts['errors'][] = 'Rij ' . $number . ': dit stocknummer staat al bij meerdere wagens; er is niets gewijzigd.';
			continue;
		}
		$id = $matches ? (int) $matches[0] : 0;
		$was_existing = (bool) $id;
		if ( $id && ! $update_existing ) {
			$counts['skipped']++;
			continue;
		}
		$merk      = sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'merk' ) );
		$model     = sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'model' ) );
		$uitvoering= sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'uitvoering' ) );
		$title     = sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'title' ) );
		if ( ! $title ) {
			$title = trim( $merk . ' ' . $model . ' ' . $uitvoering );
		}
		if ( ! $title ) {
			$counts['skipped']++;
			$counts['errors'][] = 'Rij ' . $number . ': geen titel, merk of model gevonden.';
			continue;
		}
		$description = zeplanix_csv_cell( $row, $mapping, 'beschrijving' );
		$post_data   = array( 'post_type' => ZEPLANIX_PT, 'post_title' => $title );
		if ( '' !== $description ) {
			$post_data['post_content'] = wp_kses_post( $description );
		}
		if ( $id ) {
			$post_data['ID'] = $id;
			if ( '' === sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'title' ) ) ) {
				unset( $post_data['post_title'] ); // bestaande titel niet vervangen door een onvolledige merk/model-combinatie
			}
			$result          = wp_update_post( $post_data, true );
		} else {
			$post_data['post_status'] = $publish ? 'publish' : 'draft';
			$result                   = wp_insert_post( $post_data, true );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			$counts['skipped']++;
			$counts['errors'][] = 'Rij ' . $number . ': de wagen kon niet worden opgeslagen.';
			continue;
		}
		$id = (int) $result;
		$values = array(
			'merk' => $merk, 'model' => $model, 'uitvoering' => $uitvoering,
			'stock' => $stock, 'prijs' => zeplanix_csv_cell( $row, $mapping, 'prijs' ),
			'oude_prijs' => zeplanix_csv_cell( $row, $mapping, 'oude_prijs' ),
			'bouwjaar' => zeplanix_csv_cell( $row, $mapping, 'bouwjaar' ), 'km' => zeplanix_csv_cell( $row, $mapping, 'km' ),
			'brandstof' => zeplanix_csv_cell( $row, $mapping, 'brandstof' ), 'transmissie' => zeplanix_csv_cell( $row, $mapping, 'transmissie' ),
			'carrosserie' => zeplanix_csv_cell( $row, $mapping, 'carrosserie' ), 'aandrijving' => zeplanix_csv_cell( $row, $mapping, 'aandrijving' ),
			'vermogen' => zeplanix_csv_cell( $row, $mapping, 'vermogen' ), 'motorinhoud' => zeplanix_csv_cell( $row, $mapping, 'motorinhoud' ),
			'kleur' => zeplanix_csv_cell( $row, $mapping, 'kleur' ), 'interieur' => zeplanix_csv_cell( $row, $mapping, 'interieur' ),
			'conditie' => zeplanix_csv_cell( $row, $mapping, 'conditie' ), 'carpass' => zeplanix_csv_cell( $row, $mapping, 'carpass' ),
			'video' => zeplanix_csv_cell( $row, $mapping, 'video' ),
		);
		foreach ( $values as $key => $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( in_array( $key, $numeric, true ) ) {
				$value = in_array( $key, array( 'prijs', 'oude_prijs', 'vermogen' ), true ) ? zeplanix_csv_amount( $value ) : preg_replace( '/[^0-9]/', '', $value );
				if ( '' === $value ) {
					continue;
				}
			} elseif ( in_array( $key, array( 'carpass', 'video' ), true ) ) {
				$value = esc_url_raw( $value );
				if ( ! $value ) {
					continue;
				}
			} elseif ( in_array( $key, array( 'brandstof', 'transmissie', 'carrosserie', 'aandrijving' ), true ) ) {
				$value = zeplanix_mig_norm( $key, $value ); // 2.2.7: zelfde waarden als de assistent ("Stationwagen" → "Break")
			} else {
				$value = sanitize_text_field( $value );
			}
			update_post_meta( $id, '_zeplanix_' . $key, $value );
		}
		/* 2.2.23: deze velden stonden wel in de koppeling maar werden niet bewaard (soort, modus, VIN, kenteken, uren …).
		   Zelfde schoonmaak als de Migration Studio; lege cellen wissen niets. */
		if ( function_exists( 'zeplanix_mig_clean' ) ) {
			$extra = array();
			foreach ( array( 'soort', 'modus', 'vin', 'kenteken', 'uren', 'vermogen_pk', 'inschrijving', 'deuren', 'zitplaatsen', 'euronorm', 'lengte', 'bron_id' ) as $xf ) {
				$extra[ $xf ] = zeplanix_csv_cell( $row, $mapping, $xf );
			}
			$clean = zeplanix_mig_clean( $extra );
			if ( isset( $clean['vermogen'] ) && '' !== trim( (string) $values['vermogen'] ) ) {
				unset( $clean['vermogen'] ); // kW-kolom heeft voorrang op pk
			}
			unset( $clean['vermogen_pk'] );
			foreach ( $clean as $xk => $xv ) {
				update_post_meta( $id, '_zeplanix_' . $xk, $xv );
			}
		}
		$status = strtolower( sanitize_text_field( zeplanix_csv_cell( $row, $mapping, 'status' ) ) );
		if ( in_array( $status, array( 'sold', 'verkocht' ), true ) ) {
			update_post_meta( $id, '_zeplanix_status', 'verkocht' );
		} elseif ( in_array( $status, array( 'reserved', 'gereserveerd' ), true ) ) {
			update_post_meta( $id, '_zeplanix_status', 'gereserveerd' );
		} elseif ( in_array( $status, array( 'te koop', 'te-koop', 'available', 'beschikbaar' ), true ) ) {
			update_post_meta( $id, '_zeplanix_status', 'te-koop' );
		}
		$options = zeplanix_csv_cell( $row, $mapping, 'opties' );
		if ( '' !== $options ) {
			$items = array_filter( array_map( 'sanitize_text_field', preg_split( '/[\r\n|;]+|(?<!\d),|,(?!\d)/', $options ) ) );
			if ( $items ) {
				update_post_meta( $id, '_zeplanix_opties', implode( "\n", array_unique( $items ) ) );
			}
		}
		update_post_meta( $id, '_zeplanix_ok', '1' );
		$image = trim( (string) strtok( zeplanix_csv_cell( $row, $mapping, 'foto' ), '|' ) ); // 1.42.0: kolom kan meerdere URL's bevatten
		$needs_photo = $download_photos && $image && ! has_post_thumbnail( $id ) && ! zeplanix_gallery_ids( $id );
		$photo_room = $photo_attempts < ZEPLANIX_CSV_MAX_PHOTOS && ( microtime( true ) - $started ) < $budget;
		if ( $needs_photo && ! $photo_room ) {
			$counts['photos_limit']++;
		}
		if ( $needs_photo && $photo_room ) {
			$parts = wp_parse_url( $image );
			if ( is_array( $parts ) && in_array( isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '', array( 'http', 'https' ), true ) && wp_http_validate_url( $image ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				++$photo_attempts;
				$limit_photo_request = function ( $args ) {
					$args['timeout']             = 15;
					$args['redirection']         = 3;
					$args['limit_response_size'] = 20 * MB_IN_BYTES;
					return $args;
				};
				add_filter( 'http_request_args', $limit_photo_request, 10, 1 );
				$attachment = media_sideload_image( esc_url_raw( $image ), $id, null, 'id' );
				remove_filter( 'http_request_args', $limit_photo_request, 10 );
				if ( ! is_wp_error( $attachment ) ) {
					set_post_thumbnail( $id, (int) $attachment );
					update_post_meta( $id, '_zeplanix_gallery', array( (int) $attachment ) );
					$counts['photos']++;
				} else {
					$counts['errors'][] = 'Rij ' . $number . ': de eerste foto kon niet worden opgehaald.';
				}
			} else {
				$counts['errors'][] = 'Rij ' . $number . ': de foto-URL is ongeldig of niet veilig.';
			}
		}
		/* DeepL mag niet stilzwijgend honderden beschrijvingen ontvangen tijdens een bulkimport. */
		if ( apply_filters( 'zeplanix_auto_translate_on', false ) ) {
			$counts['translations_deferred'] = true;
		} else {
			do_action( 'zeplanix_car_saved', $id );
		}
		$counts[ $was_existing ? 'updated' : 'created' ]++;
	}
	if ( $counts['created'] || $counts['updated'] ) {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		do_action( 'zeplanix_csv_import_completed', $counts );
	}
	return $counts;
}

/**
 * Stap 1 (bestand bekijken) vóór de pagina getoond wordt, zodat de doorverwijzing werkt.
 */
add_action( 'admin_init', function () {
	/* 2.2.27: eerst de nonce van het uploadformulier, dan de rechten; elke voorwaarde apart. */
	if ( 'zeplanix-csv-import' !== zeplanix_admin_page_slug() ) {
		return;
	}
	if ( ! isset( $_POST['_wpnonce'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'zeplanix_csv_preview' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! zeplanix_mod( 'import_csv' ) ) {
		return;
	}
	$base = add_query_arg( array( 'post_type' => ZEPLANIX_PT, 'page' => 'zeplanix-csv-import' ), admin_url( 'edit.php' ) );
	$file = null;
	if ( isset( $_FILES['zeplanix_csv_file']['tmp_name'], $_FILES['zeplanix_csv_file']['name'], $_FILES['zeplanix_csv_file']['size'], $_FILES['zeplanix_csv_file']['error'] ) && is_string( $_FILES['zeplanix_csv_file']['tmp_name'] ) && is_string( $_FILES['zeplanix_csv_file']['name'] ) ) {
		$file = array(
			'tmp_name' => sanitize_text_field( $_FILES['zeplanix_csv_file']['tmp_name'] ), // tijdelijk pad van PHP; is_uploaded_file() controleert het
			'name'     => sanitize_file_name( $_FILES['zeplanix_csv_file']['name'] ),
			'size'     => absint( $_FILES['zeplanix_csv_file']['size'] ),
			'error'    => absint( $_FILES['zeplanix_csv_file']['error'] ),
		);
	}
	$data = zeplanix_csv_read_upload( $file );
	if ( is_wp_error( $data ) ) {
		set_transient( 'zeplanix_csv_err_' . get_current_user_id(), $data->get_error_message(), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( $base ); // 2.2.6: de fout staat per gebruiker klaar, niet in de URL
		exit;
	}
	$token            = strtolower( wp_generate_password( 24, false, false ) );
	$data['owner_id'] = get_current_user_id();
	set_transient( 'zeplanix_csv_preview_' . $token, $data, 30 * MINUTE_IN_SECONDS );
	wp_safe_redirect( zeplanix_view_url( add_query_arg( 'zeplanix_csv_preview', $token, $base ), 'zeplanix_csv_view' ) );
	exit;
} );

function zeplanix_csv_import_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! zeplanix_mod( 'import_csv' ) ) {
		echo '<div class="wrap zeplanix-admin"><h1>Voorraad importeren</h1><div class="notice notice-info"><p>';
		echo 'Zet CSV-voorraad importeren eerst aan bij Website beheren &gt; Functies.';
		echo '</p></div></div>';
		return;
	}
	$notice  = '';
	$preview = null;
	$result  = null;
	/* 2.2.27: stap 2 (importeren) alleen met een geldige nonce van dat formulier; stap 1 wordt in admin_init afgehandeld. */
	$import_ok = false;
	if ( isset( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'zeplanix_csv_import' ) ) {
		$import_ok = true;
	}
	if ( $import_ok ) {
		$token = isset( $_POST['preview_token'] ) && is_scalar( $_POST['preview_token'] ) ? sanitize_key( wp_unslash( $_POST['preview_token'] ) ) : '';
		$data  = $token ? get_transient( 'zeplanix_csv_preview_' . $token ) : false;
		if ( ! is_array( $data ) || empty( $data['rows'] ) || empty( $data['headers'] ) || empty( $data['owner_id'] ) || (int) $data['owner_id'] !== get_current_user_id() ) {
			$notice = 'De voorbeeldgegevens zijn verlopen. Upload het CSV-bestand opnieuw.';
		} else {
			$fields  = zeplanix_csv_import_fields();
			$mapping = array();
			$posted  = isset( $_POST['map'] ) ? (array) map_deep( wp_unslash( $_POST['map'] ), 'sanitize_textarea_field' ) : array();
			foreach ( $fields as $field => $definition ) {
				if ( isset( $posted[ $field ] ) && is_scalar( $posted[ $field ] ) && '' !== (string) $posted[ $field ] && 1 === preg_match( '/^\d+$/', (string) $posted[ $field ] ) && (int) $posted[ $field ] < count( $data['headers'] ) ) {
					$mapping[ $field ] = (int) $posted[ $field ];
				}
			}
			$update_existing = ! empty( $_POST['update_existing'] );
			if ( ! isset( $mapping['title'] ) && ( ! isset( $mapping['merk'] ) || ! isset( $mapping['model'] ) ) ) {
				$notice  = 'Koppel minstens de kolom Advertentietitel, of koppel zowel Merk als Model.';
				$preview = $data;
				$preview['token']   = $token;
				$preview['mapping'] = $mapping;
			} elseif ( $update_existing && ! isset( $mapping['stock'] ) ) {
				$notice  = 'Koppel eerst de kolom Stocknummer als je bestaande wagens wilt bijwerken.';
				$preview = $data;
				$preview['token']   = $token;
				$preview['mapping'] = $mapping;
			} else {
				$result = zeplanix_csv_import_rows( $data['rows'], $mapping, $update_existing, ! empty( $_POST['publish'] ), ! empty( $_POST['download_photos'] ) );
				delete_transient( 'zeplanix_csv_preview_' . $token );
			}
		}
	}
	$view_token = $preview ? '' : sanitize_key( (string) zeplanix_get_arg( 'zeplanix_csv_preview', 'zeplanix_csv_view' ) ); // 2.2.27
	if ( '' !== $view_token ) {
		$token   = $view_token;
		$preview = get_transient( 'zeplanix_csv_preview_' . $token );
		if ( is_array( $preview ) && ! empty( $preview['owner_id'] ) && (int) $preview['owner_id'] === get_current_user_id() ) {
			$preview['token']   = $token;
			$preview['mapping'] = zeplanix_csv_detect_mapping( $preview['headers'] );
		} else {
			$preview = null;
		}
	}
	$err = get_transient( 'zeplanix_csv_err_' . get_current_user_id() );
	if ( $err ) {
		delete_transient( 'zeplanix_csv_err_' . get_current_user_id() );
		$notice = $notice ? $notice : (string) $err;
	}
	echo '<div class="wrap zeplanix-admin"><h1>Voorraad importeren</h1>';
	if ( $notice ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $notice ) . '</p></div>';
	}
	if ( $result ) {
		echo '<div class="notice notice-success"><p><strong>Import afgerond.</strong> ' . (int) $result['created'] . ' nieuw, ' . (int) $result['updated'] . ' bijgewerkt, ' . (int) $result['skipped'] . ' overgeslagen.</p></div>';
		if ( $result['errors'] ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( implode( ' ', array_slice( $result['errors'], 0, 10 ) ) ) . '</p></div>';
		}
		if ( $result['photos'] ) {
			echo '<div class="notice notice-info"><p>' . (int) $result['photos'] . ' eerste foto(\'s) lokaal opgeslagen.</p></div>';
		}
		if ( ! empty( $result['photos_limit'] ) ) {
			echo '<div class="notice notice-warning"><p>' . (int) $result['photos_limit'] . ' wagen(s) kregen nog geen foto: per import worden maximaal ' . (int) ZEPLANIX_CSV_MAX_PHOTOS . ' foto\'s opgehaald. Importeer hetzelfde bestand opnieuw met "Bestaande wagen bijwerken" en "Eerste foto ophalen" aangevinkt voor de volgende foto\'s.</p></div>';
		}
		if ( $result['translations_deferred'] ) {
			echo '<div class="notice notice-info"><p>DeepL-vertalingen zijn niet automatisch gestart tijdens deze bulkimport. Gebruik daarna de knop voor bestaande wagens bij Website beheren &gt; Functies.</p></div>';
		}
	}
	echo '<p>Neem je voorraad over uit een CSV-export. De plugin herkent veelgebruikte kolomnamen en laat je vóór de import de koppelingen controleren. Bestaande wagens blijven standaard ongewijzigd; foto’s worden alleen opgehaald als je dat hieronder aanvinkt. <a href="' . esc_url( ZEPLANIX_URL . 'assets/voorbeeld-voorraad.csv' ) . '">Download een voorbeeldbestand</a>.</p>';
	echo '<form method="post" enctype="multipart/form-data" class="card" style="max-width:900px;padding:18px">';
	wp_nonce_field( 'zeplanix_csv_preview' );
	echo '<input type="hidden" name="zeplanix_csv_action" value="preview"><p><label for="zeplanix-csv-file"><strong>CSV-bestand</strong></label><br><input id="zeplanix-csv-file" type="file" name="zeplanix_csv_file" accept=".csv,text/csv" required></p><p>Maximaal 5 MB en ' . (int) ZEPLANIX_CSV_MAX_ROWS . ' wagens per import. Je kunt bestanden met komma’s, puntkomma’s of tabs gebruiken.</p>';
	submit_button( 'Uploaden en verder' ); // 2.1.4: duidelijker dan "Bestand bekijken"; er wordt nog niets geïmporteerd
	echo '</form>';
	if ( is_array( $preview ) ) {
		$fields  = zeplanix_csv_import_fields();
		$mapping = isset( $preview['mapping'] ) ? $preview['mapping'] : array();
		echo '<h2>Controleer de kolommen</h2><p>Er zijn ' . (int) count( $preview['rows'] ) . ' wagens gevonden. Controleer de koppelingen en bekijk de eerste drie regels.</p>';
		echo '<form method="post" class="card" style="max-width:1100px;padding:18px">';
		wp_nonce_field( 'zeplanix_csv_import' );
		echo '<input type="hidden" name="zeplanix_csv_action" value="import"><input type="hidden" name="preview_token" value="' . esc_attr( $preview['token'] ) . '"><table class="form-table"><tbody>';
		foreach ( $fields as $field => $definition ) {
			echo '<tr><th><label for="zeplanix-map-' . esc_attr( $field ) . '">' . esc_html( $definition[0] ) . '</label></th><td><select id="zeplanix-map-' . esc_attr( $field ) . '" name="map[' . esc_attr( $field ) . ']" style="min-width:260px"><option value="">Niet importeren</option>';
			foreach ( $preview['headers'] as $index => $header ) {
				echo '<option data-zeplanix-notr value="' . (int) $index . '"' . selected( isset( $mapping[ $field ] ) ? $mapping[ $field ] : '', $index, false ) . '>' . esc_html( $header ? $header : 'Kolom ' . ( $index + 1 ) ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table><h3>Importopties</h3><p><label><input type="checkbox" name="update_existing" value="1"> Bestaande wagen bij hetzelfde stocknummer bijwerken</label></p><p><label><input type="checkbox" name="publish" value="1"> Nieuwe wagens meteen publiceren (standaard worden ze als concept opgeslagen)</label></p><p><label><input type="checkbox" name="download_photos" value="1"> Eerste foto per wagen ophalen uit de gekoppelde foto-URL (maximaal ' . (int) ZEPLANIX_CSV_MAX_PHOTOS . ' downloads per import)</label></p><p>Een stocknummer is nodig om dubbele wagens te herkennen en bestaande wagens bij te werken. Dubbele stocknummers in het bestand of in je voorraad worden overgeslagen.</p>';
		echo '<h3>Voorbeeldregels</h3><div style="overflow:auto"><table class="widefat striped" data-zeplanix-notr><thead><tr>';
		foreach ( $preview['headers'] as $header ) {
			echo '<th>' . esc_html( $header ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( array_slice( $preview['rows'], 0, 3 ) as $row ) {
			echo '<tr>';
			foreach ( $preview['headers'] as $index => $unused ) {
				echo '<td>' . esc_html( mb_substr( (string) $row[ $index ], 0, 120 ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div><p style="margin-top:18px"><button class="button button-primary" type="submit">Wagens importeren</button></p></form>';
	}
	echo '</div>';
}
