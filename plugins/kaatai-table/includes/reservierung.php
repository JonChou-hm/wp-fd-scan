<?php
/**
 * Tisch reservieren (0.10.0, #210) - Entscheidungen Kahraman 12.11.2026,
 * Vault `github-GastroMarketing/design-tisch-reservieren-und-standardvariante.md`.
 *
 *   Gast:    /reservieren/ -> Personen + Tag -> Uhrzeit -> Tisch + Kontakt ->
 *            „Verbindlich reservieren". Sofort fest, wenn frei. Mail mit Link,
 *            ueber den er selbst stornieren kann.
 *   Betrieb: Mail bei jeder Reservierung und jedem Storno; /service/ zeigt den
 *            Reiter „Reservierungen", „R 19:00" im Lageplan und einen Hinweis
 *            beim Freigeben eines reservierten Tisches.
 *
 * KEINE WOOCOMMERCE-BESTELLUNG. Jede Bestellung loest einen Kuechenbon aus und
 * zaehlt in Umsatz, Lager und Mails. Eine Reservierung ist ein eigener,
 * nicht oeffentlicher Beitragstyp `kaatai_reservierung`.
 *
 * DOPPELBUCHUNG. Je Tisch und 15-Minuten-Block eine Zeile per `INSERT IGNORE`
 * (`kaatai_tisch_zeile_anlegen`, dasselbe Muster wie das Oeffnen eines
 * Tisches): `kaatai_tisch_rb_<YmdHi in UTC>_<nr>`, Wert = Schluessel der Reservierung.
 * Zwei Gaeste, die im selben Augenblick absenden, bekommen nie denselben
 * Tisch - die Datenbank laesst genau eine Zeile zu. Feste 15 Minuten statt des
 * Rasters: Wer das Raster spaeter von 30 auf 15 stellt, darf alte und neue
 * Reservierungen nicht aneinander vorbei schieben.
 *
 *   kaatai_tisch_reservierung   Einstellungen (an, dauer, raster, tage, vorlauf, mail, telefon, oez,
 *                               erinnerung, sperrtage - die letzten beiden seit 1.1.0)
 *   kaatai_tisch_rb_<YmdHi>_<nr> belegter Block
 *   kaatai_tisch_re_<md5>        ein abgeschicktes Formular (Doppeltipp), Wert = Zeitpunkt
 *
 * DATENSCHUTZ. Name, Telefon und Mail werden 30 Tage nach dem Termin mit der
 * ganzen Reservierung geloescht (taeglicher Lauf).
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

define('KAATAI_TISCH_RES_BLOCK', 15);
define('KAATAI_TISCH_RES_AUFHEBEN_TAGE', 30);
// So weit im Voraus traegt der Service ein (1.1.0) - Auswahl und Pruefung nutzen dieselbe Grenze.
define('KAATAI_TISCH_RES_SERVICE_TAGE', 90);

add_action('init', function () {
	register_post_type('kaatai_reservierung', array(
		'label'           => __('Reservations', 'kaatai-table'),
		'public'          => false,
		'show_ui'         => false,
		'show_in_rest'    => false,
		'rewrite'         => false,
		'query_var'       => false,
		'supports'        => array('title'),
		'capability_type' => 'post',
	));
	add_rewrite_rule('^' . kaatai_tisch_pfad('reservieren') . '/?$', 'index.php?kaatai_reservieren=1', 'top');
});

add_filter('query_vars', function ($vars) {
	$vars[] = 'kaatai_reservieren';
	return $vars;
});

/* ==================================================================
   EINSTELLUNGEN
   ================================================================== */

/** @return array{an:bool, dauer:int, raster:int, tage:int, vorlauf:int, mail:string, telefon:string, oez:string, erinnerung:int, sperrtage:string} */
function kaatai_tisch_res_einstellung() {
	$e = (array) get_option('kaatai_tisch_reservierung', array());
	return array(
		'an'      => !empty($e['an']),
		'dauer'   => isset($e['dauer']) ? (int) $e['dauer'] : 120,
		'raster'  => isset($e['raster']) ? (int) $e['raster'] : 30,
		'tage'    => isset($e['tage']) ? (int) $e['tage'] : 30,
		'vorlauf' => isset($e['vorlauf']) ? (int) $e['vorlauf'] : 120,
		'mail'    => isset($e['mail']) ? (string) $e['mail'] : '',
		'telefon' => isset($e['telefon']) ? (string) $e['telefon'] : '',
		'oez'     => isset($e['oez']) ? (string) $e['oez'] : '',
		// Stunden vor dem Termin, 0 = keine Erinnerung (1.1.0).
		'erinnerung' => isset($e['erinnerung']) ? (int) $e['erinnerung'] : 3,
		'sperrtage'  => isset($e['sperrtage']) ? (string) $e['sperrtage'] : '',
	);
}

/** Wer die Mails des Betriebs bekommt: eigene Angabe, sonst der Kuechenbon-Empfaenger, sonst admin_email. */
function kaatai_tisch_res_betrieb_mail() {
	$e = kaatai_tisch_res_einstellung();
	if (is_email($e['mail'])) {
		return $e['mail'];
	}
	$bon = (array) get_option('woocommerce_kaatai_kuechenbon_settings', array());
	foreach (array_map('trim', explode(',', (string) ($bon['recipient'] ?? ''))) as $an) {
		if (is_email($an)) {
			return $an;
		}
	}
	return (string) get_option('admin_email');
}

/** Ist die Reservierung an? Nur dann gibt es /reservieren/ und den Link im Kopf. */
function kaatai_tisch_res_an() {
	return kaatai_tisch_res_einstellung()['an'];
}

/*
 * Der Link „Tisch reservieren" im Kopf des Themes kaatai-shop. Andere Themes
 * (Salient in den mor3-Shops) fragen den Filter nicht - dort setzt der
 * Betrieb den Link selbst ins Menue.
 */
add_filter('kaatai_tisch_reservieren_adresse', function ($adresse) {
	return kaatai_tisch_res_an() ? kaatai_tisch_url('reservieren') : $adresse;
});

/*
 * „Am Tisch bestellen" im Vorwahl-Popup des Themes (0.10.1) - nur, wenn der
 * Betrieb Tische angelegt hat. Ohne Tische gibt es keinen QR-Code, und /tisch/
 * schickte den Gast ins Leere (Review 0.10.1).
 */
add_filter('kaatai_tisch_bestellen_adresse', function ($adresse) {
	return kaatai_tisch_daten()['tische'] && kaatai_tisch_funktion_an('am_tisch') ? kaatai_tisch_url('tisch') : $adresse;
});

/**
 * Uhrzeit fuer Mails und Bestaetigung - im Format der Uebersetzung
 * (Deutsch: „18:00 Uhr", Englisch: „18:00").
 */
function kaatai_tisch_uhrzeit($zeitpunkt) {
	return wp_date(_x('H:i', 'time of day, PHP date format', 'kaatai-table'), $zeitpunkt);
}

/**
 * Oeffnungszeiten je Wochentag (0 = Sonntag) als ['11:00', '22:00'].
 *
 * Aus dem Theme, wenn es sie fuehrt (`kaatai_shop_oeffnungszeiten`) - eine
 * Quelle fuer Lieferzeiten und Reservierung. Sonst aus den Einstellungen,
 * Zeilen „Mo;11:00;22:00"; ein fehlender Tag ist Ruhetag.
 *
 * @return array<int, array{0:string, 1:string}>
 */
function kaatai_tisch_res_oeffnungszeiten() {
	if (function_exists('kaatai_shop_oeffnungszeiten')) {
		return (array) kaatai_shop_oeffnungszeiten();
	}
	/*
	 * Andere Quellen (Code-Snippet, eigenes Theme) liefern ihre Zeiten ueber
	 * diesen Filter: [0 = Sonntag … 6 = Samstag => ['11:00', '22:00']].
	 * Leer heisst: die Zeilen aus den Einstellungen gelten.
	 */
	$fremd = apply_filters('kaatai_tisch_oeffnungszeiten', array());
	if (is_array($fremd) && $fremd) {
		return $fremd;
	}
	/*
	 * Uebergang fuer die mor3-Shops (Salient, Snippet „Mor3 Öffnungszeiten (Demo)",
	 * 1 = Montag … 7 = Sonntag), bis ihr Snippet den Filter oben bedient - sonst
	 * waere dort ab 1.0.0 jeder Tag Ruhetag (Review 1.0.0).
	 */
	if (function_exists('mor3_oz_zeiten')) {
		$zeiten = array();
		foreach ((array) mor3_oz_zeiten() as $n => $z) {
			$zeiten[(int) $n % 7] = $z;
		}
		return $zeiten;
	}
	// Deutsche und englische Kuerzel; keines ist in beiden Sprachen ein anderer Tag.
	$tage   = array('so' => 0, 'mo' => 1, 'di' => 2, 'mi' => 3, 'do' => 4, 'fr' => 5, 'sa' => 6, 'su' => 0, 'tu' => 2, 'we' => 3, 'th' => 4);
	$zeiten = array();
	foreach (preg_split('/\R/', kaatai_tisch_res_einstellung()['oez']) as $zeile) {
		$t = array_map('trim', explode(';', $zeile));
		$w = strtolower(substr($t[0] ?? '', 0, 2));
		if (isset($tage[$w]) && preg_match('/^\d{1,2}:\d{2}$/', $t[1] ?? '') && preg_match('/^\d{1,2}:\d{2}$/', $t[2] ?? '')) {
			$zeiten[$tage[$w]] = array($t[1], $t[2]);
		}
	}
	return $zeiten;
}

/** Formularteil fuer WooCommerce -> Tische (tische.php). */
function kaatai_tisch_res_einstellungen_html() {
	$e     = kaatai_tisch_res_einstellung();
	// Am Ergebnis, nicht an has_filter(): Ein Filter, der nichts liefert, darf das Feld nicht verstecken (Review 1.0.0).
	$fremd = apply_filters('kaatai_tisch_oeffnungszeiten', array());
	$theme = function_exists('kaatai_shop_oeffnungszeiten') || function_exists('mor3_oz_zeiten') || (is_array($fremd) && $fremd);
	ob_start();
	?>
	<h2 id="reservierung"><?php esc_html_e('Reserve a table', 'kaatai-table'); ?></h2>
	<p class="description"><?php
		printf(
			/* translators: %s: Adresse der Reservierungsseite. */
			esc_html__('Guests reserve at %s – confirmed instantly if a suitable table is free. To keep a table for walk-ins only, add “;no” to the end of its line above.', 'kaatai-table'),
			'<code>' . esc_html(kaatai_tisch_url('reservieren')) . '</code>'
		);
	?></p>
	<table class="form-table">
		<tr>
			<th><?php esc_html_e('Reservation', 'kaatai-table'); ?></th>
			<td><strong><?php echo $e['an'] ? esc_html__('on', 'kaatai-table') : esc_html__('off', 'kaatai-table'); ?></strong> · <a href="<?php echo esc_url(admin_url('admin.php?page=kaatai-tische')); ?>"><?php esc_html_e('Switch on or off in the overview', 'kaatai-table'); ?></a></td>
		</tr>
		<tr>
			<th><label for="res_dauer"><?php esc_html_e('Duration (min)', 'kaatai-table'); ?></label></th>
			<td><input type="number" id="res_dauer" name="res[dauer]" min="30" max="360" step="15" value="<?php echo esc_attr($e['dauer']); ?>" style="width:6em">
			<p class="description"><?php esc_html_e('How long the table is occupied. Multiple of 15.', 'kaatai-table'); ?></p></td>
		</tr>
		<tr>
			<th><label for="res_raster"><?php esc_html_e('Time slot interval (min)', 'kaatai-table'); ?></label></th>
			<td><select id="res_raster" name="res[raster]"><?php foreach (array(15, 30, 60) as $r) : ?><option value="<?php echo (int) $r; ?>" <?php selected($e['raster'], $r); ?>><?php echo (int) $r; ?></option><?php endforeach; ?></select></td>
		</tr>
		<tr>
			<th><label for="res_tage"><?php esc_html_e('Days in advance', 'kaatai-table'); ?></label></th>
			<td><input type="number" id="res_tage" name="res[tage]" min="1" max="180" value="<?php echo esc_attr($e['tage']); ?>" style="width:6em"></td>
		</tr>
		<tr>
			<th><label for="res_vorlauf"><?php esc_html_e('Minimum notice (min)', 'kaatai-table'); ?></label></th>
			<td><input type="number" id="res_vorlauf" name="res[vorlauf]" min="0" max="2880" step="15" value="<?php echo esc_attr($e['vorlauf']); ?>" style="width:6em">
			<p class="description"><?php esc_html_e('How far ahead guests must reserve. 120 = two hours from now at the earliest.', 'kaatai-table'); ?></p></td>
		</tr>
		<tr>
			<th><label for="res_mail"><?php esc_html_e('Email to the restaurant', 'kaatai-table'); ?></label></th>
			<td><input type="email" class="regular-text" id="res_mail" name="res[mail]" value="<?php echo esc_attr($e['mail']); ?>" placeholder="<?php echo esc_attr(kaatai_tisch_res_betrieb_mail()); ?>">
			<p class="description"><?php esc_html_e('Empty = kitchen ticket recipient.', 'kaatai-table'); ?></p></td>
		</tr>
		<tr>
			<th><label for="res_telefon"><?php esc_html_e('Phone for guests', 'kaatai-table'); ?></label></th>
			<td><input type="text" class="regular-text" id="res_telefon" name="res[telefon]" value="<?php echo esc_attr($e['telefon']); ?>">
			<p class="description"><?php esc_html_e('Shown in the email and for large groups (“Please call us”).', 'kaatai-table'); ?></p></td>
		</tr>
		<tr>
			<th><label for="res_erinnerung"><?php esc_html_e('Reminder email (hours before)', 'kaatai-table'); ?></label></th>
			<td><input type="number" id="res_erinnerung" name="res[erinnerung]" min="0" max="48" value="<?php echo esc_attr($e['erinnerung']); ?>" style="width:6em">
			<p class="description"><?php esc_html_e('The guest gets a reminder with the cancel link this many hours before the reservation. 0 = no reminder. Not sent if the guest booked within this time.', 'kaatai-table'); ?></p></td>
		</tr>
		<tr>
			<th><label for="res_sperrtage"><?php esc_html_e('Closed days', 'kaatai-table'); ?></label></th>
			<td><textarea class="code" rows="5" cols="44" id="res_sperrtage" name="res[sperrtage]"><?php echo esc_textarea($e['sperrtage']); ?></textarea>
			<p class="description"><?php esc_html_e('No online reservations on these days, e.g. holidays or a private event. One line each: 24.12.2026 or a range 27.07.2026-09.08.2026, optionally followed by “; reason”. Staff can still add reservations.', 'kaatai-table'); ?></p>
			<?php $kommend = kaatai_tisch_res_sperrtage_kommend(); if ($kommend) : ?><p><?php echo esc_html(sprintf(/* translators: %s: list of closed days. */ __('Next closed days: %s', 'kaatai-table'), implode(' · ', $kommend))); ?></p><?php endif; ?></td>
		</tr>
		<tr>
			<th><label for="res_oez"><?php esc_html_e('Opening hours', 'kaatai-table'); ?></label></th>
			<td><?php if ($theme) : ?>
				<p><?php esc_html_e('Taken from the shop (the same as for delivery, pickup and the “Open now” bar).', 'kaatai-table'); ?></p>
			<?php else : ?>
				<textarea class="code" rows="7" cols="30" id="res_oez" name="res[oez]"><?php echo esc_textarea($e['oez']); ?></textarea>
				<p class="description"><?php esc_html_e('One line per day: Mo;11:00;22:00. A missing day is a closed day.', 'kaatai-table'); ?></p>
			<?php endif; ?></td>
		</tr>
	</table>
	<?php
	return (string) ob_get_clean();
}

/** Speichern aus WooCommerce -> Tische. Fehlt das Feld (altes Formular), bleibt alles, wie es ist. */
function kaatai_tisch_res_einstellungen_speichern($post) {
	if (!isset($post['res']) || !is_array($post['res'])) {
		return;
	}
	$r     = $post['res'];
	$alt   = kaatai_tisch_res_einstellung();
	$dauer = (int) ($r['dauer'] ?? $alt['dauer']);
	update_option('kaatai_tisch_reservierung', array(
		// An und aus nur noch in der Uebersicht (1.1.0) - dieses Formular laesst den Schalter, wie er ist.
		'an'      => $alt['an'],
		'dauer'   => min(360, max(30, (int) (round($dauer / KAATAI_TISCH_RES_BLOCK) * KAATAI_TISCH_RES_BLOCK))),
		'raster'  => in_array((int) ($r['raster'] ?? 0), array(15, 30, 60), true) ? (int) $r['raster'] : $alt['raster'],
		'tage'    => min(180, max(1, (int) ($r['tage'] ?? $alt['tage']))),
		'vorlauf' => min(2880, max(0, (int) ($r['vorlauf'] ?? $alt['vorlauf']))),
		'mail'    => is_email(trim((string) ($r['mail'] ?? ''))) ? sanitize_email((string) $r['mail']) : '',
		'telefon' => sanitize_text_field((string) ($r['telefon'] ?? '')),
		'oez'     => isset($r['oez']) ? sanitize_textarea_field((string) $r['oez']) : $alt['oez'],
		'erinnerung' => isset($r['erinnerung']) ? min(48, max(0, (int) $r['erinnerung'])) : $alt['erinnerung'],
		'sperrtage'  => isset($r['sperrtage']) ? sanitize_textarea_field((string) $r['sperrtage']) : $alt['sperrtage'],
	), false);
}

/* ==================================================================
   SPERRTAGE (1.1.0)
   ================================================================== */

/**
 * Die Sperrtage als Zeitraeume. Zeilen „24.12.2026", „2026-12-24" oder
 * „27.07.2026-09.08.2026", dahinter wahlweise „; Grund". Unlesbares wird
 * uebergangen.
 *
 * @return array<int, array{von:string, bis:string, grund:string}> Daten als `Y-m-d`.
 */
function kaatai_tisch_res_sperrtage() {
	static $liste = null;
	if (null !== $liste) {
		return $liste;
	}
	$datum = function ($text) {
		$text = trim($text);
		// „24.12.26" ist 2026, nicht das Jahr 26 (Review #226).
		$formate = preg_match('/^\d{1,2}\.\d{1,2}\.\d{2}$/', $text) ? array('!d.m.y', '!j.n.y') : array('!d.m.Y', '!Y-m-d', '!j.n.Y');
		if (!preg_match('/^(\d{1,2}\.\d{1,2}\.(\d{2}|\d{4})|\d{4}-\d{2}-\d{2})$/', $text)) {
			return '';
		}
		foreach ($formate as $format) {
			$d = DateTimeImmutable::createFromFormat($format, $text, wp_timezone());
			$f = DateTimeImmutable::getLastErrors(); // PHP < 8.2: Feld mit Zaehlern statt false
			if ($d && (!$f || (0 === $f['warning_count'] && 0 === $f['error_count']))) {
				return $d->format('Y-m-d');
			}
		}
		return '';
	};
	$liste = array();
	foreach (preg_split('/\R/', kaatai_tisch_res_einstellung()['sperrtage']) as $zeile) {
		$teile = array_map('trim', explode(';', $zeile, 2));
		if ('' === $teile[0]) {
			continue;
		}
		// Bindestrich zwischen zwei Daten - nicht der in „2026-12-24".
		$bereich = preg_split('/\s*(?:–|\s-\s|(?<=\d{4})-(?=\d{1,2}\.))\s*/u', $teile[0]);
		$von     = $datum($bereich[0]);
		$bis     = isset($bereich[1]) ? $datum($bereich[1]) : $von;
		if ('' === $von || '' === $bis || $bis < $von) {
			continue;
		}
		$liste[] = array('von' => $von, 'bis' => $bis, 'grund' => sanitize_text_field($teile[1] ?? ''));
	}
	return $liste;
}

/** Ist der Tag gesperrt? @return array{von:string, bis:string, grund:string}|null */
function kaatai_tisch_res_gesperrt($datum) {
	foreach (kaatai_tisch_res_sperrtage() as $s) {
		if ($datum >= $s['von'] && $datum <= $s['bis']) {
			return $s;
		}
	}
	return null;
}

/** Die naechsten Sperrtage als Text, fuer Einstellungen und Service. @return string[] */
function kaatai_tisch_res_sperrtage_kommend($anzahl = 5) {
	$heute = (new DateTimeImmutable('today', wp_timezone()))->format('Y-m-d');
	$raus  = array();
	foreach (kaatai_tisch_res_sperrtage() as $s) {
		if ($s['bis'] < $heute) {
			continue;
		}
		$text = wp_date(_x('M j', 'day in the reservation form, PHP date format', 'kaatai-table'), strtotime($s['von'] . ' 12:00'));
		if ($s['bis'] !== $s['von']) {
			$text .= '–' . wp_date(_x('M j', 'day in the reservation form, PHP date format', 'kaatai-table'), strtotime($s['bis'] . ' 12:00'));
		}
		$raus[$s['von'] . $s['bis']] = $text . ('' !== $s['grund'] ? ' (' . $s['grund'] . ')' : '');
	}
	ksort($raus);
	return array_slice(array_values($raus), 0, $anzahl);
}

/* ==================================================================
   ZEITEN UND FREIE TISCHE
   ================================================================== */

/**
 * Die waehlbaren Anfangszeiten eines Tages.
 *
 * Ab Oeffnung (auf das Raster aufgerundet) bis Schluss minus Dauer: Wer um
 * 22:00 schliesst und zwei Stunden vergibt, nimmt um 20:00 die letzte
 * Reservierung an. Frueher als jetzt plus Mindestvorlauf geht nichts.
 *
 * Fuer den Service (1.1.0) gelten weder Sperrtage noch Mindestvorlauf noch
 * die Tage im Voraus: Er traegt auch die Laufkundschaft von jetzt ein und die
 * geschlossene Gesellschaft am Sperrtag. Nur Vergangenes bleibt draussen.
 *
 * @param string $datum   `Y-m-d`.
 * @param bool   $service Fuer den Service statt fuer den Gast.
 * @return array<string, int> `H:i` => Zeitpunkt.
 */
function kaatai_tisch_res_zeiten($datum, $service = false) {
	$e   = kaatai_tisch_res_einstellung();
	$tag = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $datum, wp_timezone());
	if (!$tag || $tag->format('Y-m-d') !== $datum) {
		return array();
	}
	if (!$service && kaatai_tisch_res_gesperrt($datum)) {
		return array();
	}
	$oez = kaatai_tisch_res_oeffnungszeiten();
	$w   = (int) $tag->format('w');
	if (empty($oez[$w][0]) || empty($oez[$w][1])) {
		return array();
	}
	$min = function ($hm) {
		list($h, $m) = array_pad(array_map('intval', explode(':', (string) $hm)), 2, 0);
		return $h * 60 + $m;
	};
	$auf = $min($oez[$w][0]);
	$zu  = $min($oez[$w][1]);
	if ($zu <= $auf) {
		$zu += 24 * 60;   // ueber Mitternacht
	}
	$raster = max(KAATAI_TISCH_RES_BLOCK, $e['raster']);
	$start  = (int) (ceil($auf / $raster) * $raster);
	// Der Service darf den laufenden Zeitblock noch eintragen (Gast steht in der Tuer).
	$frueh  = $service ? time() - $raster * MINUTE_IN_SECONDS : time() + $e['vorlauf'] * MINUTE_IN_SECONDS;
	$bis    = (new DateTimeImmutable('today', wp_timezone()))->modify('+' . ($service ? KAATAI_TISCH_RES_SERVICE_TAGE : $e['tage']) . ' day')->setTime(23, 59);
	if ($tag > $bis) {
		return array();
	}
	$zeiten = array();
	for ($m = $start; $m + $e['dauer'] <= $zu; $m += $raster) {
		// Uhrzeit setzen statt Minuten addieren: Am Tag der Zeitumstellung
		// laege „Mitternacht + 660 Min." sonst bei 10:00 statt 11:00.
		$beginn = $tag->modify('+' . intdiv($m, 1440) . ' day')->setTime(intdiv($m % 1440, 60), $m % 60);
		if ($beginn->getTimestamp() >= $frueh) {
			$zeiten[$beginn->format('H:i')] = $beginn->getTimestamp();
		}
	}
	return $zeiten;
}

/** @return array<string, string> `Y-m-d` => „Fr, 14.11." - nur Tage mit wenigstens einer Zeit. */
function kaatai_tisch_res_tage() {
	$heute = new DateTimeImmutable('today', wp_timezone());
	$tage  = array();
	for ($i = 0; $i <= kaatai_tisch_res_einstellung()['tage']; $i++) {
		$d = $heute->modify('+' . $i . ' day')->format('Y-m-d');
		if (kaatai_tisch_res_zeiten($d)) {
			$tage[$d] = kaatai_tisch_res_tag_text($heute->modify('+' . $i . ' day')->setTime(12, 0)->getTimestamp(), $i);
		}
	}
	return $tage;
}

/** „Heute, 14.11." / „Morgen, …" / „Fr, 14.11." */
function kaatai_tisch_res_tag_text($zeitpunkt, $abstand = null) {
	if (null === $abstand) {
		$heute   = new DateTimeImmutable('today', wp_timezone());
		$tag     = (new DateTimeImmutable('@' . (int) $zeitpunkt))->setTimezone(wp_timezone())->setTime(0, 0);
		$abstand = (int) round(($tag->getTimestamp() - $heute->getTimestamp()) / DAY_IN_SECONDS);
	}
	// Wochentag und Datum im Format der Sprache (wp_date uebersetzt „D" ueber $wp_locale; de_DE liefert „Mi.", hier wie bisher „Mi").
	$name = 0 === $abstand ? __('Today', 'kaatai-table') : (1 === $abstand ? __('Tomorrow', 'kaatai-table') : rtrim(wp_date('D', $zeitpunkt), '.'));
	return $name . ', ' . wp_date(_x('M j', 'day in the reservation form, PHP date format', 'kaatai-table'), $zeitpunkt);
}

/**
 * Name eines Blocks - in UTC, nicht in Ortszeit: In der Nacht der Umstellung
 * im Oktober gibt es 02:00-02:45 zweimal, eine Reservierung ueber diese Zeit
 * stiesse sonst mit sich selbst zusammen (Review #210).
 */
function kaatai_tisch_res_block_name($zeitpunkt, $nr) {
	return 'kaatai_tisch_rb_' . gmdate('YmdHi', (int) $zeitpunkt) . '_' . $nr;
}

/** Bloecke einer Reservierung freigeben - nur die eigenen (Vergleich auf den Schluessel). */
function kaatai_tisch_res_bloecke_freigeben($namen, $schluessel) {
	global $wpdb;
	foreach ($namen as $name) {
		$wpdb->delete($wpdb->options, array('option_name' => $name, 'option_value' => $schluessel)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		wp_cache_delete($name, 'options');
	}
}

/** Die Bloecke, die eine Reservierung ab $beginn belegt. @return int[] Zeitpunkte. */
function kaatai_tisch_res_block_zeiten($beginn, $dauer = null) {
	$dauer = null === $dauer ? kaatai_tisch_res_einstellung()['dauer'] : (int) $dauer;
	$raus  = array();
	for ($m = 0; $m < $dauer; $m += KAATAI_TISCH_RES_BLOCK) {
		$raus[] = (int) $beginn + $m * MINUTE_IN_SECONDS;
	}
	return $raus;
}

/**
 * Alle belegten Bloecke eines Tages und des folgenden (eine Reservierung um
 * 23:00 reicht hinein), in einer Abfrage.
 *
 * @return array<string, true> Zeilenname => true.
 */
function kaatai_tisch_res_bloecke($datum) {
	global $wpdb;
	$tag    = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $datum, wp_timezone());
	if (!$tag) {
		return array();
	}
	// Namen sind fest breit (UTC `YmdHi`), also reicht ein Bereich: ab Mitternacht Ortszeit, zwei Tage.
	$zeilen = $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"SELECT option_name FROM {$wpdb->options} WHERE option_name >= %s AND option_name < %s",
		'kaatai_tisch_rb_' . gmdate('YmdHi', $tag->getTimestamp()),
		'kaatai_tisch_rb_' . gmdate('YmdHi', $tag->modify('+2 day')->getTimestamp())
	));
	return array_fill_keys($zeilen, true);
}

/**
 * Die Tische, die ab $beginn frei sind und genug Plaetze haben - kleinster
 * zuerst. Tische mit „nein" (nur Laufkundschaft) fehlen.
 *
 * @param int                  $personen
 * @param int                  $beginn
 * @param array<string, true>  $bloecke aus kaatai_tisch_res_bloecke()
 * @param bool                 $alle    Auch Tische „nur Laufkundschaft" (Service, 1.1.0).
 * @return array<string, int>  nr => Plaetze
 */
function kaatai_tisch_res_freie_tische($personen, $beginn, $bloecke, $alle = false) {
	$frei = array();
	foreach (kaatai_tisch_daten()['tische'] as $nr => $t) {
		$nr = (string) $nr;
		if (!$alle && isset($t['reservierbar']) && !$t['reservierbar']) {
			continue;
		}
		if ((int) $t['plaetze'] < (int) $personen || (int) $t['plaetze'] < 1) {
			continue;
		}
		foreach (kaatai_tisch_res_block_zeiten($beginn) as $z) {
			if (isset($bloecke[kaatai_tisch_res_block_name($z, $nr)])) {
				continue 2;
			}
		}
		$frei[$nr] = (int) $t['plaetze'];
	}
	uksort($frei, function ($a, $b) use ($frei) {
		return $frei[$a] <=> $frei[$b] ?: strnatcmp((string) $a, (string) $b);
	});
	return $frei;
}

/** Groesster reservierbarer Tisch - mehr Personen gehen online nicht. */
function kaatai_tisch_res_max_plaetze() {
	$max = 0;
	foreach (kaatai_tisch_daten()['tische'] as $t) {
		if (!isset($t['reservierbar']) || $t['reservierbar']) {
			$max = max($max, (int) $t['plaetze']);
		}
	}
	return $max;
}

/* ==================================================================
   ANLEGEN UND STORNIEREN
   ================================================================== */

/**
 * Eine Reservierung anlegen - sofort fest, wenn der Tisch frei ist.
 *
 * Erst alle Bloecke per INSERT IGNORE nehmen, dann den Beitrag schreiben.
 * Scheitert ein Block, gibt die Anfrage die schon genommenen wieder frei
 * (nur ihre eigenen: Vergleich auf den Schluessel) und meldet „vergeben".
 *
 * @param array{tisch:string, beginn:int, personen:int, name:string, mail:string, telefon:string, anmerkung:string, einmal?:string, quelle?:string} $d
 *        `quelle`: leer = online, sonst der Name des Kellners (1.1.0) - dann
 *        geht keine Mail an den Betrieb, er hat sie ja selbst eingetragen.
 * @return int|WP_Error
 */
function kaatai_tisch_res_anlegen($d) {
	global $wpdb;
	$e          = kaatai_tisch_res_einstellung();
	$schluessel = bin2hex(random_bytes(12));
	$genommen   = array();
	foreach (kaatai_tisch_res_block_zeiten($d['beginn'], $e['dauer']) as $z) {
		$name = kaatai_tisch_res_block_name($z, $d['tisch']);
		if (!kaatai_tisch_zeile_anlegen($name, $schluessel)) {
			kaatai_tisch_res_bloecke_freigeben($genommen, $schluessel);
			return new WP_Error('vergeben', __('This table was just booked for this time.', 'kaatai-table'));
		}
		$genommen[] = $name;
	}

	$ende = (int) $d['beginn'] + $e['dauer'] * MINUTE_IN_SECONDS;
	$id   = wp_insert_post(array(
		'post_type'   => 'kaatai_reservierung',
		'post_status' => 'publish',
		/* translators: 1: Tisch, 2: Datum und Uhrzeit, 3: Name. */
		'post_title'  => sprintf(__('Table %1$s · %2$s · %3$s', 'kaatai-table'), $d['tisch'], wp_date('d.m. H:i', $d['beginn']), $d['name']),
		'meta_input'  => array(
			'_kaatai_res_tisch'      => (string) $d['tisch'],
			'_kaatai_res_beginn'     => (int) $d['beginn'],
			'_kaatai_res_ende'       => $ende,
			'_kaatai_res_personen'   => (int) $d['personen'],
			'_kaatai_res_name'       => $d['name'],
			'_kaatai_res_mail'       => $d['mail'],
			'_kaatai_res_telefon'    => $d['telefon'],
			'_kaatai_res_anmerkung'  => $d['anmerkung'],
			'_kaatai_res_token'      => bin2hex(random_bytes(16)),
			'_kaatai_res_schluessel' => $schluessel,
			'_kaatai_res_status'     => 'fest',
			'_kaatai_res_einmal'     => (string) ($d['einmal'] ?? ''),
			'_kaatai_res_quelle'     => (string) ($d['quelle'] ?? ''),
			// „offen" statt leer: update_post_meta vergleicht nur mit einem nicht leeren Vorwert (siehe kaatai_tisch_res_anwesenheit).
			'_kaatai_res_anwesenheit' => 'offen',
		),
	), true);
	if (is_wp_error($id) || !$id) {
		kaatai_tisch_res_bloecke_freigeben($genommen, $schluessel);
		return new WP_Error('speichern', __('The reservation couldn\'t be saved. Please try again.', 'kaatai-table'));
	}
	kaatai_tisch_res_mail_neu((int) $id, '' === (string) ($d['quelle'] ?? ''));
	return (int) $id;
}

/**
 * Stornieren - durch den Gast (Link aus der Mail) oder den Service.
 *
 * Vergleich-und-Tausch auf den Status: Tippen Gast und Kellner gleichzeitig,
 * gewinnt einer, und es geht nur eine Mail hinaus.
 *
 * @param int    $id
 * @param string $wer `gast` oder der Name des Kellners.
 * @return bool true, wenn DIESER Aufruf storniert hat.
 */
function kaatai_tisch_res_stornieren($id, $wer) {
	global $wpdb;
	$r = kaatai_tisch_res_lesen($id);
	if (!$r || 'fest' !== $r['status']) {
		return false;
	}
	if (!update_post_meta($id, '_kaatai_res_status', 'storniert', 'fest')) {
		return false;
	}
	update_post_meta($id, '_kaatai_res_storniert', (string) $wer);
	update_post_meta($id, '_kaatai_res_storniert_am', time());
	$zeilen = $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value = %s",
		$wpdb->esc_like('kaatai_tisch_rb_') . '%',
		$r['schluessel']
	));
	kaatai_tisch_res_bloecke_freigeben($zeilen, $r['schluessel']);
	kaatai_tisch_res_mail_storno((int) $id, $wer);
	return true;
}

/** @return array|null Die Reservierung als Feld, null = gibt es nicht. */
function kaatai_tisch_res_lesen($id) {
	$p = get_post((int) $id);
	if (!$p || 'kaatai_reservierung' !== $p->post_type) {
		return null;
	}
	$m = function ($k) use ($p) {
		return get_post_meta($p->ID, '_kaatai_res_' . $k, true);
	};
	return array(
		'id'         => (int) $p->ID,
		'tisch'      => (string) $m('tisch'),
		'beginn'     => (int) $m('beginn'),
		'ende'       => (int) $m('ende'),
		'personen'   => (int) $m('personen'),
		'name'       => (string) $m('name'),
		'mail'       => (string) $m('mail'),
		'telefon'    => (string) $m('telefon'),
		'anmerkung'  => (string) $m('anmerkung'),
		'token'      => (string) $m('token'),
		'schluessel' => (string) $m('schluessel'),
		'status'     => (string) $m('status'),
		'storniert'  => (string) $m('storniert'),
		'quelle'     => (string) $m('quelle'),
		// '' = offen, 'da' = angekommen, 'nicht' = nicht erschienen (1.1.0).
		'anwesenheit' => in_array($m('anwesenheit'), array('da', 'nicht'), true) ? (string) $m('anwesenheit') : '',
		'angelegt'   => (int) get_post_time('U', true, $p),
	);
}

/**
 * Reservierungen zwischen zwei Zeitpunkten (nach Beginn), frueheste zuerst.
 *
 * @param bool $nur_feste Stornierte weglassen.
 * @return array[]
 */
function kaatai_tisch_res_liste($von, $bis, $nur_feste = true) {
	$meta = array(
		array('key' => '_kaatai_res_beginn', 'value' => array((int) $von, (int) $bis), 'compare' => 'BETWEEN', 'type' => 'NUMERIC'),
	);
	if ($nur_feste) {
		$meta[] = array('key' => '_kaatai_res_status', 'value' => 'fest');
	}
	$ids = get_posts(array(
		'post_type'      => 'kaatai_reservierung',
		'post_status'    => 'publish',
		'posts_per_page' => 500,
		'fields'         => 'ids',
		'meta_key'       => '_kaatai_res_beginn', // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'        => 'meta_value_num',
		'order'          => 'ASC',
		'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery
		'no_found_rows'  => true,
	));
	// Alle Felder in einer Abfrage statt je Reservierung (Review #210).
	update_meta_cache('post', $ids);
	_prime_post_caches($ids, false, false);
	return array_values(array_filter(array_map('kaatai_tisch_res_lesen', $ids)));
}

/**
 * Je Tisch die naechste feste Reservierung, die laeuft oder in den naechsten
 * zwei Stunden beginnt - fuer „R 19:00" im Lageplan und den Hinweis beim
 * Freigeben.
 *
 * @return array<string, array> nr => Reservierung
 */
function kaatai_tisch_res_demnaechst() {
	static $raus = null;
	if (null !== $raus) {
		return $raus;
	}
	$raus = array();
	// Laufende haben vor bis zu 6 Std. begonnen (laengste Dauer).
	foreach (kaatai_tisch_res_liste(time() - 6 * HOUR_IN_SECONDS, time() + 2 * HOUR_IN_SECONDS) as $r) {
		if ($r['ende'] > time() && 'nicht' !== $r['anwesenheit'] && !isset($raus[$r['tisch']])) {
			$raus[$r['tisch']] = $r;
		}
	}
	return $raus;
}

/**
 * Ein Formular zweimal abgeschickt (Doppeltipp)? Dann die erste Reservierung.
 *
 * Direkt in der Datenbank, nicht ueber get_posts(): WordPress merkt sich das
 * Ergebnis einer Abfrage fuer die ganze Anfrage. Die wartende Anfrage fragt
 * mehrmals - und saehe sonst immer das erste, leere Ergebnis, auch wenn die
 * andere Anfrage laengst gespeichert hat (Abnahme 12.11.2026, Punkt 10).
 */
function kaatai_tisch_res_nach_einmal($einmal) {
	global $wpdb;
	return (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
		 WHERE p.post_type = 'kaatai_reservierung' AND m.meta_key = '_kaatai_res_einmal' AND m.meta_value = %s LIMIT 1",
		(string) $einmal
	));
}

/** Wie viele feste Reservierungen eine Mail-Adresse fuer diesen Tag schon hat. */
function kaatai_tisch_res_zahl_je_mail($mail, $beginn) {
	$tag = (new DateTimeImmutable('@' . (int) $beginn))->setTimezone(wp_timezone())->setTime(0, 0);
	$n   = 0;
	foreach (kaatai_tisch_res_liste($tag->getTimestamp(), $tag->modify('+1 day')->getTimestamp() - 1) as $r) {
		$n += 0 === strcasecmp($r['mail'], $mail) ? 1 : 0;
	}
	return $n;
}

function kaatai_tisch_res_link($r) {
	return add_query_arg(array('r' => (int) $r['id'], 'k' => $r['token']), kaatai_tisch_url('reservieren'));
}

/* ==================================================================
   MAILS
   ================================================================== */

function kaatai_tisch_res_senden($an, $betreff, $html, $antwort = '') {
	if (!is_email($an) || !function_exists('WC')) {
		return false;
	}
	$mailer  = WC()->mailer();
	$kopf    = "Content-Type: text/html; charset=UTF-8\r\n";
	if (is_email($antwort)) {
		$kopf .= 'Reply-To: ' . $antwort . "\r\n";
	}
	return (bool) $mailer->send($an, $betreff, $mailer->wrap_message($betreff, $html), $kopf);
}

/** Die Angaben als Tabelle - fuer beide Mails gleich. */
function kaatai_tisch_res_tabelle($r, $mit_kontakt) {
	$zeilen = array(
		__('Day', 'kaatai-table')      => kaatai_tisch_res_tag_text($r['beginn']) . wp_date(_x(', Y', 'year after the day in the reservation email, PHP date format', 'kaatai-table'), $r['beginn']),
		__('Time', 'kaatai-table')  => wp_date('H:i', $r['beginn']) . '–' . kaatai_tisch_uhrzeit($r['ende']),
		__('Guests', 'kaatai-table') => (string) $r['personen'],
		__('Table', 'kaatai-table')    => $r['tisch'],
	);
	if ($mit_kontakt) {
		$zeilen[__('Name', 'kaatai-table')]    = $r['name'];
		$zeilen[__('Phone', 'kaatai-table')] = $r['telefon'];
		$zeilen[__('Email', 'kaatai-table')]  = $r['mail'];
	}
	if ('' !== $r['anmerkung']) {
		$zeilen[__('Note', 'kaatai-table')] = $r['anmerkung'];
	}
	$html = '<table cellpadding="6" style="border-collapse:collapse">';
	foreach ($zeilen as $k => $v) {
		$html .= '<tr><th align="left" style="padding-right:16px">' . esc_html($k) . '</th><td>' . nl2br(esc_html($v)) . '</td></tr>';
	}
	return $html . '</table>';
}

function kaatai_tisch_res_mail_neu($id, $an_betrieb = true) {
	$r = kaatai_tisch_res_lesen($id);
	if (!$r) {
		return;
	}
	$laden = get_bloginfo('name');
	$tel   = kaatai_tisch_res_einstellung()['telefon'];
	$wann  = kaatai_tisch_res_tag_text($r['beginn']) . ', ' . kaatai_tisch_uhrzeit($r['beginn']);

	/* translators: 1: Tag und Uhrzeit, 2: Name des Betriebs. */
	$betreff = sprintf(__('Reservation confirmed: %1$s – %2$s', 'kaatai-table'), $wann, $laden);
	$html    = '<p>' . esc_html(sprintf(/* translators: %s: guest name. */ __('Hi %s,', 'kaatai-table'), $r['name'])) . '</p>'
		. '<p>' . esc_html__('your table is reserved:', 'kaatai-table') . '</p>'
		. kaatai_tisch_res_tabelle($r, false)
		. '<p>' . esc_html__('Can\'t make it after all? Please cancel here – so someone else can get the table:', 'kaatai-table') . '<br><a href="' . esc_url(kaatai_tisch_res_link($r)) . '">' . esc_html__('View or cancel reservation', 'kaatai-table') . '</a></p>'
		. ($tel ? '<p>' . esc_html(sprintf(/* translators: %s: restaurant phone number. */ __('Questions? Call us: %s', 'kaatai-table'), $tel)) . '</p>' : '')
		. '<p>' . esc_html(sprintf(/* translators: %s: restaurant name. */ __('See you soon – %s', 'kaatai-table'), $laden)) . '</p>';
	$gast = kaatai_tisch_res_senden($r['mail'], $betreff, $html);
	if (!$an_betrieb) {
		update_post_meta($id, '_kaatai_res_gesendet', ($gast ? 'gast' : '-') . ',service');
		return;
	}

	/* translators: 1: Tag und Uhrzeit, 2: Tisch, 3: Personen. */
	$betreff = sprintf(__('New reservation: %1$s · Table %2$s · %3$d guests', 'kaatai-table'), $wann, $r['tisch'], $r['personen']);
	$html    = kaatai_tisch_res_noshow_hinweis($r, true) . kaatai_tisch_res_tabelle($r, true)
		. '<p><a href="' . esc_url(kaatai_tisch_url('service') . '#reservierungen') . '">' . esc_html__('All reservations in the staff view', 'kaatai-table') . '</a></p>';
	$betrieb = kaatai_tisch_res_senden(kaatai_tisch_res_betrieb_mail(), $betreff, $html, $r['mail']);

	update_post_meta($id, '_kaatai_res_gesendet', ($gast ? 'gast' : '-') . ',' . ($betrieb ? 'betrieb' : '-'));
}

function kaatai_tisch_res_mail_storno($id, $wer) {
	$r = kaatai_tisch_res_lesen($id);
	if (!$r) {
		return;
	}
	$laden = get_bloginfo('name');
	$tel   = kaatai_tisch_res_einstellung()['telefon'];
	$wann  = kaatai_tisch_res_tag_text($r['beginn']) . ', ' . kaatai_tisch_uhrzeit($r['beginn']);

	if ('gast' === $wer) {
		/* translators: 1: Tag und Uhrzeit, 2: Tisch. */
		$betreff = sprintf(__('Canceled by guest: %1$s · Table %2$s', 'kaatai-table'), $wann, $r['tisch']);
		kaatai_tisch_res_senden(kaatai_tisch_res_betrieb_mail(), $betreff, '<p>' . esc_html__('The guest canceled, the table is free again:', 'kaatai-table') . '</p>' . kaatai_tisch_res_tabelle($r, true), $r['mail']);
		/* translators: %s: Tag und Uhrzeit. */
		$betreff = sprintf(__('Reservation canceled: %s', 'kaatai-table'), $wann);
		kaatai_tisch_res_senden($r['mail'], $betreff, '<p>' . esc_html(sprintf(/* translators: %s: guest name. */ __('Hi %s,', 'kaatai-table'), $r['name'])) . '</p><p>' . esc_html__('your reservation has been canceled:', 'kaatai-table') . '</p>' . kaatai_tisch_res_tabelle($r, false) . '<p>' . esc_html(sprintf(/* translators: %s: restaurant name. */ __('Until next time – %s', 'kaatai-table'), $laden)) . '</p>');
		return;
	}
	/* translators: %s: Tag und Uhrzeit. */
	$betreff = sprintf(__('Your reservation has been canceled: %s', 'kaatai-table'), $wann);
	kaatai_tisch_res_senden($r['mail'], $betreff, '<p>' . esc_html(sprintf(/* translators: %s: guest name. */ __('Hi %s,', 'kaatai-table'), $r['name'])) . '</p><p>' . esc_html__('unfortunately we had to cancel your reservation:', 'kaatai-table') . '</p>' . kaatai_tisch_res_tabelle($r, false)
		. ($tel ? '<p>' . esc_html(sprintf(/* translators: %s: restaurant phone number. */ __('Feel free to call us: %s', 'kaatai-table'), $tel)) . '</p>' : '') . '<p>' . esc_html($laden) . '</p>');
	/* translators: 1: Tag und Uhrzeit, 2: Tisch, 3: Kellner. */
	$betreff = sprintf(__('Canceled in staff view: %1$s · Table %2$s (%3$s)', 'kaatai-table'), $wann, $r['tisch'], $wer);
	kaatai_tisch_res_senden(kaatai_tisch_res_betrieb_mail(), $betreff, kaatai_tisch_res_tabelle($r, true));
}

/* ==================================================================
   AUFRAEUMEN (taeglich)
   ================================================================== */

add_action('init', function () {
	if (!wp_next_scheduled('kaatai_tisch_res_aufraeumen')) {
		wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'kaatai_tisch_res_aufraeumen');
	}
});

/**
 * Bloecke von gestern und frueher, alte Doppeltipp-Marken und - nach 30
 * Tagen - die Reservierung samt Name, Telefon und Mail.
 */
function kaatai_tisch_res_aufraeumen() {
	global $wpdb;
	$grenze = gmdate('YmdHi', time() - DAY_IN_SECONDS);
	foreach ($wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('kaatai_tisch_rb_') . '%')) as $name) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
		if (substr($name, strlen('kaatai_tisch_rb_'), 12) < $grenze) {
			kaatai_tisch_zeile_loeschen($name);
		}
	}
	foreach (array('kaatai_tisch_re_', 'kaatai_tisch_er_', 'kaatai_tisch_wa_', 'kaatai_tisch_bd_') as $praefix) {
		$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
			$wpdb->esc_like($praefix) . '%',
			time() - 2 * DAY_IN_SECONDS
		));
	}
	$alt = get_posts(array(
		'post_type'      => 'kaatai_reservierung',
		'post_status'    => 'any',
		'posts_per_page' => 500,
		'fields'         => 'ids',
		'meta_query'     => array(array('key' => '_kaatai_res_ende', 'value' => time() - KAATAI_TISCH_RES_AUFHEBEN_TAGE * DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC')), // phpcs:ignore WordPress.DB.SlowDBQuery
		'no_found_rows'  => true,
	));
	foreach ($alt as $id) {
		wp_delete_post($id, true);
	}
}
add_action('kaatai_tisch_res_aufraeumen', 'kaatai_tisch_res_aufraeumen');

/* ==================================================================
   GASTSEITE /reservieren/
   ================================================================== */

add_action('template_redirect', function () {
	if (!get_query_var('kaatai_reservieren')) {
		return;
	}
	$hier = kaatai_tisch_url('reservieren');
	$post = kaatai_tisch_ist_post();

	// Eine bestehende Reservierung: ansehen, stornieren. Geht auch, wenn die Reservierung inzwischen aus ist.
	$link = kaatai_tisch_res_link_lesen();
	if ($link) {
		$r = kaatai_tisch_res_lesen($link['r']);
		if (!$r || '' === $r['token'] || !hash_equals($r['token'], $link['k'])) {
			kaatai_tisch_seite_ausgeben(__('Reservation', 'kaatai-table'), '<h1>' . esc_html__('Reservation', 'kaatai-table') . '</h1><p class="warnung">' . esc_html__('This reservation doesn\'t exist (anymore).', 'kaatai-table') . '</p>');
		}
		if ($post) {
			// Stornieren nur mit der Nonce dieser Reservierung; ohne sie laedt die Seite neu.
			$storno = kaatai_tisch_post('kaatai_res_storno_' . $r['id'], array('stornieren' => 'text'));
			if (isset($storno['stornieren']) && $r['beginn'] > time()) {
				kaatai_tisch_res_stornieren($r['id'], 'gast');
			}
			wp_safe_redirect(kaatai_tisch_res_link($r));
			exit;
		}
		$neu = kaatai_tisch_get('kaatai_res_neu', array('neu' => 'key'));
		kaatai_tisch_res_seite_ansehen($r, !empty($neu['neu']));
	}

	if (!kaatai_tisch_res_an()) {
		kaatai_tisch_seite_ausgeben(__('Reserve a table', 'kaatai-table'), '<h1>' . esc_html__('Reserve a table', 'kaatai-table') . '</h1><p class="warnung">' . esc_html__('Online reservations aren\'t available right now.', 'kaatai-table') . '</p>' . kaatai_tisch_res_anrufen());
	}

	if ($post) {
		// Erst die Nonce, dann die Felder (wp.org #247, Review 23.11.2026). Ohne gueltige Nonce wird nichts gelesen.
		$felder = kaatai_tisch_post('kaatai_res_absenden', array(
			'reservieren' => 'text', 'pers' => 'int', 'datum' => 'text', 'uhr' => 'text', 'tisch' => 'text',
			'res_name' => 'text', 'res_mail' => 'text', 'res_telefon' => 'text', 'res_anmerkung' => 'textarea',
			'einmal' => 'text', 'webseite' => 'text',
		));
		if (null === $felder) {
			kaatai_tisch_res_seite_waehlen(array(), new WP_Error('nonce', __('This page was open too long. Please submit again.', 'kaatai-table')));
		}
		$ergebnis = kaatai_tisch_res_absenden($felder);
		if (is_wp_error($ergebnis)) {
			kaatai_tisch_res_seite_waehlen($felder, $ergebnis);
		}
		$r = kaatai_tisch_res_lesen($ergebnis);
		wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_res_neu', array('neu' => '1'), kaatai_tisch_res_link($r)));
		exit;
	}
	// Die Schritte 1 und 2 laufen ueber Adressen mit eigener Nonce (Formular und Zeit-Links).
	kaatai_tisch_res_seite_waehlen(kaatai_tisch_get('kaatai_res_auswahl', array('pers' => 'int', 'datum' => 'text', 'uhr' => 'text', 'tisch' => 'text')), null);
});

function kaatai_tisch_res_anrufen() {
	$tel = kaatai_tisch_res_einstellung()['telefon'];
	return $tel ? '<p>' . esc_html__('Feel free to call us:', 'kaatai-table') . ' <a href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $tel)) . '"><strong>' . esc_html($tel) . '</strong></a></p>' : '';
}

/**
 * Pruefen und anlegen. Alles, was der Gast sah, wird neu geprueft - die
 * Seite kann eine Stunde offen gestanden haben.
 *
 * @return int|WP_Error
 */
function kaatai_tisch_res_absenden($post) {
	// $post kommt aus kaatai_tisch_post(): Nonce geprueft, jedes Feld bereinigt. Hier wird nur noch geprueft, ob es passt.
	// Honeypot: Menschen sehen das Feld nicht.
	if ('' !== trim((string) ($post['webseite'] ?? ''))) {
		return new WP_Error('nonce', __('This page was open too long. Please submit again.', 'kaatai-table'));
	}
	$versuch = kaatai_tisch_versuch(array('res-ip:' . (class_exists('WC_Geolocation') ? WC_Geolocation::get_ip_address() : '') => 10));
	if (false === $versuch) {
		return new WP_Error('gesperrt', __('Too many attempts. Please try again in 10 minutes or give us a call.', 'kaatai-table'));
	}

	$datum    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($post['datum'] ?? '')) ? (string) $post['datum'] : '';
	$zeit     = preg_match('/^\d{2}:\d{2}$/', (string) ($post['uhr'] ?? '')) ? (string) $post['uhr'] : '';
	$personen = (int) ($post['pers'] ?? 0);
	$tisch    = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($post['tisch'] ?? ''));
	$name     = trim(sanitize_text_field((string) ($post['res_name'] ?? '')));
	$mail     = trim(sanitize_email((string) ($post['res_mail'] ?? '')));
	$telefon  = trim(sanitize_text_field((string) ($post['res_telefon'] ?? '')));
	$anm      = trim(sanitize_textarea_field((string) ($post['res_anmerkung'] ?? '')));
	$einmal   = preg_replace('/[^a-f0-9]/', '', (string) ($post['einmal'] ?? ''));

	$zeiten = $datum ? kaatai_tisch_res_zeiten($datum) : array();
	if (!isset($zeiten[$zeit])) {
		return new WP_Error('zeit', __('This time is no longer available. Please pick another one.', 'kaatai-table'));
	}
	if ($personen < 1 || $personen > kaatai_tisch_res_max_plaetze()) {
		return new WP_Error('personen', __('For a group this size, please call us.', 'kaatai-table'));
	}
	if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
		return new WP_Error('name', __('Please enter your name.', 'kaatai-table'));
	}
	if (!is_email($mail)) {
		return new WP_Error('mail', __('Please enter a valid email address – the confirmation goes there.', 'kaatai-table'));
	}
	if (strlen(preg_replace('/\D/', '', $telefon)) < 6 || mb_strlen($telefon) > 30 || preg_match('/[^0-9 +()\/-]/', $telefon)) {
		return new WP_Error('telefon', __('Please enter a phone number – in case we need to reach you.', 'kaatai-table'));
	}
	$anm = mb_substr($anm, 0, 500);

	$beginn = $zeiten[$zeit];

	/*
	 * DOPPELTIPP ZUERST. Dasselbe Formular legt nur eine Reservierung an - und
	 * die zweite Anfrage muss das erfahren, BEVOR sie fragt, ob der Tisch frei
	 * ist: Sonst saehe sie dort schon die Bloecke der ersten und meldete dem
	 * Gast „gerade vergeben", obwohl er selbst gebucht hat (Abnahme 12.11.2026).
	 */
	if (32 === strlen($einmal) && !kaatai_tisch_zeile_anlegen('kaatai_tisch_re_' . $einmal, (string) time())) {
		for ($i = 0; $i < 10; $i++) {
			$schon = kaatai_tisch_res_nach_einmal($einmal);
			if ($schon) {
				kaatai_tisch_versuch_ok($versuch);   // Ein Doppeltipp ist kein Fehlversuch.
				return $schon;
			}
			// Die erste Anfrage ist gescheitert und hat die Marke geloescht - ihren Grund kennt diese nicht.
			if (null === kaatai_tisch_zeile_lesen('kaatai_tisch_re_' . $einmal)) {
				return new WP_Error('nochmal', __('That didn\'t work. Please check your details and submit again.', 'kaatai-table'));
			}
			usleep(500000);
		}
		return new WP_Error('laeuft', __('Your reservation is being saved – please check your inbox shortly.', 'kaatai-table'));
	}

	$frei = kaatai_tisch_res_freie_tische($personen, $beginn, kaatai_tisch_res_bloecke($datum));
	if (!isset($frei[$tisch])) {
		$id = new WP_Error('vergeben', __('This table was just booked for this time.', 'kaatai-table'));
	} elseif (kaatai_tisch_res_zahl_je_mail($mail, $beginn) >= 3) {
		$id = new WP_Error('grenze', __('You already have three reservations for this day. For more, please call us.', 'kaatai-table'));
	} else {
		$id = kaatai_tisch_res_anlegen(array(
			'tisch'     => $tisch,
			'beginn'    => $beginn,
			'personen'  => $personen,
			'name'      => $name,
			'mail'      => $mail,
			'telefon'   => $telefon,
			'anmerkung' => $anm,
			'einmal'    => $einmal,
		));
	}
	if (is_wp_error($id) && 32 === strlen($einmal)) {
		// Gescheitert: Dasselbe Formular darf es mit einem anderen Tisch noch einmal versuchen.
		kaatai_tisch_zeile_loeschen('kaatai_tisch_re_' . $einmal);
	}
	if (!is_wp_error($id)) {
		kaatai_tisch_versuch_ok($versuch);
	}
	return $id;
}

/**
 * Schritte 1-3 auf einer Seite: Personen + Tag, Uhrzeit, Tisch + Kontakt.
 *
 * FELDNAMEN OHNE WORDPRESS-ABFRAGEVARIABLEN: `p`, `name`, `tag` liest
 * WordPress aus GET UND POST als Beitrag, Titelform, Schlagwort - `?p=2`
 * leitete auf den Warenkorb um (gemessen 12.11.2026). Deshalb `pers`,
 * `datum`, `uhr` und `res_*`.
 */
function kaatai_tisch_res_seite_waehlen($eingabe, $fehler) {
	$tage     = kaatai_tisch_res_tage();
	$max      = kaatai_tisch_res_max_plaetze();
	$personen = (int) ($eingabe['pers'] ?? 0);
	$datum    = (string) ($eingabe['datum'] ?? '');
	$zeit     = (string) ($eingabe['uhr'] ?? '');
	$hier     = kaatai_tisch_url('reservieren');

	$html = '<h1>' . esc_html__('Reserve a table', 'kaatai-table') . '</h1><p class="leise">' . esc_html(get_bloginfo('name')) . '</p>';
	if ($fehler) {
		$html .= '<p class="warnung" data-fehler="' . esc_attr($fehler->get_error_code()) . '">' . esc_html($fehler->get_error_message()) . '</p>';
	}
	if (!$tage || !$max) {
		kaatai_tisch_seite_ausgeben(__('Reserve a table', 'kaatai-table'), $html . '<p class="warnung">' . esc_html__('Nothing is available online right now.', 'kaatai-table') . '</p>' . kaatai_tisch_res_anrufen());
	}

	// 1. Personen und Tag
	$html .= '<form method="get" action="' . esc_url($hier) . '" class="karte" data-schritt="1">' . wp_nonce_field('kaatai_res_auswahl', '_wpnonce', false, false) . '<label for="p">' . esc_html__('Guests', 'kaatai-table') . '</label><select id="p" name="pers" style="width:100%;font-size:20px;padding:10px">';
	for ($i = 1; $i <= max(12, $max); $i++) {
		$html .= '<option value="' . $i . '"' . selected($personen ?: 2, $i, false) . '>' . $i . '</option>';
	}
	$html .= '</select><label for="d">' . esc_html__('Day', 'kaatai-table') . '</label><select id="d" name="datum" style="width:100%;font-size:20px;padding:10px">';
	foreach ($tage as $d => $text) {
		$html .= '<option value="' . esc_attr($d) . '"' . selected($datum, $d, false) . '>' . esc_html($text) . '</option>';
	}
	$html .= '</select><p><button class="knopf knopf--breit" type="submit">' . esc_html__('Show available times', 'kaatai-table') . '</button></p></form>';

	if (!$personen || !isset($tage[$datum])) {
		kaatai_tisch_seite_ausgeben(__('Reserve a table', 'kaatai-table'), $html);
	}
	if ($personen > $max) {
		kaatai_tisch_seite_ausgeben(__('Reserve a table', 'kaatai-table'), $html . '<p class="warnung" data-gross>' . esc_html(sprintf(/* translators: %d: number of guests. */ __('We can\'t book a table for %d people online. Please give us a call – we\'ll find a solution.', 'kaatai-table'), $personen)) . '</p>' . kaatai_tisch_res_anrufen());
	}

	// 2. Uhrzeit - nur Zeiten, zu denen ein passender Tisch frei ist.
	$bloecke = kaatai_tisch_res_bloecke($datum);
	$zeiten  = array();
	foreach (kaatai_tisch_res_zeiten($datum) as $hm => $ts) {
		if (kaatai_tisch_res_freie_tische($personen, $ts, $bloecke)) {
			$zeiten[$hm] = $ts;
		}
	}
	$html .= '<div class="karte" data-schritt="2"><h2 style="margin-top:0">' . esc_html(sprintf(/* translators: %s: day, e.g. Tomorrow, 16.11. */ __('Time on %s', 'kaatai-table'), $tage[$datum])) . '</h2>';
	if (!$zeiten) {
		$html .= '<p class="warnung" data-nichts-frei>' . esc_html(sprintf(/* translators: %d: number of guests. */ __('Nothing is available for %d people on this day. Please choose another day.', 'kaatai-table'), $personen)) . '</p></div>';
		kaatai_tisch_seite_ausgeben(__('Reserve a table', 'kaatai-table'), $html);
	}
	$html .= '<div style="display:flex;flex-wrap:wrap;gap:6px">';
	foreach ($zeiten as $hm => $ts) {
		$html .= '<a data-zeit="' . esc_attr($hm) . '" class="knopf' . ($hm === $zeit ? '' : ' knopf--hell') . '" style="min-width:84px;text-align:center"' . ($hm === $zeit ? ' aria-current="true"' : '')
			. ' href="' . esc_url(kaatai_tisch_get_adresse('kaatai_res_auswahl', array('pers' => $personen, 'datum' => $datum, 'uhr' => $hm), $hier) . '#tisch') . '">' . esc_html($hm) . '</a>';
	}
	$html .= '</div><p class="leise" style="margin-bottom:0">' . esc_html(sprintf(/* translators: %s: duration, e.g. 2 hours. */ __('The table is reserved for %s.', 'kaatai-table'), kaatai_tisch_res_dauer_text())) . '</p></div>';

	if (!isset($zeiten[$zeit])) {
		kaatai_tisch_seite_ausgeben(__('Reserve a table', 'kaatai-table'), $html);
	}

	// 3. Tisch und Kontakt - die „Kasse" ohne Preis.
	$frei     = kaatai_tisch_res_freie_tische($personen, $zeiten[$zeit], $bloecke);
	$gewaehlt = isset($eingabe['tisch'], $frei[(string) $eingabe['tisch']]) ? (string) $eingabe['tisch'] : (string) array_key_first($frei);
	$html    .= '<form method="post" action="' . esc_url($hier) . '" class="karte" id="tisch" data-schritt="3">'
		. wp_nonce_field('kaatai_res_absenden', '_wpnonce', false, false)
		. '<input type="hidden" name="reservieren" value="1"><input type="hidden" name="pers" value="' . (int) $personen . '">'
		. '<input type="hidden" name="datum" value="' . esc_attr($datum) . '"><input type="hidden" name="uhr" value="' . esc_attr($zeit) . '">'
		. '<input type="hidden" name="einmal" value="' . esc_attr(bin2hex(random_bytes(16))) . '">'
		. '<h2 style="margin-top:0">' . esc_html__('Table', 'kaatai-table') . '</h2>'
		. '<p class="leise">' . esc_html__('The smallest suitable table is preselected. Tap another one if you\'d rather sit elsewhere.', 'kaatai-table') . '</p>'
		. kaatai_tisch_res_tischwahl($frei, $gewaehlt)
		. '<h2>' . esc_html__('Your details', 'kaatai-table') . '</h2>'
		. '<label for="name">' . esc_html__('Name', 'kaatai-table') . '</label><input type="text" id="name" name="res_name" required maxlength="80" autocomplete="name" value="' . esc_attr((string) ($eingabe['res_name'] ?? '')) . '">'
		. '<label for="mail">' . esc_html__('Email (for the confirmation)', 'kaatai-table') . '</label><input type="text" inputmode="email" id="mail" name="res_mail" required maxlength="120" autocomplete="email" value="' . esc_attr((string) ($eingabe['res_mail'] ?? '')) . '">'
		. '<label for="telefon">' . esc_html__('Phone', 'kaatai-table') . '</label><input type="tel" id="telefon" name="res_telefon" required maxlength="30" autocomplete="tel" value="' . esc_attr((string) ($eingabe['res_telefon'] ?? '')) . '">'
		. '<label for="anmerkung">' . esc_html__('Note (optional)', 'kaatai-table') . '</label><textarea id="anmerkung" name="res_anmerkung" maxlength="500" rows="3" style="width:100%;font-size:18px;padding:10px;border:2px solid #b9b2a8;border-radius:8px">' . esc_textarea((string) ($eingabe['res_anmerkung'] ?? '')) . '</textarea>'
		. '<div aria-hidden="true" style="position:absolute;left:-9999px"><label for="webseite">' . esc_html__('Leave this field empty', 'kaatai-table') . '</label><input type="text" id="webseite" name="webseite" tabindex="-1" autocomplete="new-password"></div>'
		. '<div class="hinweis" style="margin:16px 0"><strong data-zusammenfassung>' . esc_html(sprintf(
			/* translators: 1: Tag, 2: Uhrzeit, 3: Personen. */
			__('%1$s · %2$s · %3$d people', 'kaatai-table'), $tage[$datum], $zeit, $personen)) . '</strong><br>'
		. esc_html__('Free of charge. Once you submit, the table is reserved for you. You can cancel anytime using the link in the confirmation email.', 'kaatai-table') . '</div>'
		. '<p class="leise" style="font-size:15px">' . esc_html(sprintf(/* translators: %d: number of days. */ __('We only use your details for this reservation and delete them %d days after your visit.', 'kaatai-table'), KAATAI_TISCH_RES_AUFHEBEN_TAGE))
		. (get_privacy_policy_url() ? ' <a href="' . esc_url(get_privacy_policy_url()) . '">' . esc_html__('Privacy policy', 'kaatai-table') . '</a>' : '') . '</p>'
		. '<button class="knopf knopf--gruen knopf--breit" type="submit" data-absenden onclick="var f=this.form;if(f.dataset.weg){return false;}if(f.checkValidity&&!f.checkValidity()){return true;}f.dataset.weg=1;this.textContent=\'' . esc_js(__('Reserving …', 'kaatai-table')) . '\';">' . esc_html__('Confirm reservation', 'kaatai-table') . '</button>'
		. '</form>';
	// Zurueck-Taste (bfcache): Der Knopf soll wieder gehen.
	kaatai_tisch_seite_ausgeben(__('Reserve a table', 'kaatai-table'), $html, 0, 'window.addEventListener("pageshow",function(){var f=document.getElementById("tisch");if(f){delete f.dataset.weg;}});');
}

function kaatai_tisch_res_dauer_text() {
	$m = kaatai_tisch_res_einstellung()['dauer'];
	return 0 === $m % 60 ? sprintf(/* translators: %d: number of hours. */ _n('%d hour', '%d hours', $m / 60, 'kaatai-table'), $m / 60) : sprintf(/* translators: %d: number of minutes. */ __('%d minutes', 'kaatai-table'), $m);
}

/**
 * Tischwahl: auf dem Lageplan, wenn es einen gibt, sonst als Liste. Freie
 * passende Tische sind waehlbar, alle anderen grau.
 */
function kaatai_tisch_res_tischwahl($frei, $gewaehlt) {
	$d    = kaatai_tisch_daten();
	$css  = '.rt{display:inline-flex;align-items:center;gap:6px;min-width:56px;padding:10px 12px;border-radius:10px;font-weight:700;font-size:18px;cursor:pointer;background:#fff;border:3px solid #1f7a4d;color:#1b1b1b}'
		. '.rt input{width:20px;height:20px;margin:0;accent-color:#1f7a4d}.rt:has(input:checked){background:#1f7a4d;color:#fff}'
		. '.rt--zu{border-color:#c9c2b8;color:#8a837a;background:#eeeae4;cursor:default;font-weight:400}.rt small{font-weight:400;font-size:14px}'
		/*
		 * Auf dem Lageplan kompakt: Nummer, darunter die Plaetze, das Auswahlfeld
		 * unsichtbar (bleibt fokussierbar), die Wahl als Fuellung. Mit Feld und
		 * „4 Plätze" daneben ueberdeckten sich die Knoepfe am Handy (390 px,
		 * Abnahme 12.11.2026).
		 */
		// Am Handy (390 px) ist ein 4er-Tisch 41 px breit: Schrift mitwachsen lassen, „4 Plätze" nie umbrechen, 44 px Tippflaeche.
		. '.rp .rt{flex-direction:column;gap:0;min-width:44px;min-height:40px;padding:2px;font-size:clamp(13px,2.6vw,17px);line-height:1.1;border-width:2px;position:absolute;white-space:nowrap}'
		. '.rp .rt input{position:absolute;opacity:0;width:1px;height:1px}.rp .rt small{font-size:clamp(9px,1.8vw,11px)}'
		. '.rp .rt:has(input:focus-visible){outline:3px solid #1b1b1b;outline-offset:2px}';
	$knopf = function ($nr, $t, $lage) use ($frei, $gewaehlt) {
		$nr = (string) $nr;
		if (!isset($frei[$nr])) {
			return '<span class="rt rt--zu" style="' . $lage . '" data-tisch-zu="' . esc_attr($nr) . '">' . esc_html($nr) . '</span>';
		}
		return '<label class="rt" style="' . $lage . '" data-tisch-frei="' . esc_attr($nr) . '"><input type="radio" name="tisch" value="' . esc_attr($nr) . '" required' . checked($gewaehlt, $nr, false) . '>'
			. esc_html($nr) . ' <small>' . esc_html(sprintf(/* translators: %d: number of seats. */ _n('%d seat', '%d seats', (int) $t['plaetze'], 'kaatai-table'), (int) $t['plaetze'])) . '</small></label>';
	};
	kaatai_tisch_css_dazu($css);
	$html = '';
	if ($d['lageplan']) {
		$html .= '<div class="rp" style="position:relative;margin:8px 0">' . '<img src="' . esc_url($d['lageplan']) . '" alt="' . esc_attr__('Floor plan', 'kaatai-table') . '" style="display:block;width:100%;height:auto;border-radius:12px">';
		foreach ($d['tische'] as $nr => $t) {
			$html .= $knopf($nr, $t, 'position:absolute;left:' . (float) $t['x'] . '%;top:' . (float) $t['y'] . '%;transform:translate(-50%,-50%);' . kaatai_tisch_form_css($t['plaetze']));
		}
		$html .= '</div>';
	} else {
		$html .= '<div style="display:flex;flex-wrap:wrap;gap:8px;margin:8px 0">';
		foreach ($d['tische'] as $nr => $t) {
			$html .= $knopf($nr, $t, '');
		}
		$html .= '</div>';
	}
	return $html . '<p class="leise" style="font-size:15px">' . esc_html__('Green = available and large enough, gray = taken or too small.', 'kaatai-table') . '</p>';
}

/** Die Reservierung ansehen - Bestaetigung nach dem Absenden und Ziel des Mail-Links. */
function kaatai_tisch_res_seite_ansehen($r, $neu) {
	$html = '<h1>' . esc_html__('Your reservation', 'kaatai-table') . '</h1><p class="leise">' . esc_html(get_bloginfo('name')) . '</p>';
	if ('storniert' === $r['status']) {
		$html .= '<p class="warnung" data-status="storniert"><strong>' . esc_html__('Canceled.', 'kaatai-table') . '</strong> ' . esc_html__('The table is available again.', 'kaatai-table') . '</p>';
	} elseif ($neu) {
		$html .= '<p class="hinweis" data-status="fest"><strong>' . esc_html__('Your table is reserved.', 'kaatai-table') . '</strong> ' . esc_html(sprintf(/* translators: %s: guest email address. */ __('The confirmation is on its way to %s.', 'kaatai-table'), $r['mail'])) . '</p>';
	} else {
		$html .= '<p class="hinweis" data-status="fest"><strong>' . esc_html__('Reserved.', 'kaatai-table') . '</strong></p>';
	}
	$html .= '<div class="karte"><table>'
		. '<tr><th>' . esc_html__('Day', 'kaatai-table') . '</th><td>' . esc_html(kaatai_tisch_res_tag_text($r['beginn'])) . '</td></tr>'
		. '<tr><th>' . esc_html__('Time', 'kaatai-table') . '</th><td data-uhrzeit>' . esc_html(wp_date('H:i', $r['beginn']) . '–' . kaatai_tisch_uhrzeit($r['ende'])) . '</td></tr>'
		. '<tr><th>' . esc_html__('Guests', 'kaatai-table') . '</th><td>' . (int) $r['personen'] . '</td></tr>'
		. '<tr><th>' . esc_html__('Table', 'kaatai-table') . '</th><td data-tisch>' . esc_html($r['tisch']) . '</td></tr>'
		. '<tr><th>' . esc_html__('Name', 'kaatai-table') . '</th><td>' . esc_html($r['name']) . '</td></tr>'
		. ('' !== $r['anmerkung'] ? '<tr><th>' . esc_html__('Note', 'kaatai-table') . '</th><td>' . nl2br(esc_html($r['anmerkung'])) . '</td></tr>' : '')
		. '</table></div>';
	if ('fest' === $r['status'] && $r['beginn'] > time()) {
		$html .= '<form method="post" onsubmit="return confirm(\'' . esc_js(__('Cancel this reservation?', 'kaatai-table')) . '\')">'
			. wp_nonce_field('kaatai_res_storno_' . $r['id'], '_wpnonce', false, false)
			. '<input type="hidden" name="stornieren" value="1"><button class="knopf knopf--hell knopf--breit" type="submit" data-stornieren>' . esc_html__('Cancel reservation', 'kaatai-table') . '</button></form>';
	}
	$html .= kaatai_tisch_res_anrufen()
		. '<p style="margin-top:20px">' . kaatai_tisch_cd_knopf(__('View menu', 'kaatai-table'), home_url('/')) . '</p>';
	kaatai_tisch_seite_ausgeben(__('Your reservation', 'kaatai-table'), $html);
}

/* ==================================================================
   ERINNERUNG (1.1.0)
   ================================================================== */

add_filter('cron_schedules', function ($plaene) {
	$plaene['kaatai_viertelstunde'] = array(
		'interval' => 15 * MINUTE_IN_SECONDS,
		'display'  => __('Every 15 minutes (KaaTai Table)', 'kaatai-table'),
	);
	return $plaene;
});

add_action('init', function () {
	if (!wp_next_scheduled('kaatai_tisch_res_erinnern')) {
		wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'kaatai_viertelstunde', 'kaatai_tisch_res_erinnern');
	}
});

/**
 * Alle 15 Minuten: Wer in den naechsten X Stunden kommt, bekommt einmal eine
 * Erinnerung mit dem Storno-Link - billigster Schutz gegen No-Shows (#222).
 *
 * Ein Durchlauf statt eines Termins je Reservierung: Aendert der Betrieb die
 * Stunden, gilt das sofort fuer alle. Wer erst innerhalb der X Stunden gebucht
 * hat, bekommt keine - er hat die Bestaetigung gerade erst gelesen.
 *
 * WP-Cron laeuft mit den Besuchen der Seite. Ein ruhiger Shop erinnert deshalb
 * spaeter, nie doppelt: Die Zeile `kaatai_tisch_er_<id>` entsteht per INSERT
 * IGNORE, bevor die Mail hinausgeht; `_kaatai_res_erinnert` ist nur die Anzeige.
 */
function kaatai_tisch_res_erinnern() {
	$stunden = kaatai_tisch_res_einstellung()['erinnerung'];
	if ($stunden < 1) {
		return;
	}
	$fenster = $stunden * HOUR_IN_SECONDS;
	foreach (kaatai_tisch_res_liste(time(), time() + $fenster) as $r) {
		if (!is_email($r['mail']) || '' !== $r['anwesenheit'] || $r['angelegt'] > $r['beginn'] - $fenster) {
			continue;
		}
		// Atomar wie die Doppelbuchung: zwei gleichzeitige Cron-Laeufe, eine Mail (Review #226).
		if (!kaatai_tisch_zeile_anlegen('kaatai_tisch_er_' . $r['id'], (string) time())) {
			continue;
		}
		update_post_meta($r['id'], '_kaatai_res_erinnert', time());
		kaatai_tisch_res_mail_erinnerung($r);
	}
}
add_action('kaatai_tisch_res_erinnern', 'kaatai_tisch_res_erinnern');

function kaatai_tisch_res_mail_erinnerung($r) {
	$laden = get_bloginfo('name');
	$tel   = kaatai_tisch_res_einstellung()['telefon'];
	$wann  = kaatai_tisch_res_tag_text($r['beginn']) . ', ' . kaatai_tisch_uhrzeit($r['beginn']);
	/* translators: 1: Tag und Uhrzeit, 2: Name des Betriebs. */
	$betreff = sprintf(__('Reminder: your reservation %1$s – %2$s', 'kaatai-table'), $wann, $laden);
	$html    = '<p>' . esc_html(sprintf(/* translators: %s: guest name. */ __('Hi %s,', 'kaatai-table'), $r['name'])) . '</p>'
		. '<p>' . esc_html__('just a reminder – we\'re expecting you:', 'kaatai-table') . '</p>'
		. kaatai_tisch_res_tabelle($r, false)
		. '<p>' . esc_html__('Plans changed? Please cancel here – so someone else can get the table:', 'kaatai-table') . '<br><a href="' . esc_url(kaatai_tisch_res_link($r)) . '">' . esc_html__('View or cancel reservation', 'kaatai-table') . '</a></p>'
		. ($tel ? '<p>' . esc_html(sprintf(/* translators: %s: restaurant phone number. */ __('Questions? Call us: %s', 'kaatai-table'), $tel)) . '</p>' : '')
		. '<p>' . esc_html(sprintf(/* translators: %s: restaurant name. */ __('See you soon – %s', 'kaatai-table'), $laden)) . '</p>';
	return kaatai_tisch_res_senden($r['mail'], $betreff, $html);
}

/* ==================================================================
   ANGEKOMMEN / NICHT ERSCHIENEN (1.1.0)
   ================================================================== */

/**
 * Einmal je Reservierung: Vergleich-und-Tausch von „offen" auf da/nicht -
 * tippen zwei Tablets gleichzeitig, gilt nur eins. „Nicht erschienen" gibt
 * den Tisch sofort wieder frei.
 *
 * @param string $wert `da` oder `nicht`.
 * @return bool true, wenn DIESER Aufruf gesetzt hat.
 */
function kaatai_tisch_res_anwesenheit($id, $wert, $wer) {
	global $wpdb;
	$r = kaatai_tisch_res_lesen($id);
	if (!$r || 'fest' !== $r['status'] || '' !== $r['anwesenheit'] || !in_array($wert, array('da', 'nicht'), true)) {
		return false;
	}
	// Nicht erschienen erst ab Beginn - vorher waere der Tisch zu frueh vergeben (Review #226).
	if ('nicht' === $wert && time() < $r['beginn']) {
		return false;
	}
	// Reservierungen von vor 1.1.0 haben das Feld nicht.
	add_post_meta($id, '_kaatai_res_anwesenheit', 'offen', true);
	if (!update_post_meta($id, '_kaatai_res_anwesenheit', $wert, 'offen')) {
		return false;
	}
	update_post_meta($id, '_kaatai_res_anwesenheit_von', (string) $wer);
	if ('nicht' === $wert) {
		$zeilen = $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic read/compare-and-set on wp_options (locks, double-booking guard); the Options API has no conditional write and caches stale values.
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value = %s",
			$wpdb->esc_like('kaatai_tisch_rb_') . '%',
			$r['schluessel']
		));
		kaatai_tisch_res_bloecke_freigeben($zeilen, $r['schluessel']);
	}
	return true;
}

/**
 * Wie oft war dieser Gast (gleiche Mail oder Telefonnummer) schon nicht da?
 * Gezaehlt wird nur, was ohnehin aufgehoben wird - 30 Tage nach dem Termin
 * ist auch der No-Show weg. Keine eigene Liste, keine laengere Speicherung.
 */
function kaatai_tisch_res_noshows($r) {
	static $alle = null;
	if (null === $alle) {
		$ids = get_posts(array(
			'post_type'      => 'kaatai_reservierung',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'meta_query'     => array(array('key' => '_kaatai_res_anwesenheit', 'value' => 'nicht')), // phpcs:ignore WordPress.DB.SlowDBQuery
			'no_found_rows'  => true,
		));
		update_meta_cache('post', $ids);
		$alle = array_values(array_filter(array_map('kaatai_tisch_res_lesen', $ids)));
	}
	$tel = preg_replace('/\D/', '', $r['telefon']);
	$n   = 0;
	foreach ($alle as $a) {
		if ($a['id'] === $r['id']) {
			continue;
		}
		$gleiche_mail = '' !== $r['mail'] && 0 === strcasecmp($a['mail'], $r['mail']);
		$gleiches_tel = strlen($tel) >= 6 && preg_replace('/\D/', '', $a['telefon']) === $tel;
		$n += ($gleiche_mail || $gleiches_tel) ? 1 : 0;
	}
	return $n;
}

/** „⚠ 2× nicht erschienen" - fuer die Service-Liste und die Mail an den Betrieb. */
function kaatai_tisch_res_noshow_hinweis($r, $fuer_mail = false) {
	$n = kaatai_tisch_res_noshows($r);
	if (!$n) {
		return '';
	}
	/* translators: 1: wie oft, 2: Tage. */
	$text = sprintf(_n('Didn\'t show up %1$d time in the last %2$d days.', 'Didn\'t show up %1$d times in the last %2$d days.', $n, 'kaatai-table'), $n, KAATAI_TISCH_RES_AUFHEBEN_TAGE);
	return $fuer_mail
		? '<p style="color:#a32020"><strong>⚠ ' . esc_html($text) . '</strong></p>'
		: '<div data-noshow="' . (int) $n . '" style="color:#a32020;font-weight:600">⚠ ' . esc_html($text) . '</div>';
}

/* ==================================================================
   SERVICE /service/?res=1
   ================================================================== */

/** Der Reiter „Reservierungen": eintragen, Sperrtage, heute und die naechsten 14 Tage. */
function kaatai_tisch_service_reservierungen() {
	$heute = new DateTimeImmutable('today', wp_timezone());
	$liste = kaatai_tisch_res_liste($heute->getTimestamp(), $heute->modify('+15 day')->getTimestamp(), false);
	$html  = '<div class="karte" id="reservierungen"><h2 style="margin-top:0">' . esc_html__('Reservations', 'kaatai-table') . '</h2>';
	if (!kaatai_tisch_res_an()) {
		$html .= '<p class="leise">' . esc_html__('Online reservations are off (WooCommerce → KaaTai Table). You can still add reservations here.', 'kaatai-table') . '</p>';
	}
	$sperre = kaatai_tisch_res_sperrtage_kommend(3);
	if ($sperre) {
		$html .= '<p class="leise" data-sperrtage>' . esc_html(sprintf(/* translators: %s: list of closed days. */ __('No online reservations on: %s', 'kaatai-table'), implode(' · ', $sperre))) . '</p>';
	}
	$html .= kaatai_tisch_service_res_eintragen(kaatai_tisch_service_get());
	if (!$liste) {
		return $html . '<p>' . esc_html__('No reservations for the next 14 days.', 'kaatai-table') . '</p></div>';
	}
	$tag_alt = '';
	foreach ($liste as $r) {
		$tag = kaatai_tisch_res_tag_text($r['beginn']);
		if ($tag !== $tag_alt) {
			$html   .= '<h3 style="margin:18px 0 4px">' . esc_html($tag) . '</h3>';
			$tag_alt = $tag;
		}
		$zu     = 'storniert' === $r['status'];
		$vorbei = $r['ende'] <= time();
		$nicht  = 'nicht' === $r['anwesenheit'];
		$html  .= '<div id="reservierung-' . (int) $r['id'] . '" data-reservierung="' . (int) $r['id'] . '" data-anwesenheit="' . esc_attr($r['anwesenheit']) . '" style="border-top:1px solid #e7e2da;padding:8px 0;' . ($zu || $vorbei || $nicht ? 'color:#8a837a;' : '') . '">'
			. '<div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap"><strong style="font-size:19px' . ($zu || $nicht ? ';text-decoration:line-through' : '') . '">'
			. esc_html(wp_date('H:i', $r['beginn']) . '–' . wp_date('H:i', $r['ende'])) . ' · ' . esc_html(sprintf(/* translators: %s: table number. */ __('Table %s', 'kaatai-table'), $r['tisch'])) . ' · ' . esc_html(sprintf(/* translators: %d: number of guests. */ __('%d ppl.', 'kaatai-table'), $r['personen'])) . '</strong>'
			. kaatai_tisch_service_res_marke($r) . '</div>'
			. '<div>' . esc_html($r['name']) . ('' !== $r['telefon'] ? ' · <a href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $r['telefon'])) . '">' . esc_html($r['telefon']) . '</a>' : '')
			. ('' !== $r['quelle'] ? ' <span class="leise" style="font-size:14px">· ' . esc_html(sprintf(/* translators: %s: server name. */ __('added by %s', 'kaatai-table'), $r['quelle'])) . '</span>' : '') . '</div>'
			. (!$zu ? kaatai_tisch_res_noshow_hinweis($r) : '')
			. ('' !== $r['anmerkung'] ? '<div class="optionen">' . esc_html($r['anmerkung']) . '</div>' : '');
		// Angekommen / nicht erschienen: ab 30 Minuten vor Beginn bis Ende des Tages.
		$tagesende = (new DateTimeImmutable('@' . $r['beginn']))->setTimezone(wp_timezone())->setTime(23, 59, 59)->getTimestamp();
		if (!$zu && '' === $r['anwesenheit'] && $r['beginn'] - 30 * MINUTE_IN_SECONDS <= time() && time() <= $tagesende) {
			$html .= kaatai_tisch_service_knopf('res_anwesenheit', array('reservierung' => (string) $r['id'], 'wert' => 'da'), __('Arrived', 'kaatai-table'), 'knopf--gruen')
				// „Nicht erschienen" erst ab Beginn (Review #226).
				. ($r['beginn'] <= time() ? kaatai_tisch_service_knopf('res_anwesenheit', array('reservierung' => (string) $r['id'], 'wert' => 'nicht'), __('No-show', 'kaatai-table'), 'knopf--hell', sprintf(/* translators: 1: time, 2: guest name. */ __('Mark %1$s (%2$s) as no-show? The table becomes available again.', 'kaatai-table'), wp_date('H:i', $r['beginn']), $r['name'])) : '');
		}
		if (!$zu && !$vorbei && '' === $r['anwesenheit']) {
			$html .= kaatai_tisch_service_knopf('res_storno', array('reservierung' => (string) $r['id']), __('Cancel', 'kaatai-table'), 'knopf--hell', sprintf(/* translators: 1: day, 2: time, 3: guest name. */ __('Cancel the reservation on %1$s at %2$s (%3$s)?', 'kaatai-table') . (is_email($r['mail']) ? ' ' . __('The guest will get an email.', 'kaatai-table') : ''), $tag, wp_date('H:i', $r['beginn']), $r['name']));
		}
		$html .= '</div>';
	}
	return $html . '</div>';
}

/** Zustand rechts neben der Zeit: storniert, angekommen, nicht erschienen. */
function kaatai_tisch_service_res_marke($r) {
	if ('storniert' === $r['status']) {
		return '<span style="color:#a32020;font-weight:600">' . esc_html('gast' === $r['storniert'] ? __('canceled by guest', 'kaatai-table') : sprintf(/* translators: %s: who canceled (guest or staff). */ __('canceled (%s)', 'kaatai-table'), $r['storniert'])) . '</span>';
	}
	if ('da' === $r['anwesenheit']) {
		return '<span style="color:#1f7a4d;font-weight:600">✓ ' . esc_html__('arrived', 'kaatai-table') . '</span>';
	}
	if ('nicht' === $r['anwesenheit']) {
		return '<span style="color:#a32020;font-weight:600">' . esc_html__('no-show', 'kaatai-table') . '</span>';
	}
	return '';
}

/**
 * „Reservierung eintragen" (1.1.0) - fuer Anrufe und Laufkundschaft. Drei
 * Schritte wie beim Gast, aber ohne Mindestvorlauf, Sperrtage und Grenze im
 * Voraus, und mit den Tischen „nur Laufkundschaft". Mail ist freiwillig: Gibt
 * es eine, bekommt der Gast die Bestaetigung mit Storno-Link.
 *
 * Feldnamen wie beim Gast (`pers`, `datum`, `uhr`) - nie `tisch`: den liest
 * die Service-Seite als gewaehlten Tisch im Lageplan.
 */
function kaatai_tisch_service_res_eintragen($get) {
	$basis = kaatai_tisch_service_adresse(array('res' => true));
	if (empty($get['neu'])) {
		return '<p><a class="knopf" data-eintragen href="' . esc_url(add_query_arg('neu', '1', $basis) . '#eintragen') . '">' . esc_html__('+ Add reservation', 'kaatai-table') . '</a></p>';
	}
	$personen = (int) ($get['pers'] ?? 0);
	$datum    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($get['datum'] ?? '')) ? (string) $get['datum'] : '';
	$zeit     = (string) ($get['uhr'] ?? '');
	$max      = 0;
	foreach (kaatai_tisch_daten()['tische'] as $t) {
		$max = max($max, (int) $t['plaetze']);
	}
	$html  = '<div class="karte" id="eintragen" style="background:#f8f6f2"><h3 style="margin-top:0">' . esc_html__('Add reservation', 'kaatai-table') . '</h3>';
	if (!$max) {
		return $html . '<p class="warnung">' . esc_html__('No tables set up yet (WooCommerce → KaaTai Table).', 'kaatai-table') . '</p></div>';
	}

	// 1. Personen und Tag - auch Sperrtage (geschlossene Gesellschaft), markiert.
	$heute = new DateTimeImmutable('today', wp_timezone());
	$html .= '<form method="get" action="' . esc_url(kaatai_tisch_url('service')) . '#eintragen">' . wp_nonce_field('kaatai_service_ansicht', '_wpnonce', false, false) . '<input type="hidden" name="res" value="1"><input type="hidden" name="neu" value="1">'
		. '<label for="e_pers">' . esc_html__('Guests', 'kaatai-table') . '</label><select id="e_pers" name="pers" style="width:100%;font-size:20px;padding:10px">';
	for ($i = 1; $i <= $max; $i++) {
		$html .= '<option value="' . $i . '"' . selected($personen ?: 2, $i, false) . '>' . $i . '</option>';
	}
	$html .= '</select><label for="e_datum">' . esc_html__('Day', 'kaatai-table') . '</label><select id="e_datum" name="datum" style="width:100%;font-size:20px;padding:10px">';
	for ($i = 0; $i <= KAATAI_TISCH_RES_SERVICE_TAGE; $i++) {
		$tag = $heute->modify('+' . $i . ' day');
		$d   = $tag->format('Y-m-d');
		if (!kaatai_tisch_res_zeiten($d, true)) {
			continue;
		}
		$html .= '<option value="' . esc_attr($d) . '"' . selected($datum, $d, false) . '>' . esc_html(kaatai_tisch_res_tag_text($tag->setTime(12, 0)->getTimestamp(), $i) . (kaatai_tisch_res_gesperrt($d) ? ' · ' . __('closed online', 'kaatai-table') : '')) . '</option>';
	}
	$html .= '</select><p><button class="knopf knopf--breit" type="submit">' . esc_html__('Show available times', 'kaatai-table') . '</button></p></form>';
	$zeiten_alle = $datum ? kaatai_tisch_res_zeiten($datum, true) : array();
	if (!$personen || !$zeiten_alle) {
		return $html . '<p><a href="' . esc_url($basis) . '">' . esc_html__('Close', 'kaatai-table') . '</a></p></div>';
	}

	// 2. Uhrzeit - nur Zeiten mit einem freien, grossen genug Tisch.
	$bloecke = kaatai_tisch_res_bloecke($datum);
	$zeiten  = array();
	foreach ($zeiten_alle as $hm => $ts) {
		if (kaatai_tisch_res_freie_tische($personen, $ts, $bloecke, true)) {
			$zeiten[$hm] = $ts;
		}
	}
	if (!$zeiten) {
		return $html . '<p class="warnung" data-nichts-frei>' . esc_html(sprintf(/* translators: %d: number of guests. */ __('Nothing is available for %d people on this day. Please choose another day.', 'kaatai-table'), $personen)) . '</p></div>';
	}
	$html .= '<div style="display:flex;flex-wrap:wrap;gap:6px;margin:12px 0">';
	foreach ($zeiten as $hm => $ts) {
		$html .= '<a data-zeit="' . esc_attr($hm) . '" class="knopf' . ($hm === $zeit ? '' : ' knopf--hell') . '" style="min-width:84px;text-align:center"' . ($hm === $zeit ? ' aria-current="true"' : '')
			. ' href="' . esc_url(add_query_arg(array('neu' => '1', 'pers' => $personen, 'datum' => $datum, 'uhr' => $hm), $basis) . '#eintragen') . '">' . esc_html($hm) . '</a>';
	}
	$html .= '</div>';
	if (!isset($zeiten[$zeit])) {
		return $html . '</div>';
	}

	// 3. Tisch und Gast
	$frei  = kaatai_tisch_res_freie_tische($personen, $zeiten[$zeit], $bloecke, true);
	$d     = kaatai_tisch_daten();
	$html .= '<form method="post" data-eingabe="' . esc_attr($personen . '|' . $datum . '|' . $zeit) . '">'
		. wp_nonce_field('kaatai_service_aktion', '_wpnonce', false, false)
		. '<input type="hidden" name="aktion" value="res_anlegen"><input type="hidden" name="zurueck_res" value="1">'
		. '<input type="hidden" name="pers" value="' . (int) $personen . '"><input type="hidden" name="datum" value="' . esc_attr($datum) . '"><input type="hidden" name="uhr" value="' . esc_attr($zeit) . '">'
		. '<input type="hidden" name="einmal" value="' . esc_attr(bin2hex(random_bytes(16))) . '">'
		. '<label>' . esc_html__('Table', 'kaatai-table') . '</label><div style="display:flex;flex-wrap:wrap;gap:8px">';
	$erster = true;
	foreach ($frei as $nr => $plaetze) {
		$nur_lauf = isset($d['tische'][$nr]['reservierbar']) && !$d['tische'][$nr]['reservierbar'];
		$html    .= '<label class="knopf knopf--hell" style="margin:0;font-weight:600" data-tisch-frei="' . esc_attr($nr) . '"><input type="radio" name="res_tisch" value="' . esc_attr($nr) . '" required' . ($erster ? ' checked' : '') . '> '
			. esc_html($nr) . ' <small style="font-weight:400">' . esc_html(sprintf(/* translators: %d: number of seats. */ _n('%d seat', '%d seats', $plaetze, 'kaatai-table'), $plaetze)) . ($nur_lauf ? ' · ' . esc_html__('walk-ins', 'kaatai-table') : '') . '</small></label>';
		$erster = false;
	}
	$html .= '</div>'
		. '<label for="e_name">' . esc_html__('Name', 'kaatai-table') . '</label><input type="text" id="e_name" name="res_name" required maxlength="80" autocomplete="off">'
		. '<label for="e_tel">' . esc_html__('Phone (optional)', 'kaatai-table') . '</label><input type="tel" id="e_tel" name="res_telefon" maxlength="30" autocomplete="off">'
		. '<label for="e_mail">' . esc_html__('Email (optional – the guest gets the confirmation)', 'kaatai-table') . '</label><input type="text" inputmode="email" id="e_mail" name="res_mail" maxlength="120" autocomplete="off">'
		. '<label for="e_anm">' . esc_html__('Note (optional)', 'kaatai-table') . '</label><input type="text" id="e_anm" name="res_anmerkung" maxlength="500" autocomplete="off">'
		. '<p><button class="knopf knopf--gruen knopf--breit" type="submit" data-eintragen-absenden>' . esc_html(sprintf(/* translators: 1: day, 2: time, 3: guests. */ __('Reserve: %1$s · %2$s · %3$d people', 'kaatai-table'), kaatai_tisch_res_tag_text($zeiten[$zeit]), $zeit, $personen)) . '</button></p>'
		. '</form><p><a href="' . esc_url($basis) . '">' . esc_html__('Close', 'kaatai-table') . '</a></p></div>';
	return $html;
}

/**
 * Anlegen aus dem Service. Geprueft wird alles neu - die Seite kann offen
 * gestanden haben. Doppeltipp wie beim Gast ueber die Marke `kaatai_tisch_re_`.
 *
 * @return int|WP_Error
 */
function kaatai_tisch_service_res_anlegen($post, $kellner) {
	$datum    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($post['datum'] ?? '')) ? (string) $post['datum'] : '';
	$zeit     = preg_match('/^\d{2}:\d{2}$/', (string) ($post['uhr'] ?? '')) ? (string) $post['uhr'] : '';
	$personen = (int) ($post['pers'] ?? 0);
	$tisch    = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($post['res_tisch'] ?? ''));
	$name     = trim(sanitize_text_field((string) ($post['res_name'] ?? '')));
	$mail     = trim(sanitize_email((string) ($post['res_mail'] ?? '')));
	$telefon  = trim(sanitize_text_field((string) ($post['res_telefon'] ?? '')));
	$anm      = mb_substr(trim(sanitize_textarea_field((string) ($post['res_anmerkung'] ?? ''))), 0, 500);
	$einmal   = preg_replace('/[^a-f0-9]/', '', (string) ($post['einmal'] ?? ''));

	$zeiten = $datum ? kaatai_tisch_res_zeiten($datum, true) : array();
	if (!isset($zeiten[$zeit]) || $personen < 1) {
		return new WP_Error('zeit', __('This time is no longer available. Please pick another one.', 'kaatai-table'));
	}
	if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
		return new WP_Error('name', __('Please enter the guest\'s name.', 'kaatai-table'));
	}
	if ('' !== trim((string) ($post['res_mail'] ?? '')) && !is_email($mail)) {
		return new WP_Error('mail', __('The email address isn\'t valid – correct it or leave it empty.', 'kaatai-table'));
	}
	if ('' !== $telefon && (mb_strlen($telefon) > 30 || preg_match('/[^0-9 +()\/-]/', $telefon))) {
		return new WP_Error('telefon', __('The phone number isn\'t valid – correct it or leave it empty.', 'kaatai-table'));
	}
	if (32 === strlen($einmal) && !kaatai_tisch_zeile_anlegen('kaatai_tisch_re_' . $einmal, (string) time())) {
		for ($i = 0; $i < 10; $i++) {
			$schon = kaatai_tisch_res_nach_einmal($einmal);
			if ($schon) {
				return $schon;
			}
			usleep(500000);
		}
		// Eine Marke ohne Reservierung, aelter als 30 s: Die erste Anfrage ist abgebrochen.
		// Weg damit, sonst haengt das stehen gebliebene Formular fuer immer (Review #226).
		if ((int) kaatai_tisch_zeile_lesen('kaatai_tisch_re_' . $einmal) < time() - 30) {
			kaatai_tisch_zeile_loeschen('kaatai_tisch_re_' . $einmal);
		}
		return new WP_Error('laeuft', __('The reservation is being saved – please check the list.', 'kaatai-table'));
	}
	$frei = kaatai_tisch_res_freie_tische($personen, $zeiten[$zeit], kaatai_tisch_res_bloecke($datum), true);
	$id   = isset($frei[$tisch])
		? kaatai_tisch_res_anlegen(array(
			'tisch'     => $tisch,
			'beginn'    => $zeiten[$zeit],
			'personen'  => $personen,
			'name'      => $name,
			'mail'      => is_email($mail) ? $mail : '',
			'telefon'   => $telefon,
			'anmerkung' => $anm,
			'einmal'    => $einmal,
			'quelle'    => (string) $kellner,
		))
		: new WP_Error('vergeben', __('This table was just booked for this time.', 'kaatai-table'));
	if (is_wp_error($id) && 32 === strlen($einmal)) {
		kaatai_tisch_zeile_loeschen('kaatai_tisch_re_' . $einmal);
	}
	return $id;
}

/** „Reserviert ab 19:00" in der Tischansicht - auch beim Freigeben. */
function kaatai_tisch_service_res_hinweis($nr) {
	$r = kaatai_tisch_res_demnaechst()[(string) $nr] ?? null;
	if (!$r) {
		return '';
	}
	$laeuft = $r['beginn'] <= time();
	return '<p class="warnung" data-res-hinweis>' . esc_html(sprintf(
		/* translators: 1: von, 2: bis, 3: Name, 4: Personen. */
		$laeuft ? __('Reserved %1$s–%2$s: %3$s, %4$d ppl.', 'kaatai-table') : __('Reserved from %1$s (until %2$s): %3$s, %4$d ppl.', 'kaatai-table'),
		wp_date('H:i', $r['beginn']),
		wp_date('H:i', $r['ende']),
		$r['name'],
		$r['personen']
	)) . '</p>';
}
