<?php
/**
 * Bestaande Motors-wagens overnemen. Er wordt niets verwijderd: de Motors-gegevens blijven staan.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Motors overnemen', 'Motors overnemen', 'manage_options', 'zeplanix-import', 'zeplanix_import_page' );
}, 21 );

/** Welke Motors-slug hoort bij welk veld. */
function zeplanix_import_map() {
	return array(
		'merk'        => array( 'make', 'merk', 'brand' ),
		'model'       => array( 'model', 'serie', 'series' ),
		'bouwjaar'    => array( 'ca-year', 'year', 'bouwjaar' ),
		'km'          => array( 'mileage', 'kilometerstand', 'km' ),
		'brandstof'   => array( 'fuel', 'brandstof', 'fuel-type' ),
		'transmissie' => array( 'transmission', 'transmissie' ),
		'carrosserie' => array( 'body', 'carrosserie', 'body-type' ),
		'aandrijving' => array( 'drive', 'aandrijving' ),
		'conditie'    => array( 'conditie', 'condition' ),
		'kleur'       => array( 'exterior-color', 'kleur', 'color', 'colour' ),
		'interieur'   => array( 'interior-color', 'interieur', 'interior' ),
		'motorinhoud' => array( 'engine', 'motorinhoud', 'engine-size' ),
		'vermogen'    => array( 'power', 'vermogen', 'kw' ),
		'deuren'      => array( 'doors', 'deuren' ),
		'zitplaatsen' => array( 'seats', 'zitplaatsen' ),
		'co2'         => array( 'co2', 'emission' ),
		'euronorm'    => array( 'euronorm', 'euro-norm' ),
	);
}

/** Alles wat we over één Motors-wagen kunnen vinden. */
function zeplanix_import_read( $id ) {
	$out   = array( 'fields' => array(), 'extra' => array(), 'opties' => array(), 'gallery' => array() );
	$map   = zeplanix_import_map();
	$slug2 = array();
	foreach ( $map as $k => $slugs ) {
		foreach ( $slugs as $s ) {
			$slug2[ $s ] = $k;
		}
	}
	$skip = array( 'stm_additional_features', 'listings_category', 'post_tag', 'category', 'post_format', 'listing_type', 'stm_lms_course_taxonomy' );

	/* taxonomieën (keuzevelden van Motors) */
	foreach ( get_object_taxonomies( get_post_type( $id ), 'objects' ) as $tax ) {
		$terms = get_the_terms( $id, $tax->name );
		if ( ! $terms || is_wp_error( $terms ) ) {
			continue;
		}
		$names = implode( ', ', wp_list_pluck( $terms, 'name' ) );
		if ( 'stm_additional_features' === $tax->name || false !== strpos( $tax->name, 'feature' ) ) {
			foreach ( $terms as $t ) {
				$out['opties'][] = $t->name;
			}
			continue;
		}
		if ( in_array( $tax->name, $skip, true ) ) {
			continue;
		}
		if ( 'make' === $tax->name ) {
			zeplanix_import_logo( $terms[0] );
		}
		if ( isset( $slug2[ $tax->name ] ) ) {
			$fk = $slug2[ $tax->name ];
			$out['fields'][ $fk ] = in_array( $fk, array( 'km', 'bouwjaar', 'deuren', 'zitplaatsen', 'co2', 'vermogen' ), true ) ? $terms[0]->name : $names;
		} else {
			$out['extra'][ $tax->labels->singular_name ? $tax->labels->singular_name : $tax->label ] = $names;
		}
	}

	/* losse velden (meta) */
	$meta = get_post_meta( $id );
	$g    = function ( $k ) use ( $meta ) {
		return isset( $meta[ $k ][0] ) ? maybe_unserialize( $meta[ $k ][0] ) : '';
	};
	$numeric = array( 'km', 'bouwjaar', 'deuren', 'zitplaatsen', 'co2', 'vermogen' );
	foreach ( $slug2 as $s => $k ) {
		$v = $g( $s );
		if ( is_scalar( $v ) && '' !== trim( (string) $v ) && ( empty( $out['fields'][ $k ] ) || ( in_array( $k, $numeric, true ) && preg_match( '/^\s*[\d.,\s]+\s*$/', (string) $v ) ) ) ) {
			$out['fields'][ $k ] = (string) $v;
		}
	}
	$price = $g( 'price' );
	$sale  = $g( 'sale_price' );
	if ( $sale && (float) $sale > 0 ) {
		$out['fields']['prijs']      = $sale;
		$out['fields']['oude_prijs'] = $price;
	} elseif ( $price ) {
		$out['fields']['prijs'] = $price;
	}
	if ( 'on' === $g( 'car_mark_as_sold' ) || 'yes' === $g( 'car_mark_as_sold' ) || '1' === (string) $g( 'car_mark_as_sold' ) ) {
		$out['fields']['status'] = 'verkocht';
	}
	$badge = '';
	foreach ( array( 'badge_text', 'special_text', 'badge', 'car_badge_text' ) as $bk ) {
		if ( is_string( $g( $bk ) ) && $g( $bk ) ) {
			$badge = $g( $bk );
			break;
		}
	}
	if ( ! $badge ) {
		/* badge-tekst kan onder een andere naam staan: zoek een veld met exact "Verkocht" / "Gereserveerd" */
		foreach ( $meta as $mk => $mv ) {
			$mv = isset( $mv[0] ) ? $mv[0] : '';
			if ( is_string( $mv ) && preg_match( '/^\s*(verkocht|sold|gereserveerd|reserved)\s*$/i', $mv ) ) {
				$badge = $mv;
				break;
			}
		}
	}
	if ( preg_match( '/verkocht|sold/i', $badge ) ) {
		$out['fields']['status']     = 'verkocht';
		$out['fields']['uitgelicht'] = '';
	} elseif ( preg_match( '/gereserveerd|reserved/i', $badge ) ) {
		$out['fields']['status'] = 'gereserveerd';
	} elseif ( 'on' === $g( 'special_car' ) ) {
		$out['fields']['uitgelicht'] = '1';
	}
	foreach ( array( 'history_link', 'car_history_link', 'carpass' ) as $k ) {
		if ( $g( $k ) ) {
			$out['fields']['carpass'] = $g( $k );
			break;
		}
	}
	foreach ( array( 'gallery_video', 'video', 'youtube' ) as $k ) {
		if ( is_string( $g( $k ) ) && $g( $k ) ) {
			$out['fields']['video'] = $g( $k );
			break;
		}
	}
	if ( $g( 'stock_number' ) ) {
		$out['fields']['stock'] = $g( 'stock_number' );
	}
	$af = $g( 'additional_features' );
	if ( $af ) {
		foreach ( is_array( $af ) ? $af : preg_split( '/(?<!\d),|,(?!\d)/', $af ) as $o ) {
			$o = trim( wp_strip_all_tags( $o ) );
			if ( $o ) {
				$out['opties'][] = $o;
			}
		}
	}
	$out['opties'] = array_values( array_unique( $out['opties'] ) );

	/* foto's */
	$thumb = get_post_thumbnail_id( $id );
	if ( $thumb ) {
		$out['gallery'][] = (int) $thumb;
	}
	$gal = $g( 'gallery' );
	if ( $gal ) {
		$ids = is_array( $gal ) ? $gal : explode( ',', (string) $gal );
		foreach ( $ids as $aid ) {
			$aid = absint( $aid );
			if ( $aid && ! in_array( $aid, $out['gallery'], true ) ) {
				$out['gallery'][] = $aid;
			}
		}
	}

	/* getallen opschonen */
	foreach ( array( 'km', 'prijs', 'oude_prijs', 'bouwjaar', 'deuren', 'zitplaatsen', 'co2', 'vermogen' ) as $k ) {
		if ( isset( $out['fields'][ $k ] ) ) {
			$n = preg_replace( '/[^\d]/', '', (string) $out['fields'][ $k ] );
			if ( '' === $n ) {
				unset( $out['fields'][ $k ] );
			} else {
				$out['fields'][ $k ] = $n;
			}
		}
	}
	if ( isset( $out['fields']['km'] ) && (int) $out['fields']['km'] > 2000000 ) {
		unset( $out['fields']['km'] );
	}
	if ( isset( $out['fields']['motorinhoud'] ) && ! preg_match( '/^\d{3,5}$/', trim( $out['fields']['motorinhoud'] ) ) ) {
		$out['extra']['Motorinhoud'] = $out['fields']['motorinhoud'];
		unset( $out['fields']['motorinhoud'] );
	}
	return $out;
}

function zeplanix_import_write( $id, $data, $overwrite ) {
	foreach ( $data['fields'] as $k => $v ) {
		if ( in_array( $k, array( 'brandstof', 'transmissie', 'carrosserie', 'aandrijving' ), true ) && function_exists( 'zeplanix_mig_norm' ) ) {
			$v = zeplanix_mig_norm( $k, $v ); // 2.2.7: zelfde waarden als de assistent
		}
		if ( $overwrite || '' === (string) get_post_meta( $id, '_zeplanix_' . $k, true ) ) {
			update_post_meta( $id, '_zeplanix_' . $k, $v );
		}
	}
	if ( $data['extra'] && ( $overwrite || ! get_post_meta( $id, '_zeplanix_extra', true ) ) ) {
		update_post_meta( $id, '_zeplanix_extra', $data['extra'] );
	}
	if ( $data['opties'] && ( $overwrite || '' === (string) get_post_meta( $id, '_zeplanix_opties', true ) ) ) {
		update_post_meta( $id, '_zeplanix_opties', implode( "\n", $data['opties'] ) );
	}
	if ( $data['gallery'] && ( $overwrite || ! get_post_meta( $id, '_zeplanix_gallery', true ) ) ) {
		update_post_meta( $id, '_zeplanix_gallery', $data['gallery'] );
	}
	update_post_meta( $id, '_zeplanix_ok', '1' );
}

function zeplanix_import_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	/* 2.2.4: Motors gebruikt een eigen berichttype; bij het overnemen verhuist elk voertuig naar dat van Zeplanix One. */
	$cars = get_posts( array( 'post_type' => zeplanix_motors_pt(), 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => -1 ) );
	$done = 0;
	if ( isset( $_POST['zeplanix_import_go'] ) && check_admin_referer( 'zeplanix_import' ) ) {
		$over = ! empty( $_POST['zeplanix_overwrite'] );
		foreach ( $cars as $p ) {
			zeplanix_import_write( $p->ID, zeplanix_import_read( $p->ID ), $over );
			set_post_type( $p->ID, ZEPLANIX_PT );
			$done++;
		}
		if ( $done ) {
			update_option( 'zeplanix_legacy_base', zeplanix_motors_pt(), false ); // oude adressen /listings/naam/ sturen door
			update_option( 'zeplanix_flush_rewrite', 1 );
			$cars = array();
		}
	}
	echo '<div class="wrap zeplanix-admin"><h1>Motors-wagens overnemen</h1>';
	if ( $done ) {
		echo '<div class="notice notice-success"><p><strong>' . (int) $done . ' wagens overgenomen.</strong> Controleer een paar wagens en zet daarna bij Instellingen › Uiterlijk de eigen autopagina aan.</p></div>';
	}
	echo '<p>Deze knop leest alle wagens uit Motors (prijs, kenmerken, opties, foto\'s, Car-Pass, verkocht) en zet ze in de velden van deze plugin. <strong>Er wordt niets verwijderd.</strong> Je kunt dit zo vaak herhalen als je wilt.</p><p>' . esc_html( zeplanix_admin_txt( 'De voertuigen verhuizen daarbij van Motors naar Zeplanix One; oude webadressen sturen automatisch door.' ) ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'zeplanix_import' );
	echo '<p><label><input type="checkbox" name="zeplanix_overwrite" value="1"> Ook velden overschrijven die ik al zelf heb ingevuld</label></p>';
	submit_button( 'Alle ' . count( $cars ) . ' wagens overnemen', 'primary', 'zeplanix_import_go', false );
	echo '</form>';

	echo '<h2 style="margin-top:30px">Voorbeeld</h2><table class="widefat striped"><thead><tr><th>Wagen</th><th>Gevonden velden</th><th>Opties</th><th>Foto\'s</th><th>Extra</th></tr></thead><tbody>';
	foreach ( $cars as $p ) {
		$d = zeplanix_import_read( $p->ID );
		$f = array();
		foreach ( $d['fields'] as $k => $v ) {
			$f[] = '<b>' . esc_html( $k ) . '</b>: ' . esc_html( $v );
		}
		$x = array();
		foreach ( $d['extra'] as $k => $v ) {
			$x[] = esc_html( $k . ': ' . $v );
		}
		echo wp_kses( '<tr><td><a href="' . esc_url( get_edit_post_link( $p->ID ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></td><td style="font-size:12px">' . implode( ' · ', $f ) . '</td><td>' . count( $d['opties'] ) . '</td><td>' . count( $d['gallery'] ) . '</td><td style="font-size:12px">' . implode( ' · ', $x ) . '</td></tr>', zeplanix_kses_html() );
	}
	echo '</tbody></table>';

	/* technische info voor ondersteuning */
	if ( $cars ) {
		$id = $cars[0]->ID;
		echo '<details style="margin-top:24px"><summary><strong>Technische info (eerste wagen)</strong> &ndash; handig bij problemen</summary><pre style="white-space:pre-wrap;background:#fff;padding:12px;border:1px solid #ddd;max-height:420px;overflow:auto">';
		foreach ( get_object_taxonomies( zeplanix_motors_pt() ) as $t ) {
			$terms = get_the_terms( $id, $t );
			echo esc_html( 'tax ' . $t . ' = ' . ( $terms && ! is_wp_error( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '-' ) ) . "\n";
		}
		foreach ( get_post_meta( $id ) as $k => $v ) {
			if ( 0 === strpos( $k, '_' ) ) {
				continue;
			}
			$val = is_array( $v ) ? $v[0] : $v;
			echo esc_html( 'meta ' . $k . ' = ' . mb_substr( (string) $val, 0, 160 ) ) . "\n";
		}
		echo '</pre></details>';
	}
	echo '</div>';
}

/** Merklogo uit Motors (term-afbeelding) bewaren, als er nog geen logo is. */
function zeplanix_import_logo( $term ) {
	$logos = get_option( 'zeplanix_logos', array() );
	$key   = sanitize_title( $term->name );
	if ( ! empty( $logos[ $key ] ) ) {
		return;
	}
	foreach ( get_term_meta( $term->term_id ) as $mk => $mv ) {
		$v = isset( $mv[0] ) ? maybe_unserialize( $mv[0] ) : '';
		if ( ! preg_match( '/image|logo|icon/i', $mk ) || ! $v || ! is_scalar( $v ) ) {
			continue;
		}
		if ( is_numeric( $v ) && wp_get_attachment_image_url( (int) $v, 'medium' ) ) {
			$logos[ $key ] = (int) $v;
		} elseif ( filter_var( $v, FILTER_VALIDATE_URL ) ) {
			$logos[ $key ] = esc_url_raw( $v );
		}
		if ( ! empty( $logos[ $key ] ) ) {
			update_option( 'zeplanix_logos', $logos, false );
			return;
		}
	}
}
