<?php
/**
 * Vorlage der Barrierefreiheitserklärung — Deutschland.
 *
 * EINE DATEI JE LAND. Der Scanner ist weltweit derselbe, nur die rechtliche
 * Einkleidung unterscheidet sich. Österreich, Frankreich und die übrigen
 * EU-Länder bekommen später je eine eigene Datei daneben — kein Umbau.
 *
 * Die Datei gibt eine reine Funktion zurück: Daten hinein, HTML heraus.
 * Kein WordPress, keine Datenbank. Dadurch lässt sie sich ohne Installation
 * testen, und der Text bleibt an einer Stelle statt über den Code verstreut.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return static function ( array $d ): string {
	$anbieter = $d['anbieter'];
	$website  = $d['website'];
	$email    = $d['email'];
	$datum    = $d['datum'];
	$maengel  = $d['maengel'];   // array<string> — Klartext je Mangel
	$vollstaendig = empty( $maengel );

	$t = [];

	$t[] = '<h2>Erklärung zur Barrierefreiheit</h2>';

	$t[] = sprintf(
		'<p>%s ist bemüht, die Website <a href="%s">%s</a> barrierefrei zugänglich zu machen. Maßgeblich sind das Barrierefreiheitsstärkungsgesetz (BFSG) und die zugehörige Verordnung, mit denen die Richtlinie (EU) 2019/882 umgesetzt wird.</p>',
		esc_html( $anbieter ),
		esc_url( $website ),
		esc_html( $website )
	);

	$t[] = '<h3>Stand der Vereinbarkeit mit den Anforderungen</h3>';

	if ( $vollstaendig ) {
		$t[] = '<p>Bei der letzten Prüfung wurden keine Verstöße gegen die geprüften Kriterien festgestellt. Diese Website ist nach derzeitigem Kenntnisstand mit den Anforderungen der WCAG 2.2 Stufe AA vereinbar.</p>';
	} else {
		$t[] = '<p>Diese Website ist mit den Anforderungen der WCAG 2.2 Stufe AA <strong>teilweise vereinbar</strong>. Die nachstehend aufgeführten Inhalte sind nicht barrierefrei.</p>';

		$t[] = '<h3>Nicht barrierefreie Inhalte</h3>';
		$t[] = '<ul>';
		foreach ( $maengel as $mangel ) {
			$t[] = '<li>' . esc_html( $mangel ) . '</li>';
		}
		$t[] = '</ul>';
	}

	$t[] = '<h3>Erstellung dieser Erklärung</h3>';

	$t[] = sprintf(
		'<p>Diese Erklärung wurde am %s erstellt. Grundlage ist eine Selbstbewertung mithilfe einer automatisierten Prüfung der Website.</p>',
		esc_html( $datum )
	);

	$t[] = '<p>Eine automatisierte Prüfung kann nicht alle Anforderungen abdecken. Ob ein Alternativtext inhaltlich sinnvoll ist oder eine Seite verständlich aufgebaut wurde, lässt sich nur durch eine Bewertung durch Menschen feststellen.</p>';

	$t[] = '<h3>Barrieren melden</h3>';

	$t[] = sprintf(
		'<p>Sind Ihnen Mängel beim barrierefreien Zugang aufgefallen? Dann schreiben Sie uns an <a href="mailto:%1$s">%1$s</a>. Wir bemühen uns um eine zeitnahe Rückmeldung.</p>',
		esc_attr( $email )
	);

	$t[] = '<h3>Wenn Sie keine Antwort erhalten</h3>';

	$t[] = '<p>Bleibt Ihre Meldung ohne befriedigende Antwort, können Sie sich an die Marktüberwachungsstelle der Länder für die Barrierefreiheit von Produkten und Dienstleistungen (MLBF) wenden.</p>';

	return implode( "\n\n", $t );
};
