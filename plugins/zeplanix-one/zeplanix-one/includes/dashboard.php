<?php
/**
 * Startscherm en eenvoudige ingangen voor de belangrijkste taken.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	$parent = 'edit.php?post_type=' . ZEPLANIX_PT;
	add_submenu_page( $parent, 'Start', 'Start', 'edit_posts', 'zeplanix-home', 'zeplanix_home_page', 0 );
	add_submenu_page( $parent, 'Importeren', 'Importeren', 'manage_options', 'zeplanix-import-center', 'zeplanix_import_center_page', 4 );
	add_submenu_page( $parent, 'Website beheren', 'Website beheren', 'manage_options', 'zeplanix-website', 'zeplanix_website_hub_page', 5 );
}, 30 );

function zeplanix_dashboard_page_url( $page ) {
	return add_query_arg( array( 'post_type' => ZEPLANIX_PT, 'page' => $page ), admin_url( 'edit.php' ) );
}

function zeplanix_dashboard_card( $title, $description, $url, $action = 'Openen', $meta = '' ) {
	echo '<a class="zeplanix-home-card" href="' . esc_url( $url ) . '"><span class="zeplanix-home-card-top"><b>' . esc_html( $title ) . '</b><span aria-hidden="true">›</span></span>';
	if ( '' !== $meta ) {
		echo '<span class="zeplanix-home-card-meta">' . esc_html( $meta ) . '</span>';
	}
	echo '<span class="zeplanix-home-card-description">' . esc_html( $description ) . '</span><span class="zeplanix-home-card-action">' . esc_html( $action ) . '</span></a>';
}

function zeplanix_home_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$vehicles = wp_count_posts( ZEPLANIX_PT );
	$can_req  = zeplanix_can_view_requests(); // 2.2.3
	$requests = $can_req ? wp_count_posts( 'zeplanix_aanvraag' ) : null;
	$live      = isset( $vehicles->publish ) ? (int) $vehicles->publish : 0;
	$drafts    = isset( $vehicles->draft ) ? (int) $vehicles->draft : 0;
	$open      = 0;
	if ( is_object( $requests ) ) {
		foreach ( array( 'publish', 'pending', 'draft', 'private' ) as $status ) {
			$open += isset( $requests->$status ) ? (int) $requests->$status : 0;
		}
	}
	echo '<div class="wrap zeplanix-home"><hr class="wp-header-end"><header class="zeplanix-home-hero"><div><span class="zeplanix-home-kicker">' . esc_html( get_bloginfo( 'name' ) ) . '</span><h1>Wat wil je vandaag doen?</h1><p>Je voorraad, aanvragen en website staan hier bij elkaar.</p></div><a class="zeplanix-home-primary" href="' . esc_url( zeplanix_dashboard_page_url( 'zeplanix-wizard' ) ) . '">Wagen toevoegen <span aria-hidden="true">＋</span></a></header>';
	zeplanix_today_render( 'start' ); // 2.1.0: wat vandaag aandacht vraagt
	if ( current_user_can( 'manage_options' ) ) {
		zeplanix_setup_checklist();
	}
	echo wp_kses( zeplanix_limit_box(), zeplanix_kses_html() );
	echo '<div class="zeplanix-home-stats"><div><b>' . (int) $live . '</b><span>Wagens online</span></div><div><b>' . (int) $drafts . '</b><span>Concepten</span></div><div><b>' . (int) $open . '</b><span>Proefritaanvragen</span></div></div>';
	echo '<h2 class="zeplanix-home-section-title">Snel naar</h2><div class="zeplanix-home-grid">';
	zeplanix_dashboard_card( 'Voorraad bekijken', 'Bekijk en bewerk je wagens en hun status.', admin_url( 'edit.php?post_type=' . ZEPLANIX_PT ), 'Naar voorraad', $live . ' online · ' . $drafts . ' concepten' );
	if ( $can_req ) {
		zeplanix_dashboard_card( 'Proefritaanvragen', 'Bekijk nieuwe aanvragen en neem contact op met geïnteresseerden.', admin_url( 'edit.php?post_type=zeplanix_aanvraag' ), 'Aanvragen bekijken', $open . ' aanvragen' );
	}
	zeplanix_dashboard_card( 'Statistieken', 'Bekijk bezoeken en contactklikken bij je aanbod.', zeplanix_dashboard_page_url( 'zeplanix-stats' ), 'Cijfers bekijken' );
	if ( current_user_can( 'manage_options' ) ) {
		zeplanix_dashboard_card( 'Importeren', 'Neem je voorraad over uit een bestand of uit Motors, of exporteer alles.', zeplanix_dashboard_page_url( 'zeplanix-import-center' ), 'Importopties bekijken' );
		zeplanix_dashboard_card( 'Website beheren', 'Pas functies, bedrijfsgegevens en de weergave van je aanbod aan.', zeplanix_dashboard_page_url( 'zeplanix-website' ), 'Website openen' );
		zeplanix_dashboard_card( 'Instellingen', 'Contactgegevens, proefrituren, kleuren en privacy.', zeplanix_dashboard_page_url( 'zeplanix-settings' ), 'Instellingen openen' );
	}
	echo '</div><p class="zeplanix-home-footnote">Wil je je aanbod op je website bekijken? <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">Open je website <span aria-hidden="true">↗</span></a></p></div>';
}

function zeplanix_import_center_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap zeplanix-home"><hr class="wp-header-end"><header class="zeplanix-home-page-head"><span class="zeplanix-home-kicker">Voorraad</span><h1>Importeren en exporteren</h1><p>Kies waar je je bestaande voorraad vandaan haalt, of neem een kopie van alles mee.</p></header><div class="zeplanix-home-grid zeplanix-home-grid-two">';
	zeplanix_dashboard_card( 'Migration Studio', (string) apply_filters( 'zeplanix_mig_card_txt', 'Een CSV-bestand uit Excel of je huidige systeem. Eerst een proefimport; dubbele voertuigen worden herkend.' ), zeplanix_dashboard_page_url( 'zeplanix-migration' ), 'Bestand kiezen' );
	zeplanix_dashboard_card( 'Motors-voorraad overnemen', 'Neem ondersteunde wagens en foto’s over. De gegevens in Motors blijven staan.', zeplanix_dashboard_page_url( 'zeplanix-import' ), 'Import starten' );
	zeplanix_dashboard_card( 'Exporteren', 'Download al je voertuigen als CSV voor Excel of een andere website. Je gegevens blijven van jou.', ( function_exists( 'zeplanix_mig_url' ) ? zeplanix_mig_url( array( 'tab' => 'export' ) ) : zeplanix_dashboard_page_url( 'zeplanix-migration' ) ), 'CSV downloaden' );
	do_action( 'zeplanix_import_center_cards' ); // Zeplanix One Pro: automatisch bijwerken via een feed
	echo '</div><p class="zeplanix-home-footnote"><a href="' . esc_url( zeplanix_dashboard_page_url( 'zeplanix-home' ) ) . '">Terug naar Start</a></p></div>';
}

function zeplanix_website_hub_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap zeplanix-home"><hr class="wp-header-end"><header class="zeplanix-home-page-head"><span class="zeplanix-home-kicker">Je showroom online</span><h1>Website beheren</h1><p>Kies of je de functies van je aanbod wilt aanpassen of je bedrijfsgegevens en vormgeving.</p></header><div class="zeplanix-home-grid zeplanix-home-grid-two">';
	zeplanix_dashboard_card( 'Functies', 'Zet opties aan of uit, zoals filters, stijlen en voorraadbeheer.', zeplanix_dashboard_page_url( 'zeplanix-modules' ), 'Functies beheren' );
	zeplanix_dashboard_card( 'Instellingen', 'Pas contactgegevens, proefrituren, kleuren, pagina’s en privacyopties aan.', zeplanix_dashboard_page_url( 'zeplanix-settings' ), 'Instellingen openen' );
	zeplanix_dashboard_card( 'Showroom testen', 'Open je aanbod zoals een klant en stuur een testaanvraag. Je ziet meteen of de mail vertrekt.', zeplanix_setup_url( 7 ), 'Test starten' ); // 2.1.0
	echo '</div><p class="zeplanix-home-footnote"><a href="' . esc_url( zeplanix_dashboard_page_url( 'zeplanix-home' ) ) . '">Terug naar Start</a></p></div>';
}

/**
 * Opstart-controle: wat ontbreekt er nog voor de website goed werkt?
 * Toont alleen wat nog moet gebeuren; is alles in orde, dan één korte groene regel.
 */
function zeplanix_setup_checks() {
	$set  = zeplanix_dashboard_page_url( 'zeplanix-settings' );
	$chk  = array();
	$chk[] = array( '' !== trim( (string) zeplanix_opt( 'bedrijfsnaam' ) ), 'Naam van je zaak invullen', 'Komt op je homepage, in WhatsApp-berichten en bij Google.', $set . '#sec-bedrijf' );
	$chk[] = array( '' !== trim( (string) zeplanix_opt( 'telefoon' ) ) || '' !== trim( (string) zeplanix_opt( 'whatsapp' ) ), 'Telefoon of WhatsApp invullen', 'Zonder nummer werken de knoppen Bellen en WhatsApp niet.', $set . '#sec-bedrijf' );
	$chk[] = array( '' !== trim( (string) zeplanix_opt( 'adres' ) ), 'Adres invullen', 'Nodig voor de routeknop en voor Google.', $set . '#sec-bedrijf' );
	$chk[] = array( (bool) is_email( zeplanix_opt( 'email' ) ), 'Geldig e-mailadres invullen', 'Hier komen proefritaanvragen binnen.', $set . '#sec-bedrijf' );
	$aanbod = (int) url_to_postid( (string) zeplanix_opt( 'aanbod_url' ) );
	$heeft  = $aanbod && has_shortcode( (string) get_post_field( 'post_content', $aanbod ), 'zeplanix_aanbod' );
	if ( ! $heeft ) {
		$q = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[zeplanix_aanbod', 'numberposts' => 1, 'fields' => 'ids' ) );
		$heeft = ! empty( $q );
	}
	$chk[] = array( $heeft, 'Aanbodpagina maken', 'Maak een pagina met de shortcode [zeplanix_aanbod] en vul de link in bij Instellingen › Links.', admin_url( 'post-new.php?post_type=page' ) );
	$chk[] = array( '' !== (string) get_option( 'permalink_structure' ), 'Mooie links aanzetten', 'Instellingen › Permalinks: kies "Berichtnaam" en sla op. Anders werken de wagenpagina\'s niet goed.', admin_url( 'options-permalink.php' ) );
	$cars  = wp_count_posts( ZEPLANIX_PT );
	$chk[] = array( isset( $cars->publish ) && (int) $cars->publish > 0, 'Eerste wagen toevoegen', 'Met de assistent of via Importeren.', zeplanix_dashboard_page_url( 'zeplanix-wizard' ) );
	$chk[] = array( version_compare( PHP_VERSION, '8.0', '>=' ), 'PHP bijwerken (nu ' . PHP_VERSION . ')', 'Werkt vanaf 7.4, maar PHP 8.1 of nieuwer is sneller en veiliger. Vraag het aan je hostingbedrijf.', '' );
	return $chk;
}

function zeplanix_setup_checklist() {
	$open = array();
	$all  = zeplanix_setup_checks();
	foreach ( $all as $c ) {
		if ( ! $c[0] ) {
			$open[] = $c;
		}
	}
	
	if ( ! $open ) {
		echo '<div class="zeplanix-setup"><p class="ok">✓ Opstart-controle: alles is in orde.</p></div>';
		return;
	}
	$done = count( $all ) - count( $open );
	echo '<section class="zeplanix-setup" aria-label="Opstart-controle"><h2>Nog ' . (int) count( $open ) . ' stap' . ( 1 === count( $open ) ? '' : 'pen' ) . ' voor je website klaar is</h2><p>' . (int) $done . ' van ' . (int) count( $all ) . ' in orde.</p><progress max="' . (int) count( $all ) . '" value="' . (int) $done . '"></progress><ol>';
	foreach ( $open as $c ) {
		echo '<li><div><b>' . esc_html( $c[1] ) . '</b><span>' . esc_html( $c[2] ) . '</span></div>' . ( $c[3] ? '<a href="' . esc_url( $c[3] ) . '">Nu doen ›</a>' : '' ) . '</li>';
	}
	echo '</ol></section>';
}
