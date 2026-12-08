<?php
/**
 * Thema-engine: Signature (gratis) gebruikt dezelfde tokens als Modern en Luxe.
 * De 25 Modern- en 25 Luxe-stijlen zelf zitten in Zeplanix One Pro. Kleuren in assets/stijl-thema.css via variabelen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zeplanix Signature (1.42.0): het premium standaardthema van Free, Pro en Pro Suite.
 * Zelfde engine als Modern en Luxe (tokens + opbouw Modern 1), met eigen lichte kleuren.
 * [naam, variant, achtergrond, kaart, vakje, tekst, zachte tekst, accent, tekst op accent, afronding]
 */
function zeplanix_signature_preset() {
	$acc = '#2563EB'; // 1.43.0: Signature in de kleurverhouding van Modern: zwart, wit, lichtgrijs en blauw
	$own = sanitize_hex_color( (string) zeplanix_opt( 'accent' ) );
	if ( $own && strtoupper( $own ) !== strtoupper( zeplanix_defaults()['accent'] ) ) {
		$acc = $own; // de dealer koos zelf een accentkleur
	}
	return (array) apply_filters( 'zeplanix_signature_preset', array( 'Signature', 1, '#EEF1F6', '#FFFFFF', '#F3F4F6', '#0B0C0E', '#5D6573', $acc, '#FFFFFF', 22 ) );
}

/** Is een kleur licht? (voor lijnen en tekst op lichte of donkere achtergronden) */
function zeplanix_hex_is_light( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) ) {
		return false;
	}
	$r = hexdec( substr( $hex, 0, 2 ) );
	$g = hexdec( substr( $hex, 2, 2 ) );
	$b = hexdec( substr( $hex, 4, 2 ) );
	return ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) > 150;
}

/** Kan deze website de 25 Modern- en 25 Luxe-stijlen kiezen? Alleen met Zeplanix One Pro. */
function zeplanix_thema_presets_allowed() {
	return (bool) apply_filters( 'zeplanix_thema_presets_allowed', false );
}

/**
 * Actief thema voor de website, of null (Modern zonder stijl, Klassiek, Basis = de gewone opmaak).
 * @return array|null [ 'base' => modern|luxe, 'v' => 1-3, 'p' => preset ]
 */
function zeplanix_thema() {
	static $t = false;
	if ( false !== $t ) {
		return $t;
	}
	$t    = null;
	$base = zeplanix_page_style();
	if ( 'signature' === $base ) {
		$t = array( 'base' => 'modern', 'v' => 1, 'p' => zeplanix_signature_preset(), 'sig' => true );
		return $t;
	}
	/* Modern en Luxe (25 stijlen elk): Zeplanix One Pro. */
	$t = apply_filters( 'zeplanix_thema_active', null, $base );
	return $t;
}

/** Klassen voor het hoofdelement (wagenpagina of aanbod). */
function zeplanix_thema_class() {
	$t = zeplanix_thema();
	return $t ? ' is-thema is-' . $t['base'] . ' is-v' . $t['v'] . ( ! empty( $t['sig'] ) ? ' is-signature' : '' ) : '';
}

/** Inline CSS-variabelen voor het hoofdelement. */
/** 2.2.4: alleen de CSS-variabelen van het thema (in het style-attribuut met esc_attr()). */
function zeplanix_thema_css() {
	$t = zeplanix_thema();
	if ( ! $t ) {
		return '';
	}
	$p     = $t['p'];
	$light = '#111111' === $p[5] || zeplanix_hex_is_light( $p[2] );
	$hf    = 'luxe' === $t['base'] ? '"Zeplanix Serif","Cormorant Garamond",Georgia,serif' : 'var(--hf)';
	$v     = array(
		'--zx-bg'    => $p[2],
		'--zx-card'  => $p[3],
		'--zx-tile'  => $p[4],
		'--zx-tx'    => $p[5],
		'--zx-mut'   => $p[6],
		'--zx-acc'   => $p[7],
		'--zx-acctx' => $p[8],
		'--zx-rad'   => (int) $p[9] . 'px',
		'--zx-line'  => $light ? 'rgba(0,0,0,.09)' : 'rgba(255,255,255,.10)',
		'--zx-hf'    => $hf,
	);
	/* 2.2.17: Signature met een eigen accentkleur: de hoofdknoppen in die kleur (zoals de showroom), anders het blauw van Zeplanix. */
	if ( ! empty( $t['sig'] ) && strtoupper( (string) $p[7] ) !== '#2563EB' ) {
		$a           = sanitize_hex_color( (string) $p[7] );
		$v['--sig-grad'] = $a ? 'linear-gradient(115deg,' . $a . ' 0%,color-mix(in srgb,' . $a . ' 82%,#000) 100%)' : '';
		if ( '' === $v['--sig-grad'] ) {
			unset( $v['--sig-grad'] );
		}
	}
	$v = (array) apply_filters( 'zeplanix_thema_vars', $v, $t ); // Zeplanix One Pro: accentkleur van het thema
	$s = '';
	foreach ( $v as $k => $val ) {
		$s .= $k . ':' . $val . ';';
	}
	return $s;
}

/** Oudere aanroep (Zeplanix One Pro): volledig style-attribuut. */
function zeplanix_thema_style() {
	$s = zeplanix_thema_css();
	return '' === $s ? '' : ' style="' . esc_attr( $s ) . '"';
}

/* Stylesheet laden waar een thema actief is. */
add_action( 'wp_enqueue_scripts', function () {
	if ( zeplanix_thema() ) {
		wp_register_style( 'zeplanix-stijl-thema', ZEPLANIX_URL . 'assets/stijl-thema.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
		if ( wp_style_is( 'zeplanix', 'enqueued' ) ) {
			wp_enqueue_style( 'zeplanix-stijl-thema' );
			if ( 'signature' === zeplanix_page_style() ) {
				wp_enqueue_style( 'zeplanix-stijl-signature', ZEPLANIX_URL . 'assets/stijl-signature.css', array( 'zeplanix-stijl-thema' ), ZEPLANIX_VERSION );
			}
		}
	}
}, 20 );

/* 1.38.0: kaarten zoals de showroom + favorieten en vergelijken (overal waar het aanbod geladen wordt). */
add_action( 'wp_enqueue_scripts', function () {
	if ( wp_style_is( 'zeplanix', 'enqueued' ) ) {
		wp_enqueue_style( 'zeplanix-showroom', ZEPLANIX_URL . 'assets/showroom-cards.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	}
	if ( wp_script_is( 'zeplanix', 'enqueued' ) && zeplanix_mod( 'favorieten' ) ) {
		wp_enqueue_script( 'zeplanix-showroom', ZEPLANIX_URL . 'assets/showroom-tools.js', array( 'zeplanix' ), ZEPLANIX_VERSION, true );
	}
}, 21 );

/* 2.1.4: laatste laag voor het aanbod en de kaarten (ook met Pro, dat de basisbestanden vervangt). */
add_action( 'wp_enqueue_scripts', function () {
	if ( wp_style_is( 'zeplanix', 'enqueued' ) ) {
		wp_enqueue_style( 'zeplanix-stijl-plus', ZEPLANIX_URL . 'assets/stijl-plus.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	}
}, 99 );

/** 2.2.16: klasse met de gekozen stijl op het aanbod (zx-stijl-klassiek, zx-stijl-basis …), zodat elke stijl zijn eigen kaart krijgt zoals de showroom. */
function zeplanix_stijl_class() {
	return ' zx-stijl-' . sanitize_html_class( zeplanix_page_style() );
}

/* 2.2.16: kaarten van Klassiek, Basis en Luxe zoals de showroom (zeplanix.com/one/showroom). Laatste laag, na stijl-plus.css. */
add_action( 'wp_enqueue_scripts', function () {
	if ( wp_style_is( 'zeplanix', 'enqueued' ) ) {
		wp_enqueue_style( 'zeplanix-aanbod-stijlen', ZEPLANIX_URL . 'assets/aanbod-stijlen.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	}
}, 100 );

/* 1.40.0: de tabbladen van Modern 2 zitten nu in de wagenpagina zelf (includes/wagenpagina.php). */

/**
 * Namen van de 25 Modern- en 25 Luxe-stijlen, om ze vergrendeld te tonen zonder Zeplanix One Pro.
 * (Alleen de namen; de kleuren en de opmaak zelf zitten in Pro.)
 */
function zeplanix_thema_namen( $base ) {
	$n = array (
	  'modern' => 
	  array (
	    0 => 'Graphite · V1',
	    1 => 'Onyx · V1',
	    2 => 'Carbon · V1',
	    3 => 'Titanium · V1',
	    4 => 'Midnight · V1',
	    5 => 'Gunmetal · V1',
	    6 => 'Inferno · V1',
	    7 => 'Ember · V1',
	    8 => 'Glass · V2',
	    9 => 'Pearl · V2',
	    10 => 'Porcelain · V2',
	    11 => 'Arctic · V2',
	    12 => 'Sand · V2',
	    13 => 'Mist · V2',
	    14 => 'Cloud · V2',
	    15 => 'Chalk · V2',
	    16 => 'Volt · V3',
	    17 => 'Plasma · V3',
	    18 => 'Laser · V3',
	    19 => 'Cyber · V3',
	    20 => 'Racing · V3',
	    21 => 'Ion · V3',
	    22 => 'Pulse · V3',
	    23 => 'Circuit · V3',
	    24 => 'Mono · V3',
	  ),
	  'luxe' => 
	  array (
	    0 => 'Noir Gold · V1',
	    1 => 'Champagne · V1',
	    2 => 'Rose Gold · V1',
	    3 => 'Platinum · V1',
	    4 => 'Bronze · V1',
	    5 => 'Emerald · V1',
	    6 => 'Bordeaux · V1',
	    7 => 'Sapphire · V1',
	    8 => 'Ivory Night · V1',
	    9 => 'Atelier · V2',
	    10 => 'Linen · V2',
	    11 => 'Cashmere · V2',
	    12 => 'Marble · V2',
	    13 => 'Stone · V2',
	    14 => 'Ivory · V2',
	    15 => 'Sage · V2',
	    16 => 'Blush · V2',
	    17 => 'Midnight · V3',
	    18 => 'Riviera · V3',
	    19 => 'Monaco · V3',
	    20 => 'Velvet · V3',
	    21 => 'Opera · V3',
	    22 => 'Aurora · V3',
	    23 => 'Burgundy · V3',
	    24 => 'Forest · V3',
	  ),
	);
	$o = array();
	foreach ( isset( $n[ $base ] ) ? $n[ $base ] : array() as $i => $label ) {
		$o[ (string) $i ] = ( $i + 1 ) . '. ' . $label;
	}
	if ( 'modern' === $base ) {
		$o['oud'] = 'Eenvoudig (de oude Modern-opmaak)'; // 2.2.15: standaard = 1. Graphite · V1, zoals de showroom
	}
	return $o;
}
