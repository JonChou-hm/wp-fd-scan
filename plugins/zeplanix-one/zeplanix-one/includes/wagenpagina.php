<?php
/**
 * 1.40.0 – Wagenpagina precies zoals de showroom op zeplanix.com.
 * De onderdelen (foto's, kop, knoppen, gegevens, troeven, uitrusting, prijs, financiering,
 * pakketten, contact, zekerheden, adviseur, vergelijkbare voertuigen) worden per stijl
 * in dezelfde volgorde en opbouw gezet als in de showroom.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Welke opbouw: modern, modern2, modern3, luxe, luxe2, luxe3, classic of basic. */
function zeplanix_zxp_layout() {
	$ps = zeplanix_page_style();
	if ( 'basis' === $ps ) {
		return 'basic';
	}
	if ( 'klassiek' === $ps ) {
		return 'classic';
	}
	$t = function_exists( 'zeplanix_thema' ) ? zeplanix_thema() : null;
	if ( $t ) {
		return $t['base'] . ( (int) $t['v'] > 1 ? (int) $t['v'] : '' );
	}
	return 'luxe' === $ps ? 'luxe' : 'modern';
}

/** Stijl "Standaard" (Modern zonder gekozen thema): de vertrouwde opmaak van voor 1.40. */
function zeplanix_zxp_is_std() {
	return 'modern' === zeplanix_zxp_layout() && ! ( function_exists( 'zeplanix_thema' ) && zeplanix_thema() );
}

/**
 * 2.1.1 – De wagenpagina altijd van rand tot rand, ook als het thema (Astra, OceanWP …) de inhoud in een smalle container zet.
 * Zelfde aanpak als het aanbod (CSS + meting in zeplanix.js). Deze sjabloon toont geen zijbalk van het thema, dus altijd volle breedte.
 * Uit te zetten met add_filter( 'zeplanix_car_fullwidth', '__return_false' ).
 */
function zeplanix_car_breed() {
	return apply_filters( 'zeplanix_car_fullwidth', true ) ? ' is-auto' : '';
}

/** Extra icoon dat de showroom gebruikt. */
function zeplanix_zxp_star() {
	return '<svg class="zeplanix-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/></svg>';
}

/** Alle onderdelen van de pagina. */
function zeplanix_zxp_parts( $id, $c, $a ) {
	$P     = array();
	$sold  = 'verkocht' === $c['status'];
	$boat  = zeplanix_is_boot( $id );
	$name  = $c['title'];
	$gal   = $c['gallery'];
	$n     = count( $gal );
	$price = (float) $c['prijs'];

	/* ---- foto's (galerij met lightbox) ---- */
	$badge = '';
	if ( $sold ) {
		$badge = '<span class="st-tag st-sold">' . esc_html( zeplanix_t( 'verkocht' ) ) . '</span>';
	} elseif ( 'gereserveerd' === $c['status'] ) {
		$badge = '<span class="st-tag st-res">' . esc_html( zeplanix_t( 'gereserveerd' ) ) . '</span>';
	} elseif ( $c['oud'] > $price && $price > 0 ) {
		$badge = '<span class="st-tag st-drop">' . esc_html( zeplanix_l( 'Prijsdaling', 'Price drop', 'Baisse de prix', 'Preissenkung', 'Bajada de precio' ) ) . '</span>';
	}
	$slides = '';
	foreach ( $gal as $i => $aid ) {
		$bk      = wp_get_attachment_image_url( $aid, 'medium' ); // 1.46.0: zachte achtergrond als de foto niet het hele kader vult
		$slides .= '<figure class="zeplanix-slide" data-i="' . (int) $i . '"' . ( $bk ? ' style="' . esc_attr( '--bk:url("' . esc_url_raw( $bk ) . '")' ) . '"' : '' ) . '>' . wp_get_attachment_image(
			$aid,
			'large',
			false,
			array(
				'loading'       => $i ? 'lazy' : 'eager',
				'fetchpriority' => $i ? 'auto' : 'high',
				'sizes'         => '(max-width:1024px) 100vw, 62vw',
				'alt'           => $name . ( $i ? ' – ' . ( $i + 1 ) : '' ),
				'data-full'     => wp_get_attachment_image_url( $aid, 'full' ),
			)
		) . '</figure>';
	}
	if ( ! $gal ) {
		$slides = '<figure class="zeplanix-slide zeplanix-noimg">' . zeplanix_icon( 'car' ) . '</figure>';
	}
	$stage  = '<div class="zeplanix-stage dx-main">%OVERLAY%<div class="zeplanix-track" tabindex="0" aria-roledescription="carousel" aria-label="' . esc_attr( $name ) . '">' . $slides . '</div>' . $badge;
	if ( $n > 1 ) {
		$stage .= '<button type="button" class="zeplanix-nav zeplanix-prev" aria-label="' . esc_attr( zeplanix_t( 'vorige' ) ) . '">' . zeplanix_icon( 'left' ) . '</button><button type="button" class="zeplanix-nav zeplanix-next" aria-label="' . esc_attr( zeplanix_t( 'volgende' ) ) . '">' . zeplanix_icon( 'right' ) . '</button>';
	}
	$stage .= '<div class="zeplanix-stage-bar">' . ( $n ? '<span class="zeplanix-pill zeplanix-counter"><span><b class="zeplanix-cur">1</b>/' . (int) $n . '</span></span>' : '' ) . '<span class="zeplanix-stage-btns">';
	if ( $a['yt'] ) {
		$stage .= '<button type="button" class="zeplanix-pill zeplanix-btn-video" data-yt="' . esc_attr( $a['yt'] ) . '">' . zeplanix_icon( 'play' ) . esc_html( zeplanix_t( 'video' ) ) . '</button>';
	}
	if ( $n > 1 ) {
		$stage .= '<button type="button" class="zeplanix-pill zeplanix-btn-grid">' . zeplanix_icon( 'grid' ) . esc_html( zeplanix_t( 'fotos' ) ) . '</button>';
	}
	if ( $n ) {
		$stage .= '<button type="button" class="zeplanix-pill zeplanix-btn-full" aria-label="' . esc_attr( zeplanix_l( 'Volledig scherm', 'Full screen', 'Plein écran', 'Vollbild', 'Pantalla completa' ) ) . '">' . zeplanix_icon( 'expand' ) . '</button>';
	}
	$stage .= '</span></div><div class="zeplanix-progress"><i></i></div></div>';
	$thumbs = '';
	if ( $n > 1 ) {
		$thumbs = '<div class="zeplanix-thumbs dx-th" role="tablist">';
		foreach ( $gal as $i => $aid ) {
			$thumbs .= '<button type="button" class="zeplanix-thumb' . ( $i ? '' : ' on' ) . '" data-i="' . (int) $i . '" aria-label="' . esc_attr( 'Foto ' . ( $i + 1 ) ) . '">' . wp_get_attachment_image( $aid, 'medium', false, array( 'loading' => 'lazy', 'alt' => '' ) ) . '</button>';
		}
		$thumbs .= '</div>';
	}
	$P['stage']  = $stage;
	$P['thumbs'] = $thumbs;
	$P['stack']  = '';
	foreach ( $gal as $i => $aid ) {
		$P['stack'] .= '<button type="button" class="l2-shot" data-zxp-shot="' . (int) $i . '">' . ( $i ? '' : $badge ) . wp_get_attachment_image( $aid, 'large', false, array( 'loading' => $i > 1 ? 'lazy' : 'eager', 'sizes' => '(max-width:1024px) 100vw, 60vw', 'alt' => $name . ( $i ? ' – ' . ( $i + 1 ) : '' ) ) ) . '</button>';
	}

	/* ---- kop ---- */
	/* 2.1.4: in elke stijl dezelfde kop als Standaard (merk · jaar, titel). De uitvoering staat bij de gegevens. */
	$P['head'] = '<div class="dx-head"><div class="dx-eye">' . esc_html( trim( $c['merk'] . ( $c['jaar'] ? ' · ' . $c['jaar'] : '' ) ) ) . '</div><h1 class="dx-t">' . esc_html( $name ) . '</h1></div>';

	/* ---- bewaren / delen / vergelijken ---- */
	$t = '<div class="dx-tools" data-zx-tools data-id="' . (int) $id . '">';
	if ( zeplanix_mod( 'favorieten' ) ) {
		$t .= '<button type="button" data-zeplanix-fav aria-pressed="false" data-on="' . esc_attr( zeplanix_l( 'Bewaard', 'Saved', 'Enregistré', 'Gemerkt', 'Guardado' ) ) . '" data-off="' . esc_attr( zeplanix_l( 'Bewaren', 'Save', 'Enregistrer', 'Merken', 'Guardar' ) ) . '">' . zeplanix_icon( 'heart' ) . '<span>' . esc_html( zeplanix_l( 'Bewaren', 'Save', 'Enregistrer', 'Merken', 'Guardar' ) ) . '</span></button>';
	}
	$t .= '<button type="button" data-share="' . esc_url( $a['perma'] ) . '" data-title="' . esc_attr( $name ) . '">' . zeplanix_icon( 'share' ) . '<span>' . esc_html( zeplanix_t( 'delen' ) ) . '</span></button>';
	$t .= (string) apply_filters( 'zeplanix_page_tools', '', $id ); // 2.2.4: extra knoppen (bv. Vergelijken van Zeplanix One Pro)
	$t .= zeplanix_zxp_brand( $c['merk'] ); // 2.1.1: merklogo rechts naast Bewaren en Delen
	$P['tools'] = $t . '</div>';

	/* ---- gegevensvakjes (2.2.13: de dealer kiest ze zelf in Vormgeving › Gegevensvakjes) ---- */
	$s = '';
	foreach ( zeplanix_top_specs( $id ) as $x ) {
		$s .= '<div>' . zeplanix_icon( $x['icon'] ) . '<span>' . esc_html( $x['label'] ) . '</span><b>' . esc_html( $x['value'] ) . '</b></div>';
	}
	$P['specs'] = $s ? '<div class="dx-specs">' . $s . '</div>' : '';

	/* ---- troeven ---- */
	$hl = array();
	foreach ( zeplanix_troeven( $id ) as $k ) {
		$hl[] = zeplanix_troef_namen()[ $k ];
	}
	if ( ! $hl ) {
		foreach ( zeplanix_highlights( $c['opties'], 4 ) as $h ) {
			$hl[] = zeplanix_tr( $h );
		}
	}
	$h = '';
	foreach ( $hl as $x ) {
		$h .= '<span>' . zeplanix_zxp_star() . esc_html( $x ) . '</span>';
	}
	$P['hl'] = $h ? '<div class="dx-hl"><h4>' . esc_html( zeplanix_t( 'highlights' ) ) . '</h4><div>' . $h . '</div></div>' : '';

	/* ---- uitrusting ---- */
	$eq = array_slice( $c['opties'], 0, 12 );
	$e  = '';
	foreach ( $eq as $x ) {
		$e .= '<span>' . esc_html( zeplanix_tr( $x ) ) . '</span>';
	}
	if ( count( $c['opties'] ) > 12 ) {
		$e .= '<a href="#opties" data-zeplanix-scroll>+ ' . (int) ( count( $c['opties'] ) - 12 ) . '</a>';
	}
	$P['eq'] = $e ? '<div class="dx-eq"><h4>' . esc_html( zeplanix_l( 'Uitrusting', 'Equipment', 'Équipement', 'Ausstattung', 'Equipamiento' ) ) . '</h4><div class="dx-chips">' . $e . '</div></div>' : '';

	/* ---- prijs ---- */
	$vat = $c['btw'] ? zeplanix_t( $c['btw'] ) : zeplanix_vat_note(); // 1.42.3: geen vaste belofte meer
	$hist = '';
	if ( ! $sold && ! $boat ) {
		$hist = ( $a['cp'] && 'Car-Pass' === zeplanix_rapport() && zeplanix_opt( 'carpass_logo' ) ) ? zeplanix_carpass_badge( $a['cp'], 'zeplanix-cp dx-cp' ) : zeplanix_card_hist( $id, $a['cp'] );
	} // 2.1.1: historiekrapport rechts naast de prijs (alleen met link, of in landen waar elk tweedehands auto/bestelwagen er een heeft)
	$p    = '<div class="dx-price' . ( $hist ? ' has-hist' : '' ) . '"><span class="dx-pl">' . esc_html( zeplanix_label( 'prijs' ) ) . '</span>' . ( $hist ? '<span class="dx-hist">' . $hist . '</span>' : '' );
	if ( $sold ) {
		$p .= '<b>' . esc_html( zeplanix_t( 'verkocht' ) ) . '</b><small>' . esc_html( zeplanix_t( 'verkocht_sub' ) ) . '</small>';
	} elseif ( $price > 0 ) {
		$from = (string) apply_filters( 'zeplanix_zxp_price_from', '', $id, $price, $boat ); // Zeplanix One Pro: "vanaf … per maand"
		$p   .= ( $c['oud'] > $price ? '<s class="was">' . esc_html( zeplanix_price( $c['oud'] ) ) . '</s>' : '' ) . '<b>' . esc_html( zeplanix_price( $price ) ) . '</b><small>' . esc_html( $vat ) . '</small>' . ( $from ? '<em>' . $from . '</em>' : '' );
	} else {
		$p .= '<b>' . esc_html( zeplanix_t( 'op_aanvraag' ) ) . '</b>';
	}
	$P['price']   = $p . '</div>';
	$P['pricemini'] = ( $price > 0 && ! $sold ) ? ( $c['oud'] > $price ? '<s class="was">' . esc_html( zeplanix_price( $c['oud'] ) ) . '</s>' : '' ) . '<b>' . esc_html( zeplanix_price( $price ) ) . '</b><small>' . esc_html( $vat ) . '</small>' : '<b>' . esc_html( $sold ? zeplanix_t( 'verkocht' ) : zeplanix_t( 'op_aanvraag' ) ) . '</b>';

	/* ---- financiering ---- */
	$P['fin'] = ( ! $sold && $price > 0 && ! $boat ) ? (string) apply_filters( 'zeplanix_zxp_fin_html', '', $id, $price ) : ''; // Zeplanix One Pro

	/* ---- pakketten en opties ---- */
	$P['pk'] = ( ! $sold && $price > 0 && ! $boat ) ? (string) apply_filters( 'zeplanix_zxp_pk_html', '', $id, $price, $name ) : ''; // Zeplanix One Pro

	/* ---- contact ---- */
	$cta  = '<div class="dx-ctas"><a class="dx-cta is-wa" href="' . esc_url( $a['wa'] ) . '" target="_blank" rel="noopener">' . zeplanix_icon( 'whatsapp' ) . esc_html( zeplanix_t( $sold ? 'wa_zoek' : 'wa_cta' ) ) . '</a><div class="dx-2"><a href="' . esc_url( zeplanix_tel_link() ) . '">' . zeplanix_icon( 'phone' ) . esc_html( zeplanix_t( 'bellen' ) ) . '</a>';
	$cta .= ( ! $sold && zeplanix_mod( 'proefrit' ) ) ? '<a href="#proefrit" data-zeplanix-scroll>' . zeplanix_icon( 'wheel' ) . esc_html( zeplanix_afspraak_txt( $id ) ) . '</a>' : '<a href="' . esc_url( $a['aanbod'] ) . '">' . zeplanix_icon( 'grid' ) . esc_html( zeplanix_t( 'aanbod' ) ) . '</a>';
	$P['cta'] = $cta . '</div></div>';

	/* ---- zekerheden ---- */
	$ok = '<ul class="dx-ok">';
	if ( $a['gar'] ) {
		$ok .= '<li>' . zeplanix_icon( 'shield' ) . esc_html( $a['gar'] ) . '</li>';
	}
	if ( '1' === (string) zeplanix_opt( 'toon_factuur' ) ) { // 1.42.3: de dealer kiest
		$ok .= '<li>' . zeplanix_icon( 'doc' ) . esc_html( zeplanix_t( 'factuur' ) ) . '</li>';
	}
	if ( ! $boat && ( $a['cp'] || '1' === (string) zeplanix_opt( 'rapport_altijd' ) ) ) { // 2.1.1: staat het rapport al naast de prijs, dan verbergt de CSS deze regel (niet elke opbouw toont het prijsblok)
		$rep = '<span class="rep">' . zeplanix_icon( 'shield' ) . '<b>' . esc_html( zeplanix_rapport() ) . '</b>' . ( zeplanix_opt( 'land' ) ? '<i>' . esc_html( strtoupper( (string) zeplanix_opt( 'land' ) ) ) . '</i>' : '' ) . '</span>';
		$ok .= '<li class="is-rep">' . ( $a['cp'] ? '<a class="rep-a" href="' . esc_url( $a['cp'] ) . '" target="_blank" rel="noopener nofollow">' . $rep . '<span>' . esc_html( zeplanix_t( 'carpass_zie' ) ) . '</span></a>' : $rep . '<span>' . esc_html( zeplanix_l( 'inbegrepen', 'included', 'inclus', 'inklusive', 'incluido' ) ) . '</span>' ) . '</li>';
	}
	$adres = zeplanix_car_adres_html( $id, '1' === (string) zeplanix_opt( 'op_afspraak' ) ? ' · ' . zeplanix_t( 'pr_afspraak' ) : '' );
	if ( '' !== trim( wp_strip_all_tags( $adres ) ) ) {
		$ok .= '<li>' . zeplanix_icon( 'pin' ) . '<span>' . $adres . '</span></li>';
	}
	$P['ok'] = $ok . '</ul>';

	/* ---- adviseur + brochure (Zeplanix One Pro) ---- */
	$P['adv'] = (string) apply_filters( 'zeplanix_zxp_adv_html', '', $id, $sold, $name );
	$P = (array) apply_filters( 'zeplanix_zxp_parts', $P, $id, $c ); // 1.42.0: o.a. Rent (huurprijs in het prijsblok)
	return $P;
}

/**
 * 2.1.1 – Merk naast Bewaren en Delen: het ingestelde merklogo, anders de beginletters.
 * Decoratief (de merknaam staat al in de kop), daarom aria-hidden.
 */
function zeplanix_zxp_brand( $merk ) {
	$merk = trim( (string) $merk );
	if ( '' === $merk || ! apply_filters( 'zeplanix_zxp_show_brand', true ) ) {
		return '';
	}
	$logo = zeplanix_logo( $merk, 'dx-brand-img' );
	if ( $logo ) {
		return '<span class="dx-brand has-logo" aria-hidden="true">' . $logo . '</span>';
	}
	$w  = preg_split( '/[\s\-]+/u', $merk, -1, PREG_SPLIT_NO_EMPTY );
	$in = count( $w ) > 1 ? mb_substr( $w[0], 0, 1 ) . mb_substr( $w[1], 0, 1 ) : ( mb_strlen( $merk ) <= 3 ? $merk : mb_substr( $merk, 0, 2 ) );
	return '<span class="dx-brand' . ( mb_strlen( $in ) > 2 ? ' is-3' : '' ) . '" aria-hidden="true"><b>' . esc_html( zeplanix_upper( $in ) ) . '</b></span>';
}

/** Vergelijkbare voertuigen (zelfde soort, prijs het dichtst bij). */
function zeplanix_zxp_sim( $id, $c ) {
	/* 2.2.27: het eigen voertuig wordt hieronder weggefilterd (geen post__not_in: trager bij grote voorraden) */
	$all  = get_posts( array( 'post_type' => ZEPLANIX_PT, 'posts_per_page' => 61, 'no_found_rows' => true, 'post_status' => 'publish' ) );
	$soort = zeplanix_soort( $id );
	$p     = (float) $c['prijs'];
	$all   = array_values( array_filter( $all, function ( $x ) use ( $soort, $id ) {
		return (int) $x->ID !== (int) $id && zeplanix_soort( $x->ID ) === $soort && 'verkocht' !== zeplanix_status( $x->ID ) && zeplanix_for_sale( $x->ID );
	} ) );
	usort( $all, function ( $a, $b ) use ( $p ) {
		return abs( (float) zeplanix_get( $a->ID, 'prijs' ) - $p ) <=> abs( (float) zeplanix_get( $b->ID, 'prijs' ) - $p );
	} );
	$all = array_slice( $all, 0, 3 );
	if ( ! $all ) {
		return '';
	}
	$o = '<div class="dx-sim"><h4>' . esc_html( zeplanix_l( 'Vergelijkbare voertuigen', 'Similar vehicles', 'Véhicules similaires', 'Ähnliche Fahrzeuge', 'Vehículos similares' ) ) . '</h4><div>';
	foreach ( $all as $x ) {
		$g   = zeplanix_gallery_ids( $x->ID );
		$pr  = (float) zeplanix_get( $x->ID, 'prijs' );
		$o  .= '<a href="' . esc_url( get_permalink( $x->ID ) ) . '"><span class="sp">' . ( $g ? wp_get_attachment_image( $g[0], 'medium_large', false, array( 'loading' => 'lazy', 'alt' => '' ) ) : '<span class="zeplanix-sim-noimg" aria-hidden="true">' . zeplanix_icon( 'camera' ) . '</span>' ) . '</span><b>' . esc_html( get_the_title( $x->ID ) ) . '</b><small>' . esc_html( $pr > 0 ? zeplanix_price( $pr ) : zeplanix_t( 'op_aanvraag' ) ) . '</small></a>';
	}
	return $o . '</div></div>';
}

/** Volledige opbouw per stijl, zoals in de showroom. */
function zeplanix_zxp_render( $id, $c, $a ) {
	$P   = zeplanix_zxp_parts( $id, $c, $a );
	$L   = zeplanix_zxp_layout();
	$gal = function ( $extra_cls = '', $overlay = '' ) use ( $P ) {
		return '<div class="zeplanix-gal zx-gal ' . $extra_cls . '" data-zeplanix-gallery>' . str_replace( '%OVERLAY%', $overlay, $P['stage'] ) . $P['thumbs'] . '</div>';
	};
	$acc = function ( $title, $body, $open, $cls ) {
		return $body ? '<details class="' . $cls . '"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( $title ) . '</summary><div>' . $body . '</div></details>' : '';
	};
	$tl  = array(
		'hl'    => zeplanix_t( 'highlights' ),
		'eq'    => zeplanix_l( 'Uitrusting', 'Equipment', 'Équipement', 'Ausstattung', 'Equipamiento' ),
		'pk'    => zeplanix_l( 'Pakketten en opties', 'Packages and options', 'Packs et options', 'Pakete und Optionen', 'Paquetes y opciones' ),
		'fin'   => zeplanix_l( 'Financiering', 'Financing', 'Financement', 'Finanzierung', 'Financiación' ),
		'specs' => zeplanix_t( 'specs' ),
		'ov'    => zeplanix_l( 'Overzicht', 'Overview', 'Aperçu', 'Übersicht', 'Resumen' ),
	);
	/* Modern 2 en 3, Luxe 1-3 en Klassiek: opbouw uit Zeplanix One Pro. */
	$pro = apply_filters( 'zeplanix_zxp_layout_html', null, $L, $P, $gal, $acc, $tl, $id, $c );
	if ( null !== $pro ) {
		return '<div class="dz dz-' . esc_attr( $L ) . '">' . $pro . '</div>';
	}
	switch ( $L ) {
		case 'classic': // 2.1.6: Klassiek zit in de gratis plugin
			$h = $gal() . '<div class="dz-cols"><div class="dz-l">' . $P['head'] . $P['tools'] . $P['specs'] . $P['hl'] . $P['eq'] . $P['pk'] . '</div><div class="dz-r">' . $P['price'] . $P['fin'] . $P['cta'] . $P['ok'] . $P['adv'] . '</div></div>';
			break;
		case 'basic':
			$h = '<div class="ap-hd">' . $P['head'] . $P['price'] . $P['cta'] . $P['tools'] . '</div>' . $gal() . $P['hl'] . $P['specs'] . $P['pk'] . $P['fin'] . $P['eq'] . $P['ok'] . $P['adv'];
			break;
		default:
			$h = '<div class="dz-cols"><div class="dz-l">' . $gal() . $P['hl'] . $P['eq'] . $P['pk'] . '</div><div class="dz-r">' . $P['head'] . $P['tools'] . $P['specs'] . '<div class="dz-panel">' . $P['price'] . $P['fin'] . $P['cta'] . $P['ok'] . $P['adv'] . '</div></div></div>';
	}
	return '<div class="dz dz-' . esc_attr( $L ) . '">' . $h . '</div>';
}

/* 2.1.1: laatste laag voor alle wagenpagina's (volle breedte, WhatsApp, gegevens, kaart). Na de stijlen en de thema's. */
add_action( 'wp_enqueue_scripts', function () {
	if ( is_singular( ZEPLANIX_PT ) && function_exists( 'zeplanix_use_template' ) && zeplanix_use_template() ) {
		wp_enqueue_style( 'zeplanix-wagenpagina-plus', ZEPLANIX_URL . 'assets/wagenpagina-plus.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	}
}, 100 );

/* Stijl + gedrag laden op de wagenpagina. */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( ZEPLANIX_PT ) || ! function_exists( 'zeplanix_use_template' ) || ! zeplanix_use_template() || zeplanix_zxp_is_std() ) {
		return;
	}
	wp_enqueue_style( 'zeplanix-wagenpagina', ZEPLANIX_URL . 'assets/wagenpagina.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	wp_enqueue_script( 'zeplanix-wagenpagina', ZEPLANIX_URL . 'assets/wagenpagina.js', array( 'zeplanix' ), ZEPLANIX_VERSION, true );
}, 30 );

/* Tijdelijk niet beschikbaar: pagina blijft bereikbaar (oude links werken), maar Google indexeert ze niet.
 * 2.1.11: via de robots-API van WordPress, zodat er maar één robots-tag is. Een eigen tag alleen als een SEO-plugin die API uitschakelt. */
function zeplanix_pauze_noindex() {
	return is_singular( ZEPLANIX_PT ) && 'pauze' === zeplanix_modus( get_queried_object_id() );
}
add_filter( 'wp_robots', function ( $robots ) {
	if ( zeplanix_pauze_noindex() ) {
		unset( $robots['index'] );
		$robots['noindex'] = true;
		if ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}
	}
	return $robots;
} );
add_action( 'wp_head', function () {
	if ( zeplanix_pauze_noindex() && false === has_action( 'wp_head', 'wp_robots' ) ) {
		echo '<meta name="robots" content="noindex,follow">' . "\n";
	}
}, 1 );


/* ===================================================================== 2.2.13: gegevensvakjes bovenaan, zelf te kiezen */

/** Gegevens die in een vakje kunnen (sleutel => naam in het beheer). */
function zeplanix_vakjes_keuzes() {
	$f   = zeplanix_fields();
	$out = array();
	foreach ( array( 'bouwjaar', 'inschrijving', 'km', 'uren', 'brandstof', 'transmissie', 'vermogen', 'carrosserie', 'aandrijving', 'kleur', 'interieur', 'deuren', 'zitplaatsen', 'eigenaars', 'euronorm', 'co2', 'motorinhoud', 'batterij', 'bereik', 'laadvolume', 'laadvermogen', 'slaapplaatsen', 'lengte', 'conditie' ) as $k ) {
		if ( isset( $f[ $k ] ) ) {
			$out[ $k ] = preg_replace( '/\s*\(.*\)$/', '', $f[ $k ][0] );
		}
	}
	return $out;
}

/** Standaardvolgorde per soort voertuig; daarna de gegevens die een leeg vakje aanvullen. */
function zeplanix_vakjes_auto( $id ) {
	if ( function_exists( 'zeplanix_is_boot' ) && zeplanix_is_boot( $id ) ) {
		$a = array( 'bouwjaar', 'uren', 'lengte', 'brandstof', 'vermogen', 'transmissie' );
	} elseif ( function_exists( 'zeplanix_uses_hours' ) && zeplanix_uses_hours( $id ) ) {
		$a = array( 'bouwjaar', 'uren', 'brandstof', 'transmissie', 'vermogen', 'carrosserie' );
	} else {
		$a = array( 'bouwjaar', 'km', 'brandstof', 'transmissie', 'vermogen', 'carrosserie' );
	}
	return array_values( array_unique( array_merge( $a, array( 'kleur', 'zitplaatsen', 'deuren', 'aandrijving', 'euronorm', 'eigenaars', 'motorinhoud', 'co2', 'inschrijving' ) ) ) );
}

/** Keuze van de dealer: 6 vakjes, elk '' (automatisch), 'geen' of een gegeven. */
function zeplanix_vakjes_slots() {
	$o   = (array) get_option( 'zeplanix_settings', array() );
	$ok  = zeplanix_vakjes_keuzes();
	$out = array();
	for ( $i = 1; $i <= 6; $i++ ) {
		$v       = isset( $o[ 'vakje_' . $i ] ) ? (string) $o[ 'vakje_' . $i ] : '';
		$out[ $i ] = ( 'geen' === $v || isset( $ok[ $v ] ) ) ? $v : '';
	}
	return $out;
}

/**
 * De vakjes bovenaan voor dit voertuig: [ key, icon, label, value ].
 * Een gekozen gegeven dat bij dit voertuig leeg is, wordt aangevuld met het volgende standaardgegeven (nooit een gat).
 * $short = kort vermogen ("131 pk") voor de opbouwen met smalle vakjes.
 */
function zeplanix_top_specs( $id, $short = false ) {
	$auto  = zeplanix_vakjes_auto( $id );
	$hours = ( function_exists( 'zeplanix_uses_hours' ) && zeplanix_uses_hours( $id ) ) || ( function_exists( 'zeplanix_is_boot' ) && zeplanix_is_boot( $id ) );
	$want  = array();
	foreach ( zeplanix_vakjes_slots() as $i => $v ) {
		if ( 'geen' === $v ) {
			continue;
		}
		$k = '' === $v ? $auto[ $i - 1 ] : $v;
		if ( 'km' === $k && $hours ) {
			$k = 'uren'; // boten en machines: draaiuren in plaats van kilometers
		}
		$want[] = $k;
	}
	$icons = function_exists( 'zeplanix_spec_keys' ) ? zeplanix_spec_keys() : array();
	$val   = function ( $k ) use ( $id, $short ) {
		if ( 'km' === $k && function_exists( 'zeplanix_has_meter' ) && ! zeplanix_has_meter( $id ) ) {
			return '';
		}
		if ( 'vermogen' === $k ) {
			$kw = zeplanix_get( $id, 'vermogen' );
			return '' !== (string) $kw ? zeplanix_vermogen_txt( $kw, $short ) : '';
		}
		if ( in_array( $k, array( 'onderhoud', 'ongevalvrij', 'rijklaar' ), true ) ) {
			return '';
		}
		return (string) zeplanix_spec_value( $id, $k );
	};
	$label = function ( $k ) {
		if ( 'km' === $k ) {
			return zeplanix_l( 'Kilometerstand', 'Mileage', 'Kilométrage', 'Kilometerstand', 'Kilometraje' );
		}
		if ( 'vermogen' === $k ) {
			return zeplanix_l( 'Vermogen', 'Power', 'Puissance', 'Leistung', 'Potencia' );
		}
		return zeplanix_label( $k );
	};
	$out  = array();
	$used = array();
	$add  = function ( $k ) use ( &$out, &$used, $val, $label, $icons ) {
		if ( isset( $used[ $k ] ) ) {
			return false;
		}
		$v = $val( $k );
		if ( '' === $v ) {
			return false;
		}
		$used[ $k ] = true;
		$out[]      = array(
			'key'   => $k,
			'icon'  => isset( $icons[ $k ] ) ? $icons[ $k ] : 'check',
			'label' => $label( $k ),
			'value' => $v,
		);
		return true;
	};
	$gekozen = array_flip( $want );
	foreach ( $want as $k ) {
		if ( $add( $k ) ) {
			continue;
		}
		/* leeg (of dubbel) bij dit voertuig: op dezelfde plek het volgende standaardgegeven dat niet elders gekozen is */
		foreach ( $auto as $a ) {
			$a = 'km' === $a && $hours ? 'uren' : $a;
			if ( ! isset( $gekozen[ $a ] ) && $add( $a ) ) {
				break;
			}
		}
	}
	return (array) apply_filters( 'zeplanix_top_specs', $out, $id );
}
