<?php
/**
 * Prüfung 7: Schaltflächen ohne zugänglichen Namen (WCAG 4.1.2).
 *
 * Wie bei den Links: Eine Schaltfläche, die nur aus einem Symbol besteht,
 * wird als "Schaltfläche" vorgelesen. Beim Hamburger-Menü oder beim
 * Schließen-Kreuz heißt das, dass die Seite nicht bedienbar ist.
 *
 * WICHTIG GEGEN FALSCH-POSITIVE:
 *
 *   <input type="submit"> und <input type="reset"> ohne value sind KEIN
 *   Verstoß. Der Browser setzt dort selbst eine Beschriftung ein
 *   ("Absenden", "Zurücksetzen"). Nur type="button" hat keine Vorgabe.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regel_Schaltflaechen extends ZACHECK_Regel {

	public function schluessel(): string {
		return 'schaltflaeche-ohne-name';
	}

	public function titel(): string {
		return __( 'Buttons without a recognisable name', 'zackii-accessibility-check' );
	}

	public function wcag(): string {
		return '4.1.2';
	}

	public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array {
		$befunde = [];

		$knoten = $xpath->query( '//button | //input[@type="button"] | //*[@role="button"]' );

		if ( ! $knoten ) {
			return $befunde;
		}

		$gesehen = [];

		foreach ( $knoten as $el ) {
			if ( ! $el instanceof DOMElement || $this->versteckt( $el ) ) {
				continue;
			}

			// Ein <button role="button"> trifft beide Abfragen.
			$kennung = spl_object_id( $el );
			if ( isset( $gesehen[ $kennung ] ) ) {
				continue;
			}
			$gesehen[ $kennung ] = true;

			$name = 'input' === strtolower( $el->nodeName )
				? trim( (string) $el->getAttribute( 'value' ) )
				: $this->name_von( $el, $xpath );

			// Bei <input> zählen aria-label und Co. genauso.
			if ( '' === $name && 'input' === strtolower( $el->nodeName ) ) {
				$name = $this->name_von( $el, $xpath );
			}

			if ( '' !== $name ) {
				continue;
			}

			$befunde[] = [
				'schnipsel' => $this->schnipsel( $el ),
				'hinweis'   => __( 'This button has no name a screen reader can announce. If it consists only of an icon, add an aria-label - for example aria-label="Open menu".', 'zackii-accessibility-check' ),
			];
		}

		return $befunde;
	}
}
