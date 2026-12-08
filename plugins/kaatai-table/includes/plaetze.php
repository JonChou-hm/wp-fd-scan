<?php
/**
 * PLAETZE AM TISCH UND RECHNUNG JE PLATZ (0.7.0, Kahraman 09.11.2026)
 *
 * Entwurf: Vault github-GastroMarketing/design-tisch-plaetze-status-je-gericht.md
 *
 * - Der Gast tippt einmal seinen Stuhl auf einer Tischskizze an. Das Geraet
 *   merkt ihn sich in der WooCommerce-Sitzung, je Tischsitzung. Am
 *   Gaeste-Tablet (ein Geraet fuer alle) gilt die Wahl nur bis zum Absenden.
 * - Jedes Gericht im Korb traegt seinen Platz (`kaatai_platz`), 0 heisst „fuer
 *   den Tisch". Er laesst sich je Gericht aendern - auch spaeter vom Kellner.
 * - Die Bestellposition merkt ihn als `_kaatai_platz`. Der Kuechenbon zeigt
 *   ihn (kuechenbon.php), damit an den richtigen Platz gebracht wird.
 * - Rechnung je Platz: eine VORSCHAU, kein Beleg. Der Umsatz laeuft durch die
 *   TSE-Kasse (Design 06.11.2026). Gezeigt wird je Platz der Betrag, aufgeteilt
 *   nach Steuersatz, damit der Kellner an der Kasse schneller ist.
 * - Pfand: Im Lokal keins (lokal.php). Nimmt ein Gast die Dose mit, schlaegt
 *   der Kellner es je Position auf (`_kaatai_pfand_mit`, Stueck). Es erscheint
 *   in der Vorschau und in der Summe, nicht in der Bestellung.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

/* ==================================================================
   PLATZ DES GERAETS
   ================================================================== */

/** Wie viele Plaetze hat der Tisch? */
function kaatai_tisch_plaetze($nr) {
	$d = kaatai_tisch_daten();
	return max(1, (int) ($d['tische'][(string) $nr]['plaetze'] ?? 4));
}

/** Schluessel in der WC-Sitzung - je Tischsitzung, damit der Platz von gestern nicht mitwandert. */
function kaatai_tisch_platz_schluessel($nr) {
	$s = kaatai_tisch_sitzung($nr);
	return $s ? 'kaatai_platz_' . md5($s['id']) : '';
}

/**
 * Der gewaehlte Platz dieses Geraets: 1..n, 0 = fuer den Tisch, null = noch keiner.
 *
 * @return int|null
 */
function kaatai_tisch_geraet_platz($nr) {
	$k = kaatai_tisch_platz_schluessel($nr);
	if ('' === $k || !function_exists('WC') || !WC()->session) {
		return null;
	}
	$wert = WC()->session->get($k, null);
	return null === $wert ? null : (int) $wert;
}

function kaatai_tisch_geraet_platz_setzen($nr, $platz) {
	$k = kaatai_tisch_platz_schluessel($nr);
	if ('' === $k || !WC()->session) {
		return;
	}
	if (!WC()->session->has_session()) {
		WC()->session->set_customer_session_cookie(true);
	}
	WC()->session->set($k, null === $platz ? null : (int) $platz);
}

/** Text fuer einen Platz. */
function kaatai_tisch_platz_text($platz) {
	/* translators: %d: Platznummer. */
	return $platz > 0 ? sprintf(__('Seat %d', 'kaatai-table'), $platz) : __('for the table', 'kaatai-table');
}

/** <option>-Liste fuer die Platzwahl - Gast und Kellner. */
function kaatai_tisch_platz_optionen($nr, $gewaehlt) {
	$html = '';
	$n    = kaatai_tisch_plaetze($nr);
	for ($i = 0; $i <= $n; $i++) {
		$html .= '<option value="' . $i . '"' . selected($gewaehlt, $i, false) . '>' . esc_html(kaatai_tisch_platz_text($i)) . '</option>';
	}
	return $html;
}

/* ==================================================================
   KORB UND BESTELLUNG
   ================================================================== */

/**
 * Platz eines Korbpostens aendern - mit NEUEM Schluessel.
 *
 * Der Schluessel eines Korbpostens ist ein Hash seiner Daten, Platz
 * eingeschlossen. Nur den Wert zu aendern liess den alten Schluessel stehen:
 * Die naechste Cola fuer den alten Platz landete dann in der umgesetzten Zeile
 * (Review 0.7.0). Gibt es fuer den neuen Platz schon dieselbe Zeile, werden
 * die Mengen zusammengelegt.
 */
function kaatai_tisch_korb_platz_setzen($schluessel, $platz) {
	$korb = WC()->cart;
	if (!$korb || !isset($korb->cart_contents[$schluessel])) {
		return;
	}
	$posten = $korb->cart_contents[$schluessel];
	$posten['kaatai_platz'] = (int) $platz;
	$daten  = array_diff_key($posten, array_flip(array('key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax')));
	$neu    = $korb->generate_cart_id($posten['product_id'], $posten['variation_id'], $posten['variation'], $daten);
	if ($neu === $schluessel) {
		return;
	}
	unset($korb->cart_contents[$schluessel]);
	if (isset($korb->cart_contents[$neu])) {
		$korb->cart_contents[$neu]['quantity'] += $posten['quantity'];
	} else {
		$posten['key'] = $neu;
		$korb->cart_contents[$neu] = $posten;
	}
	$korb->set_session();
	$korb->calculate_totals();
}

/* Neues Gericht im Korb: mit dem Platz des Geraets, wenn es schon einen hat. */
add_filter('woocommerce_add_cart_item_data', function ($daten) {
	$nr = kaatai_tisch_aktuell();
	if ('' !== $nr) {
		$platz = kaatai_tisch_geraet_platz($nr);
		if (null !== $platz) {
			$daten['kaatai_platz'] = $platz;
		}
	}
	return $daten;
}, 20);

/* Gerichte ohne Platz bekommen beim Absenden den Platz des Geraets. */
function kaatai_tisch_korb_plaetze_fuellen($nr) {
	$korb  = WC()->cart;
	$platz = kaatai_tisch_geraet_platz($nr);
	if (!$korb || null === $platz) {
		return;
	}
	foreach ($korb->get_cart() as $k => $posten) {
		if (!isset($posten['kaatai_platz'])) {
			kaatai_tisch_korb_platz_setzen($k, $platz);
		}
	}
}

/** Braucht der Korb noch eine Platzwahl, bevor er abgeschickt werden darf? */
function kaatai_tisch_korb_ohne_platz($nr) {
	if (null !== kaatai_tisch_geraet_platz($nr) || !WC()->cart) {
		return false;
	}
	foreach (WC()->cart->get_cart() as $posten) {
		if (!isset($posten['kaatai_platz'])) {
			return true;
		}
	}
	return false;
}

/* Bestellposition merkt den Platz. */
add_action('woocommerce_checkout_create_order_line_item', function ($posten, $schluessel, $werte) {
	if (isset($werte['kaatai_platz'])) {
		$posten->add_meta_data('_kaatai_platz', (string) (int) $werte['kaatai_platz'], true);
	}
}, 10, 3);

/**
 * Platz einer Bestellposition: 1..n, 0 = Tisch. Positionen ohne Merkmal
 * (vor 0.7.0) gehoeren dem Tisch.
 */
function kaatai_tisch_posten_platz($posten) {
	return (int) $posten->get_meta('_kaatai_platz');
}

/* ==================================================================
   TISCHSKIZZE (Gast)
   ================================================================== */

/**
 * Tisch mit nummerierten Stuehlen ringsum, jeder Stuhl ein Knopf.
 *
 * @param string   $nr
 * @param int|null $gewaehlt
 * @param string   $nonce_feld wp_nonce_field()-Ausgabe
 * @param string   $feld Name des Formularfelds
 * @param string   $extra weitere versteckte Felder
 */
function kaatai_tisch_skizze($nr, $gewaehlt, $nonce_feld, $feld = 'kaatai_tisch_platz', $extra = '') {
	$n     = kaatai_tisch_plaetze($nr);
	$oben  = (int) ceil($n / 2);
	$stuhl = function ($i) use ($gewaehlt, $nonce_feld, $feld, $extra) {
		$an = $gewaehlt === $i;
		return '<form method="post" style="margin:0">' . $nonce_feld . $extra
			. '<input type="hidden" name="' . esc_attr($feld) . '" value="' . (int) $i . '">'
			. '<button type="submit" data-stuhl="' . (int) $i . '" aria-pressed="' . ($an ? 'true' : 'false') . '" style="width:52px;height:52px;border-radius:14px;border:2px solid #1b1b1b;font-size:20px;font-weight:700;background:' . ($an ? '#1b1b1b;color:#fff' : '#fff;color:#1b1b1b') . '">' . (int) $i . '</button></form>';
	};
	$reihe = function ($von, $bis) use ($stuhl) {
		$h = '<div style="display:flex;justify-content:center;gap:10px">';
		for ($i = $von; $i <= $bis; $i++) {
			$h .= $stuhl($i);
		}
		return $h . '</div>';
	};
	/*
	 * DER TISCH IST DER KNOPF „GANZER TISCH" (Kahraman 18.11.2026): Ein eigener
	 * schwarzer Knopf unter der Skizze war bei zwei Plaetzen lauter als der Tisch
	 * selbst. Jetzt tippt man den Tisch an wie einen Stuhl - gewaehlt wird er
	 * dunkel wie ein gewaehlter Stuhl.
	 */
	$ganz = 0 === $gewaehlt;
	$tisch = '<form method="post" style="margin:0">' . $nonce_feld . $extra
		. '<input type="hidden" name="' . esc_attr($feld) . '" value="0">'
		. '<button type="submit" data-stuhl="0" aria-pressed="' . ($ganz ? 'true' : 'false') . '" aria-label="' . esc_attr__('For the whole table', 'kaatai-table') . '" style="width:' . max(150, $oben * 62) . 'px;height:64px;border-radius:12px;font-size:16px;font-weight:700;line-height:1.15;'
		. ($ganz ? 'background:#1b1b1b;color:#fff;border:2px solid #1b1b1b' : 'background:#d9cbb4;color:#3d3426;border:2px solid #8a7a5f') . '">' . esc_html__('Whole table', 'kaatai-table') . '</button></form>';
	return '<div class="skizze" style="display:flex;flex-direction:column;align-items:center;gap:8px;margin:8px 0">'
		. $reihe(1, $oben)
		. $tisch
		. ($n > $oben ? $reihe($oben + 1, $n) : '')
		. '</div>';
}

/* ==================================================================
   RECHNUNG JE PLATZ (Vorschau)
   ================================================================== */

/** Gebuehrenanteil Pfand: Steuer aus dem Regelsatz herausrechnen (Pfand traegt 19 %). */
function kaatai_tisch_pfand_steuer($brutto) {
	static $saetze = null;
	$saetze = null === $saetze ? WC_Tax::get_rates('') : $saetze;
	$steuer = WC_Tax::calc_tax($brutto, $saetze, true);
	$raus   = array();
	foreach ($steuer as $id => $betrag) {
		$raus[(string) WC_Tax::get_rate_percent_value($id)] = (float) $betrag;
	}
	return $raus;
}

/**
 * Pfand je Stueck brutto. `_kaatai_pfand` ist der gepflegte Wert: brutto, wenn
 * der Shop Preise mit Steuer fuehrt, sonst netto (wc-simple-csv, Review #180).
 */
function kaatai_tisch_pfand_brutto($wert) {
	if ($wert <= 0 || wc_prices_include_tax()) {
		return $wert;
	}
	return $wert + array_sum(WC_Tax::calc_tax($wert, WC_Tax::get_rates(''), false));
}

/**
 * Alles, was an diesem Tisch zu zahlen ist, nach Platz.
 *
 * Betraege je Position: brutto minus Erstattungen, auf Cent gerundet. Was
 * durch das Runden je Position von der Bestellsumme abweicht (WooCommerce
 * rundet die Summe, nicht jede Zeile), bekommt die groesste Position der
 * Bestellung - so ist die Summe aller Plaetze immer die Tischsumme.
 *
 * @param string $sitzung_id
 * @return array{plaetze: array<int, array>, summe: float, pfand: float}
 */
function kaatai_tisch_rechnung($sitzung_id, $bestellungen = null) {
	$plaetze = array();
	$summe   = 0.0;
	$pfand_s = 0.0;
	$neu     = function () {
		return array('zeilen' => array(), 'summe' => 0.0, 'steuer' => array(), 'bezahlt' => true, 'offen_zeilen' => 0);
	};
	foreach (null === $bestellungen ? kaatai_tisch_bestellungen($sitzung_id) : $bestellungen as $o) {
		if ($o->get_meta('_kaatai_wartet')) {
			continue;
		}
		$rest_o  = round((float) $o->get_total() - (float) $o->get_total_refunded(), 2);
		$summe  += $rest_o;
		$zeilen  = array();
		$gross   = null;
		foreach ($o->get_items() as $id => $posten) {
			$rest = kaatai_tisch_rest($o, $posten);
			if ($rest < 1) {
				continue;
			}
			$netto  = (float) $posten->get_total() - abs((float) $o->get_total_refunded_for_item($id));
			$steuer = array();
			foreach ((array) ($posten->get_taxes()['total'] ?? array()) as $satz => $betrag) {
				if ('' === $betrag) {
					continue;
				}
				$wert = (float) $betrag - abs((float) $o->get_tax_refunded_for_item($id, $satz));
				$p    = (string) WC_Tax::get_rate_percent_value($satz);
				$steuer[$p] = ($steuer[$p] ?? 0.0) + $wert;
			}
			$pfand_n = min($rest, (int) $posten->get_meta('_kaatai_pfand_mit'));
			$zeilen[$id] = array(
				'platz'   => kaatai_tisch_posten_platz($posten),
				'menge'   => $rest,
				'name'    => $posten->get_name(),
				'betrag'  => round($netto + array_sum($steuer), 2),
				'steuer'  => $steuer,
				'bezahlt' => (bool) $posten->get_meta('_kaatai_bezahlt'),
				'pfand'   => round($pfand_n * kaatai_tisch_pfand_brutto((float) $posten->get_meta('_kaatai_pfand')), 2),
				'pfand_n' => $pfand_n,
			);
			// Den Rundungsrest traegt die groesste NOCH NICHT bezahlte Position - ein
			// bezahlter Platz soll seinen Betrag nicht mehr aendern (Review 0.7.0).
			if (null === $gross || ($zeilen[$gross]['bezahlt'] && !$zeilen[$id]['bezahlt']) || ($zeilen[$gross]['bezahlt'] === $zeilen[$id]['bezahlt'] && $zeilen[$id]['betrag'] > $zeilen[$gross]['betrag'])) {
				$gross = $id;
			}
		}
		// Gebuehren (Pfandzeilen alter Bestellungen) gehoeren dem Tisch.
		$gebuehren = 0.0;
		foreach ($o->get_fees() as $fid => $g) {
			$b = (float) $g->get_total() + (float) $g->get_total_tax() - abs((float) $o->get_total_refunded_for_item($fid, 'fee'));
			foreach (array_keys((array) ($g->get_taxes()['total'] ?? array())) as $satz) {
				$b -= abs((float) $o->get_tax_refunded_for_item($fid, $satz, 'fee'));
			}
			if (round($b, 2) > 0) {
				$gebuehren += round($b, 2);
				$zeilen['g' . $fid] = array('platz' => 0, 'menge' => 1, 'name' => $g->get_name(), 'betrag' => round($b, 2), 'steuer' => array(), 'bezahlt' => (bool) $o->get_meta('_kaatai_gebuehr_bezahlt'), 'pfand' => 0.0, 'pfand_n' => 0);
			}
		}
		// Rundungsrest an die groesste Position - Summe aller Plaetze = Tischsumme.
		$diff = round($rest_o - array_sum(array_column($zeilen, 'betrag')), 2);
		if (null !== $gross && 0.0 !== $diff) {
			$zeilen[$gross]['betrag'] = round($zeilen[$gross]['betrag'] + $diff, 2);
		}
		foreach ($zeilen as $id => $z) {
			$pl = $z['platz'];
			if (!isset($plaetze[$pl])) {
				$plaetze[$pl] = $neu();
			}
			$z['bestellung'] = $o->get_id();
			$z['posten']     = is_int($id) ? $id : 0;
			$plaetze[$pl]['zeilen'][] = $z;
			$plaetze[$pl]['summe']   += $z['betrag'] + $z['pfand'];
			$plaetze[$pl]['bezahlt']  = $plaetze[$pl]['bezahlt'] && $z['bezahlt'];
			foreach ($z['steuer'] as $p => $b) {
				$plaetze[$pl]['steuer'][$p] = ($plaetze[$pl]['steuer'][$p] ?? 0.0) + $b;
			}
			if ($z['pfand'] > 0) {
				foreach (kaatai_tisch_pfand_steuer($z['pfand']) as $p => $b) {
					$plaetze[$pl]['steuer'][$p] = ($plaetze[$pl]['steuer'][$p] ?? 0.0) + $b;
				}
				$pfand_s += $z['pfand'];
			}
		}
	}
	ksort($plaetze);
	// Der Tisch (0) zuletzt: erst die Plaetze, dann das Geteilte.
	if (isset($plaetze[0])) {
		$tisch = $plaetze[0];
		unset($plaetze[0]);
		$plaetze[0] = $tisch;
	}
	foreach ($plaetze as &$pl) {
		$pl['summe'] = round($pl['summe'], 2);
		ksort($pl['steuer']);
	}
	unset($pl);
	return array('plaetze' => $plaetze, 'summe' => round($summe + $pfand_s, 2), 'pfand' => round($pfand_s, 2));
}

/**
 * Die Vorschau als HTML - fuer Kellner (mit Knoepfen) und Gast (ohne).
 *
 * @param array    $r Ergebnis von kaatai_tisch_rechnung()
 * @param int|null $mein Platz des Gastes - wird hervorgehoben
 * @param callable|null $knoepfe function ($platz, $block) → HTML, nur beim Kellner
 */
function kaatai_tisch_rechnung_html($r, $mein = null, $knoepfe = null) {
	if (!$r['plaetze']) {
		return '';
	}
	// Geteilt wird auf die Plaetze, die noch zahlen - nicht auf die, die schon gegangen sind.
	$personen = count(array_filter($r['plaetze'], function ($b, $platz) { return $platz > 0 && !$b['bezahlt']; }, ARRAY_FILTER_USE_BOTH));
	$html     = '';
	foreach ($r['plaetze'] as $platz => $b) {
		$ich   = null !== $mein && $mein === $platz;
		$html .= '<div data-rechnung-platz="' . (int) $platz . '" style="border:' . ($ich ? '3px solid #1b1b1b' : '1px solid #e7e2da') . ';border-radius:10px;padding:8px 12px;margin:8px 0;' . ($b['bezahlt'] ? 'opacity:.6;' : '') . '">'
			. '<div style="display:flex;justify-content:space-between;gap:8px"><strong>' . esc_html(kaatai_tisch_platz_text($platz)) . ($ich ? ' · ' . esc_html__('you', 'kaatai-table') : '') . ($b['bezahlt'] ? ' · ✓ ' . esc_html__('paid', 'kaatai-table') : '') . '</strong>'
			. '<strong data-platz-summe>' . kaatai_tisch_preis($b['summe']) . '</strong></div><table style="margin:4px 0">';
		foreach ($b['zeilen'] as $z) {
			$html .= '<tr><td>' . (int) $z['menge'] . '× ' . esc_html($z['name']) . '</td><td class="zahl">' . kaatai_tisch_preis($z['betrag']) . '</td></tr>';
			if ($z['pfand'] > 0) {
				/* translators: %d: Anzahl. */
				$html .= '<tr><td class="leise">+ ' . esc_html(sprintf(_n('Deposit for %d can/bottle taken away', 'Deposit for %d cans/bottles taken away', $z['pfand_n'], 'kaatai-table'), $z['pfand_n'])) . '</td><td class="zahl">' . kaatai_tisch_preis($z['pfand']) . '</td></tr>';
			}
		}
		$steuer = array();
		foreach ($b['steuer'] as $p => $betrag) {
			/* translators: 1: Steuersatz, 2: Betrag. */
			$steuer[] = sprintf(__('incl. %1$s %% VAT %2$s', 'kaatai-table'), wc_format_localized_decimal((float) $p), wp_strip_all_tags(wc_price($betrag)));
		}
		$html .= '</table>' . ($steuer ? '<p class="leise" style="margin:0">' . esc_html(implode(' · ', $steuer)) . '</p>' : '');
		if (0 === $platz && $personen > 1 && !$b['bezahlt']) {
			// Auf den Cent: Wer den Rest traegt, steht dabei - sonst fehlte ein Cent (Review 0.7.0).
			$cent  = (int) round($b['summe'] * 100);
			$je    = intdiv($cent, $personen);
			$rest  = $cent - $je * $personen;
			$html .= '<p class="leise" style="margin:4px 0 0">' . esc_html($rest
				/* translators: 1: Anzahl Plaetze, 2: Betrag je Platz, 3: Anzahl mit einem Cent mehr, 4: Betrag. */
				? sprintf(__('Split evenly across %1$d open seats: %2$s each, %3$d of them %4$s', 'kaatai-table'), $personen, wp_strip_all_tags(wc_price($je / 100)), $rest, wp_strip_all_tags(wc_price(($je + 1) / 100)))
				/* translators: 1: Anzahl Plaetze, 2: Betrag je Platz. */
				: sprintf(__('Split evenly across %1$d open seats: %2$s each', 'kaatai-table'), $personen, wp_strip_all_tags(wc_price($je / 100)))) . '</p>';
		}
		$html .= $knoepfe ? $knoepfe($platz, $b) : '';
		$html .= '</div>';
	}
	return $html . '<table><tr><th>' . esc_html__('Table total', 'kaatai-table') . ($r['pfand'] > 0 ? ' ' . esc_html__('incl. deposit', 'kaatai-table') : '') . '</th><th class="zahl" data-rechnung-summe>' . kaatai_tisch_preis($r['summe']) . '</th></tr></table>'
		. '<p class="leise" style="margin:4px 0 0">' . esc_html__('Preview – you\'ll get the receipt at the register.', 'kaatai-table') . '</p>';
}

/* ==================================================================
   KELLNER: PLATZ UMSETZEN, PFAND, BEZAHLT
   ================================================================== */

/**
 * Eine Aenderung an einer Position der Rechnung. Aufgerufen in der Sperre
 * der Bestellung (service.php).
 *
 * @param string $was platz|pfand_plus|pfand_minus
 * @return bool
 */
function kaatai_tisch_posten_rechnung($order, $posten_id, $was, $wert = 0) {
	$posten = $order->get_items()[$posten_id] ?? null;
	if (!$posten || $order->get_meta('_kaatai_wartet')) {
		return false;
	}
	$rest = kaatai_tisch_rest($order, $posten);
	if ('platz' === $was) {
		$posten->update_meta_data('_kaatai_platz', (string) max(0, min(kaatai_tisch_plaetze((string) $order->get_meta('_kaatai_tisch')), (int) $wert)));
	} elseif ('pfand_plus' === $was || 'pfand_minus' === $was) {
		$mit = min($rest, (int) $posten->get_meta('_kaatai_pfand_mit'));
		if ((float) $posten->get_meta('_kaatai_pfand') <= 0 || ('pfand_plus' === $was ? $mit >= $rest : $mit < 1)) {
			return false;
		}
		$posten->update_meta_data('_kaatai_pfand_mit', (string) ($mit + ('pfand_plus' === $was ? 1 : -1)));
	} else {
		return false;
	}
	$posten->save();
	return true;
}

/**
 * Platz bezahlt (oder zurueck): Merkmal an allen Positionen dieses Platzes.
 * Eine neue Bestellung fuer den Platz bringt Positionen ohne Merkmal - der
 * Platz ist dann wieder offen, ohne dass jemand daran denken muss.
 */
function kaatai_tisch_platz_bezahlt($sitzung_id, $platz, $bezahlt, $kellner) {
	foreach (kaatai_tisch_bestellungen($sitzung_id) as $o) {
		if ($o->get_meta('_kaatai_wartet')) {
			continue;
		}
		// Gebuehren (Pfandzeilen alter Bestellungen) gehoeren dem Tisch - sie werden mit ihm bezahlt (Review 0.7.0).
		if (0 === (int) $platz && $o->get_fees()) {
			if ($bezahlt) {
				$o->update_meta_data('_kaatai_gebuehr_bezahlt', time() . '|' . $kellner);
			} else {
				$o->delete_meta_data('_kaatai_gebuehr_bezahlt');
			}
			$o->save_meta_data();
		}
		foreach ($o->get_items() as $posten) {
			if (kaatai_tisch_posten_platz($posten) !== (int) $platz) {
				continue;
			}
			if ($bezahlt) {
				$posten->update_meta_data('_kaatai_bezahlt', time() . '|' . $kellner);
			} else {
				$posten->delete_meta_data('_kaatai_bezahlt');
			}
			$posten->save();
		}
	}
}
