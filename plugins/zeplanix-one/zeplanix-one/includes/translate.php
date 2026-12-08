<?php
/**
 * Vertalingen van eigen teksten (titel, beschrijving, belofte) per taal.
 * Automatisch vertalen met DeepL zit in Zeplanix One Pro; hier staan de vertaalvelden en het tonen in de juiste taal.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Talen waarnaar vertaald moet worden (alles behalve de hoofdtaal). */
function zeplanix_target_langs() {
	return array_values( array_diff( zeplanix_langs_on(), array( zeplanix_lang_base() ) ) );
}

/** Vertaalde titel/beschrijving voor de huidige taal ('' = geen). FR/DE vallen terug op EN. */
function zeplanix_car_tr( $id, $field ) {
	$l = zeplanix_lang();
	if ( zeplanix_lang_base() === $l ) {
		return '';
	}
	$v = (string) get_post_meta( $id, '_zeplanix_' . $field . '_' . $l, true );
	if ( '' === $v && 'en' !== $l ) {
		$v = (string) get_post_meta( $id, '_zeplanix_' . $field . '_en', true );
	}
	return $v;
}

/* ---------- belofte (instellingen) in de juiste taal ---------- */
function zeplanix_belofte_default_tr() {
	return array(
		'en' => array(
			'tekst' => 'Unlike many car dealers, we do not simply offer any car. Every vehicle in our inventory is carefully selected, thoroughly inspected and prepared to high quality standards.',
			'punten' => "Fully inspected with a 40-point check.\nAll vehicles have at least 5.5 mm of tyre tread.\nReady after a professional test drive by our service team.\nRecently serviced and with a valid technical inspection.\nPhotos of any vehicle defects, if applicable.\nFully inspected and in top condition.",
		),
		'fr' => array(
			'tekst' => 'Contrairement à beaucoup de marchands, nous ne proposons pas n\'importe quel véhicule. Chaque véhicule de notre offre est soigneusement sélectionné, minutieusement contrôlé et préparé selon des normes de qualité élevées.',
			'punten' => "Entièrement contrôlé selon une inspection en 40 points.\nTous les véhicules ont au moins 5,5 mm de profil de pneu.\nPrêt après un essai professionnel par notre équipe technique.\nEntretenu récemment et avec un contrôle technique valable.\nPhotos des éventuels défauts du véhicule, si nécessaire.\nEntièrement contrôlé et en parfait état.",
		),
		'de' => array(
			'tekst' => 'Anders als viele Autohändler bieten wir nicht einfach irgendein Fahrzeug an. Jedes Fahrzeug in unserem Angebot wird sorgfältig ausgewählt, gründlich geprüft und nach hohen Qualitätsstandards vorbereitet.',
			'punten' => "Vollständig geprüft mit 40-Punkte-Inspektion.\nAlle Fahrzeuge haben mindestens 5,5 mm Reifenprofil.\nBereit nach einer professionellen Probefahrt durch unser Serviceteam.\nKürzlich gewartet und mit gültiger technischer Prüfung.\nFotos von Fahrzeugmängeln, falls vorhanden.\nVollständig geprüft und in Top-Zustand.",
		),
	);
}

/** $part = 'tekst' of 'punten' */
function zeplanix_belofte( $part ) {
	$nl = 'tekst' === $part ? (string) zeplanix_opt( 'belofte_tekst' ) : (string) zeplanix_opt( 'belofte' );
	$l  = zeplanix_lang();
	if ( zeplanix_lang_base() === $l || '' === trim( $nl ) ) {
		return $nl;
	}
	/* 1. zelf vertaalde of automatisch vertaalde tekst (bewaard bij opslaan) */
	$cache = get_option( 'zeplanix_belofte_tr', array() );
	if ( isset( $cache[ $l ][ $part ], $cache[ $l ][ 'src_' . $part ] ) && md5( $nl ) === $cache[ $l ][ 'src_' . $part ] ) {
		return $cache[ $l ][ $part ];
	}
	/* 2. ingebouwde vertaling als de Nederlandse tekst de standaardtekst is */
	$d = zeplanix_defaults();
	$def_nl = 'tekst' === $part ? $d['belofte_tekst'] : $d['belofte'];
	$tr     = zeplanix_belofte_default_tr();
	$tr['es'] = zeplanix_es_belofte();
	if ( trim( str_replace( "\r", '', $nl ) ) === trim( $def_nl ) && isset( $tr[ $l ] ) ) {
		return $tr[ $l ][ $part ];
	}
	if ( trim( str_replace( "\r", '', $nl ) ) === trim( $def_nl ) && zeplanix_is_xlang( $l ) ) {
		return zeplanix_xl( $tr['en'][ $part ] );
	}
	if ( 'en' !== $l && isset( $cache['en'][ $part ], $cache['en'][ 'src_' . $part ] ) && md5( $nl ) === $cache['en'][ 'src_' . $part ] ) {
		return $cache['en'][ $part ];
	}
	return $nl;
}

/**
 * 1.42.4: tekst onder "Ons aanbod" in de taal van de bezoeker. Volgorde: eigen/DeepL-vertaling (bij opslaan bewaard),
 * ingebouwde vertaling van de standaardtekst van de master, anders niets tonen (nooit Nederlands op een Franse pagina).
 */
function zeplanix_aanbod_tekst() {
	$src = trim( (string) zeplanix_opt( 'aanbod_tekst' ) );
	$l   = zeplanix_lang();
	if ( '' === $src || zeplanix_lang_base() === $l ) {
		return $src;
	}
	$cache = get_option( 'zeplanix_aanbod_tr', array() );
	if ( is_array( $cache ) && isset( $cache[ $l ]['t'], $cache[ $l ]['src'] ) && md5( $src ) === $cache[ $l ]['src'] ) {
		return $cache[ $l ]['t'];
	}
	$known = array(
		'Zorgvuldig geselecteerde premium wagens, met garantie, dealerfactuur en Car-Pass.' => array(
			'nl' => 'Zorgvuldig geselecteerde premium wagens, met garantie, dealerfactuur en Car-Pass.',
			'fr' => 'Des voitures premium soigneusement sélectionnées, avec garantie, facture de concessionnaire et Car-Pass.',
			'en' => 'Carefully selected premium cars, with warranty, dealer invoice and Car-Pass.',
			'de' => 'Sorgfältig ausgewählte Premiumfahrzeuge, mit Garantie, Händlerrechnung und Car-Pass.',
			'es' => 'Coches premium cuidadosamente seleccionados, con garantía, factura de concesionario y Car-Pass.',
		),
	);
	if ( isset( $known[ $src ] ) ) {
		return isset( $known[ $src ][ $l ] ) ? $known[ $src ][ $l ] : $known[ $src ]['en'];
	}
	if ( 'en' !== $l && is_array( $cache ) && isset( $cache['en']['t'], $cache['en']['src'] ) && md5( $src ) === $cache['en']['src'] ) {
		return $cache['en']['t'];
	}
	return '';
}

/* ---------- menu van het thema vertalen (veelgebruikte woorden) + taal in de links houden ---------- */
add_filter( 'wp_nav_menu_objects', function ( $items ) {
	$l = zeplanix_lang();
	if ( is_admin() || zeplanix_lang_base() === $l ) {
		return $items;
	}
	$dict = array(
		'aanbod'        => array( 'en' => 'Inventory', 'fr' => 'Nos véhicules', 'de' => 'Fahrzeuge' ),
		'ons aanbod'    => array( 'en' => 'Our inventory', 'fr' => 'Nos véhicules', 'de' => 'Unsere Fahrzeuge' ),
		'occasions'     => array( 'en' => 'Used cars', 'fr' => 'Occasions', 'de' => 'Gebrauchtwagen' ),
		'onze services' => array( 'en' => 'Our services', 'fr' => 'Nos services', 'de' => 'Unsere Leistungen' ),
		'services'      => array( 'en' => 'Services', 'fr' => 'Services', 'de' => 'Leistungen' ),
		'service'       => array( 'en' => 'Service', 'fr' => 'Service', 'de' => 'Service' ),
		'over ons'      => array( 'en' => 'About us', 'fr' => 'À propos', 'de' => 'Über uns' ),
		'contact'       => array( 'en' => 'Contact', 'fr' => 'Contact', 'de' => 'Kontakt' ),
		'blog'          => array( 'en' => 'Blog', 'fr' => 'Blog', 'de' => 'Blog' ),
		'home'          => array( 'en' => 'Home', 'fr' => 'Accueil', 'de' => 'Startseite' ),
		'retrofit'      => array( 'en' => 'Retrofit', 'fr' => 'Rétrofit', 'de' => 'Nachrüstung' ),
		'carwash'       => array( 'en' => 'Car wash', 'fr' => 'Lavage', 'de' => 'Autowäsche' ),
		'diagnose'      => array( 'en' => 'Diagnostics', 'fr' => 'Diagnostic', 'de' => 'Diagnose' ),
		'onderdelen'    => array( 'en' => 'Parts', 'fr' => 'Pièces', 'de' => 'Teile' ),
		'consignatie'   => array( 'en' => 'Consignment', 'fr' => 'Dépôt-vente', 'de' => 'Kommission' ),
		'verkopen'      => array( 'en' => 'Sell your car', 'fr' => 'Vendre votre véhicule', 'de' => 'Auto verkaufen' ),
	);
	foreach ( zeplanix_es_menu() as $k => $v ) {
		if ( isset( $dict[ $k ] ) ) {
			$dict[ $k ]['es'] = $v;
		}
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	foreach ( $items as $it ) {
		$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( wp_strip_all_tags( $it->title ) ) ) : strtolower( trim( wp_strip_all_tags( $it->title ) ) );
		if ( isset( $dict[ $k ][ $l ] ) ) {
			$it->title = esc_html( $dict[ $k ][ $l ] ); // 2.2.9: het menu toont de titel als HTML
		} elseif ( isset( $dict[ $k ]['en'] ) && zeplanix_is_xlang( $l ) ) {
			$it->title = esc_html( zeplanix_xl( $dict[ $k ]['en'] ) );
		}
		if ( $it->url && wp_parse_url( $it->url, PHP_URL_HOST ) === $host && false === strpos( $it->url, '#' ) ) {
			$it->url = zeplanix_lang_url( $it->url, $l );
		}
	}
	return $items;
}, 20 );

/* ---------- vertaalvelden in de assistent en het klassieke scherm ---------- */
function zeplanix_translation_fields( $id, $cls = 'zxwiz-f' ) {
	$langs = zeplanix_target_langs();
	if ( ! $langs ) {
		return;
	}
	$names = zeplanix_langs_all();
	$auto  = (bool) apply_filters( 'zeplanix_auto_translate_on', false ); // Zeplanix One Pro: automatisch vertalen
	echo '<details class="' . esc_attr( $cls ) . ' is-wide zxwiz-en"><summary>' . esc_html( str_replace( '{s}', strtoupper( implode( ', ', $langs ) ), zeplanix_admin_tr( $auto ? 'Vertalingen ({s}) – worden automatisch ingevuld bij opslaan' : 'Vertalingen ({s}) – optioneel' ) ) ) . '</summary>';
	echo '<p style="margin:6px 0 10px;color:#646970;font-size:13px">' . ( $auto ? 'Laat leeg of laat staan: de plugin vertaalt vanzelf. Pas je een vertaling zelf aan, dan blijft jouw tekst staan.' : 'Laat leeg om de tekst in de hoofdtaal te tonen. Zet "Automatisch vertalen" aan bij Functies om dit vanzelf te laten doen.' ) . '</p>';
	foreach ( $langs as $l ) {
		$t = $id ? (string) get_post_meta( $id, '_zeplanix_titel_' . $l, true ) : '';
		$d = $id ? (string) get_post_meta( $id, '_zeplanix_beschrijving_' . $l, true ) : '';
		$a = $id && '1' === get_post_meta( $id, '_zeplanix_auto_' . $l, true );
		echo '<label class="' . esc_attr( $cls ) . '"><span>Titel – ' . esc_html( $names[ $l ] ) . ( $a ? ' <em>(automatisch)</em>' : '' ) . '</span><input type="text" name="tr[' . esc_attr( $l ) . '][titel]" value="' . esc_attr( $t ) . '"></label>';
		echo '<label class="' . esc_attr( $cls ) . '"><span>Beschrijving – ' . esc_html( $names[ $l ] ) . '</span><textarea name="tr[' . esc_attr( $l ) . '][beschrijving]" rows="5">' . esc_textarea( $d ) . '</textarea></label>';
	}
	echo '</details>';
}

/** Vertalingen uit een formulier opslaan; een zelf gewijzigde vertaling wordt als "eigen tekst" bewaard. */
function zeplanix_save_translations( $id, $p ) {
	if ( empty( $p['tr'] ) || ! is_array( $p['tr'] ) ) {
		return;
	}
	foreach ( $p['tr'] as $l => $f ) {
		$l = sanitize_key( $l );
		if ( ! isset( zeplanix_langs_all()[ $l ] ) || ! is_array( $f ) ) {
			continue;
		}
		$t     = sanitize_text_field( isset( $f['titel'] ) ? $f['titel'] : '' );
		$d     = wp_kses_post( isset( $f['beschrijving'] ) ? $f['beschrijving'] : '' );
		$old_t = (string) get_post_meta( $id, '_zeplanix_titel_' . $l, true );
		$old_d = (string) get_post_meta( $id, '_zeplanix_beschrijving_' . $l, true );
		if ( '' === $t && '' === $d ) {
			delete_post_meta( $id, '_zeplanix_titel_' . $l );
			delete_post_meta( $id, '_zeplanix_beschrijving_' . $l );
			delete_post_meta( $id, '_zeplanix_auto_' . $l );
			continue;
		}
		if ( trim( $t ) !== trim( $old_t ) || trim( wp_strip_all_tags( $d ) ) !== trim( wp_strip_all_tags( $old_d ) ) ) {
			update_post_meta( $id, '_zeplanix_auto_' . $l, '0' ); /* zelf aangepast */
		}
		update_post_meta( $id, '_zeplanix_titel_' . $l, $t );
		update_post_meta( $id, '_zeplanix_beschrijving_' . $l, $d );
	}
}
