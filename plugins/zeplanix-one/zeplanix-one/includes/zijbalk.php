<?php
/**
 * 1.39.0 – Filterzijbalk zoals de showroom op zeplanix.com:
 * zoeken, soort, merklogo's, model, schuiven voor prijs / bouwjaar / km / vermogen,
 * brandstof, transmissie, kleur, troeven, alleen prijsdalingen en verkochte verbergen.
 * Op de gsm schuift de zijbalk van rechts in beeld met onderaan "Toon N voertuigen".
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stappen voor een schuif: lijst van array( waarde, label ). */
function zeplanix_zxf_rng( $key, $label, $steps, $lo_name, $hi_name, $single = false ) {
	$n   = count( $steps ) - 1;
	$o   = '<div class="zxf-g zxf-rg"><div class="zxf-l"><h5>' . esc_html( $label ) . '</h5><span data-zxf-out="' . esc_attr( $key ) . '"></span></div>';
	$o  .= '<div class="zxf-rng' . ( $single ? ' is-one' : '' ) . '" data-zxf-rng="' . esc_attr( $key ) . '" data-lo="' . esc_attr( $lo_name ) . '" data-hi="' . esc_attr( $hi_name ) . '" data-steps="' . esc_attr( wp_json_encode( $steps ) ) . '" style="--a:0%;--b:100%"><i></i>';
	if ( ! $single ) {
		$o .= '<input type="range" class="lo" min="0" max="' . $n . '" step="1" value="0" aria-label="' . esc_attr( $label ) . ' min">';
	}
	$o .= '<input type="range" class="hi" min="0" max="' . $n . '" step="1" value="' . ( $single && 'minpk' === $hi_name ? 0 : $n ) . '" aria-label="' . esc_attr( $label ) . '"></div></div>';
	return $o;
}

/** De volledige zijbalk (formulier). */
function zeplanix_zxf_form( $avail, $sold_n, $models, $fid ) {
	$any  = zeplanix_l( 'Alle', 'Any', 'Tous', 'Alle', 'Todos' );
	$cnt  = function ( $fn ) use ( $avail ) {
		$n = 0;
		foreach ( $avail as $p ) {
			if ( $fn( $p->ID ) ) {
				$n++;
			}
		}
		return $n;
	};
	/* gegevens verzamelen */
	$soorten = array();
	$merken  = array();
	$fuels   = array();
	$gears   = array();
	$cols    = array();
	$tro     = array();
	$prices  = array();
	$years   = array();
	$kms     = 0;
	$pks     = 0;
	foreach ( $avail as $p ) {
		$id                       = $p->ID;
		$soorten[ zeplanix_soort( $id ) ] = 1;
		$m                        = zeplanix_get( $id, 'merk' );
		if ( $m ) {
			$merken[ $m ] = isset( $merken[ $m ] ) ? $merken[ $m ] + 1 : 1;
		}
		foreach ( array( 'brandstof' => 'fuels', 'transmissie' => 'gears' ) as $k => $var ) {
			$x = zeplanix_get( $id, $k );
			if ( $x ) {
				${$var}[ $x ] = isset( ${$var}[ $x ] ) ? ${$var}[ $x ] + 1 : 1;
			}
		}
		$cf = zeplanix_kleur_fam( zeplanix_get( $id, 'kleur' ) );
		if ( $cf ) {
			$cols[ $cf ] = isset( $cols[ $cf ] ) ? $cols[ $cf ] + 1 : 1;
		}
		foreach ( zeplanix_troeven( $id ) as $t ) {
			$tro[ $t ] = isset( $tro[ $t ] ) ? $tro[ $t ] + 1 : 1;
		}
		if ( (float) zeplanix_get( $id, 'prijs' ) > 0 ) {
			$prices[] = (float) zeplanix_get( $id, 'prijs' );
		}
		if ( zeplanix_get( $id, 'bouwjaar' ) ) {
			$years[] = (int) zeplanix_get( $id, 'bouwjaar' );
		}
		if ( (int) zeplanix_get( $id, 'km' ) > 0 ) {
			$kms++;
		}
		if ( (float) zeplanix_get( $id, 'vermogen' ) > 0 ) {
			$pks++;
		}
	}
	uksort( $merken, 'zeplanix_cmp_text' );
	arsort( $fuels );
	arsort( $gears );

	$o  = '<form class="zxf" id="' . esc_attr( $fid ) . '" data-zeplanix-filters data-zeplanix-nosubmit>';
	$o .= '<div class="zxf-h"><b>' . esc_html( zeplanix_t( 'filters' ) ) . ' <i data-zeplanix-fcount hidden></i></b><button type="button" class="zxf-reset" data-zeplanix-reset hidden>' . esc_html( zeplanix_l( 'Alles wissen', 'Reset', 'Réinitialiser', 'Zurücksetzen', 'Restablecer' ) ) . '</button><button type="button" class="zxf-x" data-zeplanix-fclose aria-label="' . esc_attr( zeplanix_l( 'Sluiten', 'Close', 'Fermer', 'Schließen', 'Cerrar' ) ) . '">×</button></div>';
	$o .= '<div class="zxf-chips" data-zxf-chips hidden></div>';
	foreach ( array( 'soort', 'merk', 'prijs0', 'maxprijs', 'minjaar', 'maxjaar', 'maxkm', 'minpk', 'brandstof', 'transmissie', 'kleur', 'troef', 'daling', 'verberg' ) as $h ) {
		$o .= '<input type="hidden" name="' . $h . '" value="">';
	}
	if ( zeplanix_mod( 'filter_zoek' ) ) {
		$o .= '<label class="zxf-g zxf-q"><h5>' . esc_html( zeplanix_l( 'Zoeken', 'Search', 'Rechercher', 'Suche', 'Buscar' ) ) . '</h5><span class="zxf-qi">' . zeplanix_icon( 'search' ) . '<input type="search" name="q" placeholder="' . esc_attr( zeplanix_t( 'zoeken' ) ) . '"></span></label>';
	}
	if ( count( $soorten ) > 1 ) {
		$o .= '<div class="zxf-g"><h5>' . esc_html( zeplanix_l( 'Soort', 'Type', 'Type', 'Art', 'Tipo' ) ) . '</h5><div class="zxf-seg">';
		$o .= '<button type="button" data-zxf="soort" data-v="" aria-pressed="true">' . esc_html( $any ) . '</button>';
		foreach ( zeplanix_soorten() as $k => $unused ) {
			$l = zeplanix_soort_naam( $k );
			if ( isset( $soorten[ $k ] ) ) {
				$o .= '<button type="button" data-zxf="soort" data-v="' . esc_attr( $k ) . '" aria-pressed="false">' . esc_html( $l ) . '</button>';
			}
		}
		$o .= '</div></div>';
	}
	if ( count( $merken ) > 1 ) {
		$o .= '<div class="zxf-g"><h5>' . esc_html( zeplanix_l( 'Merk', 'Make', 'Marque', 'Marke', 'Marca' ) ) . '</h5><div class="zxf-brands">';
		foreach ( $merken as $m => $n ) {
			$lg = zeplanix_logo( $m, 'zxf-logo' );
			$o .= '<button type="button" data-zxf="merk" data-v="' . esc_attr( $m ) . '" aria-pressed="false"><span class="zxf-mono' . ( $lg ? ' has-logo' : '' ) . '">' . ( $lg ? $lg : '<i>' . esc_html( zeplanix_upper( mb_substr( $m, 0, 1 ) ) ) . '</i>' ) . '</span><b>' . esc_html( $m ) . '</b><em data-zxf-n>' . (int) $n . '</em></button>';
		}
		$o .= '</div></div>';
	}
	if ( zeplanix_mod( 'filter_model' ) && count( $models ) > 1 ) {
		uasort( $models, function ( $x, $y ) {
			return zeplanix_cmp_text( $x[1], $y[1] );
		} );
		$o .= '<label class="zxf-g"><h5>Model</h5><select name="model"><option value="">' . esc_html( $any ) . '</option>';
		foreach ( $models as $mv ) {
			$o .= '<option value="' . esc_attr( $mv[1] ) . '" data-merk="' . esc_attr( $mv[0] ) . '">' . esc_html( $mv[1] ) . '</option>';
		}
		$o .= '</select></label>';
	}
	/* prijs */
	if ( count( $prices ) > 1 ) {
		$max   = max( $prices );
		$steps = array( array( '', trim( str_replace( '1', '0', zeplanix_price( 1 ) ) ) ) );
		foreach ( array( 5000, 10000, 15000, 20000, 25000, 30000, 40000, 50000, 75000, 100000, 150000, 200000, 300000, 500000, 1000000, 2000000, 5000000, 10000000, 20000000, 50000000 ) as $s ) {
			$steps[] = array( $s, zeplanix_price( $s ) );
			if ( $s >= $max ) {
				break;
			}
		}
		$steps[] = array( '', '∞' );
		$o      .= zeplanix_zxf_rng( 'prijs', zeplanix_l( 'Prijs', 'Price', 'Prix', 'Preis', 'Precio' ), $steps, 'prijs0', 'maxprijs' );
	}
	$years = array_unique( $years );
	if ( count( $years ) > 1 ) {
		$steps = array();
		for ( $y = min( $years ); $y <= max( $years ); $y++ ) {
			$steps[] = array( $y, (string) $y );
		}
		$steps[0][0]                     = '';
		$steps[ count( $steps ) - 1 ][0] = '';
		$o                              .= zeplanix_zxf_rng( 'jaar', zeplanix_l( 'Bouwjaar', 'Year', 'Année', 'Baujahr', 'Año' ), $steps, 'minjaar', 'maxjaar' );
	}
	if ( $kms > 1 ) {
		$steps = array();
		foreach ( array( 1000, 2500, 5000, 7500, 10000, 15000, 25000, 50000, 75000, 100000, 150000 ) as $k ) {
			$steps[] = array( $k, zeplanix_dist( $k ) );
		}
		$steps[] = array( '', $any );
		$o      .= zeplanix_zxf_rng( 'km', zeplanix_l( 'Max. kilometerstand', 'Max. mileage', 'Kilométrage max.', 'Max. Kilometerstand', 'Kilometraje máx.' ), $steps, '', 'maxkm', true );
	}
	if ( $pks > 1 ) {
		$steps = array( array( '', $any ) );
		foreach ( array( 100, 200, 300, 400, 500, 600, 700 ) as $pk ) {
			$steps[] = array( $pk, '≥ ' . zeplanix_vermogen_txt( round( $pk / 1.35962 ), true ) );
		}
		$o .= zeplanix_zxf_rng( 'pk', zeplanix_l( 'Min. vermogen', 'Min. power', 'Puissance min.', 'Min. Leistung', 'Potencia mín.' ), $steps, '', 'minpk', true );
	}
	foreach ( array( 'brandstof' => array( $fuels, zeplanix_label( 'brandstof' ) ), 'transmissie' => array( $gears, zeplanix_label( 'transmissie' ) ) ) as $k => $d ) {
		if ( count( $d[0] ) < 2 ) {
			continue;
		}
		$o .= '<div class="zxf-g"><h5>' . esc_html( $d[1] ) . '</h5><div class="zxf-chipset">';
		foreach ( $d[0] as $v => $n ) {
			$o .= '<button type="button" class="zxf-chip" data-zxf="' . $k . '" data-v="' . esc_attr( $v ) . '" aria-pressed="false">' . esc_html( 'Handgeschakeld' === $v ? zeplanix_l( 'Manueel', 'Manual', 'Manuelle', 'Schaltgetriebe', 'Manual' ) : zeplanix_tr( $v ) ) . ' <em data-zxf-n>' . (int) $n . '</em></button>';
		}
		$o .= '</div></div>';
	}
	if ( count( $cols ) > 1 ) {
		$o .= '<div class="zxf-g"><h5>' . esc_html( zeplanix_label( 'kleur' ) ) . '</h5><div class="zxf-cols">';
		foreach ( zeplanix_kleur_fams() as $k => $c ) {
			if ( isset( $cols[ $k ] ) ) {
				$o .= '<button type="button" data-zxf="kleur" data-v="' . esc_attr( $k ) . '" aria-pressed="false"><span style="background:' . esc_attr( $c[1] ) . '"></span>' . esc_html( $c[0] ) . '</button>';
			}
		}
		$o .= '</div></div>';
	}
	if ( $tro ) {
		$o .= '<div class="zxf-g"><h5>' . esc_html( zeplanix_l( 'Troeven', 'Highlights', 'Atouts', 'Highlights', 'Ventajas' ) ) . '</h5>';
		foreach ( zeplanix_troef_namen() as $k => $l ) {
			if ( isset( $tro[ $k ] ) ) {
				$o .= '<button type="button" class="zxf-ck" data-zxf="troef" data-v="' . esc_attr( $k ) . '" aria-pressed="false"><span class="zxf-box"><svg viewBox="0 0 24 24"><path d="M5 12l4 4 10-10"/></svg></span>' . esc_html( $l ) . '<em data-zxf-n>' . (int) $tro[ $k ] . '</em></button>';
			}
		}
		$o .= '</div>';
	}
	$o .= '<div class="zxf-g zxf-tgl">';
	$o .= '<button type="button" data-zxf="daling" data-v="1" aria-pressed="false"><span>' . esc_html( zeplanix_l( 'Alleen prijsdalingen', 'Price drops only', 'Baisses de prix uniquement', 'Nur Preissenkungen', 'Solo bajadas de precio' ) ) . '</span><i></i></button>';
	if ( $sold_n ) {
		$o .= '<button type="button" data-zxf="verberg" data-v="1" aria-pressed="false"><span>' . esc_html( zeplanix_l( 'Verkochte verbergen', 'Hide sold', 'Masquer les vendus', 'Verkaufte ausblenden', 'Ocultar vendidos' ) ) . '</span><i></i></button>';
	}
	$o .= '</div>';
	$o .= '<button type="button" class="zxf-show" data-zeplanix-fapply></button>';
	$o .= '</form>';
	return $o;
}

/** Resultatenbalk boven de kaarten: filterknop (gsm), aantal, sorteren, raster/lijst. */
function zeplanix_zxf_rbar( $fid, $list, $n, $fmt = '' ) {
	$fmt = '' !== $fmt ? $fmt : zeplanix_t( 'n_wagens' );
	$o  = '<div class="zxf-rbar">';
	$o .= '<button type="button" class="zxf-open" data-zeplanix-ftoggle><svg viewBox="0 0 24 24"><path d="M4 6h16M7 12h10M10 18h4"/></svg>' . esc_html( zeplanix_t( 'filters' ) ) . '<i data-zeplanix-fcount hidden></i></button>';
	$o .= '<span class="zxf-count" data-zeplanix-count data-fmt="' . esc_attr( $fmt ) . '">' . esc_html( zeplanix_count_txt( $fmt, $n ) ) . '</span><div class="zxf-rr">';
	$o .= wp_kses( (string) apply_filters( 'zeplanix_rbar_extra', '' ), zeplanix_kses_ui() ); // 1.43.0: o.a. Bewaar zoekopdracht (Pro)
	if ( zeplanix_mod( 'filter_sort' ) ) {
		$o .= '<select name="sort" form="' . esc_attr( $fid ) . '" aria-label="' . esc_attr( zeplanix_t( 'sorteer' ) ) . '">';
		foreach ( array( 'feat' => 'Uitgelicht', 'new' => 's_nieuw', 'pl' => 's_prijs_l', 'ph' => 's_prijs_h', 'km' => 's_km', 'jaar' => 's_jaar' ) as $v => $l ) {
			$o .= '<option value="' . $v . '">' . esc_html( 'feat' === $v ? zeplanix_l( 'Uitgelicht', 'Featured', 'En vedette', 'Empfohlen', 'Destacados' ) : ( 'new' === $v ? zeplanix_l( 'Nieuwste', 'Newest', 'Plus récents', 'Neueste', 'Más recientes' ) : zeplanix_t( $l ) ) ) . '</option>';
		}
		$o .= '</select>';
	}
	$o .= '<div class="zxf-seg zxf-view" role="group"><button type="button" data-zeplanix-v="raster" class="' . ( $list ? '' : 'on' ) . '">' . esc_html( zeplanix_l( 'Raster', 'Grid', 'Grille', 'Raster', 'Cuadrícula' ) ) . '</button><button type="button" data-zeplanix-v="lijst" class="' . ( $list ? 'on' : '' ) . '">' . esc_html( zeplanix_l( 'Lijst', 'List', 'Liste', 'Liste', 'Lista' ) ) . '</button></div>';
	$o .= '</div></div>';
	return $o;
}
