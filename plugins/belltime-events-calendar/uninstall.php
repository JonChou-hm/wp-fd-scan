<?php
/**
 * Oprydning ved SLETNING - ikke ved deaktivering.
 *
 * STANDARD ER AT BEHOLDE DATA. PLAN.md §3 regel 4: en sletning, der ikke kan
 * rulles tilbage, er brief'ens `trin 2`-afvisning af `database optimize`, og
 * den gaelder ogsaa os. Begivenhederne bliver liggende, medmindre brugeren
 * UDTRYKKELIGT har sat afkrydsningsfeltet "slet ogsaa mine begivenheder".
 *
 * Optioner og transienter fjernes altid: de er vores eget rod, ikke brugerens
 * indhold.
 *
 * @package Belltime_Events_Calendar
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$belltime_settings = get_option( 'belltime_settings', array() );
$belltime_purge    = is_array( $belltime_settings ) && ! empty( $belltime_settings['delete_data'] );

// -- 1 · vores options ---------------------------------------------------
foreach (
	array(
		'belltime_settings',
		'belltime_cache_epoch',
		'belltime_version',
		'belltime_flush_needed',
		'belltime_tz_version',
		'belltime_boot_failed',
		'belltime_save_failed',
	) as $belltime_option
) {
	delete_option( $belltime_option );
}

// -- 1b · doerenes afvisninger i bruger-meta -----------------------------
/*
 * Hver afvislig doer til Pro husker sin afvisning paa BRUGEREN (ejerens
 * beslutning 15-09-2026). De raekker er vores eget rod ligesom optionerne, og
 * de ville ellers ligge i `wp_usermeta` for evigt. `delete_metadata` med
 * `$delete_all` er WordPress' egen vej til én noegle paa alle brugere.
 */
foreach ( array( 'belltime_pro_line_dismissed', 'belltime_pro_hint_dismissed' ) as $belltime_meta_key ) {
	delete_metadata( 'user', 0, $belltime_meta_key, '', true );
}

// -- 2 · vores transienter ----------------------------------------------
/*
 * Epoke-noeglerne betyder, at der IKKE ligger foraeldreloese transienter i
 * daglig drift - en ny epoke goer de gamle uinteressante, og de udloeber selv.
 * Ved en sletning fjernes de alligevel: 12 timers doede raekker i `wp_options`
 * er ikke vores at efterlade.
 */
global $wpdb;
$belltime_like = $wpdb->esc_like( '_transient_belltime_' ) . '%';
$belltime_alt  = $wpdb->esc_like( '_transient_timeout_belltime_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- der findes ingen WordPress-funktion, der sletter transienter paa praefiks, og det her koerer én gang ved afinstallation.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$belltime_like,
		$belltime_alt
	)
);

// -- 3 · indholdet, KUN hvis brugeren har bedt om det --------------------
if ( $belltime_purge ) {
	// I portioner og ikke `numberposts => -1`: en kalender med ti aars
	// begivenheder skal ikke indlaeses i hukommelsen paa én gang for at
	// blive slettet. Loekken stopper, naar der ikke kommer flere.
	//
	// `suppress_filters` staar her IKKE, og det er med vilje. Plugin Check
	// afviser den som en FEJL (`WordPressVIPMinimum.Performance.WPQueryParams`),
	// og den var overfloedig: `get_posts()` saetter den selv til `true` i sine
	// egne defaults (`wp-includes/post.php:2660`, laest 09-09-2026). Adfaerden
	// er altsaa uaendret. Skriv den ikke tilbage.
	for ( $belltime_round = 0; $belltime_round < 1000; $belltime_round++ ) {
		$belltime_ids = get_posts(
			array(
				'post_type'   => 'belltime_event',
				'post_status' => 'any',
				'numberposts' => 200,
				'fields'      => 'ids',
			)
		);
		if ( empty( $belltime_ids ) ) {
			break;
		}
		foreach ( $belltime_ids as $belltime_id ) {
			// `wp_delete_post` og ikke en SQL-sletning: den rydder ogsaa meta,
			// termrelationer og vedhaeftninger op efter sig.
			wp_delete_post( (int) $belltime_id, true );
		}
	}

	foreach ( array( 'belltime_event_category', 'belltime_event_tag' ) as $belltime_tax ) {
		$belltime_terms = get_terms(
			array(
				'taxonomy'   => $belltime_tax,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( is_array( $belltime_terms ) ) {
			foreach ( $belltime_terms as $belltime_term ) {
				wp_delete_term( (int) $belltime_term, $belltime_tax );
			}
		}
	}
}
