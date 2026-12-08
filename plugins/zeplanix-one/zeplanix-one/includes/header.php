<?php
/**
 * Moderne header: glazen balk, nieuwe menustijl, knoppen Bellen + WhatsApp, volledig-scherm gsm-menu.
 * Werkt bovenop het gewone Kadence-menu: menu-items beheer je nog altijd via Weergave > Menu's.
 * Alleen actief op het Kadence-thema (of een child-thema ervan): de stijl is geschreven voor de opbouw van Kadence.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function zeplanix_is_kadence() {
	return 'kadence' === get_template();
}

function zeplanix_header_on() {
	return '1' === zeplanix_opt( 'header' ) && ! is_admin() && zeplanix_is_kadence();
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! zeplanix_header_on() ) {
		return;
	}
	wp_enqueue_style( 'zeplanix-header', ZEPLANIX_URL . 'assets/header.css', array(), ZEPLANIX_VERSION );
}, 99 );

/* Knoppen (en op gsm ook adres/uren) achteraan in het hoofdmenu. */
add_filter( 'wp_nav_menu_items', function ( $items, $args ) {
	if ( ! zeplanix_header_on() || empty( $args->theme_location ) || ! in_array( $args->theme_location, array( 'primary', 'mobile' ), true ) ) {
		return $items;
	}
	$en    = zeplanix_is_en();
	$phone = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg>';
	$wa    = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1s-.5-.1-.7.1-.8 1-.9 1.2-.3.2-.6.1a8.2 8.2 0 0 1-4.1-3.6c-.3-.5.3-.5.9-1.6.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6a1.1 1.1 0 0 0-.8.4 3.4 3.4 0 0 0-1 2.5 5.9 5.9 0 0 0 1.2 3.1 13.4 13.4 0 0 0 5.2 4.6c1.9.8 2.7.9 3.6.8a3.1 3.1 0 0 0 2-1.4 2.5 2.5 0 0 0 .2-1.4c-.1-.2-.3-.3-.6-.4zM12 21.8a9.8 9.8 0 0 1-5-1.4l-.4-.2-3.7 1 1-3.6-.2-.4A9.8 9.8 0 1 1 12 21.8zm8.4-18.2A11.8 11.8 0 0 0 1.8 17.9L.1 24l6.3-1.7a11.8 11.8 0 0 0 5.6 1.4A11.8 11.8 0 0 0 20.4 3.6z"/></svg>';
	$tel   = zeplanix_opt( 'telefoon' );
	$cta   = '<li class="menu-item avh-cta"><a class="avh-tel" href="' . esc_url( zeplanix_tel_link() ) . '" aria-label="' . esc_attr( ( zeplanix_l( 'Bel ', 'Call ', 'Appeler ', 'Anrufen ' , 'Llamar al ') ) . $tel ) . '">' . $phone . '<span class="avh-tel-txt">' . esc_html( zeplanix_l( 'Bellen', 'Call', 'Appeler', 'Anrufen' , 'Llamar') ) . '</span></a>';
	$cta  .= '<a class="avh-wa" href="' . esc_url( zeplanix_wa_link( zeplanix_l( 'Hallo ' . zeplanix_name() . ', ', 'Hello ' . zeplanix_name() . ', ', 'Bonjour ' . zeplanix_name() . ', ', 'Hallo ' . zeplanix_name() . ', ' , 'Hola ' . zeplanix_name() . ', ') ) ) . '" target="_blank" rel="noopener">' . $wa . '<span>WhatsApp</span></a></li>';
	$items .= wp_kses( $cta, zeplanix_kses_html() ); // 2.2.9
	if ( 'mobile' === $args->theme_location || 'primary' === $args->theme_location ) {
		$items .= '<li class="menu-item avh-info"><b>' . esc_html( zeplanix_name() ) . '</b>' . esc_html( zeplanix_opt( 'adres' ) ) . '<br>' . esc_html( zeplanix_l( 'Steeds op afspraak', 'By appointment', 'Uniquement sur rendez-vous', 'Nur nach Vereinbarung' , 'Solo con cita previa') ) . ' · <a href="' . esc_url( 'mailto:' . sanitize_email( zeplanix_opt( 'email' ) ) ) . '">' . esc_html( zeplanix_opt( 'email' ) ) . '</a></li>';
	}
	return $items;
}, 20, 2 );

/* Scrollgedrag: balk wordt glas en krimpt; blauwe lijn toont hoe ver je op de pagina bent. */
add_action( 'wp_enqueue_scripts', function () {
	if ( zeplanix_header_on() ) {
		wp_enqueue_script( 'zeplanix-header', ZEPLANIX_URL . 'assets/header.js', array(), ZEPLANIX_VERSION, true );
	}
}, 20 );

/* WP Rocket: deze stijlen nooit wegfilteren (ze hangen af van scrollen / het gsm-menu). */
/* 2.2.27: benoemde functie, zodat de optie hieronder dezelfde lijst krijgt zonder de filter van WP Rocket zelf aan te roepen. */
function zeplanix_rocket_safelist( $list ) {
	$list   = (array) $list;
	/* alle stijlen van Zeplanix One en Zeplanix One Pro (zijbalk, showroomkaarten, wagenpagina, thema's) volledig houden */
	$list[] = '/wp-content/plugins/zeplanix-one/assets/(.*).css';
	$list[] = '/wp-content/plugins/zeplanix-one-pro/assets/(.*).css';
	$list[] = '/wp-content/plugins/zeplanix-one-premium/assets/(.*).css'; // 2.1.3: Pro via Freemius
	foreach ( array( '.zxf(.*)', '.zxp(.*)', '.zx-(.*)', '.dx-(.*)', '.dz(.*)', '.m2-(.*)', '.m3-(.*)', '.l2-(.*)', '.l3-(.*)', '.lx-(.*)', '.pk(.*)', '.st-(.*)', '.zeplanix-(.*)', '.is-(.*)' ) as $sel ) {
		$list[] = $sel;
	}
	$list[] = '.avh-scrolled';
	$list[] = '.avh-cta';
	$list[] = '.avh-info';
	return $list;
}
add_filter( 'rocket_rucss_safelist', 'zeplanix_rocket_safelist' );


/* Logo: kleine WebP-versie + juiste 'sizes', zodat geen 768 px-logo geladen wordt voor een logo van ±240 px. */
add_filter( 'wp_get_attachment_image_attributes', function ( $attr, $att ) {
	$logo = (int) get_theme_mod( 'custom_logo' );
	if ( is_admin() || ! $logo || (int) $att->ID !== $logo ) {
		return $attr;
	}
	$m = wp_get_attachment_metadata( $logo );
	if ( empty( $m['width'] ) || $m['width'] <= 600 ) {
		return $attr;
	}
	$u = zeplanix_mini( $logo, 600 );
	if ( $u && false !== strpos( $u, 'zeplanix-mini/' ) ) {
		$attr['srcset'] = esc_url( $u ) . ' 600w' . ( ! empty( $attr['srcset'] ) ? ', ' . $attr['srcset'] : '' );
		$attr['sizes']  = '260px';
	}
	return $attr;
}, 20, 2 );

/* 1.40.1: dezelfde lijst ook via de optie (oudere en nieuwere WP Rocket-versies). */
add_filter( 'get_rocket_option_remove_unused_css_safelist', 'zeplanix_rocket_safelist' );

/* 1.40.1: de scripts van de plugin niet uitstellen tot de eerste klik (filters, galerij, financiering moeten meteen werken). */
add_filter( 'rocket_delay_js_exclusions', function ( $list ) {
	$list   = (array) $list;
	$list[] = '/wp-content/plugins/zeplanix-one/assets/(.*).js';
	$list[] = '/wp-content/plugins/zeplanix-one-pro/assets/(.*).js';
	$list[] = '/wp-content/plugins/zeplanix-one-premium/assets/(.*).js'; // 2.1.3: Pro via Freemius
	$list[] = 'zeplanixOne';
	return $list;
} );

/* 1.40.1: na een nieuwe versie van de plugin de cache van WP Rocket legen, zodat nooit oude stijlen blijven hangen. */
add_action( 'init', function () {
	if ( get_option( 'zeplanix_rocket_ver' ) === ZEPLANIX_VERSION ) {
		return;
	}
	update_option( 'zeplanix_rocket_ver', ZEPLANIX_VERSION, false );
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( function_exists( 'rocket_clean_minify' ) ) {
		rocket_clean_minify();
	}
}, 99 );

/*
 * 1.40.2: vangnet voor cache-plugins (WP Rocket "Ongebruikte CSS verwijderen", Autoptimize, …).
 * Haalt een cache-plugin de stijlbestanden van de plugin weg, dan zet dit scriptje ze terug.
 * "nowprocket" + "data-no-optimize": WP Rocket en andere optimalisaties laten het met rust.
 */
add_action( 'wp_footer', function () {
	if ( is_admin() ) {
		return;
	}
	$ws    = wp_styles();
	$files = array();
	foreach ( array_merge( (array) $ws->done, (array) $ws->queue ) as $h ) {
		if ( empty( $ws->registered[ $h ] ) ) {
			continue;
		}
		$src = (string) $ws->registered[ $h ]->src; // 2.2.27: het geregistreerde adres (de filter van WordPress roept de plugin niet zelf aan)
		$src = remove_query_arg( 'ver', $src );
		if ( 0 !== strpos( $src, ZEPLANIX_URL . 'assets/' ) && ! ( defined( 'ZOP_URL' ) && 0 === strpos( $src, ZOP_URL . 'assets/' ) ) ) {
			continue;
		}
		$files[ basename( wp_parse_url( $src, PHP_URL_PATH ) ) ] = add_query_arg( 'ver', ZEPLANIX_VERSION, $src );
	}
	if ( ! $files ) {
		return;
	}
	wp_enqueue_script( 'zeplanix-style-guard', ZEPLANIX_URL . 'assets/style-guard.js', array(), ZEPLANIX_VERSION, true );
	wp_add_inline_script( 'zeplanix-style-guard', 'window.zeplanixStyleGuard=' . wp_json_encode( $files ) . ';', 'before' );
}, 19 );
