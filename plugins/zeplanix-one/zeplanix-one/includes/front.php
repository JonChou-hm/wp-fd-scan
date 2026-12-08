<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------
 * Sjabloon, stijl en script
 * ------------------------------------------------------------- */
add_filter( 'template_include', function ( $t ) {
	if ( zeplanix_use_template() && is_singular( ZEPLANIX_PT ) ) {
		return ZEPLANIX_DIR . 'templates/single.php';
	}
	return $t;
}, 999 );

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'zeplanix', ZEPLANIX_URL . 'assets/zeplanix.css', array(), ZEPLANIX_VERSION );
	wp_register_script( 'zeplanix', ZEPLANIX_URL . 'assets/zeplanix.js', array(), ZEPLANIX_VERSION, true );
	wp_localize_script(
		'zeplanix',
		'zeplanixOne',
		array(
			'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'zeplanix_proefrit' ),
			't'    => (array) apply_filters( 'zeplanix_front_texts', array( // 2.2.4: teksten van Pro-functies komen via deze filter
				'kies'     => zeplanix_t( 'pr_kies' ),
				'kiesUur'  => zeplanix_t( 'pr_kies_uur' ), // 2.2.6: dag gekozen, tijdstip nog niet
				'ok'       => zeplanix_t( 'pr_ok' ),
				'fout'     => zeplanix_t( 'pr_fout' ),
				'alle'     => zeplanix_t( 'toon_alle' ),
				'minder'   => zeplanix_t( 'toon_minder' ),
				'meer'     => zeplanix_t( 'lees_meer' ),
				'lminder'  => zeplanix_t( 'lees_minder' ),
				'copied'   => zeplanix_t( 'gekopieerd' ),
				'toon'     => zeplanix_t( 'toon' ),
				'nwagens'  => zeplanix_count_fmt(), // 2.2.2: volgens de soorten (data-fmt op de teller wint)
				'favs'     => zeplanix_l( 'Mijn favorieten', 'My favourites', 'Mes favoris', 'Meine Favoriten', 'Mis favoritos' ),
				'clear'    => zeplanix_l( 'Wissen', 'Clear', 'Effacer', 'Löschen', 'Borrar' ),
				'close'    => zeplanix_t( 'sluiten' ),
				'pk'       => zeplanix_t( 'pk' ),
			) ),
		)
	);
	wp_register_style( 'zeplanix-theme-font', ZEPLANIX_URL . 'assets/theme-font.css', array( 'zeplanix' ), ZEPLANIX_VERSION ); // 2.2.27: vast bestand
	if ( is_singular( ZEPLANIX_PT ) && zeplanix_use_template() ) {
		wp_enqueue_style( 'zeplanix' );
		wp_enqueue_script( 'zeplanix' );
		$ps = zeplanix_page_style();
		if ( ! in_array( $ps, array( 'modern', 'signature' ), true ) && file_exists( ZEPLANIX_DIR . 'assets/stijl-' . $ps . '.css' ) ) {
			wp_enqueue_style( 'zeplanix-stijl-' . $ps, ZEPLANIX_URL . 'assets/stijl-' . $ps . '.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
		}
	}
	global $post;
	if ( $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'zeplanix_aanbod' ) || has_shortcode( $post->post_content, 'zeplanix_recent' ) ) ) {
		wp_enqueue_style( 'zeplanix' );
		wp_enqueue_script( 'zeplanix' );
	}
} );

/* 2.2.31: lettertype van het thema alleen waar de plugin zelf iets toont. Vroeger trok deze stylesheet via zijn
   afhankelijkheid zeplanix.css mee op elke pagina van de website. */
function zeplanix_enqueue_theme_font() {
	if ( 'vast' !== zeplanix_opt( 'lettertype' ) && wp_style_is( 'zeplanix', 'enqueued' ) && wp_style_is( 'zeplanix-theme-font', 'registered' ) ) {
		wp_enqueue_style( 'zeplanix-theme-font' );
	}
}
add_action( 'wp_enqueue_scripts', 'zeplanix_enqueue_theme_font', 99 );
add_action( 'wp_footer', 'zeplanix_enqueue_theme_font', 1 ); // shortcodes, widget of blok laden zeplanix.css soms pas tijdens de inhoud

/* ---------------------------------------------------------------
 * Header en footer van het thema rond de voertuigpagina.
 * Klassieke thema's: get_header()/get_footer(). Blokthema's (bv. Twenty Twenty-Five) hebben geen
 * header.php: daar laden we de header- en footer-sjabloondelen uit het eigen sjabloon van het thema.
 * ------------------------------------------------------------- */
function zeplanix_is_block_theme() {
	return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'get_block_template' );
}

/** Header- en footerblok uit het sjabloon dat het thema voor een losse pagina gebruikt. */
function zeplanix_bt_parts() {
	$found = array( 'header' => '', 'footer' => '' );
	$theme = get_stylesheet();
	$tpl   = null;
	foreach ( array( 'single-' . ZEPLANIX_PT, 'single', 'singular', 'index' ) as $slug ) {
		$t = get_block_template( $theme . '//' . $slug, 'wp_template' );
		if ( $t && ! empty( $t->content ) ) {
			$tpl = $t;
			break;
		}
	}
	if ( $tpl ) {
		$walk = function ( $blocks ) use ( &$walk, &$found, $theme ) {
			foreach ( $blocks as $b ) {
				if ( 'core/template-part' === $b['blockName'] && ! empty( $b['attrs']['slug'] ) ) {
					$pt   = ! empty( $b['attrs']['theme'] ) ? $b['attrs']['theme'] : $theme;
					$part = get_block_template( $pt . '//' . $b['attrs']['slug'], 'wp_template_part' );
					$area = ( $part && ! empty( $part->area ) ) ? $part->area : ( isset( $b['attrs']['area'] ) ? $b['attrs']['area'] : '' );
					if ( 'header' === $area && '' === $found['header'] ) {
						$found['header'] = $b;
					} elseif ( 'footer' === $area ) {
						$found['footer'] = $b; /* het laatste footerdeel */
					}
				} elseif ( ! empty( $b['innerBlocks'] ) ) {
					$walk( $b['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $tpl->content ) );
	}
	foreach ( $found as $area => $b ) {
		if ( '' === $b ) {
			$found[ $area ] = array( 'blockName' => 'core/template-part', 'attrs' => array( 'slug' => $area, 'theme' => $theme, 'tagName' => $area ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() );
		}
	}
	return $found;
}

function zeplanix_theme_header() {
	if ( ! zeplanix_is_block_theme() ) {
		get_header();
		return;
	}
	/* Eerst de sjabloondelen één keer opbouwen, zodat hun stijlen in <head> terechtkomen (de uitvoer zelf wordt niet gebruikt). */
	$parts = zeplanix_bt_parts();
	render_block( $parts['header'] );
	render_block( $parts['footer'] );
	$GLOBALS['zeplanix_bt_parts'] = $parts;
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php
	if ( ! has_action( 'wp_head', '_block_template_viewport_meta_tag' ) ) {
		echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
	}
	wp_head();
	?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php
	zeplanix_bt_part_print( $parts['header'], 'header' );
}

/**
 * 2.2.27: een sjabloondeel van het blokthema tonen zoals WordPress dat doet: de omhullende tag van het blok
 * (geëscapet) en de inhoud via block_template_part() van WordPress zelf, ongefilterd zoals in elk bloksjabloon.
 */
function zeplanix_bt_part_print( $block, $area = 'div' ) {
	$attrs = ( is_array( $block ) && isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) ? $block['attrs'] : array();
	$slug  = isset( $attrs['slug'] ) ? sanitize_title( (string) $attrs['slug'] ) : '';
	if ( '' === $slug ) {
		return;
	}
	/* zonder tagName: dezelfde tag als WordPress (header- of footergebied), anders div */
	$tag   = isset( $attrs['tagName'] ) ? strtolower( (string) $attrs['tagName'] ) : $area;
	$tag   = in_array( $tag, array( 'header', 'footer', 'main', 'section', 'aside', 'div' ), true ) ? $tag : 'div';
	$class = 'wp-block-template-part' . ( ! empty( $attrs['className'] ) ? ' ' . (string) $attrs['className'] : '' );
	echo '<' . tag_escape( $tag ) . ' class="' . esc_attr( $class ) . '">';
	block_template_part( $slug );
	echo '</' . tag_escape( $tag ) . '>';
}

function zeplanix_theme_footer() {
	if ( ! zeplanix_is_block_theme() ) {
		get_footer();
		return;
	}
	/* 2.2.26/2.2.27: header en footer van het thema ongefilterd, net als WordPress zelf in elk bloksjabloon (template-canvas.php):
	   de inhoud komt uit block_template_part() van WordPress, niet uit een variabele van de plugin. */
	if ( isset( $GLOBALS['zeplanix_bt_parts']['footer'] ) ) {
		zeplanix_bt_part_print( $GLOBALS['zeplanix_bt_parts']['footer'], 'footer' );
	}
	?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
}

/* ---------- breedte van aanbod en homepage-slider (Instellingen > Uiterlijk) ---------- */
function zeplanix_breedte_keuzes() {
	return array(
		'auto'  => 'Automatisch (aanbevolen)',
		'vol'   => 'Altijd volle schermbreedte',
		'kolom' => 'Altijd binnen de kolom of pagina',
	);
}
/** Klasse voor de buitenste blokken; $keuze komt van het shortcode-attribuut breedte="...". */
function zeplanix_breedte_class( $keuze = '' ) {
	$b = array_key_exists( (string) $keuze, zeplanix_breedte_keuzes() ) ? (string) $keuze : (string) zeplanix_opt( 'breedte' );
	if ( 'vol' === $b ) {
		return ' is-breed';
	}
	return 'kolom' === $b ? '' : ' is-auto';
}

/* ---------- lettertype (Instellingen > Uiterlijk) ---------- */
function zeplanix_lettertype_keuzes() {
	return array(
		'thema' => 'Lettertype van je thema (aanbevolen)',
		'vast'  => 'Vaste lettertypes Montserrat en Nunito Sans (alleen als je thema die laadt)',
	);
}
add_filter( 'body_class', function ( $c ) {
	if ( is_singular( ZEPLANIX_PT ) && zeplanix_use_template() ) {
		$c[] = 'zeplanix-single';
		if ( function_exists( 'zeplanix_header_on' ) && zeplanix_header_on() ) {
			$c[] = 'zeplanix-dark-body'; /* zwarte achtergrond achter de transparante Kadence-header */
		}
	}
	return $c;
} );

/* hreflang + gestructureerde gegevens voor Google */
add_action( 'wp_head', function () {
	if ( ! is_singular( ZEPLANIX_PT ) ) {
		return;
	}
	$id  = get_queried_object_id();
	$url = get_permalink( $id );
	if ( count( zeplanix_langs_on() ) > 1 ) {
		foreach ( zeplanix_langs_on() as $l ) {
			echo '<link rel="alternate" hreflang="' . esc_attr( zeplanix_lang_tag( $l ) ) . '" href="' . esc_url( zeplanix_lang_url( $url, $l ) ) . '">' . "\n";
		}
		echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $url ) . '">' . "\n";
	}
	$imgs = array();
	foreach ( array_slice( zeplanix_gallery_ids( $id ), 0, 6 ) as $aid ) {
		$u = wp_get_attachment_image_url( $aid, 'large' );
		if ( $u ) {
			$imgs[] = $u;
		}
	}
	$d = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Car',
		'name'     => get_the_title( $id ),
		'url'      => $url,
		'image'    => $imgs,
		'brand'    => array( '@type' => 'Brand', 'name' => zeplanix_get( $id, 'merk' ) ),
		'model'    => zeplanix_get( $id, 'model' ),
	);
	if ( zeplanix_get( $id, 'bouwjaar' ) ) {
		$d['vehicleModelDate'] = (string) zeplanix_get( $id, 'bouwjaar' );
	}
	if ( zeplanix_get( $id, 'km' ) ) {
		$d['mileageFromOdometer'] = array( '@type' => 'QuantitativeValue', 'value' => (int) zeplanix_get( $id, 'km' ), 'unitCode' => 'KMT' );
	}
	if ( zeplanix_get( $id, 'brandstof' ) ) {
		$d['fuelType'] = zeplanix_get( $id, 'brandstof' );
	}
	if ( zeplanix_get( $id, 'transmissie' ) ) {
		$d['vehicleTransmission'] = zeplanix_get( $id, 'transmissie' );
	}
	if ( zeplanix_get( $id, 'carrosserie' ) ) {
		$d['bodyType'] = zeplanix_get( $id, 'carrosserie' );
	}
	if ( zeplanix_get( $id, 'kleur' ) ) {
		$d['color'] = zeplanix_get( $id, 'kleur' );
	}
	if ( zeplanix_get( $id, 'prijs' ) ) {
		$d['offers'] = array(
			'@type'         => 'Offer',
			'price'         => (float) zeplanix_get( $id, 'prijs' ),
			'priceCurrency' => zeplanix_valuta(),
			'availability'  => 'verkocht' === zeplanix_status( $id ) ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
			'itemCondition' => 'Nieuw' === zeplanix_get( $id, 'conditie' ) ? 'https://schema.org/NewCondition' : 'https://schema.org/UsedCondition',
			'seller'        => array( '@type' => 'AutoDealer', 'name' => get_bloginfo( 'name' ), 'telephone' => ( zeplanix_car_loc( $id ) && zeplanix_car_loc( $id )[2] ) ? zeplanix_car_loc( $id )[2] : zeplanix_opt( 'telefoon' ), 'address' => zeplanix_car_adres( $id ) ),
		);
	}
	wp_print_inline_script_tag( wp_json_encode( $d, JSON_HEX_TAG | JSON_HEX_AMP ), array( 'type' => 'application/ld+json' ) ); // 2.2.24: geen < of > in het scriptblok (WP 7.1 weigert het blok anders; veiliger op elke versie)
} );

/* ---------------------------------------------------------------
 * Gegevens van een wagen in één array
 * ------------------------------------------------------------- */
function zeplanix_car( $id ) {
	$title  = get_the_title( $id );
	$t_tr   = zeplanix_car_tr( $id, 'titel' );
	$status = zeplanix_status( $id );
	$kw     = (float) zeplanix_get( $id, 'vermogen' );
	$c      = array(
		'id'       => $id,
		'url'      => zeplanix_lang_url( get_permalink( $id ) ),
		'title'    => $t_tr ? $t_tr : $title,
		'short'    => zeplanix_short_name( $id ),
		'status'   => $status,
		'prijs'    => (float) zeplanix_get( $id, 'prijs' ),
		'oud'      => (float) zeplanix_get( $id, 'oude_prijs' ),
		'btw'      => '' === zeplanix_vat_note() ? '' : zeplanix_get( $id, 'btw' ), // geen btw-vermelding in de VS en Canada
		'km'       => zeplanix_get( $id, 'km' ),
		'jaar'     => zeplanix_get( $id, 'bouwjaar' ),
		'merk'     => zeplanix_get( $id, 'merk' ),
		'model'    => zeplanix_get( $id, 'model' ),
		'brandstof' => zeplanix_get( $id, 'brandstof' ),
		'trans'    => zeplanix_get( $id, 'transmissie' ),
		'carr'     => zeplanix_get( $id, 'carrosserie' ),
		'pk'       => $kw ? round( $kw * 1.35962 ) : 0,
		'kw'       => $kw,
		'gallery'  => zeplanix_gallery_ids( $id ),
		'opties'   => zeplanix_options_list( $id ),
		'new'      => ( time() - get_post_time( 'U', true, $id ) ) < 14 * DAY_IN_SECONDS,
		'featured' => '1' === zeplanix_get( $id, 'uitgelicht' ),
	);
	return $c;
}

/** Waarde van een specificatie zoals getoond. */
function zeplanix_spec_value( $id, $k ) {
	$v = zeplanix_get( $id, $k );
	if ( '' === $v ) {
		return '';
	}
	switch ( $k ) {
		case 'km':
			return zeplanix_dist( $v );
		case 'vermogen':
			return zeplanix_vermogen_txt( $v );
		case 'lengte':
		case 'breedte_m':
			return str_replace( '.', zeplanix_dec_sep(), (string) (float) $v ) . ' m';
		case 'uren':
			return zeplanix_num( $v ) . ' ' . zeplanix_l( 'u', 'h', 'h', 'Std.', 'h' );
		case 'motorinhoud':
			return zeplanix_num( $v ) . ' cc';
		case 'laadvolume':
			return str_replace( '.', zeplanix_dec_sep(), (string) (float) $v ) . ' m³';
		case 'laadvermogen':
			return zeplanix_num( $v ) . ' kg';
		case 'batterij':
			return zeplanix_num( $v ) . ' kWh';
		case 'bereik':
			return zeplanix_dist( $v );
		case 'co2':
			return zeplanix_num( $v ) . ' g/km';
	}
	return zeplanix_tr( $v );
}

/** Hoogtepunten: de meest indrukwekkende opties eerst. */
function zeplanix_highlights( $opts, $max = 8 ) {
	$pr = array( '/pano|open dak|schuifdak/i', '/head.?up/i', '/massage/i', '/360/i', '/burmester|bose|harman|bang|meridian/i', '/luchtvering|airmatic/i', '/amg|m.?sport|s.?line|r.?line|performance/i', '/matrix|multibeam|digital light|laser/i', '/stoelventilatie|geventileerd/i', '/adaptive cruise|distronic/i', '/keyless/i', '/memory|geheugen/i', '/carplay|android auto/i', '/trekhaak/i', '/stoelverwarming/i', '/sfeerverlichting|ambient/i' );
	$hl = array();
	foreach ( $pr as $re ) {
		foreach ( $opts as $o ) {
			if ( preg_match( $re, $o ) && ! in_array( $o, $hl, true ) ) {
				$hl[] = $o;
				break;
			}
		}
	}
	foreach ( $opts as $o ) {
		if ( count( $hl ) >= $max ) {
			break;
		}
		if ( ! in_array( $o, $hl, true ) ) {
			$hl[] = $o;
		}
	}
	return array_slice( $hl, 0, $max );
}

/** Kleinere versie van een afbeelding uit de mediabibliotheek (snellere website). */
function zeplanix_small_url( $url, $size = 'medium' ) {
	static $cache = array();
	if ( ! $url ) {
		return $url;
	}
	$key = $size . '|' . $url;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$t = get_transient( 'zeplanix_su_' . md5( $key ) );
	if ( false === $t ) {
		$id = attachment_url_to_postid( $url );
		$t  = $id ? wp_get_attachment_image_url( $id, $size ) : '';
		set_transient( 'zeplanix_su_' . md5( $key ), $t ? $t : 'x', DAY_IN_SECONDS );
	}
	return $cache[ $key ] = ( $t && 'x' !== $t ) ? $t : $url;
}

/**
 * Mini-versie (WebP) van een logo, precies zo groot als nodig (2x voor scherpe schermen).
 * Wordt één keer aangemaakt in uploads/zeplanix-mini/ en daarna hergebruikt.
 */
function zeplanix_mini( $src, $w, $h = 0 ) {
	static $cache = array();
	$key = ( is_numeric( $src ) ? 'id' . $src : $src ) . "|$w|$h";
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$fallback = is_numeric( $src ) ? wp_get_attachment_image_url( (int) $src, 'thumbnail' ) : $src;
	$id       = is_numeric( $src ) ? (int) $src : attachment_url_to_postid( (string) $src );
	if ( ! $id && ! is_numeric( $src ) ) {
		$id = attachment_url_to_postid( preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', (string) $src ) );
	}
	$file     = $id ? get_attached_file( $id ) : '';
	if ( ! $file || ! file_exists( $file ) ) {
		return $cache[ $key ] = $fallback;
	}
	$up   = wp_upload_dir();
	$name = 'zeplanix-mini/' . $id . '-' . $w . 'x' . $h . '-' . filemtime( $file ) . '.webp';
	$path = trailingslashit( $up['basedir'] ) . $name;
	$url  = trailingslashit( $up['baseurl'] ) . $name;
	if ( file_exists( $path ) ) {
		return $cache[ $key ] = $url;
	}
	if ( get_transient( 'zeplanix_mini_fail_' . md5( $key ) ) ) {
		return $cache[ $key ] = $fallback;
	}
	$ed = wp_get_image_editor( $file );
	if ( is_wp_error( $ed ) || ! $ed->supports_mime_type( 'image/webp' ) ) {
		set_transient( 'zeplanix_mini_fail_' . md5( $key ), 1, DAY_IN_SECONDS );
		return $cache[ $key ] = $fallback;
	}
	$ed->resize( $w, $h ? $h : null, false );
	$ed->set_quality( 82 );
	wp_mkdir_p( dirname( $path ) );
	$saved = $ed->save( $path, 'image/webp' );
	if ( is_wp_error( $saved ) ) {
		set_transient( 'zeplanix_mini_fail_' . md5( $key ), 1, DAY_IN_SECONDS );
		return $cache[ $key ] = $fallback;
	}
	return $cache[ $key ] = $url;
}

/** Korte brandstofnaam voor op de kaarten (de volledige staat op de autopagina). */
function zeplanix_fuel_short( $f ) {
	$l = strtolower( (string) $f );
	if ( 0 === strpos( $l, 'hybride (' ) ) {
		return 'Hybride';
	}
	if ( 0 === strpos( $l, 'plug-in' ) ) {
		return 'Plug-in';
	}
	return $f;
}

/**
 * Tweede regel onder de titel van een kaart (uitvoering of de rest van de titel).
 * 2.1.4: standaard uit, zodat de titel in elke stijl gelijk is (merk + model). Terug aan met
 * add_filter( 'zeplanix_card_show_version', '__return_true' ).
 */
function zeplanix_card_sub( $id, $c ) {
	if ( ! apply_filters( 'zeplanix_card_show_version', 'klassiek' === zeplanix_page_style(), $id ) ) { // 2.2.16: Klassiek toont de uitvoering, zoals de showroom
		return '';
	}
	$u = trim( (string) zeplanix_get( $id, 'uitvoering' ) );
	if ( $u && false === stripos( $c['short'], $u ) ) {
		$sub = $u;
	} else {
		$rest = $c['title'];
		foreach ( preg_split( '/\s+/', $c['short'] ) as $w ) {
			$rest = preg_replace( '/(^|\s)' . preg_quote( $w, '/' ) . '(?=\s|$)/i', ' ', $rest, 1 );
		}
		$sub = wp_trim_words( trim( preg_replace( '/\s+/', ' ', $rest ), " |-–·,=" ), 10, '…' );
	}
	return $sub ? '<p class="zeplanix-card-sub">' . esc_html( $sub ) . '</p>' : '';
}

/** 2.2.16: alleen het merk boven de titel (zonder bouwjaar), zoals de showroom: Signature, Basis en Luxe V1/V2. */
function zeplanix_card_kick_merk() {
	$s = zeplanix_page_style();
	if ( 'luxe' === $s ) {
		$t = zeplanix_thema();
		return ! $t || 3 !== (int) $t['v'];
	}
	return in_array( $s, array( 'signature', 'basis' ), true );
}

/** 2.2.16: titel op de kaart met het merk in een eigen span (Basis en Luxe tonen alleen het model, zoals de showroom; de tekst blijft merk + model). */
function zeplanix_card_title_html( $c ) {
	$short = (string) $c['short'];
	$merk  = trim( (string) $c['merk'] );
	if ( '' !== $merk && 0 === stripos( $short, $merk . ' ' ) && strlen( $short ) > strlen( $merk ) + 1 ) {
		return '<span class="zeplanix-card-mk">' . esc_html( substr( $short, 0, strlen( $merk ) ) ) . ' </span>' . esc_html( substr( $short, strlen( $merk ) + 1 ) );
	}
	return esc_html( $short );
}

function zeplanix_carpass_badge( $url, $class = 'zeplanix-cp' ) {
	$rap  = zeplanix_rapport();
	$logo = 'Car-Pass' === $rap ? zeplanix_mini( zeplanix_opt( 'carpass_logo' ), 170 ) : '';
	$in   = $logo ? '<img src="' . esc_url( $logo ) . '" alt="Car-Pass" width="81" height="26" loading="lazy" decoding="async">' : zeplanix_icon( 'check' ) . esc_html( $rap ) . ( zeplanix_opt( 'land' ) ? '<i class="zeplanix-cp-land">' . esc_html( strtoupper( (string) zeplanix_opt( 'land' ) ) ) . '</i>' : '' );
	return '<a class="' . esc_attr( $class ) . ( $logo ? ' has-logo' : '' ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener nofollow" title="' . esc_attr( zeplanix_rapport_txt( zeplanix_l( 'Bekijk het Car-Pass rapport', 'View the Car-Pass report', 'Voir le rapport Car-Pass', 'Car-Pass-Bericht ansehen', 'Ver el informe Car-Pass' ) ) ) . '">' . $in . '</a>';
}

/** Merklogo (ingesteld bij Instellingen of overgenomen uit Motors). */
function zeplanix_logo( $merk, $class = 'zeplanix-logo' ) {
	if ( ! $merk ) {
		return '';
	}
	$logos = get_option( 'zeplanix_logos', array() );
	$key   = sanitize_title( $merk );
	if ( empty( $logos[ $key ] ) ) {
		return '';
	}
	$src = zeplanix_mini( $logos[ $key ], 112, 112 );
	return $src ? '<img class="' . esc_attr( $class ) . '" src="' . esc_url( $src ) . '" alt="' . esc_attr( $merk ) . '" width="40" height="40" loading="lazy" decoding="async">' : '';
}

/**
 * Extra kleine WebP-versies (480 en 640 px) voor de wagenkaarten, zodat een telefoon geen 768/1024 px-foto hoeft te laden.
 * Max. 8 nieuwe verkleiningen per pagina-aanroep; de rest volgt bij de volgende bezoeken (daarna uit cache).
 */
function zeplanix_card_srcset_extra( $aid ) {
	static $made = 0;
	$out = array();
	foreach ( array( 480, 640 ) as $w ) {
		$up   = wp_upload_dir();
		$file = get_attached_file( $aid );
		if ( ! $file || ! file_exists( $file ) ) {
			return '';
		}
		$meta = wp_get_attachment_metadata( $aid );
		if ( ! empty( $meta['width'] ) && $meta['width'] <= $w ) {
			continue;
		}
		$exists = file_exists( trailingslashit( $up['basedir'] ) . 'zeplanix-mini/' . $aid . '-' . $w . 'x0-' . filemtime( $file ) . '.webp' );
		if ( ! $exists ) {
			if ( $made >= 8 ) {
				continue;
			}
			$made++;
		}
		$u = zeplanix_mini( $aid, $w );
		if ( $u && false !== strpos( $u, 'zeplanix-mini/' ) ) {
			$out[] = esc_url( $u ) . ' ' . $w . 'w';
		}
	}
	return implode( ', ', $out );
}

/** Wagenkaart: werkt als raster (grid) en als lijst. */
function zeplanix_card( $id, $lazy = true ) {
	$c    = zeplanix_car( $id );
	$imgs = '';
	$bars = '';
	$pics = array_slice( $c['gallery'], 0, 5 );
	foreach ( $pics as $i => $aid ) {
		$att   = array( 'class' => 'zeplanix-card-img' . ( $i ? '' : ' on' ), 'loading' => ( $lazy || $i ) ? 'lazy' : 'eager', 'decoding' => 'async', 'sizes' => '(max-width:640px) 86vw, (max-width:1100px) 48vw, 540px', 'alt' => $i ? '' : $c['title'] ); // 2.2.24: decoding zelf meegeven, anders herschrijft WordPress elke kaartfoto in de volledige paginatekst (kwadratisch: 9 s bij 1.000 voertuigen)
		$extra = zeplanix_card_srcset_extra( $aid );
		if ( $extra ) {
			$base         = wp_get_attachment_image_srcset( $aid, 'large' );
			$att['srcset'] = $extra . ( $base ? ', ' . $base : '' );
		}
		$imgs .= wp_get_attachment_image( $aid, 'large', false, $att );
		$bars .= '<i' . ( $i ? '' : ' class="on"' ) . '></i>';
	}
	$hay  = strtolower( $c['title'] . ' ' . $c['merk'] . ' ' . $c['model'] . ' ' . implode( ' ', $c['opties'] ) );
	$sold = 'verkocht' === $c['status'];
	$o    = '<article class="zeplanix-card is-' . esc_attr( $c['status'] ) . '"'
		. ' data-soort="' . esc_attr( zeplanix_soort( $c['id'] ) ) . '" data-merk="' . esc_attr( $c['merk'] ) . '" data-model="' . esc_attr( $c['model'] ) . '" data-brandstof="' . esc_attr( $c['brandstof'] ) . '" data-trans="' . esc_attr( $c['trans'] ) . '" data-carr="' . esc_attr( $c['carr'] ) . '"'
		. ' data-prijs="' . esc_attr( $c['prijs'] ) . '" data-jaar="' . esc_attr( $c['jaar'] ) . '" data-km="' . esc_attr( $c['km'] ) . '" data-date="' . esc_attr( get_post_time( 'U', true, $id ) ) . '"'
		. ' data-status="' . esc_attr( $c['status'] ) . '" data-hay="' . esc_attr( $hay ) . '" data-id="' . (int) $id . '" data-pk="' . esc_attr( $c['pk'] ) . '" data-oud="' . esc_attr( $c['oud'] ) . '" data-kleur="' . esc_attr( zeplanix_kleur_fam( zeplanix_get( $id, 'kleur' ) ) ) . '" data-troef="' . esc_attr( implode( ' ', zeplanix_troeven( $id ) ) ) . '">';
	if ( ! $pics ) { // 1.42.0: nette plaatshouder in plaats van een leeg grijs vlak
		$imgs = '<span class="zeplanix-card-noimg" role="img" aria-label="' . esc_attr( $c['title'] ) . '">' . zeplanix_icon( 'camera' ) . '<em>' . esc_html( zeplanix_l( "Foto's volgen binnenkort", 'Photos coming soon', 'Photos bientôt disponibles', 'Fotos folgen in Kürze', 'Fotos próximamente' ) ) . '</em></span>';
	}
	$o   .= '<div class="zeplanix-card-media' . ( $pics ? '' : ' is-noimg' ) . '" data-zeplanix-scrub>' . $imgs;
	if ( count( $pics ) > 1 ) {
		$o .= '<span class="zeplanix-card-bars">' . $bars . '</span>';
	}
	if ( 'te-koop' !== $c['status'] ) {
		$o .= '<span class="zeplanix-badge is-' . esc_attr( $c['status'] ) . '">' . esc_html( zeplanix_t( $c['status'] ) ) . '</span>';
	} elseif ( $c['oud'] > $c['prijs'] && $c['prijs'] > 0 ) {
		$o .= '<span class="zeplanix-badge is-drop">' . esc_html( zeplanix_l( 'Prijsdaling', 'Price drop', 'Baisse de prix', 'Preissenkung', 'Bajada de precio' ) ) . '</span>';
	} elseif ( $c['featured'] ) {
		$o .= '<span class="zeplanix-badge">' . esc_html( zeplanix_l( 'Uitgelicht', 'Featured', 'En vedette', 'Empfohlen' , 'Destacado') ) . '</span>';
	} elseif ( $c['new'] && zeplanix_mod( 'label_nieuw' ) ) {
		$o .= '<span class="zeplanix-badge is-new">' . esc_html( zeplanix_t( 'nieuw_binnen' ) ) . '</span>';
	}
	if ( count( $c['gallery'] ) > 1 ) {
		$o .= '<span class="zeplanix-card-count">' . zeplanix_icon( 'camera' ) . count( $c['gallery'] ) . '</span>';
	}
	/* 1.38.0: extra's voor de showroom-varianten (alleen zichtbaar in de stijl die ze gebruikt) */
	$stock = zeplanix_get( $id, 'stock' );
	$o .= ( $stock ? '<span class="zeplanix-card-sid">#' . esc_html( $stock ) . '</span>' : '' )
		. ( $c['prijs'] && ! $sold ? '<span class="zeplanix-card-ppill">' . ( $c['oud'] > $c['prijs'] ? '<s>' . esc_html( zeplanix_price( $c['oud'] ) ) . '</s>' : '' ) . '<b>' . esc_html( zeplanix_price( $c['prijs'] ) ) . '</b></span>' : '' );
	/* Knoppen op de kaart. 2.2.4: extra knoppen (bv. Vergelijken van Zeplanix One Pro) komen via de filter zeplanix_card_tools. */
	$tools = ( zeplanix_mod( 'favorieten' ) ? '<button type="button" class="zeplanix-ct" data-zeplanix-fav aria-pressed="false" aria-label="' . esc_attr( zeplanix_l( 'Bewaren', 'Save', 'Enregistrer', 'Merken', 'Guardar' ) ) . '">' . zeplanix_icon( 'heart' ) . '</button>' : '' );
	$tools = wp_kses( (string) apply_filters( 'zeplanix_card_tools', $tools, $id ), zeplanix_kses_html() ); // 2.2.9: HTML uit filters opschonen
	if ( '' !== $tools ) {
		$o .= '<span class="zeplanix-card-tools">' . $tools . '</span>';
	}
	$o .= '</div><div class="zeplanix-card-body">';
	$x_extra = '';
	/* korte regel (Luxe) en statistiekblok met vermogensbalk (Modern 3) */
	$uni   = zeplanix_uses_hours( $id ) ? ( zeplanix_get( $id, 'uren' ) ? zeplanix_spec_value( $id, 'uren' ) : '' ) : ( $c['km'] && zeplanix_has_meter( $id ) ? zeplanix_dist( $c['km'] ) : '' );
	$x_extra .= '<div class="zeplanix-card-line">' . esc_html( implode( ' · ', array_filter( array( $c['jaar'], $uni, $c['kw'] ? zeplanix_vermogen_txt( $c['kw'], true ) : '' ) ) ) ) . '</div>';
	$pct   = $c['pk'] ? min( 100, round( $c['pk'] / 800 * 100 ) ) : 0;
	$is_b  = zeplanix_is_boot( $id );
	$st1v  = $is_b ? ( zeplanix_get( $id, 'lengte' ) ? zeplanix_spec_value( $id, 'lengte' ) : '–' ) : ( $c['pk'] ? zeplanix_num( $c['pk'] ) : '–' );
	$st1l  = $is_b ? zeplanix_label( 'lengte' ) : zeplanix_t( 'pk' );
	$x_extra .= '<div class="zeplanix-card-stats"><div><b>' . esc_html( $st1v ) . '</b><span>' . esc_html( $st1l ) . '</span></div><div><b>' . esc_html( $c['jaar'] ? $c['jaar'] : '–' ) . '</b><span>' . esc_html( zeplanix_label( 'bouwjaar' ) ) . '</span></div><div><b>' . esc_html( $uni ? $uni : '–' ) . '</b><span>' . esc_html( zeplanix_uses_hours( $id ) ? zeplanix_label( 'uren' ) : zeplanix_l( 'Km-stand', 'Mileage', 'Kilométrage', 'Kilometerstand', 'Kilometraje' ) ) . '</span></div></div>' . ( $is_b ? '' : '<div class="zeplanix-card-pbar"><i style="width:' . (int) $pct . '%"></i></div>' );

	/* kop: logo + titel + prijs */
	$logo = zeplanix_logo( $c['merk'], 'zeplanix-card-logo' );
	$o   .= '<div class="zeplanix-card-head">' . $logo . '<div class="zeplanix-card-names">';
	$o   .= '<span class="zeplanix-card-kick">' . esc_html( zeplanix_card_kick_merk() ? $c['merk'] : trim( $c['merk'] . ( $c['jaar'] ? ' · ' . $c['jaar'] : '' ) ) ) . '</span>'; // 2.0.4: Signature zoals de showroom, alleen het merk
	$o   .= '<h3 class="zeplanix-card-title"><a class="zeplanix-card-link" href="' . esc_url( $c['url'] ) . '" title="' . esc_attr( $c['title'] ) . '">' . zeplanix_card_title_html( $c ) . '</a></h3>' . zeplanix_card_sub( $id, $c ) . '</div>';
	$o   .= zeplanix_card_brand( $c['merk'] ) . '</div>' . $x_extra;
	$price = '<div class="zeplanix-card-price' . ( $sold ? ' is-sold' : '' ) . '">';
	if ( $sold ) {
		$price .= '<b>' . esc_html( zeplanix_t( 'verkocht' ) ) . '</b>';
	} elseif ( $c['prijs'] ) {
		$price .= ( $c['oud'] > $c['prijs'] ? '<s>' . esc_html( zeplanix_price( $c['oud'] ) ) . '</s>' : '' ) . '<b>' . esc_html( zeplanix_price( $c['prijs'] ) ) . '</b>' . '<span class="zeplanix-card-vat">' . esc_html( $c['btw'] ? zeplanix_t( $c['btw'] ) : zeplanix_vat_note() ) . '</span>' . wp_kses( (string) apply_filters( 'zeplanix_card_price_extra', '', $id, $c['prijs'] ), zeplanix_kses_html() ); // Zeplanix One Pro: financiering op de kaart
	} else {
		$price .= '<b class="is-small">' . esc_html( zeplanix_t( 'op_aanvraag' ) ) . '</b>';
	}
	$price .= '</div>';
	$price  = wp_kses( (string) apply_filters( 'zeplanix_card_price_html', $price, $id, $c ), zeplanix_kses_html() ); // 1.42.0: o.a. Rent · 2.2.9: opgeschoond

	/* kenmerken: lijst = bouwjaar, km, brandstof, transmissie · raster = km, transmissie, brandstof */
	$specs = array();
	if ( $c['jaar'] ) {
		$specs[] = array( 'calendar', zeplanix_label( 'bouwjaar' ), $c['jaar'], 'is-jaar' );
	}
	if ( zeplanix_uses_hours( $c['id'] ) ) {
		foreach ( ( zeplanix_is_boot( $c['id'] ) ? array( 'lengte' => 'route', 'uren' => 'clock' ) : array( 'uren' => 'clock' ) ) as $bk => $bi ) {
			if ( '' !== zeplanix_get( $c['id'], $bk ) ) {
				$specs[] = array( $bi, zeplanix_label( $bk ), zeplanix_spec_value( $c['id'], $bk ), 'is-' . $bk );
			}
		}
	}
	if ( $c['km'] && ! zeplanix_uses_hours( $c['id'] ) && zeplanix_has_meter( $c['id'] ) ) {
		$specs[] = array( 'gauge', 'klassiek' === zeplanix_page_style() ? zeplanix_l( 'Kilometerstand', 'Mileage', 'Kilométrage', 'Kilometerstand', 'Kilometraje' ) : zeplanix_l( 'Km-stand', 'Mileage', 'Kilométrage', 'Kilometerstand' , 'Kilometraje'), zeplanix_dist( $c['km'] ), 'is-km' ); // 2.2.16: Klassiek zoals de showroom
	}
	if ( $c['brandstof'] ) {
		$specs[] = array( 'fuel', zeplanix_label( 'brandstof' ), zeplanix_tr( zeplanix_fuel_short( $c['brandstof'] ) ), 'is-fuel' );
	}
	if ( $c['trans'] ) {
		$specs[] = array( 'gear', zeplanix_label( 'transmissie' ), 'Handgeschakeld' === $c['trans'] ? zeplanix_l( 'Manueel', 'Manual', 'Manuelle', 'Schaltgetriebe', 'Manual' ) : zeplanix_tr( $c['trans'] ), 'is-trans' );
	}
	if ( $specs ) {
		$o .= '<ul class="zeplanix-card-specs">';
		foreach ( $specs as $sp ) {
			$o .= '<li class="' . esc_attr( $sp[3] ) . '">' . zeplanix_icon( $sp[0] ) . '<span><small>' . esc_html( $sp[1] ) . '</small><b>' . esc_html( $sp[2] ) . '</b></span></li>';
		}
		$o .= '</ul>';
	}

	/* Car-Pass / stocknummer */
	$cp    = zeplanix_get( $id, 'carpass' );
	$stock = zeplanix_get( $id, 'stock' );
	/* 1.42.0 Signature: één rustige regel (km · brandstof · transmissie) en een "Details"-link naast de prijs. Alleen zichtbaar in Signature. */
	$inl = array();
	foreach ( $specs as $sp ) {
		if ( 'is-lengte' !== $sp[3] ) { // 2.0.4: met bouwjaar, zoals de showroom
			$inl[] = '<span>' . esc_html( $sp[2] ) . '</span>';
		}
	}
	if ( $inl ) {
		$o .= '<div class="zeplanix-card-inline">' . implode( '<i aria-hidden="true"></i>', $inl ) . '</div>';
	}
	$more = '<a class="zeplanix-card-more" href="' . esc_url( $c['url'] ) . '" tabindex="-1" aria-hidden="true">' . esc_html( zeplanix_l( 'Bekijk voertuig', 'View vehicle', 'Voir le véhicule', 'Fahrzeug ansehen', 'Ver vehículo' ) ) . ' ›</a>'; // 2.0.4: zoals de showroom
	$o .= '<div class="zeplanix-card-foot"><div class="zeplanix-card-pricewrap">' . $price . ( $sold ? '' : zeplanix_card_hist( $id, $cp ) ) . $more;
	if ( $cp || $stock ) {
		$o .= '<div class="zeplanix-card-tags">' . ( $cp ? zeplanix_carpass_badge( $cp ) . zeplanix_card_rep( $cp ) : '' ) . ( $stock ? '<span>' . esc_html( ( zeplanix_l( 'Stocknr. ', 'Stock no. ', 'N° de stock ', 'Bestandsnr. ' , 'N.º stock ') ) . $stock ) . '</span>' : '' ) . '</div>';
	}

	$o .= '</div>';

	/* knoppen (in lijstweergave) */
	$o .= '<div class="zeplanix-card-actions">';
	if ( ! $sold && zeplanix_mod( 'proefrit' ) ) {
		$o .= '<a class="zeplanix-cbtn" href="' . esc_url( $c['url'] . '#proefrit' ) . '">' . zeplanix_icon( 'wheel' ) . esc_html( zeplanix_afspraak_txt( $c['id'] ) ) . '</a>';
	}
	if ( ! $sold ) {
		$o .= '<a class="zeplanix-cbtn is-wa" href="' . esc_url( zeplanix_wa_link( ( zeplanix_l( 'Hallo ' . zeplanix_name() . ', ik ben geïnteresseerd in de ', 'Hello ' . zeplanix_name() . ', I am interested in the ', 'Bonjour ' . zeplanix_name() . ', je suis intéressé par la ', 'Hallo ' . zeplanix_name() . ', ich interessiere mich für den ' , 'Hola ' . zeplanix_name() . ', me interesa el ') ) . $c['title'] . ' ' . get_permalink( $id ) ) ) /* 2.2.20: spatie i.p.v. regeleinde (dat viel weg, link plakte aan de naam) */ . '" target="_blank" rel="noopener">' . zeplanix_icon( 'whatsapp' ) . 'WhatsApp</a>';
	}
	$o .= '<a class="zeplanix-cbtn is-main" href="' . esc_url( $c['url'] ) . '">' . '<span class="zeplanix-cb-s">' . esc_html( zeplanix_l( 'Bekijk', 'View', 'Voir', 'Ansehen', 'Ver' ) ) . '</span><span class="zeplanix-cb-l">' . esc_html( zeplanix_l( 'Bekijk voertuig', 'View vehicle', 'Voir le véhicule', 'Fahrzeug ansehen', 'Ver vehículo' ) ) . '</span>' . zeplanix_icon( 'arrow' ) . '</a>';
	$o .= '</div></div>';
	$o .= '</div></article>';
	$f = (string) apply_filters( 'zeplanix_card_html', $o, $id, $c ); // 1.42.0: o.a. Rent (beschikbaarheidslabel)
	return $f === $o ? $o : wp_kses( $f, zeplanix_kses_html() ); // 2.2.9: HTML uit filters opschonen ($o is al per stuk geëscapet)
}

/** Proefrit-dagen voor de komende 3 weken volgens de ingestelde uren. */
function zeplanix_testdrive_days() {
	$uren = array();
	foreach ( preg_split( '/\r\n|\r|\n/', zeplanix_opt( 'uren' ) ) as $line ) {
		/* 2.2.20: ook een reeks dagen (1-5=09:00-18:00, 1-7=09:00-21:00) */
		if ( preg_match( '/^\s*([1-7])\s*(?:-\s*([1-7])\s*)?=\s*(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})/', $line, $m ) ) {
			$tot = '' !== $m[2] ? (int) $m[2] : (int) $m[1];
			for ( $w = (int) $m[1]; $w <= max( (int) $m[1], $tot ); $w++ ) {
				$uren[ $w ] = array( $m[3], $m[4] );
			}
		}
	}
	if ( ! $uren ) {
		/* 2.2.20: leeg of niet herkend ("Enkel op afspraak") gaf een lege agenda en een proefrit die niet te boeken was → elke dag */
		$fb = (array) apply_filters( 'zeplanix_testdrive_fallback', array( '09:00', '20:00' ) );
		for ( $w = 1; $w <= 7; $w++ ) {
			$uren[ $w ] = array( (string) $fb[0], (string) $fb[1] );
		}
	}
	$en    = zeplanix_is_en();
	$names = array(
		'nl' => array( array( 1 => 'ma', 'di', 'wo', 'do', 'vr', 'za', 'zo' ), array( 1 => 'jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec' ) ),
		'en' => array( array( 1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ), array( 1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ) ),
		'fr' => array( array( 1 => 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim' ), array( 1 => 'janv', 'févr', 'mars', 'avr', 'mai', 'juin', 'juil', 'août', 'sept', 'oct', 'nov', 'déc' ) ),
		'de' => array( array( 1 => 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So' ), array( 1 => 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez' ) ),
	);
	$names['es'] = zeplanix_es_dates();
	$nm    = isset( $names[ zeplanix_lang() ] ) ? $names[ zeplanix_lang() ] : ( zeplanix_is_xlang() ? array( array_map( 'zeplanix_xl', $names['en'][0] ), array_map( 'zeplanix_xl', $names['en'][1] ) ) : $names['nl'] );
	$dn    = $nm[0];
	$mn    = $nm[1];
	$out   = array();
	$tz    = wp_timezone();
	$today = new DateTime( 'now', $tz );
	for ( $i = 1; $i <= 21; $i++ ) {
		$d = clone $today;
		$d->modify( '+' . $i . ' day' );
		$w = (int) $d->format( 'N' );
		if ( ! isset( $uren[ $w ] ) ) {
			continue;
		}
		$out[] = array(
			'v' => $d->format( 'Y-m-d' ),
			'l' => ucfirst( $dn[ $w ] ) . ' ' . $d->format( 'j' ) . ' ' . $mn[ (int) $d->format( 'n' ) ],
			'f' => $uren[ $w ][0],
			't' => $uren[ $w ][1],
		);
	}
	return $out;
}

/**
 * Proefrit-aanvraag bewaren en de mail naar de dealer sturen. Ook gebruikt door de showroomtest (2.1.0).
 *
 * @param array $f    naam, tel, mail, dag, uur, bericht, inruil (al gecontroleerd).
 * @param int   $car  Voertuig.
 * @param bool  $test Testaanvraag: gemarkeerd in de titel, in de mail en met _r_test.
 * @return array rid (0 als bewaren mislukt), mail (true als wp_mail() de verzending meldde), mail_error, to.
 */
function zeplanix_testdrive_save( $f, $car, $test = false ) {
	$wagen = html_entity_decode( get_the_title( $car ), ENT_QUOTES, 'UTF-8' ); // 2.2.21/2.6.10: geen &#8220; in mails
	$naam  = (string) $f['naam'];
	$mail  = isset( $f['mail'] ) ? (string) $f['mail'] : '';
	$ruil  = ! empty( $f['inruil'] );
	$rid   = wp_insert_post(
		array(
			'post_type'   => 'zeplanix_aanvraag',
			'post_status' => 'publish',
			'post_title'  => ( $test ? 'TEST · ' : '' ) . $naam . ' · ' . $wagen,
		)
	);
	if ( $rid && ! is_wp_error( $rid ) ) {
		foreach ( array( 'wagen' => $wagen, 'naam' => $naam, 'tel' => (string) $f['tel'], 'mail' => $mail, 'dag' => (string) $f['dag'], 'uur' => (string) $f['uur'], 'bericht' => isset( $f['bericht'] ) ? (string) $f['bericht'] : '', 'inruil' => $ruil ? '1' : '' ) as $k => $v ) {
			update_post_meta( $rid, '_zeplanix_r_' . $k, $v );
		}
		update_post_meta( $rid, '_zeplanix_r_car', $car );
		if ( $test ) {
			update_post_meta( $rid, '_zeplanix_r_test', '1' );
		}
	} else {
		$rid = 0;
	}
	$to      = zeplanix_opt( 'email' );
	$to      = is_email( $to ) ? $to : get_option( 'admin_email' );
	$o       = 'zeplanix_owner_tr';
	$subject = ( $test ? '[TEST] ' : '' ) . $o( 'Proefrit-aanvraag: {wagen} ({dag} {uur})', array( 'wagen' => $wagen, 'dag' => $f['dag'], 'uur' => $f['uur'] ) );
	$body    = ( $test ? $o( 'Dit is een testaanvraag van de installatiewizard. Je mag ze verwijderen.' ) . "\n\n" : '' )
		. $o( 'Nieuwe proefrit-aanvraag via de website' ) . "\n\n"
		. ( function_exists( 'zeplanix_vnoun' ) ? zeplanix_vnoun( $o( 'Wagen:' ) ) : $o( 'Wagen:' ) ) . ' ' . $wagen . "\n" . get_permalink( $car ) . "\n\n"
		. $o( 'Dag:' ) . ' ' . $f['dag'] . "\n" . $o( 'Tijdstip:' ) . ' ' . $f['uur'] . "\n\n"
		. $o( 'Naam:' ) . ' ' . $naam . "\n" . $o( 'Telefoon:' ) . ' ' . $f['tel'] . "\n" . $o( 'E-mail:' ) . ' ' . $mail . "\n" . $o( 'Inruil:' ) . ' ' . ( $ruil ? $o( 'ja' ) : $o( 'nee' ) ) . "\n\n"
		. ( ! empty( $f['bericht'] ) ? $o( 'Opmerking:' ) . "\n" . $f['bericht'] . "\n\n" : '' )
		. $o( 'Alle aanvragen:' ) . ' ' . admin_url( 'edit.php?post_type=zeplanix_aanvraag' );
	$headers = array();
	if ( $mail ) {
		$headers[] = 'Reply-To: ' . $naam . ' <' . $mail . '>';
	}
	$err   = '';
	$catch = function ( $e ) use ( &$err ) {
		$err = is_wp_error( $e ) ? $e->get_error_message() : '';
	};
	add_action( 'wp_mail_failed', $catch );
	$sent = (bool) wp_mail( $to, $subject, $body, $headers );
	remove_action( 'wp_mail_failed', $catch );
	return array( 'rid' => (int) $rid, 'mail' => $sent, 'mail_error' => $err, 'to' => $to );
}

/* ---------------------------------------------------------------
 * Proefrit-aanvraag ontvangen
 * ------------------------------------------------------------- */
add_action( 'wp_ajax_zeplanix_proefrit', 'zeplanix_handle_testdrive' );
add_action( 'wp_ajax_nopriv_zeplanix_proefrit', 'zeplanix_handle_testdrive' );

/**
 * 2.2.23: toestemmingsvak voor elk bezoekersformulier (één bron; Pro gebruikt het ook).
 * Het verborgen veld okv laat de server weten dat dit formulier een vinkje had: oude, gecachete
 * pagina's zonder vinkje blijven zo werken tot de cache vernieuwt.
 */
function zeplanix_consent_field() {
	$url = get_privacy_policy_url();
	if ( ! $url ) {
		$url = (string) zeplanix_opt( 'privacy_url' );
	}
	$txt = zeplanix_l( 'Ik ga akkoord dat mijn gegevens gebruikt worden om op deze aanvraag te antwoorden.', 'I agree that my details are used to reply to this request.', 'J\'accepte que mes données soient utilisées pour répondre à cette demande.', 'Ich bin einverstanden, dass meine Angaben zur Beantwortung dieser Anfrage verwendet werden.', 'Acepto que mis datos se utilicen para responder a esta solicitud.' );
	return '<label class="zeplanix-check is-wide zeplanix-consent"><input type="hidden" name="okv" value="1"><input type="checkbox" name="ok" value="1" required><span>' . esc_html( $txt ) . ( $url ? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( zeplanix_l( 'Privacy', 'Privacy', 'Confidentialité', 'Datenschutz', 'Privacidad' ) ) . '</a>' : '' ) . '</span></label>';
}

function zeplanix_handle_testdrive() {
	/* 2.2.4: nonce verplicht. Verlopen (pagina lang in een cache)? Dan krijgt het formulier één keer een verse nonce. */
	if ( ! check_ajax_referer( 'zeplanix_proefrit', 'nonce', false ) ) {
		wp_send_json_error( array( 'code' => 'nonce', 'nonce' => wp_create_nonce( 'zeplanix_proefrit' ) ), 403 );
	}
	/* Daarnaast: honeypot, tijdscontrole en limiet per IP. */
	$p = zeplanix_post_fields( array( 'website', 't', 'car', 'naam', 'tel', 'mail', 'dag', 'uur', 'bericht', 'inruil', 'ok', 'okv' ), array(), 'zeplanix_proefrit', 'nonce' );
	if ( ! empty( $p['website'] ) || empty( $p['t'] ) || ( time() - (int) $p['t'] ) < 3 ) {
		wp_send_json_error( 'spam', 400 );
	}
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'zeplanix_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 5 ) {
		wp_send_json_error( 'limit', 429 );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );

	$car   = isset( $p['car'] ) ? absint( $p['car'] ) : 0;
	$naam  = isset( $p['naam'] ) ? sanitize_text_field( $p['naam'] ) : '';
	$tel   = isset( $p['tel'] ) ? sanitize_text_field( $p['tel'] ) : '';
	$mail  = isset( $p['mail'] ) ? sanitize_email( $p['mail'] ) : '';
	$dag   = isset( $p['dag'] ) ? sanitize_text_field( $p['dag'] ) : '';
	$uur   = isset( $p['uur'] ) ? sanitize_text_field( $p['uur'] ) : '';
	$msg   = isset( $p['bericht'] ) ? sanitize_textarea_field( $p['bericht'] ) : '';
	$ruil  = ! empty( $p['inruil'] );
	/* 2.2.29: alleen een gepubliceerde wagen; een concept, privé-wagen of ander bericht krijgt niets (ook geen mail). */
	if ( ! zeplanix_is_public_listing( $car ) ) {
		wp_send_json_error( 'vehicle', 404 );
	}
	if ( ! $naam || ! $tel || ! $dag || ! $uur ) {
		wp_send_json_error( 'missing', 400 );
	}
	if ( ! empty( $p['okv'] ) && empty( $p['ok'] ) ) { // 2.2.23: toestemming verplicht
		wp_send_json_error( 'missing', 400 );
	}
	zeplanix_testdrive_save( array( 'naam' => $naam, 'tel' => $tel, 'mail' => $mail, 'dag' => $dag, 'uur' => $uur, 'bericht' => $msg, 'inruil' => $ruil ), $car );
	/* 2.2.21: bevestiging aan de klant, in zijn taal (bod, inruil en financiering deden dat al; de proefrit niet) */
	if ( $mail && is_email( $mail ) ) {
		$wagen  = html_entity_decode( get_the_title( $car ), ENT_QUOTES, 'UTF-8' );
		$moment = trim( preg_replace( '/\s*\([^)]*\)\s*$/', '', $dag ) . ' ' . zeplanix_l( 'om', 'at', 'à', 'um', 'a las' ) . ' ' . $uur );
		$adres  = trim( (string) zeplanix_opt( 'adres' ) );
		$c      = sprintf( zeplanix_l( 'Hallo %1$s,', 'Hello %1$s,', 'Bonjour %1$s,', 'Hallo %1$s,', 'Hola %1$s:' ), $naam ) . "\n\n"
			. sprintf( zeplanix_l( 'We hebben uw aanvraag voor een proefrit met de %s goed ontvangen.', 'We have received your request for a test drive with the %s.', 'Nous avons bien reçu votre demande d\'essai de la %s.', 'Wir haben Ihre Anfrage für eine Probefahrt mit dem %s erhalten.', 'Hemos recibido su solicitud de prueba del %s.' ), $wagen ) . "\n"
			. zeplanix_l( 'Gewenst moment', 'Preferred time', 'Moment souhaité', 'Gewünschter Termin', 'Momento deseado' ) . ': ' . $moment . "\n\n"
			. zeplanix_l( 'We bevestigen uw afspraak zo snel mogelijk.', 'We will confirm your appointment as soon as possible.', 'Nous confirmerons votre rendez-vous dès que possible.', 'Wir bestätigen Ihren Termin so schnell wie möglich.', 'Confirmaremos su cita lo antes posible.' ) . "\n\n"
			. ( '' !== $adres ? $adres . "\n" : '' )
			. zeplanix_lang_url( get_permalink( $car ) ) . "\n\n" . zeplanix_name();
		wp_mail( $mail, sprintf( zeplanix_l( 'Uw proefrit met de %s', 'Your test drive with the %s', 'Votre essai de la %s', 'Ihre Probefahrt mit dem %s', 'Su prueba del %s' ), $wagen ), $c );
	}
	do_action( 'zeplanix_testdrive_sent', $car );
	wp_send_json_success();
}

/* ---------- accentkleur van de website (Instellingen > Accentkleur) ---------- */
function zeplanix_hex_mix( $hex, $to, $t ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$c = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	$o = array();
	foreach ( $c as $i => $v ) {
		$o[ $i ] = (int) round( $v + ( $to[ $i ] - $v ) * $t );
	}
	return $o;
}
function zeplanix_accent_css() {
	$a = sanitize_hex_color( zeplanix_opt( 'accent' ) ); // accentkleur van de website: ook in Free (masterplan: basisinstellingen en kleuren)
	$a = $a ? $a : '#2563EB';
	$pal = function_exists( 'zeplanix_accent_palet_root' ) ? zeplanix_accent_palet_root() : '';
	if ( '' !== $pal ) {
		$a = $pal; // 2.2.28: Klassiek en Basis volgen het accentpalet van het thema
	}
	$rgb = zeplanix_hex_mix( $a, array( 0, 0, 0 ), 0 );
	$f   = function ( $c ) {
		return sprintf( '#%02x%02x%02x', $c[0], $c[1], $c[2] );
	};
	/* 2.2.2: de eigen keuze (ook een lichte kleur) voor knoppen op een donkere achtergrond, zoals de cookiebanner, met passende tekstkleur. */
	$raw = get_option( 'zeplanix_settings', array() );
	$raw = is_array( $raw ) && ! empty( $raw['accent'] ) ? sanitize_hex_color( $raw['accent'] ) : '';
	$raw = $raw && '' === $pal ? $raw : $a;
	$rtx = zeplanix_hex_luminance( $raw ) > 0.4 ? '#0b0c0e' : '#ffffff';
	/* 2.2.27: alleen gecontroleerde hexkleuren en gehele getallen, elk apart geëscapet. */
	return ':root{--zeplanix-raw:' . esc_attr( $raw ) . ';--zeplanix-rawtx:' . esc_attr( $rtx ) . ';--zeplanix-b:' . esc_attr( $a ) . ';--zeplanix-rgb:' . esc_attr( implode( ',', array_map( 'absint', $rgb ) ) ) . ';--zeplanix-b2:' . esc_attr( $f( zeplanix_hex_mix( $a, array( 255, 255, 255 ), .18 ) ) ) . ';--zeplanix-bd:' . esc_attr( $f( zeplanix_hex_mix( $a, array( 0, 0, 0 ), .18 ) ) ) . ';--zeplanix-bl:' . esc_attr( $f( zeplanix_hex_mix( $a, array( 255, 255, 255 ), .5 ) ) ) . '}';
}
function zeplanix_app_accent_css() {
	$a = sanitize_hex_color( (string) apply_filters( 'zeplanix_app_accent', '#E1121F' ) ); // eigen kleur van de app: Zeplanix One Pro
	$a = $a ? $a : '#E1121F';
	$f = function ( $c ) {
		return sprintf( '#%02x%02x%02x', $c[0], $c[1], $c[2] );
	};
	return ':root{--vapp:' . esc_attr( $a ) . ';--vapp-rgb:' . esc_attr( implode( ',', array_map( 'absint', zeplanix_hex_mix( $a, array( 0, 0, 0 ), 0 ) ) ) ) . ';--vapp-d:' . esc_attr( $f( zeplanix_hex_mix( $a, array( 0, 0, 0 ), .2 ) ) ) . ';--vapp-l:' . esc_attr( $f( zeplanix_hex_mix( $a, array( 255, 255, 255 ), .3 ) ) ) . '}';
}
add_action( 'admin_enqueue_scripts', function () {
	if ( ! zeplanix_admin_is_plugin_screen() ) { // 2.2.31: alleen op de eigen schermen
		return;
	}
	wp_add_inline_style( 'zeplanix-menu', zeplanix_app_accent_css() ); // 2.2.27: elke waarde geëscapet in de functie
}, 20 );
add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'zeplanix-accent', false, array(), ZEPLANIX_VERSION );
	wp_enqueue_style( 'zeplanix-accent' );
	wp_add_inline_style( 'zeplanix-accent', zeplanix_accent_css() ); // 2.2.27: elke waarde geëscapet in de functie
	/* 2.2.27: uitbreidingen (Zeplanix One Pro: stijl van de gegevensvakjes) voegen hier hun eigen, zelf geëscapete stijl toe
	   met wp_add_inline_style( $handle, … ); de gratis plugin geeft geen filteruitvoer meer door aan een stijl. */
	do_action( 'zeplanix_accent_styles', 'zeplanix-accent' );
}, 1 );


/* 2.2.27: oudere functies blijven bestaan voor Zeplanix One Pro en eigen code, zodat niets stukgaat. */
function zeplanix_vakjes_css() {
	return ''; // vervangen door de actie zeplanix_accent_styles
}
function zeplanix_theme_font_css() {
	return ''; // vervangen door assets/theme-font.css
}

/** Kleurfamilie voor de kleurfilter, uit de vrije tekst (bv. "Obsidiaanzwart metallic" = zwart). */
function zeplanix_kleur_fam( $txt ) {
	$t = strtolower( remove_accents( (string) $txt ) );
	if ( '' === $t ) {
		return '';
	}
	$map = array(
		'zwart' => array( 'zwart', 'black', 'noir', 'schwarz', 'negro', 'nero', 'obsidi', 'onyx' ),
		'wit'   => array( 'wit', 'white', 'blanc', 'weiss', 'weis', 'blanco', 'bianco', 'parelmoer', 'pearl', 'ivoor' ),
		'zilver' => array( 'zilver', 'silver', 'argent', 'silber', 'plata', 'argento' ),
		'grijs' => array( 'grijs', 'grey', 'gray', 'gris', 'grau', 'grigio', 'antraciet', 'anthrac', 'graphit', 'grafiet', 'titan', 'nardo' ),
		'blauw' => array( 'blauw', 'blue', 'bleu', 'blau', 'azul', 'blu' ),
		'rood'  => array( 'rood', 'red', 'rouge', 'rot', 'rojo', 'rosso', 'bordeaux' ),
		'groen' => array( 'groen', 'green', 'vert', 'grun', 'verde' ),
		'geel'  => array( 'geel', 'yellow', 'jaune', 'gelb', 'amarillo', 'giallo' ),
		'oranje' => array( 'oranje', 'orange', 'naranja', 'arancio' ),
		'bruin' => array( 'bruin', 'brown', 'brun', 'braun', 'marron', 'beige', 'bronze', 'brons', 'champagne' ),
	);
	foreach ( $map as $fam => $words ) {
		foreach ( $words as $w ) {
			if ( false !== strpos( $t, $w ) ) {
				return $fam;
			}
		}
	}
	return '';
}

/** Kleurfamilies: sleutel => array( naam, hex ). */
function zeplanix_kleur_fams() {
	return array(
		'blauw'  => array( zeplanix_l( 'Blauw', 'Blue', 'Bleu', 'Blau', 'Azul' ), '#1E5BD8' ),
		'zwart'  => array( zeplanix_l( 'Zwart', 'Black', 'Noir', 'Schwarz', 'Negro' ), '#111111' ),
		'grijs'  => array( zeplanix_l( 'Grijs', 'Grey', 'Gris', 'Grau', 'Gris' ), '#9CA3AF' ),
		'zilver' => array( zeplanix_l( 'Zilver', 'Silver', 'Argent', 'Silber', 'Plata' ), '#D1D5DB' ),
		'rood'   => array( zeplanix_l( 'Rood', 'Red', 'Rouge', 'Rot', 'Rojo' ), '#C0392B' ),
		'wit'    => array( zeplanix_l( 'Wit', 'White', 'Blanc', 'Weiß', 'Blanco' ), '#FFFFFF' ),
		'groen'  => array( zeplanix_l( 'Groen', 'Green', 'Vert', 'Grün', 'Verde' ), '#2E7D32' ),
		'geel'   => array( zeplanix_l( 'Geel', 'Yellow', 'Jaune', 'Gelb', 'Amarillo' ), '#F2C94C' ),
		'oranje' => array( zeplanix_l( 'Oranje', 'Orange', 'Orange', 'Orange', 'Naranja' ), '#F2994A' ),
		'bruin'  => array( zeplanix_l( 'Bruin / beige', 'Brown / beige', 'Brun / beige', 'Braun / Beige', 'Marrón / beige' ), '#8B6B4A' ),
	);
}

/** Troeven van een voertuig voor de filter: eerste eigenaar, onderhoud, ongevalvrij, rijklaar. */
function zeplanix_troeven( $id ) {
	$t = array();
	if ( '1' === (string) zeplanix_get( $id, 'eigenaars' ) ) {
		$t[] = 'eig1';
	}
	foreach ( array( 'onderhoud', 'ongevalvrij', 'rijklaar' ) as $k ) {
		if ( '1' === (string) zeplanix_get( $id, $k ) ) {
			$t[] = $k;
		}
	}
	return $t;
}

/** Namen van de troeven. */
function zeplanix_troef_namen() {
	return array(
		'eig1'        => zeplanix_l( 'Eerste eigenaar', 'First owner', 'Première main', 'Erstbesitz', 'Primer propietario' ),
		'onderhoud'   => zeplanix_l( 'Volledige onderhoudshistoriek', 'Full service history', 'Historique d’entretien complet', 'Lückenlos scheckheftgepflegt', 'Historial de mantenimiento completo' ),
		'ongevalvrij' => zeplanix_l( 'Ongevalvrij', 'Accident-free', 'Sans accident', 'Unfallfrei', 'Sin accidentes' ),
		'rijklaar'    => zeplanix_l( 'Rijklaar', 'Ready to drive', 'Prêt à rouler', 'Fahrbereit', 'Listo para circular' ),
	);
}


/** Rapportbadge zoals de showroom (schildje + naam + landcode); zichtbaar in de showroomkaart. */
/**
 * 1.46.0 – Merk rechtsboven op de kaart (Signature): het ingestelde merklogo, anders een nette monogram met de beginletters.
 * Puur decoratief (de merknaam staat al in de kaart), daarom aria-hidden.
 */
function zeplanix_card_brand( $merk ) {
	$merk = trim( (string) $merk );
	if ( '' === $merk ) {
		return '';
	}
	$logo = zeplanix_logo( $merk, 'zeplanix-card-brand-img' );
	if ( $logo ) {
		return '<span class="zeplanix-card-brand has-logo" aria-hidden="true">' . $logo . '</span>';
	}
	$w  = preg_split( '/[\s\-]+/u', $merk, -1, PREG_SPLIT_NO_EMPTY );
	$in = count( $w ) > 1 ? mb_substr( $w[0], 0, 1 ) . mb_substr( $w[1], 0, 1 ) : ( mb_strlen( $merk ) <= 3 ? $merk : mb_substr( $merk, 0, 2 ) );
	return '<span class="zeplanix-card-brand" aria-hidden="true"><b>' . esc_html( zeplanix_upper( $in ) ) . '</b></span>';
}

/**
 * 1.46.0 – Historiekrapport van het land naast de prijs (Signature).
 * Met een rapportlink: klikbaar. Zonder link alleen in landen waar elk tweedehands auto/bestelwagen dat rapport heeft
 * (België, Nederland, Frankrijk, Spanje of een vast gekozen rapport); bij boten, motoren en andere soorten dan niet.
 */
function zeplanix_card_hist( $id, $url ) {
	$land = strtoupper( (string) zeplanix_opt( 'land' ) );
	$in   = zeplanix_icon( 'shield' ) . '<b>' . esc_html( zeplanix_rapport() ) . '</b>' . ( $land ? '<i>' . esc_html( $land ) . '</i>' : '' );
	if ( $url ) {
		return '<a class="zeplanix-card-hist" href="' . esc_url( $url ) . '" target="_blank" rel="noopener nofollow" title="' . esc_attr( zeplanix_rapport_txt( zeplanix_l( 'Bekijk het Car-Pass rapport', 'View the Car-Pass report', 'Voir le rapport Car-Pass', 'Car-Pass-Bericht ansehen', 'Ver el informe Car-Pass' ) ) ) . '">' . $in . '</a>';
	}
	if ( zeplanix_rapport_standaard() && in_array( zeplanix_soort( $id ), array( 'auto', 'bestel' ), true ) ) {
		return '<span class="zeplanix-card-hist" title="' . esc_attr( zeplanix_rapport_txt( zeplanix_l( 'Met Car-Pass', 'With Car-Pass', 'Avec Car-Pass', 'Mit Car-Pass', 'Con Car-Pass' ) ) ) . '">' . $in . '</span>';
	}
	/* 2.2.20: lege plek (geen historiekrapport, bv. motor) – Pro zet hier het logo van de kredietpartner */
	return (string) apply_filters( 'zeplanix_card_hist_leeg', '', $id );
}

function zeplanix_card_rep( $url ) {
	$land = strtoupper( (string) zeplanix_opt( 'land' ) );
	return '<a class="zeplanix-rep" href="' . esc_url( $url ) . '" target="_blank" rel="noopener nofollow">' . zeplanix_icon( 'shield' ) . '<b>' . esc_html( zeplanix_rapport() ) . '</b>' . ( $land ? '<i>' . esc_html( $land ) . '</i>' : '' ) . '</a>';
}
