<?php
/**
 * Der laufende Abend: neue Bestellungen, Storno, „heute aus", Küchenpause (#179).
 *
 * Kahraman am 07.11.2026 nach dem ersten Test: Was muss in die Basis? Vier
 * Dinge, ohne die ein echter Betrieb nicht laeuft - und alle vier gehoeren in
 * die Hand des Kellners, nicht in den WP-Admin:
 *
 *   - Eine neue Bestellung faellt auf, bis jemand sie uebernommen hat. Die
 *     Mail an die Kueche allein reicht nicht: Spam, Verzoegerung, niemand am Pass.
 *   - Storno einer Position oder der ganzen Bestellung, sonst stimmt die Summe
 *     nicht, sobald sich ein Gast verklickt.
 *   - Ein Gericht „heute aus". Morgen ist es von selbst wieder da: Wer abends
 *     den Fisch streicht, denkt am naechsten Mittag nicht daran, ihn
 *     zurueckzuholen.
 *   - Kueche pausieren - fuer alle Bestellwege, denn es ist dieselbe Kueche.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

/* ==================================================================
   KUECHENPAUSE
   ================================================================== */

/** „Bis auf Weiteres" als Zeitpunkt - weit genug weg, um nie abzulaufen. */
const KAATAI_TISCH_PAUSE_OFFEN = 4102444800;

/**
 * Bis wann die Kueche pausiert - 0, wenn sie annimmt.
 *
 * @return int
 */
function kaatai_tisch_pause_bis() {
	$bis = (int) get_option('kaatai_tisch_pause', 0);
	return $bis > time() ? $bis : 0;
}

/**
 * @param int $minuten 0 hebt die Pause auf, -1 heisst „bis auf Weiteres".
 */
function kaatai_tisch_pause_setzen($minuten) {
	$minuten = (int) $minuten;
	if (0 === $minuten) {
		update_option('kaatai_tisch_pause', 0, true);
		return;
	}
	update_option('kaatai_tisch_pause', $minuten < 0 ? KAATAI_TISCH_PAUSE_OFFEN : time() + $minuten * MINUTE_IN_SECONDS, true);
}

/**
 * Der Satz fuer Gast und Shop.
 *
 * @return string Leer, wenn die Kueche annimmt.
 */
function kaatai_tisch_pause_text() {
	$bis = kaatai_tisch_pause_bis();
	if (!$bis) {
		return '';
	}
	if (KAATAI_TISCH_PAUSE_OFFEN === $bis) {
		return __('The kitchen isn\'t taking orders right now.', 'kaatai-table');
	}
	/* translators: %s: Uhrzeit. */
	return sprintf(__('The kitchen isn\'t taking orders right now – back at %s.', 'kaatai-table'), wp_date('H:i', $bis));
}

/*
 * IM WEBSHOP GREIFT DIE PAUSE BEIM ABSENDEN, nicht beim Hineinlegen: Wer in
 * der Pause stoebert und in zehn Minuten bestellt, soll seinen Korb behalten.
 * Ein `is_purchasable = false` haette ihn geleert - WooCommerce wirft solche
 * Posten beim naechsten Laden aus dem Korb.
 *
 * Zwei Kassen, zwei Haken: die klassische Kasse und die Block-Kasse (Store API).
 */
add_action('woocommerce_after_checkout_validation', function ($daten, $fehler) {
	$text = kaatai_tisch_pause_text();
	if ('' !== $text) {
		$fehler->add('kaatai_pause', $text);
	}
}, 10, 2);

add_action('woocommerce_store_api_cart_errors', function ($fehler) {
	$text = kaatai_tisch_pause_text();
	if ('' !== $text) {
		$fehler->add('kaatai_pause', $text);
	}
});

/** Der Hinweis oben auf jeder Shop-Seite, solange die Pause laeuft. */
add_action('wp_body_open', function () {
	$text = kaatai_tisch_pause_text();
	if ('' === $text) {
		return;
	}
	echo '<div class="kaatai-pause" role="status" style="background:#a32020;color:#fff;padding:10px 16px;text-align:center;font:600 16px/1.4 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif">' . esc_html($text) . '</div>';
});

/* ==================================================================
   GERICHT „HEUTE AUS"
   ================================================================== */

/**
 * Ist das Gericht heute ausgeschaltet?
 *
 * Gespeichert wird der GESCHAEFTSTAG, nicht ein Schalter:
 * `_kaatai_aus_am = 2026-11-07`. Am naechsten Geschaeftstag stimmt das Datum
 * nicht mehr, und das Gericht ist wieder da - ohne Cron, ohne Aufraeumen. Eine Variante fragt ihr Elterngericht: Ausgeschaltet
 * wird „Pizza Tonno", nicht ihre 26er-Groesse.
 *
 * @param WC_Product $produkt
 * @return bool
 */
function kaatai_tisch_ist_aus($produkt) {
	if (!$produkt instanceof WC_Product) {
		return false;
	}
	$id = $produkt->is_type('variation') ? $produkt->get_parent_id() : $produkt->get_id();
	return kaatai_tisch_geschaeftstag() === kaatai_tisch_aus_datum($id);
}

/**
 * Der Geschaeftstag: Er wechselt nicht um Mitternacht, sondern um 5 Uhr.
 *
 * Ein Lokal, das bis 1 Uhr offen hat, streicht um 22:30 den Fisch - und um
 * Mitternacht stand er sonst wieder auf der Karte (Review #180). Wer anders
 * schliesst, setzt die Stunde per Filter.
 *
 * @return string Y-m-d
 */
function kaatai_tisch_geschaeftstag() {
	$stunde = (int) apply_filters('kaatai_tisch_tageswechsel', 5);
	return wp_date('Y-m-d', time() - $stunde * HOUR_IN_SECONDS);
}

/**
 * Wann der laufende Geschaeftstag begann (Zeitstempel). Eine Tischsitzung von
 * davor schliesst sich von selbst (tische.php).
 *
 * @return int
 */
function kaatai_tisch_geschaeftstag_beginn() {
	$stunde = (int) apply_filters('kaatai_tisch_tageswechsel', 5);
	$tag    = new DateTime(kaatai_tisch_geschaeftstag() . ' 00:00:00', wp_timezone());
	return $tag->getTimestamp() + $stunde * HOUR_IN_SECONDS;
}

/**
 * Das gespeicherte Datum, je Anfrage einmal gelesen.
 *
 * WooCommerce fragt `is_purchasable` fuer jede Variante mehrfach (Varianten-
 * JSON, Korbpruefung, Liste); ohne Zwischenspeicher baute jede Frage das
 * Elterngericht neu auf (Review #180). get_post_meta statt wc_get_product:
 * Produkte liegen auch mit HPOS in der Beitragstabelle.
 *
 * @param int         $id
 * @param string|null $neu Nach dem Schalten den Zwischenspeicher nachziehen.
 * @return string
 */
function kaatai_tisch_aus_datum($id, $neu = null) {
	static $gelesen = array();
	$id = (int) $id;
	if (null !== $neu) {
		$gelesen[$id] = $neu;
	} elseif (!isset($gelesen[$id])) {
		$gelesen[$id] = (string) get_post_meta($id, '_kaatai_aus_am', true);
	}
	return $gelesen[$id];
}

/**
 * @param int  $produkt_id
 * @param bool $aus
 */
function kaatai_tisch_gericht_schalten($produkt_id, $aus) {
	$produkt = wc_get_product($produkt_id);
	if (!$produkt || $produkt->is_type('variation')) {
		return;
	}
	if ($aus) {
		$produkt->update_meta_data('_kaatai_aus_am', kaatai_tisch_geschaeftstag());
	} else {
		$produkt->delete_meta_data('_kaatai_aus_am');
	}
	$produkt->save_meta_data();
	kaatai_tisch_aus_datum($produkt->get_id(), $aus ? kaatai_tisch_geschaeftstag() : '');
	wc_delete_product_transients($produkt->get_id());
}

/*
 * NICHT KAUFBAR heisst hier wirklich: in keinem Bestellweg. WooCommerce
 * nimmt den Posten dann auch aus jedem Korb, in dem er schon liegt, und sagt
 * dem Gast warum - das ist bei einem gestrichenen Gericht richtig, anders als
 * bei der Pause oben.
 */
add_filter('woocommerce_is_purchasable', function ($kaufbar, $produkt) {
	return $kaufbar && !kaatai_tisch_ist_aus($produkt);
}, 20, 2);
add_filter('woocommerce_variation_is_purchasable', function ($kaufbar, $produkt) {
	return $kaufbar && !kaatai_tisch_ist_aus($produkt);
}, 20, 2);

/** Auf der Produktseite sagen, warum der Knopf fehlt. */
add_action('woocommerce_single_product_summary', function () {
	global $product;
	if (kaatai_tisch_ist_aus($product)) {
		echo '<p class="kaatai-heute-aus" style="font-weight:600;color:#a32020">' . esc_html__('Sorry, sold out today.', 'kaatai-table') . '</p>';
	}
}, 29);

/* ==================================================================
   PFAND JE POSTEN MERKEN
   ================================================================== */

/*
 * wc-simple-csv rechnet das Pfand als EINE Gebuehrenzeile fuer den ganzen
 * Korb und haelt den Betrag je Posten nur im Korb fest (`wcsc_pfand`). In der
 * Bestellung kommt er nicht an - der Storno einer Cola muss aber wissen, wie
 * viel Pfand mit zurueckgeht. Deshalb hier mitschreiben, mit dem Betrag von
 * damals, nicht mit dem von heute.
 */
add_action('woocommerce_checkout_create_order_line_item', function ($posten, $schluessel, $werte) {
	if (!empty($werte['wcsc_pfand'])) {
		$posten->add_meta_data('_kaatai_pfand', wc_format_decimal($werte['wcsc_pfand']), true);
	}
}, 10, 3);

/*
 * Und die Pfandzeile selbst markieren, solange sie noch im Korb erkennbar ist.
 * Spaeter am uebersetzten Namen zu suchen, scheitert, sobald Bestellung und
 * Storno in verschiedenen Sprachen laufen (Review #180). Hier vergleicht die
 * Gebuehr-ID mit dem Namen aus derselben Anfrage.
 */
add_action('woocommerce_checkout_create_order_fee_item', function ($posten, $schluessel, $gebuehr) {
	if (isset($gebuehr->id) && sanitize_title(kaatai_tisch_pfand_name()) === $gebuehr->id) {
		$posten->add_meta_data('_kaatai_pfand_zeile', '1', true);
	}
}, 10, 3);

/**
 * Name der Pfandgebuehr, wie wc-simple-csv sie anlegt - in dessen Uebersetzung.
 * Ueber das Uebersetzungsobjekt statt __() mit fremder Text-Domain (Plugin Check).
 */
function kaatai_tisch_pfand_name() {
	$name = get_translations_for_domain('wc-simple-csv')->translate('Pfand');
	// Wie __(): auch Umbenennungen per gettext-Filter (Loco Translate, Say What) gelten (Review 1.0.0).
	$name = apply_filters('gettext', $name, 'Pfand', 'wc-simple-csv'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core-Filter, wie ihn __() ausloest.
	$name = apply_filters('gettext_wc-simple-csv', $name, 'Pfand', 'wc-simple-csv'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core-Filter, wie ihn __() ausloest.
	return (string) apply_filters('kaatai_tisch_pfand_name', $name);
}

/**
 * Die Pfandzeile einer Bestellung - an der Markierung, sonst am Namen
 * (Bestellungen von vor 0.3.0).
 *
 * @return WC_Order_Item_Fee|null
 */
function kaatai_tisch_pfand_zeile($order) {
	$name = null;
	foreach ($order->get_fees() as $gebuehr) {
		if ($gebuehr->get_meta('_kaatai_pfand_zeile')) {
			return $gebuehr;
		}
		if (null === $name && kaatai_tisch_pfand_name() === $gebuehr->get_name()) {
			$name = $gebuehr;
		}
	}
	return $name;
}

/* ==================================================================
   NEUE BESTELLUNGEN
   ================================================================== */

/**
 * Bestellungen an offenen Tischen, die noch niemand uebernommen hat.
 *
 * @param array<string, array{id:string}> $sitzungen
 * @return WC_Order[] Aelteste zuerst.
 */
function kaatai_tisch_neue_bestellungen($sitzungen, $nur_ids = false) {
	if (!$sitzungen) {
		return array();
	}
	// Eine Abfrage fuer alle offenen Tische statt einer je Tisch (Review #180).
	return wc_get_orders(array(
		'limit'      => -1,
		'status'     => array('processing', 'completed', 'on-hold'),
		'orderby'    => 'date',
		'order'      => 'ASC',
		'return'     => $nur_ids ? 'ids' : 'objects',
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array('key' => '_kaatai_sitzung', 'value' => array_values(wp_list_pluck($sitzungen, 'id')), 'compare' => 'IN'),
			array('key' => '_kaatai_gesehen', 'compare' => 'NOT EXISTS'),
			// Was vom Gaeste-Tablet auf den Kellner wartet, steht in eigener Liste.
			array('key' => '_kaatai_wartet', 'compare' => 'NOT EXISTS'),
		),
	));
}

/**
 * Bestellungen vom Gaeste-Tablet, die auf die Bestaetigung des Kellners warten.
 *
 * @return WC_Order[]|int[]
 */
function kaatai_tisch_wartende($sitzungen, $nur_ids = false) {
	if (!$sitzungen) {
		return array();
	}
	return wc_get_orders(array(
		'limit'      => -1,
		'status'     => array('on-hold'),
		'orderby'    => 'date',
		'order'      => 'ASC',
		'return'     => $nur_ids ? 'ids' : 'objects',
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array('key' => '_kaatai_sitzung', 'value' => array_values(wp_list_pluck($sitzungen, 'id')), 'compare' => 'IN'),
			array('key' => '_kaatai_wartet', 'compare' => 'EXISTS'),
		),
	));
}

/** Die Marke eines Rufs - fuer den Stand und fuer die Zeile in der Service-Ansicht. */
function kaatai_tisch_ruf_marke($nr, $r) {
	// Der LETZTE Druck in der Marke: Ruft der Gast noch einmal, ist es eine neue Marke - es piept wieder.
	return 'r' . $nr . '-' . $r['art'] . '-' . $r['zuletzt'];
}

/**
 * Alles Offene, das das Tablet melden muss (bis 0.7.4 kaatai_tisch_stand(), nur
 * die Marken): neue Bestellungen (n), wartende vom Gaeste-Tablet (w), Rufe (r).
 * Je Meldung Marke (m), Art fuer den Piep-Plan
 * (a: bestellung, kellner, zahlen) und seit wann es offen ist (s, Unix-Zeit).
 *
 * „Seit" kommt vom Server, nicht vom Tablet: Ein Neuladen oder ein gesperrtes
 * iPad setzt die Piep-Stufen so nicht zurueck (0.8.0). Bei einem Ruf zaehlt der
 * ERSTE Druck - der Gast wartet seitdem, auch wenn er noch einmal drueckt.
 *
 * @return array<int, array{m:string, a:string, s:int}>
 */
function kaatai_tisch_meldungen($sitzungen, $neu = null, $wartet = null, $rufe = null) {
	$raus = array();
	$seit = function ($o) {
		$d = $o->get_date_created();
		return $d ? $d->getTimestamp() : time();
	};
	foreach (null === $neu ? kaatai_tisch_neue_bestellungen($sitzungen) : $neu as $o) {
		$raus[] = array('m' => 'n' . $o->get_id(), 'a' => 'bestellung', 's' => $seit($o));
	}
	foreach (null === $wartet ? kaatai_tisch_wartende($sitzungen) : $wartet as $o) {
		$raus[] = array('m' => 'w' . $o->get_id(), 'a' => 'bestellung', 's' => $seit($o));
	}
	foreach (null === $rufe ? kaatai_tisch_rufe($sitzungen) : $rufe as $nr => $r) {
		$raus[] = array('m' => kaatai_tisch_ruf_marke($nr, $r), 'a' => $r['art'], 's' => (int) $r['zeit']);
	}
	// Liefer- und Abholbestellungen, die auf Annehmen warten (1.3.0, #231) - piepen wie eine Tischbestellung.
	foreach (kaatai_tisch_web_offen() as $o) {
		$raus[] = array('m' => 'l' . $o->get_id(), 'a' => 'bestellung', 's' => $seit($o));
	}
	return $raus;
}

/**
 * PIEP-STUFEN (0.8.0, Kahraman 11.11.2026): je Art, wann eine liegengebliebene
 * Meldung noch einmal piept. Stufe 1 ist der Piep beim Eingang. Stufe 2
 * (Minuten): einmal erneut piepen, die Zeile blinkt. Stufe 3 (Minuten): alle
 * `abstand` Sekunden, bis jemand sie erledigt. 0 Minuten schaltet die Stufe ab.
 *
 * Startwerte aus der Absprache vom 11.11.2026: 2 Minuten, 5 Minuten, 30 Sekunden.
 *
 * @return array<string, array{stufe2:int, stufe3:int, abstand:int}>
 */
function kaatai_tisch_piepplan() {
	$plan = array();
	$alt  = (array) get_option('kaatai_tisch_piepplan', array());
	foreach (kaatai_tisch_piep_arten() as $art => $name) {
		$p = isset($alt[$art]) && is_array($alt[$art]) ? $alt[$art] : array();
		$plan[$art] = kaatai_tisch_piepstufe_pruefen($p['stufe2'] ?? 2, $p['stufe3'] ?? 5, $p['abstand'] ?? 30);
	}
	return $plan;
}

/** Die Arten im Piep-Plan, mit dem Muster beim Eingang (Anzahl Toene). */
function kaatai_tisch_piep_arten() {
	return array(
		'bestellung' => array(__('New order', 'kaatai-table'), 1),
		'kellner'    => array(__('Table is calling', 'kaatai-table'), 2),
		'zahlen'     => array(__('Table wants to pay', 'kaatai-table'), 3),
	);
}

/**
 * Werte in sinnvolle Grenzen: Stufe 3 nach Stufe 2, Abstand mindestens 15 s
 * (das Tablet fragt alle 15 s nach), hoechstens zwei Stunden.
 */
function kaatai_tisch_piepstufe_pruefen($stufe2, $stufe3, $abstand) {
	// Stufe 2 hoechstens 119: Stufe 3 muss danach noch Platz haben, sonst stuende 121 im Feld (max 120) und das Formular liesse sich nicht mehr speichern (Review 0.8.0).
	$stufe2 = min(119, max(0, (int) $stufe2));
	$stufe3 = min(120, max(0, (int) $stufe3));
	if ($stufe2 && $stufe3 && $stufe3 <= $stufe2) {
		$stufe3 = $stufe2 + 1;
	}
	return array('stufe2' => $stufe2, 'stufe3' => $stufe3, 'abstand' => min(600, max(15, (int) $abstand)));
}

function kaatai_tisch_als_gesehen($order, $kellner) {
	if ($order->get_meta('_kaatai_gesehen')) {
		return;
	}
	$order->update_meta_data('_kaatai_gesehen', time() . '|' . $kellner);
	$order->save_meta_data();
}

/*
 * GEBRACHT JE GERICHT (0.6.0, Kahraman 09.11.2026): „Gebracht" hing bis 0.5.x an
 * der ganzen Bestellung. Bringt der Kellner zwei von drei Gerichten, stand dort
 * entweder „kommt noch" oder alles als gebracht. Jetzt zaehlt jede Position die
 * gebrachten Stuecke (`_kaatai_gebracht` am Posten, dazu die Zeit des letzten in
 * `_kaatai_gebracht_zeit`).
 *
 * Offen = Rest (bestellt minus storniert) minus gebracht. Ein Storno nimmt
 * zuerst ein Stueck, das noch NICHT am Tisch ist (die Kueche streicht es); wer
 * ein gebrachtes zuruecknimmt (Reklamation), sagt es mit dem eigenen Knopf -
 * dann sinkt auch die Zahl der gebrachten (Review 0.6.0: sonst galt die
 * fehlende zweite Cola als gebracht).
 *
 * „Ganz gebracht" wird nicht nur gestempelt, sondern aus dem Stand abgeleitet:
 * Jeder Weg, der Stuecke wegnimmt (Storno am Tablet, Erstattung im Admin),
 * kann eine Bestellung vollstaendig machen, ohne daran zu denken.
 */

/**
 * Stand je Posten - einmal berechnet, fuer Anzeige und Entscheidungen.
 *
 * @return array<int, array{rest:int, gebracht:int, offen:int}>
 */
function kaatai_tisch_posten_stand($order) {
	$alt   = (bool) $order->get_meta('_kaatai_gebracht'); // Bestellungen von vor 0.6.0: ganz gebracht
	$stand = array();
	foreach ($order->get_items() as $id => $posten) {
		$rest = kaatai_tisch_rest($order, $posten);
		$wert = $posten->get_meta('_kaatai_gebracht');
		$gebr = '' === $wert ? ($alt ? $rest : 0) : min($rest, max(0, (int) $wert));
		$stand[(int) $id] = array('rest' => $rest, 'gebracht' => $gebr, 'offen' => $rest - $gebr);
	}
	return $stand;
}

/** Offene Stuecke der ganzen Bestellung (ohne Gebuehren). */
function kaatai_tisch_offen($order, $stand = null) {
	return array_sum(array_column(null === $stand ? kaatai_tisch_posten_stand($order) : $stand, 'offen'));
}

/**
 * Ein Stueck eines Postens gebracht. Aufgerufen in der Sperre der Bestellung
 * (kaatai_tisch_in_sperre); Doppeltipps faengt die Formular-Kennung ab.
 *
 * @return bool Ob gezaehlt wurde.
 */
function kaatai_tisch_posten_bringen($order, $posten_id, $kellner) {
	if ($order->get_meta('_kaatai_wartet')) {
		return false;
	}
	$stand  = kaatai_tisch_posten_stand($order);
	$posten = $order->get_items()[$posten_id] ?? null;
	if (!$posten || empty($stand[(int) $posten_id]['offen'])) {
		return false;
	}
	$posten->update_meta_data('_kaatai_gebracht', (string) ($stand[(int) $posten_id]['gebracht'] + 1));
	$posten->update_meta_data('_kaatai_gebracht_zeit', time() . '|' . $kellner);
	$posten->save();
	kaatai_tisch_als_gesehen($order, $kellner);
	return true;
}

/**
 * Ein GEBRACHTES Stueck wurde storniert (Reklamation): Die Zahl der gebrachten
 * sinkt mit - das Stueck, das noch fehlt, bleibt offen. Nach dem Storno aufrufen.
 */
function kaatai_tisch_posten_gebracht_zurueck($order, $posten_id, $gebracht_vorher) {
	$posten = $order->get_items()[$posten_id] ?? null;
	if ($posten) {
		$posten->update_meta_data('_kaatai_gebracht', (string) max(0, (int) $gebracht_vorher - 1));
		$posten->save();
	}
}

/**
 * Die ganze Bestellung gebracht. Der Gast sieht es unter „Schon bestellt".
 * Wer bringt, hat sie auch gesehen - „Übernommen" erledigt sich mit.
 */
function kaatai_tisch_als_gebracht($order, $kellner) {
	if ($order->get_meta('_kaatai_wartet')) {
		return false;
	}
	$stand = kaatai_tisch_posten_stand($order);
	if (0 === kaatai_tisch_offen($order, $stand)) {
		return false;
	}
	foreach ($order->get_items() as $id => $posten) {
		if ($stand[(int) $id]['offen'] > 0) {
			$posten->update_meta_data('_kaatai_gebracht', (string) $stand[(int) $id]['rest']);
			$posten->update_meta_data('_kaatai_gebracht_zeit', time() . '|' . $kellner);
			$posten->save();
		}
	}
	kaatai_tisch_als_gesehen($order, $kellner);
	return true;
}

/**
 * Wann ganz gebracht, als Zeitstempel - 0 heißt: noch nicht (vollständig).
 * Abgeleitet: nichts mehr offen und mindestens ein Stueck gebracht → Zeit des
 * letzten. Bestellungen von vor 0.6.0 tragen den Stempel am Auftrag.
 */
function kaatai_tisch_gebracht_um($order, $stand = null) {
	if ($order->get_meta('_kaatai_wartet')) {
		return 0;
	}
	$stand = null === $stand ? kaatai_tisch_posten_stand($order) : $stand;
	if (!$stand || kaatai_tisch_offen($order, $stand) > 0 || 0 === array_sum(array_column($stand, 'gebracht'))) {
		return 0;
	}
	$zeit = (int) strtok((string) $order->get_meta('_kaatai_gebracht'), '|');
	foreach ($order->get_items() as $posten) {
		$zeit = max($zeit, (int) strtok((string) $posten->get_meta('_kaatai_gebracht_zeit'), '|'));
	}
	return $zeit;
}

/**
 * Eine Aenderung je Bestellung zur Zeit (Storno, Bestaetigen, Bringen): Der
 * zweite Tipp wartet hoechstens 5 s auf den ersten. Die Sperre wird auch bei
 * einem Fehler freigegeben.
 *
 * @return mixed|WP_Error Ergebnis von $tun, oder WP_Error('laeuft').
 */
function kaatai_tisch_in_sperre($order_id, $tun) {
	$sperre = 'kaatai_tisch_sperre_storno_' . (int) $order_id;
	for ($i = 0; $i < 25 && !kaatai_tisch_sperre_nehmen($sperre, 30); $i++) {
		usleep(200000);
	}
	if (25 === $i) {
		return new WP_Error('laeuft', '');
	}
	try {
		return $tun();
	} finally {
		kaatai_tisch_zeile_loeschen($sperre);
	}
}

/* ==================================================================
   STORNO
   ================================================================== */

/**
 * Eine Tischbestellung, die der Service noch aendern darf: Sie gehoert zu
 * einem OFFENEN Tisch. Nach dem Schliessen ist abgerechnet - wer dann noch
 * etwas zuruecknimmt, tut es in der Kasse, nicht hier.
 *
 * @param int $order_id
 * @return WC_Order|null
 */
function kaatai_tisch_aenderbare_bestellung($order_id) {
	$order = wc_get_order((int) $order_id);
	if (!$order instanceof WC_Order || !in_array($order->get_status(), array('processing', 'completed', 'on-hold'), true)) {
		return null;
	}
	$nr      = (string) $order->get_meta('_kaatai_tisch');
	$sitzung = '' === $nr ? null : kaatai_tisch_sitzung($nr);
	return $sitzung && $sitzung['id'] === (string) $order->get_meta('_kaatai_sitzung') ? $order : null;
}

/**
 * Wie viel von einem Posten noch steht (bestellt minus storniert).
 */
function kaatai_tisch_rest($order, $posten) {
	return (int) $posten->get_quantity() - abs((int) $order->get_qty_refunded_for_item($posten->get_id()));
}

/**
 * Ein Stueck eines Postens stornieren - als Teilerstattung.
 *
 * Eine Erstattung statt einer geaenderten Menge: Die Bestellung bleibt, wie
 * der Gast sie geschickt hat, und daneben steht, was zurueckging, von wem und
 * wann. Fuer die Kasse (und jede Pruefung) ist das die ehrlichere Spur.
 * Lager zurueck, Geld fliesst keins (`refund_payment` aus): Bezahlt wird erst
 * am Ende an der Kasse.
 *
 * Das letzte Stueck der ganzen Bestellung storniert die Bestellung: Eine
 * Bestellung ohne Inhalt gehoert nicht mehr in die Liste, und Rundungsreste
 * der Teilerstattungen bleiben so nicht als 0,01 EUR stehen.
 *
 * DOPPELT GETIPPT IST NICHT ZWEIMAL STORNIERT. Das Formular schickt mit, wie
 * viele Stuecke es gesehen hat ($erwartet). Steht inzwischen weniger da, hat
 * der erste Tipp schon gewirkt - der zweite wird abgewiesen, auch wenn er erst
 * nach dem ersten ankommt. Gleichzeitige Tipps faengt die Sperre im Aufrufer.
 *
 * @param int|null $erwartet Rest, den der Kellner sah; null = nicht pruefen.
 * @return array{bon:bool}|WP_Error
 */
function kaatai_tisch_storno_position($order, $posten_id, $kellner, $erwartet = null) {
	$posten = $order->get_item((int) $posten_id);
	/*
	 * get_item() laedt JEDEN Posten aus der Datenbank, auch den einer fremden
	 * Bestellung - und berechnete dann deren Preis auf diese (Review #180).
	 */
	if (!$posten instanceof WC_Order_Item_Product || (int) $posten->get_order_id() !== (int) $order->get_id()
		|| kaatai_tisch_rest($order, $posten) < 1
		|| (null !== $erwartet && kaatai_tisch_rest($order, $posten) !== (int) $erwartet)) {
		return new WP_Error('posten', __('This item has already been voided.', 'kaatai-table'));
	}

	$gesamt = 0;
	foreach ($order->get_items() as $p) {
		$gesamt += kaatai_tisch_rest($order, $p);
	}
	if ($gesamt <= 1) {
		return kaatai_tisch_storno_bestellung($order, $kellner);
	}

	$rest_vorher = kaatai_tisch_rest($order, $posten);
	$stellen     = wc_get_price_decimals();

	/*
	 * Ein Stueck = was vom Posten noch offen ist, geteilt durch die Stuecke,
	 * die noch stehen. So verteilt sich jeder Rundungscent auf die uebrigen
	 * Stuecke, und das letzte bekommt genau den Rest.
	 */
	$netto = round(((float) $posten->get_total() - abs((float) $order->get_total_refunded_for_item($posten->get_id()))) / $rest_vorher, $stellen);
	$steuer = array();
	$taxes  = $posten->get_taxes();
	foreach ((array) ($taxes['total'] ?? array()) as $satz => $betrag) {
		if ('' === $betrag) {
			continue;
		}
		$steuer[$satz] = round(((float) $betrag - abs((float) $order->get_tax_refunded_for_item($posten->get_id(), $satz))) / $rest_vorher, $stellen);
	}
	$zeilen = array($posten->get_id() => array('qty' => 1, 'refund_total' => $netto, 'refund_tax' => $steuer));
	$betrag = $netto + array_sum($steuer);

	/*
	 * Das Pfand geht mit. Es steht als eine Gebuehrenzeile fuer die ganze
	 * Bestellung (wc-simple-csv); erstattet wird der Anteil dieses Stuecks,
	 * hoechstens was von der Zeile noch uebrig ist - aufgeteilt in Netto und
	 * Steuer im Verhaeltnis der Zeile.
	 */
	$pfand   = (float) $posten->get_meta('_kaatai_pfand');
	$gebuehr = $pfand > 0 ? kaatai_tisch_pfand_zeile($order) : null;
	if ($gebuehr) {
		$saetze = array_keys((array) ($gebuehr->get_taxes()['total'] ?? array()));
		$brutto = (float) $gebuehr->get_total() + (float) $gebuehr->get_total_tax();
		$rest   = $brutto - abs((float) $order->get_total_refunded_for_item($gebuehr->get_id(), 'fee'));
		foreach ($saetze as $satz) {
			$rest -= abs((float) $order->get_tax_refunded_for_item($gebuehr->get_id(), $satz, 'fee'));
		}
		/*
		 * `_kaatai_pfand` ist der gepflegte Wert: brutto, wenn der Shop Preise
		 * mit Steuer fuehrt, sonst netto - wc-simple-csv schlaegt die Steuer
		 * dann erst in der Gebuehr auf (class-pfand.php, Review #180).
		 */
		$je_stueck = wc_prices_include_tax() || (float) $gebuehr->get_total() <= 0 ? $pfand : $pfand * $brutto / (float) $gebuehr->get_total();
		$anteil    = min($je_stueck, $rest);
		if ($brutto > 0 && $anteil > 0) {
			$g_steuer = array();
			foreach ((array) $gebuehr->get_taxes()['total'] as $satz => $wert) {
				$g_steuer[$satz] = round($anteil * (float) $wert / $brutto, $stellen);
			}
			$g_netto = round($anteil - array_sum($g_steuer), $stellen);
			$zeilen[$gebuehr->get_id()] = array('qty' => 0, 'refund_total' => $g_netto, 'refund_tax' => $g_steuer);
			$betrag += $g_netto + array_sum($g_steuer);
		}
	}

	/*
	 * Mehr als offen ist, geht nicht zu erstatten - auch 0,00 ist erlaubt:
	 * ein Leitungswasser fuer 0 EUR, ein Gutschein ueber alles. Die Erstattung
	 * traegt dann nur die Menge und bucht das Lager zurueck (Review #180).
	 */
	$offen = max(0.0, (float) $order->get_remaining_refund_amount());

	$bon = kaatai_tisch_bon_zeile($order, $posten->get_id(), 1);
	$erstattung = wc_create_refund(array(
		'order_id'       => $order->get_id(),
		'amount'         => wc_format_decimal(min($betrag, $offen), $stellen),
		/* translators: 1: Kellner, 2: Gericht. */
		'reason'         => sprintf(__('Voided at the table by %1$s: 1× %2$s', 'kaatai-table'), $kellner, $posten->get_name()),
		'line_items'     => $zeilen,
		'refund_payment' => false,
		'restock_items'  => true,
	));
	if (is_wp_error($erstattung)) {
		return $erstattung;
	}
	$order = wc_get_order($order->get_id());
	kaatai_tisch_als_gesehen($order, $kellner);
	return array('bon' => kaatai_tisch_storno_bon($order, $bon ? array($bon) : array()));
}

/**
 * Das Ergebnis eines Stornos merken - an der Kennung des Formulars.
 *
 * Fuer den zweiten Tipp eines Doppeltipps: Er schickt DIESELBE Kennung und
 * bekommt dieselbe Antwort wie der erste, samt der Auskunft, ob ein
 * Storno-Bon rausging. Ein Storno von einem anderen Tablet hat eine andere
 * Kennung und wird nicht faelschlich als „erledigt" gemeldet (Review #180).
 *
 * @param string $einmal Kennung des Formulars.
 * @param array{bon:bool} $ergebnis
 */
function kaatai_tisch_storno_merken($einmal, $ergebnis) {
	global $wpdb;
	if ('' === $einmal) {
		return;
	}
	/*
	 * Eigene Zeile, direkt gelesen - kein Transient: Der zweite Tipp fragt am
	 * Anfang schon einmal nach, und WordPress merkt sich „gibt es nicht" fuer
	 * den Rest seiner Anfrage. Nach dem Warten auf die Sperre saehe er das
	 * Ergebnis des ersten Tipps nie (gemessen 07.11.2026, Abnahme 10e).
	 * Wert: Zeitpunkt|Bon. Zeilen aelter als zehn Minuten raeumt jeder Aufruf weg.
	 */
	kaatai_tisch_zeile_anlegen('kaatai_tisch_storno_erg_' . $einmal, time() . '|' . ($ergebnis['bon'] ? '1' : '0'));
	$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
		$wpdb->esc_like('kaatai_tisch_storno_erg_') . '%',
		time() - 10 * MINUTE_IN_SECONDS
	));
}

/**
 * @return array{bon:bool}|null Das Ergebnis, wenn genau dieses Formular schon storniert hat.
 */
function kaatai_tisch_storno_schon($einmal) {
	$wert = '' === $einmal ? null : kaatai_tisch_zeile_lesen('kaatai_tisch_storno_erg_' . $einmal);
	if (null === $wert) {
		return null;
	}
	$teile = explode('|', $wert);
	return array('bon' => '1' === ($teile[1] ?? ''));
}

/*
 * „TEILWEISE ERSTATTET", SOLANGE NOCH EIN STUECK STEHT. WooCommerce misst am
 * Geld: Ist nichts mehr offen (0-EUR-Posten, Gutschein, Rundung), gilt die
 * Bestellung als ganz erstattet und kippt auf „refunded" - dann fiele sie aus
 * Liste, Summe und Storno, obwohl am Tisch noch etwas steht. Bei einer
 * Tischbestellung zaehlen die Stuecke.
 */
add_filter('woocommerce_order_is_partially_refunded', function ($teilweise, $order_id) {
	$order = wc_get_order($order_id);
	if ($teilweise || !$order || '' === (string) $order->get_meta('_kaatai_tisch')) {
		return $teilweise;
	}
	foreach ($order->get_items() as $p) {
		if (kaatai_tisch_rest($order, $p) > 0) {
			return true;
		}
	}
	return false;
}, 10, 2);

/**
 * Die ganze Bestellung stornieren.
 *
 * `cancelled` statt einer Erstattung ueber alles: WooCommerce bucht das Lager
 * zurueck (nur was noch nicht per Teilstorno zurueck ist, `_reduced_stock`),
 * und die Bestellung faellt aus Liste und Summe.
 *
 * @return array{bon:bool}
 */
function kaatai_tisch_storno_bestellung($order, $kellner) {
	$bon = array();
	foreach ($order->get_items() as $p) {
		$rest = kaatai_tisch_rest($order, $p);
		$z    = $rest > 0 ? kaatai_tisch_bon_zeile($order, $p->get_id(), $rest) : null;
		if ($z) {
			$bon[] = $z;
		}
	}
	kaatai_tisch_als_gesehen($order, $kellner);
	/*
	 * Ohne die WooCommerce-Mail „Stornierte Bestellung": Sie traegt Preise,
	 * geht an den Betrieb und laege in der Kueche neben dem Storno-Bon - bei
	 * jedem Storno am Tisch eine Mail mehr, die mit einem Bon verwechselt wird
	 * (Review #180).
	 */
	$order->update_meta_data('_kaatai_storno_am_tisch', time());
	/* translators: %s: Kellner. */
	$order->update_status('cancelled', sprintf(__('Voided at the table by %s.', 'kaatai-table'), $kellner));
	return array('bon' => kaatai_tisch_storno_bon($order, $bon));
}

/*
 * Am Merker der Bestellung, nicht nur fuer die Dauer des Aufrufs: Schickt ein
 * Shop seine Mails verzoegert (`woocommerce_defer_transactional_emails`),
 * fragt WooCommerce erst bei `shutdown` - ein vorher wieder entfernter Filter
 * kaeme zu spaet (Review #180).
 */
add_filter('woocommerce_email_enabled_cancelled_order', function ($an, $order) {
	return $order instanceof WC_Order && $order->get_meta('_kaatai_storno_am_tisch') ? false : $an;
}, 99, 2);

/*
 * „Neue Bestellung" an den Betrieb NICHT fuer eine Auswahl vom Gaeste-Tablet,
 * die noch auf den Kellner wartet: WooCommerce schickt sie schon bei
 * pending -> on-hold, auch fuer Bestellungen, die der Kellner danach verwirft
 * (Review #182). Beim Bestaetigen schickt service.php sie nach.
 */
add_filter('woocommerce_email_enabled_new_order', function ($an, $order) {
	return $order instanceof WC_Order && $order->get_meta('_kaatai_wartet') ? false : $an;
}, 99, 2);

/**
 * Eine Position im Format des Kuechenbons, mit der stornierten Menge.
 *
 * @return array|null
 */
function kaatai_tisch_bon_zeile($order, $posten_id, $menge) {
	foreach (kaatai_tisch_kuechenbon_positionen($order) as $p) {
		if ((int) $p['id'] === (int) $posten_id) {
			$p['menge'] = (int) $menge;
			return $p;
		}
	}
	return null;
}

/**
 * Die Kueche erfaehrt vom Storno - aber nur, wenn sie den Bon bekommen hat.
 *
 * @return bool Ob ein Storno-Bon rausging. Der Kellner muss es wissen: Ohne
 *              Bon geht er selbst in die Kueche (Review #180).
 */
function kaatai_tisch_storno_bon($order, $positionen) {
	if (!$positionen || !$order->get_meta('_kaatai_kuechenbon_gesendet') || !function_exists('WC')) {
		return false;
	}
	$mails = WC()->mailer()->get_emails();
	return isset($mails['Kaatai_Tisch_Email_Kuechenbon']) && $mails['Kaatai_Tisch_Email_Kuechenbon']->storno_senden($order, $positionen);
}
