<?php
/**
 * 2.2.4: eenmalige overgang voor bestaande installaties (tot en met 2.2.3).
 *
 * - Voertuigen: berichttype "listings" wordt "zeplanix_listing" (uniek voorvoegsel, regel van WordPress.org).
 * - Aanvragen: gegevens "_r_*" worden "_zeplanix_r_*".
 * - Schermopties van gebruikers volgen het nieuwe berichttype.
 * - Oude webadressen /listings/naam/ sturen met een 301 door naar het nieuwe adres.
 *
 * Een nieuwe installatie slaat dit over (zie de activatie in zeplanix-one.php).
 * Staat Motors nog aan, dan blijven de voertuigen van Motors staan: die neem je over via Importeren › Motors overnemen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Berichttype van Motors (en van Zeplanix One tot en met 2.2.3). */
function zeplanix_motors_pt() {
	return 'listings';
}

/** Draait Motors nog? */
function zeplanix_motors_active() {
	return defined( 'STM_LISTINGS_V' ) || class_exists( 'STM_Listings' );
}

function zeplanix_upgrade_224() {
	if ( get_option( 'zeplanix_upgrade_224' ) ) {
		return;
	}
	/* add_option() als slot: slaagt maar één keer, ook bij gelijktijdige bezoeken. */
	if ( ! add_option( 'zeplanix_upgrade_224', 1, '', false ) ) {
		return;
	}
	global $wpdb;
	$old = zeplanix_motors_pt();

	if ( ! zeplanix_motors_active() ) {

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time data migration on update, runs once.
		$moved = $wpdb->update( $wpdb->posts, array( 'post_type' => ZEPLANIX_PT ), array( 'post_type' => $old ) );

		$screen = array(
			'manageedit-' . $old . 'columnshidden' => 'manageedit-' . ZEPLANIX_PT . 'columnshidden',
			'edit_' . $old . '_per_page'           => 'edit_' . ZEPLANIX_PT . '_per_page',
			'metaboxhidden_' . $old                => 'metaboxhidden_' . ZEPLANIX_PT,
			'closedpostboxes_' . $old              => 'closedpostboxes_' . ZEPLANIX_PT,
			'meta-box-order_' . $old               => 'meta-box-order_' . ZEPLANIX_PT,
			'screen_layout_' . $old                => 'screen_layout_' . ZEPLANIX_PT,
		);
		foreach ( $screen as $from => $to ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time data migration on update, runs once.
			$wpdb->update( $wpdb->usermeta, array( 'meta_key' => $to ), array( 'meta_key' => $from ) );
		}
		if ( $moved ) {
			update_option( 'zeplanix_legacy_base', $old, false );
		}
	}

	/* Aanvragen: _r_naam wordt _zeplanix_r_naam (enkel bij berichten van Zeplanix One). */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time data migration on update, runs once.
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->postmeta} SET meta_key = CONCAT( %s, SUBSTR( meta_key, 4 ) ) WHERE meta_key LIKE %s AND post_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s )",
			'_zeplanix_r_',
			$wpdb->esc_like( '_r_' ) . '%',
			'zeplanix_aanvraag'
		)
	);


	wp_cache_flush();
	update_option( 'zeplanix_flush_rewrite', 1 );
}
add_action( 'init', 'zeplanix_upgrade_224', 5 );

/* Oude webadressen (/listings/naam/ van 2.2.3 of Motors): 301 naar het nieuwe adres, goed voor Google. */
add_action( 'template_redirect', function () {
	$base = (string) get_option( 'zeplanix_legacy_base', '' );
	if ( '' === $base || ! is_404() ) {
		return;
	}
	global $wp;
	$path  = trim( (string) $wp->request, '/' );
	$parts = explode( '/', $path );
	if ( 2 !== count( $parts ) || $base !== $parts[0] || '' === $parts[1] ) {
		return;
	}
	$post = get_page_by_path( sanitize_title( $parts[1] ), OBJECT, ZEPLANIX_PT );
	if ( $post && 'publish' === $post->post_status ) {
		wp_safe_redirect( get_permalink( $post ), 301 );
		exit;
	}
} );

/**
 * 2.2.7: eenmalig dezelfde waarden als de assistent voor carrosserie, brandstof, transmissie en aandrijving.
 * Oudere CSV-imports bewaarden de ruwe tekst ("Stationwagen" naast "Break"); dat gaf dubbele filterwaarden.
 */
function zeplanix_upgrade_227() {
	if ( get_option( 'zeplanix_upgrade_227' ) || ! function_exists( 'zeplanix_mig_norm' ) || ! function_exists( 'zeplanix_csv_header_key' ) ) {
		return;
	}
	if ( ! add_option( 'zeplanix_upgrade_227', 1, '', false ) ) {
		return;
	}
	global $wpdb;
	foreach ( array( 'carrosserie', 'brandstof', 'transmissie', 'aandrijving' ) as $field ) {
		$key    = '_zeplanix_' . $field;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time data migration on update, runs once.
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 500", $key ) );
		foreach ( (array) $values as $old ) {
			$new = zeplanix_mig_norm( $field, $old );
			if ( '' === $new || $new === $old ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-time data migration on update, runs once.
			$ids = get_posts( array( 'post_type' => ZEPLANIX_PT, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => $key, 'meta_value' => $old ) );
			foreach ( $ids as $id ) {
				update_post_meta( $id, $key, $new, $old );
			}
		}
	}
}
add_action( 'admin_init', 'zeplanix_upgrade_227', 20 );
