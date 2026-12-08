<?php
/**
 * Eingaben lesen. Nur diese Datei liest $_POST und $_GET (wp.org-Review, 23.11.2026).
 *
 * Beide Funktionen pruefen ZUERST die Nonce und brechen sonst sofort ab. Danach
 * kommt jedes erlaubte Feld einzeln und nach seiner Art bereinigt zurueck. Felder,
 * die nicht in der Liste stehen, kommen nicht durch.
 *
 * Die Nonce sagt nur, dass die Anfrage von unserer Seite kommt. Wer etwas aendern
 * darf, prueft der Aufrufer danach eigens: Kellner-PIN, Tischcode, current_user_can().
 *
 * Arten: 'text' (Standard), 'textarea', 'key', 'int', 'email', 'liste' (Array aus Text).
 *
 * @package KaaTai_Table
 */

defined('ABSPATH') || exit;

/**
 * Felder eines POST-Formulars, nachdem die Nonce gilt.
 *
 * @param string               $aktion Nonce-Aktion des Formulars.
 * @param array<string,string> $felder Feldname => Art.
 * @return array<string,mixed>|null null, wenn die Nonce fehlt oder nicht gilt.
 */
function kaatai_tisch_post($aktion, $felder) {
	if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), $aktion)) {
		return null;
	}
	$werte = array();
	foreach ($felder as $name => $art) {
		if (!isset($_POST[$name])) {
			continue;
		}
		switch ($art) {
			case 'liste':
				$werte[$name] = is_array($_POST[$name]) ? map_deep(wp_unslash($_POST[$name]), 'sanitize_text_field') : array();
				break;
			case 'textarea':
				$werte[$name] = is_string($_POST[$name]) ? sanitize_textarea_field(wp_unslash($_POST[$name])) : '';
				break;
			case 'key':
				$werte[$name] = is_string($_POST[$name]) ? sanitize_key(wp_unslash($_POST[$name])) : '';
				break;
			case 'int':
				$werte[$name] = is_string($_POST[$name]) ? intval(sanitize_text_field(wp_unslash($_POST[$name]))) : 0;
				break;
			case 'email':
				$werte[$name] = is_string($_POST[$name]) ? sanitize_email(wp_unslash($_POST[$name])) : '';
				break;
			default:
				$werte[$name] = is_string($_POST[$name]) ? sanitize_text_field(wp_unslash($_POST[$name])) : '';
		}
	}
	return $werte;
}

/**
 * Felder einer Adresse, nachdem die Nonce gilt.
 *
 * Ohne gueltige Nonce kommt ein leeres Array zurueck: Die Seite zeigt dann ihre
 * Grundansicht. Eine alte Adresse (Nonce abgelaufen) faellt so auf den Anfang
 * zurueck, statt einen Fehler zu zeigen.
 *
 * @param string               $aktion Nonce-Aktion der Adresse (siehe kaatai_tisch_get_adresse()).
 * @param array<string,string> $felder Feldname => Art.
 * @return array<string,mixed>
 */
function kaatai_tisch_get($aktion, $felder) {
	if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), $aktion)) {
		return array();
	}
	$werte = array();
	foreach ($felder as $name => $art) {
		if (!isset($_GET[$name]) || !is_string($_GET[$name])) {
			continue;
		}
		switch ($art) {
			case 'key':
				$werte[$name] = sanitize_key(wp_unslash($_GET[$name]));
				break;
			case 'int':
				$werte[$name] = intval(sanitize_text_field(wp_unslash($_GET[$name])));
				break;
			default:
				$werte[$name] = sanitize_text_field(wp_unslash($_GET[$name]));
		}
	}
	return $werte;
}

/**
 * Adresse mit Parametern und der passenden Nonce fuer kaatai_tisch_get().
 *
 * @param string               $aktion
 * @param array<string,mixed>  $args
 * @param string               $basis
 * @return string
 */
function kaatai_tisch_get_adresse($aktion, $args, $basis) {
	$args = array_filter($args, function ($w) {
		return null !== $w && '' !== $w;
	});
	if (!$args) {
		return $basis;
	}
	$args['_wpnonce'] = wp_create_nonce($aktion);
	return add_query_arg($args, $basis);
}

/**
 * Der Link aus der Bestaetigungsmail einer Reservierung: ?r=<id>&k=<token>.
 *
 * Die einzige Adresse ohne Nonce, mit Absicht: Der Link steht in einer Mail und
 * muss bis zum Termin gelten, also laenger als jede Nonce (hoechstens 24 Stunden).
 * Er zeigt die Reservierung nur an. Die Berechtigung ist das Token selbst:
 * 32 Hex-Zeichen Zufall je Reservierung (random_bytes), verglichen mit
 * hash_equals() in reservierung.php. Stornieren geht nur per POST mit Nonce.
 *
 * @return array{r:int, k:string}|null
 */
function kaatai_tisch_res_link_lesen() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Mail-Link, Berechtigung ist das Token (siehe oben).
	if (!isset($_GET['r'], $_GET['k']) || !is_string($_GET['r']) || !is_string($_GET['k'])) {
		return null;
	}
	$id    = absint(sanitize_text_field(wp_unslash($_GET['r'])));
	$token = preg_replace('/[^a-f0-9]/', '', sanitize_text_field(wp_unslash($_GET['k'])));
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	// Auch ein kaputter Link kommt zurueck: Die Seite sagt dann „gibt es nicht (mehr)" statt das Formular zu zeigen.
	return array('r' => $id, 'k' => $token);
}
