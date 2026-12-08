<?php
/**
 * Instellingen per functie (pagina Functies) en het adres van een voertuig.
 * Zeplanix One Pro voegt eigen velden en vestigingen toe via filters.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Instelling van een functie lezen. */
function zeplanix_ms( $mod, $field, $default = '' ) {
	$o = get_option( 'zeplanix_modset', array() );
	return isset( $o[ $mod ][ $field ] ) && '' !== $o[ $mod ][ $field ] ? $o[ $mod ][ $field ] : $default;
}

/** Velden per functie (voor de pagina Functies). type: text|number|textarea|image|select */
function zeplanix_modset_fields() {
	return (array) apply_filters(
		'zeplanix_modset_fields',
		array(
			'zoek_zijbalk'  => array(
				'weergave' => array( 'Standaardweergave van het aanbod (bezoekers kunnen zelf wisselen)', 'select', 'raster', array( 'raster' => 'Raster – kaarten naast elkaar, zoals de showroom', 'lijst' => 'Lijst – wagens onder elkaar' ) ),
			),
		)
	);
}

/** Vestigingen: sleutel => [naam, adres, telefoon, e-mail, openingsuren]. Zonder Zeplanix One Pro: geen. */
function zeplanix_locaties() {
	return (array) apply_filters( 'zeplanix_locaties', array() );
}

/** Vestiging van een voertuig (of null = hoofdadres). */
function zeplanix_car_loc( $id ) {
	$l = zeplanix_locaties();
	$k = (string) get_post_meta( $id, '_zeplanix_locatie', true );
	return $k && isset( $l[ $k ] ) ? $l[ $k ] : null;
}

/** Adres van een voertuig. */
function zeplanix_car_adres( $id ) {
	$l = zeplanix_car_loc( $id );
	return $l && $l[1] ? $l[1] : (string) zeplanix_opt( 'adres' );
}

/** Adresregel met naam van de vestiging en routelink. */
function zeplanix_car_adres_html( $id, $suffix = '' ) {
	$l = zeplanix_car_loc( $id );
	$a = zeplanix_car_adres( $id );
	if ( ! $l ) {
		return esc_html( '' !== trim( (string) $a ) ? $a . $suffix : ltrim( $suffix, ' ·' ) );
	}
	$u = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $a );
	return '<span><b>' . esc_html( $l[0] ) . '</b> · <a href="' . esc_url( $u ) . '" target="_blank" rel="noopener" class="zeplanix-route">' . esc_html( $a ) . '</a>' . esc_html( $suffix ) . '</span>';
}

/**
 * 2.1.1 – Kaart bij de proefrit. Google Maps laadt pas na een klik van de bezoeker:
 * zonder klik gaat er niets naar Google (geen IP-adres, geen cookies), dus geen toestemming nodig vooraf.
 * Uit te zetten met add_filter( 'zeplanix_proefrit_kaart', '__return_false' ).
 */
function zeplanix_car_map_html( $id ) {
	$a = trim( (string) zeplanix_car_adres( $id ) );
	if ( '' === $a || ! apply_filters( 'zeplanix_proefrit_kaart', true, $id ) ) {
		return '';
	}
	$l     = zeplanix_car_loc( $id );
	$naam  = $l && ! empty( $l[0] ) ? $l[0] : zeplanix_name();
	$embed = 'https://www.google.com/maps?q=' . rawurlencode( $a ) . '&output=embed&hl=' . rawurlencode( zeplanix_lang() );
	$route = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $a );
	$o  = '<div class="zeplanix-map" data-zeplanix-map data-src="' . esc_url( $embed ) . '" data-title="' . esc_attr( zeplanix_l( 'Kaart', 'Map', 'Carte', 'Karte', 'Mapa' ) . ': ' . $a ) . '">';
	$o .= '<div class="zeplanix-map-ph"><span class="zeplanix-map-pin">' . zeplanix_icon( 'pin' ) . '</span>';
	$o .= '<span class="zeplanix-map-tx">' . ( $naam ? '<b>' . esc_html( $naam ) . '</b>' : '' ) . '<span>' . esc_html( $a ) . '</span></span>';
	$o .= '<span class="zeplanix-map-btns"><button type="button" class="zeplanix-map-load" data-zeplanix-map-load>' . esc_html( zeplanix_l( 'Kaart tonen', 'Show map', 'Afficher la carte', 'Karte anzeigen', 'Mostrar mapa' ) ) . '</button>';
	$o .= '<a class="zeplanix-map-route" href="' . esc_url( $route ) . '" target="_blank" rel="noopener">' . esc_html( zeplanix_l( 'Route plannen', 'Get directions', 'Itinéraire', 'Route planen', 'Cómo llegar' ) ) . ' ↗</a></span>';
	$o .= '<small>' . esc_html( zeplanix_l( 'De kaart komt van Google Maps en laadt pas als u op de knop klikt.', 'The map comes from Google Maps and only loads when you click the button.', 'La carte provient de Google Maps et ne se charge que lorsque vous cliquez sur le bouton.', 'Die Karte stammt von Google Maps und wird erst geladen, wenn Sie auf die Schaltfläche klicken.', 'El mapa es de Google Maps y solo se carga cuando haces clic en el botón.' ) ) . '</small>';
	return $o . '</div></div>';
}

