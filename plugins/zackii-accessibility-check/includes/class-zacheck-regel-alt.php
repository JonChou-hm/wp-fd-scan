<?php
/**
 * Pruefung 1: Bilder ohne Alternativtext (WCAG 1.1.1).
 *
 * WICHTIG - der haeufigste Fehler beim Bau solcher Pruefungen:
 *
 *   alt=""  ist KORREKT und kein Verstoss.
 *
 * Ein leeres alt-Attribut ist die vorgeschriebene Auszeichnung fuer
 * dekorative Bilder; der Screenreader ueberspringt sie dann sauber.
 * Nur ein FEHLENDES alt-Attribut ist ein Verstoss - dann liest das
 * Hilfsmittel im Zweifel den Dateinamen vor ("IMG_4711.jpg").
 *
 * Wer alt="" meldet, produziert Laerm. Laerm ist der Grund, warum
 * AccessGO von 988 Downloads nur 40 Installationen behalten hat.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regel_Alt extends ZACHECK_Regel {

	public function schluessel(): string {
		return 'alt-fehlt';
	}

	public function titel(): string {
		return __( 'Images without alternative text', 'zackii-accessibility-check' );
	}

	public function wcag(): string {
		return '1.1.1';
	}

	public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array {
		$befunde = [];

		// Nur das FEHLENDE Attribut, nicht das leere.
		$knoten = $xpath->query(
			'//img[not(@alt)] | //input[@type="image"][not(@alt)] | //area[not(@alt)]'
		);

		if ( ! $knoten ) {
			return $befunde;
		}

		foreach ( $knoten as $el ) {
			if ( ! $el instanceof DOMElement ) {
				continue;
			}

			// Ausdruecklich vor Hilfsmitteln verstecktes Element: kein Verstoss.
			if ( $this->versteckt( $el ) ) {
				continue;
			}

			// aria-label oder aria-labelledby ersetzen den Alternativtext.
			if ( '' !== trim( (string) $el->getAttribute( 'aria-label' ) )
				|| '' !== trim( (string) $el->getAttribute( 'aria-labelledby' ) ) ) {
				continue;
			}

			$befunde[] = [
				'schnipsel' => $this->schnipsel( $el ),
				'hinweis'   => __(
					'The image has no alt attribute. Describe briefly what it shows. If the image is purely decorative, use alt="" - that is explicitly correct and is not reported here.',
					'zackii-accessibility-check'
				),
			];
		}

		return $befunde;
	}
}
