<?php
/**
 * „Kellner rufen" und „Zahlen bitte" (#181).
 *
 * Kahraman am 07.11.2026: „mega waere es auch, wenn die Gaeste den Kellner
 * rufen koennten und der Kellner dann sieht, welcher Tisch etwas von ihm will."
 *
 * Eine Zeile je Tisch, `kaatai_tisch_ruf_<nr>` = Zeitpunkt|Art|letzter Druck.
 * Ein zweiter Ruf ueberschreibt den ersten (aus „Kellner" wird „Zahlen"),
 * mehr als ein offener Ruf je Tisch ergibt keinen Sinn. Seit 0.9.0 sperrt ein
 * offener Ruf denselben Knopf (und „Zahlen" auch „Kellner"); bis dahin piepte
 * ein zweiter Druck erneut (Test 08.11.2026) - das Erinnern machen jetzt die
 * Piep-Stufen. „Erledigt" in der Service-Ansicht
 * oder das Schliessen des Tisches loescht ihn.
 *
 * Rufen darf nur, wer auch bestellen darf: ein Handy mit Tischcode oder das
 * Gaeste-Tablet. Sonst klingelte jedes Foto vom QR-Code das Tablet an.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

/** @return array<string, string> Art => Text fuer Knopf und Service-Ansicht. */
function kaatai_tisch_ruf_arten() {
	return array(
		'kellner' => __('Call server', 'kaatai-table'),
		'zahlen'  => __('Check, please', 'kaatai-table'),
	);
}

/**
 * Darf dieser Ruf jetzt gesetzt werden? Die einzige Stelle mit der Regel -
 * die Gastseite sperrt ihre Knoepfe danach, der Server lehnt danach ab.
 *
 * Offener Ruf sperrt (Kahraman 11.11.2026: „Wenn der Button Kellner rufen
 * geklickt wurde und der Kellner noch nicht reagiert hat, sollte der Button
 * nicht wieder klickbar sein"). Derselbe Ruf zaehlt nicht noch einmal, und
 * nach „Zahlen" gibt es kein „Kellner" mehr - nur Kellner → Zahlen bleibt,
 * also hoechstens ein Wechsel je Ruf. Ans Erinnern denken seit 0.8.0 die
 * Piep-Stufen. Die 20-Sekunden-Bremse von #188 (Kellner-Zahlen-Kellner piepte
 * dreimal) ist damit ueberfluessig und seit 0.9.0 weg - sie lehnte auch ein
 * „Zahlen" kurz nach „Kellner" ab, ohne dass der Gast es merkte (Review 0.9.0).
 *
 * @param array|null $offen Ergebnis von kaatai_tisch_ruf_lesen().
 * @param string     $art   kellner|zahlen
 */
function kaatai_tisch_ruf_gesperrt($offen, $art) {
	return $offen && ($offen['art'] === $art || 'zahlen' === $offen['art']);
}

/**
 * @param string $nr
 * @param string $art kellner|zahlen
 * @return bool Ob der Ruf gesetzt wurde.
 */
function kaatai_tisch_ruf_setzen($nr, $art) {
	global $wpdb;
	if (!isset(kaatai_tisch_ruf_arten()[$art])) {
		return false;
	}
	$name     = 'kaatai_tisch_ruf_' . $nr;
	$alt_wert = kaatai_tisch_zeile_lesen($name);
	$alt      = kaatai_tisch_ruf_lesen($alt_wert);
	if (kaatai_tisch_ruf_gesperrt($alt, $art)) {
		return false;
	}
	$jetzt = time();
	// „seit" bleibt der erste Ruf, auch wenn aus „Kellner" „Zahlen" wird: Der Kellner soll sehen, wie lange der Tisch wartet.
	$neu = ($alt ? $alt['zeit'] : $jetzt) . '|' . $art . '|' . $jetzt;
	/*
	 * Schreiben nur, wenn die Zeile noch so ist wie gelesen (Review 0.9.0):
	 * Tippt ein Handy „Zahlen" und ein zweites im selben Moment „Kellner",
	 * gewinnt sonst der Letzte - und aus dem Zahlwunsch wird stumm ein Ruf.
	 */
	$ok = null === $alt_wert
		? $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $neu)) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		: $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $neu, $name, $alt_wert));
	wp_cache_delete($name, 'options');
	return 1 === (int) $ok;
}

/**
 * Eine Ruf-Zeile lesen - die einzige Stelle, die das Speicherformat kennt.
 *
 * @param string|null $wert `seit|art|letzter Druck` (aeltere Zeilen ohne letzten Druck).
 * @return array{zeit:int, art:string, zuletzt:int, schluessel:string}|null
 */
function kaatai_tisch_ruf_lesen($wert) {
	$teile = null === $wert ? array() : explode('|', (string) $wert);
	if (count($teile) < 2 || !isset(kaatai_tisch_ruf_arten()[$teile[1]])) {
		return null;
	}
	return array(
		'zeit'       => (int) $teile[0],
		'art'        => $teile[1],
		'zuletzt'    => (int) ($teile[2] ?? $teile[0]),
		// Was einen Ruf ausmacht: seit + Art. Der letzte Druck aendert sich nur noch beim Wechsel Kellner → Zahlen (0.9.0).
		'schluessel' => (int) $teile[0] . '|' . $teile[1],
	);
}

/**
 * Den Ruf abhaken, den der Kellner sah.
 *
 * Verglichen wird `seit|art`, nicht der letzte Druck. Kam inzwischen ein Ruf
 * anderer Art („Zahlen" nach „Kellner"), bleibt der stehen (Review #182).
 * Denselben Ruf noch einmal gibt es seit 0.9.0 nicht mehr (gesperrt).
 *
 * @param string $nr
 * @param string $gesehen Schluessel `seit|art` aus kaatai_tisch_ruf_lesen().
 */
function kaatai_tisch_ruf_erledigt($nr, $gesehen) {
	$jetzt = kaatai_tisch_ruf_lesen(kaatai_tisch_zeile_lesen('kaatai_tisch_ruf_' . $nr));
	if ($jetzt && hash_equals($jetzt['schluessel'], (string) $gesehen)) {
		global $wpdb;
		$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
			"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s",
			'kaatai_tisch_ruf_' . $nr,
			$wpdb->esc_like($jetzt['schluessel']) . '%'
		));
		wp_cache_delete('kaatai_tisch_ruf_' . $nr, 'options');
	}
}

/**
 * Offene Rufe an offenen Tischen, aelteste zuerst.
 *
 * @param array<string, array> $sitzungen
 * @return array<string, array{zeit:int, art:string, zuletzt:int, schluessel:string}>
 */
function kaatai_tisch_rufe($sitzungen) {
	global $wpdb;
	$zeilen = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like('kaatai_tisch_ruf_') . '%'
	));
	$raus = array();
	foreach ($zeilen as $z) {
		$nr = substr($z->option_name, strlen('kaatai_tisch_ruf_'));
		$r  = kaatai_tisch_ruf_lesen($z->option_value);
		if (isset($sitzungen[$nr]) && $r) {
			$raus[(string) $nr] = $r;
		}
	}
	uasort($raus, function ($a, $b) {
		return $a['zeit'] <=> $b['zeit'];
	});
	return $raus;
}
