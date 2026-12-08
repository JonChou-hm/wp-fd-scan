<?php
/**
 * Samenwerking met Zeplanix One Pro (zoals Elementor en Elementor Pro):
 * staat Zeplanix One Pro wel op de website maar is hij uitgeschakeld, dan zegt het beheer dat meteen, met een knop om hem aan te zetten.
 * (Uitschakelen van Zeplanix One terwijl Pro actief is, blokkeert WordPress zelf via de kop "Requires Plugins" van Pro.)
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* 2.2.0: de melding van een oudere Zeplanix One Pro ("Zeplanix One is uitgeschakeld") klopt niet meer; de melding hieronder vervangt ze. */
add_action( 'admin_init', function () {
	if ( defined( 'ZOP_VERSION' ) && ! zeplanix_pro_active() ) {
		remove_action( 'admin_notices', 'zop_notice_core_version' );
	}
} );

add_action( 'admin_notices', function () {
	if ( zeplanix_pro_active() || ! current_user_can( 'activate_plugins' ) || ! zeplanix_notice_screen() ) {
		return;
	}
	/* Een oudere Zeplanix One Pro (vóór 2.2.6) is actief maar past niet bij deze versie: vraag om bij te werken. */
	if ( defined( 'ZOP_VERSION' ) ) {
		echo '<div class="notice notice-warning is-dismissible"><p><strong>Werk Zeplanix One Pro bij naar de nieuwste versie.</strong> Tot dan staan je Pro-functies uit. Je voertuigen en instellingen blijven bewaard. <a class="button button-primary" style="margin-left:8px" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">Updates bekijken</a></p></div>';
		return;
	}
	/* 2.1.3: Pro kan in "zeplanix-one-pro" staan (zip van Zeplanix) of in "zeplanix-one-premium" (download van Freemius). */
	$file = '';
	foreach ( array( 'zeplanix-one-pro', 'zeplanix-one-premium' ) as $dir ) {
		if ( file_exists( WP_PLUGIN_DIR . '/' . $dir . '/zeplanix-one-pro.php' ) ) {
			$file = $dir . '/zeplanix-one-pro.php';
			break;
		}
	}
	if ( '' === $file ) {
		return;
	}
	$url = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
	echo '<div class="notice notice-warning is-dismissible"><p><strong>Zeplanix One Pro is geïnstalleerd, maar niet actief.</strong> Zet hem aan om je Pro-functies te gebruiken. <a class="button button-primary" style="margin-left:8px" href="' . esc_url( $url ) . '">Zeplanix One Pro activeren</a></p></div>';
} );

/* Pluginlijst: link "Instellingen". */
add_filter( 'plugin_action_links_' . plugin_basename( ZEPLANIX_FILE ), function ( $links ) {
	$nl  = function_exists( 'zeplanix_admin_lang' ) ? zeplanix_admin_lang() : 'nl';
	$set = array( 'nl' => 'Instellingen', 'fr' => 'Réglages', 'de' => 'Einstellungen', 'es' => 'Ajustes' );
	$add = array( '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-settings' ) ) . '">' . esc_html( isset( $set[ $nl ] ) ? $set[ $nl ] : 'Settings' ) . '</a>' );
	return array_merge( $add, $links );
} );
