<?php
/**
 * LIEFER- UND ABHOLBESTELLUNGEN ANNEHMEN (1.3.0, #231, aus #173 liefern.in):
 * „Eine Pizzeria fragt zuerst, wie die Bestellung in die Kueche kommt" - und
 * der Wirt muss annehmen und eine Zeit nennen koennen.
 *
 *   Neue Web-Bestellung (Lieferung/Abholung, keine Tischbestellung) steht in
 *   /service/ oben, mit Ton wie eine Tischbestellung (Meldung `l<id>`).
 *   „Annehmen · 20/30/45/60 Min." oder „zum Wunschtermin" → Mail an den Gast
 *   mit der Uhrzeit. „Ablehnen" → Bestellung storniert, Mail an den Gast.
 *
 * GELD: Eine Ablehnung erstattet NICHTS automatisch. Ist die Bestellung schon
 * online bezahlt, steht in der Liste und an der Bestellung „Erstattung noetig" -
 * der Betrieb erstattet in WooCommerce selbst.
 *
 *   _kaatai_web_antwort  'angenommen' | 'abgelehnt' (einmal, per add_post_meta unique)
 *   _kaatai_web_zeit     Zeitpunkt, den der Gast genannt bekam
 *   _kaatai_web_von      Kellner
 *
 * Gezeigt werden nur Bestellungen der letzten 12 Stunden: Ein Shop, der das
 * Plugin neu bekommt, soll nicht seine ganze Bestellhistorie vorgesetzt bekommen.
 *
 * @package kaatai-table
 */

if (!defined('ABSPATH')) {
	exit;
}

define('KAATAI_TISCH_WEB_STUNDEN', 12);

/**
 * Offene Web-Bestellungen: Lieferung oder Abholung, ohne Antwort, aelteste zuerst.
 *
 * @return WC_Order[]
 */
function kaatai_tisch_web_offen() {
	static $cache = null;
	if (null !== $cache || !function_exists('wc_get_orders')) {
		return (array) $cache;
	}
	$cache = array_values(array_filter(wc_get_orders(array(
		'limit'        => 50,
		'status'       => array('processing', 'on-hold'),
		'orderby'      => 'date',
		'order'        => 'ASC',
		'date_created' => '>' . (time() - KAATAI_TISCH_WEB_STUNDEN * HOUR_IN_SECONDS),
		'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array('key' => '_kaatai_tisch', 'compare' => 'NOT EXISTS'),
			array('key' => '_kaatai_web_antwort', 'compare' => 'NOT EXISTS'),
		),
	)), function ($o) {
		return in_array(kaatai_tisch_kuechenbon_art($o), array('lieferung', 'abholung'), true);
	}));
	return $cache;
}

/**
 * Der Wunschtermin des Gastes als Zeitpunkt, 0 = so schnell wie moeglich.
 * Aus dem Theme kaatai-shop (Meta wunschtag/wunschzeit); andere Quellen ueber
 * den Filter `kaatai_tisch_web_wunsch`.
 */
function kaatai_tisch_web_wunsch($order) {
	$tag  = (string) $order->get_meta('_wc_other/kaatai/wunschtag');
	$zeit = (string) $order->get_meta('_wc_other/kaatai/wunschzeit');
	$ts   = 0;
	if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tag) && preg_match('/^\d{1,2}:\d{2}$/', $zeit)) {
		$d  = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $tag . ' ' . $zeit, wp_timezone());
		$ts = $d ? $d->getTimestamp() : 0;
	}
	return (int) apply_filters('kaatai_tisch_web_wunsch', $ts, $order);
}

/** Schon online bezahlt? Dann braucht eine Ablehnung eine Erstattung. */
function kaatai_tisch_web_bezahlt($order) {
	return 'cod' !== $order->get_payment_method() && null !== $order->get_date_paid();
}

/**
 * Annehmen oder ablehnen - einmal je Bestellung, auch bei zwei Tablets.
 *
 * @param string $antwort 'angenommen' oder 'abgelehnt'.
 * @param int    $minuten Bei 'angenommen': Minuten ab jetzt, 0 = Wunschtermin.
 * @return bool true, wenn DIESER Aufruf geantwortet hat.
 */
function kaatai_tisch_web_antworten($order_id, $antwort, $minuten, $kellner) {
	$order = wc_get_order((int) $order_id);
	if (!$order || '' !== (string) $order->get_meta('_kaatai_tisch') || !in_array($antwort, array('angenommen', 'abgelehnt'), true)) {
		return false;
	}
	// Einmal: die Zeile entsteht atomar (INSERT IGNORE), wie die Doppelbuchungs-Sperre.
	if (!kaatai_tisch_zeile_anlegen('kaatai_tisch_wa_' . $order->get_id(), (string) time())) {
		return false;
	}
	$order->update_meta_data('_kaatai_web_antwort', $antwort);
	$order->update_meta_data('_kaatai_web_von', (string) $kellner);
	if ('angenommen' === $antwort) {
		$wunsch = kaatai_tisch_web_wunsch($order);
		$zeit   = $minuten > 0 ? time() + $minuten * MINUTE_IN_SECONDS : max($wunsch, time());
		$order->update_meta_data('_kaatai_web_zeit', $zeit);
		/* translators: 1: Uhrzeit, 2: Kellner. */
		$order->add_order_note(sprintf(__('Accepted in the staff view, guest was told %1$s (%2$s).', 'kaatai-table'), kaatai_tisch_uhrzeit($zeit), $kellner));
		$order->save();
		kaatai_tisch_web_mail($order, 'angenommen', $zeit);
		return true;
	}
	$bezahlt = kaatai_tisch_web_bezahlt($order);
	$order->save();
	$order->update_status('cancelled', $bezahlt
		/* translators: %s: Kellner. */
		? sprintf(__('Declined in the staff view (%s). Already paid online – refund needed in WooCommerce.', 'kaatai-table'), $kellner)
		/* translators: %s: Kellner. */
		: sprintf(__('Declined in the staff view (%s).', 'kaatai-table'), $kellner));
	kaatai_tisch_web_mail($order, 'abgelehnt', 0);
	return true;
}

/** Mail an den Gast: angenommen mit Uhrzeit oder abgelehnt. */
function kaatai_tisch_web_mail($order, $antwort, $zeit) {
	$an = $order->get_billing_email();
	if (!is_email($an)) {
		return false;
	}
	$laden    = get_bloginfo('name');
	$abholung = 'abholung' === kaatai_tisch_kuechenbon_art($order);
	$tel      = kaatai_tisch_res_einstellung()['telefon'];
	$hallo    = '<p>' . esc_html(sprintf(/* translators: %s: guest name. */ __('Hi %s,', 'kaatai-table'), $order->get_billing_first_name())) . '</p>';
	if ('angenommen' === $antwort) {
		$wann = kaatai_tisch_res_tag_text($zeit) . ', ' . kaatai_tisch_uhrzeit($zeit);
		/* translators: 1: Bestellnummer, 2: Name des Betriebs. */
		$betreff = sprintf(__('Order #%1$s accepted – %2$s', 'kaatai-table'), $order->get_order_number(), $laden);
		$html    = $hallo . '<p>' . esc_html(sprintf(
			$abholung
				/* translators: %s: day and time. */
				? __('we have accepted your order. It will be ready for pickup at about %s.', 'kaatai-table')
				/* translators: %s: day and time. */
				: __('we have accepted your order. We expect to deliver it at about %s.', 'kaatai-table'),
			$wann
		)) . '</p>';
	} else {
		/* translators: 1: Bestellnummer, 2: Name des Betriebs. */
		$betreff = sprintf(__('Order #%1$s could not be accepted – %2$s', 'kaatai-table'), $order->get_order_number(), $laden);
		$html    = $hallo . '<p>' . esc_html__('unfortunately we can\'t accept your order right now and have canceled it.', 'kaatai-table') . '</p>'
			. (kaatai_tisch_web_bezahlt($order) ? '<p>' . esc_html__('You already paid online – you will get your money back.', 'kaatai-table') . '</p>' : '');
	}
	$html .= ($tel ? '<p>' . esc_html(sprintf(/* translators: %s: restaurant phone number. */ __('Questions? Call us: %s', 'kaatai-table'), $tel)) . '</p>' : '')
		. '<p>' . esc_html($laden) . '</p>';
	return kaatai_tisch_res_senden($an, $betreff, $html);
}

/** Die Liste in der Service-Ansicht - oben, solange etwas offen ist. */
function kaatai_tisch_service_web() {
	$offen = kaatai_tisch_web_offen();
	if (!$offen) {
		return '';
	}
	$html = '<div class="karte" id="web-bestellungen" style="border:3px solid #2456b8;background:#eef3fc"><h2 style="margin-top:0">'
		. esc_html(sprintf(/* translators: %d: number of orders. */ _n('%d delivery/pickup order to accept', '%d delivery/pickup orders to accept', count($offen), 'kaatai-table'), count($offen))) . '</h2>';
	foreach ($offen as $o) {
		$art    = kaatai_tisch_kuechenbon_art($o);
		$wunsch = kaatai_tisch_web_wunsch($o);
		$teile  = array();
		foreach (kaatai_tisch_kuechenbon_positionen($o) as $p) {
			$teile[] = $p['menge'] . '× ' . $p['name'];
		}
		$html .= '<div data-web="' . (int) $o->get_id() . '" data-marke="l' . (int) $o->get_id() . '" style="border-top:1px solid #c9d6ee;padding:10px 0">'
			. '<strong style="font-size:19px">' . esc_html(kaatai_tisch_kuechenbon_art_text($art, $o)) . ' · #' . esc_html($o->get_order_number()) . '</strong> '
			. '<span class="leise">' . esc_html(wp_date('H:i', $o->get_date_created()->getTimestamp()) . ' · ' . trim($o->get_billing_first_name() . ' ' . $o->get_billing_last_name()))
			. ' · ' . wp_kses_post(wc_price($o->get_total())) . '</span>'
			. ($wunsch > time() ? '<div><strong>' . esc_html(sprintf(/* translators: %s: day and time. */ __('Requested: %s', 'kaatai-table'), kaatai_tisch_res_tag_text($wunsch) . ', ' . kaatai_tisch_uhrzeit($wunsch))) . '</strong></div>' : '')
			. (kaatai_tisch_web_bezahlt($o) ? '<div class="leise">' . esc_html__('Paid online – declining needs a refund in WooCommerce.', 'kaatai-table') . '</div>' : '')
			. '<div class="optionen" style="color:#1b1b1b">' . esc_html(implode(', ', $teile)) . '</div><div>';
		if ($wunsch > time() + 15 * MINUTE_IN_SECONDS) {
			$html .= kaatai_tisch_service_knopf('web_annehmen', array('bestellung' => (string) $o->get_id(), 'minuten' => '0'), sprintf(/* translators: %s: time. */ __('Accept for %s', 'kaatai-table'), wp_date('H:i', $wunsch)), 'knopf--gruen');
		} else {
			foreach (array(20, 30, 45, 60) as $m) {
				$html .= kaatai_tisch_service_knopf('web_annehmen', array('bestellung' => (string) $o->get_id(), 'minuten' => (string) $m), sprintf(/* translators: %d: minutes. */ __('Accept · %d min', 'kaatai-table'), $m), 'knopf--gruen');
			}
		}
		$html .= kaatai_tisch_service_knopf('web_ablehnen', array('bestellung' => (string) $o->get_id()), __('Decline', 'kaatai-table'), 'knopf--hell', sprintf(/* translators: %s: order number. */ __('Decline order #%s? It will be canceled and the guest gets an email.', 'kaatai-table'), $o->get_order_number()))
			. '</div></div>';
	}
	return $html . '</div>';
}
