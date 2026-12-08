<?php
/**
 * Prüfung 3: Überschriftenstruktur (WCAG 1.3.1).
 *
 * Blinde Nutzer springen mit dem Screenreader von Überschrift zu Überschrift,
 * so wie Sehende eine Seite überfliegen. Fehlt die oberste Ebene oder werden
 * Ebenen übersprungen, geht diese Orientierung verloren.
 *
 * BEWUSST NICHT GEMELDET: mehrere h1 auf einer Seite. In HTML5 ist das
 * zulässig, und viele ordentliche Themes machen es. Wer das anmeckert,
 * produziert Lärm.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regel_Ueberschriften extends ZACHECK_Regel {

	public function schluessel(): string {
		return 'ueberschriften';
	}

	public function titel(): string {
		return __( 'Heading structure', 'zackii-accessibility-check' );
	}

	public function wcag(): string {
		return '1.3.1';
	}

	public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array {
		$befunde = [];
		$knoten  = $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6' );

		if ( ! $knoten ) {
			return $befunde;
		}

		$ebenen  = [];
		$vorher  = 0;
		$hat_h1  = false;

		foreach ( $knoten as $el ) {
			if ( ! $el instanceof DOMElement || $this->versteckt( $el ) ) {
				continue;
			}

			$ebene    = (int) substr( $el->nodeName, 1 );
			$ebenen[] = $ebene;

			if ( 1 === $ebene ) {
				$hat_h1 = true;
			}

			// Sprung: von h1 direkt auf h3. Der erste Titel der Seite kann
			// nicht "springen", deshalb erst ab der zweiten Überschrift.
			if ( $vorher > 0 && $ebene > $vorher + 1 ) {
				$befunde[] = [
					'schnipsel' => $this->schnipsel( $el, 120 ),
					'hinweis'   => sprintf(
						/* translators: 1: vorherige Ebene, 2: gefundene Ebene */
						__( 'The heading level jumps from h%1$d to h%2$d. Levels must not be skipped - use h%3$d or change the nesting.', 'zackii-accessibility-check' ),
						$vorher,
						$ebene,
						$vorher + 1
					),
				];
			}

			$vorher = $ebene;
		}

		// Gar keine Überschrift ist eine eigene Aussage; dann fehlt auch die h1,
		// aber der Hinweis wäre irreführend.
		if ( ! $hat_h1 && ! empty( $ebenen ) ) {
			$befunde[] = [
				'schnipsel' => $this->seitentitel( $xpath ),
				'hinweis'   => __( 'The page has no h1. Every page needs exactly one top-level heading saying what it is about.', 'zackii-accessibility-check' ),
			];
		}

		return $befunde;
	}

	/** Kurzer Anhaltspunkt, um welche Seite es geht. */
	private function seitentitel( DOMXPath $xpath ): string {
		$titel = $xpath->query( '//title' );

		if ( $titel && $titel->length ) {
			return '<title>' . trim( $titel->item( 0 )->textContent ) . '</title>';
		}

		return '<body>';
	}
}
