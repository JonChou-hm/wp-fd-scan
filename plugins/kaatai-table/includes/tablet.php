<?php
/**
 * Gaeste-Tablets des Restaurants (#181).
 *
 * Kahraman am 07.11.2026: Ein Tablet des Restaurants wandert von Tisch zu
 * Tisch. Die Gaeste suchen darauf aus, „An den Kellner schicken" - und erst der
 * Kellner schickt die Bestellung in die Kueche, in seiner Service-Ansicht.
 *
 *   /tisch/tablet/  Tablet-PIN + Tisch waehlen. Das Geraet bekommt ein
 *                   signiertes Cookie und ist ab dann Gaeste-Tablet dieses
 *                   Tisches - ohne Tischcode, aber jede Bestellung wartet auf
 *                   den Kellner (gast.php, Status on-hold).
 *
 * EINE EIGENE PIN, NICHT DIE DES KELLNERS: Umgestellt wird am Tisch, vor den
 * Augen der Gaeste. Wer die Tablet-PIN mitliest, kann damit nur ein Tablet auf
 * einen anderen Tisch stellen - und jede Bestellung von dort sieht der Kellner,
 * bevor die Kueche sie sieht. In die Service-Ansicht kommt er damit nicht.
 *
 * Beim Umstellen wird eine Service-Anmeldung auf dem Geraet geloescht: Ein
 * Tablet, auf dem eben noch der Kellner angemeldet war, darf nicht als
 * Gaeste-Tablet mit Kellner-Rechten am Tisch liegen.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

const KAATAI_TABLET_COOKIE = 'kaatai_tablet';

/**
 * Der Tisch dieses Gaeste-Tablets - oder leer.
 *
 * Cookie `nr|bis|sig`. Die Signatur traegt den Hash der Tablet-PIN: Wer sie
 * aendert (oder mit „-" abschaltet), stellt alle Tablets ab.
 *
 * @return string
 */
function kaatai_tisch_tablet() {
	$pin   = (string) get_option('kaatai_tisch_tablet_pin', '');
	$wert  = isset($_COOKIE[KAATAI_TABLET_COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[KAATAI_TABLET_COOKIE])) : '';
	$teile = explode('|', $wert);
	if ('' === $pin || 3 !== count($teile) || (int) $teile[1] < time()
		|| !hash_equals(kaatai_tisch_signatur('tablet:' . $teile[0] . '|' . $teile[1] . '|' . $pin), $teile[2])) {
		return '';
	}
	return isset(kaatai_tisch_daten()['tische'][$teile[0]]) ? $teile[0] : '';
}

/**
 * Tablet-PIN pruefen - mit denselben Grenzen wie die Kellner-PIN, eigene Zaehler.
 *
 * @return bool|null true = richtig, false = falsch, null = gesperrt.
 */
function kaatai_tisch_tablet_pin_pruefen($pin) {
	$versuch = kaatai_tisch_versuch(array('tablet:' . WC_Geolocation::get_ip_address() => 5, 'tablet:alle' => 30));
	if (false === $versuch) {
		return null;
	}
	$hash = (string) get_option('kaatai_tisch_tablet_pin', '');
	if ('' !== $hash && wp_check_password($pin, $hash)) {
		kaatai_tisch_versuch_ok($versuch);
		return true;
	}
	return false;
}

add_action('template_redirect', function () {
	if (!get_query_var('kaatai_tisch_tablet')) {
		return;
	}
	if (!kaatai_tisch_funktion_an('am_tisch')) {
		kaatai_tisch_am_tisch_aus();
	}
	$hier = kaatai_tisch_url('tisch', 'tablet/');
	$d    = kaatai_tisch_daten();

	if (kaatai_tisch_ist_post()) {
		// Erst die Nonce, dann die Felder (wp.org-Review 23.11.2026); ohne gueltige Nonce zurueck auf die Seite.
		$einrichten = kaatai_tisch_post('kaatai_tablet', array('tablet_pin' => 'text', 'tisch' => 'text'));
		if (!isset($einrichten['tablet_pin'])) {
			wp_safe_redirect($hier);
			exit;
		}
		$ok = kaatai_tisch_tablet_pin_pruefen(preg_replace('/\D/', '', $einrichten['tablet_pin']));
		if (true !== $ok) {
			wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_tablet_meldung', array('fehler' => null === $ok ? 'gesperrt' : 'pin'), $hier));
			exit;
		}
		$nr = preg_replace('/[^0-9A-Za-z_-]/', '', $einrichten['tisch'] ?? '');

		// Weder Kellner noch alter Gast auf diesem Geraet - und ein leerer Korb.
		kaatai_tisch_cookie_setzen(KAATAI_SERVICE_COOKIE, '', time() - HOUR_IN_SECONDS);
		kaatai_tisch_cookie_loeschen();
		if (function_exists('WC') && WC()->cart) {
			WC()->cart->empty_cart();
		}

		if ('beenden' === $nr || !isset($d['tische'][$nr])) {
			kaatai_tisch_cookie_setzen(KAATAI_TABLET_COOKIE, '', time() - HOUR_IN_SECONDS);
			wp_safe_redirect(home_url('/'));
			exit;
		}
		// Zwoelf Stunden: ein Arbeitstag. Danach einmal neu einrichten.
		$bis = time() + 12 * HOUR_IN_SECONDS;
		kaatai_tisch_cookie_setzen(KAATAI_TABLET_COOKIE, $nr . '|' . $bis . '|' . kaatai_tisch_signatur('tablet:' . $nr . '|' . $bis . '|' . get_option('kaatai_tisch_tablet_pin')), $bis);
		wp_safe_redirect(kaatai_tisch_url('tisch'));
		exit;
	}

	$fehler = kaatai_tisch_get('kaatai_tablet_meldung', array('fehler' => 'key'))['fehler'] ?? '';
	$jetzt  = kaatai_tisch_tablet();
	$html   = '<h1>' . esc_html__('Set up guest tablet', 'kaatai-table') . '</h1>';
	if (!get_option('kaatai_tisch_tablet_pin')) {
		$html .= '<p class="warnung">' . esc_html__('Guest tablets are off. To turn them on: WooCommerce → KaaTai Table → Settings → Tablet PIN.', 'kaatai-table') . '</p>';
		kaatai_tisch_seite_ausgeben(__('Guest tablet', 'kaatai-table'), $html);
	}
	if ('pin' === $fehler) {
		$html .= '<p class="warnung">' . esc_html__('Wrong tablet PIN.', 'kaatai-table') . '</p>';
	} elseif ('gesperrt' === $fehler) {
		$html .= '<p class="warnung">' . esc_html__('Too many failed attempts. Please try again in 10 minutes.', 'kaatai-table') . '</p>';
	}
	$html .= '<p class="leise">' . esc_html($jetzt
		? sprintf(/* translators: %s: table number. */ __('This tablet is currently assigned to table %s.', 'kaatai-table'), $jetzt)
		: __('Choose the table this tablet goes to. Guests pick their items on it, and you confirm the order in the staff view.', 'kaatai-table')) . '</p>';

	$knoepfe = '';
	foreach (array_keys($d['tische']) as $nr) {
		$knoepfe .= '<label style="display:inline-block;margin:4px;font-weight:700"><input type="radio" name="tisch" value="' . esc_attr($nr) . '" required' . ((string) $nr === $jetzt ? ' checked' : '') . '> '
			. esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr)) . '</label>';
	}
	if ($jetzt) {
		$knoepfe .= '<label style="display:block;margin:12px 4px 0"><input type="radio" name="tisch" value="beenden" required> ' . esc_html__('Exit tablet mode', 'kaatai-table') . '</label>';
	}
	$html .= '<form method="post" class="karte">' . wp_nonce_field('kaatai_tablet', '_wpnonce', false, false)
		. '<div>' . $knoepfe . '</div>'
		. '<label for="tablet_pin">' . esc_html__('Tablet PIN', 'kaatai-table') . '</label>'
		. '<input type="password" id="tablet_pin" name="tablet_pin" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off">'
		. '<p><button class="knopf knopf--breit" type="submit">' . esc_html__('Apply', 'kaatai-table') . '</button></p></form>'
		. '<p class="leise">' . esc_html__('Tip for iPad: Settings → Accessibility → Guided Access keeps the tablet in Safari.', 'kaatai-table') . '</p>';
	kaatai_tisch_seite_ausgeben(__('Guest tablet', 'kaatai-table'), $html);
});

/*
 * NEUE GAESTE, LEERER KORB. Das Tablet bleibt am Tisch, die Gaeste gehen.
 * Endet die Sitzung des Tisches, beginnt das Tablet mit leerem Korb - die
 * Auswahl der Gaeste von vorhin gehoert nicht auf die Rechnung der naechsten.
 */
add_action('template_redirect', function () {
	$nr = kaatai_tisch_tablet();
	if ('' === $nr || !function_exists('WC') || !WC()->session || !WC()->cart) {
		return;
	}
	$sitzung = kaatai_tisch_sitzung($nr);
	$id      = $sitzung ? $sitzung['id'] : '';
	$alt     = explode('|', (string) WC()->session->get('kaatai_tablet_sitzung', '|'));
	/*
	 * Geleert wird nur, wenn eine Sitzung ENDETE oder das Tablet den Tisch
	 * wechselte - nicht, wenn der Kellner einen Tisch freigibt, an dem die
	 * Gaeste schon stoebern: Die Auswahl von eben gehoert genau dorthin.
	 */
	if (($alt[0] ?? '') !== $nr || ('' !== ($alt[1] ?? '') && ($alt[1] ?? '') !== $id)) {
		WC()->cart->empty_cart();
	}
	/*
	 * Ohne WooCommerce-Sitzung (leerer Korb, erster Aufruf) wird der Merker
	 * nicht gespeichert - und der Korb geleert, sobald etwas drin liegt
	 * (gemessen 07.11.2026, Abnahme 15d). Also die Sitzung anlegen.
	 */
	if (!WC()->session->has_session()) {
		WC()->session->set_customer_session_cookie(true);
	}
	WC()->session->set('kaatai_tablet_sitzung', $nr . '|' . $id);
}, 5);
