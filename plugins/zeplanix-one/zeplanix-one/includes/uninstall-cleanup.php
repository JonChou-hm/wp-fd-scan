<?php
/**
 * Opruimen bij verwijderen van de plugin (Plugins › Verwijderen).
 *
 * Wordt aangeroepen door uninstall.php.
 *
 * Standaard blijven alle wagens, aanvragen en instellingen bewaard, zodat een herinstallatie niets kwijt is.
 * Alleen als de dealer "Alles wissen bij verwijderen" aanzette (Instellingen › Privacy), wissen we alles.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function zeplanix_uninstall_cleanup() {
	wp_clear_scheduled_hook( 'zeplanix_stats_cleanup' );
	wp_clear_scheduled_hook( 'zeplanix_rent_tick' );      // 1.42.0: Rent-herinneringen
	wp_clear_scheduled_hook( 'zeplanix_mig_feed_run' );   // 1.42.0: feed

	/* Beveiligingsregels van de plugin altijd uit .htaccess halen. */
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$zeplanix_ht = get_home_path() . '.htaccess';
	if ( file_exists( $zeplanix_ht ) && wp_is_writable( $zeplanix_ht ) ) {
		insert_with_markers( $zeplanix_ht, 'Zeplanix One beveiliging', array() );
	}

	$zeplanix_set = get_option( 'zeplanix_settings', array() );
	if ( ! is_array( $zeplanix_set ) || empty( $zeplanix_set['data_wissen'] ) || '1' !== (string) $zeplanix_set['data_wissen'] ) {
		return;
	}

	/* 2.2.3: rechten op aanvragen weer weghalen bij alle rollen */
	if ( function_exists( 'wp_roles' ) ) {
		foreach ( wp_roles()->role_objects as $zeplanix_role ) {
			foreach ( array( 'edit_zeplanix_aanvragen', 'edit_others_zeplanix_aanvragen', 'edit_published_zeplanix_aanvragen', 'edit_private_zeplanix_aanvragen', 'read_private_zeplanix_aanvragen', 'publish_zeplanix_aanvragen', 'delete_zeplanix_aanvragen', 'delete_others_zeplanix_aanvragen', 'delete_published_zeplanix_aanvragen', 'delete_private_zeplanix_aanvragen' ) as $zeplanix_cap ) {
				$zeplanix_role->remove_cap( $zeplanix_cap );
			}
		}
	}
	delete_option( 'zeplanix_request_caps' );

	global $wpdb;

	/* Proefritaanvragen. */
	$zeplanix_ids = get_posts( array( 'post_type' => 'zeplanix_aanvraag', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
	foreach ( $zeplanix_ids as $zeplanix_id ) {
		wp_delete_post( $zeplanix_id, true );
	}

	/* Voertuigen (berichttype "zeplanix_listing"; foto's in de mediabibliotheek blijven staan). */
	$zeplanix_ids = get_posts( array( 'post_type' => 'zeplanix_listing', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
	foreach ( $zeplanix_ids as $zeplanix_id ) {
		wp_delete_post( $zeplanix_id, true );
	}

	/* Eigen tabellen. */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: removes the plugin's own tables and data, runs once.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}zeplanix_stats" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: removes the plugin's own tables and data, runs once.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}zeplanix_consent" );
	/* 1.42.0: Rent (verhuurdossiers, logboek, sloten) + privé inspectiefoto's en handtekeningen. */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: removes the plugin's own tables and data, runs once.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}zeplanix_rent_rentals" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: removes the plugin's own tables and data, runs once.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}zeplanix_rent_events" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: removes the plugin's own tables and data, runs once.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}zeplanix_rent_locks" );
	$zeplanix_up = wp_upload_dir();
	$zeplanix_pd = trailingslashit( $zeplanix_up['basedir'] ) . 'zeplanix-rent-prive';
	if ( is_dir( $zeplanix_pd ) ) {
		global $wp_filesystem;
		if ( WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->delete( $zeplanix_pd, true );
		}
	}

	/* 2.2.24: ook alles van Zeplanix One Pro (dat heeft geen eigen verwijderscript), structureel op prefix,
	   zodat nieuwe onderdelen vanzelf mee gewist worden. Persoonsgegevens eerst: foto's van Nieuwe eigenaars,
	   zoekopdrachten (e-mailadressen), inruilfoto's, profielgegevens van marktplaatsverkopers.
	   Gebruikersaccounts zelf blijven (dat kunnen teamleden zijn); alleen de Zeplanix-rollen en -gegevens gaan weg. */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: removes the plugin's own tables and data, runs once.
	$zeplanix_types = $wpdb->get_col( "SELECT DISTINCT post_type FROM {$wpdb->posts} WHERE post_type LIKE 'zeplanix\\_%'" );
	foreach ( (array) $zeplanix_types as $zeplanix_type ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: removes the plugin's own tables and data, runs once.
		$zeplanix_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $zeplanix_type ) );
		foreach ( $zeplanix_ids as $zeplanix_id ) {
			if ( 'zeplanix_eigenaar' === $zeplanix_type ) {
				$zeplanix_att = (int) get_post_thumbnail_id( $zeplanix_id );
				if ( $zeplanix_att ) {
					wp_delete_attachment( $zeplanix_att, true ); // foto van een klant = persoonsgegeven
				}
			}
			wp_delete_post( (int) $zeplanix_id, true );
		}
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: removes the plugin's own tables and data, runs once.
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'zeplanix_' ) . '%' ) ) as $zeplanix_t ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: removes the plugin's own tables and data, runs once.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $zeplanix_t ) ); // 2.2.27: %i (WordPress 6.2+)
	}
	$zeplanix_up = wp_upload_dir();
	foreach ( array( 'zeplanix-prive', 'zeplanix-rent-prive' ) as $zeplanix_dir ) {
		$zeplanix_pd = trailingslashit( $zeplanix_up['basedir'] ) . $zeplanix_dir;
		if ( is_dir( $zeplanix_pd ) ) {
			global $wp_filesystem;
			if ( WP_Filesystem() && $wp_filesystem ) {
				$wp_filesystem->delete( $zeplanix_pd, true );
			}
		}
	}
	$zeplanix_cron = _get_cron_array();
	foreach ( (array) $zeplanix_cron as $zeplanix_events ) {
		foreach ( array_keys( (array) $zeplanix_events ) as $zeplanix_hook ) {
			if ( 0 === strpos( $zeplanix_hook, 'zeplanix_' ) || 0 === strpos( $zeplanix_hook, 'zop_' ) ) {
				wp_unschedule_hook( $zeplanix_hook ); // ook taken met argumenten (bv. zeplanix_social_post)
			}
		}
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: removes the plugin's own tables and data, runs once.
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'zeplanix\\_%' OR meta_key LIKE 'zop\\_%'" );
	foreach ( array( 'zeplanix_verkoper', 'zeplanix_manager' ) as $zeplanix_r ) {
		remove_role( $zeplanix_r );
	}
	if ( defined( 'ZOP_BP_ROLE' ) ) {
		remove_role( ZOP_BP_ROLE );
	}

	/* Instellingen en tijdelijke gegevens. */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: removes the plugin's own tables and data, runs once.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'zeplanix\\_%' OR option_name LIKE 'zop\\_%' OR option_name LIKE '\\_transient\\_zeplanix\\_%' OR option_name LIKE '\\_transient\\_timeout\\_zeplanix\\_%' OR option_name LIKE '\\_transient\\_zop\\_%' OR option_name LIKE '\\_transient\\_timeout\\_zop\\_%'" );
}
