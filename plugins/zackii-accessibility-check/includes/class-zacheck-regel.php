<?php
/**
 * Grundlage jeder Pruefung.
 *
 * Eine Regel bekommt das geparste HTML einer Seite und gibt Befunde zurueck.
 * Mehr nicht - kein Zugriff auf die Datenbank, kein Zugriff auf WordPress.
 * Dadurch laesst sich jede Regel einzeln testen, ohne WordPress zu starten.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class ZACHECK_Regel {

	/** Eindeutiger Schluessel, landet so in der Datenbank. */
	abstract public function schluessel(): string;

	/** Anzeigename fuer den Nutzer. */
	abstract public function titel(): string;

	/** WCAG-Erfolgskriterium, z. B. '1.1.1'. Bewusst keine Paragraphen - das
	 *  Plugin soll ausserhalb Deutschlands genauso gelten. */
	abstract public function wcag(): string;

	/**
	 * Seite pruefen.
	 *
	 * @param DOMXPath    $xpath Vorbereitete Abfrage auf das Dokument.
	 * @param DOMDocument $dom   Das Dokument selbst.
	 * @return array<int,array{schnipsel:string,hinweis:string}>
	 */
	abstract public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array;

	/**
	 * Element als kurzen, lesbaren Schnipsel ausgeben.
	 *
	 * Der Nutzer muss die Stelle auf seiner Seite wiedererkennen koennen -
	 * dafuer reicht das Element selbst, nicht sein Inhalt.
	 */
	protected function schnipsel( DOMNode $knoten, int $max = 200 ): string {
		$html = $knoten->ownerDocument->saveHTML( $knoten );
		$html = trim( preg_replace( '/\s+/', ' ', (string) $html ) );

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $html ) > $max ) {
			return mb_substr( $html, 0, $max ) . '...';
		}

		return strlen( $html ) > $max ? substr( $html, 0, $max ) . '...' : $html;
	}

	/**
	 * Der zugängliche Name eines Elements — also das, was ein Screenreader
	 * vorliest.
	 *
	 * Die Reihenfolge ist nicht beliebig, sie folgt der Accessible-Name-
	 * Berechnung: aria-labelledby schlägt aria-label, aria-label schlägt den
	 * sichtbaren Inhalt.
	 *
	 * Diese Methode ist der Grund, warum die Prüfungen 2, 4 und 7 kaum
	 * Falsch-Positive erzeugen: Wer nur auf den Textinhalt schaut, meldet
	 * jede Schaltfläche mit Symbol und jedes ordentlich beschriftete Feld.
	 *
	 * @param bool $aus_inhalt Darf der eigene Inhalt als Name gelten?
	 *                         Bei Formularfeldern NEIN: die <option> eines
	 *                         <select> und der Vorbelegungstext eines
	 *                         <textarea> sind Werte, keine Beschriftung.
	 *                         Ohne diese Unterscheidung gilt jedes
	 *                         unbeschriftete Auswahlfeld als in Ordnung.
	 */
	protected function name_von( DOMElement $el, DOMXPath $xpath, bool $aus_inhalt = true ): string {
		// 1. aria-labelledby verweist auf andere Elemente.
		$verweis = trim( (string) $el->getAttribute( 'aria-labelledby' ) );
		if ( '' !== $verweis ) {
			$teile = [];
			foreach ( preg_split( '/\s+/', $verweis ) as $id ) {
				$ziel = $xpath->query( sprintf( '//*[@id=%s]', self::xpath_text( $id ) ) );
				if ( $ziel && $ziel->length ) {
					$teile[] = trim( $ziel->item( 0 )->textContent );
				}
			}
			$name = trim( implode( ' ', array_filter( $teile ) ) );
			if ( '' !== $name ) {
				return $name;
			}
		}

		// 2. aria-label direkt am Element.
		$label = trim( (string) $el->getAttribute( 'aria-label' ) );
		if ( '' !== $label ) {
			return $label;
		}

		if ( $aus_inhalt ) {
			// 3. Sichtbarer Textinhalt.
			$text = trim( preg_replace( '/\s+/', ' ', (string) $el->textContent ) );
			if ( '' !== $text ) {
				return $text;
			}

			// 4. Ein Bild im Inneren mit Alternativtext — der klassische Fall
			//    der Schaltfläche, die nur aus einem Symbol besteht.
			$bilder = $xpath->query( './/img[@alt]', $el );
			if ( $bilder ) {
				foreach ( $bilder as $bild ) {
					$alt = trim( (string) $bild->getAttribute( 'alt' ) );
					if ( '' !== $alt ) {
						return $alt;
					}
				}
			}
		}

		// 5. title als letzter Rückfall. Schwach, aber es zählt.
		return trim( (string) $el->getAttribute( 'title' ) );
	}

	/**
	 * Zeichenkette sicher in einen XPath-Ausdruck einsetzen.
	 *
	 * XPath 1.0 kennt keine Maskierung. Enthält der Wert beide Anführungs-
	 * zeichen, muss er mit concat() zusammengesetzt werden — sonst lässt sich
	 * über eine id im HTML der Ausdruck zerlegen.
	 */
	protected static function xpath_text( string $wert ): string {
		if ( false === strpos( $wert, "'" ) ) {
			return "'" . $wert . "'";
		}

		if ( false === strpos( $wert, '"' ) ) {
			return '"' . $wert . '"';
		}

		return 'concat(' . implode( ", \"'\", ", array_map(
			static function ( $teil ) {
				return "'" . $teil . "'";
			},
			explode( "'", $wert )
		) ) . ')';
	}

	/**
	 * Ist das Element fuer Hilfsmittel ausdruecklich ausgeblendet?
	 *
	 * Dann ist ein fehlender Name kein Verstoss - das Element existiert fuer
	 * einen Screenreader gar nicht.
	 */
	protected function versteckt( DOMElement $el ): bool {
		/*
		 * aria-hidden und hidden wirken auf den GANZEN Teilbaum. Steckt ein
		 * Element in einem ausgeblendeten Container, existiert es für ein
		 * Hilfsmittel nicht — also darf es auch nicht bemängelt werden.
		 * Deshalb nach oben laufen.
		 *
		 * Gefunden beim Prüfen der eigenen Website: Der Nachbau der
		 * Ergebnisliste im Kopfbereich ist als Ganzes aria-hidden, trotzdem
		 * wurde eine Überschrift darin gemeldet.
		 */
		$knoten = $el;

		while ( $knoten instanceof DOMElement ) {
			if ( 'true' === strtolower( (string) $knoten->getAttribute( 'aria-hidden' ) ) ) {
				return true;
			}

			if ( $knoten->hasAttribute( 'hidden' ) ) {
				return true;
			}

			$knoten = $knoten->parentNode;
		}

		/*
		 * role="presentation" wirkt AUSDRÜCKLICH NICHT auf den Teilbaum: Es
		 * nimmt nur diesem einen Element seine Bedeutung, die Kinder bleiben
		 * für Hilfsmittel sichtbar. Deshalb wird die Rolle nur am Element
		 * selbst geprüft und nicht mit nach oben genommen.
		 */
		$rolle = strtolower( trim( (string) $el->getAttribute( 'role' ) ) );

		return in_array( $rolle, [ 'presentation', 'none' ], true );
	}
}
