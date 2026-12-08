<?php
/**
 * Prüfung 2: Formularfelder ohne Beschriftung (WCAG 1.3.1, 3.3.2).
 *
 * Ein Eingabefeld ohne Beschriftung meldet der Screenreader nur als
 * "Eingabefeld". Wer nicht sieht, welches Feld gerade dran ist, kann das
 * Formular nicht ausfüllen — bei einer Bestellung heißt das: kein Kauf.
 *
 * HÄUFIGSTES MISSVERSTÄNDNIS: Ein placeholder ist KEINE Beschriftung.
 * Er verschwindet beim Tippen, wird nicht von allen Hilfsmitteln vorgelesen
 * und hat oft zu wenig Kontrast. Deshalb zählt er hier ausdrücklich nicht —
 * der Hinweis sagt das dem Nutzer aber, weil genau das die häufigste
 * Rückfrage sein wird.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regel_Formular extends ZACHECK_Regel {

	/** Diese Typen brauchen keine eigene Beschriftung. */
	const OHNE_LABEL = [ 'hidden', 'submit', 'button', 'reset', 'image' ];

	public function schluessel(): string {
		return 'formular-ohne-label';
	}

	public function titel(): string {
		return __( 'Form fields without a label', 'zackii-accessibility-check' );
	}

	public function wcag(): string {
		return '1.3.1';
	}

	public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array {
		$befunde = [];
		$knoten  = $xpath->query( '//input | //select | //textarea' );

		if ( ! $knoten ) {
			return $befunde;
		}

		foreach ( $knoten as $el ) {
			if ( ! $el instanceof DOMElement || $this->versteckt( $el ) ) {
				continue;
			}

			if ( 'input' === strtolower( $el->nodeName ) ) {
				$typ = strtolower( trim( (string) $el->getAttribute( 'type' ) ) );
				if ( in_array( $typ, self::OHNE_LABEL, true ) ) {
					continue;
				}
			}

			if ( '' !== $this->beschriftung( $el, $xpath ) ) {
				continue;
			}

			$hat_platzhalter = '' !== trim( (string) $el->getAttribute( 'placeholder' ) );

			$befunde[] = [
				'schnipsel' => $this->schnipsel( $el ),
				'hinweis'   => $hat_platzhalter
					? __( 'The field only has a placeholder. That does not count as a label: it disappears while typing and is not read out reliably. Add a <label for="..."> or an aria-label.', 'zackii-accessibility-check' )
					: __( 'The field has no label. Add a <label for="...">, wrap the field in a <label>, or set an aria-label.', 'zackii-accessibility-check' ),
			];
		}

		return $befunde;
	}

	/**
	 * Beschriftung eines Formularfelds ermitteln.
	 *
	 * Zusätzlich zu den üblichen Wegen zählen hier zwei Besonderheiten von
	 * Formularen: ein <label for="…"> an anderer Stelle im Dokument und ein
	 * <label>, das das Feld umschließt.
	 */
	private function beschriftung( DOMElement $el, DOMXPath $xpath ): string {
		$id = trim( (string) $el->getAttribute( 'id' ) );

		if ( '' !== $id ) {
			$labels = $xpath->query( sprintf( '//label[@for=%s]', self::xpath_text( $id ) ) );
			if ( $labels && $labels->length ) {
				$text = trim( $labels->item( 0 )->textContent );
				if ( '' !== $text ) {
					return $text;
				}
			}
		}

		// Umschließendes <label>.
		$eltern = $el->parentNode;
		while ( $eltern instanceof DOMElement ) {
			if ( 'label' === strtolower( $eltern->nodeName ) ) {
				$text = trim( $eltern->textContent );
				if ( '' !== $text ) {
					return $text;
				}
			}
			$eltern = $eltern->parentNode;
		}

		// Nur aria-label, aria-labelledby und title — ausdrücklich OHNE den
		// eigenen Inhalt. Die <option> eines <select> und der vorbelegte Text
		// eines <textarea> sind Werte, keine Beschriftung. Ohne dieses
		// "false" gilt jedes unbeschriftete Auswahlfeld als in Ordnung.
		return $this->name_von( $el, $xpath, false );
	}
}
