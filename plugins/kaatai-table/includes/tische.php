<?php
/**
 * Tische, Sitzungen, Service-PINs - Daten und Einstellungsseite.
 *
 * Alles in der Options-Tabelle statt eigener Tabellen. Ein Restaurant hat
 * einige Dutzend Tische und eine Handvoll Kellner.
 *
 *   kaatai_tisch_tische        ['lageplan' => URL, 'tische' => [nr => [plaetze, x, y, token]]]
 *   kaatai_tisch_service       [[name, pin_hash], ...]
 *   kaatai_tisch_offen_<nr>    {id, seit, von, code} - eine Zeile je OFFENEM Tisch
 *   kaatai_tisch_zuletzt_<nr>  Zeitpunkt der letzten Bestellung
 *   kaatai_tisch_zu_<nr>       Zeitpunkt des letzten Schliessens
 *   kaatai_tisch_ruf_<nr>      Zeitpunkt|Art, solange ein Gast den Service ruft (ruf.php)
 *   kaatai_tisch_tablet_pin    Hash der Tablet-PIN (tablet.php)
 *   kaatai_tisch_reservierung  Einstellungen der Reservierung, Bloecke kaatai_tisch_rb_* (reservierung.php)
 *
 * EINE ZEILE JE TISCH, nicht eine Liste aller Sitzungen: Zwei Kellner, die
 * gleichzeitig Tisch 3 schliessen und Tisch 5 oeffnen, schrieben sonst beide
 * die ganze Liste zurueck - und einer haette die Aenderung des anderen
 * ueberschrieben (Review #178). Geoeffnet wird per `INSERT IGNORE`, das in der
 * Datenbank atomar scheitert, wenn der Tisch schon offen ist.
 *
 * Eine geschlossene Sitzung braucht keinen Eintrag: Ihre Bestellungen tragen
 * Tisch und Sitzung als Meta und bleiben in WooCommerce auffindbar.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

/** @return array{lageplan:string, tische:array<string, array{plaetze:int, x:float, y:float, token:string}>} */
function kaatai_tisch_daten() {
	$d = get_option('kaatai_tisch_tische', array());
	return array(
		'lageplan' => isset($d['lageplan']) ? (string) $d['lageplan'] : '',
		'tische'   => isset($d['tische']) && is_array($d['tische']) ? $d['tische'] : array(),
	);
}

/**
 * Atomar anlegen: true nur fuer die eine Anfrage, die die Zeile wirklich
 * geschrieben hat. `add_option` taugt dafuer nicht - es schreibt mit
 * `ON DUPLICATE KEY UPDATE` und meldet auch beim Ueberschreiben Erfolg.
 * Direkt ueber $wpdb und ohne Autoload, damit kein Objekt-Cache dazwischen
 * einen alten Stand liefert.
 */
function kaatai_tisch_zeile_anlegen($name, $wert) {
	global $wpdb;
	$ok = $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
		$name,
		$wert
	));
	wp_cache_delete($name, 'options');
	return 1 === (int) $ok;
}

/**
 * Eine Sperre mit Ablauf: true nur fuer die EINE Anfrage, die sie bekommt.
 *
 * Eigene Zeile per `INSERT IGNORE`, Wert = Ablaufzeitpunkt. Eine abgelaufene
 * Sperre wird per Vergleich-und-Tausch uebernommen, damit auch dabei nur eine
 * Anfrage gewinnt (Review #178). Alte Sperren raeumt jeder Aufruf mit weg.
 *
 * @param string $name     Vollstaendiger Zeilenname, Praefix `kaatai_tisch_sperre_`.
 * @param int    $sekunden
 * @return bool
 */
function kaatai_tisch_sperre_nehmen($name, $sekunden) {
	global $wpdb;
	$bis = (string) (time() + (int) $sekunden);
	if (!kaatai_tisch_zeile_anlegen($name, $bis)) {
		$alt = kaatai_tisch_zeile_lesen($name);
		$uebernommen = null !== $alt && (int) $alt < time() && 1 === (int) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
			$wpdb->options,
			array('option_value' => $bis),
			array('option_name' => $name, 'option_value' => $alt)
		);
		if (!$uebernommen) {
			return false;
		}
	}
	$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
		$wpdb->esc_like('kaatai_tisch_sperre_') . '%',
		time() - 300
	));
	return true;
}

/**
 * Zaehler atomar veraendern und den NEUEN Stand zurueckgeben - in einem
 * Schritt, ohne Luecke zwischen Lesen und Schreiben. `LAST_INSERT_ID(expr)`
 * merkt sich den Wert je Verbindung, das folgende SELECT liest genau ihn.
 */
function kaatai_tisch_zaehler_plus($name, $delta) {
	global $wpdb;
	$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'off')", $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
	$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(CAST(option_value AS SIGNED) + %d) WHERE option_name = %s",
		(int) $delta,
		$name
	));
	return (int) $wpdb->get_var('SELECT LAST_INSERT_ID()'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
}

/**
 * Einen Versuch anmelden, BEVOR geprueft wird (PIN, Tablet-PIN).
 *
 * Erst zaehlen, dann pruefen: Wer erst nachsieht („noch unter 5?") und nach
 * dem Fehlschlag hochzaehlt, laesst hundert gleichzeitige Versuche alle
 * durch, weil jeder vor dem ersten Hochzaehlen nachsah (Review #182). So
 * kommt auch bei gleichzeitigen Anfragen kein Versuch ueber die Grenze. Ein
 * richtiger Versuch gibt seinen Platz mit kaatai_tisch_versuch_ok() zurueck.
 *
 * Zaehler je 10-Minuten-Fenster; aeltere raeumt jeder Aufruf weg.
 *
 * @param array<string, int> $grenzen Schluessel => hoechstens so viele Versuche im Fenster.
 * @return string[]|false Die angemeldeten Zaehler, false = gesperrt.
 */
function kaatai_tisch_versuch($grenzen) {
	global $wpdb;
	$fenster = (int) floor(time() / (10 * MINUTE_IN_SECONDS));
	$namen   = array();
	$frei    = true;
	/*
	 * Der Reihe nach, und an der ersten ueberschrittenen Grenze Schluss: Ein
	 * gesperrtes Geraet, das weitertippt, faellt nicht noch in den Zaehler fuer
	 * alle - sonst sperrte es nach 30 Tipps jede Anmeldung im Haus (Review #182).
	 */
	foreach ($grenzen as $schluessel => $grenze) {
		$name    = 'kaatai_tisch_pin_' . $fenster . '_' . md5($schluessel);
		$namen[] = $name;
		if (kaatai_tisch_zaehler_plus($name, 1) > $grenze) {
			$frei = false;
			break;
		}
	}
	$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s",
		$wpdb->esc_like('kaatai_tisch_pin_') . '%',
		$wpdb->esc_like('kaatai_tisch_pin_' . $fenster . '_') . '%'
	));
	return $frei ? $namen : false;
}

/** Ein richtiger Versuch zaehlt nicht als Fehlversuch. */
function kaatai_tisch_versuch_ok($namen) {
	foreach ((array) $namen as $name) {
		kaatai_tisch_zaehler_minus($name);
	}
}

/**
 * Einen Zaehler um eins senken - nur, wenn es ihn gibt und er ueber 0 steht.
 * Wurde er dazwischen geloescht (neuer Tischcode, neues Fenster), entsteht er
 * nicht bei -1 neu und schenkt keinen elften Versuch (Review #182).
 */
function kaatai_tisch_zaehler_minus($name) {
	global $wpdb;
	$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"UPDATE {$wpdb->options} SET option_value = CAST(option_value AS SIGNED) - 1 WHERE option_name = %s AND CAST(option_value AS SIGNED) > 0",
		$name
	));
}

function kaatai_tisch_zeile_lesen($name) {
	global $wpdb;
	$wert = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
	return null === $wert ? null : (string) $wert;
}

function kaatai_tisch_zeile_loeschen($name) {
	global $wpdb;
	$wpdb->delete($wpdb->options, array('option_name' => $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
	wp_cache_delete($name, 'options');
}

/**
 * Die offene Sitzung eines Tisches.
 *
 * @param string $nr
 * @return array{id:string, seit:int, von:string}|null
 */
function kaatai_tisch_sitzung($nr) {
	$roh = kaatai_tisch_zeile_lesen('kaatai_tisch_offen_' . $nr);
	$s   = null === $roh ? null : json_decode($roh, true);
	return kaatai_tisch_sitzung_pruefen((string) $nr, is_array($s) ? $s : null, (string) $roh);
}

/**
 * Eine Sitzung von gestern gibt es nicht mehr.
 *
 * Vergisst der Service das Schliessen, bliebe der Tisch ueber Nacht offen -
 * und wer am Abend dort gesessen hat, koennte von zu Hause bestellen
 * (Kahraman 07.11.2026, #181). Mit dem Wechsel des Geschaeftstags (5 Uhr,
 * betrieb.php) schliesst sie sich beim naechsten Lesen von selbst. Ohne Cron:
 * Eine Sitzung, die niemand liest, kann auch niemand benutzen.
 *
 * Geschlossen wird nur genau die gelesene Zeile (`$roh`): Hat inzwischen
 * jemand den Tisch geschlossen und neu freigegeben, bleibt die neue Sitzung
 * (Review #182).
 *
 * @param string     $nr
 * @param array|null $s
 * @param string     $roh Die Zeile, wie sie gelesen wurde.
 * @return array|null
 */
function kaatai_tisch_sitzung_pruefen($nr, $s, $roh) {
	global $wpdb;
	if ($s && (int) ($s['seit'] ?? 0) < kaatai_tisch_geschaeftstag_beginn()) {
		kaatai_tisch_schliessen($nr, $roh);
		return null;
	}
	/*
	 * Sitzung von vor 0.4.0 ohne Tischcode: einen nachtragen. Sonst stuende in
	 * der Service-Ansicht ein leerer Code, und jede Eingabe zaehlte als Fehler
	 * (Review #182). Vergleich-und-Tausch, damit zwei Aufrufe nicht zwei
	 * verschiedene Codes eintragen.
	 */
	if ($s && empty($s['code'])) {
		$s['code'] = (string) random_int(100, 999);
		$wpdb->update($wpdb->options, array('option_value' => wp_json_encode($s)), array('option_name' => 'kaatai_tisch_offen_' . $nr, 'option_value' => $roh)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		$neu = json_decode((string) kaatai_tisch_zeile_lesen('kaatai_tisch_offen_' . $nr), true);
		return is_array($neu) ? $neu : null;
	}
	return $s;
}

/** @return array<string, array{id:string, seit:int, von:string}> Offene Sitzungen je Tisch. */
function kaatai_tisch_sitzungen() {
	global $wpdb;
	// Eine Abfrage statt einer je Tisch - das Tablet fragt alle 15 Sekunden (Review #180).
	$zeilen = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like('kaatai_tisch_offen_') . '%'
	));
	$tische = kaatai_tisch_daten()['tische'];
	$raus   = array();
	foreach ($zeilen as $z) {
		$nr = substr($z->option_name, strlen('kaatai_tisch_offen_'));
		$s  = kaatai_tisch_sitzung_pruefen((string) $nr, json_decode($z->option_value, true) ?: null, (string) $z->option_value);
		if (isset($tische[$nr]) && is_array($s)) {
			$raus[(string) $nr] = $s;
		}
	}
	return $raus;
}

/**
 * Tisch freigeben. Ist er schon offen, bleibt die laufende Sitzung - ein
 * zweiter Tipp auf „Öffnen" darf die Bestellungen nicht von der Summe trennen.
 */
function kaatai_tisch_oeffnen($nr, $von) {
	kaatai_tisch_zeile_anlegen('kaatai_tisch_offen_' . $nr, wp_json_encode(array(
		'id'      => bin2hex(random_bytes(6)),
		'seit'    => time(),
		'von'     => (string) $von,
		// Der Tischcode fuer eigene Handys, neu bei jeder Freigabe (gast.php).
		'code'    => (string) random_int(100, 999),
	)));
	return kaatai_tisch_sitzung($nr);
}

/**
 * Neuer Tischcode fuer eine offene Sitzung - wenn zu viele falsche Codes
 * getippt wurden oder der alte die Runde gemacht hat. Handys, die schon
 * drin sind, bleiben drin: Sie haengen an der Sitzung, nicht am Code.
 */
function kaatai_tisch_neuer_code($nr) {
	global $wpdb;
	$roh = kaatai_tisch_zeile_lesen('kaatai_tisch_offen_' . $nr);
	$s   = null === $roh ? null : json_decode($roh, true);
	if (!is_array($s)) {
		return;
	}
	$s['code'] = (string) random_int(100, 999);
	// Vergleich-und-Tausch: Wurde der Tisch eben geschlossen und neu freigegeben,
	// schreibt ein alter Stand nicht die neue Sitzung ueber (Review #182).
	if (1 === (int) $wpdb->update($wpdb->options, array('option_value' => wp_json_encode($s)), array('option_name' => 'kaatai_tisch_offen_' . $nr, 'option_value' => $roh))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		kaatai_tisch_zeile_loeschen('kaatai_tisch_codefehl_' . $s['id']);
	}
}

/**
 * Zeitpunkt der letzten Bestellung an der Sitzung festhalten - fuer den
 * Hinweis „seit 3 Std. nichts mehr bestellt" in der Service-Ansicht.
 * Kein Vergleich-und-Tausch noetig: Wer zuletzt schreibt, hat die juengere Zeit.
 */
function kaatai_tisch_sitzung_bestellt($nr) {
	global $wpdb;
	// Eigene Zeile statt im JSON der Sitzung: Sonst schriebe eine Bestellung
	// einen eben vom Kellner erneuerten Tischcode mit dem alten zurueck.
	$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')
		 ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
		'kaatai_tisch_zuletzt_' . $nr,
		(string) time()
	));
}

/**
 * Tisch schliessen und den Zeitpunkt merken: Jeder QR-Scan von davor ist
 * damit ungueltig (gast.php) - der Gast von 18 Uhr bestellt nicht in die
 * Sitzung der Gaeste von 20 Uhr.
 */
function kaatai_tisch_schliessen($nr, $nur_diese = null) {
	global $wpdb;
	$roh = null === $nur_diese ? kaatai_tisch_zeile_lesen('kaatai_tisch_offen_' . $nr) : $nur_diese;
	$s   = null === $roh ? null : json_decode($roh, true);
	if (null !== $nur_diese) {
		// Nur genau diese Sitzung - ist es inzwischen eine andere, bleibt sie offen.
		if (1 !== (int) $wpdb->delete($wpdb->options, array('option_name' => 'kaatai_tisch_offen_' . $nr, 'option_value' => $nur_diese))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
			return;
		}
		wp_cache_delete('kaatai_tisch_offen_' . $nr, 'options');
	} else {
		kaatai_tisch_zeile_loeschen('kaatai_tisch_offen_' . $nr);
	}
	if (is_array($s) && !empty($s['id'])) {
		kaatai_tisch_zeile_loeschen('kaatai_tisch_codefehl_' . $s['id']);
		kaatai_tisch_wartende_verwerfen($s['id']);
	}
	kaatai_tisch_zeile_loeschen('kaatai_tisch_ruf_' . $nr);
	kaatai_tisch_zeile_loeschen('kaatai_tisch_zuletzt_' . $nr);
	update_option('kaatai_tisch_zu_' . $nr, time(), false);
}

/**
 * Klassischer Bestellspeicher (ohne HPOS): wc_get_orders() reicht `meta_query`
 * dort nicht an WP_Query weiter, die Abfrage liefert dann ALLE Bestellungen -
 * „Tisch schliessen" stornierte jede on-hold-Bestellung des Shops, die
 * Service-Ansicht zeigte jede Bestellung als neu (1.3.1). Mit HPOS kommt der
 * Filter nicht zum Zug; dort wertet WooCommerce `meta_query` selbst aus.
 * Nur eigene Abfragen (Schluessel `_kaatai_…`) - fremde Plugins bleiben unberuehrt.
 */
add_filter('woocommerce_order_data_store_cpt_get_orders_query', function ($abfrage, $vars) {
	$eigene = !empty($vars['meta_query']) && is_array($vars['meta_query'])
		&& in_array(0, array_map(function ($k) {
			return strpos((string) $k, '_kaatai_');
		}, wp_list_pluck(array_filter($vars['meta_query'], 'is_array'), 'key')), true);
	if ($eigene) {
		$abfrage['meta_query']   = isset($abfrage['meta_query']) ? (array) $abfrage['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
		$abfrage['meta_query'][] = $vars['meta_query'];
	}
	return $abfrage;
}, 10, 2);

/**
 * Was vom Gaeste-Tablet noch auf den Kellner wartet, wenn der Tisch schliesst,
 * wird verworfen - sonst bliebe es fuer immer on-hold, ohne Liste und Knopf,
 * und das Lager bliebe abgebucht (Review #182). Die Kueche hat es nie gesehen.
 */
function kaatai_tisch_wartende_verwerfen($sitzung_id) {
	if (!function_exists('wc_get_orders')) {
		return;
	}
	$wartende = wc_get_orders(array(
		'limit'      => -1,
		'status'     => array('on-hold'),
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array('key' => '_kaatai_sitzung', 'value' => (string) $sitzung_id),
			array('key' => '_kaatai_wartet', 'compare' => 'EXISTS'),
		),
	));
	foreach ($wartende as $o) {
		$o->update_meta_data('_kaatai_storno_am_tisch', time());
		$o->update_status('cancelled', __('Table closed before staff confirmed – discarded.', 'kaatai-table'));
	}
}

/** Letzte Bestellung je offenem Tisch, in einer Abfrage. */
function kaatai_tisch_zuletzt_alle($sitzungen) {
	global $wpdb;
	$zeilen = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like('kaatai_tisch_zuletzt_') . '%'
	));
	$raus = array();
	foreach ($sitzungen as $nr => $s) {
		$raus[(string) $nr] = (int) $s['seit'];
	}
	foreach ($zeilen as $z) {
		$nr = substr($z->option_name, strlen('kaatai_tisch_zuletzt_'));
		if (isset($raus[$nr])) {
			$raus[$nr] = max($raus[$nr], (int) $z->option_value);
		}
	}
	return $raus;
}

function kaatai_tisch_zuletzt_geschlossen($nr) {
	return (int) kaatai_tisch_zeile_lesen('kaatai_tisch_zu_' . $nr);
}

/**
 * Die Bestellungen einer Sitzung, aelteste zuerst. Stornierte zaehlen nicht.
 *
 * @param string $sitzung_id
 * @return WC_Order[]
 */
function kaatai_tisch_bestellungen($sitzung_id) {
	if ('' === (string) $sitzung_id) {
		return array();
	}
	return wc_get_orders(array(
		'limit'      => -1,
		'status'     => array('processing', 'completed', 'on-hold'),
		'meta_key'   => '_kaatai_sitzung', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value' => (string) $sitzung_id, // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'    => 'date',
		'order'      => 'ASC',
	));
}

/**
 * Signatur fuer Cookies. Der Schluessel kommt aus den Salts von wp-config.php;
 * wer sie wechselt, meldet damit auch alle Tische und Kellner ab - gewollt.
 */
function kaatai_tisch_signatur($daten) {
	return hash_hmac('sha256', (string) $daten, wp_salt('auth') . 'kaatai-tisch'); // Schluessel bleibt ueber die Umbenennung (1.0.0), sonst waeren alle angemeldeten Kellner, Tablets und Gaeste-Handys ausgeloggt.
}

function kaatai_tisch_cookie_setzen($name, $wert, $ablauf) {
	setcookie($name, $wert, array(
		'expires'  => $ablauf,
		'path'     => COOKIEPATH ? COOKIEPATH : '/',
		'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
		'secure'   => is_ssl(),
		'httponly' => true,
		'samesite' => 'Lax',
	));
	$_COOKIE[$name] = $wert;
}

/* ==================================================================
   EINSTELLUNGEN: WooCommerce -> Tische
   ================================================================== */

/* Mediathek fuer das Lageplan-Bild (1.0.0) - vorher nur die URL von Hand. */
add_action('admin_enqueue_scripts', function ($seite) {
	if ('woocommerce_page_kaatai-tische' !== $seite || kaatai_tisch_qr_bogen_aktiv()) {
		return;
	}
	wp_enqueue_media();
	wp_register_script('kaatai-table-lageplan', false, array('media-editor'), KAATAI_TISCH_VERSION, true);
	wp_enqueue_script('kaatai-table-lageplan');
	wp_add_inline_script('kaatai-table-lageplan', '(function(){var k=document.getElementById("kaatai-lageplan-waehlen"),f;if(!k){return;}k.addEventListener("click",function(){if(!f){f=wp.media({title:' . wp_json_encode(__('Floor plan', 'kaatai-table')) . ',library:{type:"image"},multiple:false});f.on("select",function(){var l=document.getElementById("lageplan");l.value=f.state().get("selection").first().get("url");l.dispatchEvent(new Event("change"));});}f.open();});})();');
});

add_action('admin_menu', function () {
	// Seit 1.1.0 „KaaTai Table" mit den Reitern Uebersicht und Einstellungen; die Adresse ?page=kaatai-tische bleibt.
	add_submenu_page('woocommerce', 'KaaTai Table', 'KaaTai Table', 'manage_woocommerce', 'kaatai-tische', 'kaatai_tisch_einstellungen');
});

/**
 * Parameter der Einstellungsseite (Reiter, „Gespeichert", QR-Bogen). Die Links
 * und Weiterleitungen tragen die Nonce `kaatai_tische_reiter` (wp.org-Review 23.11.2026).
 *
 * @return array<string,mixed>
 */
function kaatai_tisch_admin_get() {
	static $get = null;
	if (null === $get) {
		$get = current_user_can('manage_woocommerce') ? kaatai_tisch_get('kaatai_tische_reiter', array('tab' => 'key', 'gespeichert' => 'key', 'qr' => 'key')) : array();
	}
	return $get;
}

/**
 * Speichern. Tische als Zeilen „Nummer;Plätze;x;y" - schlicht, aber in jedem
 * Browser bedienbar und per Kopieren aus einer Tabelle zu fuellen.
 */
add_action('admin_post_kaatai_tische_speichern', function () {
	if (!current_user_can('manage_woocommerce')) {
		wp_die(esc_html__('Not allowed.', 'kaatai-table'), 403);
	}
	check_admin_referer('kaatai_tische_speichern');

	$alt   = kaatai_tisch_daten();
	$neu   = array('lageplan' => esc_url_raw(wp_unslash($_POST['lageplan'] ?? '')), 'tische' => array());
	$zeilen = preg_split('/\R/', sanitize_textarea_field(wp_unslash($_POST['tische'] ?? '')));
	foreach ($zeilen as $zeile) {
		$teile = array_map('trim', explode(';', $zeile));
		$nr    = isset($teile[0]) ? preg_replace('/[^0-9A-Za-z_-]/', '', $teile[0]) : '';
		if ('' === $nr) {
			continue;
		}
		$neu['tische'][$nr] = array(
			'plaetze' => max(0, (int) ($teile[1] ?? 0)),
			'x'       => min(100, max(0, (float) str_replace(',', '.', $teile[2] ?? '0'))),
			'y'       => min(100, max(0, (float) str_replace(',', '.', $teile[3] ?? '0'))),
			// „nein"/„no" am Ende: nur Laufkundschaft, online nicht reservierbar (0.10.0, „no" seit 1.0.0).
			'reservierbar' => !in_array(strtolower($teile[4] ?? ''), array('nein', 'no'), true),
			// Der Token bleibt, solange der Tisch bleibt: Der QR-Code klebt schon.
			'token'   => $alt['tische'][$nr]['token'] ?? bin2hex(random_bytes(16)),
		);
	}
	update_option('kaatai_tisch_tische', $neu, false);

	/*
	 * Kellner als „Name;PIN". Steht statt der PIN `****`, bleibt die alte - so
	 * muss niemand alle PINs neu eintippen, um einen Kellner hinzuzufuegen.
	 */
	$alte_pins = array();
	foreach ((array) get_option('kaatai_tisch_service', array()) as $k) {
		$alte_pins[$k['name']] = $k['pin'];
	}
	$service = array();
	foreach (preg_split('/\R/', sanitize_textarea_field(wp_unslash($_POST['service'] ?? ''))) as $zeile) {
		$teile = array_map('trim', explode(';', $zeile));
		$name  = sanitize_text_field($teile[0] ?? '');
		$pin   = $teile[1] ?? '';
		if ('' === $name) {
			continue;
		}
		if ('****' === $pin && isset($alte_pins[$name])) {
			$service[] = array('name' => $name, 'pin' => $alte_pins[$name]);
		} elseif (preg_match('/^\d{4}$/', $pin)) {
			$service[] = array('name' => $name, 'pin' => wp_hash_password($pin));
		}
	}
	update_option('kaatai_tisch_service', $service, false);

	// Nur das Feld `res`, jeder Wert bereinigt; Zahlen, Mail und Grenzen prueft reservierung.php danach.
	if (isset($_POST['res']) && is_array($_POST['res'])) {
		kaatai_tisch_res_einstellungen_speichern(array('res' => map_deep(wp_unslash($_POST['res']), 'sanitize_textarea_field')));
	}

	// Tablet-PIN: leer laesst sie, wie sie ist; „-" schaltet die Gaeste-Tablets ab.
	$tablet = trim(sanitize_text_field(wp_unslash($_POST['tablet_pin'] ?? '')));
	if ('-' === $tablet) {
		delete_option('kaatai_tisch_tablet_pin');
	} elseif (preg_match('/^\d{4}$/', $tablet)) {
		update_option('kaatai_tisch_tablet_pin', wp_hash_password($tablet), false);
	}

	// Piep-Stufen (0.8.0): Fehlt das Feld (altes Formular), bleibt der Plan, wie er ist.
	if (isset($_POST['piepplan']) && is_array($_POST['piepplan'])) {
		$eingabe = map_deep(wp_unslash($_POST['piepplan']), 'sanitize_text_field');
		$plan    = array();
		foreach (kaatai_tisch_piepplan() as $art => $alt_plan) {
			$e          = isset($eingabe[$art]) && is_array($eingabe[$art]) ? $eingabe[$art] : array();
			// Ein leeres Feld behaelt den alten Wert - es schaltet nichts ab (0 muss man eintippen).
			$wert       = function ($k) use ($e, $alt_plan) {
				return isset($e[$k]) && '' !== trim((string) $e[$k]) ? $e[$k] : $alt_plan[$k];
			};
			$plan[$art] = kaatai_tisch_piepstufe_pruefen($wert('stufe2'), $wert('stufe3'), $wert('abstand'));
		}
		update_option('kaatai_tisch_piepplan', $plan, false);
	}

	wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_tische_reiter', array('tab' => 'einstellungen', 'gespeichert' => '1'), admin_url('admin.php?page=kaatai-tische')));
	exit;
});

function kaatai_tisch_einstellungen() {
	if (kaatai_tisch_qr_bogen_aktiv()) {
		kaatai_tisch_qr_bogen_html();
		return;
	}
	$get    = kaatai_tisch_admin_get();
	$reiter = 'einstellungen' === ($get['tab'] ?? '') ? 'einstellungen' : 'uebersicht';
	?>
	<div class="wrap">
		<h1>KaaTai Table</h1>
		<nav class="nav-tab-wrapper" style="margin-bottom:16px">
			<a href="<?php echo esc_url(admin_url('admin.php?page=kaatai-tische')); ?>" class="nav-tab<?php echo 'uebersicht' === $reiter ? ' nav-tab-active' : ''; ?>"><?php esc_html_e('Overview', 'kaatai-table'); ?></a>
			<a href="<?php echo esc_url(kaatai_tisch_get_adresse('kaatai_tische_reiter', array('tab' => 'einstellungen'), admin_url('admin.php?page=kaatai-tische'))); ?>" class="nav-tab<?php echo 'einstellungen' === $reiter ? ' nav-tab-active' : ''; ?>"><?php esc_html_e('Settings', 'kaatai-table'); ?></a>
		</nav>
		<?php if (!empty($get['gespeichert'])) : ?>
			<div class="notice notice-success"><p><?php esc_html_e('Saved.', 'kaatai-table'); ?></p></div>
		<?php endif; ?>
	<?php
	if ('uebersicht' === $reiter) {
		kaatai_tisch_funktionen_uebersicht();
		echo '</div>';
		return;
	}
	$d       = kaatai_tisch_daten();
	$zeilen  = array();
	foreach ($d['tische'] as $nr => $t) {
		$zeilen[] = $nr . ';' . $t['plaetze'] . ';' . $t['x'] . ';' . $t['y'] . (isset($t['reservierbar']) && !$t['reservierbar'] ? (0 === strpos(get_locale(), 'de') ? ';nein' : ';no') : '');
	}
	$service = array();
	foreach ((array) get_option('kaatai_tisch_service', array()) as $k) {
		$service[] = $k['name'] . ';****';
	}
	?>
		<p><?php
			printf(
				/* translators: %s: Adresse der Service-Ansicht. */
				esc_html__('Staff view for the tablet: %s', 'kaatai-table'),
				'<a href="' . esc_url(kaatai_tisch_url('service')) . '">' . esc_html(kaatai_tisch_url('service')) . '</a>'
			);
		?></p>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="kaatai_tische_speichern">
			<?php wp_nonce_field('kaatai_tische_speichern'); ?>
			<table class="form-table">
				<tr>
					<th><label for="lageplan"><?php esc_html_e('Floor plan', 'kaatai-table'); ?></label></th>
					<td><input type="url" class="large-text" id="lageplan" name="lageplan" value="<?php echo esc_attr($d['lageplan']); ?>">
					<p><button type="button" class="button" id="kaatai-lageplan-waehlen"><?php esc_html_e('Choose image', 'kaatai-table'); ?></button></p>
					<p class="description"><?php esc_html_e('Pick an image from the media library or enter its URL.', 'kaatai-table'); ?></p></td>
				</tr>
				<tr>
					<th><label for="tische"><?php esc_html_e('Tables', 'kaatai-table'); ?></label></th>
					<td><?php echo kaatai_tisch_lageplan_editor_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- fertig escaptes HTML ?>
					<textarea class="large-text code" rows="10" id="tische" name="tische"><?php echo esc_textarea(implode("\n", $zeilen)); ?></textarea>
					<p class="description"><?php esc_html_e('One line per table: number;seats;x;y – x and y as a percentage from the left and top edge of the floor plan. “;no” at the end: not bookable online.', 'kaatai-table'); ?></p></td>
				</tr>
				<tr>
					<th><label for="service"><?php esc_html_e('Staff (servers)', 'kaatai-table'); ?></label></th>
					<td><textarea class="large-text code" rows="5" id="service" name="service"><?php echo esc_textarea(implode("\n", $service)); ?></textarea>
					<p class="description"><?php esc_html_e('One line per server: name;PIN (4 digits). **** keeps the saved PIN.', 'kaatai-table'); ?></p></td>
				</tr>
				<tr>
					<th><label for="tablet_pin"><?php esc_html_e('Tablet PIN (guest tablets)', 'kaatai-table'); ?></label></th>
					<td><input type="password" id="tablet_pin" name="tablet_pin" inputmode="numeric" maxlength="4" autocomplete="new-password" placeholder="<?php echo get_option('kaatai_tisch_tablet_pin') ? esc_attr__('set – leave empty to keep', 'kaatai-table') : esc_attr__('not set', 'kaatai-table'); ?>">
					<p class="description"><?php
						printf(
							/* translators: %s: Adresse der Tablet-Einrichtung. */
							esc_html__('4 digits, separate from the server PINs: it only switches a restaurant tablet to one table (%s) and doesn\'t open the staff view. “-” turns guest tablets off.', 'kaatai-table'),
							'<code>' . esc_html(kaatai_tisch_url('tisch', 'tablet/')) . '</code>'
						);
					?></p></td>
				</tr>
			</table>

			<h2><?php esc_html_e('Beeps in the staff view', 'kaatai-table'); ?></h2>
			<p class="description"><?php esc_html_e('When something comes in, the staff tablet beeps once: order 1 tone, table calling 2 tones, table wants to pay 3 tones. If an alert stays open, it beeps once more at level 2 and the row flashes; from level 3 on, it beeps at intervals until it\'s done. 0 minutes turns a level off.', 'kaatai-table'); ?></p>
			<table class="widefat striped" style="max-width:720px" id="kaatai-piepplan">
				<thead><tr><th><?php esc_html_e('Alert', 'kaatai-table'); ?></th><th><?php esc_html_e('Level 2 after (min)', 'kaatai-table'); ?></th><th><?php esc_html_e('Level 3 from (min)', 'kaatai-table'); ?></th><th><?php esc_html_e('Interval at level 3 (sec)', 'kaatai-table'); ?></th></tr></thead>
				<tbody>
				<?php $plan = kaatai_tisch_piepplan(); foreach (kaatai_tisch_piep_arten() as $art => $a) : ?>
					<tr>
						<td><?php echo esc_html($a[0]); ?></td>
						<td><input type="number" min="0" max="119" name="piepplan[<?php echo esc_attr($art); ?>][stufe2]" value="<?php echo esc_attr($plan[$art]['stufe2']); ?>" style="width:6em"></td>
						<td><input type="number" min="0" max="120" name="piepplan[<?php echo esc_attr($art); ?>][stufe3]" value="<?php echo esc_attr($plan[$art]['stufe3']); ?>" style="width:6em"></td>
						<td><input type="number" min="15" max="600" name="piepplan[<?php echo esc_attr($art); ?>][abstand]" value="<?php echo esc_attr($plan[$art]['abstand']); ?>" style="width:6em"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php echo kaatai_tisch_res_einstellungen_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- fertig escaptes HTML ?>
			<?php submit_button(__('Save', 'kaatai-table')); ?>
		</form>

		<?php if ($d['tische']) : ?>
		<h2><?php esc_html_e('QR URLs', 'kaatai-table'); ?></h2>
		<p class="description"><?php esc_html_e('This URL is in the table\'s QR code. It won\'t change as long as the table stays in the list.', 'kaatai-table'); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url(kaatai_tisch_qr_bogen_link()); ?>"><?php esc_html_e('Print QR codes', 'kaatai-table'); ?></a></p>
		<table class="widefat striped" style="max-width:900px">
			<thead><tr><th><?php esc_html_e('Table', 'kaatai-table'); ?></th><th><?php esc_html_e('URL', 'kaatai-table'); ?></th></tr></thead>
			<tbody>
			<?php foreach ($d['tische'] as $nr => $t) : ?>
				<tr><td><?php echo esc_html($nr); ?></td><td><code><?php echo esc_html(kaatai_tisch_qr_adresse($nr)); ?></code></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
	<?php
}

function kaatai_tisch_qr_adresse($nr) {
	$d = kaatai_tisch_daten();
	if (!isset($d['tische'][$nr])) {
		return '';
	}
	return kaatai_tisch_url('tisch', rawurlencode($nr) . '/' . $d['tische'][$nr]['token'] . '/');
}
