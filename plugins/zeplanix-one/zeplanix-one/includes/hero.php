<?php
/**
 * [zeplanix_hero]     grote homepage-slider: welkomstbeeld + uitgelichte wagens, met zoekbalk eronder.
 * [zeplanix_zoekbalk] losse zoekbalk (merk + prijs) die naar het aanbod met filters gaat.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function zeplanix_hero_cars( $n ) {
	$feat  = array();
	$other = array();
	foreach ( zeplanix_all_cars() as $p ) {
		if ( 'verkocht' === zeplanix_status( $p->ID ) || ! zeplanix_gallery_ids( $p->ID ) ) {
			continue;
		}
		if ( '1' === zeplanix_get( $p->ID, 'uitgelicht' ) ) {
			$feat[] = $p;
		} else {
			$other[] = $p;
		}
	}
	return array_slice( array_merge( $feat, $other ), 0, $n );
}

/** Zoekbalk-HTML. */
function zeplanix_searchbar_html( $extra_class = '' ) {
	$en     = zeplanix_is_en();
	$merken = array();
	$data   = array();
	foreach ( zeplanix_all_cars() as $p ) {
		if ( 'verkocht' === zeplanix_status( $p->ID ) ) {
			continue;
		}
		$m = zeplanix_get( $p->ID, 'merk' );
		if ( $m ) {
			$merken[ $m ] = isset( $merken[ $m ] ) ? $merken[ $m ] + 1 : 1;
		}
		$data[] = array( $m, (float) zeplanix_get( $p->ID, 'prijs' ) );
		$maxp   = max( isset( $maxp ) ? $maxp : 0, (float) zeplanix_get( $p->ID, 'prijs' ) );
	}
	$steps = array();
	foreach ( array( 20000, 30000, 40000, 50000, 60000, 75000, 100000, 150000 ) as $st ) {
		if ( isset( $maxp ) && $st < $maxp * 1.2 ) {
			$steps[] = $st;
		}
	}
	arsort( $merken );
	$merken = array_slice( $merken, 0, 5, true );
	$url    = zeplanix_lang_url( zeplanix_opt( 'aanbod_url' ) );
	$h      = '<form class="zeplanix zeplanix-sbar ' . esc_attr( $extra_class ) . '" action="' . esc_url( $url ) . '" method="get" data-zeplanix-sbar data-cars="' . esc_attr( wp_json_encode( $data ) ) . '">';
	if ( zeplanix_lang_base() !== zeplanix_lang() ) {
		$h .= '<input type="hidden" name="lang" value="' . esc_attr( zeplanix_lang() ) . '">';
	}
	$h .= '<input type="hidden" name="merk" value="">';
	$h .= '<div class="zeplanix-sbar-brands" role="group" aria-label="' . esc_attr( zeplanix_l( 'Kies een merk', 'Choose a make', 'Choisissez une marque', 'Marke wählen' , 'Elija una marca') ) . '">';
	$h .= '<button type="button" class="on" aria-pressed="true" data-merk="">' . esc_html( zeplanix_l( 'Alle merken', 'All makes', 'Toutes les marques', 'Alle Marken' , 'Todas las marcas') ) . '</button>';
	foreach ( $merken as $m => $cnt ) {
		$logo = zeplanix_logo( $m, 'zeplanix-sbar-logo' );
		$h   .= '<button type="button" aria-pressed="false" data-merk="' . esc_attr( $m ) . '">' . $logo . '<span>' . esc_html( $m ) . '</span></button>';
	}
	$h .= '</div><div class="zeplanix-sbar-right"><select name="maxprijs" aria-label="' . esc_attr( zeplanix_t( 'max_prijs' ) ) . '"><option value="">' . esc_html( zeplanix_t( 'max_prijs' ) ) . '</option>';
	foreach ( $steps as $s ) {
		$h .= '<option value="' . esc_attr( $s ) . '">' . esc_html( zeplanix_price( $s ) ) . '</option>';
	}
	$h .= '</select><button type="submit" class="zeplanix-sbar-go">' . zeplanix_icon( 'search' ) . '<span data-zeplanix-sbar-label>' . esc_html( sprintf( zeplanix_t( 'toon' ), count( $data ) ) ) . '</span></button></div></form>';
	return $h;
}

add_shortcode( 'zeplanix_zoekbalk', function () {
	wp_enqueue_style( 'zeplanix' );
	wp_enqueue_script( 'zeplanix' );
	return wp_kses( zeplanix_searchbar_html(), zeplanix_kses_html() ); // 2.2.9
} );

/** [zeplanix_hero wagens="3" zoekbalk="ja"] */
add_shortcode( 'zeplanix_hero', function ( $atts ) {
	return wp_kses( zeplanix_hero_html( $atts ), zeplanix_kses_html() ); // 2.2.9: alles wat terugkomt is opgeschoond
} );

/** HTML van [zeplanix_hero]. */
function zeplanix_hero_html( $atts ) {
	$a  = shortcode_atts( array( 'wagens' => 3, 'zoekbalk' => 'ja', 'beeld' => '', 'titel' => '', 'tekst' => '', 'breedte' => '' ), $atts, 'zeplanix_hero' );
	wp_enqueue_style( 'zeplanix' );
	wp_enqueue_script( 'zeplanix' );
	$en    = zeplanix_is_en();
	$cars  = zeplanix_hero_cars( (int) $a['wagens'] );
	$img   = $a['beeld'] ? $a['beeld'] : zeplanix_opt( 'hero_beeld' );
	$nm    = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( zeplanix_name() ) : strtoupper( zeplanix_name() );
	$title = $a['titel'] ? $a['titel'] : zeplanix_l( zeplanix_opt( 'hero_titel' ) ? zeplanix_opt( 'hero_titel' ) : 'Welkom bij ' . $nm, 'Welcome to ' . $nm, 'Bienvenue chez ' . $nm, 'Willkommen bei ' . $nm , 'Bienvenido a ' . $nm);
	$text  = $a['tekst'] ? $a['tekst'] : zeplanix_l( zeplanix_opt( 'hero_tekst' ) ? zeplanix_opt( 'hero_tekst' ) : 'Vind de perfecte wagen die past bij uw behoeften en stijl. Ontdek ons zorgvuldig geselecteerd aanbod.', 'Find the perfect car that matches your needs and style. Discover our carefully selected inventory.', 'Trouvez le véhicule parfait, adapté à vos besoins et à votre style. Découvrez notre sélection soigneusement choisie.', 'Finden Sie das perfekte Fahrzeug für Ihre Wünsche und Ihren Stil. Entdecken Sie unsere sorgfältig ausgewählten Fahrzeuge.' , 'Encuentre el coche perfecto para sus necesidades y su estilo. Descubra nuestra oferta cuidadosamente seleccionada.');
	$aanbod = zeplanix_lang_url( zeplanix_opt( 'aanbod_url' ) );
	$slides = array();

	/* 1. welkom */
	$bg = '';
	if ( $img ) {
		$aid = attachment_url_to_postid( $img );
		$bg  = $aid ? wp_get_attachment_image( $aid, 'full', false, array( 'class' => 'zeplanix-hs-bg', 'sizes' => '100vw', 'fetchpriority' => 'high', 'loading' => 'eager', 'alt' => '' ) ) : '<img class="zeplanix-hs-bg" src="' . esc_url( $img ) . '" alt="" fetchpriority="high">';
	} elseif ( $cars ) {
		$g  = zeplanix_gallery_ids( $cars[0]->ID );
		$bg = wp_get_attachment_image( $g[0], 'full', false, array( 'class' => 'zeplanix-hs-bg', 'sizes' => '100vw', 'fetchpriority' => 'high', 'loading' => 'eager', 'alt' => '' ) );
	}
	$s  = '<article class="zeplanix-hs is-on is-first" data-label="' . esc_attr( zeplanix_l( 'Welkom', 'Welcome', 'Bienvenue', 'Willkommen' , 'Bienvenido') ) . '">' . $bg . '<div class="zeplanix-hs-shade"></div><div class="zeplanix-w zeplanix-hs-in">';
	$s .= '<span class="zeplanix-kick zeplanix-hs-a">' . esc_html( zeplanix_opt( 'hero_kicker' ) ? zeplanix_opt( 'hero_kicker' ) : zeplanix_name() ) . '</span><h1 class="zeplanix-hs-title zeplanix-hs-a">' . esc_html( $title ) . '</h1><p class="zeplanix-hs-text zeplanix-hs-a">' . esc_html( $text ) . '</p>';
	$s .= '<div class="zeplanix-hs-btns zeplanix-hs-a"><a class="zeplanix-btn is-wa" href="' . esc_url( $aanbod ) . '">' . esc_html( zeplanix_l( 'Ons aanbod', 'Our inventory', 'Nos véhicules', 'Unsere Fahrzeuge' , 'Nuestros vehículos') ) . zeplanix_icon( 'arrow' ) . '</a><a class="zeplanix-btn is-glass" href="' . esc_url( zeplanix_lang_url( zeplanix_opt( 'contact_url' ) ) ) . '">' . esc_html( zeplanix_l( 'Contact', 'Contact', 'Contact', 'Kontakt' , 'Contacto') ) . '</a></div></div></article>';
	$slides[] = $s;

	/* 2. uitgelichte / recente wagens */
	foreach ( $cars as $i => $p ) {
		$c  = zeplanix_car( $p->ID );
		$g  = $c['gallery'];
		$bg = wp_get_attachment_image( $g[0], 'full', false, array( 'class' => 'zeplanix-hs-bg', 'sizes' => '100vw', 'loading' => 'lazy', 'alt' => $c['title'] ) );
		$sub = zeplanix_get( $p->ID, 'uitvoering' );
		$s  = '<article class="zeplanix-hs is-car" data-label="' . esc_attr( $c['short'] ) . '">' . $bg . '<div class="zeplanix-hs-shade"></div><div class="zeplanix-w zeplanix-hs-in">';
		$s .= '<span class="zeplanix-kick zeplanix-hs-a">' . esc_html( $c['featured'] ? ( zeplanix_l( 'Uitgelicht', 'Featured', 'En vedette', 'Empfohlen' , 'Destacado') ) : zeplanix_t( 'nieuw_binnen' ) ) . ' · ' . esc_html( $c['merk'] ) . '</span>';
		$s .= '<h2 class="zeplanix-hs-title zeplanix-hs-a">' . esc_html( $c['short'] ) . '</h2>';
		if ( $sub ) {
			$s .= '<p class="zeplanix-hs-text zeplanix-hs-a">' . esc_html( $sub ) . '</p>';
		}
		$chips = array_filter( array( $c['jaar'], $c['km'] ? zeplanix_dist( $c['km'] ) : '', zeplanix_tr( $c['brandstof'] ), zeplanix_tr( $c['trans'] ) ) );
		if ( $chips ) {
			$s .= '<div class="zeplanix-hs-chips zeplanix-hs-a"><span>' . implode( '</span><span>', array_map( 'esc_html', $chips ) ) . '</span></div>';
		}
		if ( $c['prijs'] ) {
			$s .= '<div class="zeplanix-hs-price zeplanix-hs-a"><small>' . esc_html( zeplanix_l( 'Prijs', 'Price', 'Prix', 'Preis' , 'Precio') ) . '</small><b>' . esc_html( zeplanix_price( $c['prijs'] ) ) . '</b><em>' . esc_html( zeplanix_vat_note() ) . '</em></div>';
		}
		$s .= '<div class="zeplanix-hs-btns zeplanix-hs-a"><a class="zeplanix-btn is-wa" href="' . esc_url( $c['url'] ) . '">' . esc_html( zeplanix_l( 'Bekijk wagen', 'View car', 'Voir le véhicule', 'Fahrzeug ansehen' , 'Ver vehículo') ) . zeplanix_icon( 'arrow' ) . '</a><a class="zeplanix-btn is-glass" href="' . esc_url( $c['url'] . '#proefrit' ) . '">' . zeplanix_icon( 'wheel' ) . esc_html( zeplanix_l( 'Proefrit', 'Test drive', 'Essai', 'Probefahrt' , 'Prueba') ) . '</a></div></div></article>';
		$slides[] = $s;
	}

	$h  = '<section class="zeplanix zeplanix-hero2' . esc_attr( zeplanix_breedte_class( $a['breedte'] ) ) . ( 'ja' === $a['zoekbalk'] ? ' has-sbar' : '' ) . '" data-zeplanix-hero aria-roledescription="carousel">';
	$h .= '<div class="zeplanix-hs-stage">' . implode( '', $slides );
	if ( count( $slides ) > 1 ) {
		$h .= '<div class="zeplanix-w zeplanix-hs-ui"><div class="zeplanix-hs-tabs">';
		foreach ( $slides as $i => $x ) {
			$lab = preg_match( '/data-label="([^"]*)"/', $x, $mm ) ? html_entity_decode( $mm[1], ENT_QUOTES, 'UTF-8' ) : (string) ( $i + 1 );
			$h  .= '<button type="button" class="' . ( $i ? '' : 'on' ) . '" data-i="' . (int) $i . '" aria-label="' . esc_attr( ( zeplanix_l( 'Dia: ', 'Slide: ', 'Diapositive : ', 'Folie: ' , 'Diapositiva: ') ) . $lab ) . '" aria-current="' . ( $i ? 'false' : 'true' ) . '"><i><b></b></i><span>' . esc_html( $lab ) . '</span></button>';
		}
		$h .= '</div><div class="zeplanix-hs-arrows"><button type="button" class="zeplanix-hs-prev" aria-label="' . esc_attr( zeplanix_t( 'vorige' ) ) . '">' . zeplanix_icon( 'left' ) . '</button><button type="button" class="zeplanix-hs-next" aria-label="' . esc_attr( zeplanix_t( 'volgende' ) ) . '">' . zeplanix_icon( 'right' ) . '</button></div></div>';
	}
	$h .= '</div>';
	if ( 'ja' === $a['zoekbalk'] ) {
		$cp  = 'Car-Pass' === zeplanix_rapport() ? zeplanix_mini( zeplanix_opt( 'carpass_logo' ), 100 ) : '';
		$usp = array(
			array( 'check', '1' === (string) zeplanix_opt( 'usp_inspectie' ) ? zeplanix_l( '40-punten inspectie', '40-point inspection', 'Inspection en 40 points', '40-Punkte-Inspektion' , 'Inspección de 40 puntos') : '' ),
			array( 'shield', zeplanix_opt( 'garantie' ) ),
			array( 'cp', '1' === (string) zeplanix_opt( 'rapport_altijd' ) ? zeplanix_rapport_txt( zeplanix_l( 'Car-Pass bij elke wagen', 'Car-Pass with every car', 'Car-Pass pour chaque véhicule', 'Car-Pass zu jedem Fahrzeug' , 'Car-Pass con cada vehículo') ) : '' ),
			array( 'whatsapp', zeplanix_l( 'Snel antwoord via WhatsApp', 'Quick answer via WhatsApp', 'Réponse rapide via WhatsApp', 'Schnelle Antwort per WhatsApp' , 'Respuesta rápida por WhatsApp') ),
		);
		$h .= '<div class="zeplanix-w zeplanix-hs-sbar">' . zeplanix_searchbar_html( 'is-floating' ) . '<ul class="zeplanix-hs-usp">';
		foreach ( $usp as $u ) {
			if ( '' === trim( (string) $u[1] ) ) {
				continue;
			}
			if ( 'cp' === $u[0] ) {
				$ic = $cp ? '<img class="zeplanix-usp-cp" src="' . esc_url( $cp ) . '" alt="Car-Pass" width="44" height="20" style="width:44px!important;height:20px!important;max-width:44px!important;object-fit:contain" loading="lazy">' : zeplanix_icon( 'doc' );
			} else {
				$ic = zeplanix_icon( $u[0] );
			}
			if ( 'whatsapp' === $u[0] ) {
				$h .= '<li><a href="' . esc_url( zeplanix_wa_link( '' ) ) . '" target="_blank" rel="noopener" class="zeplanix-hs-wa">' . $ic . esc_html( $u[1] ) . '</a></li>';
			} else {
				$h .= '<li>' . $ic . esc_html( $u[1] ) . '</li>';
			}
		}
		$h .= '</ul></div>';
	}
	return $h . '</section>';
}
