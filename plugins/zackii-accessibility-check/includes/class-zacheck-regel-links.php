<?php
/**
 * Prüfung 4: Links ohne erkennbaren Namen (WCAG 2.4.4).
 *
 * Ein Link ohne Text wird als "Link" vorgelesen — mehr nicht. Typisch sind
 * Symbol-Links (Warenkorb, Suche, Facebook), bei denen das Symbol per CSS
 * eingesetzt wird und im HTML gar kein Text steht.
 *
 * BEWUSST NICHT GEMELDET: allgemeine Linktexte wie "hier klicken" oder
 * "weiterlesen". Die WCAG-Vorgabe heißt "Link Purpose (In Context)" — ein
 * "Weiterlesen" direkt unter einer Artikelüberschrift ist im Zusammenhang
 * eindeutig und damit zulässig. Ob der Zusammenhang trägt, kann eine Maschine
 * nicht entscheiden. Solche Texte hier zu melden, hieße jeden Blog anzumeckern.
 *
 * Gemeldet wird deshalb nur der eindeutige Fall: gar kein Name.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regel_Links extends ZACHECK_Regel {

	public function schluessel(): string {
		return 'link-ohne-name';
	}

	public function titel(): string {
		return __( 'Links without a recognisable name', 'zackii-accessibility-check' );
	}

	public function wcag(): string {
		return '2.4.4';
	}

	public function pruefe( DOMXPath $xpath, DOMDocument $dom ): array {
		$befunde = [];

		// Nur echte Links. Ein <a> ohne href ist ein Anker, kein Link.
		$knoten = $xpath->query( '//a[@href]' );

		if ( ! $knoten ) {
			return $befunde;
		}

		foreach ( $knoten as $el ) {
			if ( ! $el instanceof DOMElement || $this->versteckt( $el ) ) {
				continue;
			}

			if ( '' !== $this->name_von( $el, $xpath ) ) {
				continue;
			}

			$befunde[] = [
				'schnipsel' => $this->schnipsel( $el ),
				'hinweis'   => __( 'This link has no text a screen reader can announce. If it consists only of an icon, add an aria-label - for example aria-label="Open cart".', 'zackii-accessibility-check' ),
			];
		}

		return $befunde;
	}
}
