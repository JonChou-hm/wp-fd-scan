<?php
/**
 * Die Service-Ansicht /service/ fuer das Tablet des Kellners.
 *
 * Anmeldung mit 4-stelliger PIN (Kahraman 06.11.2026). Zehntausend
 * Moeglichkeiten sind wenig - deshalb sperrt jede Adresse nach fuenf
 * Fehlversuchen fuer zehn Minuten, und die PINs liegen nur als Hash vor.
 * Shop-Verwaltern (manage_woocommerce) genuegt ihre WordPress-Anmeldung.
 *
 * Formulare und Links statt einer JavaScript-Anwendung: Das Testgeraet ist
 * ein iPad Air 2 mit iOS 15. Dazu kommt EIN kleines Skript in ES5 (seit #179,
 * kaatai_tisch_service_skript): Es fragt alle 15 Sekunden nach neuen
 * Bestellungen, piept und tauscht den Inhalt. Ohne JavaScript laedt die Seite
 * wie zuvor alle 20 Sekunden neu (<noscript>).
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

const KAATAI_SERVICE_COOKIE = 'kaatai_service';

/**
 * Wer ist angemeldet? Name des Kellners oder leer.
 *
 * @return string
 */
function kaatai_tisch_service_name() {
	if (current_user_can('manage_woocommerce')) {
		$u = wp_get_current_user();
		return $u->display_name ? $u->display_name : $u->user_login;
	}
	$wert  = isset($_COOKIE[KAATAI_SERVICE_COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[KAATAI_SERVICE_COOKIE])) : '';
	$teile = explode('|', $wert);
	if (3 !== count($teile) || (int) $teile[1] < time()) {
		return '';
	}
	/*
	 * Der Kellner muss noch in der Liste stehen, und zwar mit DERSELBEN PIN:
	 * Der PIN-Hash steckt in der Signatur. Wer gestrichen wird oder eine neue
	 * PIN bekommt, ist sofort draussen (Review #178).
	 */
	foreach ((array) get_option('kaatai_tisch_service', array()) as $k) {
		if (base64_encode($k['name']) === $teile[0]
			&& hash_equals(kaatai_tisch_signatur('service:' . $teile[0] . '|' . $teile[1] . '|' . $k['pin']), $teile[2])) {
			return $k['name'];
		}
	}
	return '';
}

/**
 * PIN pruefen.
 *
 * Zwei Grenzen je 10 Minuten: je Adresse 5, fuer alle zusammen 30. Die erste
 * bremst den einzelnen Rater; die zweite haelt auch, wenn jemand die Adresse
 * faelscht. Gezaehlt wird VOR dem Pruefen (kaatai_tisch_versuch, tische.php).
 *
 * Preis der zweiten Grenze: Wer im Lokal-WLAN 30 falsche PINs tippt, sperrt
 * zehn Minuten lang neue ANMELDUNGEN. Angemeldete Kellner (12 Stunden) und
 * Shop-Verwalter arbeiten weiter.
 *
 * Rueckgabe: der Kellner-Eintrag (name + pin-Hash, der Hash geht in die
 * Cookie-Signatur), '' bei falscher PIN, null bei Sperre.
 *
 * @param string $pin
 * @return array{name:string, pin:string}|string|null
 */
function kaatai_tisch_pin_pruefen($pin) {
	$versuch = kaatai_tisch_versuch(array('ip:' . WC_Geolocation::get_ip_address() => 5, 'alle' => 30));
	if (false === $versuch) {
		return null;
	}
	foreach ((array) get_option('kaatai_tisch_service', array()) as $k) {
		if (wp_check_password($pin, $k['pin'])) {
			kaatai_tisch_versuch_ok($versuch);
			return $k;
		}
	}
	return '';
}

/**
 * Die Felder der Service-Formulare (Knoepfe, Reservierung eintragen, Bon).
 * Nur diese kommen aus kaatai_tisch_post() durch.
 *
 * @return array<string,string>
 */
function kaatai_tisch_service_felder() {
	return array(
		'aktion' => 'key', 'zurueck_tisch' => 'text', 'zurueck_karte' => 'text', 'zurueck_res' => 'text',
		'tisch' => 'text', 'bestellung' => 'int', 'einmal' => 'text', 'posten' => 'int', 'platz' => 'int',
		'bezahlt' => 'text', 'ids' => 'text', 'ruf' => 'text', 'rest' => 'int', 'war_gebracht' => 'text',
		'produkt' => 'int', 'aus' => 'text', 'reservierung' => 'int', 'minuten' => 'int', 'wert' => 'key',
		'pers' => 'int', 'datum' => 'text', 'uhr' => 'text', 'res_tisch' => 'text', 'res_name' => 'text',
		'res_mail' => 'text', 'res_telefon' => 'text', 'res_anmerkung' => 'textarea',
	);
}

/**
 * Die Parameter der Service-Adresse (Ansicht, Meldungen, Reservierung eintragen).
 * Jede Adresse der Service-Ansicht traegt die Nonce `kaatai_service_ansicht`
 * (kaatai_tisch_service_adresse()); ohne sie zeigt die Seite den Lageplan.
 *
 * @return array<string,mixed>
 */
function kaatai_tisch_service_get() {
	static $get = null;
	if (null === $get) {
		$get = kaatai_tisch_get('kaatai_service_ansicht', array(
			'stand' => 'key', 'tontest' => 'key', 'tisch' => 'text', 'karte' => 'key', 'res' => 'key',
			'fehler' => 'key', 'ok' => 'key', 'neu' => 'key', 'pers' => 'int', 'datum' => 'text', 'uhr' => 'text',
		));
	}
	return $get;
}

add_action('template_redirect', function () {
	if (!get_query_var('kaatai_service')) {
		return;
	}
	$hier = kaatai_tisch_url('service');
	$post = kaatai_tisch_ist_post();
	$get  = kaatai_tisch_service_get();

	// Anmelden. Ohne gueltige Nonce bleibt die PIN ungelesen.
	$anmeldung = $post ? kaatai_tisch_post('kaatai_service_pin', array('pin' => 'text')) : null;
	if (isset($anmeldung['pin'])) {
		$kellner = kaatai_tisch_pin_pruefen(preg_replace('/\D/', '', $anmeldung['pin']));
		if (null === $kellner) {
			wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_service_ansicht', array('fehler' => 'gesperrt'), $hier));
			exit;
		}
		if ('' === $kellner) {
			wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_service_ansicht', array('fehler' => 'pin'), $hier));
			exit;
		}
		$bis  = time() + 12 * HOUR_IN_SECONDS;
		$teil = base64_encode($kellner['name']) . '|' . $bis;
		kaatai_tisch_cookie_setzen(KAATAI_SERVICE_COOKIE, $teil . '|' . kaatai_tisch_signatur('service:' . $teil . '|' . $kellner['pin']), $bis);
		wp_safe_redirect($hier);
		exit;
	}

	$kellner = kaatai_tisch_service_name();
	// PIN-Seite zu lange offen: sagen, statt still die Seite neu zu zeigen (Review PR #249).
	if ($post && '' === $kellner) {
		wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_service_ansicht', array('fehler' => 'abgelaufen'), $hier));
		exit;
	}
	if ('' === $kellner && !empty($get['stand'])) {
		wp_send_json(array('angemeldet' => false));
	}
	if ('' === $kellner) {
		kaatai_tisch_pin_seite();
	}

	/*
	 * Der leichte Stand fuer das Skript: nur die Nummern neuer Bestellungen.
	 * Die ganze Seite holt es erst, wenn sich daran etwas aendert oder eine
	 * Minute vergangen ist - sonst baute jedes Tablet alle 15 Sekunden Lageplan,
	 * Bestellungen und die ganze Speisekarte (Review #180).
	 */
	if (!empty($get['stand'])) {
		nocache_headers();
		// Mit „seit" je Meldung, der Uhr des Servers und dem Piep-Plan - die Stufen rechnet das Tablet daraus (0.8.0).
		$meldungen = kaatai_tisch_meldungen(kaatai_tisch_sitzungen());
		wp_send_json(array('angemeldet' => true, 'neu' => wp_list_pluck($meldungen, 'm'), 'meldungen' => $meldungen, 'jetzt' => time(), 'ton' => wp_create_nonce('kaatai_service_ton'), 'stand' => esc_url_raw(kaatai_tisch_get_adresse('kaatai_service_ansicht', array('stand' => '1'), $hier)), 'plan' => kaatai_tisch_piepplan()));
	}

	if ($post) {
		// Ton-Protokoll des Geraets (siehe protokoll() im Skript). Nonce im Beacon (wp.org #247), dazu nur von dieser Seite (Review #190).
		$ton = kaatai_tisch_post('kaatai_service_ton', array('tonprotokoll' => 'textarea'));
		if (isset($ton['tonprotokoll'])) {
			if ('same-origin' !== sanitize_text_field(wp_unslash($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'))) {
				status_header(403);
				exit;
			}
			kaatai_tisch_tonprotokoll_schreiben($kellner, $ton['tonprotokoll']);
			status_header(204);
			exit;
		}

		// Abmelden, Tische, Bestellungen, Speisekarte, Pause. Ohne gueltige Nonce: zurueck, nichts geaendert.
		$felder = kaatai_tisch_post('kaatai_service_aktion', kaatai_tisch_service_felder());
		if (null === $felder || empty($felder['aktion'])) {
			wp_safe_redirect($hier);
			exit;
		}
		$aktion = $felder['aktion'];
		if ('abmelden' === $aktion) {
			kaatai_tisch_cookie_setzen(KAATAI_SERVICE_COOKIE, '', time() - HOUR_IN_SECONDS);
			wp_safe_redirect($hier);
			exit;
		}
		// Bon drucken (1.4.0): Die Antwort ist die Druckseite selbst, keine Weiterleitung.
		if ('bon_drucken' === $aktion) {
			kaatai_tisch_bon_drucken_seite($kellner, $felder);
		}
		wp_safe_redirect(kaatai_tisch_service_aktion($aktion, $kellner, $felder));
		exit;
	}

	kaatai_tisch_service_seite($kellner);
});

function kaatai_tisch_pin_seite() {
	$fehler = kaatai_tisch_service_get()['fehler'] ?? '';
	$html   = '<h1>' . esc_html__('Staff', 'kaatai-table') . '</h1>';
	if ('pin' === $fehler) {
		$html .= '<p class="warnung">' . esc_html__('Wrong PIN.', 'kaatai-table') . '</p>';
	} elseif ('gesperrt' === $fehler) {
		$html .= '<p class="warnung">' . esc_html__('Too many failed attempts. Please try again in 10 minutes.', 'kaatai-table') . '</p>';
	} elseif ('abgelaufen' === $fehler) {
		$html .= '<p class="warnung">' . esc_html__('This page was open too long. Please try again.', 'kaatai-table') . '</p>';
	}
	$html .= '<form method="post" class="karte">' . wp_nonce_field('kaatai_service_pin', '_wpnonce', false, false)
		. '<label for="pin">' . esc_html__('PIN', 'kaatai-table') . '</label>'
		. '<input type="password" id="pin" name="pin" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" autofocus>'
		. '<p><button class="knopf knopf--breit" type="submit">' . esc_html__('Log in', 'kaatai-table') . '</button></p></form>';
	kaatai_tisch_seite_ausgeben(__('Staff', 'kaatai-table'), $html);
}


/**
 * Eine Zeile ins Ton-Protokoll: die letzten 300 Ereignisse, ohne Autoload.
 * Lesen: `wp eval 'echo implode("\n", get_option("kaatai_tisch_tonprotokoll", array()));'`
 */
function kaatai_tisch_tonprotokoll_schreiben($kellner, $text) {
	$ua     = sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? ''));
	$geraet = preg_match('/(iPad|iPhone|Android|Macintosh|Windows|Linux)[^;)]*(?:;[^)]*?OS ([\d_]+))?/', $ua, $m) ? $m[1] . (isset($m[2]) ? ' ' . str_replace('_', '.', $m[2]) : '') : '?';
	$liste  = (array) get_option('kaatai_tisch_tonprotokoll', array());
	$liste[] = wp_date('d.m. H:i:s') . ' ' . $kellner . ' (' . $geraet . '): ' . mb_substr(sanitize_text_field($text), 0, 200);
	update_option('kaatai_tisch_tonprotokoll', array_slice($liste, -300), false);
}

/**
 * Summe einer Bestellung als Preis-HTML.
 */
function kaatai_tisch_preis($betrag) {
	return wp_kses_post(wc_price($betrag));
}

/**
 * Adresse einer Ansicht - Lageplan, ein Tisch oder die Speisekarte.
 *
 * @param array{tisch?:string, karte?:bool} $ansicht
 * @param array<string, string>            $dazu Weitere Parameter (Meldungen).
 */
function kaatai_tisch_service_adresse($ansicht, $dazu = array()) {
	$args = array();
	if (!empty($ansicht['karte'])) {
		$args['karte'] = '1';
	} elseif (!empty($ansicht['res'])) {
		$args['res'] = '1';
	} elseif (!empty($ansicht['tisch'])) {
		$args['tisch'] = rawurlencode((string) $ansicht['tisch']);
	}
	// Mit Nonce: Die Service-Seite liest ihre Parameter nur ueber kaatai_tisch_service_get() (wp.org-Review 23.11.2026).
	return kaatai_tisch_get_adresse('kaatai_service_ansicht', array_merge($args, $dazu), kaatai_tisch_url('service'));
}

/**
 * Ein Knopf als Formular: Nonce, Aktion, die Ansicht fuer den Rueckweg.
 *
 * @param string               $aktion
 * @param array<string,string> $felder
 * @param string               $text
 * @param string               $klasse   Zusatzklasse des Knopfes.
 * @param string               $frage    Rueckfrage vor dem Absenden, leer = keine.
 */
function kaatai_tisch_service_knopf($aktion, $felder, $text, $klasse = '', $frage = '') {
	global $kaatai_tisch_ansicht;
	$breit = false !== strpos($klasse, 'knopf--breit');
	$html  = '<form method="post" style="' . ($breit ? 'display:block;margin:8px 0' : 'display:inline-block;margin:4px 4px 4px 0') . '"' . ($frage ? ' onsubmit="return confirm(\'' . esc_js($frage) . '\')"' : '') . '>'
		. wp_nonce_field('kaatai_service_aktion', '_wpnonce', false, false)
		. '<input type="hidden" name="aktion" value="' . esc_attr($aktion) . '">';
	$felder['zurueck_tisch'] = (string) ($kaatai_tisch_ansicht['tisch'] ?? '');
	$felder['zurueck_karte'] = empty($kaatai_tisch_ansicht['karte']) ? '' : '1';
	$felder['zurueck_res']   = empty($kaatai_tisch_ansicht['res']) ? '' : '1';
	// Jedes Storno-Formular traegt eine eigene Kennung: Ein Doppeltipp schickt
	// dieselbe zweimal, ein zweites Tablet eine andere (Review #180).
	if (0 === strpos($aktion, 'storno_') || in_array($aktion, array('bestaetigen', 'verwerfen', 'gebracht', 'posten_gebracht', 'pfand_plus', 'pfand_minus'), true)) {
		$felder['einmal'] = bin2hex(random_bytes(8));
	}
	foreach ($felder as $name => $wert) {
		$html .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($wert) . '">';
	}
	return $html . '<button class="knopf ' . esc_attr($klasse) . '" type="submit">' . esc_html($text) . '</button></form>';
}

/**
 * Eine Aktion ausfuehren und sagen, wohin es danach geht.
 *
 * @param string              $aktion
 * @param string              $kellner Angemeldeter Kellner - ohne geht nichts.
 * @param array<string,mixed> $post    Felder aus kaatai_tisch_post(), Nonce schon geprueft und bereinigt.
 * @return string Adresse fuer die Weiterleitung.
 */
function kaatai_tisch_service_aktion($aktion, $kellner, $post) {
	if ('' === $kellner) {
		return kaatai_tisch_url('service');
	}
	$ansicht = array(
		'tisch' => preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($post['zurueck_tisch'] ?? '')),
		'karte' => !empty($post['zurueck_karte']),
		'res'   => !empty($post['zurueck_res']),
	);
	$nr = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($post['tisch'] ?? ''));
	$d  = kaatai_tisch_daten();

	switch ($aktion) {
		case 'oeffnen':
		case 'schliessen':
			if (isset($d['tische'][$nr])) {
				if ('oeffnen' === $aktion) {
					kaatai_tisch_oeffnen($nr, $kellner);
				} else {
					kaatai_tisch_schliessen($nr);
				}
			}
			return kaatai_tisch_service_adresse(array('tisch' => $nr));

		case 'gesehen':
			$order = kaatai_tisch_aenderbare_bestellung((int) ($post['bestellung'] ?? 0));
			if ($order) {
				kaatai_tisch_als_gesehen($order, $kellner);
			}
			return kaatai_tisch_service_adresse($ansicht);

		case 'gebracht':
		case 'posten_gebracht':
		case 'platz_setzen':
		case 'pfand_plus':
		case 'pfand_minus':
			/*
			 * Gebracht - die ganze Bestellung oder ein Stueck (0.6.0). In derselben
			 * Sperre wie Storno und Bestaetigen: Ein Storno darf den Rest nicht unter
			 * dem Zaehlen aendern (Review 0.6.0). Ein Doppeltipp schickt dieselbe
			 * Formular-Kennung und zaehlt nur einmal; zwei Kellner, die je eine Cola
			 * bringen, haben zwei Formulare und zaehlen beide.
			 */
			$id     = (int) ($post['bestellung'] ?? 0);
			$einmal = preg_replace('/[^a-f0-9]/', '', (string) ($post['einmal'] ?? ''));
			if (kaatai_tisch_storno_schon($einmal)) {
				return kaatai_tisch_service_adresse($ansicht);
			}
			$gezaehlt = kaatai_tisch_in_sperre($id, function () use ($aktion, $id, $post, $kellner, $einmal) {
				if (kaatai_tisch_storno_schon($einmal)) {
					return true;
				}
				$order  = kaatai_tisch_aenderbare_bestellung($id);
				$posten = (int) ($post['posten'] ?? 0);
				if (!$order) {
					$ok = false;
				} elseif ('gebracht' === $aktion) {
					$ok = kaatai_tisch_als_gebracht($order, $kellner);
				} elseif ('posten_gebracht' === $aktion) {
					$ok = kaatai_tisch_posten_bringen($order, $posten, $kellner);
				} else {
					// Rechnung (0.7.0): Platz umsetzen, Pfand fuer eine mitgenommene Dose.
					$ok = kaatai_tisch_posten_rechnung($order, $posten, 'platz_setzen' === $aktion ? 'platz' : $aktion, (int) ($post['platz'] ?? 0));
				}
				if ($ok) {
					kaatai_tisch_storno_merken($einmal, array('bon' => false));
				}
				return $ok;
			});
			if (is_wp_error($gezaehlt)) {
				return kaatai_tisch_service_adresse($ansicht, array('fehler' => 'storno_laeuft'));
			}
			return kaatai_tisch_service_adresse($ansicht, $gezaehlt ? array() : array('fehler' => in_array($aktion, array('gebracht', 'posten_gebracht'), true) ? 'nicht_gebracht' : 'rechnung'));

		case 'platz_bezahlt':
			// Bezahlt oder zurueck - nur an einem offenen Tisch, fuer die laufende Sitzung.
			$s = kaatai_tisch_sitzung($nr);
			if ($s) {
				kaatai_tisch_platz_bezahlt($s['id'], (int) ($post['platz'] ?? -1), !empty($post['bezahlt']), $kellner);
			}
			return kaatai_tisch_service_adresse($ansicht);

		case 'alle_gesehen':
			// Nur die Bestellungen, die auf dem Tablet standen - nicht eine, die
			// seit dem letzten Nachladen dazukam und niemand gesehen hat (Review #180).
			foreach (array_filter(array_map('intval', explode(',', (string) ($post['ids'] ?? '')))) as $id) {
				$order = kaatai_tisch_aenderbare_bestellung($id);
				if ($order) {
					kaatai_tisch_als_gesehen($order, $kellner);
				}
			}
			return kaatai_tisch_service_adresse($ansicht);

		case 'ruf_erledigt':
			// Nur den Ruf, den der Kellner sah - ein „Zahlen bitte", das danach kam, bleibt stehen (Review #182).
			kaatai_tisch_ruf_erledigt($nr, (string) ($post['ruf'] ?? ''));
			return kaatai_tisch_service_adresse($ansicht);

		case 'neuer_code':
			kaatai_tisch_neuer_code($nr);
			return kaatai_tisch_service_adresse(array('tisch' => $nr));

		case 'bestaetigen':
		case 'verwerfen':
		case 'storno_position':
		case 'storno_bestellung':
			/*
			 * Eine Aenderung je Bestellung zur Zeit: Zwei gleichzeitige Tipps lasen
			 * sonst beide „noch 1 Stueck" und erstatteten es zweimal (Review #180),
			 * oder bestaetigten zweimal und die Kueche bekam zwei Bons, oder einer
			 * verwarf, was der andere eben bestaetigt hatte (Review #182).
			 * Erst in der Sperre wird die Bestellung frisch gelesen.
			 */
			$id     = (int) ($post['bestellung'] ?? 0);
			$posten = 'storno_position' === $aktion ? (int) ($post['posten'] ?? 0) : 0;
			$verwerfen = 'verwerfen' === $aktion;
			$rest   = isset($post['rest']) ? (int) $post['rest'] : null;
			$einmal = preg_replace('/[^a-f0-9]/', '', (string) ($post['einmal'] ?? ''));
			// Schon erledigt - von genau diesem Formular (zweiter Tipp)? Dann dieselbe Antwort.
			$ergebnis = kaatai_tisch_storno_schon($einmal);
			if (!$ergebnis) {
				$sperre = 'kaatai_tisch_sperre_storno_' . $id;
				// Der zweite Tipp wartet auf den ersten (hoechstens 5 s) statt zu scheitern.
				for ($i = 0; $i < 25 && !kaatai_tisch_sperre_nehmen($sperre, 30); $i++) {
					usleep(200000);
				}
				if (25 === $i) {
					$ergebnis = kaatai_tisch_storno_schon($einmal);
					if (!$ergebnis) {
						return kaatai_tisch_service_adresse($ansicht, array('fehler' => 'storno_laeuft'));
					}
				} else {
					$ergebnis = kaatai_tisch_storno_schon($einmal);
					if (!$ergebnis) {
						$order    = kaatai_tisch_aenderbare_bestellung($id);
						$ergebnis = !$order ? new WP_Error('weg', '') : kaatai_tisch_service_bestellung_aendern($aktion, $order, $posten, $kellner, $rest, !empty($post['war_gebracht']));
						if (!is_wp_error($ergebnis)) {
							kaatai_tisch_storno_merken($einmal, $ergebnis);
						}
					}
					kaatai_tisch_zeile_loeschen($sperre);
				}
			}
			if (is_wp_error($ergebnis)) {
				$codes = array('kueche' => 'schon_kueche', 'pause' => 'bestaetigen_pause', 'aus' => 'bestaetigen_aus');
				return kaatai_tisch_service_adresse($ansicht, array('fehler' => $codes[$ergebnis->get_error_code()] ?? 'storno'));
			}
			if ('bestaetigen' === $aktion) {
				return kaatai_tisch_service_adresse($ansicht, array('ok' => 'bestaetigt'));
			}
			// Verworfen wird nur, was die Kueche nie gesehen hat - da gibt es keinen Bon zurueckzunehmen.
			return kaatai_tisch_service_adresse($ansicht, array('ok' => $verwerfen ? 'verworfen' : ($ergebnis['bon'] ? 'storno' : 'storno_ohne_bon')));

		case 'gericht':
			kaatai_tisch_gericht_schalten((int) ($post['produkt'] ?? 0), !empty($post['aus']));
			return kaatai_tisch_service_adresse(array('karte' => true)) . '#gericht-' . (int) ($post['produkt'] ?? 0);

		case 'res_storno':
			$id = (int) ($post['reservierung'] ?? 0);
			$ok = kaatai_tisch_res_stornieren($id, $kellner);
			// Ohne Mail-Adresse (vom Service eingetragen) bekommt der Gast nichts - die Meldung sagt es dann auch nicht (1.2.0).
			$r  = $ok ? kaatai_tisch_res_lesen($id) : null;
			return kaatai_tisch_service_adresse($ansicht, $ok ? array('ok' => $r && is_email($r['mail']) ? 'res_storno' : 'res_storno_ohne_mail') : array('fehler' => 'res_storno'));

		case 'res_anlegen':
			$id = kaatai_tisch_service_res_anlegen($post, $kellner);
			if (is_wp_error($id)) {
				// Zurueck in den Schritt 3 - das Skript laesst die Eingaben stehen (data-eingabe).
				return kaatai_tisch_service_adresse(array('res' => true), array(
					'neu'    => '1',
					'pers'   => (string) (int) ($post['pers'] ?? 0),
					'datum'  => sanitize_text_field((string) ($post['datum'] ?? '')),
					'uhr'    => sanitize_text_field((string) ($post['uhr'] ?? '')),
					'fehler' => 'res_neu_' . $id->get_error_code(),
				)) . '#eintragen';
			}
			return kaatai_tisch_service_adresse(array('res' => true), array('ok' => 'res_neu')) . '#reservierung-' . (int) $id;

		case 'web_annehmen':
		case 'web_ablehnen':
			$ok = kaatai_tisch_web_antworten((int) ($post['bestellung'] ?? 0), 'web_annehmen' === $aktion ? 'angenommen' : 'abgelehnt', (int) ($post['minuten'] ?? 0), $kellner);
			return kaatai_tisch_service_adresse($ansicht, $ok ? array('ok' => $aktion) : array('fehler' => 'web_antwort'));

		case 'res_anwesenheit':
			$wert = 'nicht' === ($post['wert'] ?? '') ? 'nicht' : 'da';
			$ok   = kaatai_tisch_res_anwesenheit((int) ($post['reservierung'] ?? 0), $wert, $kellner);
			return kaatai_tisch_service_adresse($ansicht, $ok ? array('ok' => 'res_' . $wert) : array('fehler' => 'res_anwesenheit'));

		case 'pause':
			kaatai_tisch_pause_setzen((int) ($post['minuten'] ?? 0));
			return kaatai_tisch_service_adresse($ansicht);
	}
	return kaatai_tisch_service_adresse($ansicht);
}

/**
 * Die eigentliche Aenderung - aufgerufen in der Sperre, mit frisch gelesener Bestellung.
 *
 * @return array{bon:bool}|WP_Error
 */
function kaatai_tisch_service_bestellung_aendern($aktion, $order, $posten, $kellner, $rest, $war_gebracht = false) {
	$wartet = (bool) $order->get_meta('_kaatai_wartet');
	if ('bestaetigen' === $aktion) {
		/*
		 * Was die Gaeste am Tablet absenden, kommt in die Kueche erst jetzt -
		 * also gelten Pause und „heute aus" auch erst jetzt (Review #182).
		 */
		if ($wartet && '' !== kaatai_tisch_pause_text()) {
			return new WP_Error('pause', '');
		}
		if ($wartet) {
			$aus = array();
			foreach ($order->get_items() as $p) {
				if (kaatai_tisch_rest($order, $p) > 0 && kaatai_tisch_ist_aus($p->get_product())) {
					$aus[] = $p->get_name();
				}
			}
			if ($aus) {
				return new WP_Error('aus', implode(', ', $aus));
			}
		}
		// Schon bestaetigt (zweiter Tipp, anderes Tablet): Sie ist in der Kueche - das stimmt.
		if ($wartet) {
			$order->delete_meta_data('_kaatai_wartet');
			$order->update_meta_data('_kaatai_gesehen', time() . '|' . $kellner);
			$order->save();
			// Vom Gaeste-Tablet: erst jetzt geht es in die Kueche (Kuechenbon bei on-hold -> processing).
			/* translators: %s: Kellner. */
			$order->update_status('processing', sprintf(__('Confirmed by staff (%s) – sent to the kitchen.', 'kaatai-table'), $kellner));
			// „Neue Bestellung" an den Betrieb: erst jetzt, wo es eine ist (betrieb.php).
			$mails = WC()->mailer()->get_emails();
			if (isset($mails['WC_Email_New_Order'])) {
				$mails['WC_Email_New_Order']->trigger($order->get_id(), wc_get_order($order->get_id()));
			}
		}
		return array('bon' => true);
	}
	if ('verwerfen' === $aktion) {
		// Verwerfen nur, was die Kueche nie gesehen hat. Sonst ist es ein Storno.
		return $wartet ? kaatai_tisch_storno_bestellung($order, $kellner) : new WP_Error('kueche', '');
	}
	if ($wartet) {
		return new WP_Error('wartet', '');
	}
	if (!$posten) {
		return kaatai_tisch_storno_bestellung($order, $kellner);
	}
	// Reklamation: Ein schon GEBRACHTES Stueck geht zurueck - dann zaehlt es nicht mehr als gebracht (Review 0.6.0).
	$vorher       = kaatai_tisch_posten_stand($order)[(int) $posten]['gebracht'] ?? 0;
	$ergebnis     = kaatai_tisch_storno_position($order, $posten, $kellner, $rest);
	if ($war_gebracht && $vorher > 0 && !is_wp_error($ergebnis)) {
		$frisch = wc_get_order($order->get_id());
		if ($frisch) {
			kaatai_tisch_posten_gebracht_zurueck($frisch, $posten, $vorher);
		}
	}
	return $ergebnis;
}

/**
 * Erzeugt einen Piepton als WAV (drei kurze Toene, 880 Hz) - ohne Datei.
 * Bits und Abtastrate waehlbar, damit die Ton-Testseite Formate vergleichen kann.
 */
function kaatai_tisch_wav_js() {
	return <<<'JS'
function kaataiWav(bits, rate, stille) {
	// `stille`: Sekunden Ruhe VOR dem Piep - fuer den Dauerlauf der Kellner-Ansicht.
	stille = stille || 0;
	var n = Math.floor(rate * (stille + 0.9)), by = bits / 8, b = new Uint8Array(44 + n * by), i, t, v, s = '';
	function str(o, x) { for (var k = 0; k < x.length; k++) { b[o + k] = x.charCodeAt(k); } }
	function u32(o, w) { b[o] = w & 255; b[o + 1] = (w >> 8) & 255; b[o + 2] = (w >> 16) & 255; b[o + 3] = (w >>> 24) & 255; }
	str(0, 'RIFF'); u32(4, 36 + n * by); str(8, 'WAVEfmt '); u32(16, 16); b[20] = 1; b[22] = 1; u32(24, rate); u32(28, rate * by); b[32] = by; b[34] = bits; str(36, 'data'); u32(40, n * by);
	for (i = 0; i < n; i++) {
		t = i / rate - stille;
		v = t >= 0 && (t % 0.3) < 0.16 ? Math.sin(2 * Math.PI * 880 * t) * 0.7 : 0;
		if (bits === 8) { b[44 + i] = 128 + Math.round(v * 127); }
		else { v = Math.round(v * 32767); if (v < 0) { v += 65536; } b[44 + i * 2] = v & 255; b[45 + i * 2] = (v >> 8) & 255; }
	}
	// In Stuecken statt Byte fuer Byte - auf einem schwachen Tablet spuerbar schneller (Review #185).
	for (i = 0; i < b.length; i += 8192) { s += String.fromCharCode.apply(null, b.subarray(i, i + 8192)); }
	return 'data:audio/wav;base64,' + window.btoa(s);
}
JS;
}

/**
 * Ton-Testseite: Das Geraet zeigt selbst, was beim Abspielen passiert.
 * Kahramans iPad blieb stumm, obwohl der Rahmen blinkte (08.11.2026) - statt
 * zu raten, misst das Tablet hier Format, Freigabe und Fehlermeldung.
 */
function kaatai_tisch_service_tontest() {
	$knopf = function ($id, $text) {
		return '<p><button type="button" class="knopf knopf--breit" id="' . esc_attr($id) . '">' . esc_html($text) . '</button></p>';
	};
	$html = '<h1>' . esc_html__('Test sound', 'kaatai-table') . '</h1>'
		. '<p class="leise">' . esc_html__('Tap each button once and listen. Below you\'ll see what the device reports. No notifications arrive during the test – tap “Back” when you\'re done.', 'kaatai-table') . '</p>'
		. '<div class="karte">' . $knopf('t1', __('1 · Beep (WAV 16-bit)', 'kaatai-table')) . $knopf('t2', __('2 · Beep (WAV 8-bit, old version)', 'kaatai-table')) . $knopf('t3', __('3 · Beep (Web Audio)', 'kaatai-table'))
		. $knopf('t4', __('4 · Old version: beep after 5 and 15 seconds, no tap', 'kaatai-table'))
		. $knopf('t5', __('5 · New version (continuous): beep after 5 and 15 seconds, no tap', 'kaatai-table')) . '</div>'
		. '<div class="karte"><pre id="log" style="white-space:pre-wrap;font-size:14px;margin:0"></pre></div>'
		. '<p><a class="knopf knopf--hell" href="' . esc_url(kaatai_tisch_url('service')) . '">' . esc_html__('Back', 'kaatai-table') . '</a></p>';
	$fuss = kaatai_tisch_wav_js() . <<<'JS'
(function () {
	var log = document.getElementById('log');
	function z(t) { log.textContent += new Date().toTimeString().slice(0, 8) + '  ' + t + '\n'; }
	var a = document.createElement('audio');
	z('Gerät: ' + navigator.userAgent);
	z('WAV abspielbar: "' + a.canPlayType('audio/wav') + '"  MP3: "' + a.canPlayType('audio/mpeg') + '"');
	z('Web Audio: ' + (window.AudioContext ? 'AudioContext' : (window.webkitAudioContext ? 'webkitAudioContext' : 'fehlt')));
	function element(bits, rate, name) {
		var e = new Audio(kaataiWav(bits, rate));
		e.addEventListener('error', function () { z(name + ': Fehler beim Laden, Code ' + (e.error ? e.error.code : '?')); });
		// „bis zum Ende gespielt" heisst: Das Geraet hat die Datei wirklich abgespielt. Ob man es hoert, entscheidet die Lautstaerke.
		e.addEventListener('ended', function () { z(name + ': bis zum Ende gespielt'); });
		return e;
	}
	function spielen(e, name) {
		var p;
		e.muted = false;
		e.currentTime = 0;
		try { p = e.play(); } catch (x) { z(name + ': Ausnahme ' + x.name); return; }
		if (p && p.then) { p.then(function () { z(name + ': gestartet'); })['catch'](function (x) { z(name + ': abgelehnt – ' + x.name + ' ' + (x.message || '')); }); }
		else { z(name + ': play() ohne Rückmeldung (altes Safari)'); }
	}
	var e16 = element(16, 22050, '1 (16 Bit)'), e8 = element(8, 8000, '2 (8 Bit)'), eb = element(16, 22050, '4 (Betrieb)');
	document.getElementById('t1').onclick = function () { spielen(e16, '1 (16 Bit)'); };
	document.getElementById('t2').onclick = function () { spielen(e8, '2 (8 Bit)'); };
	var ctx = null;
	document.getElementById('t3').onclick = function () {
		var A = window.AudioContext || window.webkitAudioContext, o, g, i, start;
		if (!A) { z('3: Web Audio fehlt'); return; }
		try { if (!ctx) { ctx = new A(); } } catch (x) { z('3: AudioContext abgelehnt – ' + x.name); return; }
		start = function () {
			// Dieselben drei Toene wie im Betrieb (piepWebAudio).
			for (i = 0; i < 3; i++) {
				o = ctx.createOscillator(); g = ctx.createGain(); o.frequency.value = 880; g.gain.value = 0.4;
				o.connect(g); g.connect(ctx.destination); o.start(ctx.currentTime + i * 0.3); o.stop(ctx.currentTime + i * 0.3 + 0.18);
			}
			z('3 (Web Audio): gespielt, Zustand ' + ctx.state + ' – bei Lautlos-Schalter bleibt es auf iOS still');
		};
		if (ctx.resume) { var r = ctx.resume(); if (r && r.then) { r.then(start)['catch'](function (x) { z('3: resume abgelehnt – ' + x.name); }); return; } }
		start();
	};
	/*
	 * 4 ist der Weg der Kellner-Ansicht: beim Tippen still freigeben (muted
	 * abspielen), dann aus einem Zeitgeber hoerbar - ohne Tipp, wie wenn eine
	 * Bestellung beim Nachladen ankommt.
	 */
	document.getElementById('t4').onclick = function () {
		var p;
		eb.muted = true;
		try { p = eb.play(); } catch (x) { z('4: Freigabe – Ausnahme ' + x.name); return; }
		var weiter = function () {
			eb.pause(); eb.currentTime = 0; eb.muted = false;
			z('4: still freigegeben – Piep nach 5 und nach 15 Sekunden, bitte nichts antippen');
			// Zweimal: Im Betrieb scheiterte der ZWEITE Piep (Kahraman 08.11.2026).
			window.setTimeout(function () { spielen(eb, '4 (erster Piep)'); }, 5000);
			window.setTimeout(function () { spielen(eb, '4 (zweiter Piep)'); }, 15000);
		};
		if (p && p.then) { p.then(weiter)['catch'](function (x) { z('4: Freigabe abgelehnt – ' + x.name); }); } else { weiter(); }
	};
	/*
	 * 5 ist der Weg seit 0.5.0: Das Element laeuft nach dem Tipp dauerhaft
	 * (Stille in der Schleife) und springt zum Piepen nur an die Stelle mit dem
	 * Piep. Es endet nie, iOS hat keinen Anlass, die Freigabe zurueckzunehmen.
	 */
	var STILLE = 8, ed = null, piepAb = 0;
	document.getElementById('t5').onclick = function () {
		var p;
		if (!ed) {
			ed = new Audio(kaataiWav(16, 22050, STILLE));
			ed.loop = true;
			ed.addEventListener('timeupdate', function () { if (ed.currentTime > 1 && ed.currentTime < STILLE && Date.now() - piepAb > 3000) { ed.currentTime = 0.2; } });
			ed.addEventListener('pause', function () { z('5: angehalten (vom Gerät)'); });
		}
		ed.muted = false;
		ed.currentTime = 0.2;
		try { p = ed.play(); } catch (x) { z('5: Ausnahme ' + x.name); return; }
		var weiter = function () {
			z('5: läuft still – Piep nach 5 und nach 15 Sekunden, bitte nichts antippen');
			[5000, 15000].forEach(function (ms, i) {
				window.setTimeout(function () {
					piepAb = Date.now(); ed.currentTime = STILLE;
					z('5: ' + (i ? 'zweiter' : 'erster') + ' Piep – Element ' + (ed.paused ? 'ANGEHALTEN, kein Ton' : 'läuft'));
				}, ms);
			});
		};
		if (p && p.then) { p.then(weiter)['catch'](function (x) { z('5: abgelehnt – ' + x.name); }); } else { weiter(); }
	};
})();
JS;
	kaatai_tisch_seite_ausgeben(__('Test sound', 'kaatai-table'), $html, 0, $fuss);
}

function kaatai_tisch_service_seite($kellner) {
	global $kaatai_tisch_ansicht;
	// Die Testseite braucht weder Tische noch Sitzungen (Review #185).
	$get = kaatai_tisch_service_get();
	if (!empty($get['tontest'])) {
		kaatai_tisch_service_tontest();
		return;
	}
	$d         = kaatai_tisch_daten();
	$sitzungen = kaatai_tisch_sitzungen();
	$gewaehlt  = isset($get['tisch']) ? preg_replace('/[^0-9A-Za-z_-]/', '', (string) $get['tisch']) : '';
	$karte     = !empty($get['karte']);
	$res       = !$karte && !empty($get['res']);
	$kaatai_tisch_ansicht = array('tisch' => $gewaehlt, 'karte' => $karte, 'res' => $res);

	/*
	 * DIE LEISTE (0.7.3, Kahraman 10.11.2026): immer dieselben Knoepfe, oben
	 * angeheftet. Bis 0.7.2 stand je Ansicht nur der Weg zur anderen da -
	 * „Lageplan" und „Speisekarte heute" verschwanden abwechselnd. Die aktive
	 * Ansicht ist dunkel. Der Ton ist kein Schalter mehr („Ton aus" - Zustand
	 * oder Handlung?): Er ist immer an, die Leiste ZEIGT, ob er bereit ist, und
	 * „Probe-Piep" ist die einzige Handlung. Abmelden und die Ton-Testseite
	 * stehen unter „Mehr …".
	 */
	$reiter = function ($text, $ansicht, $aktiv) {
		return '<a class="knopf' . ($aktiv ? '' : ' knopf--hell') . '" style="margin:4px 4px 4px 0"' . ($aktiv ? ' aria-current="page"' : '')
			. ' href="' . esc_url(kaatai_tisch_service_adresse($ansicht)) . '">' . esc_html($text) . '</a>';
	};
	// Ab Stufe 2 blinkt die Zeile einer liegengebliebenen Meldung (0.8.0, setzt das Skript).
	kaatai_tisch_css_dazu('[data-stufe]{animation:kaatai-mahnen 1s steps(1) infinite}@keyframes kaatai-mahnen{50%{background:#ffd9a8;outline:4px solid #d9822b}}');
	$html = '<nav id="kaatai-leiste" style="position:sticky;top:0;z-index:50;background:#f4f2ee;margin:-20px -16px 0;padding:6px 16px;border-bottom:1px solid #ddd6cc;display:flex;align-items:center;gap:4px;flex-wrap:wrap">'
		. $reiter(__('Floor plan', 'kaatai-table'), array(), !$karte && !$res)
		. $reiter(__('Reservations', 'kaatai-table'), array('res' => true), $res)
		. $reiter(__('Today\'s menu', 'kaatai-table'), array('karte' => true), $karte)
		. '<span style="flex:1"></span>'
		// Ohne Skript (oder bei einem Skriptfehler) bleibt „gesperrt" stehen - nie ein leeres Feld.
		. '<span id="kaatai-ton-zustand" role="status" data-bereit="0" style="font-size:16px;font-weight:700;padding:8px 12px;border-radius:8px;margin:4px 4px 4px 0;background:#f8dddd;color:#a32020">' . esc_html__('🔕 Sound blocked – tap anywhere once', 'kaatai-table') . '</span>'
		. '<button type="button" id="kaatai-ton" class="knopf knopf--hell" style="margin:4px 0">' . esc_html__('Test beep', 'kaatai-table') . '</button>'
		. '</nav>'
		. '<h1 style="margin-top:16px">' . esc_html__('Staff', 'kaatai-table') . ' <span class="leise" style="font-size:18px;font-weight:400">· ' . esc_html($kellner) . '</span></h1>'
		. '<p class="leise" style="margin:0;font-size:14px"><span id="kaatai-ton-status"></span> <span id="kaatai-nachladen"></span></p>';

	$res_fehler = array(
		'res_neu_zeit'     => __('Not saved – this time is no longer available. Please pick another one.', 'kaatai-table'),
		'res_neu_name'     => __('Not saved – please enter the guest\'s name.', 'kaatai-table'),
		'res_neu_mail'     => __('Not saved – the email address isn\'t valid. Correct it or leave it empty.', 'kaatai-table'),
		'res_neu_telefon'  => __('Not saved – the phone number isn\'t valid. Correct it or leave it empty.', 'kaatai-table'),
		'res_neu_vergeben' => __('Not saved – this table was just booked for this time. Please pick another table.', 'kaatai-table'),
		'res_neu_laeuft'   => __('The reservation is being saved – please check the list.', 'kaatai-table'),
	);
	if (isset($get['ok']) && 'web_annehmen' === $get['ok']) {
		$html .= '<p class="hinweis" data-ok="web_annehmen">' . esc_html__('Accepted. The guest got an email with the time.', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'web_ablehnen' === $get['ok']) {
		$html .= '<p class="hinweis" data-ok="web_ablehnen">' . esc_html__('Declined and canceled. The guest got an email. If it was paid online, refund it in WooCommerce.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'web_antwort' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not changed – the order was already answered (another tablet?).', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'res_neu' === $get['ok']) {
		$html .= '<p class="hinweis" data-ok="res_neu">' . esc_html__('Reservation saved. If you entered an email, the guest got a confirmation.', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'res_da' === $get['ok']) {
		$html .= '<p class="hinweis">' . esc_html__('Marked as arrived.', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'res_nicht' === $get['ok']) {
		$html .= '<p class="hinweis">' . esc_html__('Marked as no-show. The table is available again.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'res_anwesenheit' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not changed – the reservation was already marked or canceled (another tablet?).', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && isset($res_fehler[(string) $get['fehler']])) {
		$html .= '<p class="warnung" data-fehler="' . esc_attr((string) $get['fehler']) . '">' . esc_html($res_fehler[(string) $get['fehler']]) . '</p>';
	} elseif (isset($get['ok']) && 'res_storno_ohne_mail' === $get['ok']) {
		$html .= '<p class="hinweis">' . esc_html__('Reservation canceled. The table is available again. No email was sent (no address saved) – please let the guest know if needed.', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'res_storno' === $get['ok']) {
		$html .= '<p class="hinweis">' . esc_html__('Reservation canceled. The guest got an email and the table is available again.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'res_storno' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not canceled – the reservation was already canceled (by the guest or another tablet).', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'storno' === $get['ok']) {
		$html .= '<p class="hinweis">' . esc_html__('Voided. The kitchen got a void ticket.', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'verworfen' === $get['ok']) {
		$html .= '<p class="hinweis">' . esc_html__('Discarded. Nothing was sent to the kitchen.', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'bestaetigt' === $get['ok']) {
		$html .= '<p class="hinweis">' . esc_html__('Confirmed – the order is in the kitchen.', 'kaatai-table') . '</p>';
	} elseif (isset($get['ok']) && 'storno_ohne_bon' === $get['ok']) {
		$html .= '<p class="warnung"><strong>' . esc_html__('Voided – but without a void ticket. Please let the kitchen know yourself.', 'kaatai-table') . '</strong></p>';
	} elseif (isset($get['fehler']) && 'storno' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not voided – the order was changed in the meantime (another tablet?) or the table is closed. Please check below.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'bestaetigen_pause' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not sent to the kitchen – the kitchen is paused. Tap “Resume orders” first, then confirm.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'bestaetigen_aus' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not sent to the kitchen – a dish is sold out today. Please sort it out with the guests and discard.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'schon_kueche' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not discarded – the order was confirmed in the meantime and is in the kitchen. Void it below if needed.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'nicht_gebracht' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not counted – the dish has already been fully served or voided (another tablet?). Please check below.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'rechnung' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('Not changed – the order was changed in the meantime (another tablet?). Please check below.', 'kaatai-table') . '</p>';
	} elseif (isset($get['fehler']) && 'storno_laeuft' === $get['fehler']) {
		$html .= '<p class="warnung">' . esc_html__('The void is still processing. Please check below before you tap again.', 'kaatai-table') . '</p>';
	}

	// Einmal je Seite: Listen oben und Lageplan brauchen dieselben (Review #180).
	$neu    = kaatai_tisch_neue_bestellungen($sitzungen);
	$wartet = kaatai_tisch_wartende($sitzungen);
	$rufe   = kaatai_tisch_rufe($sitzungen);
	$meldungen = kaatai_tisch_meldungen($sitzungen, $neu, $wartet, $rufe);
	$html  .= '<div id="kaatai-stand" data-neu="' . esc_attr(implode(',', wp_list_pluck($meldungen, 'm'))) . '" data-meldungen="' . esc_attr(wp_json_encode($meldungen)) . '" data-jetzt="' . time() . '" hidden></div>';
	$html  .= kaatai_tisch_service_pause();
	$html  .= kaatai_tisch_service_web();
	$html  .= kaatai_tisch_service_offen($neu, $wartet, $rufe);
	$html  .= kaatai_tisch_service_rufe($rufe);
	$html  .= kaatai_tisch_service_wartet($wartet);
	$html  .= kaatai_tisch_service_neu($neu);
	$html  .= kaatai_tisch_service_hinweise($sitzungen);

	if ($karte) {
		$html .= kaatai_tisch_service_karte();
	} elseif ($res) {
		$html .= kaatai_tisch_service_reservierungen();
	} elseif (!$d['tische']) {
		$html .= '<p class="warnung">' . esc_html__('No tables set up yet (WooCommerce → KaaTai Table → Settings).', 'kaatai-table') . '</p>';
	} else {
		if (!kaatai_tisch_funktion_an('am_tisch')) {
			$html .= '<p class="warnung" data-am-tisch-aus>' . esc_html__('Order at the table is off (WooCommerce → KaaTai Table): guests can\'t order via QR code right now.', 'kaatai-table') . '</p>';
		}
		$html .= kaatai_tisch_service_lageplan($d, $sitzungen, $gewaehlt, array_merge($neu, $wartet), $rufe);
		if ('' !== $gewaehlt && isset($d['tische'][$gewaehlt])) {
			$html .= kaatai_tisch_service_tisch($gewaehlt, $sitzungen[$gewaehlt] ?? null);
		}
	}

	$html .= kaatai_tisch_service_mehr($kellner);
	// Ohne JavaScript laedt die Seite wie bisher alle 20 Sekunden neu.
	$html .= '<noscript><meta http-equiv="refresh" content="20"></noscript>';
	kaatai_tisch_seite_ausgeben(__('Staff', 'kaatai-table'), $html, 0, kaatai_tisch_service_skript());
}

/** Die Pausenleiste: laeuft eine Pause, gross und rot; sonst drei kleine Knoepfe. */
function kaatai_tisch_service_pause() {
	$bis = kaatai_tisch_pause_bis();
	if ($bis) {
		$wann = KAATAI_TISCH_PAUSE_OFFEN === $bis ? __('until further notice', 'kaatai-table') : sprintf(/* translators: %s: time. */ __('until %s', 'kaatai-table'), wp_date('H:i', $bis));
		return '<div class="warnung" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin:12px 0"><strong style="font-size:19px">'
			. esc_html(sprintf(/* translators: %s: until when, e.g. until 18:30. */ __('Kitchen paused %s – tables and web shop aren\'t taking orders.', 'kaatai-table'), $wann)) . '</strong>'
			. kaatai_tisch_service_knopf('pause', array('minuten' => '0'), __('Resume orders', 'kaatai-table'), 'knopf--gruen') . '</div>';
	}
	return '';
}

/**
 * „Mehr": Seltenes, das kein Kellner versehentlich treffen soll - zugeklappt
 * am Ende der Seite (Kahraman 09.11.2026: „Küche pausieren" gehoert nicht
 * dauerhaft nach oben). Eine laufende Pause steht weiter gross oben.
 */
function kaatai_tisch_service_mehr($kellner) {
	$frage = __('Pause the kitchen? Tables and web shop will stop taking orders.', 'kaatai-table');
	return '<details id="kaatai-mehr" class="karte" style="margin-top:24px"><summary style="cursor:pointer;font-weight:600">' . esc_html__('More …', 'kaatai-table') . '</summary>'
		. (kaatai_tisch_pause_bis() ? '' : '<p style="margin:12px 0 4px">' . esc_html__('Pause the kitchen – tables and web shop will stop taking orders:', 'kaatai-table') . '</p>'
			. kaatai_tisch_service_knopf('pause', array('minuten' => '15'), __('15 min', 'kaatai-table'), 'knopf--hell', $frage)
			. kaatai_tisch_service_knopf('pause', array('minuten' => '30'), __('30 min', 'kaatai-table'), 'knopf--hell', $frage)
			. kaatai_tisch_service_knopf('pause', array('minuten' => '-1'), __('until further notice', 'kaatai-table'), 'knopf--hell', $frage))
		// Die Testseite laedt neu: Danach braucht der Ton hier wieder einen Tipp.
		. '<p style="margin:16px 0 4px"><a href="' . esc_url(kaatai_tisch_get_adresse('kaatai_service_ansicht', array('tontest' => '1'), kaatai_tisch_url('service'))) . '">' . esc_html__('Sound test page (troubleshooting)', 'kaatai-table') . '</a></p>'
		. '<div style="margin:16px 0 4px">' . kaatai_tisch_service_knopf('abmelden', array(), sprintf(/* translators: %s: staff member name. */ __('Log out %s', 'kaatai-table'), $kellner), 'knopf--hell') . '</div>'
		. '</details>';
}

/**
 * WARUM BLINKT ES? Solange etwas offen ist, pulsiert der orange Rahmen. Diese
 * Zeile sagt, was - und wie es aufhoert (Kahraman 09.11.2026: „blinkt so vor
 * sich hin, wie bekomme ich das aus?").
 */
function kaatai_tisch_service_offen($neu, $wartet, $rufe) {
	$teile = array();
	foreach ($rufe as $nr => $r) {
		/* translators: %s: Tischnummer. */
		$teile[] = sprintf('zahlen' === $r['art'] ? __('Table %s wants to pay', 'kaatai-table') : __('Table %s is calling', 'kaatai-table'), $nr) . ' → ' . __('“Done”', 'kaatai-table');
	}
	foreach ($wartet as $o) {
		/* translators: %s: Bestellnummer. */
		$teile[] = sprintf(__('#%s waiting (guest tablet)', 'kaatai-table'), $o->get_order_number()) . ' → ' . __('“Send to kitchen” or “Discard”', 'kaatai-table');
	}
	if ($neu) {
		/* translators: %d: Anzahl. */
		$teile[] = sprintf(_n('%d new order', '%d new orders', count($neu), 'kaatai-table'), count($neu)) . ' → ' . __('“Seen” or “served”', 'kaatai-table');
	}
	if (!$teile) {
		return '';
	}
	return '<p data-offen-grund style="margin:8px 0;padding:8px 12px;border-left:6px solid #d9822b;background:#fff4e8"><strong>' . esc_html__('The frame flashes until this is done:', 'kaatai-table') . '</strong> ' . esc_html(implode(' · ', $teile)) . '</p>';
}

/**
 * Neue Bestellungen oben, bis jemand „Gesehen" oder „gebracht" tippt (bis 0.8.1 hiess der Knopf „Übernommen").
 * (`#kaatai-stand` mit allen Marken fuer das Skript setzt kaatai_tisch_service_seite.)
 */
function kaatai_tisch_service_neu($neu) {
	$ids  = array_map(function ($o) {
		return $o->get_id();
	}, $neu);
	$html = '';
	if (!$neu) {
		return $html;
	}
	$html .= '<div class="karte" style="border:3px solid #d9822b;background:#fff4e8"><h2 style="margin-top:0">'
		. esc_html(sprintf(/* translators: %d: number of new orders. */ _n('%d new order', '%d new orders', count($neu), 'kaatai-table'), count($neu))) . '</h2><table>';
	foreach ($neu as $o) {
		$nr    = (string) $o->get_meta('_kaatai_tisch');
		$teile = array();
		foreach (kaatai_tisch_kuechenbon_positionen($o) as $p) {
			$teile[] = $p['menge'] . '× ' . $p['name'];
		}
		$wer   = trim($o->get_billing_first_name());
		$html .= '<tr data-marke="n' . esc_attr($o->get_id()) . '"><td><a href="' . esc_url(kaatai_tisch_service_adresse(array('tisch' => $nr))) . '" style="font-size:20px;font-weight:700;color:#1b1b1b">'
			. esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr)) . '</a><br><span class="leise">#' . esc_html($o->get_order_number()) . ' · '
			. esc_html(wp_date('H:i', $o->get_date_created()->getTimestamp())) . ($wer ? ' · ' . esc_html($wer) : '') . '</span></td>'
			. '<td class="optionen" style="color:#1b1b1b">' . esc_html(implode(', ', $teile)) . '</td>'
			. '<td class="zahl">' . kaatai_tisch_bon_knopf($o) . kaatai_tisch_service_knopf('gesehen', array('bestellung' => (string) $o->get_id()), __('Seen', 'kaatai-table'), 'knopf--gruen') . '</td></tr>';
	}
	$html .= '</table>';
	if (count($neu) > 1) {
		$html .= kaatai_tisch_service_knopf('alle_gesehen', array('ids' => implode(',', $ids)), __('All seen', 'kaatai-table'), 'knopf--hell');
	}
	return $html . '</div>';
}

/** „An die Küche" und „Verwerfen" fuer eine Bestellung vom Gaeste-Tablet. */
function kaatai_tisch_service_wartet_knoepfe($o) {
	return kaatai_tisch_service_knopf('bestaetigen', array('bestellung' => (string) $o->get_id()), __('To kitchen', 'kaatai-table'), 'knopf--gruen')
		. kaatai_tisch_service_knopf('verwerfen', array('bestellung' => (string) $o->get_id()), __('Discard', 'kaatai-table'), 'knopf--hell', sprintf(/* translators: %s: order number. */ __('Discard order #%s? The kitchen won\'t get it.', 'kaatai-table'), $o->get_order_number()));
}

/** Gaeste rufen: ganz oben, blau, mit „Erledigt". */
function kaatai_tisch_service_rufe($rufe) {
	if (!$rufe) {
		return '';
	}
	$html = '<div class="karte" style="border:3px solid #2456b8;background:#eaf0fb"><table>';
	foreach ($rufe as $nr => $r) {
		$html .= '<tr data-marke="' . esc_attr(kaatai_tisch_ruf_marke($nr, $r)) . '"><td><a href="' . esc_url(kaatai_tisch_service_adresse(array('tisch' => $nr))) . '" style="font-size:22px;font-weight:700;color:#1b1b1b">' . esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr)) . '</a></td>'
			. '<td style="font-size:20px;font-weight:700;color:#2456b8">' . esc_html('zahlen' === $r['art'] ? __('wants to pay', 'kaatai-table') : __('is calling the server', 'kaatai-table')) . '<br><span class="leise" style="font-weight:400">'
			. esc_html(sprintf(/* translators: %s: time. */ __('since %s', 'kaatai-table'), wp_date('H:i', $r['zeit']))) . '</span></td>'
			. '<td class="zahl">' . kaatai_tisch_service_knopf('ruf_erledigt', array('tisch' => (string) $nr, 'ruf' => $r['schluessel']), __('Done', 'kaatai-table'), 'knopf--gruen') . '</td></tr>';
	}
	return $html . '</table></div>';
}

/** Bestellungen vom Gaeste-Tablet, die auf den Kellner warten. */
function kaatai_tisch_service_wartet($wartet) {
	if (!$wartet) {
		return '';
	}
	$html = '<div class="karte" style="border:3px solid #2456b8;background:#f4f7fd"><h2 style="margin-top:0">'
		. esc_html(sprintf(/* translators: %d: number of orders. */ _n('%d order from the guest tablet is waiting', '%d orders from the guest tablet are waiting', count($wartet), 'kaatai-table'), count($wartet))) . '</h2>';
	foreach ($wartet as $o) {
		$nr    = (string) $o->get_meta('_kaatai_tisch');
		$teile = array();
		foreach (kaatai_tisch_kuechenbon_positionen($o) as $p) {
			$z = $p['menge'] . '× ' . $p['name'];
			foreach ($p['optionen'] as $opt) {
				$z .= ' (' . ($opt[0] ? $opt[0] . ': ' . $opt[1] : $opt[1]) . ')';
			}
			$teile[] = $z;
		}
		$wer   = trim($o->get_billing_first_name());
		$html .= '<div data-wartet="' . esc_attr($o->get_order_number()) . '" data-marke="w' . esc_attr($o->get_id()) . '" style="border-top:1px solid #d5dcea;padding:8px 0"><a href="' . esc_url(kaatai_tisch_service_adresse(array('tisch' => $nr))) . '" style="font-size:20px;font-weight:700;color:#1b1b1b">'
			. esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr)) . '</a> <span class="leise">#' . esc_html($o->get_order_number()) . ' · ' . esc_html(wp_date('H:i', $o->get_date_created()->getTimestamp())) . ($wer ? ' · ' . esc_html($wer) : '') . '</span>'
			. '<div class="optionen" style="color:#1b1b1b;margin:4px 0">' . esc_html(implode(', ', $teile)) . '</div>'
			. kaatai_tisch_service_wartet_knoepfe($o) . '</div>';
	}
	return $html . '</div>';
}

/**
 * Tische, an denen seit drei Stunden nichts bestellt wurde - meist bezahlt
 * und nicht geschlossen. Offen gelassen, koennte ein Handy von dort weiter
 * bestellen (Kahraman 07.11.2026, #181).
 */
function kaatai_tisch_service_hinweise($sitzungen) {
	$lang = array();
	foreach (kaatai_tisch_zuletzt_alle($sitzungen) as $nr => $zuletzt) {
		if ($zuletzt < time() - 3 * HOUR_IN_SECONDS) {
			$lang[] = '<a href="' . esc_url(kaatai_tisch_service_adresse(array('tisch' => $nr))) . '">' . esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr)) . '</a>';
		}
	}
	return $lang ? '<p class="warnung">' . esc_html__('No orders for 3 hrs – already settled? Then please close:', 'kaatai-table') . ' ' . implode(', ', $lang) . '</p>' : '';
}

/** Lageplan mit Tischen als Knoepfe; ohne Bild eine Kachelreihe. */
function kaatai_tisch_service_lageplan($d, $sitzungen, $gewaehlt, $neu, $rufe) {
	$wartet = array();
	foreach ($neu as $o) {
		$wartet[(string) $o->get_meta('_kaatai_tisch')] = true;
	}
	$knoepfe = '';
	$res     = kaatai_tisch_res_demnaechst();
	foreach ($d['tische'] as $nr => $t) {
		$nr     = (string) $nr;
		$farbe  = isset($rufe[$nr]) ? '#2456b8' : (isset($wartet[$nr]) ? '#d9822b' : (isset($sitzungen[$nr]) ? '#1f7a4d' : '#8a837a'));
		$rahmen = ($nr === $gewaehlt) ? 'outline:4px solid #1b1b1b;' : '';
		// Auf dem Plan als Tischform nach Plaetzen (1.2.0), ohne Plan als Knopf wie bisher.
		$lage   = $d['lageplan'] ? 'position:absolute;left:' . (float) $t['x'] . '%;top:' . (float) $t['y'] . '%;transform:translate(-50%,-50%);' . kaatai_tisch_form_css($t['plaetze']) . 'padding:2px;line-height:1.1;' : 'display:inline-block;margin:4px;min-width:52px;padding:12px 10px;';
		$knoepfe .= '<a href="' . esc_url(kaatai_tisch_service_adresse(array('tisch' => $nr))) . '" style="' . $lage . $rahmen . 'border-radius:10px;background:' . $farbe . ';color:#fff;font-weight:700;font-size:20px;text-align:center;text-decoration:none">'
			. esc_html($nr) . (isset($rufe[$nr]) ? ' !' : (isset($wartet[$nr]) ? ' ●' : ''))
			// Reserviert: laeuft oder beginnt in den naechsten 2 Std. (0.10.0).
			. (isset($res[$nr]) ? '<span data-res-marke style="display:block;font-size:13px;font-weight:600">R ' . esc_html(wp_date('H:i', $res[$nr]['beginn'])) . '</span>' : '') . '</a>';
	}
	$html = $d['lageplan']
		? '<div style="position:relative;margin:12px 0"><img src="' . esc_url($d['lageplan']) . '" alt="" style="display:block;width:100%;height:auto;border-radius:12px">' . $knoepfe . '</div>'
		: '<div class="karte">' . $knoepfe . '</div>';
	// Kurz: Was neu kommt, erscheint von selbst - das muss niemand lesen (Kahraman 18.11.2026).
	return $html . '<p class="leise">' . esc_html__('Blue = calling · orange = new · green = open · gray = closed · R = reserved', 'kaatai-table') . '</p>';
}

/**
 * Je Position: Platz umsetzen und Pfand fuer eine mitgenommene Dose (0.7.0).
 */
function kaatai_tisch_service_posten_rechnung($o, $posten, $nr, $rest) {
	global $kaatai_tisch_ansicht;
	$platz = kaatai_tisch_posten_platz($posten);
	$html  = '<form method="post" style="display:inline-flex;gap:4px;align-items:center;margin:4px 4px 4px 0">'
		. wp_nonce_field('kaatai_service_aktion', '_wpnonce', false, false)
		. '<input type="hidden" name="aktion" value="platz_setzen"><input type="hidden" name="bestellung" value="' . (int) $o->get_id() . '">'
		. '<input type="hidden" name="posten" value="' . (int) $posten->get_id() . '"><input type="hidden" name="zurueck_tisch" value="' . esc_attr((string) ($kaatai_tisch_ansicht['tisch'] ?? '')) . '">'
		. '<input type="hidden" name="zurueck_karte" value="' . (empty($kaatai_tisch_ansicht['karte']) ? '' : '1') . '">'
		. '<select name="platz" aria-label="' . esc_attr__('Seat', 'kaatai-table') . '" onchange="this.form.requestSubmit?this.form.requestSubmit():this.form.submit()" style="min-height:40px;font-size:16px">'
		. kaatai_tisch_platz_optionen($nr, $platz);
	$html .= '</select><noscript><button class="knopf knopf--hell" type="submit">OK</button></noscript></form>';
	$pfand = (float) $posten->get_meta('_kaatai_pfand');
	if ($pfand > 0) {
		$mit = min($rest, (int) $posten->get_meta('_kaatai_pfand_mit'));
		$f   = array('bestellung' => (string) $o->get_id(), 'posten' => (string) $posten->get_id());
		/* translators: %s: Pfandbetrag. */
		$html .= ($mit < $rest ? kaatai_tisch_service_knopf('pfand_plus', $f, sprintf(__('+ Deposit %s (taken away)', 'kaatai-table'), wp_strip_all_tags(wc_price($pfand))), 'knopf--hell') : '')
			/* translators: %d: Anzahl. */
			. ($mit > 0 ? '<span class="leise" data-pfand-mit="' . (int) $mit . '">' . esc_html(sprintf(__('Deposit: %d×', 'kaatai-table'), $mit)) . '</span> ' . kaatai_tisch_service_knopf('pfand_minus', $f, __('− Deposit', 'kaatai-table'), 'knopf--hell') : '');
	}
	return $html;
}

/** Ein Tisch: freigeben, oder Bestellungen mit Storno und Summe. */
function kaatai_tisch_service_tisch($nr, $sitzung) {
	$html = '<div class="karte"><h2 style="margin-top:0">' . esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr))
		// Seit wann und von wem - in der Kopfzeile statt einer eigenen Zeile (Kahraman 18.11.2026: weniger, was nicht gebraucht wird).
		. ($sitzung ? ' <span class="leise" style="font-size:16px;font-weight:400">· ' . esc_html(sprintf(/* translators: 1: time, 2: staff member name. */ __('open since %1$s (%2$s)', 'kaatai-table'), wp_date('H:i', $sitzung['seit']), $sitzung['von'])) . '</span>' : '')
		. '</h2>' . kaatai_tisch_service_res_hinweis($nr);
	if (!$sitzung) {
		return $html . '<p class="leise">' . esc_html__('Closed – guests can\'t order yet.', 'kaatai-table') . '</p>'
			. kaatai_tisch_service_knopf('oeffnen', array('tisch' => $nr), __('Open table', 'kaatai-table'), 'knopf--gruen knopf--breit') . '</div>';
	}

	// Der Tischcode fuer Gaeste mit eigenem Handy - gross, zum Vorlesen am Tisch.
	$gesperrt = kaatai_tisch_code_fehler($sitzung['id']) >= 10;
	$html    .= '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;background:#f4f2ee;border-radius:10px;padding:10px 14px;margin:8px 0">'
		. '<div><span class="leise">' . esc_html__('Table code for guests\' phones', 'kaatai-table') . '</span><br><strong data-tischcode style="font-size:34px;letter-spacing:6px">' . esc_html($sitzung['code'] ?? '') . '</strong>'
		. ($gesperrt ? '<br><span style="color:#a32020;font-weight:600">' . esc_html__('Locked after too many failed attempts – please hand out a new code.', 'kaatai-table') . '</span>' : '') . '</div>'
		. kaatai_tisch_service_knopf('neuer_code', array('tisch' => $nr), __('New code', 'kaatai-table'), $gesperrt ? 'knopf--rot' : 'knopf--hell')
		. '</div>';

	$bestellungen = kaatai_tisch_bestellungen($sitzung['id']);
	$summe        = 0.0;
	if (!$bestellungen) {
		$html .= '<p>' . esc_html__('No orders yet.', 'kaatai-table') . '</p>';
	}
	foreach ($bestellungen as $o) {
		// Teilerstattungen (Storno einzelner Positionen) abziehen: Kassiert wird, was noch offen ist.
		$betrag = (float) $o->get_total() - (float) $o->get_total_refunded();
		$wartet = (bool) $o->get_meta('_kaatai_wartet');
		// Was der Kellner noch nicht bestaetigt hat, ist nicht bestellt - und nicht in der Summe.
		$summe += $wartet ? 0.0 : $betrag;
		$wer    = trim($o->get_billing_first_name());
		$neu    = !$wartet && !$o->get_meta('_kaatai_gesehen');
		// Stand je Posten EINMAL rechnen - jede Rest-Abfrage geht durch alle Erstattungen (Review 0.6.0).
		$stand_o  = kaatai_tisch_posten_stand($o);
		$gebracht = kaatai_tisch_gebracht_um($o, $stand_o);
		// Schon etwas gebracht, aber nicht alles: „Rest gebracht“ statt „Alles gebracht“.
		$teil     = !$gebracht && !$wartet && array_sum(array_column($stand_o, 'gebracht')) > 0;
		$html  .= '<div data-bestellung="' . esc_attr($o->get_order_number()) . '" style="border-top:2px solid #e7e2da;padding:10px 0;' . ($neu ? 'background:#fff4e8;' : '') . '">'
			. '<div style="display:flex;justify-content:space-between;gap:8px"><strong>#' . esc_html($o->get_order_number()) . ($neu ? ' <span style="color:#d9822b">' . esc_html__('NEW', 'kaatai-table') . '</span>' : '') . ($wartet ? ' <span style="color:#2456b8">' . esc_html__('WAITING (guest tablet)', 'kaatai-table') . '</span>' : '') . '</strong>'
			. '<span class="leise">' . esc_html(wp_date('H:i', $o->get_date_created()->getTimestamp())) . ($wer ? ' · ' . esc_html($wer) : '') . '</span>'
			. '<strong data-betrag>' . kaatai_tisch_preis($betrag) . '</strong></div><table>';
		foreach (kaatai_tisch_kuechenbon_positionen($o) as $p) {
			$posten = $o->get_items()[$p['id']] ?? null;
			$st     = $stand_o[(int) $p['id']] ?? array('rest' => 0, 'gebracht' => 0, 'offen' => 0);
			$rest   = $st['rest'];
			$weg    = $p['menge'] - $rest;
			$text   = $rest . '× ' . trim($p['nummer'] . ' ' . $p['name']);
			// Der Platz („für den Tisch") steht in der Auswahl daneben - nicht noch einmal als Zeile.
			$optionen = $p['optionen'];
			if ($posten && '' !== (string) $posten->get_meta('_kaatai_platz') && $rest && !$wartet) {
				array_shift($optionen);
			}
			foreach ($optionen as $opt) {
				$text .= "\n   " . ($opt[0] ? $opt[0] . ': ' . $opt[1] : $opt[1]);
			}
			$gebr   = $st['gebracht'];
			$offen  = $st['offen'];
			// Je Gericht: was schon am Tisch ist, was noch fehlt (0.6.0).
			$stand  = $wartet || !$rest ? ''
				: ($offen
					/* translators: 1: gebracht, 2: bestellt. */
					? '<br><span data-posten-offen="' . (int) $offen . '" style="color:#b35c00;font-weight:600">' . esc_html($gebr ? sprintf(__('%1$d of %2$d served', 'kaatai-table'), $gebr, $rest) : __('not served yet', 'kaatai-table')) . '</span>'
					: '<br><span data-posten-offen="0" style="color:#2f7d32;font-weight:600">✓ ' . esc_html__('served', 'kaatai-table') . '</span>');
			// Text volle Breite, Knoepfe darunter in einer umbrechenden Reihe - nebeneinander
			// drueckten sie den Namen in eine schmale Spalte und liefen ueber den Rand (Tablet-Test 11.11.).
			$html .= '<tr data-posten="' . (int) $p['id'] . '"><td><div class="optionen" style="white-space:pre-line;color:' . ($rest ? '#1b1b1b' : '#8a837a;text-decoration:line-through') . '">' . esc_html($text)
				. ($weg ? '<br><span style="color:#a32020">' . esc_html(sprintf(/* translators: %d: number of voided items. */ __('%d voided', 'kaatai-table'), $weg)) . '</span>' : '') . $stand . '</div><div data-posten-knoepfe style="display:flex;flex-wrap:wrap;align-items:center;gap:0 4px">'
				. ($offen && !$wartet ? kaatai_tisch_service_knopf('posten_gebracht', array('bestellung' => (string) $o->get_id(), 'posten' => (string) $p['id']), __('1 served', 'kaatai-table'), 'knopf--gruen') : '')
				. ($rest && !$wartet ? kaatai_tisch_service_knopf('storno_position', array('bestellung' => (string) $o->get_id(), 'posten' => (string) $p['id'], 'rest' => (string) $rest), $gebr && $offen ? __('Void 1 pending', 'kaatai-table') : __('Void 1', 'kaatai-table'), 'knopf--hell', sprintf(/* translators: %s: product name. */ __('Void 1× %s?', 'kaatai-table'), $p['name'])) : '')
				// Reklamation: Ein schon gebrachtes geht zurueck, das fehlende bleibt offen (Review 0.6.0).
				. ($gebr && $offen && !$wartet ? kaatai_tisch_service_knopf('storno_position', array('bestellung' => (string) $o->get_id(), 'posten' => (string) $p['id'], 'rest' => (string) $rest, 'war_gebracht' => '1'), __('Void 1 served', 'kaatai-table'), 'knopf--hell', sprintf(/* translators: %s: product name. */ __('Return 1× %s that was already at the table?', 'kaatai-table'), $p['name'])) : '')
				. ($rest && !$wartet && $posten ? kaatai_tisch_service_posten_rechnung($o, $posten, $nr, $rest) : '')
				. '</div></td></tr>';
		}
		$html .= '</table>'
			. ($wartet ? kaatai_tisch_service_wartet_knoepfe($o) : kaatai_tisch_bon_knopf($o))
			. ($neu ? kaatai_tisch_service_knopf('gesehen', array('bestellung' => (string) $o->get_id()), __('Seen', 'kaatai-table'), 'knopf--gruen') : '')
			. ($wartet ? '' : ($gebracht
				/* translators: %s: Uhrzeit. */
				? '<span data-gebracht style="display:inline-block;margin:4px 4px 4px 0;color:#2f7d32;font-weight:600">✓ ' . esc_html(sprintf(__('fully served %s', 'kaatai-table'), wp_date('H:i', $gebracht))) . '</span> '
				: kaatai_tisch_service_knopf('gebracht', array('bestellung' => (string) $o->get_id()), $teil ? __('Rest served', 'kaatai-table') : __('All served', 'kaatai-table'), 'knopf--gruen')))
			. ($wartet ? '' : kaatai_tisch_service_knopf('storno_bestellung', array('bestellung' => (string) $o->get_id()), __('Void order', 'kaatai-table'), 'knopf--hell', sprintf(/* translators: %s: order number. */ __('Void the entire order #%s?', 'kaatai-table'), $o->get_order_number())))
			. '</div>';
	}
	if ($bestellungen) {
		$html .= '<table><tr><th>' . esc_html__('Table total', 'kaatai-table') . '</th><th class="zahl" style="font-size:22px" data-summe>' . kaatai_tisch_preis($summe) . '</th></tr></table>';
		// Rechnung je Platz (0.7.0): Vorschau fuer die Kasse, mit „bezahlt" je Platz.
		$rechnung = kaatai_tisch_rechnung($sitzung['id'], $bestellungen);
		if ($rechnung['plaetze']) {
			// Hinter einem Knopf (Kahraman 18.11.2026): nur, wenn der Kellner sie braucht. Bleibt beim Nachladen offen (details mit id).
			$html .= '<details class="karte" id="rechnung" style="background:#faf8f4"><summary class="knopf knopf--hell" style="list-style:none">' . esc_html__('Show bill per seat', 'kaatai-table') . '</summary><div style="margin-top:12px">'
				. kaatai_tisch_rechnung_html($rechnung, null, function ($platz, $b) use ($nr) {
					return kaatai_tisch_service_knopf('platz_bezahlt', array('tisch' => $nr, 'platz' => (string) $platz, 'bezahlt' => $b['bezahlt'] ? '' : '1'),
						$b['bezahlt'] ? __('Not paid after all', 'kaatai-table') : sprintf(/* translators: %s: seat name. */ __('%s paid', 'kaatai-table'), kaatai_tisch_platz_text($platz)), $b['bezahlt'] ? 'knopf--hell' : 'knopf--gruen');
				})
				. '</div></details>';
		}
	}
	return $html . kaatai_tisch_service_knopf('schliessen', array('tisch' => $nr), __('Close table (settled)', 'kaatai-table'), 'knopf--rot knopf--breit', sprintf(/* translators: %s: table number. */ __('Close table %s? No more orders can be placed there afterward.', 'kaatai-table'), $nr))
		. '</div>';
}

/**
 * Die Speisekarte des Tages: jedes Gericht mit „Heute aus" / „Wieder an".
 * Ausgeschaltete stehen oben, damit der Abend auf einen Blick zu sehen ist.
 */
function kaatai_tisch_service_karte() {
	$produkte = wc_get_products(array(
		'status'  => 'publish',
		'type'    => array('simple', 'variable'),
		'limit'   => -1,
		'orderby' => 'title',
		'order'   => 'ASC',
	));
	$aus     = array();
	$gruppen = array();
	foreach ($produkte as $p) {
		if (kaatai_tisch_ist_aus($p)) {
			$aus[] = $p;
			continue;
		}
		$kats  = get_the_terms($p->get_id(), 'product_cat');
		$name  = is_array($kats) && $kats ? kaatai_tisch_kuechenbon_text($kats[0]->name) : __('Uncategorized', 'kaatai-table');
		$gruppen[$name][] = $p;
	}
	ksort($gruppen, SORT_NATURAL | SORT_FLAG_CASE);

	// Ohne mbstring kein mb_strtolower, und WordPress bringt keinen Ersatz mit.
	$klein = function_exists('mb_strtolower') ? 'mb_strtolower' : 'strtolower';
	$zeile = function ($p, $ist_aus) use ($klein) {
		return '<tr id="gericht-' . (int) $p->get_id() . '" data-name="' . esc_attr($klein(kaatai_tisch_kuechenbon_text($p->get_name() . ' ' . $p->get_sku()))) . '"><td>'
			. ($p->get_sku() ? '<span class="leise">' . esc_html($p->get_sku()) . '</span> ' : '') . '<strong' . ($ist_aus ? ' style="color:#a32020"' : '') . '>' . esc_html(kaatai_tisch_kuechenbon_text($p->get_name())) . '</strong>'
			. ($ist_aus ? '<br><span style="color:#a32020">' . esc_html__('sold out today – back on automatically tomorrow', 'kaatai-table') . '</span>' : '')
			. '</td><td class="zahl">'
			. ($ist_aus
				? kaatai_tisch_service_knopf('gericht', array('produkt' => (string) $p->get_id(), 'aus' => ''), __('Back on', 'kaatai-table'), 'knopf--gruen')
				: kaatai_tisch_service_knopf('gericht', array('produkt' => (string) $p->get_id(), 'aus' => '1'), __('Sold out today', 'kaatai-table'), 'knopf--hell'))
			. '</td></tr>';
	};

	$html = '<div class="karte"><h2 style="margin-top:0">' . esc_html__('Today\'s menu', 'kaatai-table') . '</h2>'
		. '<p class="leise">' . esc_html__('“Sold out today” applies to table, delivery and pickup and ends automatically at midnight.', 'kaatai-table') . '</p>'
		. '<label for="kaatai-suche">' . esc_html__('Search', 'kaatai-table') . '</label><input type="text" id="kaatai-suche" autocomplete="off">';
	if ($aus) {
		$html .= '<h2>' . esc_html(sprintf(/* translators: %d: number of dishes sold out today. */ __('Sold out today (%d)', 'kaatai-table'), count($aus))) . '</h2><table>';
		foreach ($aus as $p) {
			$html .= $zeile($p, true);
		}
		$html .= '</table>';
	}
	foreach ($gruppen as $name => $liste) {
		$html .= '<h2>' . esc_html($name) . '</h2><table>';
		foreach ($liste as $p) {
			$html .= $zeile($p, false);
		}
		$html .= '</table>';
	}
	return $html . '</div>';
}

/**
 * Nachladen, Ton und Suche - in ES5, fuer Safari 15 auf dem iPad Air 2.
 *
 * Statt die Seite neu zu laden, fragt das Skript alle 15 Sekunden den Stand
 * (`/service/?stand=1`, nur Nummern) und tauscht bei Bedarf nur <main>. Der Grund ist der Ton: iOS spielt nur ab, nachdem auf
 * DIESER Seite einmal getippt wurde. Ein Neuladen verliert diese Freigabe,
 * und die neue Bestellung kaeme stumm an. Das Skript steht deshalb ausserhalb
 * von <main> und ueberlebt den Tausch.
 *
 * Gepiept wird immer; getauscht nicht, solange jemand tippt, scrollt oder
 * sucht, und nie auf der Speisekarte.
 */
function kaatai_tisch_service_skript() {
	// „gestartet", nicht „gehoert": Ob es hoerbar war (Lautstaerke!), weiss nur, wer daneben steht (Review #185).
	$gespielt  = esc_js(__('Sound started', 'kaatai-table'));
	$tippen    = esc_js(__('Sound not active yet – please tap the screen once', 'kaatai-table'));
	$service_pfad = esc_js(wp_parse_url(kaatai_tisch_url('service'), PHP_URL_PATH));
	$aktualisiert   = esc_js(__('updated', 'kaatai-table'));
	$tauschfehler   = esc_js(__('Page reload failed:', 'kaatai-table'));
	$skriptfehler   = esc_js(__('Script error:', 'kaatai-table'));
	$zeile          = esc_js(__('Line', 'kaatai-table'));
	$ohnefetch      = esc_js(__('no fetch – page reloads every 20 s', 'kaatai-table'));
	$nachladefehler = esc_js(__('Reload failed:', 'kaatai-table'));
	$blockiert = esc_js(__('Sound blocked:', 'kaatai-table'));
	$wav       = kaatai_tisch_wav_js();
	$bereit   = esc_js(__('🔔 Sound ready', 'kaatai-table'));
	$gesperrt = esc_js(__('🔕 Sound blocked – tap anywhere once', 'kaatai-table'));
	$ohne     = esc_js(__('🔕 New items arrived without sound – tap once', 'kaatai-table'));
	// Als JSON-String, nicht esc_js(): esc_js macht aus dem & zwischen stand und _wpnonce ein &amp; (gemessen 23.11.2026, Abnahme 9e).
	$stand = wp_json_encode(esc_url_raw(kaatai_tisch_get_adresse('kaatai_service_ansicht', array('stand' => '1'), kaatai_tisch_url('service'))));
	$plan   = wp_json_encode(kaatai_tisch_piepplan());
	$muster = wp_json_encode(array_map(function ($a) {
		return $a[1];
	}, kaatai_tisch_piep_arten()));
	$protokoll_url = esc_js(kaatai_tisch_url('service'));
	$ton_nonce     = esc_js(wp_create_nonce('kaatai_service_ton'));
	// Nowdoc plus strtr() instead of an interpolating heredoc (Plugin Check: Heredoc.NotAllowed). Every value is escaped above.
	$js = <<<'JS'
/*
 * Skriptfehler sichtbar machen: Auf Kahramans iPad kam ein Ruf erst nach
 * manuellem Neuladen an (08.11.2026), im Chromium lief alles. Ohne Fehler-
 * konsole am Tablet zeigt diese Zeile, was dort schiefgeht.
 */
// Ein Skriptfehler bleibt stehen, bis die Seite neu geladen wird - eine
// spaeter erfolgreiche Abfrage ueberschreibt ihn nicht (Review #186).
window.kaataiSkriptfehler = '';
window.addEventListener('error', function (e) {
	window.kaataiSkriptfehler = '· {$skriptfehler} ' + (e.message || '?') + ' ({$zeile} ' + (e.lineno || '?') + ')';
	if (window.kaataiZeigen) { window.kaataiZeigen(); }
	else { var el = document.getElementById('kaatai-nachladen'); if (el) { el.textContent = window.kaataiSkriptfehler; el.style.color = '#a32020'; } }
});
{$wav}
(function () {
	/*
	 * DER TON IST IMMER AN (0.7.3, Kahraman 10.11.2026: „der Ton muss default
	 * immer an sein"). Bis 0.7.2 merkte sich das Geraet „Ton aus" - am 10.11.
	 * lud das iPad die Seite damit, und der Ruf um 13:34 kam stumm an. Es gibt
	 * keinen Schalter mehr - und keine Variable, die einen vortaeuscht.
	 */
	var ctx = null, suchwert = '', zuletztBeruehrt = 0, runde = 0, ausstehend = false, fehler = 0;
	try { window.localStorage.removeItem('kaatai_ton'); } catch (e) {}
	/*
	 * WEB AUDIO IST SEIT 0.7.4 DER HAUPTWEG. Das Protokoll vom 10.11.2026
	 * (22:41 Ruf, 22:43 zweite Bestellung) zeigt: Der Sprung im <audio>-Element
	 * an die Piep-Stelle wird auf dem iPad ohne Tipp oft nie ausgefuehrt (kein
	 * `seeked`) - der Piep bleibt aus. Derselbe klemmende Sprung, nur zurueck,
	 * war am 09.11. das Dauerpiepen. Web Audio springt nicht: Ein einmal im Tipp
	 * gestarteter Klang spielt Toene, wann das Skript will. Auf der Testseite
	 * hat das iPad ihn einwandfrei gespielt (Kahraman 08.11.2026).
	 *
	 * Gegen den Lautlos-Modus, der Web Audio auf iOS stumm schaltet: die
	 * Audio-Sitzung auf „playback" (Safari ab 16.4, das iPad hat 17.7).
	 * Das Element laeuft weiter als Rueckfall, wenn der Klang nicht laeuft.
	 */
	function klang() {
		var A = window.AudioContext || window.webkitAudioContext;
		if (!A) { return null; }
		if (!ctx) {
			try { if (navigator.audioSession) { navigator.audioSession.type = 'playback'; } } catch (e) {}
			try { ctx = new A(); } catch (e) { return null; }
			if (ctx.addEventListener) { ctx.addEventListener('statechange', function () { protokoll('Web Audio: ' + ctx.state); statusZeigen(); }); }
		}
		if (ctx.state !== 'running' && ctx.resume) {
			try { var r = ctx.resume(); if (r && r.then) { r.then(statusZeigen)['catch'](function (e) { protokoll('Web Audio wecken abgelehnt: ' + (e && e.name)); }); } } catch (e) { protokoll('Web Audio wecken: Ausnahme ' + e.name); }
		}
		return ctx;
	}
	/*
	 * Nur mit Audio-Sitzung: Ohne sie schaltet der Lautlos-Modus Web Audio stumm,
	 * waehrend der Klang „running" meldet - dann bleibt es beim Element (Review #199).
	 */
	function klangBereit() { return !!ctx && ctx.state === 'running' && !!navigator.audioSession; }
	/*
	 * DAS <audio>-ELEMENT (bis 0.7.3 der einzige Weg, seit 0.7.4 Rueckfall):
	 * iOS schaltet Web Audio OHNE Audio-Sitzung stumm, sobald das Geraet auf
	 * lautlos steht - im ersten iPad-Test (08.11.2026, noch ohne
	 * `audioSession`) blieb es still. Ein Audio-Element spielt wie ein Video
	 * auch dann. Der Piepton wird hier als WAV erzeugt (drei kurze
	 * Toene, 880 Hz), es gibt keine Datei dazu.
	 *
	 * iOS laesst ein Element erst von selbst spielen, nachdem es einmal in
	 * einem Tipp gespielt hat. Der erste Tipp nach dem Laden gibt es still
	 * frei, „Probe-Piep" spielt hoerbar im Tipp. Ein laufender Piep wird
	 * dabei nie angehalten (Review #183).
	 */
	var audio = null, entsperrt = false, entsperrtLaeuft = false, blinkZeit = null, pulsZeit = null, rahmen = null, verpasst = false, eigenesScrollen = false;
	// „verpasst" uebersteht ein Neuladen, wie der Hinweis selbst (Review #187).
	try { verpasst = window.localStorage.getItem('kaatai_ton_verpasst') === '1'; } catch (e) {}
	function verpasstSetzen(v) { verpasst = v; try { window.localStorage.setItem('kaatai_ton_verpasst', v ? '1' : '0'); } catch (e) {} }
	// 16 Bit, 22 kHz: das gaengige WAV. Die erste Fassung (8 Bit, 8 kHz) blieb auf dem iPad stumm (08.11.2026).
	/*
	 * DAUERLAUF (seit 0.5.0). Bis 0.4.9 spielte das Element jeden Piep und
	 * hielt dann an. Der erste Piep kam, der zweite meldete „Ton gesperrt"
	 * (Kahraman 08.11.2026, mehrfach) - iOS nimmt die Freigabe offenbar zurueck,
	 * sobald ein Element zu Ende gespielt hat; die Testseite hatte nur EINEN
	 * Piep ohne Tippen geprueft. Jetzt laeuft das Element nach dem ersten Tipp
	 * ohne Ende: acht Sekunden Stille in der Schleife, dahinter der Piep. Zum
	 * Piepen springt es an dessen Stelle; sonst springt es vor dem Piep zurueck
	 * an den Anfang der Stille. Es endet nie und haelt nie an.
	 */
	var STILLE = 8, piepAb = 0, eigenesAnhalten = false, piepSprung = false;
	function wav() { return kaataiWav(16, 22050, STILLE); }
	function laeuft() { return !!audio && !audio.paused; }
	var ungewolltZuletzt = 0, sprungVersuche = 0;
	function zurueck() {
		if (!audio) { return; }
		/*
		 * Kahraman 09.11.2026: „alle paar Sekunden ein Piepen". Erreicht der
		 * Dauerlauf den Piep, ohne dass jemand ihn wollte, hat das Zurueckspringen
		 * nicht gewirkt - das steht jetzt im Protokoll (hoechstens alle 30 s).
		 */
		if (audio.currentTime >= STILLE && !audio.muted && Date.now() - piepAb > 3000 && Date.now() - ungewolltZuletzt > 30000) {
			ungewolltZuletzt = Date.now();
			protokoll('ungewollter Piep bei ' + audio.currentTime.toFixed(1) + ' s, Spruenge bisher ' + sprungVersuche);
		}
		// Schon ab einer Sekunde zurueck: sieben Sekunden Abstand zum Piep, falls das Skript einmal stockt (Review #190).
		if (audio.currentTime > 1 && audio.currentTime < STILLE && Date.now() - piepAb > 3000) { sprungVersuche++; audio.currentTime = 0.2; }
	}
	function element() {
		if (!audio) {
			audio = new Audio(wav());
			audio.preload = 'auto';
			audio.loop = true;
			audio.addEventListener('timeupdate', zurueck);
			// Das pause-Ereignis kommt erst NACH anhalten() an - die Markierung nimmt es selbst zurueck (Review #190).
			audio.addEventListener('pause', function () { if (eigenesAnhalten) { eigenesAnhalten = false; return; } entsperrt = false; protokoll('Element vom Gerät angehalten'); statusZeigen(); });
			// Wie lange der Sprung zum Piep dauert - steht im Protokoll, statt geschaetzt zu werden.
			audio.addEventListener('seeked', function () { if (piepSprung && audio.currentTime >= STILLE - 0.1) { piepSprung = false; protokoll('Piep hörbar ab ' + audio.currentTime.toFixed(2) + ' s, Sprung ' + (Date.now() - piepAb) + ' ms'); } });
			window.setInterval(zurueck, 1000);
		}
		return audio;
	}
	function anhalten() { if (laeuft()) { eigenesAnhalten = true; audio.pause(); } entsperrt = false; statusZeigen(); }
	function entsperren() {
		if (laeuft() || entsperrtLaeuft) { return; }
		var a = element(), p;
		entsperrtLaeuft = true;
		// Der Dauerlauf laeuft STUMM - hoerbar ist er nur fuer die eine Sekunde eines gewollten Pieps (0.7.2).
		a.muted = true;
		a.currentTime = 0.2;
		try { p = a.play(); } catch (x) { entsperrtLaeuft = false; protokoll('Freigabe: Ausnahme ' + x.name); return; }
		var fertig = function () {
			entsperrt = true; entsperrtLaeuft = false;
			protokoll('freigegeben, Dauerlauf an');
			statusZeigen();
			/*
			 * Ein Piep, den iOS vorhin verweigert hat, kommt jetzt (gemessen
			 * 08.11.2026: NotAllowedError). Der rote Hinweis geht damit weg.
			 */
			if (verpasst) {
				verpasstSetzen(false);
				piep();
			}
		};
		if (p && p.then) { p.then(fertig)['catch'](function (e) { entsperrtLaeuft = false; protokoll('Freigabe abgelehnt: ' + (e && e.name)); }); } else { fertig(); }
	}
	// n Toene: das Muster der Art (Bestellung 1, Ruf 2, Zahlen 3 - 0.8.0). Ohne Angabe drei, wie der Probe-Piep.
	function piepWebAudio(n) {
		var c = klang(), i, o, g;
		// Nie in einen schlafenden Klang planen: Die Toene stauten sich und kaemen beim Wecken alle auf einmal (Review #199).
		if (!c || c.state !== 'running') { return; }
		for (i = 0; i < (n || 3); i++) {
			o = c.createOscillator(); g = c.createGain();
			o.frequency.value = 880; g.gain.value = 0.4;
			o.connect(g); g.connect(c.destination);
			o.start(c.currentTime + i * 0.3); o.stop(c.currentTime + i * 0.3 + 0.18);
		}
	}
	// Was beim letzten Piep geschah - sichtbar unter der Leiste, damit niemand raten muss.
	// Im Speicher des Geraets, damit es ein Neuladen uebersteht (Review #185).
	var tonStatus = '';
	try { tonStatus = window.localStorage.getItem('kaatai_ton_status') || ''; } catch (e) {}
	/*
	 * TON-PROTOKOLL: Jeder Schritt rund um den Ton geht an den Server
	 * (kaatai_tisch_tonprotokoll). Was am iPad passiert, war bisher nur ueber
	 * Kahramans Augen zu erfahren - drei Runden lang (08.11.2026).
	 */
	// Frisch mit jedem Stand: Das Skript bleibt stehen, nur <main> wird getauscht (Review #247).
	var tonNonce = '{$ton_nonce}';
	function protokoll(t) {
		try {
			var f = new FormData();
			f.append('tonprotokoll', t + ' [läuft=' + (laeuft() ? 1 : 0) + ' frei=' + (entsperrt ? 1 : 0) + ' wa=' + (ctx ? ctx.state : '-') + (document.hidden ? ' verdeckt' : '') + ']');
			f.append('_wpnonce', tonNonce);
			if (navigator.sendBeacon) { navigator.sendBeacon('{$protokoll_url}', f); }
			else if (window.fetch) { window.fetch('{$protokoll_url}', { method: 'POST', body: f, credentials: 'same-origin' }); }
		} catch (e) {}
	}
	function status(t) {
		tonStatus = '· ' + t + ' (' + new Date().toTimeString().slice(0, 5) + ')';
		try { window.localStorage.setItem('kaatai_ton_status', tonStatus); } catch (e) {}
		statusZeigen();
	}
	// Text und Farbe an EINER Stelle - auch nach einem Tausch von <main> (Review #187).
	function statusZeigen() {
		var el = document.getElementById('kaatai-ton-status');
		if (!el) { return; }
		el.textContent = tonStatus;
		el.style.color = verpasst ? '#a32020' : '';
		el.style.fontWeight = verpasst ? '700' : '';
		zustand();
	}
	/*
	 * ZUSTAND STATT SCHALTER: Die Leiste sagt, ob ein Piep jetzt hoerbar
	 * waere - gruen „bereit" oder rot „gesperrt". Gesperrt ist er nach jedem
	 * Laden der Seite, bis einmal getippt wurde (iOS), und wenn das Geraet das
	 * Element angehalten hat (Sperrbildschirm).
	 */
	function zustand() {
		var z = document.getElementById('kaatai-ton-zustand'), bereit = klangBereit() || (entsperrt && laeuft());
		if (!z) { return; }
		// Nur bei Aenderung schreiben: role=status liest sonst alle 15 s vor.
		var t = bereit ? '{$bereit}' : verpasst ? '{$ohne}' : '{$gesperrt}';
		if (z.textContent !== t) { z.textContent = t; }
		z.setAttribute('data-bereit', bereit ? '1' : '0');
		z.style.background = bereit ? '#dff1e5' : '#f8dddd';
		z.style.color = bereit ? '#1f7a4d' : '#a32020';
	}
	/*
	 * EIN PIEP, DANN RUHE (0.7.2, Kahraman 09.11.2026: „piept und hoert nicht
	 * mehr auf"). Auf dem iPad lief der Dauerlauf immer wieder durch den Piep,
	 * obwohl das Zurueckspringen ihn verhindern sollte - Ursache am Geraet nicht
	 * belegt. Statt darauf zu bauen, ist das Element jetzt STUMM geschaltet und
	 * nur fuer den einen gewollten Piep laut (gut eine Sekunde). Ein Durchlauf
	 * ohne Auftrag bleibt still, egal ob der Sprung wirkt. Jede Beruehrung
	 * beendet einen laufenden Piep sofort.
	 *
	 * 0.7.3: laut fuer drei Sekunden statt 1,1. Die Uhr lief ab dem Befehl,
	 * nicht ab dem Sprung - brauchte iOS fuer das Springen laenger, war der Piep
	 * schon wieder stumm. Die Datei endet mit dem Piep, danach kommt Stille vom
	 * Anfang der Schleife: Laenger laut ist nie lauter, nur sicherer.
	 */
	var stummZeit = null;
	function stumm() {
		if (stummZeit) { window.clearTimeout(stummZeit); stummZeit = null; }
		if (audio) { audio.muted = true; }
	}
	function laut() {
		audio.muted = false;
		if (stummZeit) { window.clearTimeout(stummZeit); }
		stummZeit = window.setTimeout(stumm, 3000);
	}
	// Ein Piep ging hinaus - an EINER Stelle fuer alle Wege (Review #199).
	function gespielt(weg) { verpasstSetzen(false); status('{$gespielt}'); protokoll('Piep (' + weg + ')'); }
	/*
	 * Das Muster (n Toene) gibt es nur ueber Web Audio. Der Rueckweg ueber das
	 * Element spielt immer die drei Toene der WAV: Das Ende des Pieps haengt dort
	 * am Sprung, und dessen Zeitpunkt bestimmt iOS, nicht das Skript.
	 */
	function piep(n) {
		var a = element(), p;
		piepAb = Date.now();
		// Anlegen und wecken versuchen: Ohne Tipp lehnt iOS das ab.
		klang();
		if (klangBereit()) { piepWebAudio(n); gespielt('Web Audio, ' + (n || 3) + ' Töne'); return; }
		// Laeuft der Dauerlauf, genuegt der Sprung zum Piep - kein play(), nichts, was iOS verweigern koennte.
		if (laeuft()) {
			laut();
			piepSprung = true;
			a.currentTime = STILLE;
			entsperrt = true;
			gespielt('Dauerlauf');
			return;
		}
		laut();
		piepSprung = true;
		a.currentTime = STILLE;
		try { p = a.play(); } catch (x) { stumm(); piepSprung = false; protokoll('Piep: Ausnahme ' + x.name); piepWebAudio(); return; }
		if (p && p.then) {
			p.then(function () { entsperrt = true; gespielt('neu gestartet'); })['catch'](function (e) {
				// Gesperrt, weil seit dem Laden niemand getippt hat: Hinweis, und nach dem naechsten Tipp nachholen.
				entsperrt = false; piepSprung = false; verpasstSetzen(true);
				status((e && e.name === 'NotAllowedError') ? '{$tippen}' : '{$blockiert} ' + (e && e.name ? e.name : ''));
				protokoll('Piep abgelehnt: ' + (e && e.name));
				piepWebAudio();
			});
		} else {
			// Altes Safari: play() ohne Rueckmeldung - wenigstens sagen, dass es versucht wurde.
			status('{$gespielt}');
		}
	}
	/*
	 * Das stille Signal: ein oranger Rahmen ueber allem, drei Sekunden - auch
	 * wenn der Ton gesperrt ist (Review #183). Als feste Ebene, nicht als
	 * Schatten am <body>: den verdecken die Karten.
	 */
	function rahmenHolen() {
		if (!rahmen) {
			rahmen = document.createElement('div');
			rahmen.setAttribute('data-signal', '');
			rahmen.style.cssText = 'position:fixed;top:0;right:0;bottom:0;left:0;border:10px solid #d9822b;pointer-events:none;z-index:99999;display:none';
			document.body.appendChild(rahmen);
		}
		return rahmen;
	}
	// Etwas NEUES: drei Sekunden durchgehend, auch wenn der Rahmen schon pulsiert -
	// sonst saehe eine neue Meldung aus wie das laufende Pulsieren (Review 0.5.2).
	function blinken() {
		rahmenHolen().style.display = 'block';
		window.__blinkt = (window.__blinkt || 0) + 1;
		if (blinkZeit) { window.clearTimeout(blinkZeit); }
		blinkZeit = window.setTimeout(function () { blinkZeit = null; rahmen.style.display = 'none'; }, 3000);
	}
	function melden(n) {
		blinken();
		piep(n);
	}
	/*
	 * PIEP-STUFEN (0.8.0, Kahraman 11.11.2026: „das kontrollierte Piepen ueber
	 * alle Stufen steuern"). EINE Stelle entscheidet, wann gepiept wird:
	 *
	 *   Stufe 1  neu                 einmal, Muster je Art (1/2/3 Toene)
	 *   Stufe 2  ab plan.stufe2 Min  einmal erneut, die Zeile blinkt
	 *   Stufe 3  ab plan.stufe3 Min  alle plan.abstand s, bis erledigt
	 *
	 * Das Alter kommt vom Server (seit + seine Uhr), nicht vom Tablet. Was schon
	 * gemeldet ist, merkt sich das Geraet je Marke: Ein Neuladen piept Stufe 2
	 * nicht zweimal, und Stufe 3 laeuft im selben Takt weiter. Ist der letzte
	 * Stand aelter als eine Minute (Netz weg), wird nicht weiter gemahnt -
	 * vielleicht ist es laengst erledigt. Mehrere faellige Meldungen auf einmal:
	 * EIN Piep, mit dem Muster der dringendsten Art.
	 */
	var MUSTER = {$muster}, plan = {$plan}, meldungen = [], versatz = 0, meldungenAm = 0, gemeldet = {};
	try { gemeldet = JSON.parse(window.localStorage.getItem('kaatai_piepstufen') || '{}') || {}; } catch (e) { gemeldet = {}; }
	function meldungenLesen(doc) {
		var el = doc.getElementById('kaatai-stand'), l;
		if (!el) { return; }
		try { l = JSON.parse(el.getAttribute('data-meldungen') || '[]'); } catch (e) { l = []; }
		meldungenSetzen(l, parseInt(el.getAttribute('data-jetzt') || '0', 10), null);
	}
	function meldungenSetzen(liste, serverJetzt, neuerPlan) {
		meldungen = liste || [];
		if (serverJetzt) { versatz = serverJetzt * 1000 - Date.now(); }
		if (neuerPlan) { plan = neuerPlan; }
		meldungenAm = Date.now();
	}
	function stufeVon(m, jetzt) {
		var p = plan[m.a] || plan.bestellung, alter = jetzt - m.s;
		if (p.stufe3 && alter >= p.stufe3 * 60) { return 3; }
		if (p.stufe2 && alter >= p.stufe2 * 60) { return 2; }
		return 1;
	}
	function planen(erstmals) {
		var jetzt = (Date.now() + versatz) / 1000, frisch = Date.now() - meldungenAm < 60000, neu = {}, faellig = null, grund = '', i, m, g, s, p, f;
		for (i = 0; i < meldungen.length; i++) {
			m = meldungen[i]; s = stufeVon(m, jetzt); g = gemeldet[m.m]; p = plan[m.a] || plan.bestellung; f = '';
			if (!g) {
				// Beim Laden der Seite war es schon da: merken, nicht piepen (wie bisher).
				g = { st: s, z: Date.now() };
				if (!erstmals) { f = 'neu'; }
			} else if (frisch && s > g.st) {
				g.st = s; g.z = Date.now(); f = 'Stufe ' + s;
			} else if (frisch && s === 3 && Date.now() - g.z >= p.abstand * 1000) {
				g.z = Date.now(); f = 'Stufe 3';
			}
			if (f && (!faellig || (MUSTER[m.a] || 1) > (MUSTER[faellig.a] || 1))) { faellig = m; grund = f; }
			neu[m.m] = g;
		}
		gemeldet = neu;
		try { window.localStorage.setItem('kaatai_piepstufen', JSON.stringify(gemeldet)); } catch (e) {}
		markieren(jetzt);
		if (faellig) {
			protokoll('Piep-Plan: ' + faellig.m + ' ' + grund);
			try { melden(MUSTER[faellig.a] || 1); } catch (x) { status('{$blockiert} ' + (x && x.name ? x.name : x)); }
		}
	}
	// Ab Stufe 2 blinkt die Zeile der Meldung (CSS an der Seite).
	function markieren(jetzt) {
		var z = document.querySelectorAll('[data-marke]'), stufen = {}, i, st;
		for (i = 0; i < meldungen.length; i++) { stufen[meldungen[i].m] = stufeVon(meldungen[i], jetzt); }
		for (i = 0; i < z.length; i++) {
			st = stufen[z[i].getAttribute('data-marke')];
			if (st > 1) { z[i].setAttribute('data-stufe', String(st)); } else { z[i].removeAttribute('data-stufe'); }
		}
	}
	/*
	 * Jede Beruehrung haelt das Tauschen kurz an (siehe tauschen). Den Ton gibt
	 * nur das LOSLASSEN frei (touchend/click): iOS zaehlt touchstart nicht als
	 * Nutzergeste.
	 *
	 * Diese Haken fehlten von 0.4.1 bis 0.4.4 ganz - beim Umbau fuer Review
	 * #183 mit herausgeschnitten. Der Ton wurde nie freigegeben (iPad meldete
	 * NotAllowedError, 08.11.2026), und die Tauschsperre aus #180 wirkte nicht.
	 * Die Abnahme prueft sie seither (9k).
	 */
	function beruehrt() {
		zuletztBeruehrt = Date.now();
		// Ein Tipp beendet einen laufenden Piep („Piepen bestaetigen").
		if (audio && !audio.muted && Date.now() - piepAb > 300) { stumm(); }
	}
	function freigeben() { beruehrt(); klang(); entsperren(); }
	document.addEventListener('touchstart', beruehrt, true);
	document.addEventListener('mousedown', beruehrt, true);
	window.addEventListener('scroll', function () { if (!eigenesScrollen) { beruehrt(); } }, true);
	document.addEventListener('touchend', freigeben, true);
	document.addEventListener('click', freigeben, true);
	window.kaataiBeruehrt = function () { return zuletztBeruehrt; };
	// Nur fuer die Abnahme (16j): eine Beruehrung, die schon eine Weile her ist.
	window.kaataiBeruehrtVor = function (ms) { zuletztBeruehrt = Date.now() - ms; };
	window.kaataiEntsperrt = function () { return entsperrt; };
	// Nur fuer die Abnahme (9k): Freigabe zuruecksetzen, um den Weg ueber das Loslassen allein zu messen.
	// Seit 0.5.0 haelt es auch den Dauerlauf an - sonst gaebe es nichts freizugeben.
	window.kaataiSperren = function () { anhalten(); if (ctx && ctx.suspend) { ctx.suspend(); } };
	window.kaataiLaeuft = laeuft;
	// Nur fuer die Abnahme (9v): ein Piep wie bei neuer Meldung, ohne Tipp.
	window.kaataiPiepen = function () { piep(); };
	// Nur fuer die Abnahme (9x): Ist der Dauerlauf gerade stumm?
	window.kaataiStumm = function () { return audio ? audio.muted : null; };
	/*
	 * DAUERSIGNAL OHNE TON (09.11.2026): Solange etwas offen ist (neue
	 * Bestellung, Ruf), pulsiert der Rahmen weiter - nicht nur drei Sekunden.
	 * Wer am Kassen-Tablet vorbeigeht, sieht auch ohne Piep, dass jemand wartet.
	 * Er hoert auf, sobald alles uebernommen oder erledigt ist.
	 */
	function dauerSignal(n) {
		var r = rahmenHolen();
		if (n > 0 && !pulsZeit) {
			r.setAttribute('data-dauer', '1');
			pulsZeit = window.setInterval(function () { if (blinkZeit) { return; } r.style.display = r.style.display === 'block' ? 'none' : 'block'; }, 700);
		} else if (!n && pulsZeit) {
			window.clearInterval(pulsZeit);
			pulsZeit = null;
			r.removeAttribute('data-dauer');
			if (!blinkZeit) { r.style.display = 'none'; }
		}
	}
	function titel(n) {
		document.title = (n ? '(' + n + ') ' : '') + document.title.replace(/^\(\d+\) /, '');
		dauerSignal(n);
	}
	function stand(doc) {
		var el = doc.getElementById('kaatai-stand');
		return el ? (el.getAttribute('data-neu') || '').split(',').filter(function (x) { return x !== ''; }) : null;
	}
	function einrichten() {
		// Meldungen (?ok=storno) nur einmal zeigen: Das Nachladen holt sonst die
		// Adresse samt Meldung und zeigt sie fuer immer (Review #180).
		if (/[?&](ok|fehler)=/.test(window.location.search) && window.history.replaceState) {
			window.history.replaceState(null, '', window.location.href.replace(/([?&])(ok|fehler)=[^&#]*&?/g, '$1').replace(/[?&](#|$)/, '$1'));
		}
		// Link aus der Mail an den Betrieb (/service/#reservierungen): Er traegt keine Nonce, der Reiter-Link schon.
		if ('#reservierungen' === window.location.hash && !/[?&]res=1/.test(window.location.search)) {
			var resLink = document.querySelector('a[href*="res=1"]');
			if (resLink) { window.location.replace(resLink.href); return; }
		}
		var k = document.getElementById('kaatai-ton'), s = document.getElementById('kaatai-suche'), st = document.getElementById('kaatai-ton-status'), nl = document.getElementById('kaatai-nachladen');
		statusZeigen();
		zeigen();
		if (k) {
			// „Probe-Piep": die einzige Ton-Handlung. Im Tipp gespielt - das gibt zugleich frei.
			/*
			 * Das Wecken im Tipp wirkt auf iOS erst NACH dem Tipp (Promise) - der
			 * Probe-Piep wartet darauf, statt sofort den Rueckweg zu nehmen.
			 */
			k.onclick = function () {
				var c = klang(), r;
				protokoll('Probe-Piep getippt');
				if (c && c.state !== 'running' && c.resume) {
					try { r = c.resume(); } catch (x) { r = null; }
					if (r && r.then) { r.then(function () { piep(); }, function () { piep(); }); return; }
				}
				piep();
			};
		}
		if (s) {
			s.value = suchwert;
			s.oninput = function () { suchwert = s.value; filtern(); };
			filtern();
		}
		titel((stand(document) || []).length);
	}
	function filtern() {
		var q = suchwert.toLowerCase(), z = document.querySelectorAll('tr[data-name]'), i;
		for (i = 0; i < z.length; i++) { z[i].style.display = (!q || z[i].getAttribute('data-name').indexOf(q) >= 0) ? '' : 'none'; }
	}
	var bekannt = stand(document) || [];
	var karte = /[?&]karte=1/.test(window.location.search);
	/*
	 * Getauscht wird nur, wenn sich etwas geaendert hat, niemand gerade tippt
	 * oder scrollt (3 s) und keine Suche offen ist. Sonst rutscht der Knopf
	 * unter dem Finger weg, wenn oben eine neue Bestellung dazukommt, und der
	 * Tipp trifft die falsche Bestellung (Review #180).
	 */
	/*
	 * EINE Stelle, die <main> ersetzt - fuer das Nachladen (tauschen) und fuer
	 * Knoepfe und Links (navigieren). Vorher waren es zwei, und sie liefen
	 * auseinander (Review #189).
	 *
	 * `generation` zaehlt jede Navigation hoch. Eine Antwort, die zu einer
	 * aelteren Generation gehoert, wird verworfen - sonst ueberschrieb ein
	 * langsames Nachladen die eben angetippte Ansicht.
	 *
	 * Jede Antwort wird auf Neues geprueft: Kam eine Bestellung zufaellig mit
	 * der Antwort auf „Erledigt", piept es trotzdem (Review #189).
	 */
	var generation = 0;
	// Die Uhr des Servers aendert sich mit jeder Antwort - sie ist keine Aenderung der Seite.
	// Das Doppeltipp-Zeichen im Eintrag-Formular ist bei jedem Laden neu - keine Aenderung (Review #226).
	function ohneStatus(h) { return h.replace(/ name="einmal" value="[a-f0-9]*"/g, '').replace(/ data-jetzt="\d+"/, '').replace(/ data-stufe="\d"/g, '').replace(/<span id="kaatai-ton-status"[^>]*>[^<]*/, '').replace(/<span id="kaatai-nachladen"[^>]*>[^<]*/, '').replace(/<span id="kaatai-ton-zustand"[^>]*>[^<]*/, ''); }
	function uebernehmen(doc, oben) {
		var main = doc.querySelector('main'), alt = document.querySelector('main'), jetzt = stand(doc), frisch, y;
		tauschFehler = '';
		ausstehend = false;
		frisch = jetzt.some(function (x) { return bekannt.indexOf(x) < 0; });
		bekannt = jetzt;
		// Aufgeklappte Bereiche („Mehr …") bleiben aufgeklappt - und zaehlen nicht als Aenderung.
		var auf = alt.querySelectorAll('details[open][id]'), i, d;
		for (i = 0; i < auf.length; i++) { d = main.querySelector('#' + auf[i].id); if (d) { d.setAttribute('open', ''); } }
		if (ohneStatus(alt.innerHTML) !== ohneStatus(main.innerHTML)) {
			y = window.pageYOffset;
			// Ein Formular in Arbeit (Reservierung eintragen, 1.1.0) bleibt samt Eingaben stehen.
			var eingabe = alt.querySelector('form[data-eingabe]'), neuesFormular, fokus = eingabe && eingabe.contains(document.activeElement) ? document.activeElement : null, auswahl = null;
			try { if (fokus) { auswahl = [fokus.selectionStart, fokus.selectionEnd]; } } catch (x) { auswahl = null; }
			alt.innerHTML = main.innerHTML;
			neuesFormular = eingabe ? alt.querySelector('form[data-eingabe]') : null;
			// Nur dasselbe Formular (gleicher Tag, Uhrzeit, Personen) - ein anderer Schritt bringt sein eigenes mit.
			if (neuesFormular && neuesFormular.getAttribute('data-eingabe') === eingabe.getAttribute('data-eingabe')) {
				neuesFormular.parentNode.replaceChild(eingabe, neuesFormular);
				Array.prototype.forEach.call(eingabe.querySelectorAll('button'), function (b) { b.disabled = false; });
				// Wer gerade tippt, tippt weiter: Fokus und Cursor zurueck (Review #226).
				if (fokus) { fokus.focus({ preventScroll: true }); try { if (auswahl) { fokus.setSelectionRange(auswahl[0], auswahl[1]); } } catch (x) { /* Feld ohne Cursor */ } }
			}
			if (doc.title) { document.title = doc.title; }
			// Das eigene Zuruecksetzen der Position ist keine Beruehrung (Review #187).
			eigenesScrollen = true;
			window.scrollTo(0, oben ? 0 : y);
			window.setTimeout(function () { eigenesScrollen = false; }, 200);
		}
		einrichten();
		if (frisch) { protokoll('Neues mit der Seite: ' + jetzt.join(',')); }
		// Jede Antwort geht durch den Piep-Plan: Kam etwas zufaellig mit „Erledigt", piept es trotzdem (Review #189).
		meldungenLesen(doc);
		planen(false);
	}
	function seiteHolen(url, optionen) {
		return window.fetch(url, optionen).then(function (r) {
			if (!r.ok) { throw new Error('HTTP ' + r.status); }
			return r.text().then(function (t) { return { doc: new DOMParser().parseFromString(t, 'text/html'), url: r.url || url }; });
		});
	}
	/*
	 * WARUM NICHT GETAUSCHT? Kahraman 09.11.2026: neue Ereignisse erst nach
	 * einem Neuladen. Bleibt der Tausch ueber eine Minute aus, steht der Grund
	 * im Ton-Protokoll - statt dass wieder geraten werden muss.
	 */
	var tauschAus = 0, tauschGrund = '';
	function tauschGesperrt(grund) {
		if (!tauschAus || grund !== tauschGrund) { tauschAus = Date.now(); tauschGrund = grund; return; }
		if (Date.now() - tauschAus > 60000) { protokoll('Tausch seit ' + Math.round((Date.now() - tauschAus) / 1000) + ' s gesperrt: ' + grund); tauschAus = Date.now(); }
	}
	function tauschen() {
		var f = document.activeElement, gen = generation;
		/*
		 * Ein Feld mit Fokus haelt den Tausch an - aber nur, solange daran
		 * gearbeitet wird. Auf dem iPad behaelt eine Auswahl (Platz) nach dem
		 * Waehlen den Fokus; sie hielt die Seite sonst fuer immer an (0.7.1).
		 */
		var feld = f && (f.tagName === 'INPUT' || f.tagName === 'TEXTAREA' || f.tagName === 'SELECT') && f.type !== 'hidden';
		if (feld && Date.now() - zuletztBeruehrt > 20000) { try { f.blur(); } catch (x) {} feld = false; }
		var grund = karte ? 'Speisekarte offen' : document.body.hasAttribute('data-laedt') ? 'Aktion laeuft' : Date.now() - zuletztBeruehrt < 3000 ? 'eben beruehrt' : feld ? 'Fokus ' + f.tagName : '';
		if (grund) { tauschGesperrt(grund); return; }
		tauschAus = 0;
		var adresse = window.location.href.replace(/#.*$/, '');
		seiteHolen(adresse + (adresse.indexOf('?') < 0 ? '?' : '&') + 't=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' }).then(function (o) {
			// Inzwischen navigiert oder angetippt: Diese Antwort ist veraltet.
			if (gen !== generation || window.location.href.replace(/#.*$/, '') !== adresse) { return; }
			if (!stand(o.doc) || !o.doc.querySelector('main')) { window.location.reload(); return; }
			if (Date.now() - zuletztBeruehrt < 3000) { return; }
			uebernehmen(o.doc, false);
		})['catch'](function (e) {
			// Dieser Abruf bringt den Ruf in die Seite - scheitert er, muss man es sehen (Review #186).
			tauschFehler = '{$tauschfehler} ' + (e && e.message ? e.message : e);
			zeigen();
		});
	}
	/*
	 * Ob das Nachladen laeuft - sichtbar, alle 15 Sekunden neu. Drei Quellen,
	 * EINE Ausgabe (zeigen): Stand-Abfrage, Seiten-Tausch, Skriptfehler. Ein
	 * Skriptfehler geht vor und bleibt stehen.
	 */
	var nachladenText = '', nachladenRot = false, tauschFehler = '';
	function nachladen(text, rot) {
		nachladenText = '· ' + text + ' ' + new Date().toTimeString().slice(0, 8);
		nachladenRot = !!rot;
		zeigen();
	}
	function zeigen() {
		var el = document.getElementById('kaatai-nachladen'), t, rot;
		if (!el) { return; }
		t = window.kaataiSkriptfehler || (nachladenText + (tauschFehler ? ' · ' + tauschFehler : ''));
		rot = !!window.kaataiSkriptfehler || nachladenRot || !!tauschFehler;
		el.textContent = t;
		el.style.color = rot ? '#a32020' : '';
	}
	window.kaataiZeigen = zeigen;
	// Alle 15 s nur der Stand; die ganze Seite, wenn er sich aendert, sonst jede Minute.
	function holen() {
		if (document.hidden) { return; }
		runde++;
		// Zeitstempel in der Adresse: Kein Zwischenspeicher (Browser, Proxy) liefert einen alten Stand.
		window.kaataiStand = window.kaataiStand || {$stand};
		window.fetch(window.kaataiStand + '&t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
			if (!r.ok) { throw new Error('HTTP ' + r.status); }
			return r.json();
		}).then(function (j) {
			fehler = 0;
			nachladen('{$aktualisiert}', false);
			if (!j.angemeldet) { window.location.reload(); return; }
			if (j.ton) { tonNonce = j.ton; }
			/*
			 * Frische Nonce mit jeder Antwort (Review PR #249): Ein Tablet steht oft laenger
			 * offen, als eine Nonce lebt. Auch die eigene Adresse bekommt sie - das Nachladen
			 * holt sonst nach einem Tag ohne Klick nur noch den Lageplan.
			 */
			if (j.stand) {
				window.kaataiStand = j.stand;
				try {
					var frischN = new URL(j.stand, window.location.href).searchParams.get('_wpnonce'), hier = new URL(window.location.href);
					if (frischN && hier.searchParams.has('_wpnonce') && window.history.replaceState) {
						hier.searchParams.set('_wpnonce', frischN);
						window.history.replaceState(window.history.state, '', hier.toString());
					}
				} catch (e) {}
			}
			var jetzt = j.neu || [];
			var frisch = jetzt.some(function (x) { return bekannt.indexOf(x) < 0; });
			if (frisch) { protokoll('Neues beim Nachfragen: ' + jetzt.join(',')); }
			// Gemerkt, bis der Tausch wirklich lief - nicht nur bis zum Piep (Review #180).
			if (frisch || jetzt.length !== bekannt.length) { ausstehend = true; }
			bekannt = jetzt;
			// Ein Fehler beim Melden (Ton) ist kein Netzfehler und zaehlt nicht fuers Neuladen (Review #186).
			meldungenSetzen(j.meldungen, j.jetzt, j.plan);
			// Wie melden(): Ein Fehler im Piep-Plan ist kein Netzfehler und zaehlt nicht fuers Neuladen (Review #186).
			try { planen(false); } catch (x) { status('{$blockiert} ' + (x && x.name ? x.name : x)); }
			titel(jetzt.length);
			if (ausstehend || runde % 4 === 0) { tauschen(); }
		})['catch'](function (e) {
			nachladen('{$nachladefehler} ' + (e && e.message ? e.message : e), true);
			/*
			 * Drei Fehlschlaege hintereinander (45 s): richtig neu laden. Lieber
			 * eine sichtbare Fehlerseite als ein Tablet, das still nichts mehr
			 * meldet (Review #180).
			 */
			fehler++;
			if (fehler >= 3) { window.location.reload(); }
		});
	}
	/*
	 * KNOEPFE UND TISCH-LINKS OHNE NEULADEN. iOS gibt den Ton nur fuer die
	 * Seite frei, auf der getippt wurde - jedes Neuladen sperrte ihn wieder.
	 * Kahraman am 08.11.2026: erster Ruf piepte, nach „Erledigt" kam beim
	 * zweiten „Ton gesperrt". Aktionen gehen deshalb im Hintergrund an den
	 * Server, die Antwort (die Seite nach der Weiterleitung) ersetzt <main>.
	 * Die Seite selbst bleibt dieselbe, die Freigabe auch.
	 *
	 * Waehrend eine Aktion laeuft, steht `data-laedt` am <body> (fuer die Abnahme).
	 * Geht etwas schief, faellt es auf den normalen Weg zurueck.
	 */
	/*
	 * Laufende Aktionen zaehlen statt eines Schalters: Bei zwei schnellen
	 * Tipps nahm das erste Ende sonst `data-laedt` weg, waehrend das zweite noch
	 * lief (Review #189).
	 */
	var laufend = 0;
	function beginn() { laufend++; document.body.setAttribute('data-laedt', '1'); }
	function ende() { laufend = Math.max(0, laufend - 1); if (!laufend) { document.body.removeAttribute('data-laedt'); } }
	/*
	 * Navigieren ohne Neuladen. Nur die zuletzt angestossene Navigation darf
	 * die Ansicht setzen. Geht etwas schief, wird NIE erneut abgeschickt - die
	 * Aktion kann beim Server schon angekommen sein (doppelter Tischcode,
	 * Tisch zweimal geoeffnet; Review #189). Stattdessen laedt die Seite den
	 * aktuellen Stand neu - nur lesend.
	 */
	function navigieren(url, optionen, verlauf, danach) {
		var gen = ++generation;
		beginn();
		seiteHolen(url, optionen).then(function (o) {
			if (gen !== generation) { ende(); return; }
			// Keine Service-Seite (abgemeldet, PIN-Seite): richtig hingehen; `data-laedt` bleibt bis zum Laden.
			if (!o.doc.querySelector('main') || !stand(o.doc)) { window.location.href = o.url; return; }
			if (window.history && window.history[verlauf]) { window.history[verlauf](null, '', o.url); }
			karte = /[?&]karte=1/.test(window.location.search);
			uebernehmen(o.doc, 'pushState' === verlauf);
			if (danach) { danach(); }
			ende();
		})['catch'](function (x) {
			try { window.sessionStorage.setItem('kaatai_rueckfall', String(1 + parseInt(window.sessionStorage.getItem('kaatai_rueckfall') || '0', 10))); } catch (e) {}
			tauschFehler = '{$tauschfehler} ' + (x && x.message ? x.message : x);
			zeigen();
			// Lesend neu laden: zeigt den echten Stand, schickt nichts doppelt.
			window.location.href = 'GET' === ((optionen && optionen.method) || 'GET') ? url : window.location.href.replace(/#.*$/, '');
		});
	}
	document.addEventListener('submit', function (e) {
		// Abgebrochene Rueckfrage (confirm): nichts tun, Knopf bleibt bedienbar.
		if (e.defaultPrevented) { return; }
		var f = e.target, b = f.querySelector('button'), produkt = f.querySelector('input[name="produkt"]');
		if (!window.fetch || !window.FormData || 'post' !== (f.method || '').toLowerCase()) { return; }
		// „Bon drucken" (1.4.0): Die Antwort IST die Druckseite und gilt schon als gedruckt -
		// per fetch kaeme sie nie auf den Schirm. Also richtig abschicken.
		if (f.querySelector('input[name="aktion"][value="bon_drucken"]')) { return; }
		e.preventDefault();
		if (b) { b.disabled = true; }
		navigieren(window.location.href.replace(/#.*$/, ''), { method: 'POST', body: new FormData(f), credentials: 'same-origin' }, 'replaceState', function () {
			// „Heute aus" / „Wieder an": zum Gericht springen - das Sprungziel der
			// Weiterleitung (#gericht-N) kommt bei fetch nicht mit (Review #189).
			var g = produkt ? document.getElementById('gericht-' + produkt.value) : null;
			if (g && g.scrollIntoView) { eigenesScrollen = true; g.scrollIntoView(); window.setTimeout(function () { eigenesScrollen = false; }, 200); }
		});
	});
	document.addEventListener('click', function (e) {
		var a = e.target && e.target.closest ? e.target.closest('a') : null;
		if (!a || !window.fetch || e.defaultPrevented || a.target || a.hasAttribute('download') || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
		// Nur Seiten der Service-Ansicht auf DIESEM Host (gleich, ueber welche Adresse das Tablet kommt), nicht die Ton-Testseite.
		if (a.host !== window.location.host || 0 !== a.pathname.indexOf('{$service_pfad}') || /[?&]tontest=/.test(a.search)) { return; }
		e.preventDefault();
		navigieren(a.href, { credentials: 'same-origin' }, 'pushState');
	});
	window.addEventListener('popstate', function () {
		navigieren(window.location.href, { credentials: 'same-origin' }, 'replaceState');
	});
	einrichten();
	meldungenLesen(document);
	planen(true);
	// Die Stufen laufen auch zwischen zwei Abfragen weiter: alle 5 s nachsehen, was faellig ist.
	window.setInterval(function () { if (!document.hidden) { planen(false); } }, 5000);
	// Nur fuer die Abnahme (14e-14h): was das Geraet gemeldet hat.
	window.kaataiPiepPlan = function () { return { plan: plan, gemeldet: gemeldet, meldungen: meldungen }; };
	// Nur fuer die Abnahme (14k): ein Stand, der so alt ist wie nach dem Aufwachen aus der Sperre.
	window.kaataiStandVeraltet = function () { meldungenAm = 0; };
	protokoll('Seite geladen, Audio-Sitzung ' + (navigator.audioSession ? 'vorhanden' : 'fehlt'));
	if (window.fetch && window.DOMParser) {
		window.setInterval(holen, 15000);
		// Gleich einmal, damit die Anzeige nicht erst nach 15 Sekunden etwas sagt.
		window.setTimeout(holen, 2000);
		/*
		 * Aufgewacht oder aus dem Verlauf zurueck: sofort fragen. iOS haelt
		 * Zeitgeber an, solange der Bildschirm gesperrt oder der Tab im
		 * Hintergrund ist (Review #186).
		 */
		document.addEventListener('visibilitychange', function () {
			/*
			 * Verdeckt (Sperrbildschirm, anderer Tab): Dauerlauf anhalten. iOS
			 * spielt Audio im Hintergrund weiter, waehrend das Skript ruht - ohne
			 * das Zurueckspringen kaeme der Piep aus der Schleife alle neun
			 * Sekunden von selbst (Review #190).
			 */
			if (document.hidden) { if (laeuft()) { eigenesAnhalten = true; audio.pause(); protokoll('verdeckt, Dauerlauf angehalten'); } return; }
			/*
			 * Nach dem Sperrbildschirm haelt iOS das Element an. Versuchen, es
			 * ohne Tipp weiterlaufen zu lassen; klappt das nicht, gibt der
			 * naechste Tipp es frei (entsperren).
			 */
			klang();
			if (audio && audio.paused) {
				var p;
				try { p = audio.play(); } catch (x) { p = null; }
				if (p && p.then) { p.then(function () { entsperrt = true; protokoll('nach dem Aufwachen weiter'); statusZeigen(); })['catch'](function (e) { entsperrt = false; protokoll('nach dem Aufwachen gesperrt: ' + (e && e.name)); }); }
			}
			holen();
		});
		window.addEventListener('pageshow', function (e) { if (e.persisted) { holen(); } });
	} else {
		nachladen('{$ohnefetch}', true);
		window.setTimeout(function () { window.location.reload(); }, 20000);
	}
})();
JS;
	return strtr($js, array(
		'{$aktualisiert}' => $aktualisiert,
		'{$bereit}' => $bereit,
		'{$blockiert}' => $blockiert,
		'{$gesperrt}' => $gesperrt,
		'{$gespielt}' => $gespielt,
		'{$muster}' => $muster,
		'{$nachladefehler}' => $nachladefehler,
		'{$ohne}' => $ohne,
		'{$ohnefetch}' => $ohnefetch,
		'{$plan}' => $plan,
		'{$protokoll_url}' => $protokoll_url,
		'{$ton_nonce}'     => $ton_nonce,
		'{$service_pfad}' => $service_pfad,
		'{$skriptfehler}' => $skriptfehler,
		'{$stand}' => $stand,
		'{$tauschfehler}' => $tauschfehler,
		'{$tippen}' => $tippen,
		'{$wav}' => $wav,
		'{$zeile}' => $zeile,
	));
}
