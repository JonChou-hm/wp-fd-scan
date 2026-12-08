<?php
/**
 * Prüfung 5: Sprache der Seite (WCAG 3.1.1).
 *
 * Ohne lang-Attribut liest der Screenreader deutschen Text mit englischer
 * Aussprache vor — oder umgekehrt. Das Ergebnis ist unverständlich.
 * Eine Zeile Code, große Wirkung.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regel_Sprache extends ZACHECK_Regel {

	public function schluessel(): string {
		return 'sprache-fehlt';
	}

	public function titel(): string {
		return __( 'Page language not declared', 'zackii-accessibility-check' );
	}

	public function wcag(): string {
		return '3.1.1';
	}

	public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array {
		$html = $xpath->query( '//html' );

		if ( ! $html || ! $html->length ) {
			return [];
		}

		$el = $html->item( 0 );
		if ( ! $el instanceof DOMElement ) {
			return [];
		}

		if ( '' !== trim( (string) $el->getAttribute( 'lang' ) ) ) {
			return [];
		}

		return [ [
			'schnipsel' => '<html>',
			'hinweis'   => __( 'The <html> element has no lang attribute. Without it a screen reader pronounces the text in the wrong language. It should read <html lang="en">, for example.', 'zackii-accessibility-check' ),
		] ];
	}
}
