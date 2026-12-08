<?php
/**
 * 1.44.0 – Migration Studio: rechtstreeks overzetten uit andere voertuigplugins op dezelfde website.
 * Ondersteund en getest: Auto Listings (post type auto-listing) en Inventory Presser (post type inventory_vehicle).
 * De gegevens worden gelezen uit de database, ook als die plugin al uitgeschakeld is, en gaan door dezelfde stappen als een bestand:
 * velden controleren, proefimport (dubbels via bron-ID, stocknummer en VIN), importeren in porties en terugdraaien.
 * Foto's die al in de mediabibliotheek staan, worden hergebruikt (geen kopie). De bronplugin en haar gegevens blijven onaangeroerd.
 * (Motors wordt ter plaatse overgenomen via Importeren › Motors overnemen.)
 */
defined( 'ABSPATH' ) || exit;

/** Bronnen: sleutel => [naam, berichttype, lezer]. */
function zeplanix_mig_plugin_sources() {
	return array(
		'autolistings' => array( 'Auto Listings', 'auto-listing', 'zeplanix_mig_read_autolistings' ),
		'invp'         => array( 'Inventory Presser', 'inventory_vehicle', 'zeplanix_mig_read_invp' ),
	);
}

/** Aantal voertuigen per bron (ook als de bronplugin uitgeschakeld is). */
function zeplanix_mig_plugin_counts() {
	global $wpdb;
	$out = array();
	foreach ( zeplanix_mig_plugin_sources() as $k => $s ) {
		/* Eigen telling: wp_count_posts() geeft niets voor een berichttype dat niet geregistreerd is (bronplugin uitgeschakeld). */
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads data of another (possibly deactivated) plugin whose post type/taxonomy is not registered, so WordPress APIs return nothing; admin only, live.
		$out[ $k ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private','future')", $s[1] ) );
	}
	return $out;
}

/** Namen van de termen van een bericht in een taxonomie, rechtstreeks uit de database (taxonomie hoeft niet geregistreerd te zijn). */
function zeplanix_mig_terms( $id, $tax ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads data of another (possibly deactivated) plugin whose post type/taxonomy is not registered, so WordPress APIs return nothing; admin only, live.
	return (array) $wpdb->get_col( $wpdb->prepare( "SELECT t.name FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tr.object_id = %d AND tt.taxonomy = %s ORDER BY t.name", $id, $tax ) );
}

/** Kolommen van de tabel die we opbouwen (= velden van Zeplanix, zodat de koppeling meteen klopt). */
function zeplanix_mig_plugin_cols() {
	return array( 'bron_id', 'title', 'merk', 'model', 'uitvoering', 'bouwjaar', 'km', 'prijs', 'brandstof', 'transmissie', 'carrosserie', 'aandrijving', 'vermogen', 'vermogen_pk', 'motorinhoud', 'kleur', 'interieur', 'deuren', 'zitplaatsen', 'conditie', 'status', 'soort', 'stock', 'vin', 'kenteken', 'lengte', 'video', 'opties', 'beschrijving', 'foto' );
}

/** URL's van foto's: uitgelichte afbeelding eerst, dan de rest, zonder dubbels. */
function zeplanix_mig_att_urls( $ids ) {
	$urls = array();
	foreach ( $ids as $aid ) {
		$aid = absint( $aid );
		$u   = $aid ? wp_get_attachment_url( $aid ) : '';
		if ( $u && ! in_array( $u, $urls, true ) ) {
			$urls[] = $u;
		}
	}
	return implode( '|', $urls );
}

/** Auto Listings → rij. */
function zeplanix_mig_read_autolistings( $p ) {
	$id = $p->ID;
	$m  = function ( $k ) use ( $id ) {
		$v = get_post_meta( $id, '_al_listing_' . $k, true );
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	};
	$gal = array_merge( array( (int) get_post_thumbnail_id( $id ) ), array_map( 'intval', (array) get_post_meta( $id, '_al_listing_image_gallery', false ) ) );
	return array(
		'bron_id'      => 'autolistings-' . $id,
		'title'        => $p->post_title,
		'merk'         => $m( 'make_display' ),
		'model'        => $m( 'model_name' ),
		'uitvoering'   => $m( 'model_vehicle' ),
		'bouwjaar'     => $m( 'model_year' ),
		'km'           => $m( 'odometer' ),
		'prijs'        => $m( 'price' ),
		'brandstof'    => $m( 'model_engine_fuel' ),
		'transmissie'  => $m( 'model_transmission_type' ),
		'carrosserie'  => implode( ', ', zeplanix_mig_terms( $id, 'body-type' ) ),
		'aandrijving'  => $m( 'model_drive' ),
		'vermogen'     => $m( 'model_engine_power_kw' ),
		'vermogen_pk'  => '' !== $m( 'model_engine_power_ps' ) ? $m( 'model_engine_power_ps' ) : $m( 'model_engine_power_hp' ),
		'motorinhoud'  => $m( 'model_engine_cc' ),
		'kleur'        => $m( 'color' ),
		'interieur'    => '',
		'deuren'       => $m( 'model_doors' ),
		'zitplaatsen'  => $m( 'model_seats' ),
		'conditie'     => $m( 'condition' ),
		'status'       => $m( 'status' ),
		'soort'        => '',
		'stock'        => '',
		'vin'          => '',
		'kenteken'     => $m( 'registration' ),
		'lengte'       => '',
		'video'        => '',
		'opties'       => '',
		'beschrijving' => $p->post_content,
		'foto'         => zeplanix_mig_att_urls( $gal ),
	);
}

/** Inventory Presser → rij (eerst de velden, anders de taxonomie met dezelfde naam). */
function zeplanix_mig_read_invp( $p ) {
	$id = $p->ID;
	$m  = function ( $k, $tax = '' ) use ( $id ) {
		$v = get_post_meta( $id, 'inventory_presser_' . $k, true );
		$v = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( '' === $v && $tax ) {
			$v = implode( ', ', zeplanix_mig_terms( $id, $tax ) );
		}
		return $v;
	};
	$photos = get_posts( array( 'post_type' => 'attachment', 'post_parent' => $id, 'post_mime_type' => 'image', 'numberposts' => 60, 'post_status' => 'inherit', 'fields' => 'ids', 'orderby' => 'menu_order ID', 'order' => 'ASC' ) );
	usort( $photos, function ( $a, $b ) {
		return (int) get_post_meta( $a, 'inventory_presser_photo_number', true ) - (int) get_post_meta( $b, 'inventory_presser_photo_number', true );
	} );
	$gal  = array_merge( array( (int) get_post_thumbnail_id( $id ) ), $photos );
	$opts = array_filter( array_map( 'trim', array_map( 'strval', (array) get_post_meta( $id, 'inventory_presser_options_array', false ) ) ) );
	$desc = $m( 'description' );
	$yt   = $m( 'youtube' );
	return array(
		'bron_id'      => 'invp-' . $id,
		'title'        => $p->post_title,
		'merk'         => $m( 'make', 'make' ),
		'model'        => $m( 'model', 'model' ),
		'uitvoering'   => $m( 'trim' ),
		'bouwjaar'     => $m( 'year', 'model_year' ),
		'km'           => $m( 'odometer' ),
		'prijs'        => $m( 'price' ),
		'brandstof'    => $m( 'fuel', 'fuel' ),
		'transmissie'  => $m( 'transmission', 'transmission' ),
		'carrosserie'  => $m( 'body_style', 'style' ),
		'aandrijving'  => $m( 'drive_type', 'drive_type' ),
		'vermogen'     => '',
		'vermogen_pk'  => $m( 'horsepower' ),
		'motorinhoud'  => '',
		'kleur'        => $m( 'color', 'colors' ),
		'interieur'    => $m( 'interior_color' ),
		'deuren'       => $m( 'doors' ),
		'zitplaatsen'  => '',
		'conditie'     => $m( 'condition', 'condition' ),
		'status'       => implode( ', ', zeplanix_mig_terms( $id, 'availability' ) ) ? implode( ', ', zeplanix_mig_terms( $id, 'availability' ) ) : $m( 'availability' ),
		'soort'        => $m( 'type', 'type' ),
		'stock'        => $m( 'stock_number' ),
		'vin'          => $m( 'vin' ),
		'kenteken'     => '',
		'lengte'       => $m( 'length' ),
		'video'        => $yt && ! preg_match( '#^https?://#', $yt ) ? 'https://www.youtube.com/watch?v=' . rawurlencode( $yt ) : $yt,
		'opties'       => implode( '|', $opts ),
		'beschrijving' => '' !== $desc ? $desc : $p->post_content,
		'foto'         => zeplanix_mig_att_urls( $gal ),
	);
}

/** Tabel (kolommen + rijen) uit een bron. */
function zeplanix_mig_plugin_table( $src ) {
	$sources = zeplanix_mig_plugin_sources();
	if ( ! isset( $sources[ $src ] ) ) {
		return new WP_Error( 'src', 'Onbekende bron.' );
	}
	$posts = get_posts( array( 'post_type' => $sources[ $src ][1], 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ); // get_posts() negeert filters standaard
	$cols  = zeplanix_mig_plugin_cols();
	$rows  = array();
	foreach ( $posts as $p ) {
		$r      = call_user_func( $sources[ $src ][2], $p );
		$rows[] = array_map(
			function ( $c ) use ( $r ) {
				return isset( $r[ $c ] ) ? (string) $r[ $c ] : '';
			},
			$cols
		);
	}
	return array( 'headers' => $cols, 'rows' => $rows );
}

/* Proefimport starten vanuit een plugin: dezelfde stappen als een bestand, met de koppeling al ingevuld. */
add_action( 'admin_post_zeplanix_mig_plugin', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.', 403 );
	}
	check_admin_referer( 'zeplanix_mig_plugin' );
	$src = isset( $_POST['src'] ) ? sanitize_key( wp_unslash( $_POST['src'] ) ) : '';
	$tab = zeplanix_mig_plugin_table( $src );
	$lim = zeplanix_mig_limits();
	if ( is_wp_error( $tab ) || ! $tab['rows'] ) {
		set_transient( 'zeplanix_mig_err_' . get_current_user_id(), 'Er zijn geen voertuigen gevonden om over te zetten.', 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( zeplanix_mig_url() );
		exit;
	}
	if ( count( $tab['rows'] ) > $lim['rows'] ) {
		$tab['rows'] = array_slice( $tab['rows'], 0, $lim['rows'] ); // de rest volgt bij een volgende ronde (dubbels worden overgeslagen)
	}
	$map = array();
	foreach ( zeplanix_mig_fields() as $f => $unused ) {
		$i = array_search( $f, $tab['headers'], true );
		if ( false !== $i ) {
			$map[ $f ] = (int) $i;
		}
	}
	$token = strtolower( wp_generate_password( 20, false, false ) );
	zeplanix_mig_job_set( $token, array( 'owner' => get_current_user_id(), 'file' => zeplanix_mig_plugin_sources()[ $src ][0], 'ext' => 'plugin', 'headers' => $tab['headers'], 'rows' => $tab['rows'], 'mapping' => $map, 'opts' => array( 'existing' => 'skip', 'publish' => true, 'photos' => true ) ) );
	wp_safe_redirect( zeplanix_mig_url( array( 'job' => $token, 'stap' => 'koppelen' ) ) );
	exit;
} );

/** Kaart op het startscherm van Migration Studio. */
function zeplanix_mig_plugin_card() {
	$counts = zeplanix_mig_plugin_counts();
	echo '<div class="zst-card"><h2>Uit een andere WordPress-plugin</h2><p>Staan je voertuigen nu in een andere plugin op deze website? Dan zet je ze rechtstreeks over, zonder bestand. Je ziet eerst een proefimport en de andere plugin en haar gegevens blijven onaangeroerd. ' . ( zeplanix_mig_limits()['rollback'] ? 'Je kan de import achteraf terugdraaien.' : '' ) . '</p><div class="zst-srcs">';
	foreach ( zeplanix_mig_plugin_sources() as $k => $s ) {
		$n = isset( $counts[ $k ] ) ? $counts[ $k ] : 0;
		echo '<form class="zst-src" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="zeplanix_mig_plugin"><input type="hidden" name="src" value="' . esc_attr( $k ) . '">';
		wp_nonce_field( 'zeplanix_mig_plugin' );
		echo '<b>' . esc_html( $s[0] ) . '</b><span>' . ( $n ? esc_html( sprintf( 1 === $n ? '%d voertuig gevonden' : '%d voertuigen gevonden', $n ) ) : 'Niet gevonden op deze website' ) . '</span>';
		echo $n ? '<button class="zst-btn" type="submit">Voorbeeld bekijken</button>' : '';
		echo '</form>';
	}
	echo '<div class="zst-src"><b>Motors</b><span>Wordt ter plaatse overgenomen.</span><a class="zst-btn" href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-import' ) ) . '">Overnemen uit Motors</a></div>';
	echo '</div><p class="zst-note">Gebruik je een ander systeem? Maak daar een export (CSV, XML of JSON) en kies die hierboven. Productnamen zijn eigendom van hun eigenaars; vermelding betekent geen samenwerking.</p></div>';
}
