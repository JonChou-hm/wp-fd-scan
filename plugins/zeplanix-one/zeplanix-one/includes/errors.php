<?php
/**
 * Foutmelder (lokaal).
 *
 * Crasht de plugin, dan wordt er een kort technisch rapport gemaakt: foutregel, bestand,
 * versies van plugin/WordPress/PHP, thema en actieve plugins. Geen bezoekers- of klantgegevens.
 *
 * Het rapport blijft lokaal: de laatste fouten staan in Instellingen › Privacy, zodat de dealer ze zelf kan doorsturen.
 * Er wordt niets automatisch naar buiten verstuurd.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Laatste 10 fouten lokaal bewaren (voor de klant zelf). */
function zeplanix_errors_local_add( $d ) {
	$all = get_option( 'zeplanix_local_errors', array() );
	$all = is_array( $all ) ? $all : array();
	$k   = md5( $d['msg'] . $d['file'] . $d['line'] );
	$all[ $k ] = array(
		'msg'  => $d['msg'],
		'file' => $d['file'],
		'line' => $d['line'],
		'zeplanix'  => $d['zeplanix'],
		'url'  => $d['url'],
		'last' => time(),
	);
	uasort( $all, function ( $a, $b ) {
		return $b['last'] - $a['last'];
	} );
	update_option( 'zeplanix_local_errors', array_slice( $all, 0, 10, true ), false );
}

register_shutdown_function( function () {
	$e = error_get_last();
	if ( ! $e || ! in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
		return;
	}
	if ( ! function_exists( 'get_option' ) || ! function_exists( 'zeplanix_opt' ) ) {
		return;
	}
	$dir = wp_normalize_path( dirname( ZEPLANIX_FILE ) );
	if ( false === strpos( wp_normalize_path( $e['file'] ), $dir ) && false === strpos( $e['message'], $dir ) ) {
		return; /* fout zit niet in onze plugin */
	}
	$msg = preg_replace( '#Stack trace:.*#s', '', (string) $e['message'] );
	$msg = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $msg ) );
	$key = 'zeplanix_err_' . md5( $msg . $e['line'] );
	if ( get_transient( $key ) ) {
		return; /* deze fout is vandaag al verwerkt */
	}
	set_transient( $key, 1, DAY_IN_SECONDS );
	$plugins = array();
	foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
		$plugins[] = dirname( $p );
	}
	$req = isset( $_SERVER['REQUEST_URI'] ) ? strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' ) : '';
	$d   = array(
		'site'    => home_url( '/' ),
		'msg'     => mb_substr( trim( $msg ), 0, 1500 ),
		'file'    => str_replace( $dir . '/', '', wp_normalize_path( $e['file'] ) ),
		'line'    => (int) $e['line'],
		'zeplanix'     => ZEPLANIX_VERSION,
		'wp'      => get_bloginfo( 'version' ),
		'php'     => PHP_VERSION,
		'url'     => ( is_admin() ? '[beheer] ' : '' ) . $req,
		'plugins' => $plugins,
		'theme'   => get_option( 'stylesheet' ),
	);
	zeplanix_errors_local_add( $d ); // alleen lokaal; de kern verstuurt niets naar buiten
} );

/** Lijst met lokale fouten (voor het privacyscherm). */
function zeplanix_errors_local_html() {
	$all = get_option( 'zeplanix_local_errors', array() );
	if ( ! $all || ! is_array( $all ) ) {
		return '<p style="margin:0;color:#16a34a">Geen fouten gevonden.</p>';
	}
	$h = '<p style="margin:0 0 8px">Laatste fouten van de plugin op deze website. Kopieer een melding en stuur ze naar support.</p>';
	foreach ( $all as $r ) {
		$txt = 'Plugin ' . $r['zeplanix'] . "\nPagina: " . $r['url'] . "\nFout: " . $r['msg'] . "\nBestand: " . $r['file'] . ':' . $r['line'];
		$h  .= '<details style="margin:0 0 6px"><summary>' . esc_html( wp_date( 'd/m/Y H:i', $r['last'] ) . ' – ' . mb_substr( $r['msg'], 0, 90 ) ) . '</summary><textarea readonly rows="5" style="width:100%;font-family:monospace;font-size:12px" data-zeplanix-select>' . esc_textarea( $txt ) . '</textarea></details>';
	}
	return $h;
}
