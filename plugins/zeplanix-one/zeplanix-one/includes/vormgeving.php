<?php
/**
 * 1.44.0 – Vormgeving: visuele editor met live voorbeeld.
 * Links duidelijke keuzes per onderdeel (Opmaak, Kleuren, Tekst, Knoppen, Aanbod), rechts de echte voertuigpagina of het aanbod
 * in een venster dat meteen meekleurt. Wijs je een keuze aan, dan licht het onderdeel op in het voorbeeld; klik je in het voorbeeld
 * op een onderdeel, dan opent de bijbehorende keuze.
 *
 * Opslag: optie zeplanix_design (kleuren, groottes, vorm) en de bestaande instellingen pagina_stijl, thema_modern, thema_luxe,
 * lettertype, weergave en accent in zeplanix_settings. Met Zeplanix One Pro komt de CSS in de kop van de pagina (handle zeplanix-design, wp_add_inline_style).
 */
defined( 'ABSPATH' ) || exit;

/** Opgeslagen ontwerpkeuzes. */
function zeplanix_design() {
	$d = get_option( 'zeplanix_design', array() );
	return is_array( $d ) ? $d : array();
}

/**
 * Alle keuzes: sleutel => [groep, label, uitleg, type, css-sjabloon, markeren (selector in het voorbeeld), keuzes (bij select)].
 * In het sjabloon staat {v} voor de waarde en {sleutel} voor een andere keuze (de regel geldt alleen als die ook ingevuld is).
 */
function zeplanix_design_controls() {
	/* 2.2.2: de gratis plugin heeft zelf geen ontwerpkeuzes. Zeplanix One Pro levert ze (titel, uitleg, CSS) via deze filter. */
	return (array) apply_filters( 'zeplanix_design_controls', array() );
}

/** Groepen in de editor (in deze volgorde). */
function zeplanix_design_groups() {
	return array(
		'opmaak'      => array( 'Opmaak', 'De basis: hoe je voertuigpagina en je aanbod eruitzien.' ),
		'ontwerp'     => array( 'Kant-en-klare ontwerpen', 'Eén klik zet alle kleuren. Daarna kun je alles nog aanpassen.' ),
		'kleur'       => array( 'Kleuren van de voertuigpagina', 'Wijs een keuze aan: het onderdeel licht op in het voorbeeld.' ),
		'aanbodkleur' => array( 'Kleuren van het aanbod', 'De pagina met al je voertuigen.' ),
		'tekst'       => array( 'Tekst', 'Lettertype en groottes.' ),
		'knop'        => array( 'Knoppen', 'Vorm en grootte van de knoppen.' ),
		'aanbod'      => array( 'Indeling van het aanbod', 'Hoe de kaarten naast elkaar staan.' ),
	);
}

/** Kant-en-klare ontwerpen (alleen kleuren; leeg = de standaard van de gekozen opmaak). */
function zeplanix_design_presets() {
	/* 2.2.2: kant-en-klare ontwerpen komen alleen uit Zeplanix One Pro. */
	return (array) apply_filters( 'zeplanix_design_presets', array() );
}

/** Opgeschoonde waarden (alleen bekende sleutels en geldige waarden). */
function zeplanix_design_clean( $raw ) {
	$out = array();
	foreach ( zeplanix_design_controls() as $k => $c ) {
		$val = isset( $raw[ $k ] ) ? trim( (string) $raw[ $k ] ) : '';
		if ( '' === $val ) {
			continue;
		}
		if ( 'color' === $c[3] ) {
			$val = sanitize_hex_color( $val );
		} elseif ( ! isset( $c[6][ $val ] ) ) {
			$val = '';
		}
		if ( $val ) {
			$out[ $k ] = $val;
		}
	}
	return $out;
}

/* ---------- voorkant: CSS in de kop, en het voorbeeldvenster ---------- */
/**
 * 2.2.27: het voorbeeldvenster van Vormgeving. Eén functie controleert eerst de nonce (zeplanixVG.pv), dan de rechten,
 * en leest pas daarna de voorbeeldkeuzes (pv_*). Geeft null terug buiten het voorbeeldvenster.
 */
function zeplanix_vg_preview_args() {
	static $args = false;
	if ( false !== $args ) {
		return $args;
	}
	if ( ! did_action( 'init' ) ) {
		return null;
	}
	$args = null;
	if ( ! isset( $_GET['zeplanix_pv'] ) ) {
		return $args;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['zeplanix_pv'] ) ), 'zeplanix_pv' ) ) {
		return $args;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return $args;
	}
	$args = array();
	foreach ( array( 'pagina_stijl', 'thema_modern', 'thema_luxe', 'lettertype', 'weergave', 'accent', 'vakje_1', 'vakje_2', 'vakje_3', 'vakje_4', 'vakje_5', 'vakje_6' ) as $k ) { // 2.2.13: + gegevensvakjes
		if ( isset( $_GET[ 'pv_' . $k ] ) && is_scalar( $_GET[ 'pv_' . $k ] ) ) {
			$args[ $k ] = sanitize_text_field( wp_unslash( $_GET[ 'pv_' . $k ] ) );
		}
	}
	return $args;
}

function zeplanix_vg_preview() {
	return null !== zeplanix_vg_preview_args();
}

/* In het voorbeeldvenster: de keuzes die een nieuwe pagina vragen (opmaak, stijl, lettertype, weergave, accent) tijdelijk toepassen. */
add_filter( 'option_zeplanix_settings', function ( $o ) {
	$pv = zeplanix_vg_preview_args();
	if ( null === $pv ) {
		return $o;
	}
	$o = is_array( $o ) ? $o : array();
	return array_merge( $o, $pv );
} );
add_filter( 'option_zeplanix_modset', function ( $o ) {
	$pv = zeplanix_vg_preview_args();
	if ( null === $pv || ! isset( $pv['weergave'] ) ) {
		return $o;
	}
	$o                             = is_array( $o ) ? $o : array();
	$o['zoek_zijbalk']['weergave'] = 'lijst' === sanitize_key( $pv['weergave'] ) ? 'lijst' : 'raster';
	return $o;
} );
add_filter( 'show_admin_bar', function ( $show ) {
	return zeplanix_vg_preview() ? false : $show;
} );

/* ---------- beheer: scherm Vormgeving ---------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Vormgeving', 'Vormgeving', 'manage_options', 'zeplanix-vormgeving', 'zeplanix_vg_page' );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( (string) $hook, 'zeplanix-vormgeving' ) ) {
		return;
	}
	wp_enqueue_style( 'zeplanix-vg', ZEPLANIX_URL . 'assets/vormgeving.css', array(), ZEPLANIX_VERSION );
	wp_enqueue_script( 'zeplanix-vg', ZEPLANIX_URL . 'assets/vormgeving.js', array(), ZEPLANIX_VERSION, true );
	$rules = array();
	foreach ( zeplanix_design_controls() as $k => $c ) {
		$rules[ $k ] = array( 'css' => $c[4], 'hl' => $c[5], 'g' => $c[0] );
	}
	wp_localize_script(
		'zeplanix-vg',
		'zeplanixVG',
		array(
			'rules'   => $rules,
			'presets' => array_map( function ( $p ) { return (object) $p[2]; }, zeplanix_design_presets() ),
			'reload'  => array( 'pagina_stijl', 'thema_modern', 'thema_luxe', 'lettertype', 'weergave', 'accent', 'vakje_1', 'vakje_2', 'vakje_3', 'vakje_4', 'vakje_5', 'vakje_6' ),
			'urls'    => array( 'car' => zeplanix_vg_car_url(), 'inv' => zeplanix_vg_inv_url() ),
			'pro'     => (bool) zeplanix_design_controls(),
			'pv'      => wp_create_nonce( 'zeplanix_pv' ), // 2.2.6: het voorbeeld werkt alleen met een geldige nonce
		)
	);
} );

/** Een voertuig om te tonen: liefst te koop, met foto's. */
function zeplanix_vg_car_url() {
	$q = get_posts( array( 'post_type' => ZEPLANIX_PT, 'post_status' => 'publish', 'numberposts' => 30, 'fields' => 'ids' ) );
	usort( $q, function ( $a, $b ) { // auto's eerst
		return (int) ( 'auto' !== zeplanix_soort( $a ) ) - (int) ( 'auto' !== zeplanix_soort( $b ) );
	} );
	foreach ( $q as $id ) {
		if ( function_exists( 'zeplanix_gallery_ids' ) && count( zeplanix_gallery_ids( $id ) ) > 1 && 'verkocht' !== zeplanix_status( $id ) && ( ! function_exists( 'zeplanix_is_markt' ) || ! zeplanix_is_markt( $id ) ) ) {
			return get_permalink( $id );
		}
	}
	return $q ? get_permalink( $q[0] ) : home_url( '/' );
}

/** De pagina met het aanbod (eerste pagina met [zeplanix_aanbod]). */
function zeplanix_vg_inv_url() {
	$id = zeplanix_aanbod_page_id(); // 2.2.27
	return $id ? get_permalink( $id ) : home_url( '/' );
}

function zeplanix_vg_page() {
	$d      = zeplanix_design();
	$pro    = (bool) zeplanix_design_controls(); // 2.2.2: de ontwerpgroepen verschijnen alleen als Zeplanix One Pro keuzes levert
	$msg    = '' !== zeplanix_flag_take( 'vg_saved' ) ? 'saved' : '';
	$groups = zeplanix_design_groups();
	$ctrls  = zeplanix_design_controls();
	$lock   = '';
	echo '<div class="vg" data-vg>';
	echo '<form class="vg-side" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-vg-form><input type="hidden" name="action" value="zeplanix_vg_save">';
	wp_nonce_field( 'zeplanix_vg_save' );
	echo '<div class="vg-top"><div><h1>Vormgeving</h1><p>Pas je website aan en zie het meteen rechts.</p></div></div>';
	if ( 'saved' === $msg ) {
		echo '<div class="vg-saved">Bewaard. Je website toont nu deze vormgeving.</div>';
	}
	echo '<div class="vg-scroll">';

	/* Opmaak */
	echo '<details class="vg-g" data-g="opmaak" open><summary><b>' . esc_html( $groups['opmaak'][0] ) . '</b><span>' . esc_html( $groups['opmaak'][1] ) . '</span></summary><div class="vg-body">';
	$cur = zeplanix_page_style();
	echo '<div class="vg-row" data-hl=".zeplanix-hero"><label class="vg-l">Opmaak van de voertuigpagina</label><div class="vg-styles">';
	$sdesc = array(
		'signature' => array( 'Signature', 'Zwarte bovenkant, parelwitte vakjes, knoppen in elektrisch blauw.' ),
		'modern'    => array( 'Modern', 'Donker en hightech, glazen prijskader.' ),
		'luxe'      => array( 'Luxe', 'Donker met goud, schreeftitels.' ),
		'klassiek'  => array( 'Klassiek', 'Licht en ingetogen, specificatietabel.' ),
		'basis'     => array( 'Basis', 'Eenvoudig en gecentreerd.' ),
	);
	$sdesc = array_intersect_key( $sdesc, array_flip( zeplanix_page_styles_allowed() ) ); // 2.1.6: alleen de stijlen die deze website heeft
	foreach ( $sdesc as $sk => $sd ) {
		$ok = true;
		$pv = zeplanix_preview_url( 'stijl_' . $sk );
		echo '<label class="vg-style' . ( $sk === $cur ? ' on' : '' ) . ( $ok ? '' : ' is-locked' ) . '"><input type="radio" name="s[pagina_stijl]" value="' . esc_attr( $sk ) . '"' . checked( $sk, $cur, false ) . disabled( ! $ok, true, false ) . ' data-s="pagina_stijl">';
		echo '<span class="vg-style-img">' . ( $pv ? '<img src="' . esc_url( $pv ) . '" alt="" loading="lazy">' : '' ) . '</span><b>' . esc_html( $sd[0] ) . '</b><small>' . esc_html( $sd[1] ) . '</small></label>';
	}
	echo '</div></div>';
	if ( zeplanix_thema_presets_allowed() ) { // 2.1.6: de 25 stijlen van Modern en Luxe alleen met Zeplanix One Pro
		foreach ( array( 'modern' => 'Modern', 'luxe' => 'Luxe' ) as $tb => $tn ) {
			echo '<div class="vg-row" data-only="' . esc_attr( $tb ) . '"' . ( $tb === $cur ? '' : ' hidden' ) . '><label class="vg-l">Stijl van ' . esc_html( $tn ) . '</label>';
			echo '<select name="s[thema_' . esc_attr( $tb ) . ']" data-s="thema_' . esc_attr( $tb ) . '"' . disabled( ! zeplanix_thema_presets_allowed(), true, false ) . '>';
			foreach ( ( function_exists( 'zeplanix_thema_keuzes' ) && zeplanix_thema_presets_allowed() ? zeplanix_thema_keuzes( $tb ) : zeplanix_thema_namen( $tb ) ) as $tv => $tl ) {
				echo '<option value="' . esc_attr( $tv ) . '"' . selected( (string) zeplanix_opt( 'thema_' . $tb ), (string) $tv, false ) . '>' . esc_html( $tl ) . '</option>';
			}
			echo '</select><span class="vg-help">25 kleurstijlen in 3 varianten.</span></div>';
		}
	}
	$acc = sanitize_hex_color( zeplanix_opt( 'accent' ) ) ? sanitize_hex_color( zeplanix_opt( 'accent' ) ) : '#2563EB';
	echo '<div class="vg-row" data-hl=".dx-eye, .zeplanix-lang"><label class="vg-l">Accentkleur</label><div class="vg-color"><input type="color" value="' . esc_attr( $acc ) . '" data-s="accent" name="s[accent]"><code>' . esc_html( $acc ) . '</code></div><span class="vg-help">Kleine details: labels, links en de taalknop.</span></div>';
	/* 2.2.13: gegevensvakjes bovenaan – per vakje kiezen wat erin komt (live voorbeeld) */
	if ( function_exists( 'zeplanix_vakjes_slots' ) ) {
		$vk_keuzes = zeplanix_vakjes_keuzes();
		echo '<div class="vg-row vg-vakjes" data-hl=".zeplanix-key>div, .dx-specs>div"><label class="vg-l">Gegevensvakjes bovenaan</label><div class="vg-vk">';
		foreach ( zeplanix_vakjes_slots() as $vi => $vv ) {
			echo '<label><span>Vakje ' . (int) $vi . '</span><select name="s[vakje_' . (int) $vi . ']" data-s="vakje_' . (int) $vi . '"><option value="">Automatisch</option>';
			foreach ( $vk_keuzes as $vkk => $vkl ) {
				echo '<option value="' . esc_attr( $vkk ) . '"' . selected( $vv, $vkk, false ) . '>' . esc_html( $vkl ) . '</option>';
			}
			echo '<option value="geen"' . selected( $vv, 'geen', false ) . '>Geen</option></select></label>';
		}
		echo '</div><span class="vg-help">De vakjes naast de foto\'s, bij de prijs. Automatisch = de beste keuze voor het soort voertuig. Is een gegeven leeg bij een voertuig, dan vult het volgende gegeven het vakje aan.</span></div>';
	}
	echo '</div></details>';

	if ( $pro && zeplanix_design_presets() ) {
		/* Kant-en-klare ontwerpen */
		echo '<details class="vg-g" data-g="ontwerp"><summary><b>' . esc_html( $groups['ontwerp'][0] ) . wp_kses( $lock, array( 'em' => array( 'class' => true ) ) ) . '</b><span>' . esc_html( $groups['ontwerp'][1] ) . '</span></summary><div class="vg-body"><div class="vg-presets">';
		foreach ( zeplanix_design_presets() as $pk => $p ) {
			$c  = $p[2];
			$sw = '<i style="background:' . esc_attr( isset( $c['hero_bg'] ) ? $c['hero_bg'] : '#0A0A0C' ) . '"></i><i style="background:' . esc_attr( isset( $c['paneel_bg'] ) ? $c['paneel_bg'] : '#F4F6F9' ) . '"></i><i style="background:' . esc_attr( isset( $c['knop1_bg'] ) ? ( isset( $c['knop1_bg2'] ) ? 'linear-gradient(115deg,' . $c['knop1_bg'] . ',' . $c['knop1_bg2'] . ')' : $c['knop1_bg'] ) : 'linear-gradient(115deg,#1846FF,#18A9E6)' ) . '"></i>';
			echo wp_kses( '<button type="button" class="vg-preset" data-preset="' . esc_attr( $pk ) . '"' . '><span class="vg-sw">' . $sw . '</span><b>' . esc_html( $p[0] ) . '</b><small>' . esc_html( $p[1] ) . '</small></button>', zeplanix_kses_html() );
		}
		echo '</div></div></details>';
	}

	/* Kleuren, tekst, knoppen, aanbod */
	foreach ( $pro ? array( 'kleur', 'aanbodkleur', 'tekst', 'knop', 'aanbod' ) : array( 'tekst', 'aanbod' ) as $g ) {
		echo '<details class="vg-g" data-g="' . esc_attr( $g ) . '"><summary><b>' . esc_html( $groups[ $g ][0] ) . wp_kses( $lock, array( 'em' => array( 'class' => true ) ) ) . '</b><span>' . esc_html( $groups[ $g ][1] ) . '</span></summary><div class="vg-body">';
		if ( 'tekst' === $g ) {
			echo '<div class="vg-row" data-hl=".dx-t, .zeplanix-sec h2, .zeplanix-sec p"><label class="vg-l">Lettertype</label><select name="s[lettertype]" data-s="lettertype">';
			foreach ( zeplanix_lettertype_keuzes() as $lv => $ll ) {
				echo '<option value="' . esc_attr( $lv ) . '"' . selected( (string) zeplanix_opt( 'lettertype' ), (string) $lv, false ) . '>' . esc_html( $ll ) . '</option>';
			}
			echo '</select></div>';
		}
		if ( 'aanbod' === $g ) {
			$w = zeplanix_weergave();
			echo '<div class="vg-row" data-hl=".zeplanix-cards" data-page="inv"><label class="vg-l">Standaardweergave</label><div class="vg-seg"><label><input type="radio" name="s[weergave]" value="raster" data-s="weergave"' . checked( 'lijst' !== $w, true, false ) . '><span>Raster</span></label><label><input type="radio" name="s[weergave]" value="lijst" data-s="weergave"' . checked( 'lijst', $w, false ) . '><span>Lijst</span></label></div><span class="vg-help">Bezoekers kunnen zelf wisselen.</span></div>';
		}
		foreach ( $ctrls as $k => $c ) {
			if ( $c[0] !== $g ) {
				continue;
			}
			$val = isset( $d[ $k ] ) ? $d[ $k ] : '';
			$pg  = in_array( $g, array( 'aanbodkleur', 'aanbod' ), true ) ? 'inv' : 'car';
			echo '<div class="vg-row" data-k="' . esc_attr( $k ) . '" data-hl="' . esc_attr( $c[5] ) . '" data-page="' . esc_attr( $pg ) . '"><label class="vg-l">' . esc_html( $c[1] ) . '</label>';
			if ( 'color' === $c[3] ) {
				echo '<div class="vg-color' . ( $val ? '' : ' is-empty' ) . '"><input type="color" value="' . esc_attr( $val ? $val : '#ffffff' ) . '"' . '><input type="hidden" name="d[' . esc_attr( $k ) . ']" value="' . esc_attr( $val ) . '" data-d="' . esc_attr( $k ) . '"><code>' . esc_html( $val ? $val : 'Standaard' ) . '</code><button type="button" class="vg-reset" title="Terug naar standaard"' . ( $val ? '' : ' hidden' ) . '>Standaard</button></div>';
			} else {
				echo '<div class="vg-seg is-wrap">';
				foreach ( $c[6] as $ov => $ol ) {
					echo '<label><input type="radio" name="d[' . esc_attr( $k ) . ']" value="' . esc_attr( $ov ) . '" data-d="' . esc_attr( $k ) . '"' . checked( (string) $val, (string) $ov, false ) . '><span>' . esc_html( $ol ) . '</span></label>';
				}
				echo '</div>';
			}
			echo $c[2] ? '<span class="vg-help">' . esc_html( $c[2] ) . '</span>' : '';
			echo '</div>';
		}
		echo '</div></details>';
	}
	do_action( 'zeplanix_vg_groups' ); // 2.2.13: extra groepen (bv. Inlogknop uit Zeplanix One Pro), met eigen live voorbeeld
	echo '</div>';
	echo '<div class="vg-save"><button type="button" class="vg-btn" data-vg-resetall>Alles standaard</button><button type="submit" class="vg-btn is-main" data-vg-submit>Bewaren</button></div>';
	echo '</form>';

	/* voorbeeld */
	echo '<div class="vg-main"><div class="vg-bar"><div class="vg-seg is-bar"><label><input type="radio" name="vg_page" value="car" checked><span>Voertuigpagina</span></label><label><input type="radio" name="vg_page" value="inv"><span>Aanbod</span></label></div>';
	echo '<span class="vg-tip">Klik in het voorbeeld op een onderdeel om het aan te passen.</span>';
	echo '<div class="vg-tools"><div class="vg-seg is-bar"><label><input type="radio" name="vg_dev" value="desk" checked><span>Computer</span></label><label><input type="radio" name="vg_dev" value="tab"><span>Tablet</span></label><label><input type="radio" name="vg_dev" value="gsm"><span>Gsm</span></label></div>';
	echo '<div class="vg-zoom"><button type="button" data-vg-zoom="-1" aria-label="−25 %">−</button><output data-vg-pct>100 %</output><button type="button" data-vg-zoom="1" aria-label="+25 %">+</button><button type="button" class="is-fit on" data-vg-zoom="0">Passend</button></div></div></div>';
	echo '<div class="vg-stage"><div class="vg-frame"><iframe title="Voorbeeld" data-vg-frame></iframe><div class="vg-loading">Voorbeeld laden…</div></div></div></div>';
	echo '</div>';
}

add_action( 'admin_post_zeplanix_vg_save', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'zeplanix_vg_save' ) ) {
		wp_die( 'Geen toegang.' );
	}
	$raw_d = isset( $_POST['d'] ) ? (array) map_deep( wp_unslash( $_POST['d'] ), 'sanitize_textarea_field' ) : array();
	$raw_s = isset( $_POST['s'] ) ? (array) map_deep( wp_unslash( $_POST['s'] ), 'sanitize_textarea_field' ) : array();
	if ( zeplanix_design_controls() ) { // 2.2.2: alleen als er ontwerpkeuzes zijn (die levert Zeplanix One Pro)
		update_option( 'zeplanix_design', zeplanix_design_clean( $raw_d ), false );
	}
	$o = (array) get_option( 'zeplanix_settings', array() );
	if ( isset( $raw_s['pagina_stijl'] ) && in_array( $raw_s['pagina_stijl'], zeplanix_page_styles_allowed(), true ) ) {
		$o['pagina_stijl'] = $raw_s['pagina_stijl'];
	}
	if ( function_exists( 'zeplanix_thema_presets_allowed' ) && function_exists( 'zeplanix_thema_keuzes' ) && zeplanix_thema_presets_allowed() ) {
		foreach ( array( 'modern', 'luxe' ) as $tb ) {
			if ( isset( $raw_s[ 'thema_' . $tb ] ) && array_key_exists( (string) $raw_s[ 'thema_' . $tb ], zeplanix_thema_keuzes( $tb ) ) ) {
				$o[ 'thema_' . $tb ] = (string) $raw_s[ 'thema_' . $tb ];
			}
		}
	}
	if ( isset( $raw_s['lettertype'] ) && array_key_exists( $raw_s['lettertype'], zeplanix_lettertype_keuzes() ) ) {
		$o['lettertype'] = $raw_s['lettertype'];
	}
	if ( isset( $raw_s['accent'] ) && sanitize_hex_color( $raw_s['accent'] ) ) {
		$o['accent'] = sanitize_hex_color( $raw_s['accent'] );
	}
	if ( isset( $raw_s['weergave'] ) && in_array( $raw_s['weergave'], array( 'raster', 'lijst' ), true ) ) {
		$o['weergave'] = $raw_s['weergave']; // 2.2.7: de keuze bij Functies volgt mee (zeplanix_weergave_sync)
	}
	if ( function_exists( 'zeplanix_vakjes_keuzes' ) ) { // 2.2.13: gegevensvakjes
		$vk_ok = zeplanix_vakjes_keuzes();
		for ( $vi = 1; $vi <= 6; $vi++ ) {
			if ( isset( $raw_s[ 'vakje_' . $vi ] ) ) {
				$vv                  = (string) $raw_s[ 'vakje_' . $vi ];
				$o[ 'vakje_' . $vi ] = ( 'geen' === $vv || isset( $vk_ok[ $vv ] ) ) ? $vv : '';
			}
		}
	}
	update_option( 'zeplanix_settings', $o );
	do_action( 'zeplanix_vg_save' ); // 2.2.13: extra groepen bewaren hun eigen velden (nonce en rechten zijn hierboven gecontroleerd)
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	zeplanix_flag_set( 'vg_saved' ); // 2.2.6: melding via een eenmalige vlag, niet via de URL
	wp_safe_redirect( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-vormgeving' ) );
	exit;
} );
