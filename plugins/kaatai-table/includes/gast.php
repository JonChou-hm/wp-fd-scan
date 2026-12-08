<?php
/**
 * Der Gast am Tisch: QR-Code, Speisekarte, „An die Küche senden".
 *
 *   QR  -> /tisch/<nr>/<token>/  prueft den Token, merkt sich den Tisch im
 *          signierten Cookie und leitet nach /tisch/ weiter.
 *   /tisch/  zeigt Tisch, Korb und den Knopf. Bestellt werden kann nur, wenn
 *          der Service den Tisch geoeffnet hat UND das Geraet dazugehoert:
 *          ein Handy mit dem Tischcode dieser Sitzung oder das Gaeste-Tablet
 *          (tablet.php). Der QR-Code ist fest (Kahraman 06.11.2026); wer ihn
 *          fotografiert, kommt ohne den Code, den der Kellner am Tisch nennt,
 *          nicht weiter (#181).
 *
 * Die Speisekarte ist die normale des Shops, samt Pflichtoptionen aus
 * wc-simple-csv. Nur die Kasse faellt weg: Sie verlangt E-Mail und Adresse,
 * die am Tisch niemand eintippen soll. Die Bestellung entsteht hier aus dem
 * Korb, mit denselben Bausteinen wie im Block-Checkout
 * (WC_Checkout::create_order_line_items u. a.), damit Optionen, Pfand und
 * Steuern genauso in der Bestellung landen.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

const KAATAI_TISCH_COOKIE = 'kaatai_tisch';

/**
 * Wie lange ein Scan gilt. Vier Stunden reichen fuer jeden Restaurantbesuch;
 * je kuerzer, desto kleiner das Fenster fuer ein mitgenommenes Handy.
 */
const KAATAI_TISCH_SCAN_STUNDEN = 4;

/**
 * Das Cookie des Gast-Handys, geprueft - oder null.
 *
 * `nr|scan|sitzung|sig`. Vor dem Tischcode ist `sitzung` leer: Der Gast
 * stoebert im Tischmodus, bestellen kann er noch nicht. Gueltig ist so ein
 * Cookie nur, wenn der Scan NACH dem letzten Schliessen dieses Tisches lag
 * (Review #178). Mit dem Code wird es an die laufende Sitzung gebunden und
 * gilt nur, solange genau sie offen ist - in der naechsten nie (#181).
 *
 * @return array{nr:string, scan:int, sitzung:string}|null
 */
function kaatai_tisch_cookie_lesen() {
	$wert  = isset($_COOKIE[KAATAI_TISCH_COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[KAATAI_TISCH_COOKIE])) : '';
	$teile = explode('|', $wert);
	if (4 !== count($teile) || !hash_equals(kaatai_tisch_signatur('tisch:' . $teile[0] . '|' . $teile[1] . '|' . $teile[2]), $teile[3])) {
		return null;
	}
	list($nr, $scan, $sitzung) = $teile;
	if (!isset(kaatai_tisch_daten()['tische'][$nr]) || (int) $scan < time() - KAATAI_TISCH_SCAN_STUNDEN * HOUR_IN_SECONDS) {
		return null;
	}
	if ('' !== $sitzung) {
		$offen = kaatai_tisch_sitzung($nr);
		if (!$offen || !hash_equals($offen['id'], $sitzung)) {
			return null;
		}
	} elseif ((int) $scan <= kaatai_tisch_zuletzt_geschlossen($nr)) {
		return null;
	}
	return array('nr' => $nr, 'scan' => (int) $scan, 'sitzung' => $sitzung);
}

function kaatai_tisch_gast_cookie($nr, $scan, $sitzung) {
	$daten = $nr . '|' . $scan . '|' . $sitzung;
	kaatai_tisch_cookie_setzen(KAATAI_TISCH_COOKIE, $daten . '|' . kaatai_tisch_signatur('tisch:' . $daten), $scan + KAATAI_TISCH_SCAN_STUNDEN * HOUR_IN_SECONDS);
}

/**
 * Der Tisch dieses Geraets - oder leer. Ein Gaeste-Tablet geht vor.
 *
 * @return string
 */
function kaatai_tisch_aktuell() {
	/*
	 * Je Anfrage einmal: Der Versand-Filter allein fragt bei jeder
	 * Korbberechnung, und jede Frage las Sitzung und Cookie neu aus der
	 * Datenbank (Review #182). Gemerkt wird je Cookie-Stand - setzt die Anfrage
	 * ein Cookie neu, wird neu gefragt.
	 */
	// Am Tisch bestellen abgeschaltet (1.1.0): kein Tischmodus, auch nicht mit altem Cookie.
	if (!kaatai_tisch_funktion_an('am_tisch')) {
		return '';
	}
	static $gemerkt = array();
	$schluessel = sanitize_text_field(wp_unslash($_COOKIE[KAATAI_TISCH_COOKIE] ?? '')) . '#' . sanitize_text_field(wp_unslash($_COOKIE[KAATAI_TABLET_COOKIE] ?? ''));
	if (!isset($gemerkt[$schluessel])) {
		$tablet = kaatai_tisch_tablet();
		$c      = '' === $tablet ? kaatai_tisch_cookie_lesen() : null;
		$gemerkt[$schluessel] = '' !== $tablet ? $tablet : ($c ? $c['nr'] : '');
	}
	return $gemerkt[$schluessel];
}

/**
 * Darf dieses Geraet an diesem Tisch bestellen und rufen?
 *
 * @param string $nr
 * @return string 'tablet', 'handy' oder '' (noch kein Tischcode / gehoert nicht dazu).
 */
function kaatai_tisch_berechtigt($nr) {
	$s = kaatai_tisch_sitzung($nr);
	if (!$s) {
		return '';
	}
	if (kaatai_tisch_tablet() === (string) $nr) {
		return 'tablet';
	}
	$c = kaatai_tisch_cookie_lesen();
	return $c && $c['nr'] === (string) $nr && '' !== $c['sitzung'] && hash_equals($s['id'], $c['sitzung']) ? 'handy' : '';
}

/**
 * Tischcode pruefen.
 *
 * DREI ZIFFERN SIND WENIG - deshalb zaehlt jeder Versuch gegen die SITZUNG,
 * nicht gegen ein Zeitfenster oder eine Adresse: Nach zehn falschen Codes ist
 * der Code dieser Sitzung gesperrt, und der Kellner gibt einen neuen aus
 * (service.php). Zehn Versuche bei 900 Moeglichkeiten treffen in gut einem
 * Prozent der Faelle.
 *
 * Gezaehlt wird VOR dem Vergleich, atomar: Erst nachsehen und nach dem
 * Fehlschlag hochzaehlen liess 900 gleichzeitige Anfragen alle durch
 * (Review #182). Ein richtiger Code gibt seinen Platz zurueck.
 *
 * Keine Bremse je Adresse: Im Lokal-WLAN teilen sich alle Gaeste eine, und
 * die Adresse laesst sich faelschen - sie sperrte die Falschen und schuetzte
 * nicht (Review #182).
 *
 * @return string 'ok', 'falsch', 'gesperrt'
 */
function kaatai_tisch_code_pruefen($nr, $code) {
	$s = kaatai_tisch_sitzung($nr);
	if (!$s || empty($s['code'])) {
		return 'falsch';
	}
	$zaehler = 'kaatai_tisch_codefehl_' . $s['id'];
	if (kaatai_tisch_zaehler_plus($zaehler, 1) > 10) {
		return 'gesperrt';
	}
	if (hash_equals((string) $s['code'], (string) $code)) {
		kaatai_tisch_zaehler_minus($zaehler);
		return 'ok';
	}
	return 'falsch';
}

/** Fehlversuche gegen den Code einer Sitzung. */
function kaatai_tisch_code_fehler($sitzung_id) {
	return (int) kaatai_tisch_zeile_lesen('kaatai_tisch_codefehl_' . $sitzung_id);
}

function kaatai_tisch_cookie_loeschen() {
	if (isset($_COOKIE[KAATAI_TISCH_COOKIE]) && !headers_sent()) {
		kaatai_tisch_cookie_setzen(KAATAI_TISCH_COOKIE, '', time() - HOUR_IN_SECONDS);
		unset($_COOKIE[KAATAI_TISCH_COOKIE]);
	}
}

/*
 * DAS THEME FRAGT, OB WIR AM TISCH SIND - und laesst dann den Dialog
 * „Lieferung oder Abholung?" weg (kaatai-shop, gastro-vorwahl.php).
 */
add_filter('kaatai_shop_tischmodus', function ($aktiv) {
	return $aktiv || '' !== kaatai_tisch_aktuell();
});

/*
 * AM TISCH KEIN GRUNDPREIS. § 4 Abs. 3 Nr. 4 PAngV nimmt Waren aus, „die im
 * Rahmen einer Dienstleistung angeboten werden" - Bedienung am Tisch ist eine.
 * Kahraman am 11.11.2026: „brauchen wir die Grundwertangaben auch am Tisch?"
 * Die Menge steht im Namen („Ayran 0,25 l"), das Pfand bleibt (wc-simple-csv).
 */
add_filter('wcsc_grundpreis_zeigen', function ($zeigen) {
	return $zeigen && '' === kaatai_tisch_aktuell();
});

/*
 * AM TISCH WIRD NICHTS VERSCHICKT. Ohne diesen Filter rechnet der Korb die
 * zuletzt gewaehlte Versandart (Abholung, Lieferkosten) mit ein, und sie
 * landet in der Tischbestellung.
 */
add_filter('woocommerce_cart_needs_shipping', function ($braucht) {
	return '' !== kaatai_tisch_aktuell() ? false : $braucht;
}, 20);

/*
 * AM TISCH GIBT ES KEINE KASSE, AUCH NICHT DEM WORT NACH. Kahraman am
 * 08.11.2026: Der Gast soll nicht durch den Checkout, sondern nur Warenkorb
 * mit Uebersicht und dann an die Kueche. Die Weiterleitung unten fing die
 * Seiten ab, aber das Theme zeigte nach dem Hinzufuegen weiter „Warenkorb
 * anzeigen" und im Mini-Warenkorb „Zur Kasse gehen" (gemessen am Handy-Format).
 * Jeder Weg zu Warenkorb oder Kasse zeigt deshalb auf die Tischseite, und die
 * Texte sprechen von der Bestellung.
 */
add_filter('woocommerce_get_cart_url', 'kaatai_tisch_korb_adresse', 20);
add_filter('woocommerce_get_checkout_url', 'kaatai_tisch_korb_adresse', 20);
function kaatai_tisch_korb_adresse($url) {
	return '' !== kaatai_tisch_aktuell() ? kaatai_tisch_url('tisch') : $url;
}

add_filter('wc_add_to_cart_message_html', function ($nachricht, $produkte) {
	if ('' === kaatai_tisch_aktuell()) {
		return $nachricht;
	}
	$namen = array();
	foreach ((array) $produkte as $id => $menge) {
		$namen[] = '„' . wp_strip_all_tags(get_the_title($id)) . '"';
	}
	return sprintf(
		'<a href="%s" tabindex="1" class="button wc-forward">%s</a> %s',
		esc_url(kaatai_tisch_url('tisch')),
		esc_html__('View order', 'kaatai-table'),
		esc_html(sprintf(
			/* translators: %s: Gerichte. */
			_n('%s is in your selection.', '%s are in your selection.', count($namen), 'kaatai-table'),
			implode(', ', $namen)
		))
	);
}, 20, 2);

/*
 * Der Mini-Warenkorb (Block) oeffnet eine Schublade mit „Zur Kasse gehen".
 * Am Tisch wird er zu einem schlichten Verweis auf die Tischseite.
 */
add_filter('render_block_woocommerce/mini-cart', function ($inhalt) {
	if ('' === kaatai_tisch_aktuell() || !function_exists('WC') || !WC()->cart) {
		return $inhalt;
	}
	$anzahl = WC()->cart->get_cart_contents_count();
	return '<a class="kaatai-tisch-korb" href="' . esc_url(kaatai_tisch_url('tisch')) . '" aria-label="' . esc_attr__('View order', 'kaatai-table') . '" style="position:relative;display:inline-flex;align-items:center;color:inherit;text-decoration:none;padding:6px">'
		. '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.4 12.2a1.5 1.5 0 0 0 1.5 1.2h9.4a1.5 1.5 0 0 0 1.5-1.2L21 7H6"/></svg>'
		. ($anzahl ? '<span style="position:absolute;top:0;right:0;min-width:18px;height:18px;border-radius:9px;background:#d9822b;color:#fff;font:700 12px/18px sans-serif;text-align:center">' . (int) $anzahl . '</span>' : '')
		. '</a>';
});
// Die Schublade selbst rendert WooCommerce vorab und versteckt - mit eigenen Links zu Warenkorb und Kasse (gemessen 08.11.2026).
add_filter('render_block_woocommerce/mini-cart-contents', function ($inhalt) {
	return '' !== kaatai_tisch_aktuell() ? '' : $inhalt;
});

add_action('template_redirect', function () {
	// 0. Abgeschaltet (1.1.0): QR-Code und Tischseite sagen es freundlich. Tische und Tokens bleiben gueltig.
	if (!kaatai_tisch_funktion_an('am_tisch') && ('' !== (string) get_query_var('kaatai_tisch_nr') || get_query_var('kaatai_tisch_seite'))) {
		kaatai_tisch_am_tisch_aus();
	}
	// 1. QR-Code: Token pruefen, Tisch merken.
	$nr = (string) get_query_var('kaatai_tisch_nr');
	// Ein Gaeste-Tablet gehoert zu seinem Tisch; ein QR-Code stellt es nicht um.
	if ('' !== $nr && '' !== kaatai_tisch_tablet()) {
		wp_safe_redirect(kaatai_tisch_url('tisch'));
		exit;
	}
	if ('' !== $nr) {
		$d     = kaatai_tisch_daten();
		$token = (string) get_query_var('kaatai_tisch_token');
		if (!isset($d['tische'][$nr]) || !hash_equals($d['tische'][$nr]['token'], $token)) {
			status_header(404);
			kaatai_tisch_seite_ausgeben(__('Unknown table', 'kaatai-table'), '<h1>' . esc_html__('This table doesn\'t exist.', 'kaatai-table') . '</h1><p class="leise">' . esc_html__('Please ask the staff.', 'kaatai-table') . '</p>');
		}
		// Wer denselben Tisch schon mit Code hat (zweiter Scan), behaelt ihn.
		$c = kaatai_tisch_cookie_lesen();
		if (!$c || $c['nr'] !== $nr || '' === $c['sitzung']) {
			kaatai_tisch_gast_cookie($nr, time(), '');
		}
		wp_safe_redirect(kaatai_tisch_url('tisch'));
		exit;
	}

	// Ein verfallenes Cookie (Tisch inzwischen geschlossen) gleich wegraeumen.
	if (isset($_COOKIE[KAATAI_TISCH_COOKIE]) && null === kaatai_tisch_cookie_lesen()) {
		kaatai_tisch_cookie_loeschen();
	}

	// 2. Die Tischseite - und der Ausgang aus dem Tischmodus.
	// Das Verlassen loescht das Cookie nur mit gueltiger Nonce (wp.org #247); ohne zeigt es die Tischseite.
	$verlassen = get_query_var('kaatai_tisch_seite') ? kaatai_tisch_get('kaatai_tisch_verlassen', array('verlassen' => 'key')) : array();
	if (!empty($verlassen['verlassen'])) {
		kaatai_tisch_cookie_loeschen();
		wp_safe_redirect(home_url('/'));
		exit;
	}
	if (get_query_var('kaatai_tisch_seite')) {
		kaatai_tisch_gastseite();
	}

	/*
	 * 3. Am Tisch gibt es weder Kasse noch Warenkorb - wer dorthin geraet,
	 * landet an seinem Tisch. Der Warenkorb des Themes fragt nach der PLZ
	 * fuer die Lieferung (Kahramans iPad-Test 08.11.2026), die Tischseite
	 * zeigt dieselbe Auswahl ohne Versand.
	 */
	if ('' !== kaatai_tisch_aktuell() && function_exists('is_checkout') && ((is_checkout() && !is_wc_endpoint_url('order-received')) || is_cart())) {
		wp_safe_redirect(kaatai_tisch_url('tisch'));
		exit;
	}
});

/**
 * Die Leiste unten auf jeder Shop-Seite: „Tisch 7 · 2 Artikel · Zur Bestellung".
 */
// CSS der Leiste ueber den regulaeren Weg, nur wenn ein Tisch aktiv ist (Review #221).
add_action('wp_enqueue_scripts', function () {
	if ('' === kaatai_tisch_aktuell()) {
		return;
	}
	wp_register_style('kaatai-table-leiste', false, array(), KAATAI_TISCH_VERSION);
	wp_enqueue_style('kaatai-table-leiste');
	wp_add_inline_style('kaatai-table-leiste', 'body:has(#kccm-revisit-btn.kccm-revisit-left) .kaatai-tisch-leiste{left:84px!important}body:has(#kccm-revisit-btn:not(.kccm-revisit-left)) .kaatai-tisch-leiste{right:84px!important}');
});

add_action('wp_footer', function () {
	$nr = kaatai_tisch_aktuell();
	if ('' === $nr || !function_exists('WC') || !WC()->cart) {
		return;
	}
	$anzahl = WC()->cart->get_cart_contents_count();
	?>
	<?php
	/*
	 * Links Platz nur, wenn dort wirklich der runde Knopf des Consent-Banners
	 * sitzt (iPad-Test 08.11.2026: er verdeckte „Tisch 7"). Gemessen am Knopf
	 * selbst, nicht pauschal - ohne Knopf bleibt die Leiste breit (Review #183).
	 */
	?>
	<a class="kaatai-tisch-leiste" href="<?php echo esc_url(kaatai_tisch_url('tisch')); ?>" style="position:fixed;left:12px;right:12px;bottom:12px;z-index:99999;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 18px;border-radius:12px;background:#1b1b1b;color:#fff;font:600 16px/1.3 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;text-decoration:none;box-shadow:0 4px 16px rgba(0,0,0,.25)">
		<span style="white-space:nowrap"><?php
			/* translators: %s: Tischnummer. */
			echo esc_html(sprintf(__('Table %s', 'kaatai-table'), $nr));
		?></span>
		<span><?php
			echo esc_html($anzahl
				/* translators: %d: Anzahl Artikel. */
				? sprintf(_n('%d item – view order', '%d items – view order', $anzahl, 'kaatai-table'), $anzahl)
				: __('View order', 'kaatai-table'));
		?> ›</span>
	</a>
	<?php
});

/**
 * Bestellung aus dem Korb anlegen.
 *
 * Seit 0.4.1 ohne Namensfeld (Kahraman 08.11.2026: verwirrend). Aeltere
 * Bestellungen tragen den Namen noch im Vornamen; die Service-Ansicht zeigt ihn.
 *
 * @param string $nr
 * @return WC_Order|WP_Error
 */
function kaatai_tisch_bestellung_anlegen($nr) {
	$sitzung = kaatai_tisch_sitzung($nr);
	if (!$sitzung) {
		return new WP_Error('geschlossen', __('This table hasn\'t been opened yet. Please ask the staff.', 'kaatai-table'));
	}
	$geraet = kaatai_tisch_berechtigt($nr);
	if ('' === $geraet) {
		return new WP_Error('code', __('Please enter the table code first – the staff will give it to you.', 'kaatai-table'));
	}
	$pause = kaatai_tisch_pause_text();
	if ('' !== $pause) {
		return new WP_Error('pause', $pause . ' ' . __('Your selection stays here.', 'kaatai-table'));
	}
	$korb = WC()->cart;
	if (!$korb || !WC()->session || $korb->is_empty()) {
		return new WP_Error('leer', __('Your order is still empty.', 'kaatai-table'));
	}

	/*
	 * NUR WAS ES GIBT. Dieselbe Pruefung wie vor der Kasse: ausverkauft,
	 * nicht mehr kaufbar, Bestand zu klein - sonst druckt der Bon ein Gericht,
	 * das die Kueche gerade gestrichen hat (Review #178).
	 */
	$korb->check_cart_items();
	if (wc_notice_count('error') > 0) {
		$texte = array();
		foreach (wc_get_notices('error') as $n) {
			$texte[] = wp_strip_all_tags(is_array($n) ? $n['notice'] : $n);
		}
		wc_clear_notices();
		return new WP_Error('korb', implode(' ', $texte));
	}

	$kunde = WC()->session->get_customer_id();

	/*
	 * DOPPELT GETIPPT IST NICHT ZWEIMAL BESTELLT. Derselbe Korb ist gesperrt,
	 * solange seine Absendung laeuft - auch wenn der Gast dazwischen die Seite
	 * neu laedt und noch einmal tippt (der Kuechenbon geht im selben Aufruf per
	 * SMTP raus, das kann dauern). Die Sperre haelt, bis die Anfrage fertig
	 * ist UND WooCommerce den geleerten Korb gespeichert hat (Sitzung speichert bei `shutdown`, Prioritaet 20),
	 * plus fuenf Sekunden fuer eine Anfrage, die den vollen Korb davor schon
	 * gelesen hatte. Danach findet ein spaeter Doppeltipp den Korb leer.
	 *
	 * Bis 0.3.0 galt eine feste Sperre von 30 Sekunden - wer in der Zeit „noch
	 * eine Cola" bestellte, bekam „schon in der Kueche" (gemessen 07.11.2026,
	 * Abnahme 12d). Eine echte Nachbestellung kommt nicht in fuenf Sekunden.
	 */
	$unterwegs = 'kaatai_tisch_sperre_' . md5('korb|' . $nr . '|' . $kunde . '|' . $korb->get_cart_hash());
	if (!kaatai_tisch_sperre_nehmen($unterwegs, 120)) {
		return new WP_Error('doppelt', __('This order is already in the kitchen.', 'kaatai-table'));
	}
	add_action('shutdown', function () use ($unterwegs) {
		global $wpdb;
		$wpdb->update($wpdb->options, array('option_value' => (string) (time() + 5)), array('option_name' => $unterwegs)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
	}, 100);

	$korb->calculate_totals();

	$order = new WC_Order();
	$order->set_created_via('kaatai-tisch'); // Kennung bleibt ueber die Umbenennung (1.0.0): Filter und Berichte finden alte und neue Tischbestellungen.
	$order->set_customer_id(get_current_user_id());
	$order->set_currency(get_woocommerce_currency());
	$order->set_prices_include_tax('yes' === get_option('woocommerce_prices_include_tax'));
	$order->set_customer_ip_address(WC_Geolocation::get_ip_address());
	$order->set_customer_user_agent(wc_get_user_agent());
	$order->set_payment_method('kaatai_am_tisch');
	$order->set_payment_method_title(__('Payment at the table', 'kaatai-table'));
	$order->update_meta_data('_kaatai_tisch', (string) $nr);
	$order->update_meta_data('_kaatai_sitzung', $sitzung['id']);
	$order->update_meta_data('_kaatai_geraet', $geraet);
	if ('tablet' === $geraet) {
		$order->update_meta_data('_kaatai_wartet', '1');
	}

	/*
	 * SUMMEN WIE IN DER KASSE: `set_data_from_cart` uebernimmt Positionen
	 * (samt Optionen ueber die Haken von wc-simple-csv), Pfand, Steuern,
	 * Gutscheine und den Gesamtbetrag aus dem Korb. Der erste Anlauf baute das
	 * aus Einzelteilen und rechnete am Ende `calculate_totals(false)` - die
	 * Bestellung stand dann NETTO da (11,50 EUR Pasta als 10,75, gemessen
	 * 06.11.2026). Versand gibt es keinen: Der Korb braucht am Tisch keinen
	 * (Filter unten).
	 */
	WC()->checkout()->set_data_from_cart($order);
	$order->save();

	/*
	 * processing loest Lagerabgang, „Neue Bestellung" und den Kuechenbon aus.
	 * Vom Gaeste-Tablet erst on-hold: Der Kuechenbon kennt keinen Wechsel
	 * nach on-hold (class-kaatai-kuechenbon-email.php) - er kommt, sobald der
	 * Kellner bestaetigt und die Bestellung auf processing geht. „Neue
	 * Bestellung" an den Betrieb ebenso erst dann (betrieb.php).
	 */
	if ('tablet' === $geraet) {
		/* translators: %s: Tischnummer. */
		$order->update_status('on-hold', sprintf(__('From the guest tablet at table %s – waiting for the server.', 'kaatai-table'), $nr));
	} else {
		/* translators: %s: Tischnummer. */
		$order->update_status('processing', sprintf(__('Order at table %s.', 'kaatai-table'), $nr));
	}
	kaatai_tisch_sitzung_bestellt($nr);

	$korb->empty_cart();
	return $order;
}

/**
 * „Schon bestellt": alle Bestellungen der laufenden Sitzung dieses Tisches,
 * mit Stand (beim Service / in der Kueche) und Stornos, wie der Kellner sie sieht.
 *
 * @param array|null $sitzung
 * @return string HTML
 */
function kaatai_tisch_gast_bestellt($sitzung, $mein = null, $auf = '') {
	$bestellungen = $sitzung ? kaatai_tisch_bestellungen($sitzung['id']) : array();
	if (!$bestellungen) {
		// Leerer Platzhalter: Das Nachladen tauscht ihn gegen die Karte, sobald bestellt ist.
		return '<div id="bestellt" hidden></div>';
	}
	$html  = '<div class="karte" id="bestellt"><h2 style="margin-top:0">' . esc_html__('Already ordered', 'kaatai-table') . '</h2>';
	$summe = 0.0;
	foreach ($bestellungen as $o) {
		$wartet = (bool) $o->get_meta('_kaatai_wartet');
		$betrag = (float) $o->get_total() - (float) $o->get_total_refunded();
		// Wie beim Kellner: Was noch beim Service liegt, ist nicht bestellt - und nicht in der Summe (Review #190).
		$summe += $wartet ? 0.0 : $betrag;
		$stand_o  = kaatai_tisch_posten_stand($o);
		$gebracht = kaatai_tisch_gebracht_um($o, $stand_o);
		$offen_o  = $wartet ? 0 : kaatai_tisch_offen($o, $stand_o);
		$teil_o   = array_sum(array_column($stand_o, 'gebracht')) > 0;
		/*
		 * Zugeklappt: Kopfzeile mit Stand und Betrag, die Gerichte auf Tipp
		 * (Kahraman 11.11.2026: „ich sehe nur Einzelheiten wenn ich die auch sehen
		 * will"). Offen nur die eben gesendete - der Gast sieht, was ankam.
		 */
		$nr_o   = (string) $o->get_order_number();
		$html  .= '<details class="auf" data-bestellt="' . esc_attr($nr_o) . '" data-auf="b' . esc_attr($nr_o) . '"' . ($nr_o === (string) $auf ? ' open' : '') . ' style="border-top:1px solid #e7e2da;padding:8px 0">'
			// Flex im inneren div, nicht am <summary> selbst: Aeltere Safari legen <summary> nicht als Flex aus (Review 0.9.0).
			. '<summary><div style="display:flex;justify-content:space-between;gap:8px"><span class="leise"><span class="pfeil">▸</span> ' . esc_html(wp_date('H:i', $o->get_date_created()->getTimestamp())) . ' · '
			. ($wartet
				? '<span style="color:#2456b8">' . esc_html__('with the staff, not in the kitchen yet', 'kaatai-table') . '</span>'
				: ($gebracht
					/* translators: %s: Uhrzeit. */
					? '<span data-gebracht style="color:#2f7d32;font-weight:600">✓ ' . esc_html(sprintf(__('fully served at %s', 'kaatai-table'), wp_date('H:i', $gebracht))) . '</span>'
					/* translators: %d: Anzahl. */
					: (0 === array_sum(array_column($stand_o, 'rest'))
						? '<span style="color:#a32020">' . esc_html__('voided', 'kaatai-table') . '</span>'
						: '<span data-offen="' . (int) $offen_o . '">' . esc_html($teil_o
						/* translators: %d: Anzahl. */
						? sprintf(_n('partly served – %d still coming', 'partly served – %d still coming', $offen_o, 'kaatai-table'), $offen_o)
						/* translators: %d: Anzahl. */
						: sprintf(_n('in the kitchen – %d still coming', 'in the kitchen – %d still coming', $offen_o, 'kaatai-table'), $offen_o)) . '</span>')))
			. '</span><strong>' . kaatai_tisch_preis($betrag) . '</strong></div></summary><table>';
		foreach (kaatai_tisch_kuechenbon_positionen($o) as $p) {
			$posten = $o->get_items()[$p['id']] ?? null;
			$rest   = $posten ? kaatai_tisch_rest($o, $posten) : 0;
			$weg    = $p['menge'] - $rest;
			$opt    = array();
			foreach ($p['optionen'] as $o2) {
				$opt[] = $o2[0] ? $o2[0] . ': ' . $o2[1] : $o2[1];
			}
			$gebr  = $wartet ? 0 : ($stand_o[(int) $p['id']]['gebracht'] ?? 0);
			// Je Gericht: angekommen oder noch unterwegs (0.6.0). Ganz gebrachte Bestellungen sagen es schon oben.
			$stand = $wartet || !$rest || $gebracht ? ''
				: ($gebr >= $rest
					? '<span data-posten-gebracht style="color:#2f7d32;font-weight:600"> ✓</span>'
					/* translators: 1: gebracht, 2: bestellt. */
					: ($gebr ? '<span class="leise"> · ' . esc_html(sprintf(__('%1$d of %2$d at your table', 'kaatai-table'), $gebr, $rest)) . '</span>' : '<span class="leise"> · ' . esc_html__('still coming', 'kaatai-table') . '</span>'));
			$html .= '<tr><td style="' . ($rest ? '' : 'color:#8a837a;text-decoration:line-through') . '">' . (int) ($rest ? $rest : $p['menge']) . '× ' . esc_html($p['name']) . $stand
				. ($opt ? '<div class="optionen">' . esc_html(implode(' · ', $opt)) . '</div>' : '')
				/* translators: %d: Anzahl. */
				. ($weg ? '<div style="color:#a32020">' . esc_html(sprintf(__('%d voided', 'kaatai-table'), $weg)) . '</div>' : '')
				. '</td></tr>';
		}
		$html .= '</table></details>';
	}
	// Rechnung je Platz (Vorschau, 0.7.0) - der eigene Platz hervorgehoben.
	$rechnung = kaatai_tisch_rechnung($sitzung['id'], $bestellungen);
	return $html . '<table><tr><th>' . esc_html__('Total so far', 'kaatai-table') . '</th><th class="zahl" data-bestellt-summe>' . kaatai_tisch_preis($summe) . '</th></tr></table>'
		. ($rechnung['plaetze'] ? '<details class="auf" data-auf="rechnung" style="margin-top:16px"><summary><strong style="font-size:18px"><span class="pfeil">▸</span> ' . esc_html__('Bill per seat', 'kaatai-table') . '</strong></summary>' . kaatai_tisch_rechnung_html($rechnung, $mein) . '</details>' : '')
		. '<p class="leise" style="margin-bottom:0">' . esc_html__('You pay the staff at the end – together or separately.', 'kaatai-table') . '</p></div>';
}

function kaatai_tisch_gastseite() {
	$nr = kaatai_tisch_aktuell();
	if ('' === $nr) {
		// Ziel von „Am Tisch bestellen" im Vorwahl-Popup (Theme 0.71.0): erklaeren, wie es geht.
		kaatai_tisch_seite_ausgeben(__('Order at the table', 'kaatai-table'), '<h1>' . esc_html__('Order at the table', 'kaatai-table') . '</h1>'
			. '<div class="karte"><p style="margin-top:0"><strong>' . esc_html__('Please scan the QR code on your table.', 'kaatai-table') . '</strong></p>'
			. '<p>' . esc_html__('Then you order right from your phone – the staff gets your order and brings it to your table. You pay the staff at the end.', 'kaatai-table') . '</p>'
			. '<p class="leise" style="margin-bottom:0">' . esc_html__('The staff will give you the table code.', 'kaatai-table') . '</p></div>'
			. ((string) apply_filters('kaatai_tisch_reservieren_adresse', '') ? '<p><a href="' . esc_url((string) apply_filters('kaatai_tisch_reservieren_adresse', '')) . '">' . esc_html__('Not here yet? Reserve a table', 'kaatai-table') . '</a></p>' : '')
			. '<p style="margin-top:20px">' . kaatai_tisch_cd_knopf(__('View menu', 'kaatai-table'), home_url('/')) . '</p>');
	}
	$hier    = kaatai_tisch_url('tisch');
	$post    = kaatai_tisch_ist_post();
	$meldung = '';
	/*
	 * Jedes Formular hat seine eigene Nonce (Aktion + Tisch). kaatai_tisch_post()
	 * prueft sie, bevor es ein Feld liest; welches Formular kam, sagt die Nonce,
	 * die gilt (wp.org-Review 23.11.2026). Gilt keine: Seite war zu lange offen.
	 */
	$code   = $post ? kaatai_tisch_post('kaatai_tisch_code_' . $nr, array('kaatai_tisch_code' => 'text')) : null;
	$ruf_f  = $post && null === $code ? kaatai_tisch_post('kaatai_tisch_ruf_' . $nr, array('kaatai_tisch_ruf' => 'key')) : null;
	$korb_f = $post && null === $code && null === $ruf_f ? kaatai_tisch_post('kaatai_tisch_korb_' . $nr, array('kaatai_tisch_korb' => 'key', 'kaatai_tisch_wie' => 'key')) : null;
	$platz  = $post && null === $code && null === $ruf_f && null === $korb_f ? kaatai_tisch_post('kaatai_tisch_platz_' . $nr, array('kaatai_tisch_platz' => 'int', 'kaatai_tisch_posten_platz' => 'int', 'kaatai_tisch_korb_posten' => 'key')) : null;
	$senden = $post && null === $code && null === $ruf_f && null === $korb_f && null === $platz ? kaatai_tisch_post('kaatai_tisch_senden_' . $nr, array('kaatai_tisch_senden' => 'text')) : null;
	if ($post && null === $code && null === $ruf_f && null === $korb_f && null === $platz && null === $senden) {
		$meldung = '<p class="warnung">' . esc_html__('This page was open too long. Please try again.', 'kaatai-table') . '</p>';
	}

	// Tischcode eingeben: bindet dieses Handy an die laufende Sitzung.
	if (isset($code['kaatai_tisch_code'])) {
		$c = kaatai_tisch_cookie_lesen();
		$s = kaatai_tisch_sitzung($nr);
		if (!$s) {
			$meldung = '<p class="warnung">' . esc_html__('This table hasn\'t been opened yet.', 'kaatai-table') . '</p>';
		} elseif (!$c) {
			$meldung = '<p class="warnung">' . esc_html__('Please scan the QR code on the table again.', 'kaatai-table') . '</p>';
		} else {
			$eingabe  = preg_replace('/\D/', '', $code['kaatai_tisch_code']);
			// Leer oder zu kurz verbraucht keinen der zehn Versuche.
			$ergebnis = preg_match('/^\d{3}$/', $eingabe) ? kaatai_tisch_code_pruefen($nr, $eingabe) : 'kurz';
			if ('ok' === $ergebnis) {
				kaatai_tisch_gast_cookie($nr, $c['scan'], $s['id']);
				wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_tisch_meldung', array('code' => 'ok'), $hier));
				exit;
			}
			$texte   = array(
				'gesperrt' => __('Too many wrong codes. Please ask the staff for a new table code.', 'kaatai-table'),
				'kurz'     => __('The table code has three digits.', 'kaatai-table'),
				'falsch'   => __('That code isn\'t right. Please try again – or ask the staff.', 'kaatai-table'),
			);
			$meldung = '<p class="warnung">' . esc_html($texte[$ergebnis]) . '</p>';
		}
	}

	// Kellner rufen / Zahlen bitte
	if (isset($ruf_f['kaatai_tisch_ruf'])) {
		// Rufen darf nur, wer am Tisch bestellen darf - eigene Pruefung nach der Nonce.
		if ('' !== kaatai_tisch_berechtigt($nr)) {
			$art = $ruf_f['kaatai_tisch_ruf'];
			// Ein gesperrter Ruf (offen, oder „Zahlen" vor „Kellner") zaehlt nicht - das soll der Gast auch lesen (Review #188, 0.9.0).
			$gezaehlt = kaatai_tisch_ruf_setzen($nr, $art);
			wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_tisch_meldung', array('gerufen' => $art, 'schon' => $gezaehlt ? null : '1'), $hier));
			exit;
		}
		wp_safe_redirect($hier);
		exit;
	}

	/*
	 * Menge aendern direkt auf der Tischseite - sie ist der Warenkorb. Geht auch
	 * ohne Tischcode: Aussuchen darf jeder, nur das Absenden braucht den Code.
	 */
	if (isset($korb_f['kaatai_tisch_korb'], $korb_f['kaatai_tisch_wie'])) {
		$schluessel = $korb_f['kaatai_tisch_korb'];
		$wie        = $korb_f['kaatai_tisch_wie'];
		$posten     = WC()->cart ? WC()->cart->get_cart_item($schluessel) : array();
		if ($posten && in_array($wie, array('plus', 'minus', 'weg'), true)) {
			$menge = (int) $posten['quantity'] + ('plus' === $wie ? 1 : -1);
			// Nicht mehr, als es gibt (Bestand, „nur einzeln") - wie im Warenkorb von WooCommerce (Review #190).
			$hoechst = $posten['data']->get_max_purchase_quantity();
			if ('weg' === $wie || $menge < 1) {
				WC()->cart->remove_cart_item($schluessel);
			} elseif ('plus' === $wie && $hoechst > 0 && $menge > $hoechst) {
				$meldung = '<p class="warnung">' . esc_html(sprintf(
					/* translators: %d: Hoechstmenge. */
					__('There are at most %d of these.', 'kaatai-table'),
					$hoechst
				)) . '</p>';
			} else {
				WC()->cart->set_quantity($schluessel, $menge);
			}
		}
		if ('' === $meldung) {
			wp_safe_redirect($hier . '#auswahl');
			exit;
		}
	}

	/*
	 * PLATZ (0.7.0): Der Gast tippt seinen Stuhl auf der Tischskizze an - das
	 * Geraet merkt ihn sich. Gerichte im Korb ohne eigenen Platz bekommen ihn
	 * beim Absenden. Einzelne Gerichte lassen sich auf einen anderen Platz
	 * oder „für den Tisch" setzen.
	 */
	if (isset($platz['kaatai_tisch_platz']) || isset($platz['kaatai_tisch_posten_platz'])) {
		// Platz waehlen darf nur, wer am Tisch bestellen darf - eigene Pruefung nach der Nonce.
		if ('' === kaatai_tisch_berechtigt($nr)) {
			$meldung = '<p class="warnung">' . esc_html__('This page was open too long. Please try again.', 'kaatai-table') . '</p>';
		} else {
			$max = kaatai_tisch_plaetze($nr);
			if (isset($platz['kaatai_tisch_platz'])) {
				$alt = kaatai_tisch_geraet_platz($nr);
				$neu = max(0, min($max, $platz['kaatai_tisch_platz']));
				kaatai_tisch_geraet_platz_setzen($nr, $neu);
				// Platz korrigiert: was mit dem alten Platz im Korb liegt, wandert mit (Review 0.7.0).
				if (null !== $alt && $alt !== $neu && WC()->cart) {
					foreach (WC()->cart->get_cart() as $k => $posten) {
						if (isset($posten['kaatai_platz']) && (int) $posten['kaatai_platz'] === $alt) {
							kaatai_tisch_korb_platz_setzen($k, $neu);
						}
					}
				}
			} elseif (WC()->cart) {
				kaatai_tisch_korb_platz_setzen($platz['kaatai_tisch_korb_posten'] ?? '', max(0, min($max, $platz['kaatai_tisch_posten_platz'])));
			}
			wp_safe_redirect($hier . '#auswahl');
			exit;
		}
	}

	if (isset($senden['kaatai_tisch_senden'])) {
		/*
		 * Kein Feld „Name oder Platz" mehr: Im Test verwirrte es mehr, als es
		 * half (Kahraman 08.11.2026). Getrennt zahlen geht ueber die Betraege
		 * je Bestellung in der Service-Ansicht.
		 */
		// Nur wer bestellen darf, wird nach dem Platz gefragt - sonst sagt bestellung_anlegen, was fehlt (Review 0.7.0).
		if ('' !== kaatai_tisch_berechtigt($nr) && kaatai_tisch_korb_ohne_platz($nr)) {
			$ergebnis = new WP_Error('platz', __('Please tap your seat at the top first – so the staff brings everything to the right seat.', 'kaatai-table'));
		} else {
			kaatai_tisch_korb_plaetze_fuellen($nr);
			$ergebnis = kaatai_tisch_bestellung_anlegen($nr);
			// Am Gaeste-Tablet bestellt als Naechstes jemand anderes: Platz wieder offen.
			if (!is_wp_error($ergebnis) && 'tablet' === kaatai_tisch_berechtigt($nr)) {
				kaatai_tisch_geraet_platz_setzen($nr, null);
			}
		}
		if (is_wp_error($ergebnis)) {
			$meldung = '<p class="warnung">' . esc_html($ergebnis->get_error_message()) . '</p>';
		} else {
			// Erst weiterleiten, dann zeigen: Ein Neuladen schickt sonst das Formular noch einmal.
			wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_tisch_meldung', array('gesendet' => $ergebnis->get_order_number()), $hier));
			exit;
		}
	}

	$geraet = kaatai_tisch_berechtigt($nr);
	$tablet = '' !== kaatai_tisch_tablet();
	// Meldungen nach einer Weiterleitung - die Adresse traegt eine eigene Nonce (wp.org-Review 23.11.2026).
	$get    = kaatai_tisch_get('kaatai_tisch_meldung', array('gesendet' => 'text', 'code' => 'key', 'gerufen' => 'key', 'schon' => 'key'));
	$sitz   = kaatai_tisch_sitzung($nr);
	// Der offene Ruf dieses Tisches - Knopf gesperrt, Uhrzeit dabei (0.9.0). Nur wer rufen darf, braucht ihn.
	$ruf    = $sitz && '' !== $geraet ? kaatai_tisch_ruf_lesen(kaatai_tisch_zeile_lesen('kaatai_tisch_ruf_' . $nr)) : null;
	$gesendet = $get['gesendet'] ?? '';
	/*
	 * Meldungen nach einer Aktion stehen nur kurz da (`data-kurz`, das Skript
	 * unten blendet sie nach 5 s aus); was bleibt, steht als Zustand an seinem
	 * Platz - Kahraman 11.11.2026: „das muss da auch nicht permanent zu sehen sein".
	 */
	if ('' !== $gesendet) {
		$meldung = '<p class="hinweis" data-kurz>' . esc_html(sprintf(
			'tablet' === $geraet
				/* translators: %s: Bestellnummer. */
				? __('Thanks! Order %s is with the staff. They\'ll be right over and send it to the kitchen.', 'kaatai-table')
				/* translators: %s: Bestellnummer. */
				: __('Thanks! Your order %s is in the kitchen. You can order more anytime.', 'kaatai-table'),
			$gesendet
		)) . '</p>';
	} elseif (isset($get['code']) && 'handy' === $geraet) {
		$meldung = '<p class="hinweis" data-kurz>' . esc_html__('All set! You can now order right from your phone.', 'kaatai-table') . '</p>';
	} elseif (isset($get['gerufen']) && isset(kaatai_tisch_ruf_arten()[$get['gerufen']])) {
		$meldung = '<p class="hinweis" data-kurz>' . esc_html(!empty($get['schon'])
			? ($ruf
				/* translators: %s: Uhrzeit. */
				? sprintf(__('The staff was called at %s and will be right over.', 'kaatai-table'), wp_date('H:i', $ruf['zuletzt']))
				: __('The staff was just called and will be right over.', 'kaatai-table'))
			: ('zahlen' === $get['gerufen']
				? __('The staff knows and will come by with the bill.', 'kaatai-table')
				: __('The staff knows and will be right over.', 'kaatai-table'))) . '</p>';
	}

	$offen = (bool) $sitz;
	$korb  = WC()->cart;
	$shop  = wc_get_page_permalink('shop');
	/*
	 * Kopf (0.9.0): Der Erklaersatz liegt hinter dem ⓘ - ein <details>, weil ein
	 * Tooltip auf dem Handy kein Hover hat. Darunter, seit wann der Tisch offen ist.
	 */
	$info = !$offen ? '' : ('tablet' === $geraet
		? __('Take your time choosing and send your selection to the staff – they\'ll send it to the kitchen. You pay the staff at the end.', 'kaatai-table')
		: ('handy' === $geraet ? __('Take your time choosing and send your order straight to the kitchen. You pay the staff at the end. Tap your seat so the staff brings everything to the right seat and splitting the bill is easy.', 'kaatai-table') : ''));
	$html  = '<div class="kopf"><h1 style="margin:0">' . esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr)) . '</h1>'
		. ($info ? '<details class="info" id="info"><summary aria-label="' . esc_attr__('Help', 'kaatai-table') . '">i</summary><p>' . esc_html($info) . '</p></details>' : '')
		. '</div>';
	if (!$offen) {
		$html .= '<p class="warnung">' . esc_html__('This table hasn\'t been opened yet. Please let the staff know – you can start choosing already.', 'kaatai-table') . '</p>';
	} else {
		/* translators: %s: Uhrzeit. */
		$html .= '<p class="leise" data-tisch-seit style="margin:2px 0 8px">' . esc_html(sprintf(__('open since %s', 'kaatai-table'), wp_date('H:i', (int) $sitz['seit']))) . '</p>';
	}
	$html .= $meldung;
	$pause = kaatai_tisch_pause_text();
	if ($offen && '' !== $pause) {
		$html .= '<p class="warnung">' . esc_html($pause) . ' ' . esc_html__('Your selection stays here.', 'kaatai-table') . '</p>';
	}

	// Ohne Code: erst der Code, dann alles andere.
	if ($offen && '' === $geraet) {
		$html .= '<form method="post" class="karte">' . wp_nonce_field('kaatai_tisch_code_' . $nr, '_wpnonce', false, false)
			. '<label for="kaatai-code">' . esc_html__('Table code – the staff will give it to you', 'kaatai-table') . '</label>'
			. '<input type="tel" id="kaatai-code" name="kaatai_tisch_code" inputmode="numeric" pattern="[0-9]{3}" maxlength="3" required autocomplete="off" style="font-size:32px;letter-spacing:8px;text-align:center">'
			. '<p><button type="submit" class="knopf knopf--breit">' . esc_html__('Next', 'kaatai-table') . '</button></p>'
			. '<p class="leise">' . esc_html__('So only guests actually seated at this table can order. You can start choosing now.', 'kaatai-table') . '</p></form>';
	}

	/*
	 * DIE TISCHSEITE IST DER WARENKORB: Menge aendern, entfernen, absenden -
	 * ohne Kasse (Kahraman 08.11.2026). Darunter, was dieser Tisch schon
	 * bestellt hat; vorher war eine Bestellung nach dem Absenden von der Seite
	 * verschwunden („Noch nichts ausgewählt").
	 */
	$leer  = !$korb || $korb->is_empty();
	$mein  = '' !== $geraet ? kaatai_tisch_geraet_platz($nr) : null;
	$platz_nonce = wp_nonce_field('kaatai_tisch_platz_' . $nr, '_wpnonce', false, false);
	if ($offen && '' !== $geraet) {
		// Noch kein Platz: die Skizze offen. Mit Platz: eine Zeile, die Skizze zum Aufklappen.
		// Mit Platz keine eigene Karte mehr, nur die Zeile unter dem Kopf (0.9.0).
		$html .= null === $mein
			? '<div class="karte" id="platz"><h2 style="margin-top:0">' . esc_html__('Where are you sitting?', 'kaatai-table') . '</h2><p class="leise">' . esc_html('tablet' === $geraet ? __('Tap the seat you\'re ordering for, or order for the whole table.', 'kaatai-table') : __('Tap your seat or order for the whole table.', 'kaatai-table')) . '</p>' . kaatai_tisch_skizze($nr, null, $platz_nonce) . '</div>'
			// Tisch, Plaetze und fuer wen bestellt wird: immer sichtbar, nicht mehr zum Aufklappen (Kahraman 18.11.2026: „vom Einklappen des Tisches irritiert").
			: '<div id="platz"><p style="font-size:18px;margin:0 0 8px"><strong data-mein-platz="' . (int) $mein . '">' . esc_html(sprintf(/* translators: %s: seat name. */ __('You\'re ordering for: %s', 'kaatai-table'), kaatai_tisch_platz_text($mein))) . '</strong> <span class="leise">· ' . esc_html__('tap another seat to change', 'kaatai-table') . '</span></p>' . kaatai_tisch_skizze($nr, $mein, $platz_nonce) . '</div>';
	}
	// Leerer Korb: keine Karte „Noch nichts ausgewählt" mehr, der Knopf zur Speisekarte reicht (0.9.0).
	if (!$leer) {
		$html .= '<div class="karte" id="auswahl"><h2 style="margin-top:0">' . esc_html__('Your selection – not sent yet', 'kaatai-table') . '</h2>';
		$menge_knopf = function ($schluessel, $wie, $zeichen, $titel) use ($nr) {
			return '<form method="post" style="display:inline">' . wp_nonce_field('kaatai_tisch_korb_' . $nr, '_wpnonce', false, false)
				. '<input type="hidden" name="kaatai_tisch_korb" value="' . esc_attr($schluessel) . '"><input type="hidden" name="kaatai_tisch_wie" value="' . esc_attr($wie) . '">'
				. '<button type="submit" class="knopf knopf--hell" aria-label="' . esc_attr($titel) . '" style="min-width:44px;min-height:44px;padding:0 10px">' . $zeichen . '</button></form>';
		};
		$html .= '<table>';
		// Merkmale ohne Wahl („Speisegruppe: Vegetarisch") nur hier weglassen, nicht im Warenkorb des Shops (1.4.1).
		$ohne_wahl = function ($daten, $posten) {
			return array_values(array_filter((array) $daten, function ($d) use ($posten) {
				return !kaatai_tisch_merkmal_ohne_wahl($posten['data'] ?? null, (string) ($d['key'] ?? ($d['name'] ?? '')));
			}));
		};
		add_filter('woocommerce_get_item_data', $ohne_wahl, 99, 2);
		foreach ($korb->get_cart() as $schluessel => $posten) {
			$optionen = wc_get_formatted_cart_item_data($posten, true);
			$name     = $posten['data']->get_name();
			$p_platz  = isset($posten['kaatai_platz']) ? (int) $posten['kaatai_platz'] : $mein;
			$wahl     = '';
			if ('' !== $geraet && null !== $p_platz) {
				$wahl = '<form method="post" style="display:inline-flex;gap:6px;align-items:center;margin-top:6px">' . $platz_nonce
					. '<input type="hidden" name="kaatai_tisch_korb_posten" value="' . esc_attr($schluessel) . '">'
					. '<label class="leise" for="pl-' . esc_attr($schluessel) . '">' . esc_html__('for', 'kaatai-table') . '</label>'
					. '<select id="pl-' . esc_attr($schluessel) . '" name="kaatai_tisch_posten_platz" onchange="this.form.submit()" style="min-height:40px;font-size:16px">';
				$wahl .= kaatai_tisch_platz_optionen($nr, $p_platz) . '</select><noscript><button type="submit" class="knopf knopf--hell">OK</button></noscript></form>';
			}
			$html    .= '<tr><td><strong>' . esc_html($name) . '</strong>'
				. ($optionen ? '<div class="optionen">' . nl2br(esc_html(trim($optionen))) . '</div>' : '')
				. $wahl
				. '<div style="display:flex;align-items:center;gap:8px;margin-top:6px">'
				/* translators: %s: Gericht. */
				. $menge_knopf($schluessel, 'minus', '−', sprintf(__('One less: %s', 'kaatai-table'), $name))
				. '<strong style="min-width:28px;text-align:center" data-menge>' . (int) $posten['quantity'] . '</strong>'
				/* translators: %s: Gericht. */
				. $menge_knopf($schluessel, 'plus', '+', sprintf(__('One more: %s', 'kaatai-table'), $name))
				/* translators: %s: Gericht. */
				. $menge_knopf($schluessel, 'weg', esc_html__('Remove', 'kaatai-table'), sprintf(__('Remove: %s', 'kaatai-table'), $name))
				. '</div></td><td class="zahl">' . wp_kses_post($korb->get_product_subtotal($posten['data'], $posten['quantity'])) . '</td></tr>';
		}
		remove_filter('woocommerce_get_item_data', $ohne_wahl, 99);
		$html .= '<tr><th>' . esc_html__('Total', 'kaatai-table') . '</th><th class="zahl">' . wp_kses_post($korb->get_total()) . '</th></tr></table>';
		if ('' !== $geraet && '' === $pause) {
			$html .= '<form method="post" onsubmit="this.querySelector(\'button\').disabled=true;this.querySelector(\'button\').textContent=\'' . esc_js(__('Sending …', 'kaatai-table')) . '\';">'
				. wp_nonce_field('kaatai_tisch_senden_' . $nr, '_wpnonce', false, false)
				// Die Markierung im versteckten Feld, nicht am Knopf: Der Knopf sperrt
				// sich beim Absenden, und ein gesperrter Knopf wird nicht mitgeschickt
				// (gemessen 06.11.2026, der erste Tipp kam nie an).
				. '<input type="hidden" name="kaatai_tisch_senden" value="1">'
				. '<p style="margin-bottom:0"><button type="submit" class="knopf knopf--gruen knopf--breit">'
				. esc_html('tablet' === $geraet ? __('Send to staff', 'kaatai-table') : __('Send to kitchen', 'kaatai-table')) . '</button></p>'
				. '</form>';
		}
		$html .= '</div>';
	}

	/*
	 * Der Weg zur Karte muss auffallen (Kahraman 18.11.2026): gross und gruen, solange
	 * nichts im Korb liegt. Liegt etwas drin, ist „An die Küche senden" der gruene
	 * Knopf - dann tritt „Noch etwas aussuchen" zurueck.
	 */
	$html .= $leer
		? '<p><a class="knopf knopf--gruen knopf--breit" data-zur-karte style="font-size:22px;padding:20px" href="' . esc_url($shop) . '">' . esc_html($offen ? __('Order food & drinks', 'kaatai-table') : __('Choose food & drinks', 'kaatai-table')) . '</a></p>'
		: '<p><a class="knopf knopf--hell knopf--breit" href="' . esc_url($shop) . '">' . esc_html__('Add more', 'kaatai-table') . '</a></p>';

	// Was dieser Tisch schon bestellt hat - nur fuer Geraete mit Code bzw. das Gaeste-Tablet.
	if ($offen && '' !== $geraet) {
		$html .= kaatai_tisch_gast_bestellt($sitz, $mein, $gesendet);
	}

	// Kellner rufen / Zahlen bitte - nur wer auch bestellen darf.
	/*
	 * Ein offener Ruf sperrt seinen Knopf, „Zahlen" sperrt beide; darunter die
	 * Uhrzeit, damit niemand zweimal ruft (Kahraman 11.11.2026). Die Karte traegt
	 * eine id: Das Nachladen unten gibt den Knopf frei, sobald der Kellner
	 * „Erledigt" tippt. Beide Knoepfe gleich hoch, auch wenn einer umbricht.
	 */
	if ('' !== $geraet) {
		$html .= '<div class="karte" id="ruf"><div style="display:flex;gap:8px;align-items:stretch">';
		foreach (kaatai_tisch_ruf_arten() as $art => $text) {
			$zu    = kaatai_tisch_ruf_gesperrt($ruf, $art);
			$html .= '<form method="post" style="flex:1;display:flex">' . wp_nonce_field('kaatai_tisch_ruf_' . $nr, '_wpnonce', false, false)
				. '<input type="hidden" name="kaatai_tisch_ruf" value="' . esc_attr($art) . '">'
				. '<button type="submit" class="knopf knopf--hell" data-ruf="' . esc_attr($art) . '" style="flex:1;display:flex;align-items:center;justify-content:center;text-align:center"' . ($zu ? ' disabled' : '') . '>' . esc_html($text) . '</button></form>';
		}
		$html .= '</div>' . ($ruf ? '<p class="leise" data-ruf-seit style="margin:10px 0 0">' . esc_html(sprintf(
			'zahlen' === $ruf['art']
				/* translators: %s: Uhrzeit. */
				? __('Bill requested at %s – the staff is coming.', 'kaatai-table')
				/* translators: %s: Uhrzeit. */
				: __('Server called at %s – coming right up.', 'kaatai-table'),
			wp_date('H:i', $ruf['zuletzt'])
		)) . '</p>' : '') . '</div>';
	}

	// Am Handy ein Knopf statt eines Links (Kahraman 12.11.2026): Der Gast soll ihn finden, wenn er geht.
	$html .= $tablet
		? '<p class="leise" style="text-align:center;margin-top:32px"><a href="' . esc_url(kaatai_tisch_url('tisch', 'tablet/')) . '">' . esc_html__('Staff: switch tablet', 'kaatai-table') . '</a></p>'
		: '<p class="leise" style="text-align:center;margin:32px 0 6px">' . esc_html__('No longer at the table?', 'kaatai-table') . '</p>'
			. '<a class="knopf knopf--hell knopf--breit" href="' . esc_url(kaatai_tisch_get_adresse('kaatai_tisch_verlassen', array('verlassen' => '1'), $hier)) . '">' . esc_html__('Exit ordering mode', 'kaatai-table') . '</a>';

	/*
	 * „Schon bestellt“ und die Ruf-Karte nachziehen: Tippt der Kellner
	 * „Gebracht“ oder „Erledigt“, soll der Gast es sehen, ohne neu zu laden
	 * (Review #191, 0.9.0). Nur diese Karten werden getauscht - die Auswahl
	 * bleibt, wie sie ist. Aufgeklappte Bestellungen bleiben aufgeklappt: Das
	 * `open` wird vor dem Vergleich abgezogen und nach dem Tausch wieder gesetzt.
	 *
	 * Meldungen mit `data-kurz` blenden nach 5 s aus, und der Anlass verschwindet
	 * aus der Adresse - sonst kaeme „Danke!“ beim Neuladen wieder. ES5 wie das
	 * Service-Skript.
	 */
	$fuss = '(function(){'
		. 'var k=document.querySelectorAll("[data-kurz]");if(k.length)setTimeout(function(){for(var i=0;i<k.length;i++)k[i].className+=" weg";},5000);'
		. 'if(window.history&&history.replaceState&&/[?&](gesendet|code|gerufen|schon|_wpnonce)=/.test(location.search)){var q=location.search.replace(/^\?/,"").split("&").filter(function(x){return !/^(gesendet|code|gerufen|schon|_wpnonce)=/.test(x);}).join("&");history.replaceState(null,"",location.pathname+(q?"?"+q:"")+location.hash);}'
		. 'function ohneAuf(e){var c=e.cloneNode(true),d=c.querySelectorAll("details[open]");for(var i=0;i<d.length;i++)d[i].removeAttribute("open");return c.outerHTML;}'
		. 'function tausch(doc,id){var neu=doc.getElementById(id),alt=document.getElementById(id);if(!neu||!alt||neu.outerHTML===ohneAuf(alt))return;'
		. 'var auf=[],d=alt.querySelectorAll("details[open][data-auf]");for(var i=0;i<d.length;i++)auf.push(d[i].getAttribute("data-auf"));'
		. 'neu=document.importNode(neu,true);alt.parentNode.replaceChild(neu,alt);for(i=0;i<auf.length;i++){var e=neu.querySelector("details[data-auf=\""+auf[i]+"\"]");if(e)e.open=true;}}'
		. 'function z(){if(document.hidden||!window.fetch||!window.DOMParser)return;'
		. 'fetch(location.pathname,{credentials:"same-origin",cache:"no-store"}).then(function(r){return r.ok?r.text():"";}).then(function(t){'
		. 'if(!t)return;var doc=new DOMParser().parseFromString(t,"text/html");tausch(doc,"bestellt");tausch(doc,"ruf");'
		. '})["catch"](function(){});}setInterval(z,20000);document.addEventListener("visibilitychange",z);window.kaataiGastNachladen=z;})();';

	kaatai_tisch_seite_ausgeben(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $nr), $html, 0, $fuss);
}

/** Die Seite fuer QR-Code, /tisch/ und Tablet, wenn Am Tisch bestellen aus ist (1.1.0). */
function kaatai_tisch_am_tisch_aus() {
	kaatai_tisch_seite_ausgeben(
		__('Order at the table', 'kaatai-table'),
		'<h1>' . esc_html__('Order at the table', 'kaatai-table') . '</h1><p class="leise">' . esc_html(get_bloginfo('name')) . '</p>'
		. '<p class="warnung" data-am-tisch-aus>' . esc_html__('Ordering at the table isn\'t available right now. Our staff will be happy to take your order.', 'kaatai-table') . '</p>'
		. '<p style="margin-top:20px">' . kaatai_tisch_cd_knopf(__('View menu', 'kaatai-table'), home_url('/')) . '</p>',
		60   // Gaeste-Tablets haengen fest am Tisch: wieder an, sind sie nach spaetestens einer Minute zurueck (Review #226).
	);
}
