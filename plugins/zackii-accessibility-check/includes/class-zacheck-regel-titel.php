<?php
/**
 * Prüfung 6: Seitentitel (WCAG 2.4.2).
 *
 * Der Titel ist das Erste, was ein Screenreader beim Öffnen einer Seite
 * vorliest, und er steht in jedem Tab und jedem Lesezeichen. Fehlt er,
 * weiß niemand, wo er gelandet ist.
 *
 * NOCH NICHT GEPRÜFT: ob derselbe Titel auf allen Seiten steht. Das ist
 * ebenfalls ein Verstoß gegen 2.4.2, lässt sich aber nicht an einer einzelnen
 * Seite erkennen — dafür braucht es den Vergleich über den ganzen Lauf.
 * Kommt zusammen mit den übrigen Website-Prüfungen.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regel_Titel extends ZACHECK_Regel {

	public function schluessel(): string {
		return 'titel-fehlt';
	}

	public function titel(): string {
		return __( 'Page title missing', 'zackii-accessibility-check' );
	}

	public function wcag(): string {
		return '2.4.2';
	}

	public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array {
		$titel = $xpath->query( '//head/title' );

		if ( $titel && $titel->length && '' !== trim( $titel->item( 0 )->textContent ) ) {
			return [];
		}

		return [ [
			'schnipsel' => '<head>',
			'hinweis'   => __( 'The page has no title. Add a <title> that describes this page - it appears in the browser tab and is the first thing announced.', 'zackii-accessibility-check' ),
		] ];
	}
}
