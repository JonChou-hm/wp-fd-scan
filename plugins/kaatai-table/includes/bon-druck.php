<?php
/**
 * BON DRUCKEN (1.4.0, Kahraman 17.11.2026): Der Kellner druckt den Bon einer
 * Tischbestellung aus der Service-Ansicht - auf jedem Drucker, den das Tablet
 * kennt (AirPrint, am Brother im Labor ueber den Druckdienst des NAS).
 *
 * GENAU EIN BON JE BESTELLUNG. Kahraman: „der Kellner soll keine Gelegenheit
 * bekommen, diesen Bon immer wieder aufs Neue zu drucken". Ein zweiter Bon
 * heisst in der Kueche: zweimal gekocht. Deshalb gilt der Bon als gedruckt und
 * an die Kueche uebergeben, sobald die Druckseite ausgeliefert wird - nicht
 * erst, wenn das Tablet „fertig" meldet. Ob und wann iOS `afterprint` meldet,
 * entscheidet das Geraet; der Server entscheidet vorher und einmal.
 *
 *   _kaatai_bon_gedruckt   Zeitpunkt|Kellner, an der Bestellung
 *   kaatai_tisch_bd_<id>   eigene Zeile per INSERT IGNORE - zwei Tablets, ein
 *                          Doppeltipp oder ein Neuladen der Druckseite bekommen
 *                          nur EINMAL den Bon (Aufraeumen nach 2 Tagen in
 *                          kaatai_tisch_res_aufraeumen)
 *
 * Die Druckseite ist die Antwort auf das POST-Formular selbst, keine eigene
 * Adresse: Es gibt keinen Link, den man ein zweites Mal oeffnen koennte.
 * Neuladen schickt das Formular erneut und bekommt „schon gedruckt".
 *
 * KEINE PREISE, wie beim Kuechenbon per Mail (kuechenbon.php): dieselben
 * Positionen, dieselben Optionen. Gedruckt wird, was noch steht - ein vor dem
 * Druck storniertes Stueck kocht niemand.
 *
 * @package kaatai-table
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Schon gedruckt? Dann Zeitpunkt und Kellner.
 *
 * @param WC_Order $order
 * @return array{zeit:int, von:string}|null
 */
function kaatai_tisch_bon_gedruckt($order) {
	$wert = (string) $order->get_meta('_kaatai_bon_gedruckt');
	if ('' === $wert) {
		return null;
	}
	$teile = explode('|', $wert, 2);
	return array('zeit' => (int) $teile[0], 'von' => isset($teile[1]) ? $teile[1] : '');
}

/**
 * Knopf „Bon drucken" - oder, wenn er schon gedruckt ist, nur noch der Vermerk.
 *
 * @param WC_Order $order
 * @return string
 */
function kaatai_tisch_bon_knopf($order) {
	$bon = kaatai_tisch_bon_gedruckt($order);
	if ($bon) {
		return '<span data-bon-gedruckt style="display:inline-block;margin:4px 4px 4px 0;color:#2f7d32;font-weight:600">🖨 '
			. esc_html(sprintf(
				/* translators: 1: time, 2: staff member name. */
				__('Ticket printed %1$s (%2$s) – handed to the kitchen', 'kaatai-table'),
				kaatai_tisch_uhrzeit($bon['zeit']),
				$bon['von']
			)) . '</span> ';
	}
	return kaatai_tisch_service_knopf('bon_drucken', array('bestellung' => (string) $order->get_id()), '🖨 ' . __('Print ticket', 'kaatai-table'));
}

/**
 * Die Antwort auf „Bon drucken": einmal der Bon, danach nur der Vermerk.
 * Beendet die Anfrage.
 *
 * @param string              $kellner Angemeldeter Kellner - ohne geht nichts.
 * @param array<string,mixed> $post    Felder aus kaatai_tisch_post(), Nonce schon geprueft und bereinigt.
 */
function kaatai_tisch_bon_drucken_seite($kellner, $post) {
	if ('' === $kellner) {
		wp_safe_redirect(kaatai_tisch_url('service'));
		exit;
	}
	$zurueck = kaatai_tisch_service_adresse(array(
		'tisch' => preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($post['zurueck_tisch'] ?? '')),
		'karte' => !empty($post['zurueck_karte']),
		'res'   => !empty($post['zurueck_res']),
	));
	$link  = '<p class="kaatai-bon-weg"><a class="knopf knopf--hell" href="' . esc_url($zurueck) . '">' . esc_html__('Back to the staff view', 'kaatai-table') . '</a></p>';
	$order = kaatai_tisch_aenderbare_bestellung((int) ($post['bestellung'] ?? 0));

	// Nur, was in der Kueche ist: nicht die wartende vom Gaeste-Tablet, nicht die eines geschlossenen Tisches.
	if (!$order || $order->get_meta('_kaatai_wartet')) {
		kaatai_tisch_seite_ausgeben(__('Print ticket', 'kaatai-table'), '<p class="warnung">' . esc_html__('No ticket – the order isn\'t in the kitchen (waiting for confirmation, or the table is closed).', 'kaatai-table') . '</p>' . $link);
	}
	$bon = kaatai_tisch_bon_gedruckt($order);
	if (!$bon && kaatai_tisch_zeile_anlegen('kaatai_tisch_bd_' . $order->get_id(), (string) time())) {
		$order->update_meta_data('_kaatai_bon_gedruckt', time() . '|' . $kellner);
		$order->save_meta_data();
		/* translators: %s: staff member name. */
		$order->add_order_note(sprintf(__('Ticket printed in the staff view (%s) – handed to the kitchen.', 'kaatai-table'), $kellner));
		// Wer den Bon druckt, hat die Bestellung gesehen - der Rahmen hoert auf zu blinken.
		kaatai_tisch_als_gesehen($order, $kellner);
		kaatai_tisch_bon_ausgeben($order, $kellner, $zurueck);
	}
	// Schon gedruckt - von diesem Tablet (Neuladen) oder einem anderen.
	$bon = $bon ? $bon : kaatai_tisch_bon_gedruckt(wc_get_order($order->get_id()));
	kaatai_tisch_seite_ausgeben(__('Print ticket', 'kaatai-table'), '<p class="warnung" data-bon-schon>' . esc_html(sprintf(
		/* translators: 1: order number, 2: time, 3: staff member name. */
		__('The ticket for #%1$s was already printed at %2$s (%3$s) and handed to the kitchen. It can only be printed once.', 'kaatai-table'),
		$order->get_order_number(),
		$bon ? kaatai_tisch_uhrzeit($bon['zeit']) : '?',
		$bon ? $bon['von'] : '?'
	)) . '</p>' . $link);
}

/**
 * Die Druckseite: oben der Knopf, darunter der Bon. Gedruckt wird nur der Bon.
 *
 * @param WC_Order $order
 * @param string   $kellner
 * @param string   $zurueck Adresse der Service-Ansicht.
 */
function kaatai_tisch_bon_ausgeben($order, $kellner, $zurueck) {
	$posten = $order->get_items();
	$zeilen = '';
	foreach (kaatai_tisch_kuechenbon_positionen($order) as $p) {
		$rest = isset($posten[$p['id']]) ? kaatai_tisch_rest($order, $posten[$p['id']]) : $p['menge'];
		if ($rest < 1) {
			continue;
		}
		$zeilen .= '<div class="bon-posten"><span>' . (int) $rest . '×</span><span>' . esc_html(trim($p['nummer'] . ' ' . $p['name']));
		foreach ($p['optionen'] as $o) {
			$zeilen .= '<span class="bon-option">' . esc_html($o[0] ? $o[0] . ': ' . $o[1] : $o[1]) . '</span>';
		}
		$zeilen .= '</span></div>';
	}
	$anmerkung = trim((string) $order->get_customer_note());
	$erstellt  = $order->get_date_created();

	kaatai_tisch_css_dazu(
		'.bon{max-width:360px;background:#fff;color:#000;padding:16px;border:1px dashed #999;font-family:"Courier New",monospace;font-size:18px}'
		. '.bon-art{font-size:30px;font-weight:700;text-transform:uppercase;margin:0 0 4px}'
		. '.bon-kopf{margin:0 0 10px;line-height:1.4}'
		. '.bon-posten{display:flex;gap:10px;font-size:22px;font-weight:700;padding:8px 0;border-top:1px solid #000}'
		. '.bon-option{display:block;font-size:18px;font-weight:400}'
		. '.bon-notiz{font-size:20px;font-weight:700;border:3px solid #000;padding:8px;margin:12px 0 0}'
		. '#kaatai-bon-drucken{font-size:24px;padding:20px 28px;margin:0 0 16px}'
		. '@media print{@page{margin:10mm}body{background:#fff}main{padding:0;max-width:none}.kaatai-bon-weg,#kaatai-bon-drucken,.kaatai-bon-hinweis{display:none!important}.bon{border:0;padding:0;max-width:80mm}}'
	);

	$html = '<button type="button" id="kaatai-bon-drucken" class="knopf knopf--gruen">🖨 ' . esc_html__('Print ticket', 'kaatai-table') . '</button>'
		. '<p class="leise kaatai-bon-hinweis">' . esc_html__('This ticket can only be printed once. It now counts as handed to the kitchen.', 'kaatai-table') . '</p>'
		. '<div class="bon" id="kaatai-bon">'
		. '<p class="bon-art">' . esc_html(kaatai_tisch_kuechenbon_art_text('tisch', $order)) . '</p>'
		. '<p class="bon-kopf">#' . esc_html($order->get_order_number()) . ' · ' . esc_html($erstellt ? kaatai_tisch_uhrzeit($erstellt->getTimestamp()) : '')
		. '<br>' . esc_html(sprintf(/* translators: 1: staff member name, 2: time. */ __('Printed by %1$s at %2$s', 'kaatai-table'), $kellner, kaatai_tisch_uhrzeit(time()))) . '</p>'
		. $zeilen
		. ($anmerkung ? '<p class="bon-notiz">' . esc_html__('Note:', 'kaatai-table') . ' ' . esc_html($anmerkung) . '</p>' : '')
		. '</div>'
		. '<p class="kaatai-bon-weg" style="margin-top:20px"><a class="knopf knopf--hell" href="' . esc_url($zurueck) . '">' . esc_html__('Back to the staff view', 'kaatai-table') . '</a></p>';

	/*
	 * Der Knopf verschwindet beim ersten Tipp. Nach dem Druckdialog (`afterprint`)
	 * verschwindet auch der Bon - aus Safaris Teilen-Menue gibt es dann nichts mehr
	 * zu drucken - und es geht zurueck. Kommt die Seite aus dem Verlauf zurueck
	 * (Zurueck/Vor), ebenfalls sofort weg.
	 */
	$fertig = wp_json_encode(__('✓ Printed – back to the staff view …', 'kaatai-table'));
	$ziel   = wp_json_encode($zurueck);
	$skript = '(function(){var k=document.getElementById("kaatai-bon-drucken"),b=document.getElementById("kaatai-bon"),weg=false;'
		. 'function fertig(){if(weg){return;}weg=true;b.innerHTML="";b.className="hinweis";b.textContent=' . $fertig . ';window.setTimeout(function(){window.location.replace(' . $ziel . ');},1500);}'
		. 'k.addEventListener("click",function(){k.style.display="none";window.print();});'
		. 'window.addEventListener("afterprint",fertig);'
		. 'window.addEventListener("pageshow",function(e){if(e.persisted){window.location.replace(' . $ziel . ');}});})();';

	kaatai_tisch_seite_ausgeben(__('Print ticket', 'kaatai-table'), $html, 0, $skript);
}
