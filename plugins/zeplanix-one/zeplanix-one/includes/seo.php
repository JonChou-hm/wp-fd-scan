<?php
/**
 * Snelheid, vindbaarheid en veiligheid:
 * - grote homepagefoto vooraf laden (snellere LCP)
 * - AutoDealer-gegevens voor Google (adres, uren, telefoon)
 * - /llms.txt voor AI-zoekmachines
 * - beveiligingsheaders via .htaccess
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- grote homepagefoto vooraf laden ---------- */
function zeplanix_hero_first_image_id() {
	$img = zeplanix_opt( 'hero_beeld' );
	if ( $img ) {
		return (int) attachment_url_to_postid( $img );
	}
	$cars = zeplanix_hero_cars( 1 );
	if ( $cars ) {
		$g = zeplanix_gallery_ids( $cars[0]->ID );
		return $g ? (int) $g[0] : 0;
	}
	return 0;
}

function zeplanix_page_has_hero() {
	if ( ! is_singular() ) {
		return false;
	}
	$id = get_queried_object_id();
	$c  = (string) get_post_field( 'post_content', $id ) . (string) get_post_meta( $id, '_elementor_data', true );
	return false !== strpos( $c, '[zeplanix_hero' ) && false === strpos( $c, 'beeld=' );
}

add_action( 'wp_head', function () {
	if ( ! zeplanix_page_has_hero() ) {
		return;
	}
	$aid = zeplanix_hero_first_image_id();
	if ( ! $aid ) {
		return;
	}
	$src    = wp_get_attachment_image_url( $aid, 'full' );
	$srcset = wp_get_attachment_image_srcset( $aid, 'full' );
	if ( $src ) {
		echo '<link rel="preload" as="image" href="' . esc_url( $src ) . '"' . ( $srcset ? ' imagesrcset="' . esc_attr( $srcset ) . '" imagesizes="100vw"' : '' ) . ' fetchpriority="high">' . "\n";
	}
}, 2 );

/* ---------- AutoDealer-gegevens voor Google (alleen op de homepage) ---------- */
add_action( 'wp_head', function () {
	if ( ! is_front_page() ) {
		return;
	}
	$days  = array( 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday' );
	$hours = array();
	foreach ( preg_split( '/\r?\n/', (string) zeplanix_opt( 'uren' ) ) as $line ) {
		if ( preg_match( '/^\s*([1-7])\s*=\s*(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})/', $line, $m ) ) {
			$hours[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . $days[ (int) $m[1] ], 'opens' => $m[2], 'closes' => $m[3] );
		}
	}
	$adres = (string) zeplanix_opt( 'adres' );
	$addr  = array( '@type' => 'PostalAddress', 'addressCountry' => (string) zeplanix_opt( 'land' ) );
	if ( preg_match( '/^(.*?),\s*(\d{4,5}(?:\s?[A-Z]{2})?)\s+(.+)$/u', $adres, $m ) ) {
		$addr['streetAddress']   = trim( $m[1] );
		$addr['postalCode']      = $m[2];
		$addr['addressLocality'] = trim( $m[3] );
	} else {
		$addr['streetAddress'] = $adres;
	}
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	$d       = array(
		'@context'     => 'https://schema.org',
		'@type'        => 'AutoDealer',
		'@id'          => home_url( '/#autodealer' ),
		'name'         => zeplanix_name(),
		'url'          => home_url( '/' ),
		'telephone'    => zeplanix_opt( 'telefoon' ),
		'email'        => zeplanix_opt( 'email' ),
		'address'      => $addr,
		'priceRange'   => str_repeat( zeplanix_valuta_sym(), 3 ),
		'currenciesAccepted' => zeplanix_valuta(),
		'areaServed'   => (string) zeplanix_opt( 'land' ),
	);
	if ( $logo_id ) {
		$d['logo'] = wp_get_attachment_image_url( $logo_id, 'full' );
	}
	$hero = zeplanix_hero_first_image_id();
	if ( $hero ) {
		$d['image'] = wp_get_attachment_image_url( $hero, 'large' );
	}
	if ( $hours ) {
		$d['openingHoursSpecification'] = $hours;
	}
	if ( zeplanix_opt( 'btw' ) ) {
		$d['vatID'] = zeplanix_opt( 'btw' );
	}
	$same = array_filter( array( zeplanix_opt( 'instagram' ), zeplanix_opt( 'facebook' ) ) );
	if ( $same ) {
		$d['sameAs'] = array_values( $same );
	}
	wp_print_inline_script_tag( wp_json_encode( $d, JSON_HEX_TAG | JSON_HEX_AMP ), array( 'type' => 'application/ld+json' ) ); // 2.2.24: geen < of > in het scriptblok (WP 7.1 weigert het blok anders; veiliger op elke versie)
}, 20 );

/* ---------- /llms.txt ---------- */
add_action( 'init', function () {
	$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
	$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	if ( rtrim( (string) $home, '/' ) . '/llms.txt' !== $path ) {
		return;
	}
	$o  = '# ' . zeplanix_name() . "\n\n";
	$oms = trim( (string) zeplanix_opt( 'seo_omschrijving' ) );
	$o .= '> ' . ( '' !== $oms ? $oms : zeplanix_l( 'Occasions en tweedehands wagens.', 'Used cars and pre-owned vehicles.', 'Véhicules d\'occasion.', 'Gebrauchtwagen und Gebrauchtfahrzeuge.', 'Coches y vehículos de ocasión.' ) ) . ( zeplanix_opt( 'adres' ) ? ' ' . zeplanix_l( 'Adres', 'Address', 'Adresse', 'Adresse', 'Dirección' ) . ': ' . zeplanix_opt( 'adres' ) . '.' : '' ) . ( zeplanix_opt( 'garantie' ) ? ' ' . zeplanix_l( 'Garantie', 'Warranty', 'Garantie', 'Garantie', 'Garantía' ) . ': ' . zeplanix_opt( 'garantie' ) . '.' : '' ) . "\n\n";
	$o .= zeplanix_l( 'Contact', 'Contact', 'Contact', 'Kontakt', 'Contacto' ) . ': ' . implode( ' · ', array_filter( array( zeplanix_opt( 'telefoon' ), zeplanix_opt( 'whatsapp' ) ? 'WhatsApp' : '', zeplanix_opt( 'email' ) ) ) ) . "\n\n";
	$o .= '## ' . zeplanix_l( 'Belangrijkste pagina\'s', 'Main pages', 'Pages principales', 'Wichtigste Seiten', 'Páginas principales' ) . "\n\n";
	$o .= '- [' . zeplanix_l( 'Aanbod', 'Inventory', 'Nos véhicules', 'Fahrzeugangebot', 'Stock' ) . '](' . zeplanix_opt( 'aanbod_url' ) . '): ' . zeplanix_l( 'alle wagens die te koop zijn, met filters', 'all vehicles for sale, with filters', 'tous les véhicules à vendre, avec filtres', 'alle Fahrzeuge zum Verkauf, mit Filtern', 'todos los vehículos en venta, con filtros' ) . "\n";
	foreach ( array( 'over-ons' => zeplanix_l( 'Over ons', 'About us', 'À propos', 'Über uns', 'Sobre nosotros' ), 'service' => zeplanix_l( 'Onze services', 'Our services', 'Nos services', 'Unsere Leistungen', 'Nuestros servicios' ), 'contact' => zeplanix_l( 'Contact', 'Contact', 'Contact', 'Kontakt', 'Contacto' ) ) as $slug => $label ) {
		$pg = get_page_by_path( $slug );
		if ( $pg ) {
			$o .= '- [' . $label . '](' . get_permalink( $pg ) . ")\n";
		}
	}
	$cars = array();
	foreach ( zeplanix_all_cars( 'public' ) as $p ) {
		if ( 'verkocht' === zeplanix_status( $p->ID ) ) {
			continue;
		}
		$pr     = zeplanix_get( $p->ID, 'prijs' );
		$cars[] = '- [' . html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) . '](' . get_permalink( $p ) . ')' . ( $pr ? ': ' . html_entity_decode( zeplanix_price( $pr ), ENT_QUOTES, 'UTF-8' ) : '' );
	}
	if ( $cars ) {
		$o .= "\n## " . zeplanix_l( 'Wagens in stock', 'Vehicles in stock', 'Véhicules en stock', 'Fahrzeuge auf Lager', 'Vehículos en stock' ) . "\n\n" . implode( "\n", $cars ) . "\n";
	}
	$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 10 ) );
	if ( $posts ) {
		$o .= "\n## " . zeplanix_l( 'Artikels', 'Articles', 'Articles', 'Artikel', 'Artículos' ) . "\n\n";
		foreach ( $posts as $p ) {
			$o .= '- [' . html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) . '](' . get_permalink( $p ) . ")\n";
		}
	}
	status_header( 200 );
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'X-Content-Type-Options: nosniff' );
	echo esc_html( $o );
	exit;
}, 0 );

/* ---------- beveiligingsheaders (.htaccess) ---------- */
function zeplanix_security_rules() {
	return array(
		'<IfModule mod_headers.c>',
		'Header always set Strict-Transport-Security "max-age=31536000"',
		'Header always set X-Frame-Options "SAMEORIGIN"',
		'Header always set X-Content-Type-Options "nosniff"',
		'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
		'Header always set Cross-Origin-Opener-Policy "same-origin-allow-popups"',
		'Header always set Permissions-Policy "camera=(), microphone=()"',
		'Header always set Content-Security-Policy "object-src \'none\'; base-uri \'self\'; frame-ancestors \'self\'; upgrade-insecure-requests"',
		'</IfModule>',
	);
}

function zeplanix_write_security( $on ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$file = get_home_path() . '.htaccess';
	if ( ! file_exists( $file ) || ! wp_is_writable( $file ) ) {
		return false;
	}
	/* Leeg blok bij uitschakelen: insert_with_markers() is de WordPress-functie voor .htaccess. */
	return insert_with_markers( $file, 'Zeplanix One beveiliging', $on ? zeplanix_security_rules() : array() );
}

add_action( 'admin_init', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$want = '1' === zeplanix_opt( 'beveiliging' ) ? 'on-' . ZEPLANIX_VERSION : 'off';
	$have = get_option( 'zeplanix_sec_state', false );
	if ( $have === $want ) {
		return;
	}
	if ( 'off' === $want && false === $have ) {
		/* Nog nooit aangezet: .htaccess niet aanraken. */
		update_option( 'zeplanix_sec_state', 'off', false );
		return;
	}
	zeplanix_write_security( 'off' !== $want );
	update_option( 'zeplanix_sec_state', $want, false );
} );

register_deactivation_hook( ZEPLANIX_FILE, function () {
	zeplanix_write_security( false );
	delete_option( 'zeplanix_sec_state' );
} );

/* ---------- ingebedde (base64) afbeeldingen uit HTML-blokken omzetten naar echte bestanden ----------
 * Oudere HTML-blokken bevatten foto's als lange tekst in de pagina. Dat maakt elke pagina zwaarder.
 * Deze filter zet zo'n foto één keer om naar een bestand in uploads/zeplanix-mini/ en verwijst ernaar.
 */
function zeplanix_unembed_images( $html ) {
	if ( false === strpos( $html, ';base64,' ) ) {
		return $html;
	}
	return preg_replace_callback(
		'#data:image/(webp|png|jpe?g|gif);base64,([A-Za-z0-9+/=]{6000,})#',
		function ( $m ) {
			$key = md5( $m[2] );
			$map = get_option( 'zeplanix_unembed2', array() );
			if ( ! empty( $map[ $key ] ) ) {
				return esc_url( $map[ $key ] ); // 2.2.9: laat escapen (komt in een src-attribuut)
			}
			$up  = wp_upload_dir();
			$ext = 'jpeg' === $m[1] ? 'jpg' : $m[1];
			$rel = 'zeplanix-mini/blok2-' . substr( $key, 0, 12 ) . '.' . $ext;
			$abs = trailingslashit( $up['basedir'] ) . $rel;
			if ( ! file_exists( $abs ) ) {
				wp_mkdir_p( dirname( $abs ) );
				/* Geen verborgen code: dit decodeert alleen een afbeelding die de gebruiker zelf als data-URI in een HTML-blok zette. */
				$raw = base64_decode( $m[2], true );
				global $wp_filesystem;
				if ( ! function_exists( 'WP_Filesystem' ) ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				/* 2.2.9: schrijven via WP_Filesystem; lukt dat niet (geen directe toegang), dan blijft de afbeelding zoals ze was */
				if ( false === $raw || ! WP_Filesystem() || ! $wp_filesystem || ! $wp_filesystem->put_contents( $abs, $raw, FS_CHMOD_FILE ) ) {
					return $m[0];
				}
				if ( ! wp_getimagesize( $abs ) ) { // 2.2.1: alleen echte afbeeldingen bewaren
					wp_delete_file( $abs );
					return $m[0];
				}
			}
			/* te grote ingebedde foto's verkleinen tot max. 900 px breed */
			$ed = wp_get_image_editor( $abs );
			if ( ! is_wp_error( $ed ) ) {
				$sz = $ed->get_size();
				if ( ! empty( $sz['width'] ) && $sz['width'] > 900 ) {
					$ed->resize( 900, null, false );
					$ed->set_quality( 80 );
					$ed->save( $abs );
				}
			}
			$url           = wp_make_link_relative( trailingslashit( $up['baseurl'] ) . $rel );
			$map[ $key ]   = $url;
			update_option( 'zeplanix_unembed2', $map, false );
			return esc_url( $url );
		},
		$html
	);
}
add_filter( 'elementor/widget/render_content', function ( $content ) {
	return is_string( $content ) ? zeplanix_unembed_images( $content ) : $content;
}, 20 );
add_filter( 'the_content', 'zeplanix_unembed_images', 99 );
