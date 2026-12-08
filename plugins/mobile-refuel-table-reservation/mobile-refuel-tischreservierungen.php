<?php
/**
 * Plugin Name: MRStudio Table Reservation
 * Description: With the MRStudio table reservation plugin, your guests can conveniently reserve a table online, directly via your website. Manage opening hours, exclusion days, and manage new reservations automatically via smartphone app (PWA) or email. Ideal for mobile food concepts and small restaurants.
 * Version: 1.3.3
 * Author: Maxim Ristow / maksim85
 * Author URI: https://mrstudio.codes
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: mobile-refuel-table-reservation
 */

// Sicherheitsmaßnahme: Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}

define('MRTR_PLUGIN_TEXT_DOMAIN', 'mobile-refuel-table-reservation'); // Textdomain für Übersetzungen

/**
 * Returns the normalized website domain for sender alignment checks (without www.).
 * Returns an empty string for localhost or IP addresses.
 *
 * @return string
 */
function mrtr_get_site_email_domain() {
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return '';
    }
    $host = strtolower(trim($host));
    if (substr($host, 0, 4) === 'www.') {
        $host = substr($host, 4);
    }
    if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false || strpos($host, '.') === false) {
        return '';
    }
    return $host;
}

/**
 * Extracts the lowercase domain part from an email address.
 *
 * @param string $email Email address.
 * @return string
 */
function mrtr_get_email_domain($email) {
    $email = strtolower(trim((string) $email));
    $at_pos = strrpos($email, '@');
    if ($at_pos === false) {
        return '';
    }
    return substr($email, $at_pos + 1);
}

/**
 * Checks whether an email belongs to a well-known freemail provider.
 *
 * @param string $email Email address.
 * @return bool
 */
function mrtr_is_freemail_domain($email) {
    $domain = mrtr_get_email_domain($email);
    if ($domain === '') {
        return false;
    }
    $freemail_domains = array(
        'gmail.com',
        'googlemail.com',
        'gmx.de',
        'gmx.net',
        'gmx.at',
        'gmx.ch',
        'web.de',
        't-online.de',
        'magenta.de',
        'yahoo.com',
        'yahoo.de',
        'outlook.com',
        'outlook.de',
        'hotmail.com',
        'hotmail.de',
        'live.com',
        'live.de',
        'icloud.com',
        'me.com',
        'mac.com',
        'aol.com',
        'aol.de',
        'freenet.de',
        'posteo.de',
        'mailbox.org',
        'proton.me',
        'protonmail.com',
        'yandex.ru',
        'mail.ru',
    );
    return in_array($domain, $freemail_domains, true);
}

/**
 * Checks whether an email domain aligns with the website domain (including subdomains).
 *
 * @param string $email       Email address to check.
 * @param string $site_domain Optional website domain.
 * @return bool
 */
function mrtr_mail_domains_match($email, $site_domain = '') {
    if ($site_domain === '') {
        $site_domain = mrtr_get_site_email_domain();
    } else {
        $site_domain = strtolower(trim((string) $site_domain));
    }
    if ($site_domain === '') {
        return true;
    }
    $email_domain = mrtr_get_email_domain($email);
    if ($email_domain === '') {
        return false;
    }
    if ($email_domain === $site_domain) {
        return true;
    }
    $site_suffix = '.' . $site_domain;
    if (strlen($email_domain) > strlen($site_suffix) && substr($email_domain, -strlen($site_suffix)) === $site_suffix) {
        return true;
    }
    $email_suffix = '.' . $email_domain;
    if (strlen($site_domain) > strlen($email_suffix) && substr($site_domain, -strlen($email_suffix)) === $email_suffix) {
        return true;
    }
    return false;
}

/**
 * Returns the restaurant notification email for Reply-To headers.
 *
 * @return string
 */
function mrtr_get_restaurant_reply_to_email() {
    $notif = trim((string) mrtr_get_option('mrtr_benachrichtigungs_email', ''));
    if ($notif !== '' && is_email($notif)) {
        return $notif;
    }
    $admin_email = trim((string) get_option('admin_email', ''));
    if ($admin_email !== '' && is_email($admin_email)) {
        return $admin_email;
    }
    return '';
}

/**
 * Formats an RFC-compliant, header-injection-safe Reply-To header.
 *
 * @param string $email        Reply-To email address.
 * @param string $display_name Optional display name.
 * @return string
 */
function mrtr_format_reply_to_header($email, $display_name = '') {
    $clean_email = sanitize_email(str_replace(array("\r", "\n"), '', trim((string) $email)));
    if ($clean_email === '' || !is_email($clean_email)) {
        return '';
    }
    $clean_name = wp_specialchars_decode((string) $display_name, ENT_QUOTES);
    $clean_name = str_replace(array("\r", "\n", ',', ';', '"', '<', '>'), ' ', $clean_name);
    $clean_name = preg_replace('/\s+/', ' ', $clean_name);
    $clean_name = trim((string) $clean_name);
    if ($clean_name !== '') {
        return 'Reply-To: ' . $clean_name . ' <' . $clean_email . '>';
    }
    return 'Reply-To: ' . $clean_email;
}

/**
 * Returns the two-letter lowercase HTML lang code for emails.
 *
 * @return string
 */
function mrtr_get_email_html_lang() {
    $lang = function_exists('mrtr_get_current_language') ? (string) mrtr_get_current_language() : get_locale();
    $code = strtolower(substr($lang, 0, 2));
    if (preg_match('/^[a-z]{2}$/', $code)) {
        return $code;
    }
    return 'en';
}

/**
 * Converts HTML email content into clean plain text for AltBody.
 *
 * @param string $html HTML email content.
 * @return string
 */
function mrtr_html_to_plain_text($html) {
    $text = (string) $html;
    $text = preg_replace('#<(head|style|script)\b[^>]*>.*?</\1>#is', '', $text);
    $text = preg_replace('#<br\s*/?>#i', "\n", $text);
    $text = preg_replace('#</(p|div|tr|h[1-6]|li)>#i', "\n", $text);
    $text = preg_replace('#<td\b[^>]*>\s*#i', '', $text);
    $text = preg_replace('#</td>#i', ' ', $text);
    $text = wp_strip_all_tags($text, false);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = preg_replace("/[ \t]+\n/", "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    return trim((string) $text);
}

/**
 * Builds plain-text alternative content for admin notification emails.
 *
 * @param string $title        Email heading / subject.
 * @param string $company_name Restaurant / company name.
 * @param array  $rows         Array of ['label' => string, 'value' => string] pairs.
 * @param array  $action_links Optional array of ['label' => string, 'url' => string] pairs.
 * @return string
 */
function mrtr_build_admin_plain_email(string $title, string $company_name, array $rows, array $action_links = array()): string {
    $lines = array();
    if ($company_name !== '') {
        $lines[] = $company_name . ' - ' . $title;
    } else {
        $lines[] = $title;
    }
    $lines[] = str_repeat('-', 40);
    foreach ($rows as $r) {
        if (!isset($r['value']) || $r['value'] === '' || $r['value'] === null) {
            continue;
        }
        $label = isset($r['label']) ? rtrim((string) $r['label'], ':') : '';
        $lines[] = ($label !== '' ? $label . ': ' : '') . (string) $r['value'];
    }
    if (!empty($action_links)) {
        $lines[] = '';
        foreach ($action_links as $link) {
            if (empty($link['url'])) {
                continue;
            }
            $lbl = !empty($link['label']) ? (string) $link['label'] : '';
            $lines[] = ($lbl !== '' ? $lbl . ': ' : '') . (string) $link['url'];
        }
    }
    return implode("\n", $lines);
}

/**
 * Sends a plugin email while scoping wp_mail_from / wp_mail_from_name filters and
 * attaching a plain-text AltBody (multipart/alternative) for HTML emails.
 *
 * @param string|string[] $to          Recipient(s).
 * @param string          $subject     Email subject.
 * @param string          $message     Email body.
 * @param string|string[] $headers     Email headers.
 * @param string|string[] $attachments File attachments.
 * @param string          $plain_text  Optional plain-text alternative body.
 * @return bool
 */
function mrtr_send_plugin_mail($to, $subject, $message, $headers = '', $attachments = array(), $plain_text = '') {
    $GLOBALS['mrtr_sending_plugin_mail'] = isset($GLOBALS['mrtr_sending_plugin_mail']) ? (int) $GLOBALS['mrtr_sending_plugin_mail'] + 1 : 1;

    $clean_subject = trim(str_replace(array("\r", "\n"), ' ', (string) $subject));

    $headers_list = is_array($headers)
        ? $headers
        : explode("\n", str_replace("\r\n", "\n", (string) $headers));
    $is_html = false;
    foreach ($headers_list as $header_line) {
        $header_line = trim((string) $header_line);
        if (stripos($header_line, 'content-type:') === 0 && stripos($header_line, 'text/html') !== false) {
            $is_html = true;
            break;
        }
    }

    $alt_body = '';
    if ($is_html) {
        $alt_body = trim((string) $plain_text);
        if ($alt_body === '') {
            $alt_body = mrtr_html_to_plain_text((string) $message);
        }
    }

    $alt_callback = null;
    if ($is_html && $alt_body !== '') {
        $alt_callback = static function ($phpmailer) use ($alt_body) {
            if (isset($phpmailer->ContentType) && strtolower((string) $phpmailer->ContentType) === 'text/html' && empty($phpmailer->AltBody)) {
                $phpmailer->AltBody = $alt_body;
            }
        };
        add_action('phpmailer_init', $alt_callback, 999);
    }

    try {
        $result = wp_mail($to, $clean_subject, $message, $headers, $attachments);
    } finally {
        if ($alt_callback !== null) {
            remove_action('phpmailer_init', $alt_callback, 999);
        }
        $GLOBALS['mrtr_sending_plugin_mail'] = max(0, (int) $GLOBALS['mrtr_sending_plugin_mail'] - 1);
    }
    return $result;
}

/**
 * Returns whether the plugin is currently inside mrtr_send_plugin_mail().
 *
 * @return bool
 */
function mrtr_is_sending_plugin_mail() {
    return !empty($GLOBALS['mrtr_sending_plugin_mail']);
}

// === HILFSFUNKTIONEN FÜR OPTIONEN ===
function mrtr_get_option($option_name, $default = false) {
    return get_option($option_name, $default);
}

function mrtr_update_option($option_name, $value) {
    update_option($option_name, $value);
}

function mrtr_delete_option($option_name) {
    delete_option($option_name);
}

/**
 * Gibt den Pfad zum Log-Verzeichnis im Uploads-Ordner zurück
 * Verwendet das WordPress Uploads-Verzeichnis statt des Plugin-Ordners (für Plugin-Updates kompatibel)
 * @return string Pfad zum Log-Verzeichnis
 */
function mrtr_get_log_dir() {
    $upload_dir = wp_upload_dir();
    $log_dir = $upload_dir['basedir'] . '/mobile-refuel-tischreservierungen';
    
    // Erstelle das Verzeichnis falls es nicht existiert
    if (!file_exists($log_dir)) {
        wp_mkdir_p($log_dir);
    }
    
    return $log_dir;
}

/**
 * Generiert einen sprachspezifischen Option-Namen für E-Mail-Templates
 * @param string $base_option_name Basis-Option-Name (z.B. 'mrtr_email_bestaetigungs_betreff')
 * @param string|null $language Sprachcode (z.B. 'de_DE'). Wenn null, wird die aktuelle Plugin-Sprache verwendet
 * @return string Sprachspezifischer Option-Name
 */
function mrtr_get_language_specific_email_option_name($base_option_name, $language = null) {
    if ($language === null) {
        $language = mrtr_get_current_language();
    }
    return $base_option_name . '_' . $language;
}

/**
 * Gibt sprachspezifische Standardwerte für Email-Templates zurück
 * @param string $base_option_name Basis-Option-Name
 * @param string $language Sprachcode (z.B. 'de_DE', 'en_US', etc.)
 * @return string|false Standardwert für die angegebene Sprache, oder false wenn nicht gefunden
 */
function mrtr_get_email_template_defaults($base_option_name, $language) {
    $defaults = array(
        'de_DE' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Ihre Reservierungsanfrage bei {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Sehr geehrte(r) {name},\n\nvielen Dank für Ihre Reservierungsanfrage bei {restaurant_name}. Wir haben folgende Daten erhalten:\n\nDatum: {date}\nUhrzeit: {time}\nPersonen: {persons}\n\nIhre Nachricht: {message}\n\nWir prüfen die Kapazitäten und werden uns so schnell wie möglich bei Ihnen zurück melden.\n\nMit freundlichen Grüßen\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Ihre Reservierung wurde bestätigt',
            'mrtr_email_bestaetigt_nachricht' => "Sehr geehrte(r) {name},\n\nIhre Reservierung für den {date} um {time} Uhr für {persons_text} wurde bestätigt.\n\nWir freuen uns auf Ihren Besuch!\n\nMit freundlichen Grüßen\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Information zu Ihrer Reservierungsanfrage',
            'mrtr_email_abgelehnt_nachricht' => "Sehr geehrte(r) {name},\n\nwir bedauern Ihnen mitteilen zu müssen, dass Ihre Reservierung für den {date} um {time} Uhr für {persons_text} leider nicht bestätigt werden kann.\n\nBitte kontaktieren Sie uns für alternative Termine oder bei Fragen.\n\nMit freundlichen Grüßen\n{restaurant_name}"
        ),
        'en_US' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Your reservation request at {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Dear {name},\n\nThank you for your reservation request at {restaurant_name}. We have received the following information:\n\nDate: {date}\nTime: {time}\nPersons: {persons}\n\nYour message: {message}\n\nWe will check availability and get back to you as soon as possible.\n\nBest regards\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Your reservation has been confirmed',
            'mrtr_email_bestaetigt_nachricht' => "Dear {name},\n\nYour reservation for {date} at {time} for {persons_text} has been confirmed.\n\nWe look forward to your visit!\n\nBest regards\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Information regarding your reservation request',
            'mrtr_email_abgelehnt_nachricht' => "Dear {name},\n\nWe regret to inform you that your reservation for {date} at {time} for {persons_text} cannot be confirmed.\n\nPlease contact us for alternative dates or if you have any questions.\n\nBest regards\n{restaurant_name}"
        ),
        'en_US_AMPM' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Your reservation request at {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Dear {name},\n\nThank you for your reservation request at {restaurant_name}. We have received the following information:\n\nDate: {date}\nTime: {time}\nPersons: {persons}\n\nYour message: {message}\n\nWe will check availability and get back to you as soon as possible.\n\nBest regards\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Your reservation has been confirmed',
            'mrtr_email_bestaetigt_nachricht' => "Dear {name},\n\nYour reservation for {date} at {time} for {persons_text} has been confirmed.\n\nWe look forward to your visit!\n\nBest regards\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Information regarding your reservation request',
            'mrtr_email_abgelehnt_nachricht' => "Dear {name},\n\nWe regret to inform you that your reservation for {date} at {time} for {persons_text} cannot be confirmed.\n\nPlease contact us for alternative dates or if you have any questions.\n\nBest regards\n{restaurant_name}"
        ),
        'it_IT' => array(
            'mrtr_email_bestaetigungs_betreff' => 'La tua richiesta di prenotazione presso {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Gentile {name},\n\nGrazie per la tua richiesta di prenotazione presso {restaurant_name}. Abbiamo ricevuto le seguenti informazioni:\n\nData: {date}\nOra: {time}\nPersone: {persons}\n\nIl tuo messaggio: {message}\n\nControlleremo la disponibilità e ti risponderemo il prima possibile.\n\nCordiali saluti\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'La tua prenotazione è stata confermata',
            'mrtr_email_bestaetigt_nachricht' => "Gentile {name},\n\nLa tua prenotazione per il {date} alle {time} per {persons_text} è stata confermata.\n\nNon vediamo l'ora di averti come nostro ospite!\n\nCordiali saluti\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Informazioni sulla tua richiesta di prenotazione',
            'mrtr_email_abgelehnt_nachricht' => "Gentile {name},\n\nCi dispiace informarti che la tua prenotazione per il {date} alle {time} per {persons_text} non può essere confermata.\n\nTi preghiamo di contattarci per date alternative o se hai domande.\n\nCordiali saluti\n{restaurant_name}"
        ),
        'es_ES' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Su solicitud de reserva en {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Estimado/a {name},\n\nGracias por su solicitud de reserva en {restaurant_name}. Hemos recibido la siguiente información:\n\nFecha: {date}\nHora: {time}\nPersonas: {persons}\n\nSu mensaje: {message}\n\nVerificaremos la disponibilidad y le responderemos lo antes posible.\n\nSaludos cordiales\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Su reserva ha sido confirmada',
            'mrtr_email_bestaetigt_nachricht' => "Estimado/a {name},\n\nSu reserva para el {date} a las {time} para {persons_text} ha sido confirmada.\n\n¡Esperamos su visita!\n\nSaludos cordiales\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Información sobre su solicitud de reserva',
            'mrtr_email_abgelehnt_nachricht' => "Estimado/a {name},\n\nLamentamos informarle que su reserva para el {date} a las {time} para {persons_text} no puede ser confirmada.\n\nPor favor, contáctenos para fechas alternativas o si tiene alguna pregunta.\n\nSaludos cordiales\n{restaurant_name}"
        ),
        'fr_FR' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Votre demande de réservation chez {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Cher/Chère {name},\n\nMerci pour votre demande de réservation chez {restaurant_name}. Nous avons reçu les informations suivantes:\n\nDate: {date}\nHeure: {time}\nPersonnes: {persons}\n\nVotre message: {message}\n\nNous vérifierons la disponibilité et vous répondrons dans les plus brefs délais.\n\nCordialement\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Votre réservation a été confirmée',
            'mrtr_email_bestaetigt_nachricht' => "Cher/Chère {name},\n\nVotre réservation pour le {date} à {time} pour {persons_text} a été confirmée.\n\nNous avons hâte de vous accueillir!\n\nCordialement\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Information concernant votre demande de réservation',
            'mrtr_email_abgelehnt_nachricht' => "Cher/Chère {name},\n\nNous regrettons de vous informer que votre réservation pour le {date} à {time} pour {persons_text} ne peut pas être confirmée.\n\nVeuillez nous contacter pour des dates alternatives ou si vous avez des questions.\n\nCordialement\n{restaurant_name}"
        ),
        'pl_PL' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Twoja prośba o rezerwację w {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Szanowny/a {name},\n\nDziękujemy za Twoją prośbę o rezerwację w {restaurant_name}. Otrzymaliśmy następujące informacje:\n\nData: {date}\nGodzina: {time}\nOsoby: {persons}\n\nTwoja wiadomość: {message}\n\nSprawdzimy dostępność i skontaktujemy się z Tobą jak najszybciej.\n\nPozdrawiamy\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Twoja rezerwacja została potwierdzona',
            'mrtr_email_bestaetigt_nachricht' => "Szanowny/a {name},\n\nTwoja rezerwacja na {date} o {time} dla {persons_text} została potwierdzona.\n\nCzekamy na Twoją wizytę!\n\nPozdrawiamy\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Informacja dotycząca Twojej prośby o rezerwację',
            'mrtr_email_abgelehnt_nachricht' => "Szanowny/a {name},\n\nZ przykrością informujemy, że Twoja rezerwacja na {date} o {time} dla {persons_text} nie może zostać potwierdzona.\n\nProsimy o kontakt w sprawie alternatywnych terminów lub w razie pytań.\n\nPozdrawiamy\n{restaurant_name}"
        ),
        'en_GB' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Your reservation request at {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Dear {name},\n\nThank you for your reservation request at {restaurant_name}. We have received the following information:\n\nDate: {date}\nTime: {time}\nPersons: {persons}\n\nYour message: {message}\n\nWe will check availability and get back to you as soon as possible.\n\nBest regards\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Your reservation has been confirmed',
            'mrtr_email_bestaetigt_nachricht' => "Dear {name},\n\nYour reservation for {date} at {time} for {persons_text} has been confirmed.\n\nWe look forward to your visit!\n\nBest regards\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Information regarding your reservation request',
            'mrtr_email_abgelehnt_nachricht' => "Dear {name},\n\nWe regret to inform you that your reservation for {date} at {time} for {persons_text} cannot be confirmed.\n\nPlease contact us for alternative dates or if you have any questions.\n\nBest regards\n{restaurant_name}"
        ),
        'ru_RU' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Ваш запрос на бронирование в {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Уважаемый(ая) {name},\n\nСпасибо за ваш запрос на бронирование в {restaurant_name}. Мы получили следующую информацию:\n\nДата: {date}\nВремя: {time}\nКоличество гостей: {persons}\n\nВаше сообщение: {message}\n\nМы проверим наличие свободных мест и свяжемся с вами в ближайшее время.\n\nС уважением,\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Ваше бронирование подтверждено',
            'mrtr_email_bestaetigt_nachricht' => "Уважаемый(ая) {name},\n\nВаше бронирование на {date} на {time} для {persons_text} подтверждено.\n\nМы ждём вашего визита!\n\nС уважением,\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Информация по вашему запросу на бронирование',
            'mrtr_email_abgelehnt_nachricht' => "Уважаемый(ая) {name},\n\nК сожалению, мы не можем подтвердить ваше бронирование на {date} на {time} для {persons_text}.\n\nПожалуйста, свяжитесь с нами для обсуждения альтернативных вариантов или если у вас есть вопросы.\n\nС уважением,\n{restaurant_name}"
        ),
        'nl_NL' => array(
            'mrtr_email_bestaetigungs_betreff' => 'Uw reserveringsverzoek bij {restaurant_name}',
            'mrtr_email_bestaetigungs_nachricht' => "Beste {name},\n\nBedankt voor uw reserveringsverzoek bij {restaurant_name}. Wij hebben de volgende informatie ontvangen:\n\nDatum: {date}\nTijd: {time}\nPersonen: {persons}\n\nUw bericht: {message}\n\nWij zullen de beschikbaarheid controleren en zo snel mogelijk contact met u opnemen.\n\nMet vriendelijke groet\n{restaurant_name}",
            'mrtr_email_bestaetigt_betreff' => 'Uw reservering is bevestigd',
            'mrtr_email_bestaetigt_nachricht' => "Beste {name},\n\nUw reservering voor {date} om {time} voor {persons_text} is bevestigd.\n\nWij kijken uit naar uw bezoek!\n\nMet vriendelijke groet\n{restaurant_name}",
            'mrtr_email_abgelehnt_betreff' => 'Informatie over uw reserveringsverzoek',
            'mrtr_email_abgelehnt_nachricht' => "Beste {name},\n\nHelaas moeten wij u informeren dat uw reservering voor {date} om {time} voor {persons_text} niet bevestigd kan worden.\n\nNeemt u contact met ons op voor alternatieve datums of als u vragen heeft.\n\nMet vriendelijke groet\n{restaurant_name}"
        )
    );

    // Validiere Sprache
    $valid_languages = array('de_DE', 'en_US', 'en_US_AMPM', 'it_IT', 'es_ES', 'fr_FR', 'pl_PL', 'en_GB', 'ru_RU', 'nl_NL');
    if (!in_array($language, $valid_languages, true)) {
        $language = 'en_US'; // Fallback auf Englisch
    }

    // Prüfe ob Standardwert für diese Sprache und Option existiert
    if (isset($defaults[$language][$base_option_name])) {
        $result = $defaults[$language][$base_option_name];
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'C','location'=>'reservation-plugin-main.php:113','message'=>'mrtr_get_email_template_defaults returning language-specific default','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'result_length'=>strlen($result),'result_preview'=>substr($result,0,50)],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
        return $result;
    }

    // Fallback auf Deutsch wenn nicht gefunden
    if (isset($defaults['de_DE'][$base_option_name])) {
        $result = $defaults['de_DE'][$base_option_name];
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'C','location'=>'reservation-plugin-main.php:118','message'=>'mrtr_get_email_template_defaults falling back to de_DE','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'result_length'=>strlen($result)],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
        return $result;
    }

    // #region agent log
    $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'C','location'=>'reservation-plugin-main.php:122','message'=>'mrtr_get_email_template_defaults returning false','data'=>['base_option_name'=>$base_option_name,'language'=>$language],'timestamp'=>time()*1000];
    $log_dir = mrtr_get_log_dir();
    @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
    error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
    // #endregion
    return false;
}
// phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_error_log

/**
 * Holt ein E-Mail-Template mit Sprachunterstützung
 * @param string $base_option_name Basis-Option-Name
 * @param string $default_value Standardwert (wird als Fallback verwendet, wenn keine sprachspezifischen Standardwerte gefunden werden)
 * @param string|null $language Sprachcode. Wenn null, wird die aktuelle Plugin-Sprache verwendet
 * @return string Template-Wert
 */
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
function mrtr_get_email_template($base_option_name, $default_value, $language = null) {
    // Bestimme die zu verwendende Sprache
    if ($language === null) {
        $language = mrtr_get_current_language();
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'A','location'=>'reservation-plugin-main.php:135','message'=>'mrtr_get_email_template language was null, using current','data'=>['language'=>$language],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
    }
    
    $lang_specific_name = mrtr_get_language_specific_email_option_name($base_option_name, $language);
    $value = mrtr_get_option($lang_specific_name, '');
    // #region agent log
    $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'B','location'=>'reservation-plugin-main.php:139','message'=>'mrtr_get_email_template loaded value','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'lang_specific_name'=>$lang_specific_name,'value_length'=>strlen($value),'value_empty'=>($value===''||trim($value)==='')],'timestamp'=>time()*1000];
    $log_dir = mrtr_get_log_dir();
    @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
    error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
    // #endregion
    
    // Prüfe explizit auf leeren String (nicht nur empty(), da '0' auch als empty gilt)
    if ($value === '' || trim($value) === '') {
        // WICHTIG: Überspringe globale Werte und verwende direkt sprachspezifische Standardwerte
        // Globale Werte werden ignoriert, um sicherzustellen, dass die richtige Sprache verwendet wird
        $language_default = mrtr_get_email_template_defaults($base_option_name, $language);
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'C','location'=>'reservation-plugin-main.php:192','message'=>'mrtr_get_email_template checking defaults (skipping global)','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'default_exists'=>($language_default!==false),'default_length'=>($language_default!==false?strlen($language_default):0),'default_preview'=>($language_default!==false?substr($language_default,0,50):'N/A')],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
        if ($language_default !== false) {
            $value = $language_default;
            // #region agent log
            $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'C','location'=>'reservation-plugin-main.php:199','message'=>'mrtr_get_email_template using language default','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'value_length'=>strlen($value),'value_preview'=>substr($value,0,50)],'timestamp'=>time()*1000];
            $log_dir = mrtr_get_log_dir();
            @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
            error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
            // #endregion
        } else {
            // Letzter Fallback: übergebener Standardwert
            $value = $default_value;
            // #region agent log
            $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'C','location'=>'reservation-plugin-main.php:206','message'=>'mrtr_get_email_template using passed default_value','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'value_length'=>strlen($value)],'timestamp'=>time()*1000];
            $log_dir = mrtr_get_log_dir();
            @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
            error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
            // #endregion
        }
    } else {
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'B','location'=>'reservation-plugin-main.php:212','message'=>'mrtr_get_email_template using language-specific stored value','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'value_length'=>strlen($value),'value_preview'=>substr($value,0,50)],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
    }
    
    // #region agent log
    $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'B','location'=>'reservation-plugin-main.php:159','message'=>'mrtr_get_email_template returning','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'value_length'=>strlen($value),'value_preview'=>substr($value,0,50)],'timestamp'=>time()*1000];
    $log_dir = mrtr_get_log_dir();
    @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
    error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
    // #endregion
    return $value;
}
// phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_error_log

/**
 * Speichert ein E-Mail-Template sprachspezifisch
 * @param string $base_option_name Basis-Option-Name
 * @param string $value Template-Wert
 * @param string|null $language Sprachcode. Wenn null, wird die aktuelle Plugin-Sprache verwendet
 */
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
function mrtr_save_email_template($base_option_name, $value, $language = null) {
    if ($language === null) {
        $language = mrtr_get_current_language();
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'A','location'=>'reservation-plugin-main.php:170','message'=>'mrtr_save_email_template language was null, using current','data'=>['language'=>$language],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
    }
    $lang_specific_name = mrtr_get_language_specific_email_option_name($base_option_name, $language);
    
    // Wenn der Wert leer ist, lösche die Option, damit der Standardwert verwendet wird
    if (empty(trim($value))) {
        mrtr_delete_option($lang_specific_name);
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'E','location'=>'reservation-plugin-main.php:176','message'=>'mrtr_save_email_template deleting option','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'lang_specific_name'=>$lang_specific_name],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
    } else {
        mrtr_update_option($lang_specific_name, $value);
        // #region agent log
        $log_data = ['sessionId'=>'debug-session','runId'=>'run1','hypothesisId'=>'D','location'=>'reservation-plugin-main.php:178','message'=>'mrtr_save_email_template saving option','data'=>['base_option_name'=>$base_option_name,'language'=>$language,'lang_specific_name'=>$lang_specific_name,'value_length'=>strlen($value)],'timestamp'=>time()*1000];
        $log_dir = mrtr_get_log_dir();
        @file_put_contents($log_dir . '/debug.log', wp_json_encode($log_data)."\n", FILE_APPEND);
        error_log('MRTR DEBUG: ' . wp_json_encode($log_data));
        // #endregion
    }
}
// phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_error_log

/**
 * Builds a styled HTML email for guests.
 *
 * @param string $subject      Email subject used as header title.
 * @param string $plain_text   Plain text message body.
 * @param string $company_name Restaurant / company name.
 * @param string $template_key Template identifier, e.g. bestaetigt, abgelehnt, bestaetigungs.
 * @return string
 */
function mrtr_build_guest_html_email( string $subject, string $plain_text, string $company_name, string $template_key ): string {
    $schemes = [
        'bestaetigt'   => [ 'header' => '#059669', 'sub' => '#a7f3d0' ],
        'abgelehnt'    => [ 'header' => '#dc2626', 'sub' => '#fecaca' ],
        'storniert'    => [ 'header' => '#d97706', 'sub' => '#fde68a' ],
        'bestaetigungs'=> [ 'header' => '#FDE198', 'sub' => '#92400e' ],
    ];
    $design_bg = mrtr_get_option( 'mrtr_container_background', '#2271b1' );
    $scheme    = [ 'header' => $design_bg, 'sub' => '#c7d2fe' ];
    foreach ( $schemes as $key => $s ) {
        if ( strpos( $template_key, $key ) !== false ) {
            $scheme = $s;
            break;
        }
    }

    $paragraphs = preg_split( '/\n{2,}/', trim( $plain_text ) );
    $html_paras = '';
    foreach ( $paragraphs as $para ) {
        $para = htmlspecialchars( $para, ENT_QUOTES, 'UTF-8' );
        $para = nl2br( $para );
        $para = preg_replace_callback(
            '#https?://[^\s<>"]+#',
            static function ( $m ) {
                $url = htmlspecialchars_decode( $m[0] );
                $esc = esc_url( $url );
                return '<a href="' . $esc . '" style="color:#3b82f6;word-break:break-all;">' . esc_html( $url ) . '</a>';
            },
            $para
        );
        $html_paras .= '<p style="margin:0 0 16px 0;font-family:Arial,sans-serif;font-size:15px;line-height:1.7;color:#374151;">' . $para . '</p>';
    }

    $lang_attr = esc_attr( mrtr_get_email_html_lang() );

    $html  = '<!DOCTYPE html><html lang="' . $lang_attr . '"><head><meta charset="UTF-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>' . esc_html( $subject ) . '</title>'
           . '</head>';
    $html .= '<body style="margin:0;padding:0;background-color:#f0f4f8;">';
    $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f0f4f8" style="background-color:#f0f4f8;">';
    $html .= '<tr><td align="center" style="padding:16px;">';
    $html .= '<table width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;font-family:Arial,sans-serif;color:#1f2937;">';

    $html .= '<tr><td bgcolor="' . esc_attr( $scheme['header'] ) . '" style="background-color:' . esc_attr( $scheme['header'] ) . ';padding:24px 28px;border-radius:10px 10px 0 0;">';
    $html .= '<h2 style="margin:0;color:#ffffff;font-size:20px;font-weight:bold;font-family:Arial,sans-serif;">' . esc_html( $subject ) . '</h2>';
    $html .= '<p style="margin:6px 0 0;color:' . esc_attr( $scheme['sub'] ) . ';font-size:14px;font-family:Arial,sans-serif;">' . esc_html( $company_name ) . '</p>';
    $html .= '</td></tr>';

    $html .= '<tr><td bgcolor="#ffffff" style="background-color:#ffffff;padding:28px 32px;">';
    $html .= $html_paras;
    $html .= '</td></tr>';

    $html .= '<tr><td bgcolor="#f8fafc" style="background-color:#f8fafc;padding:14px 32px;border-top:1px solid #e2e8f0;text-align:center;">';
    $html .= '<p style="margin:0;font-size:13px;color:#94a3b8;font-family:Arial,sans-serif;">' . esc_html( $company_name ) . '</p>';
    $html .= '</td></tr>';

    $html .= '</table>';
    $html .= '</td></tr>';
    $html .= '</table>';
    $html .= '</body></html>';

    return $html;
}

/**
 * Builds a styled HTML admin notification email.
 *
 * @param string $title        Heading shown in the email body.
 * @param string $company_name The restaurant / company name.
 * @param array  $rows         Array of ['label' => string, 'value' => string] pairs.
 * @param string $buttons_html Ready-made HTML for action buttons (already escaped). Optional.
 * @return string
 */
function mrtr_build_admin_html_email( string $title, string $company_name, array $rows, string $buttons_html = '' ): string {
    $header_color = mrtr_get_option( 'mrtr_container_background', '#2271b1' );

    $row = function( string $label, string $value ): string {
        return '<tr>'
            . '<td bgcolor="#ffffff" width="38%" valign="top" style="padding:8px 12px;font-weight:bold;color:#374151;background-color:#ffffff;vertical-align:top;font-family:Arial,sans-serif;font-size:14px;width:38%;">' . esc_html( $label ) . '</td>'
            . '<td bgcolor="#ffffff" valign="top" style="padding:8px 12px;color:#1f2937;background-color:#ffffff;vertical-align:top;font-family:Arial,sans-serif;font-size:14px;">' . esc_html( $value ) . '</td>'
            . '</tr>';
    };

    $lang_attr = esc_attr( mrtr_get_email_html_lang() );

    $html  = '<!DOCTYPE html><html lang="' . $lang_attr . '"><head><meta charset="UTF-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>' . esc_html( $title ) . '</title>'
           . '</head>';
    $html .= '<body style="margin:0;padding:0;background-color:#f0f4f8;">';
    $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f0f4f8" style="background-color:#f0f4f8;">';
    $html .= '<tr><td align="center" style="padding:16px;">';
    $html .= '<table width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;font-family:Arial,sans-serif;color:#1f2937;">';

    $html .= '<tr><td bgcolor="' . esc_attr( $header_color ) . '" style="background-color:' . esc_attr( $header_color ) . ';padding:24px 28px;border-radius:10px 10px 0 0;">';
    $html .= '<h2 style="margin:0;color:#ffffff;font-size:20px;font-weight:bold;font-family:Arial,sans-serif;">' . esc_html( $title ) . '</h2>';
    $html .= '<p style="margin:6px 0 0;color:#c7d2fe;font-size:14px;font-family:Arial,sans-serif;">' . esc_html( $company_name ) . '</p>';
    $html .= '</td></tr>';

    $html .= '<tr><td bgcolor="#eef2ff" style="background-color:#eef2ff;padding:14px 24px;border-left:4px solid #10B981;border-top:1px solid #d1d9e6;">';
    $html .= '<p style="margin:0;font-size:14px;color:#3730a3;font-family:Arial,sans-serif;">'
           . esc_html__( 'There is a new reservation request', 'mobile-refuel-table-reservation' ) . '</p>';
    $html .= '</td></tr>';

    $html .= '<tr><td bgcolor="#eef2ff" style="background-color:#eef2ff;padding:0 28px 24px;">';
    $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;table-layout:fixed;border-collapse:collapse;background-color:#ffffff;">';
    foreach ( $rows as $r ) {
        if ( ! isset( $r['value'] ) || $r['value'] === '' || $r['value'] === null ) { continue; }
        $html .= $row( $r['label'], $r['value'] );
    }
    $html .= '</table>';
    $html .= '</td></tr>';

    if ( ! empty( $buttons_html ) ) {
        preg_match_all( '/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/si', $buttons_html, $matches, PREG_SET_ORDER );

        $btn_colors = [ '#2271b1', '#46b450', '#dc3232' ];
        $btn_w = 150; $btn_h = 46;

        $make_btn = function( string $url, string $label, string $color ) use ( $btn_w, $btn_h ): string {
            $clean_label = strip_tags( html_entity_decode( $label ) );
            $h  = '<!--[if mso]>';
            $h .= '<v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word"'
                . ' href="' . esc_url( $url ) . '"'
                . ' style="height:' . $btn_h . 'px;v-text-anchor:middle;width:' . $btn_w . 'px;"'
                . ' arcsize="18%" stroke="f" fillcolor="' . $color . '">'
                . '<w:anchorlock/>'
                . '<center style="color:#ffffff;font-family:Arial,sans-serif;font-size:14px;font-weight:bold;">' . esc_html( $clean_label ) . '</center>'
                . '</v:roundrect><![endif]-->';
            $h .= '<!--[if !mso]><!-->'
                . '<a href="' . esc_url( $url ) . '"'
                . ' style="background-color:' . $color . ';border-radius:8px;color:#ffffff;'
                . 'font-family:Arial,sans-serif;font-size:14px;font-weight:bold;'
                . 'text-align:center;text-decoration:none;'
                . 'display:inline-block;width:' . $btn_w . 'px;line-height:' . $btn_h . 'px;">'
                . esc_html( $clean_label ) . '</a>'
                . '<!--<![endif]-->';
            return $h;
        };

        $html .= '<tr><td bgcolor="' . esc_attr( $header_color ) . '" style="background-color:' . esc_attr( $header_color ) . ';padding:24px;text-align:center;border-top:1px solid #c7d2fe;border-radius:0 0 10px 10px;">';
        $html .= '<table cellpadding="0" cellspacing="0" border="0" align="center" style="border-collapse:collapse;"><tr>';
        foreach ( $matches as $i => $m ) {
            $color = $btn_colors[ $i ] ?? '#2271b1';
            $html .= '<td align="center" valign="top" style="padding:5px;">' . $make_btn( $m[1], $m[2], $color ) . '</td>';
        }
        $html .= '</tr></table>';
        $html .= '</td></tr>';
    }

    $html .= '<tr><td bgcolor="#f8fafc" style="background-color:#f8fafc;padding:14px 32px;border-top:1px solid #e2e8f0;text-align:center;">';
    $html .= '<p style="margin:0;font-size:13px;color:#94a3b8;font-family:Arial,sans-serif;">' . esc_html( $company_name ) . '</p>';
    $html .= '</td></tr>';

    $html .= '</table>';
    $html .= '</td></tr>';
    $html .= '</table>';
    $html .= '</body></html>';

    return $html;
}

// === UPGRADE PAGE ===


/**
 * Gibt die Liste der unterstützten Sprachen zurück
 */
function mrtr_get_supported_languages() {
    return array('de_DE', 'en_US', 'en_US_AMPM', 'en_GB', 'it_IT', 'es_ES', 'fr_FR', 'pl_PL', 'ru_RU', 'nl_NL');
}

/**
 * Gibt die WordPress-Sprache zurück und prüft ob sie unterstützt wird
 * @return string Die WordPress-Sprache oder 'en_US' als Fallback
 */
function mrtr_get_wordpress_language() {
    $wp_locale = get_locale();
    $supported = mrtr_get_supported_languages();
    
    // Direkte Übereinstimmung prüfen
    if (in_array($wp_locale, $supported, true)) {
        return $wp_locale;
    }
    
    // Spezialfall: de_DE_formal -> de_DE
    if (strpos($wp_locale, 'de_') === 0) {
        return 'de_DE';
    }
    
    // Spezialfall: en_GB wird direkt unterstützt, andere en_* -> en_US
    if ($wp_locale === 'en_GB') {
        return 'en_GB';
    }
    if (strpos($wp_locale, 'en_') === 0) {
        return 'en_US';
    }
    
    // Spezialfall: ru_* -> ru_RU
    if (strpos($wp_locale, 'ru_') === 0) {
        return 'ru_RU';
    }
    
    // Spezialfall: it_* -> it_IT
    if (strpos($wp_locale, 'it_') === 0) {
        return 'it_IT';
    }
    
    // Spezialfall: es_* -> es_ES
    if (strpos($wp_locale, 'es_') === 0) {
        return 'es_ES';
    }
    
    // Spezialfall: fr_* -> fr_FR
    if (strpos($wp_locale, 'fr_') === 0) {
        return 'fr_FR';
    }
    
    // Spezialfall: pl_* -> pl_PL
    if (strpos($wp_locale, 'pl_') === 0) {
        return 'pl_PL';
    }
    
    // Spezialfall: nl_* -> nl_NL
    if (strpos($wp_locale, 'nl_') === 0) {
        return 'nl_NL';
    }
    
    // Fallback auf Englisch
    return 'en_US';
}

/**
 * Hilfsfunktion: Gibt die aktuelle Plugin-Sprache zurück
 * Berücksichtigt automatische WordPress-Spracherkennung und manuelle Überschreibung
 */
function mrtr_get_current_language() {
    // Prüfe ob eine manuelle Überschreibung gesetzt ist
    $override = mrtr_get_option('mrtr_language_override', '');
    
    if (!empty($override) && $override !== 'auto') {
        // Manuelle Überschreibung aktiv
        $supported = mrtr_get_supported_languages();
        if (in_array($override, $supported, true)) {
            return $override;
        }
    }
    
    // Automatische Erkennung: WordPress-Sprache verwenden
    return mrtr_get_wordpress_language();
}

/**
 * Gibt den lesbaren Namen einer Sprache zurück
 */
function mrtr_get_language_name($locale) {
    $names = array(
        'de_DE' => 'Deutsch',
        'en_US' => 'English',
        'en_US_AMPM' => 'English (US) - AM/PM',
        'en_GB' => 'English (UK)',
        'it_IT' => 'Italiano',
        'es_ES' => 'Español',
        'fr_FR' => 'Français',
        'pl_PL' => 'Polski',
        'ru_RU' => 'Russian',
        'nl_NL' => 'Nederlands',
    );
    return isset($names[$locale]) ? $names[$locale] : $locale;
}

/**
 * Sanitize-Funktion für Sprache
 */
function mrtr_sanitize_language($input) {
    $valid_languages = array('de_DE', 'en_US', 'en_US_AMPM', 'it_IT', 'es_ES', 'fr_FR', 'pl_PL', 'en_GB', 'ru_RU', 'nl_NL');
    if (in_array($input, $valid_languages, true)) {
        return $input;
    }
    return 'en_US'; // Default
}

/**
 * Sanitize-Funktion für Sprach-Override
 */
function mrtr_sanitize_language_override($input) {
    if ($input === 'auto' || $input === '') {
        return 'auto';
    }
    $valid_languages = array('de_DE', 'en_US', 'en_US_AMPM', 'it_IT', 'es_ES', 'fr_FR', 'pl_PL', 'en_GB', 'ru_RU', 'nl_NL');
    if (in_array($input, $valid_languages, true)) {
        return $input;
    }
    return 'auto'; // Default
}

/**
 * Fügt die Upgrade-Seite zum Admin-Menü hinzu.
 */
function mrtr_upgrade_funktionen_hinzufuegen() {
    add_submenu_page(
        'db-reservierungen-dashboard',
        __('Upgrade to Pro', 'mobile-refuel-table-reservation'),
        '<span style="color: #d4af37; font-weight: bold;">' . __('Upgrade to Pro', 'mobile-refuel-table-reservation') . '</span>',
        'manage_options',
        'db-reservierungen-lizenz',
        'mrtr_upgrade_seite_html'
    );
    
    // Sprachoptionen registrieren
    register_setting('mrtr_einstellungen_gruppe', 'mrtr_language', ['sanitize_callback' => 'mrtr_sanitize_language']);
    register_setting('mrtr_einstellungen_gruppe', 'mrtr_language_override', ['sanitize_callback' => 'mrtr_sanitize_language_override']);
}
add_action('admin_menu', 'mrtr_upgrade_funktionen_hinzufuegen', 11);

/**
 * Zeigt die HTML-Seite für die Upgrade-Seite an.
 */
function mrtr_upgrade_seite_html() {
    $mrtr_pro_url       = 'https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/';
    $mrtr_review_url    = 'https://wordpress.org/plugins/mobile-refuel-table-reservation/';
    ?>
    <div class="wrap mrtr-license-page">
        <h1><?php esc_html_e('Upgrade to Pro', 'mobile-refuel-table-reservation'); ?></h1>

        <div class="mrtr-upgrade-two-column">
            <!-- Linke Spalte: Pro-Vorteile -->
            <div class="mrtr-upgrade-column mrtr-upgrade-benefits">
                <div class="mrtr-upgrade-section-header">
                    <span class="mrtr-upgrade-badge">⭐ Pro</span>
                    <h2><?php esc_html_e('Pro Version Benefits', 'mobile-refuel-table-reservation'); ?></h2>
                    <p class="mrtr-upgrade-section-subtitle"><?php esc_html_e('Extend your plugin with professional features', 'mobile-refuel-table-reservation'); ?></p>
                </div>

                <div class="mrtr-upgrade-benefits-grid">
                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">⚙️</div>
                        <strong><?php esc_html_e('Capacity Planning', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Configure time interval, maximum number of guests, and stay duration - avoid double bookings and overbookings.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🍽️</div>
                        <strong><?php esc_html_e('Capacity Planning - Kitchen', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Enable kitchen capacity planning to limit the maximum number of guests per time interval.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">📅</div>
                        <strong><?php esc_html_e('Holidays & Special Opening Hours', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Manage holidays and days with different opening hours - automatic override of regular hours.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🏖️</div>
                        <strong><?php esc_html_e('Vacation & Season Management', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Define closed periods (e.g. company holidays, seasonal breaks) that automatically block all days within the range for reservations.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🎉</div>
                        <strong><?php esc_html_e('Event Management', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Create fully configurable event types with individual durations per type.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🚫</div>
                        <strong><?php esc_html_e('Instant Availability Blocking', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Block reservations instantly for a period, an event, or single time intervals - directly from the dashboard availability card. Ideal when your restaurant suddenly fills up: blocked times are shown to guests as "Fully booked" instead of "Closed", and you can release them again with one click.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🖼️</div>
                        <strong><?php esc_html_e('Premium Sidebar Layout', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('A stylish booking form with an elegant sidebar that shows the current selection at a glance - for a premium booking experience with glass effect.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">📝</div>
                        <strong><?php esc_html_e('Custom Booking Forms', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Create your own booking forms with individual fields - globally or per event.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🎨</div>
                        <strong><?php esc_html_e('Advanced Design Options', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Customize button color, tile color, and corner radius - perfect integration with your brand design.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🔄</div>
                        <strong><?php esc_html_e('Calendar Subscription (iCal Feed)', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Sync all reservations with Google Calendar, Apple Calendar, or Outlook', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">❌</div>
                        <strong><?php esc_html_e('Cancellations by Guest', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Guests can cancel their reservation themselves via a link in the confirmation email - less effort for you.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🎁</div>
                        <strong><?php esc_html_e('14-day free trial', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Try Pro Version free for 14 days! Without having to purchase the plugin!', 'mobile-refuel-table-reservation'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Rechte Spalte: Smartphone App als Kacheln -->
            <div class="mrtr-upgrade-column mrtr-upgrade-pwa">
                <div class="mrtr-upgrade-section-header">
                    <span class="mrtr-upgrade-badge">📱 PWA</span>
                    <h2><?php esc_html_e('Smartphone App (PWA)', 'mobile-refuel-table-reservation'); ?><br><?php esc_html_e('Your own restaurant app!', 'mobile-refuel-table-reservation'); ?></h2>
                    <p class="mrtr-upgrade-section-subtitle"><?php esc_html_e('Transform your reservation system into a full-featured app that you can install on your smartphone - no App Store needed!', 'mobile-refuel-table-reservation'); ?></p>
                </div>

                <div class="mrtr-upgrade-benefits-grid">
                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">📲</div>
                        <strong><?php esc_html_e('App Installation:', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('You can install the reservation app directly on your smartphone - just like a native app from the App Store.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🔔</div>
                        <strong><?php esc_html_e('Push Notifications:', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Send reservation confirmations, reminders, and important updates directly as push notifications to your phone.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🌐</div>
                        <strong><?php esc_html_e('Offline Functionality:', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('The app works without an internet connection and automatically syncs data once back online.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🎨</div>
                        <strong><?php esc_html_e('Custom Branding:', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Customize app name, icon, and colors to match your brand for a professional appearance.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">⚡</div>
                        <strong><?php esc_html_e('Fast Performance:', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('Lightning-fast loading times through intelligent caching - faster than any website.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-upgrade-benefit-card">
                        <div class="mrtr-upgrade-benefit-icon">🏠</div>
                        <strong><?php esc_html_e('Home Screen Icon:', 'mobile-refuel-table-reservation'); ?></strong>
                        <p><?php esc_html_e('You have direct access via an icon on your home screen - maximum accessibility.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Haupt-CTA -->
        <div class="mrtr-upgrade-main-cta">
            <a href="<?php echo esc_url($mrtr_pro_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-upgrade-button">
                <?php esc_html_e('Buy Pro Version Now', 'mobile-refuel-table-reservation'); ?>
            </a>
        </div>

        <!-- Rabatt-Kachel: 30% Rabatt bei Bewertung -->
        <div class="mrtr-review-discount-card">
            <div class="mrtr-review-discount-header">
                <span class="mrtr-review-discount-badge"><?php esc_html_e('30% DISCOUNT', 'mobile-refuel-table-reservation'); ?></span>
                <h2><?php esc_html_e('Save 30% on all licenses!', 'mobile-refuel-table-reservation'); ?></h2>
            </div>
            <div class="mrtr-review-discount-content">
                <p class="mrtr-review-discount-intro">
                    <?php esc_html_e('Help us make the plugin more popular and receive an exclusive 30% discount on all license types!', 'mobile-refuel-table-reservation'); ?>
                </p>
                <div class="mrtr-review-discount-steps">
                    <h3><?php esc_html_e('How to get your discount code:', 'mobile-refuel-table-reservation'); ?></h3>
                    <ol>
                        <li>
                            <strong><?php esc_html_e('Leave a review', 'mobile-refuel-table-reservation'); ?></strong>
                            <p><?php esc_html_e('Rate our plugin in the WordPress Plugin Directory and share your experience with other users.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="<?php echo esc_url($mrtr_review_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-review-button">
                                <?php esc_html_e('Rate now', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </li>
                        <li>
                            <strong><?php esc_html_e('Send screenshot', 'mobile-refuel-table-reservation'); ?></strong>
                            <p><?php esc_html_e('Send a screenshot of your review to:', 'mobile-refuel-table-reservation'); ?> <a href="mailto:plugins@mobile-refuel.de">plugins@mobile-refuel.de</a></p>
                        </li>
                        <li>
                            <strong><?php esc_html_e('Receive discount code', 'mobile-refuel-table-reservation'); ?></strong>
                            <p><?php esc_html_e('We will send you your personal 30% discount code for all license types within 24 hours.', 'mobile-refuel-table-reservation'); ?></p>
                        </li>
                    </ol>
                </div>
                <div class="mrtr-review-discount-note">
                    <p><strong><?php esc_html_e('Note:', 'mobile-refuel-table-reservation'); ?></strong> <?php esc_html_e('This discount code can be applied to all available license types and is valid for one-time use.', 'mobile-refuel-table-reservation'); ?></p>
                </div>
            </div>
        </div>
    </div>
    <?php
}


/**
 * Gibt die Standardeinstellungen des Plugins zurück.
 */
function mrtr_get_default_settings_map() {
    $wochentage_keys_for_settings = ['montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag', 'sonntag'];
    $wochentage_defaults = [];
    $standard_beginn = '11:00'; $standard_ende = '22:00';
    foreach ($wochentage_keys_for_settings as $tag_key) {
        $wochentage_defaults[$tag_key] = ['aktiv' => '1', 'beginn' => $standard_beginn, 'ende' => $standard_ende];
    }
    return [
        'mrtr_email_benachrichtigungen' => '1',
        'mrtr_benachrichtigungs_email' => get_option('admin_email'),
        'mrtr_absender_email' => '',
        'mrtr_restaurant_name' => get_bloginfo('name'),
        'mrtr_email_bestaetigt_betreff' => __('Your reservation has been confirmed', 'mobile-refuel-table-reservation'),
        'mrtr_email_bestaetigt_nachricht' => sprintf("%s {name},\n\n%s {date} %s {time} %s {persons_text}.\n\n%s\n\n%s\n{restaurant_name}",__('Dear','mobile-refuel-table-reservation'),__('Your reservation for','mobile-refuel-table-reservation'),__('at','mobile-refuel-table-reservation'),__('for','mobile-refuel-table-reservation'),__('We look forward to your visit!','mobile-refuel-table-reservation'),__('Best regards,','mobile-refuel-table-reservation')),
        'mrtr_email_abgelehnt_betreff' => __('Information about your reservation request', 'mobile-refuel-table-reservation'),
        'mrtr_email_abgelehnt_nachricht' => sprintf("%s {name},\n\n%s {date} %s {time} %s {persons_text}.\n\n%s\n\n%s\n{restaurant_name}",__('Dear','mobile-refuel-table-reservation'),__('we regret to inform you that your reservation for','mobile-refuel-table-reservation'),__('at','mobile-refuel-table-reservation'),__('for','mobile-refuel-table-reservation'),__('Please contact us for alternative dates or if you have any questions.','mobile-refuel-table-reservation'),__('Best regards,','mobile-refuel-table-reservation')),
        'mrtr_email_bestaetigungs_betreff' => __('Your reservation request at {restaurant_name}', 'mobile-refuel-table-reservation'),
        'mrtr_email_bestaetigungs_nachricht' => sprintf("%s {name},\n\n%s {restaurant_name}. %s:\n\n%s: {date}\n%s: {time}\n%s: {persons}\n\n%s: {message}\n\n%s\n\n%s\n{restaurant_name}",__('Dear','mobile-refuel-table-reservation'),__('thank you for your reservation request at','mobile-refuel-table-reservation'),__('We have received the following details','mobile-refuel-table-reservation'),__('Date','mobile-refuel-table-reservation'),__('Time','mobile-refuel-table-reservation'),__('Guests','mobile-refuel-table-reservation'),__('Your Message','mobile-refuel-table-reservation'),__('We will check availability and get back to you as soon as possible.','mobile-refuel-table-reservation'),__('Best regards,','mobile-refuel-table-reservation')),
        'mrtr_container_background' => '#e3e3e3', 'mrtr_text_color' => '#000000', 'mrtr_button_color' => '#2271b1', 'mrtr_tile_background' => '#ffffff',
        'mrtr_border_radius' => 8,
        'mrtr_max_personen' => 20, 'mrtr_verweildauer' => 90,
        'mrtr_wochentag_zeiten' => $wochentage_defaults, 'mrtr_intervall' => 30,
        // 'mrtr_ausgeschlossene_tage' => '', // Alte Option, wird durch neue ersetzt
        'mrtr_spezielle_tage_konfiguration' => [], // NEUE OPTION für spezielle Tage
    ];
}

/**
 * Verarbeitet das Einstellungsformular, bevor Header gesendet werden.
 */
function mrtr_einstellungen_formular_verarbeiten() {
    // Nur auf der Einstellungsseite ausführen
    if (!isset($_GET['page']) || $_GET['page'] !== 'db-reservierungen-einstellungen') {
        return;
    }
    
    // Nur wenn das Formular abgeschickt wurde
    if (!isset($_POST['mrtr_einstellungen_submit'])) {
        return;
    }
    
    // Nonce überprüfen
    check_admin_referer('mrtr_einstellungen');
    
    // Wochentage definieren
    $wochentage = [
        'montag' => 'Monday',
        'dienstag' => 'Tuesday',
        'mittwoch' => 'Wednesday',
        'donnerstag' => 'Thursday',
        'freitag' => 'Friday',
        'samstag' => 'Saturday',
        'sonntag' => 'Sunday'
    ];
    
    // Alte Sprache vor dem Speichern auslesen
    $old_language = mrtr_get_option('mrtr_language', 'en_US');
    $language_changed = false;
    
    // Sprachoption ZUERST speichern
    if (isset($_POST['mrtr_language'])) {
        $language = sanitize_text_field(wp_unslash($_POST['mrtr_language']));
        // Verwende die Sanitize-Funktion, die bereits en_US_AMPM unterstützt
        $language = mrtr_sanitize_language($language);
        if ($old_language !== $language) {
            $language_changed = true;
        }
        update_option('mrtr_language', $language);
    }
    
    // Sprach-Override speichern
    if (isset($_POST['mrtr_language_override'])) {
        $language_override = sanitize_text_field(wp_unslash($_POST['mrtr_language_override']));
        $language_override = mrtr_sanitize_language_override($language_override);
        update_option('mrtr_language_override', $language_override);
    }
    
    // Alle anderen Einstellungen speichern (vereinfacht - nur die wichtigsten)
    // E-Mail-Benachrichtigungen
    $benachrichtigungen = isset($_POST['email_benachrichtigungen']) ? '1' : '0';
    update_option('mrtr_email_benachrichtigungen', $benachrichtigungen);
    
    // E-Mail für Benachrichtigungen
    if (isset($_POST['benachrichtigungs_email'])) {
        $email = sanitize_email(wp_unslash($_POST['benachrichtigungs_email']));
        if (!empty($email) && is_email($email)) {
            update_option('mrtr_benachrichtigungs_email', $email);
        } else {
            update_option('mrtr_benachrichtigungs_email', '');
        }
    }

    // Absender-E-Mail (From) für ausgehende Plugin-E-Mails
    if (isset($_POST['mrtr_absender_email'])) {
        $from_email = sanitize_email(wp_unslash($_POST['mrtr_absender_email']));
        if (!empty($from_email) && is_email($from_email)) {
            update_option('mrtr_absender_email', $from_email);
        } else {
            update_option('mrtr_absender_email', '');
        }
    }
    
    // Restaurant-Informationen
    update_option('mrtr_restaurant_name', sanitize_text_field(wp_unslash($_POST['restaurant_name'] ?? get_bloginfo('name'))));
    
    // E-Mail-Vorlagen (sprachspezifisch speichern)
    $save_language = isset($_POST['mrtr_language']) ? sanitize_text_field(wp_unslash($_POST['mrtr_language'])) : mrtr_get_option('mrtr_language', 'en_US');
    // Verwende die Sanitize-Funktion, die bereits en_US_AMPM unterstützt
    $save_language = mrtr_sanitize_language($save_language);
    mrtr_save_email_template('mrtr_email_bestaetigt_betreff', sanitize_text_field(wp_unslash($_POST['email_bestaetigt_betreff'] ?? '')), $save_language);
    mrtr_save_email_template('mrtr_email_bestaetigt_nachricht', sanitize_textarea_field(wp_unslash($_POST['email_bestaetigt_nachricht'] ?? '')), $save_language);
    mrtr_save_email_template('mrtr_email_abgelehnt_betreff', sanitize_text_field(wp_unslash($_POST['email_abgelehnt_betreff'] ?? '')), $save_language);
    mrtr_save_email_template('mrtr_email_abgelehnt_nachricht', sanitize_textarea_field(wp_unslash($_POST['email_abgelehnt_nachricht'] ?? '')), $save_language);
    mrtr_save_email_template('mrtr_email_bestaetigungs_betreff', sanitize_text_field(wp_unslash($_POST['email_bestaetigungs_betreff'] ?? '')), $save_language);
    mrtr_save_email_template('mrtr_email_bestaetigungs_nachricht', sanitize_textarea_field(wp_unslash($_POST['email_bestaetigungs_nachricht'] ?? '')), $save_language);
    
    // Design-Einstellungen
    if (isset($_POST['container_background'])) {
        update_option('mrtr_container_background', sanitize_hex_color(wp_unslash($_POST['container_background'])));
        
        // Border Radius
        if (isset($_POST['border_radius'])) {
            $border_radius = intval(wp_unslash($_POST['border_radius']));
            $border_radius = max(0, min(50, $border_radius)); // Begrenze auf 0-50px
            update_option('mrtr_border_radius', $border_radius);
        }
    }
    if (isset($_POST['text_color'])) {
        update_option('mrtr_text_color', sanitize_hex_color(wp_unslash($_POST['text_color'])));
    }
    if (isset($_POST['button_color'])) {
        update_option('mrtr_button_color', sanitize_hex_color(wp_unslash($_POST['button_color'])));
    }
    if (isset($_POST['tile_background'])) {
        update_option('mrtr_tile_background', sanitize_hex_color(wp_unslash($_POST['tile_background'])));
    }
    if (isset($_POST['max_personen'])) {
        $max_personen = intval($_POST['max_personen']);
        update_option('mrtr_max_personen', $max_personen);
    }
    // Verweildauer der Gäste
    if (isset($_POST['verweildauer'])) {
        $verweildauer = intval($_POST['verweildauer']);
        update_option('mrtr_verweildauer', $verweildauer);
    }
    // Tagesweise Reservierungszeiten
    $zeiten = [];
    foreach ($wochentage as $tag_key => $tag_name) {
        $aktiv = isset($_POST["mrtr_{$tag_key}_aktiv"]) ? '1' : '0';
        $beginn = sanitize_text_field(wp_unslash($_POST["mrtr_{$tag_key}_beginn"] ?? ''));
        $ende = sanitize_text_field(wp_unslash($_POST["mrtr_{$tag_key}_ende"] ?? ''));
        $zeiten[$tag_key] = [
            'aktiv' => $aktiv,
            'beginn' => $beginn,
            'ende' => $ende
        ];
    }
    update_option('mrtr_wochentag_zeiten', $zeiten);
    
    // Intervall
    if (isset($_POST['mrtr_intervall'])) {
        $intervall = intval($_POST['mrtr_intervall']);
        update_option('mrtr_intervall', $intervall);
    }
    
    // Spezielle Tage und Öffnungszeiten
    $spezielle_tage_konfiguration = [];
    if (isset($_POST['spezielle_tage_daten']) && is_array($_POST['spezielle_tage_daten'])) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array wird weiter unten validiert und sanitized
        $spezielle_tage_daten = wp_unslash($_POST['spezielle_tage_daten']);
        foreach ($spezielle_tage_daten as $datum_str => $einstellungen) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum_str)) {
                $status = sanitize_text_field($einstellungen['status'] ?? 'geschlossen');
                $beginn = '';
                $ende = '';
                if ($status === 'speziell') {
                    if (isset($einstellungen['beginn']) && preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $einstellungen['beginn'])) {
                        $beginn = sanitize_text_field($einstellungen['beginn']);
                    } else {
                        $status = 'geschlossen';
                    }
                    if (isset($einstellungen['ende']) && preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $einstellungen['ende'])) {
                        $ende = sanitize_text_field($einstellungen['ende']);
                    } else {
                        $status = 'geschlossen';
                    }
                    if ($status === 'speziell' && !empty($beginn) && !empty($ende) && strtotime($ende) <= strtotime($beginn)) {
                        $status = 'geschlossen';
                    }
                }
                $spezielle_tage_konfiguration[$datum_str] = [
                    'status' => $status,
                    'beginn' => $beginn,
                    'ende' => $ende,
                ];
            }
        }
    }
    ksort($spezielle_tage_konfiguration);
    update_option('mrtr_spezielle_tage_konfiguration', $spezielle_tage_konfiguration);
    
    // Aktualisiere reservierung_ausgeschlossene_tage
    $ausgeschlossene_tage_fuer_alte_option = [];
    foreach ($spezielle_tage_konfiguration as $datum_str => $einstellungen) {
        if (isset($einstellungen['status']) && $einstellungen['status'] === 'geschlossen') {
            $ausgeschlossene_tage_fuer_alte_option[] = $datum_str;
        }
    }
    sort($ausgeschlossene_tage_fuer_alte_option);
    update_option('mrtr_ausgeschlossene_tage', implode("\n", $ausgeschlossene_tage_fuer_alte_option));
    
    // Aktiven Tab aus POST oder GET übernehmen
    $redirect_tab = isset($_POST['mrtr_active_tab']) ? sanitize_text_field(wp_unslash($_POST['mrtr_active_tab'])) : (isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'general');
    $valid_tabs = array('general', 'opening-hours', 'cancellations', 'emails', 'design', 'language');
    if (!in_array($redirect_tab, $valid_tabs, true)) {
        $redirect_tab = 'general';
    }
    
    // Redirect-URL erstellen
    $redirect_url = add_query_arg(
        array(
            'page' => 'db-reservierungen-einstellungen',
            'tab' => $redirect_tab,
            'settings-updated' => 'true'
        ),
        admin_url('admin.php')
    );
    
    // Redirect durchführen (BEVOR Header gesendet werden)
    wp_safe_redirect($redirect_url);
    exit;
}
add_action('admin_init', 'mrtr_einstellungen_formular_verarbeiten', 1);


class MRTR_DB_Reservierungen {

    public function __construct() {
        add_shortcode('reservation-form', array($this, 'reservierungsformular_anzeigen'));
        add_action('admin_menu', array($this, 'admin_menu_erstellen'));
        add_action('wp_ajax_mrtr_speichern', array($this, 'mrtr_speichern'));
        add_action('wp_ajax_nopriv_mrtr_speichern', array($this, 'mrtr_speichern'));
        add_action('wp_enqueue_scripts', array($this, 'skripte_laden'));
        add_action('admin_enqueue_scripts', array($this, 'admin_skripte_laden'));
        add_action('wp_ajax_mrtr_get_available_times', array($this, 'get_available_times'));
        add_action('wp_ajax_nopriv_mrtr_get_available_times', array($this, 'get_available_times'));

        add_action('wp_ajax_mrtr_sende_nachricht_an_gast', [$this, 'sende_nachricht_an_gast']);
        add_action('wp_ajax_mrtr_get_email_templates', array($this, 'get_email_templates_ajax'));
        
        // Kalender AJAX-Handler
        add_action('wp_ajax_mrtr_get_calendar_events', array($this, 'get_calendar_events_ajax'));
        add_action('wp_ajax_mrtr_get_reservierung_details', array($this, 'get_reservierung_details_ajax'));
        // Willkommens-Hinweis des Einrichtungsassistenten dauerhaft pro Benutzer wegklicken
        add_action('wp_ajax_mrtr_dismiss_wizard_notice', array($this, 'ajax_dismiss_wizard_notice'));
        add_action('wp_ajax_mrtr_generate_calendar_token', array($this, 'generate_calendar_token_ajax'));
        add_action('wp_ajax_mrtr_delete_calendar_token', array($this, 'delete_calendar_token_ajax'));
        add_action('wp_ajax_mrtr_calendar_feed', array($this, 'calendar_feed'));
        add_action('wp_ajax_nopriv_mrtr_calendar_feed', array($this, 'calendar_feed'));
        add_action('wp_ajax_mrtr_get_action_nonces', array($this, 'get_action_nonces_ajax'));
        
        add_filter('wp_mail_from', array($this, 'aendere_mail_absender_email'));
        add_filter('wp_mail_from_name', array($this, 'aendere_mail_absender_name'));
        add_action('admin_init', array($this, 'handle_csv_export_action'));
        
        // Setup-Wizard Formular-Verarbeitung (vor Output)
        add_action('admin_init', array($this, 'handle_setup_wizard_submit'), 1);
        
        // Setup-Wizard Reset-Funktionalität
        add_action('admin_init', array($this, 'handle_setup_wizard_reset'), 1);
        
        // Setup-Wizard Complete Reset Handler (from settings page)
        add_action('admin_init', array($this, 'handle_setup_wizard_complete_reset'), 1);
        
        // Textdomain Loading
        add_action('plugins_loaded', array($this, 'load_plugin_textdomain'), 1);
        add_action('init', array($this, 'load_plugin_textdomain'), 1);
        add_filter('plugin_locale', array($this, 'override_plugin_locale'), 10, 2);
        
        // Datenbank-Migration bei jedem Seitenaufruf prüfen
        add_action('init', array($this, 'pruefe_datenbank_migration'), 1);
    }
    
    /**
     * Override locale for this plugin
     */
    public function override_plugin_locale($locale, $domain) {
        if ('mobile-refuel-table-reservation' === $domain) {
            $plugin_language = mrtr_get_current_language();
            return $plugin_language;
        }
        return $locale;
    }
    
    /**
     * Load plugin textdomain
     */
    public function load_plugin_textdomain() {
        // Get plugin language setting (respects mrtr_language_override)
        $plugin_language = mrtr_get_current_language();
        
        // Unload existing translations first
        unload_textdomain('mobile-refuel-table-reservation');
        
        // Load plugin-specific translation file directly
        $mofile = plugin_dir_path(__FILE__) . 'languages/mobile-refuel-table-reservation-' . $plugin_language . '.mo';
        if (file_exists($mofile)) {
            load_textdomain('mobile-refuel-table-reservation', $mofile);
        }
        // Note: WordPress automatically loads plugin translations since version 4.6
    }
    
    /**
     * Get current plugin language
     */
    public static function get_current_language() {
        return mrtr_get_option('mrtr_language', 'de_DE');
    }
    
    /**
     * Lädt Skripte und Stile für das Admin-Backend.
     */
    public function admin_skripte_laden($hook) {
        // Lade Backend-CSS für alle Admin-Seiten des Plugins
        if (strpos($hook, 'db-reservierungen') !== false) {
            wp_enqueue_style(
                'mrtr-backend-style',
                plugin_dir_url(__FILE__) . 'css/backend-style.css',
                array(),
                '1.1.3'
            );
            // CSS für Reservierungen-Liste global laden (für alle db-reservierungen Seiten)
            wp_enqueue_style(
                'mrtr-reservierungen-style',
                plugin_dir_url(__FILE__) . 'css/reservierungen.css',
                array('wp-admin', 'buttons', 'mrtr-backend-style'),
                '1.2.0'
            );
        }
        
        // Dashboard CSS laden
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (isset($_GET['page']) && $_GET['page'] === 'db-reservierungen-dashboard') {
            // Pro-Design: Dashboard-CSS basiert auf dem Backend-Basis-Style (Design-Tokens)
            wp_enqueue_style(
                'mrtr-dashboard-style',
                plugin_dir_url(__FILE__) . 'css/dashboard.css',
                array('mrtr-backend-style'),
                '2.0.2'
            );

            // Dashboard-Script (Bestätigen/Ablehnen live, Ausbuchen, Karten-Navigation)
            wp_enqueue_script(
                'mrtr-dashboard-script',
                plugin_dir_url(__FILE__) . 'js/admin-dashboard.js',
                array('jquery'),
                '2.0.1',
                true
            );

            // Konfiguration + Texte für das Dashboard-Script
            $dashboard_cfg = array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'i18n' => array(
                    'copied' => __('Copied!', 'mobile-refuel-table-reservation'),
                    'confirmRes' => __('Confirm this reservation?', 'mobile-refuel-table-reservation'),
                    'rejectRes' => __('Reject this reservation?', 'mobile-refuel-table-reservation'),
                    'error' => __('An error occurred. Please try again later.', 'mobile-refuel-table-reservation'),
                ),
            );
            wp_add_inline_script('mrtr-dashboard-script', 'var mrtrDashboardCfg = ' . wp_json_encode($dashboard_cfg) . ';', 'before');
        }
        
        // Setup Wizard CSS laden
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (isset($_GET['page']) && $_GET['page'] === 'db-reservierungen-dashboard' && isset($_GET['mrtr_wizard'])) {
            wp_enqueue_style(
                'mrtr-setup-wizard-style',
                plugin_dir_url(__FILE__) . 'css/setup-wizard.css',
                array(),
                '1.0.0'
            );
            
            // Setup-Wizard-Script registrieren und einbinden
            wp_register_script('mrtr-setup-wizard-script', false, array('jquery'), '1.0.0', true);
            wp_enqueue_script('mrtr-setup-wizard-script');
            
            // Inline JavaScript für Setup-Wizard hinzufügen
            $setup_wizard_inline_js = "";
            
            // Reset-Erfolgsmeldung (bedingt, nur wenn reset=success)
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
            if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
                $setup_wizard_inline_js .= "jQuery(document).ready(function($) {
        // Zeige Erfolgsmeldung nach Reset
        $('<div class=\"notice notice-success is-dismissible\" style=\"margin-top: 20px;\"><p>" . esc_js(__('Settings have been reset.', 'mobile-refuel-table-reservation')) . "</p></div>')
            .insertAfter('.mrtr-wizard-header');
        
        // Entferne Reset-Parameter aus URL
        if (window.history && window.history.replaceState) {
            var newUrl = window.location.href.replace(/[?&]reset=success/, '');
            window.history.replaceState({}, '', newUrl);
        }
    });";
            }
            
            // Reset-Button Funktionalität
            $reset_nonce = wp_create_nonce('mrtr_wizard_reset_step_1');
            $reset_url = admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=1&reset_step=1&nonce=' . $reset_nonce);
            $setup_wizard_inline_js .= "jQuery(document).ready(function($) {
    // Reset-Button Funktionalität für Schritt 1
    $('#mrtr-wizard-reset-step1').on('click', function(e) {
        e.preventDefault();
        
        if (confirm('" . esc_js(__('Do you really want to reset all fields in this step?', 'mobile-refuel-table-reservation')) . "')) {
            var resetUrl = '" . esc_js($reset_url) . "';
            window.location.href = resetUrl;
        }
    });
});";
            
            wp_add_inline_script('mrtr-setup-wizard-script', $setup_wizard_inline_js);
        }
        
        // FullCalendar für Kalender-Seite laden
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (isset($_GET['page']) && $_GET['page'] === 'db-reservierungen-kalender') {
            // ajaxurl für JavaScript verfügbar machen (mit Plugin-Präfix)
            wp_localize_script('jquery', 'mrtr_ajaxurl', admin_url('admin-ajax.php'));
            
            // FullCalendar CSS (lokal eingebunden)
            wp_enqueue_style(
                'fullcalendar-css',
                plugin_dir_url(__FILE__) . 'vendor/fullcalendar/main.min.css',
                array(),
                '5.11.5'
            );
            
            // FullCalendar Locale für alle unterstützten Sprachen
            $wp_locale = mrtr_get_current_language();
            $fc_locale = explode('_', $wp_locale)[0];
            
            // Mapping für unterstützte Locales (en ist Standard und benötigt keine separate Locale-Datei)
            $supported_locales = array(
                'de' => 'de',
                'en' => 'en',
                'it' => 'it',
                'es' => 'es',
                'fr' => 'fr',
                'pl' => 'pl',
                'ru' => 'ru',
                'nl' => 'nl'
            );
            
            if (isset($supported_locales[$fc_locale])) {
                $locale_code = $supported_locales[$fc_locale];
                wp_enqueue_script(
                    'fullcalendar-locale-' . $locale_code,
                    plugin_dir_url(__FILE__) . 'vendor/fullcalendar/locales/' . $locale_code . '.js',
                    array('jquery'),
                    '5.11.5',
                    true
                );
            }
            
            // FullCalendar JS (lokal eingebunden, muss nach Locale geladen werden)
            wp_enqueue_script(
                'fullcalendar',
                plugin_dir_url(__FILE__) . 'vendor/fullcalendar/main.min.js',
                array('jquery'),
                '5.11.5',
                true
            );
            
            // Plugin-spezifisches Kalender-CSS
            wp_enqueue_style(
                'mrtr-kalender-style',
                plugin_dir_url(__FILE__) . 'css/kalender.css',
                array('fullcalendar-css'),
                '1.0.0'
            );
            // CSS für Reservierungen-Liste ist bereits im ersten Block geladen
            
            // Kalender-Script registrieren und einbinden
            wp_register_script('mrtr-kalender-script', false, array('jquery', 'fullcalendar'), '1.0.0', true);
            wp_enqueue_script('mrtr-kalender-script');
            
            // Öffnungszeiten an JavaScript übergeben
            $wochentag_zeiten = get_option('mrtr_wochentag_zeiten', array());
            wp_localize_script('mrtr-kalender-script', 'mrtrKalenderData', array(
                'currentLanguage' => mrtr_get_current_language(),
                'openingHours' => $wochentag_zeiten
            ));
            
            // Inline JavaScript für Kalender hinzufügen
            $kalender_inline_js = "jQuery(document).ready(function($) {
    // Locale für FullCalendar konvertieren (de_DE -> de)
    var wpLocale = '" . esc_js(mrtr_get_current_language()) . "';
    var fcLocale = wpLocale.split('_')[0]; // Nimm nur den Sprachcode (de_DE -> de)
    
    // Mapping für unterstützte Locales
    var supportedLocales = {
        'de': 'de',
        'en': 'en',
        'it': 'it',
        'es': 'es',
        'fr': 'fr',
        'pl': 'pl',
        'ru': 'ru',
        'nl': 'nl'
    };
    
    // Verwende das gemappte Locale oder fallback zu 'en'
    var calendarLocale = supportedLocales[fcLocale] || 'en';
    
    // Berechne globale Min/Max Zeiten aus Öffnungszeiten
    function calculateGlobalMinMaxTime() {
        var openingHours = mrtrKalenderData.openingHours || {};
        var minTime = '23:59:00';
        var maxTime = '00:00:00';
        var hasActiveDay = false;
        
        // Wochentag-Mapping für die Keys
        var weekdayKeys = ['montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag', 'sonntag'];
        
        // Iteriere durch alle Wochentage
        for (var i = 0; i < weekdayKeys.length; i++) {
            var dayKey = weekdayKeys[i];
            var dayConfig = openingHours[dayKey];
            
            if (dayConfig && dayConfig.aktiv === '1') {
                hasActiveDay = true;
                var beginn = dayConfig.beginn || '00:00';
                var ende = dayConfig.ende || '23:59';
                
                // Vergleiche Zeiten (Format: HH:MM)
                if (beginn < minTime.substring(0, 5)) {
                    minTime = beginn + ':00';
                }
                
                // Für maxTime: Ende + 1 Stunde
                var endeTeile = ende.split(':');
                var endeStunden = parseInt(endeTeile[0], 10);
                var endeMinuten = parseInt(endeTeile[1], 10);
                
                // Addiere 1 Stunde
                endeStunden += 1;
                if (endeStunden >= 24) {
                    endeStunden = 23;
                    endeMinuten = 59;
                }
                
                var endePlusEins = String(endeStunden).padStart(2, '0') + ':' + String(endeMinuten).padStart(2, '0');
                
                if (endePlusEins > maxTime.substring(0, 5)) {
                    maxTime = endePlusEins + ':00';
                }
            }
        }
        
        // Fallback falls keine aktiven Tage
        if (!hasActiveDay) {
            minTime = '06:00:00';
            maxTime = '22:00:00';
        }
        
        return { min: minTime, max: maxTime };
    }
    
    var globalTimes = calculateGlobalMinMaxTime();
    
    // Responsive View bestimmen
    var isMobile = window.innerWidth <= 782;
    var initialView = isMobile ? 'dayGridMonth' : 'dayGridMonth';
    
    var calendarEl = document.getElementById('calendar');
    
    // Button-Texte aus Übersetzungen
    var buttonText = {
        today: '" . esc_js(__('Today', 'mobile-refuel-table-reservation')) . "',
        month: '" . esc_js(__('Month', 'mobile-refuel-table-reservation')) . "',
        week: '" . esc_js(__('Week', 'mobile-refuel-table-reservation')) . "',
        day: '" . esc_js(__('Day', 'mobile-refuel-table-reservation')) . "'
    };
    
    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: initialView,
        locale: calendarLocale,
        height: 'auto',
        contentHeight: 'auto',
        buttonText: buttonText,
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay'
        },
        // Responsive Einstellungen
        views: {
            dayGridMonth: {
                dayMaxEvents: isMobile ? 2 : 3,
                moreLinkClick: 'popover'
            },
            timeGridWeek: {
                slotMinTime: globalTimes.min,
                slotMaxTime: globalTimes.max,
                allDaySlot: false
            },
            timeGridDay: {
                slotMinTime: globalTimes.min,
                slotMaxTime: globalTimes.max,
                allDaySlot: false
            }
        },
        // Event Popover für mobile
        eventMaxStack: isMobile ? 2 : 3,
        moreLinkClick: 'popover',
        moreLinkContent: function(args) {
            return '+' + args.num + ' ' + (args.num === 1 ? '" . esc_js(__('more', 'mobile-refuel-table-reservation')) . "' : '" . esc_js(__('more', 'mobile-refuel-table-reservation')) . "');
        },
        events: function(info, successCallback, failureCallback) {
            // Debug: Logge die empfangenen Datumswerte
            console.log('MRTR Calendar: Requesting events from', info.startStr, 'to', info.endStr);
            
            // AJAX-Anfrage für Reservierungen
            $.ajax({
                url: mrtr_ajaxurl,
                type: 'POST',
                data: {
                    action: 'mrtr_get_calendar_events',
                    start: info.startStr,
                    end: info.endStr,
                    nonce: '" . esc_js(wp_create_nonce('mrtr_calendar_events_nonce')) . "'
                },
                success: function(response) {
                    if (response && response.success) {
                        // Stelle sicher, dass data ein Array ist
                        var events = Array.isArray(response.data) ? response.data : [];
                        successCallback(events);
                    } else {
                        // Logge den Fehler für Debugging
                        console.error('MRTR Calendar: AJAX response error', response);
                        // Rufe failureCallback mit einem Error-Objekt auf
                        var error = new Error(response && response.data && response.data.message ? response.data.message : 'Error loading reservations');
                        failureCallback(error);
                    }
                },
                error: function(xhr, status, error) {
                    // Logge den Fehler für Debugging
                    console.error('MRTR Calendar: AJAX request failed', {
                        status: status,
                        error: error,
                        response: xhr.responseText
                    });
                    // Rufe failureCallback mit einem Error-Objekt auf
                    var errorObj = new Error('Error loading reservations: ' + (error || status));
                    failureCallback(errorObj);
                }
            });
        },
        datesSet: function(dateInfo) {
            // Dynamische Anpassung der Zeitslots basierend auf der aktuellen Ansicht
            var viewType = dateInfo.view.type;
            
            // Wochenansicht: Zeige globale Min/Max über alle Tage
            if (viewType === 'timeGridWeek') {
                calendar.setOption('slotMinTime', globalTimes.min);
                calendar.setOption('slotMaxTime', globalTimes.max);
            }
            // Tagesansicht: Zeige spezifische Zeiten für diesen Tag
            else if (viewType === 'timeGridDay') {
                var currentDate = dateInfo.view.currentStart;
                var dayOfWeek = currentDate.getDay(); // 0=Sonntag, 1=Montag, ...
                
                // Mapping von JavaScript Day (0-6) zu Plugin Wochentag-Keys
                var weekdayMapping = {
                    0: 'sonntag',
                    1: 'montag',
                    2: 'dienstag',
                    3: 'mittwoch',
                    4: 'donnerstag',
                    5: 'freitag',
                    6: 'samstag'
                };
                
                var dayKey = weekdayMapping[dayOfWeek];
                var openingHours = mrtrKalenderData.openingHours || {};
                var dayConfig = openingHours[dayKey];
                
                // Prüfe ob Tag aktiv ist
                if (dayConfig && dayConfig.aktiv === '1') {
                    var beginn = dayConfig.beginn || '00:00';
                    var ende = dayConfig.ende || '23:59';
                    
                    // Ende + 1 Stunde für bessere Anzeige
                    var endeTeile = ende.split(':');
                    var endeStunden = parseInt(endeTeile[0], 10);
                    var endeMinuten = parseInt(endeTeile[1], 10);
                    
                    endeStunden += 1;
                    if (endeStunden >= 24) {
                        endeStunden = 23;
                        endeMinuten = 59;
                    }
                    
                    var endePlusEins = String(endeStunden).padStart(2, '0') + ':' + String(endeMinuten).padStart(2, '0') + ':00';
                    
                    calendar.setOption('slotMinTime', beginn + ':00');
                    calendar.setOption('slotMaxTime', endePlusEins);
                } else {
                    // Tag geschlossen: Fallback zu globalen Zeiten
                    calendar.setOption('slotMinTime', globalTimes.min);
                    calendar.setOption('slotMaxTime', globalTimes.max);
                }
            }
        },
        eventClick: function(info) {
            // Öffne Modal mit Reservierungsdetails
            info.jsEvent.preventDefault();
            var reservierungId = info.event.id;
            console.log('Event clicked, ID:', reservierungId);
            if (reservierungId) {
                openReservierungModalFromCalendar(reservierungId, info.event);
            } else {
                console.error('Keine Reservierungs-ID gefunden');
            }
        },
        eventDisplay: 'block',
        eventTimeFormat: {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        },
        // Event-Interaktivität aktivieren
        editable: false,
        selectable: false,
        eventStartEditable: false,
        eventDurationEditable: false
    });
    
    calendar.render();
    
    // Responsive Anpassungen beim Resize
    var resizeTimer;
    $(window).on('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
            var newIsMobile = window.innerWidth <= 782;
            if (newIsMobile !== isMobile) {
                isMobile = newIsMobile;
                // View-Anpassung bei Größenänderung
                var currentView = calendar.view.type;
                if (isMobile && (currentView === 'timeGridWeek' || currentView === 'timeGridDay')) {
                    calendar.changeView('dayGridMonth');
                }
                calendar.updateSize();
            } else {
                calendar.updateSize();
            }
        }, 250);
    });

    // Kalender-Abonnement
    var currentToken = null;
    
    $('#mrtr-calendar-subscribe-form').on('submit', function(e) {
        e.preventDefault();
        
        var includePast = $('#include_past').is(':checked') ? 1 : 0;
        var calendarApp = $('#calendar_app').val();
        var nonce = $('#mrtr_calendar_token_nonce').val();
        
        $.ajax({
            url: mrtr_ajaxurl,
            type: 'POST',
            data: {
                action: 'mrtr_generate_calendar_token',
                include_past: includePast,
                calendar_app: calendarApp,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    currentToken = response.data.token;
                    var feedUrl = response.data.url;
                    
                    $('#calendar-url-display').text(feedUrl);
                    $('#calendar-url-result').show();
                    $('#delete-calendar-token').show();
                    
                    // Anweisungen für das gewählte Kalenderprogramm
                    var instructions = '';
                    switch(calendarApp) {
                        case 'google':
                            instructions = '" . esc_js(__('Google Calendar: Click the \"+\" next to \"Other calendars\", select \"Subscribe from URL\" and paste the URL.', 'mobile-refuel-table-reservation')) . "';
                            break;
                        case 'outlook':
                            instructions = '" . esc_js(__('Outlook: Go to Calendar > Add Calendar > Subscribe from the Internet and paste the URL. Note: Outlook automatically updates subscribed calendars approximately once daily. For immediate updates, you can manually refresh the calendar (right-click on the calendar > Refresh).', 'mobile-refuel-table-reservation')) . "';
                            break;
                        case 'thunderbird':
                            instructions = '" . esc_js(__('Thunderbird: Go to Calendar > New Calendar > On the Network and paste the URL.', 'mobile-refuel-table-reservation')) . "';
                            break;
                        case 'apple':
                            instructions = '" . esc_js(__('Apple Calendar: Go to Calendar > Add Subscription and paste the URL.', 'mobile-refuel-table-reservation')) . "';
                            break;
                    }
                    $('#calendar-app-instructions').html('<strong>' + instructions + '</strong>');
                } else {
                    alert(response.data || '" . esc_js(__('Error generating the URL', 'mobile-refuel-table-reservation')) . "');
                }
            },
            error: function() {
                alert('" . esc_js(__('An error occurred', 'mobile-refuel-table-reservation')) . "');
            }
        });
    });

    $('#delete-calendar-token').on('click', function() {
        if (!currentToken) {
            return;
        }
        
        if (!confirm('" . esc_js(__('Do you really want to delete the token? All calendar links created with this token will become invalid.', 'mobile-refuel-table-reservation')) . "')) {
            return;
        }
        
        var nonce = $('#mrtr_calendar_token_nonce').val();
        
        $.ajax({
            url: mrtr_ajaxurl,
            type: 'POST',
            data: {
                action: 'mrtr_delete_calendar_token',
                token: currentToken,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    currentToken = null;
                    $('#calendar-url-result').hide();
                    $('#delete-calendar-token').hide();
                    alert('" . esc_js(__('Token successfully deleted', 'mobile-refuel-table-reservation')) . "');
                } else {
                    alert(response.data || '" . esc_js(__('Error deleting the token', 'mobile-refuel-table-reservation')) . "');
                }
            },
            error: function() {
                alert('" . esc_js(__('An error occurred', 'mobile-refuel-table-reservation')) . "');
            }
        });
    });
    
    // Funktion zum Öffnen des Reservierungs-Modals vom Kalender
    function openReservierungModalFromCalendar(reservierungId, event) {
        console.log('openReservierungModalFromCalendar called with ID:', reservierungId);
        // Lade Reservierungsdaten via AJAX
        $.ajax({
            url: mrtr_ajaxurl,
            type: 'POST',
            data: {
                action: 'mrtr_get_reservierung_details',
                id: reservierungId,
                nonce: '" . esc_js(wp_create_nonce('mrtr_reservierung_details_nonce')) . "'
            },
            success: function(response) {
                console.log('AJAX response:', response);
                if (response && response.success && response.data) {
                    var reservierung = response.data;
                    showReservierungModal(reservierung);
                } else {
                    console.error('AJAX error:', response);
                    alert('" . esc_js(__('Error loading the reservation details.', 'mobile-refuel-table-reservation')) . "');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX request failed:', status, error, xhr.responseText);
                alert('" . esc_js(__('Error loading the reservation details.', 'mobile-refuel-table-reservation')) . "');
            }
        });
    }
    
    // Funktion zum Anzeigen des Reservierungs-Modals
    function showReservierungModal(reservierung) {
        var baseUrl = '" . esc_js(admin_url('admin.php?page=db-reservierungen')) . "';
        
        // Status-Klassen und -Texte
        var statusClass = 'status-ausstehend';
        var statusText = '" . esc_js(__('Pending', 'mobile-refuel-table-reservation')) . "';
        if (reservierung.status === 'BESTÄTIGT') {
            statusClass = 'status-bestätigt';
            statusText = '" . esc_js(__('Confirmed', 'mobile-refuel-table-reservation')) . "';
        } else if (reservierung.status === 'ABGELEHNT') {
            statusClass = 'status-abgelehnt';
            statusText = '" . esc_js(__('Declined', 'mobile-refuel-table-reservation')) . "';
        }
        
        // URLs für Aktionen - Nonces müssen mit der ID generiert werden
        // Da wir die ID erst zur Laufzeit haben, müssen wir die Nonces per AJAX generieren
        var editUrl, bestaetigenUrl, ablehnenUrl, loeschenUrl;
        
        // Nonces per AJAX abrufen (synchron, damit die URLs sofort verfügbar sind)
        $.ajax({
            url: mrtr_ajaxurl,
            type: 'POST',
            async: false, // Synchron, damit die URLs sofort verfügbar sind
            data: {
                action: 'mrtr_get_action_nonces',
                reservierung_id: reservierung.id,
                nonce: '" . esc_js(wp_create_nonce('mrtr_get_action_nonces')) . "'
            },
            success: function(response) {
                if (response.success) {
                    var baseUrl = '" . esc_js(admin_url('admin.php?page=db-reservierungen-kalender')) . "';
                    editUrl = '" . esc_js(admin_url('admin.php?page=db-reservierungen&aktion=bearbeiten')) . "&id=' + reservierung.id + '&nonce=' + response.data.bearbeiten_nonce;
                    bestaetigenUrl = baseUrl + '&aktion=status_aendern&id=' + reservierung.id + '&status=BESTÄTIGT&nonce=' + response.data.status_change_nonce;
                    ablehnenUrl = baseUrl + '&aktion=status_aendern&id=' + reservierung.id + '&status=ABGELEHNT&nonce=' + response.data.status_change_nonce;
                    loeschenUrl = baseUrl + '&aktion=loeschen&id=' + reservierung.id + '&nonce=' + response.data.delete_nonce;
                } else {
                    // Fallback: URLs ohne Nonce (wird dann fehlschlagen, aber besser als nichts)
                    var baseUrl = '" . esc_js(admin_url('admin.php?page=db-reservierungen-kalender')) . "';
                    editUrl = '" . esc_js(admin_url('admin.php?page=db-reservierungen&aktion=bearbeiten')) . "&id=' + reservierung.id;
                    bestaetigenUrl = baseUrl + '&aktion=status_aendern&id=' + reservierung.id + '&status=BESTÄTIGT';
                    ablehnenUrl = baseUrl + '&aktion=status_aendern&id=' + reservierung.id + '&status=ABGELEHNT';
                    loeschenUrl = baseUrl + '&aktion=loeschen&id=' + reservierung.id;
                }
            },
            error: function() {
                // Fallback bei Fehler
                var baseUrl = '" . esc_js(admin_url('admin.php?page=db-reservierungen-kalender')) . "';
                editUrl = '" . esc_js(admin_url('admin.php?page=db-reservierungen&aktion=bearbeiten')) . "&id=' + reservierung.id;
                bestaetigenUrl = baseUrl + '&aktion=status_aendern&id=' + reservierung.id + '&status=BESTÄTIGT';
                ablehnenUrl = baseUrl + '&aktion=status_aendern&id=' + reservierung.id + '&status=ABGELEHNT';
                loeschenUrl = baseUrl + '&aktion=loeschen&id=' + reservierung.id;
            }
        });
        
        var modalContent = '<div class=\"reservierung-details\">';
        modalContent += '<div class=\"details-grid\">';
        
        // Grundinformationen Kachel
        modalContent += '<div class=\"detail-tile\">';
        modalContent += '<div class=\"tile-header\">';
        modalContent += '<span class=\"dashicons dashicons-calendar-alt\"></span>';
        modalContent += '<h3>" . esc_js(__('Basic Information', 'mobile-refuel-table-reservation')) . "</h3>';
        modalContent += '</div>';
        modalContent += '<div class=\"tile-content\">';
        modalContent += '<div class=\"tile-item\"><span class=\"tile-label\">" . esc_js(__('ID:', 'mobile-refuel-table-reservation')) . "</span><span class=\"tile-value\">' + reservierung.id + '</span></div>';
        modalContent += '<div class=\"tile-item\"><span class=\"tile-label\">" . esc_js(__('Name:', 'mobile-refuel-table-reservation')) . "</span><span class=\"tile-value\">' + reservierung.name + '</span></div>';
        modalContent += '<div class=\"tile-item\"><span class=\"tile-label\">" . esc_js(__('Date:', 'mobile-refuel-table-reservation')) . "</span><span class=\"tile-value\">' + reservierung.datum + '</span></div>';
        modalContent += '<div class=\"tile-item\"><span class=\"tile-label\">" . esc_js(__('Time:', 'mobile-refuel-table-reservation')) . "</span><span class=\"tile-value\">' + reservierung.uhrzeit + '</span></div>';
        modalContent += '<div class=\"tile-item\"><span class=\"tile-label\">" . esc_js(__('Guests:', 'mobile-refuel-table-reservation')) . "</span><span class=\"tile-value\">' + reservierung.personen + '</span></div>';
        modalContent += '</div>';
        modalContent += '</div>';
        
        // Nachricht Kachel
        modalContent += '<div class=\"detail-tile\">';
        modalContent += '<div class=\"tile-header\">';
        modalContent += '<span class=\"dashicons dashicons-format-chat\"></span>';
        modalContent += '<h3>" . esc_js(__('Message', 'mobile-refuel-table-reservation')) . "</h3>';
        modalContent += '</div>';
        modalContent += '<div class=\"tile-content\">';
        modalContent += '<div class=\"tile-item tile-full-item\"><span class=\"tile-value\">' + (reservierung.nachricht && reservierung.nachricht !== '-' ? reservierung.nachricht : '" . esc_js(__('None', 'mobile-refuel-table-reservation')) . "') + '</span></div>';
        modalContent += '</div>';
        modalContent += '</div>';
        
        // Kontaktinformationen Kachel
        modalContent += '<div class=\"detail-tile\">';
        modalContent += '<div class=\"tile-header\">';
        modalContent += '<span class=\"dashicons dashicons-email-alt\"></span>';
        modalContent += '<h3>" . esc_js(__('Contact Information', 'mobile-refuel-table-reservation')) . "</h3>';
        modalContent += '</div>';
        modalContent += '<div class=\"tile-content\">';
        modalContent += '<div class=\"tile-item\"><span class=\"tile-label\">" . esc_js(__('Email:', 'mobile-refuel-table-reservation')) . "</span><span class=\"tile-value\"><a href=\"mailto:' + reservierung.email + '\">' + reservierung.email + '</a></span></div>';
        modalContent += '<div class=\"tile-item\"><span class=\"tile-label\">" . esc_js(__('Phone:', 'mobile-refuel-table-reservation')) . "</span><span class=\"tile-value\"><a href=\"tel:' + reservierung.telefon + '\">' + reservierung.telefon + '</a></span></div>';
        modalContent += '</div>';
        modalContent += '</div>';
        
        // Status Kachel
        modalContent += '<div class=\"detail-tile\">';
        modalContent += '<div class=\"tile-header\">';
        modalContent += '<span class=\"dashicons dashicons-flag\"></span>';
        modalContent += '<h3>" . esc_js(__('Status', 'mobile-refuel-table-reservation')) . "</h3>';
        modalContent += '</div>';
        modalContent += '<div class=\"tile-content\">';
        modalContent += '<div class=\"tile-item tile-center\"><span class=\"status-badge ' + statusClass + '\">' + statusText + '</span></div>';
        modalContent += '</div>';
        modalContent += '</div>';
        
        modalContent += '</div>'; // Ende details-grid
        
        // Aktionen Kachel
        modalContent += '<div class=\"detail-tile tile-full tile-actions\">';
        modalContent += '<div class=\"tile-header\">';
        modalContent += '<span class=\"dashicons dashicons-admin-tools\"></span>';
        modalContent += '<h3>" . esc_js(__('Actions', 'mobile-refuel-table-reservation')) . "</h3>';
        modalContent += '</div>';
        modalContent += '<div class=\"tile-content\">';
        modalContent += '<div class=\"modal-actions\">';
        modalContent += '<a href=\"' + bestaetigenUrl + '\" onclick=\"return mrtr_statusAendern(this.href, \\'" . esc_js(__('Really confirm reservation?', 'mobile-refuel-table-reservation')) . "\\')\" class=\"button status-action-button bestätigen-button action-tile-button\"><span class=\"dashicons dashicons-yes\"></span> " . esc_js(__('Confirm', 'mobile-refuel-table-reservation')) . "</a>';
        modalContent += '<a href=\"' + ablehnenUrl + '\" onclick=\"return mrtr_statusAendern(this.href, \\'" . esc_js(__('Really decline reservation?', 'mobile-refuel-table-reservation')) . "\\')\" class=\"button status-action-button ablehnen-button action-tile-button\"><span class=\"dashicons dashicons-no\"></span> " . esc_js(__('Decline', 'mobile-refuel-table-reservation')) . "</a>';
        modalContent += '<a href=\"' + editUrl + '\" class=\"button button-primary action-tile-button\"><span class=\"dashicons dashicons-edit\"></span> " . esc_js(__('Edit', 'mobile-refuel-table-reservation')) . "</a>';
        modalContent += '<a href=\"' + loeschenUrl + '\" onclick=\"return mrtr_loeschenAendern(this.href, \\'" . esc_js(__('Really delete reservation?', 'mobile-refuel-table-reservation')) . "\\')\" class=\"button status-action-button löschen-button action-tile-button\"><span class=\"dashicons dashicons-trash\"></span> " . esc_js(__('Delete', 'mobile-refuel-table-reservation')) . "</a>';
        modalContent += '</div>';
        modalContent += '</div>';
        modalContent += '</div>';
        
        modalContent += '</div>'; // Ende reservierung-details
        
        // Pro Lock Overlay hinzufügen
        modalContent += '<div class=\"mrtr-pro-lock-overlay\">';
        modalContent += '<div class=\"mrtr-pro-lock-info mrtr-pro-lock-overlay-content\">';
        modalContent += '<p>" . esc_js(__('This feature is not available in the free version.', 'mobile-refuel-table-reservation')) . "</p>';
        modalContent += '<a href=\"https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"button button-primary mrtr-pro-unlock-btn\">';
        modalContent += '" . esc_js(__('Unlock with Pro Version', 'mobile-refuel-table-reservation')) . "';
        modalContent += '</a>';
        modalContent += '</div>';
        modalContent += '</div>';
        
        $('#reservierung-details-content').html(modalContent);
        $('#reservierung-details-modal').show();
        console.log('Modal shown');
        
        // Modal schließen - Event-Handler neu binden
        $(document).off('click', '#reservierung-details-modal .close').on('click', '#reservierung-details-modal .close', function() {
            $('#reservierung-details-modal').hide();
        });
        
        $(document).off('click', '#reservierung-details-modal').on('click', '#reservierung-details-modal', function(event) {
            if (event.target.id === 'reservierung-details-modal') {
                $('#reservierung-details-modal').hide();
            }
        });
    }
    
    // Hilfsfunktionen für Statusänderungen
    function mrtr_statusAendern(url, nachricht) {
        if (confirm(nachricht)) {
            fetch(url)
                .then(response => {
                    if (response.ok) {
                        window.location.href = '" . esc_js(admin_url('admin.php?page=db-reservierungen-kalender')) . "';
                    } else {
                        alert('" . esc_js(__('Error changing status', 'mobile-refuel-table-reservation')) . "');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('" . esc_js(__('An error occurred', 'mobile-refuel-table-reservation')) . "');
                });
        }
        return false;
    }
    
    function mrtr_loeschenAendern(url, nachricht) {
        if (confirm(nachricht)) {
            fetch(url)
                .then(response => {
                    if (response.ok) {
                        window.location.href = '" . esc_js(admin_url('admin.php?page=db-reservierungen-kalender')) . "';
                    } else {
                        alert('" . esc_js(__('Error deleting', 'mobile-refuel-table-reservation')) . "');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('" . esc_js(__('An error occurred', 'mobile-refuel-table-reservation')) . "');
                });
        }
        return false;
    }
});";
            wp_add_inline_script('mrtr-kalender-script', $kalender_inline_js);
        }
        
        // Styles und Scripts für Reservierungen-Liste
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (isset($_GET['page']) && $_GET['page'] === 'db-reservierungen' && (!isset($_GET['aktion']) || $_GET['aktion'] !== 'bearbeiten')) {
            wp_register_script('mrtr-reservierungen-liste-script', plugin_dir_url(__FILE__) . 'js/reservierungen-liste.js', array('jquery'), '1.1.0', true);
            wp_enqueue_script('mrtr-reservierungen-liste-script');
            
            // Inline Scripts hinzufügen
            $inline_js_part1 = "function mrtr_statusAendern(url, nachricht) {
    if (confirm(nachricht)) {
        fetch(url)
            .then(response => {
                if (response.ok) window.location.reload();
                else alert('" . esc_js(__('Error changing status', 'mobile-refuel-table-reservation')) . "');
            })
            .catch(error => {
                console.error('Error:', error);
                alert('" . esc_js(__('An error occurred', 'mobile-refuel-table-reservation')) . "');
            });
    }
    return false;
}

function mrtr_loeschenAendern(url, nachricht) {
    if (confirm(nachricht)) {
        fetch(url)
            .then(response => {
                if (response.ok) window.location.reload();
                else alert('" . esc_js(__('Error deleting', 'mobile-refuel-table-reservation')) . "');
            })
            .catch(error => {
                console.error('Error:', error);
                alert('" . esc_js(__('An error occurred', 'mobile-refuel-table-reservation')) . "');
            });
    }
    return false;
}";
            
            $inline_js_part2 = "jQuery(document).ready(function($) {
    $('.nachricht-senden-btn').click(function() {
        var email = $(this).data('email');
        var name = $(this).data('name');
        $('#empfaenger-email').val(email);
        $('#empfaenger-name').text(name);
        $('#nachrichten-modal').show();
    });
    $('.close').click(function() { $('#nachrichten-modal').hide(); });
    $(window).click(function(event) { if (event.target.id === 'nachrichten-modal') { $('#nachrichten-modal').hide(); } });
    $('#nachrichten-form').submit(function(e) {
        e.preventDefault();
        var formData = $(this).serialize();
        $.ajax({
            url: mrtr_ajaxurl, type: 'POST',
            data: { action: 'mrtr_sende_nachricht_an_gast', form_data: formData, _ajax_nonce: $('#nachricht_nonce').val() },
            beforeSend: function() { $('#nachrichten-form button').prop('disabled', true).text('" . esc_js(__('Sending...', 'mobile-refuel-table-reservation')) . "'); },
            success: function(response) {
                if (response.success) {
                    alert('" . esc_js(__('Message was sent successfully!', 'mobile-refuel-table-reservation')) . "');
                    $('#nachrichten-modal').hide();
                    $('#nachrichten-form')[0].reset();
                } else { alert('" . esc_js(__('Error:', 'mobile-refuel-table-reservation')) . " ' + response.data); }
            },
            error: function() { alert('" . esc_js(__('An error occurred. Please try again.', 'mobile-refuel-table-reservation')) . "'); },
            complete: function() { $('#nachrichten-form button').prop('disabled', false).text('" . esc_js(__('Send Message', 'mobile-refuel-table-reservation')) . "'); }
        });
    });
});";
            wp_add_inline_script('mrtr-reservierungen-liste-script', $inline_js_part1, 'before');
            wp_add_inline_script('mrtr-reservierungen-liste-script', $inline_js_part2);
        }
        
        // Scripts für die Bearbeitungsseite laden (wenn aktion=bearbeiten in der URL ist)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameters for page routing only, not form data
        if (isset($_GET['page']) && $_GET['page'] === 'db-reservierungen' && 
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameters for page routing only, not form data
            isset($_GET['aktion']) && $_GET['aktion'] === 'bearbeiten') {
            wp_enqueue_script('jquery-ui-datepicker');
            wp_enqueue_style(
                'mrtr-reservierung-bearbeiten-style',
                plugin_dir_url(__FILE__) . 'css/reservierung-bearbeiten.css',
                array(),
                '1.0'
            );
            // Dynamische CSS-Variablen als Inline-Style hinzufügen
            $dynamic_css_edit = "
                :root {
                    --reservierung-container-bg: " . esc_html(get_option('mrtr_container_background', '#e3e3e3')) . ";
                    --reservierung-text-color: " . esc_html(get_option('mrtr_text_color', '#000000')) . ";
                    --reservierung-button-color: " . esc_html(get_option('mrtr_button_color', '#2271b1')) . ";
                    --reservierung-button-hover: " . esc_html(get_option('mrtr_button_hover', '#135e96')) . ";
                    --reservierung-input-text-color: #000000;
                    --reservierung-active-color: " . esc_html(get_option('mrtr_button_color', '#2271b1')) . ";
                }
            ";
            wp_add_inline_style('mrtr-reservierung-bearbeiten-style', $dynamic_css_edit);
        }
    }

    /**
     * Verarbeitet die CSV-Export-Aktion.
     */
    public function handle_csv_export_action() {
        if (isset($_GET['page']) && $_GET['page'] === 'db-reservierungen' &&
            isset($_GET['action']) && $_GET['action'] === 'export_csv') {

            if (isset($_GET['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'export_reservierungen_csv_nonce')) {

                $filter_for_export = isset($_GET['filter']) ? sanitize_text_field(wp_unslash($_GET['filter'])) : 'alle';

                $valid_orders = ['id', 'name', 'datum', 'uhrzeit', 'personen', 'status', 'erstellungsdatum'];
                $order_for_export = isset($_GET['order']) && in_array($_GET['order'], $valid_orders) ? sanitize_key($_GET['order']) : 'datum';

                $direction_for_export = isset($_GET['direction']) && strtoupper(sanitize_key($_GET['direction'])) === 'DESC' ? 'DESC' : 'ASC';

                $mrtr_now_ts     = current_time('timestamp');
                $mrtr_heute_sql  = current_time('Y-m-d');
                $mrtr_woche_ende = wp_date('Y-m-d', strtotime('sunday this week', $mrtr_now_ts));

                $filter_condition_for_export = '1=1';
                switch ($filter_for_export) {
                    case 'heute':
                        $filter_condition_for_export = "datum = '{$mrtr_heute_sql}' AND status NOT IN ('STORNIERT', 'ABGELEHNT')";
                        break;
                    case 'woche':
                        $filter_condition_for_export = "datum > '{$mrtr_heute_sql}' AND datum <= '{$mrtr_woche_ende}' AND status NOT IN ('STORNIERT', 'ABGELEHNT')";
                        break;
                    case 'naechste_woche':
                        $filter_condition_for_export = "datum > '{$mrtr_woche_ende}' AND status NOT IN ('STORNIERT', 'ABGELEHNT')";
                        break;
                    case 'vergangene':
                        $filter_condition_for_export = "(datum < CURDATE()) OR (datum = CURDATE() AND uhrzeit < CURTIME())";
                        break;
                    case 'ausstehend':
                        $filter_condition_for_export = "status = 'AUSSTEHEND'";
                        break;
                    case 'storniert':
                        $filter_condition_for_export = "status IN ('STORNIERT', 'ABGELEHNT')";
                        break;
                }

                $this->export_reservierungen_csv($filter_condition_for_export, $order_for_export, $direction_for_export);
                exit;

            } else {
                wp_die(
                    esc_html__('Security check for export failed. The nonce is invalid or missing.', 'mobile-refuel-table-reservation'),
                    esc_html__('Error', 'mobile-refuel-table-reservation'),
                    ['response' => 403, 'back_link' => true]
                );
            }
        }
    }

    /**
     * Prüft und führt Datenbank-Migrationen aus.
     * Wird bei jedem Seitenaufruf ausgeführt, um sicherzustellen, dass die Datenbankstruktur aktuell ist.
     */
    public function pruefe_datenbank_migration() {
        global $wpdb;
        $tabellen_name = $wpdb->prefix . 'reservierungen';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table check, table name is safe
        if ($wpdb->get_var("SHOW TABLES LIKE '$tabellen_name'") == $tabellen_name) {
            // Migration: Prüfe ob personen-Spalte existiert, falls nicht hinzufügen
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table migration, table name is safe
            $columns = $wpdb->get_col("DESCRIBE $tabellen_name");
            if (!in_array('personen', $columns, true)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table migration, table name is safe
                $wpdb->query("ALTER TABLE $tabellen_name ADD personen int(3) NOT NULL DEFAULT 1 AFTER uhrzeit");
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for migration
                error_log('MRTR: personen-Spalte zur Datenbank hinzugefügt');
            }
        }
    }

    /**
     * Wird bei der Plugin-Aktivierung ausgeführt.
     */
    public static function plugin_aktivieren_static() {
        global $wpdb;
        $tabellen_name = $wpdb->prefix . 'reservierungen';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table check during activation, table name is safe (derived from $wpdb->prefix)
        if ($wpdb->get_var("SHOW TABLES LIKE '$tabellen_name'") != $tabellen_name) {
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE $tabellen_name (
                id mediumint(9) NOT NULL AUTO_INCREMENT,
                erstellungsdatum datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
                name varchar(100) NOT NULL,
                email varchar(100) NOT NULL,
                telefon varchar(20) NOT NULL,
                datum date NOT NULL,
                uhrzeit time NOT NULL,
                personen int(3) NOT NULL,
                nachricht text,
                status varchar(20) DEFAULT 'AUSSTEHEND' NOT NULL,
                PRIMARY KEY  (id)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        } else {
            // Migration: Prüfe ob personen-Spalte existiert, falls nicht hinzufügen
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table migration, table name is safe
            $columns = $wpdb->get_col("DESCRIBE $tabellen_name");
            if (!in_array('personen', $columns, true)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table migration, table name is safe
                $wpdb->query("ALTER TABLE $tabellen_name ADD personen int(3) NOT NULL DEFAULT 1 AFTER uhrzeit");
            }
        }

    }

    /**
     * Ändert die Absender-E-Mail-Adresse für Plugin-E-Mails (DMARC-konform).
     */
    public function aendere_mail_absender_email($email) {
        if (!mrtr_is_sending_plugin_mail()) {
            return $email;
        }
        $explicit_sender = trim((string) get_option('mrtr_absender_email', ''));
        if ($explicit_sender !== '' && is_email($explicit_sender)) {
            return $explicit_sender;
        }
        $default_map = mrtr_get_default_settings_map();
        $absender = trim((string) mrtr_get_option('mrtr_benachrichtigungs_email', $default_map['mrtr_benachrichtigungs_email']));
        if ($absender !== '' && is_email($absender) && !mrtr_is_freemail_domain($absender) && mrtr_mail_domains_match($absender)) {
            return $absender;
        }
        return $email;
    }

    /**
     * Ändert den Absendernamen für Plugin-E-Mails.
     */
    public function aendere_mail_absender_name($name) {
        if (!mrtr_is_sending_plugin_mail()) {
            return $name;
        }
        $default_map = mrtr_get_default_settings_map();
        $absender_name = wp_specialchars_decode(trim((string) mrtr_get_option('mrtr_restaurant_name', $default_map['mrtr_restaurant_name'])), ENT_QUOTES);
        $absender_name = trim(str_replace(array("\r", "\n"), ' ', $absender_name));
        return ($absender_name !== '') ? $absender_name : $name;
    }

    /**
     * Lädt Skripte und Stile für das Frontend.
     */
 public function skripte_laden() {
        wp_enqueue_script('jquery-ui-datepicker');
        // WordPress includes jQuery UI styles, no need to enqueue external CSS
        // Formular-Script hinzufügen
        wp_enqueue_script('mrtr-formular-script', plugin_dir_url(__FILE__) . 'js/formular.js', array('jquery', 'jquery-ui-datepicker'), '1.0.0', true);
        wp_enqueue_style('reservierungen-style', plugin_dir_url(__FILE__) . 'css/reservierungen.css', array(), '1.1.1');
        wp_enqueue_style('formular-style', plugin_dir_url(__FILE__) . 'css/formular-style.css', array(), '1.0.0');

        $default_map = mrtr_get_default_settings_map();
        $bg_color = mrtr_get_option('mrtr_container_background', $default_map['mrtr_container_background']);
        $text_color_val = mrtr_get_option('mrtr_text_color', $default_map['mrtr_text_color']);
        $button_color_val = mrtr_get_option('mrtr_button_color', $default_map['mrtr_button_color']);
        $tile_bg_color = mrtr_get_option('mrtr_tile_background', $default_map['mrtr_tile_background']);
        $button_hover_color_val = mrtr_adjust_brightness($button_color_val, -20);
        $border_radius_val = mrtr_get_option('mrtr_border_radius', $default_map['mrtr_border_radius']);

        $custom_css = "
            :root {
                --reservierung-container-bg: " . esc_html($bg_color) . ";
                --reservierung-text-color: " . esc_html($text_color_val) . ";
                --reservierung-button-color: " . esc_html($button_color_val) . ";
                --reservierung-button-hover: " . esc_html($button_hover_color_val) . ";
                --reservierung-active-color: " . esc_html($button_color_val) . ";
                --reservierung-tile-bg: " . esc_html($tile_bg_color) . ";
                --reservierung-input-text-color: #000000;
                --reservierung-border-radius: " . intval($border_radius_val) . "px;
            }
        ";
        wp_add_inline_style('formular-style', $custom_css);

        // Übersetzungsstrings für JavaScript
        $translations = array(
            'pleaseSelectDateAndPeople' => __('Please select date and number of guests first', 'mobile-refuel-table-reservation'),
            'loadingTimes' => __('Loading times...', 'mobile-refuel-table-reservation'),
            'noTimesAvailable' => __('No available times', 'mobile-refuel-table-reservation'),
            'pleaseSelectDate' => __('Please select a date.', 'mobile-refuel-table-reservation'),
            'pleaseSelectPeople' => __('Please select the number of guests.', 'mobile-refuel-table-reservation'),
            'pleaseSelectTime' => __('Please select a time.', 'mobile-refuel-table-reservation'),
            'pleaseFillAllFields' => __('Please fill in all required fields (name, email, phone).', 'mobile-refuel-table-reservation'),
            'invalidEmail' => __('Please enter a valid email address.', 'mobile-refuel-table-reservation'),
            'invalidPhone' => __('Please enter a valid phone number.', 'mobile-refuel-table-reservation'),
            'pleaseFillAllSteps' => __('Please complete all steps and required fields correctly.', 'mobile-refuel-table-reservation'),
            'sending' => __('Sending...', 'mobile-refuel-table-reservation'),
            'reservationSent' => __('Reservation successful!', 'mobile-refuel-table-reservation'),
            'errorOccurred' => __('An error occurred.', 'mobile-refuel-table-reservation'),
            'errorOccurredTryLater' => __('An error occurred. Please try again later.', 'mobile-refuel-table-reservation'),
            'submitReservation' => __('Submit Reservation', 'mobile-refuel-table-reservation'),
            'noMessage' => __('None', 'mobile-refuel-table-reservation'),
            'selectedDate' => __('Selected date:', 'mobile-refuel-table-reservation'),
            'date' => __('Date:', 'mobile-refuel-table-reservation'),
            'time' => __('Time:', 'mobile-refuel-table-reservation'),
            'people' => __('Guests:', 'mobile-refuel-table-reservation'),
            'name' => __('Name:', 'mobile-refuel-table-reservation'),
            'email' => __('Email:', 'mobile-refuel-table-reservation'),
            'phone' => __('Phone:', 'mobile-refuel-table-reservation'),
            'comment' => __('Remark:', 'mobile-refuel-table-reservation'),
            'notAvailable' => __('Not available', 'mobile-refuel-table-reservation'),
            'available' => __('Available', 'mobile-refuel-table-reservation'),
            'selectDate' => __('Select a date', 'mobile-refuel-table-reservation'),
            'errorLoading' => __('Error loading', 'mobile-refuel-table-reservation'),
            'error' => __('Error', 'mobile-refuel-table-reservation'),
        );
        
        // Datepicker-Übersetzungen basierend auf der aktuellen Plugin-Sprache
        $current_lang = mrtr_get_current_language();
        $month_names = mrtr_get_datepicker_month_names($current_lang);
        $day_names = mrtr_get_datepicker_day_names($current_lang);
        
        // Lokalisierte Daten für beide Scripts vorbereiten
        $localized_data = array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mrtr_nonce'),
            'times_nonce' => wp_create_nonce('get_available_times_nonce'),
            'wochentagZeiten' => mrtr_get_option('mrtr_wochentag_zeiten', $default_map['mrtr_wochentag_zeiten']),
            // Stellen Sie sicher, dass diese Zeile aktiv ist und die Daten im YYYY-MM-DD Format enthält
            'ausgeschlosseneTage' => array_filter(array_map('trim', explode("\n", str_replace("\r", "", mrtr_get_option('mrtr_ausgeschlossene_tage', ''))))),
            'verweildauer' => mrtr_get_option('mrtr_verweildauer', $default_map['mrtr_verweildauer']),
            'max_personen' => mrtr_get_option('mrtr_max_personen', $default_map['mrtr_max_personen']),
            'translations' => $translations,
            'currentLanguage' => $current_lang,
            'datepickerTranslations' => array(
                'monthNames' => $month_names['full'],
                'monthNamesShort' => $month_names['short'],
                'dayNames' => $day_names['full'],
                'dayNamesShort' => $day_names['short'],
                'dayNamesMin' => $day_names['min']
            ),
        );
        
        // Lokalisierte Daten für formular-script verfügbar machen
        wp_localize_script('mrtr-formular-script', 'mrtr_ajax', $localized_data);
    }

    /**
     * Zeigt das Reservierungsformular an.
     */
    public function reservierungsformular_anzeigen($atts) {
        ob_start();
        // $default_map = mrtr_get_default_settings_map(); // Wird nicht direkt hier benötigt
        // $wochentag_zeiten = mrtr_get_option('mrtr_wochentag_zeiten', $default_map['mrtr_wochentag_zeiten']); // Nicht direkt hier benötigt
        // $ausgeschlossene_tage_array = ... // Nicht direkt hier benötigt

        $formular_pfad = plugin_dir_path(__FILE__) . 'templates/formular.php';
        if (file_exists($formular_pfad)) {
            include $formular_pfad;
        } else {
            return "Fehler: Formular-Template nicht gefunden.";
        }
        return ob_get_clean();
    }

    /**
     * Sendet eine manuelle Nachricht an einen Gast.
     */
    public function sende_nachricht_an_gast() {
         if (!isset($_POST['form_data'])) { wp_send_json_error('Ungültige Anfrage'); exit; }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- form_data wird in parse_str() verarbeitet und dann validiert
        parse_str(wp_unslash($_POST['form_data']), $form_data);
        // Anpassung hier: Nonce vor der Überprüfung bereinigen.
        if (!isset($form_data['nachricht_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($form_data['nachricht_nonce'])), 'sende_nachricht_action')) {
            wp_send_json_error('Security check failed.'); exit;
        }
        $email = isset($form_data['email']) ? sanitize_email($form_data['email']) : '';
        $betreff = isset($form_data['betreff']) ? sanitize_text_field($form_data['betreff']) : '';
        $nachricht_text = isset($form_data['nachricht']) ? sanitize_textarea_field($form_data['nachricht']) : '';
        if (empty($email) || empty($betreff) || empty($nachricht_text)) { wp_send_json_error('Please fill in all fields'); exit; }
        $restaurant_name = mrtr_get_option('mrtr_restaurant_name', get_bloginfo('name'));
        $html_body = mrtr_build_guest_html_email($betreff, $nachricht_text, $restaurant_name, 'nachricht');
        $headers = array('Content-Type: text/html; charset=UTF-8');
        $reply_to = mrtr_format_reply_to_header(mrtr_get_restaurant_reply_to_email(), $restaurant_name);
        if ($reply_to !== '') {
            $headers[] = $reply_to;
        }
        $versendet = mrtr_send_plugin_mail($email, $betreff, $html_body, $headers, array(), $nachricht_text);
        if ($versendet) wp_send_json_success('Nachricht wurde erfolgreich versendet');
        else wp_send_json_error('E-Mail konnte nicht versendet werden');
        exit;
    }

    /**
     * Gibt Email-Templates für eine bestimmte Sprache per AJAX zurück.
     */
    public function get_email_templates_ajax() {
        // Sicherheitsüberprüfung: Nur für eingeloggte Administratoren
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Keine Berechtigung');
            exit;
        }

        // Nonce-Überprüfung
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'mrtr_email_templates_nonce')) {
            wp_send_json_error('Security check failed');
            exit;
        }

        // Sprache aus POST-Daten holen
        $language = isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : 'en_US';
        $valid_languages = array('de_DE', 'en_US', 'it_IT', 'es_ES', 'fr_FR', 'pl_PL', 'en_GB', 'ru_RU', 'nl_NL');
        if (!in_array($language, $valid_languages, true)) {
            $language = 'en_US';
        }

        // Alle Email-Templates für die angegebene Sprache laden
        // Die Standardwerte werden als Fallback verwendet, aber mrtr_get_email_template() verwendet
        // automatisch die sprachspezifischen Standardwerte aus mrtr_get_email_template_defaults()
        $templates = array(
            'email_bestaetigungs_betreff' => mrtr_get_email_template(
                'mrtr_email_bestaetigungs_betreff',
                '', // Fallback wird nicht benötigt, da sprachspezifische Standardwerte vorhanden sind
                $language
            ),
            'email_bestaetigungs_nachricht' => mrtr_get_email_template(
                'mrtr_email_bestaetigungs_nachricht',
                '', // Fallback wird nicht benötigt
                $language
            ),
            'email_bestaetigt_betreff' => mrtr_get_email_template(
                'mrtr_email_bestaetigt_betreff',
                '', // Fallback wird nicht benötigt
                $language
            ),
            'email_bestaetigt_nachricht' => mrtr_get_email_template(
                'mrtr_email_bestaetigt_nachricht',
                '', // Fallback wird nicht benötigt
                $language
            ),
            'email_abgelehnt_betreff' => mrtr_get_email_template(
                'mrtr_email_abgelehnt_betreff',
                '', // Fallback wird nicht benötigt
                $language
            ),
            'email_abgelehnt_nachricht' => mrtr_get_email_template(
                'mrtr_email_abgelehnt_nachricht',
                '', // Fallback wird nicht benötigt
                $language
            )
        );

        wp_send_json_success($templates);
        exit;
    }

    /**
     * Speichert eine neue Reservierung.
     */
    public function mrtr_speichern() {
        // Anpassung hier: Nonce vor der Überprüfung bereinigen.
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'mrtr_nonce')) {
            wp_send_json_error('Security check failed'); exit;
        }
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $telefon = isset($_POST['telefon']) ? sanitize_text_field(wp_unslash($_POST['telefon'])) : '';
        $datum_input = isset($_POST['datum']) ? sanitize_text_field(wp_unslash($_POST['datum'])) : '';
        $uhrzeit_input = isset($_POST['uhrzeit']) ? sanitize_text_field(wp_unslash($_POST['uhrzeit'])) : '';
        $personen = isset($_POST['personen']) ? intval(wp_unslash($_POST['personen'])) : 0;
        $nachricht_text = isset($_POST['nachricht']) ? sanitize_textarea_field(wp_unslash($_POST['nachricht'])) : '';

        if (empty($name) || empty($email) || empty($datum_input) || empty($uhrzeit_input) || $personen < 1) {
            wp_send_json_error('Please fill in all required fields.'); exit;
        }
        $datum_obj = DateTime::createFromFormat('d.m.Y', $datum_input);
        if ($datum_obj === false) { wp_send_json_error('Invalid date format. Please use MM/DD/YYYY.'); exit; }
        $datum_mysql = $datum_obj->format('Y-m-d');

        // Konvertiere Zeit von 12h-Format (falls vorhanden) zu 24h-Format
        $uhrzeit_input_24h = mrtr_parse_time_12h($uhrzeit_input);
        $uhrzeit_obj = DateTime::createFromFormat('H:i', $uhrzeit_input_24h);
        if($uhrzeit_obj === false){ wp_send_json_error('Invalid time format (HH:MM expected).'); exit; }
        $uhrzeit_mysql = $uhrzeit_obj->format('H:i:s');

        global $wpdb;
        $tabellen_name = $wpdb->prefix . 'reservierungen';
        
        // Sicherstellen, dass die personen-Spalte existiert (Migration bei Bedarf)
        $this->pruefe_datenbank_migration();
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-specific table
        $erfolg = $wpdb->insert( $tabellen_name,
            ['name'=>$name, 'email'=>$email, 'telefon'=>$telefon, 'datum'=>$datum_mysql, 'uhrzeit'=>$uhrzeit_mysql, 'personen'=>$personen, 'nachricht'=>$nachricht_text, 'status'=>'AUSSTEHEND'],
            ['%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );

        if ($erfolg === false) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Error logging for debugging
            error_log('MRTR DB Error beim Speichern: ' . $wpdb->last_error);
            wp_send_json_error('Fehler beim Speichern der Reservierung: ' . $wpdb->last_error); exit;
        }

        if ($erfolg) {
            $default_map = mrtr_get_default_settings_map();
            $restaurant_name = mrtr_get_option('mrtr_restaurant_name', $default_map['mrtr_restaurant_name']);
            $admin_email_ziel = mrtr_get_option('mrtr_benachrichtigungs_email', $default_map['mrtr_benachrichtigungs_email']);

            // translators: %1$s: Guest name, %2$s: Restaurant name
            $betreff_admin = sprintf(__('New reservation request from %1$s for %2$s', 'mobile-refuel-table-reservation'), $name, $restaurant_name);

            $admin_rows = [
                [ 'label' => __('Restaurant', 'mobile-refuel-table-reservation'), 'value' => $restaurant_name ],
                [ 'label' => __('Name', 'mobile-refuel-table-reservation'), 'value' => $name ],
                [ 'label' => __('E-Mail', 'mobile-refuel-table-reservation'), 'value' => $email ],
                [ 'label' => __('Phone', 'mobile-refuel-table-reservation'), 'value' => $telefon ],
                [ 'label' => __('Date', 'mobile-refuel-table-reservation'), 'value' => $datum_input ],
                [ 'label' => __('Time', 'mobile-refuel-table-reservation'), 'value' => $uhrzeit_input ],
                [ 'label' => __('Guests', 'mobile-refuel-table-reservation'), 'value' => (string) $personen ],
            ];
            if ( ! empty( $nachricht_text ) ) {
                $admin_rows[] = [ 'label' => __('Message', 'mobile-refuel-table-reservation'), 'value' => $nachricht_text ];
            }
            $admin_title_text = __('There is a new reservation request', 'mobile-refuel-table-reservation');
            $nachricht_admin_body = mrtr_build_admin_html_email(
                $admin_title_text,
                $restaurant_name,
                $admin_rows
            );
            $admin_plain_body = mrtr_build_admin_plain_email(
                $admin_title_text,
                $restaurant_name,
                $admin_rows
            );

            $admin_headers = array(
                'Content-Type: text/html; charset=UTF-8',
                'Auto-Submitted: auto-generated',
            );
            $admin_reply_to = mrtr_format_reply_to_header($email, $name);
            if ($admin_reply_to !== '') {
                $admin_headers[] = $admin_reply_to;
            }

            mrtr_send_plugin_mail($admin_email_ziel, $betreff_admin, $nachricht_admin_body, $admin_headers, array(), $admin_plain_body);

            // Verwende leere Strings als Fallback, da mrtr_get_email_template() automatisch sprachspezifische Standardwerte verwendet
            $current_language_for_email = mrtr_get_current_language();
            // Formatiere Datum und Zeit für E-Mail basierend auf Sprache
            $datum_formatted = mrtr_format_date($datum_mysql, $current_language_for_email);
            $uhrzeit_formatted = mrtr_format_time($uhrzeit_input, $current_language_for_email);
            $gast_daten = ['name' => $name, 'email' => $email, 'phone' => $telefon, 'telefon' => $telefon, 'date' => $datum_formatted, 'datum' => $datum_formatted, 'time' => $uhrzeit_formatted, 'uhrzeit' => $uhrzeit_formatted, 'persons' => $personen, 'personen' => $personen, 'message' => $nachricht_text, 'nachricht' => $nachricht_text, 'restaurant_name' => $restaurant_name];
            $gast_betreff = $this->ersetze_platzhalter(mrtr_get_email_template('mrtr_email_bestaetigungs_betreff', '', $current_language_for_email), $gast_daten);
            $gast_nachricht_body = $this->ersetze_platzhalter(mrtr_get_email_template('mrtr_email_bestaetigungs_nachricht', '', $current_language_for_email), $gast_daten);
            $gast_html_body = mrtr_build_guest_html_email($gast_betreff, $gast_nachricht_body, $restaurant_name, 'bestaetigungs');
            $gast_email_headers = ['Content-Type: text/html; charset=UTF-8', 'Auto-Submitted: auto-generated'];
            $gast_reply_to = mrtr_format_reply_to_header(mrtr_get_restaurant_reply_to_email(), $restaurant_name);
            if ($gast_reply_to !== '') {
                $gast_email_headers[] = $gast_reply_to;
            }
            mrtr_send_plugin_mail($email, $gast_betreff, $gast_html_body, $gast_email_headers, array(), $gast_nachricht_body);

            wp_send_json_success(__('Your reservation has been successfully submitted and a confirmation has been sent to your email address.', 'mobile-refuel-table-reservation'));
        } else {
            wp_send_json_error(__('There was a problem saving your reservation. Please try again later.', 'mobile-refuel-table-reservation'));
        }
        exit;
    }

    /**
     * Ruft verfügbare Zeiten für ein bestimmtes Datum ab.
     * Berücksichtigt jetzt spezielle Tagesöffnungszeiten.
     */
    public function get_available_times() {
        // Anpassung hier: Nonce vor der Überprüfung bereinigen.
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'get_available_times_nonce')) {
            wp_send_json_error('Security check failed'); exit;
        }
        $datum_input = isset($_POST['datum']) ? sanitize_text_field(wp_unslash($_POST['datum'])) : '';
        $personen_anfrage = isset($_POST['personen']) ? intval($_POST['personen']) : 1;
        $exclude_reservierung_id = isset($_POST['exclude_reservierung_id']) ? intval($_POST['exclude_reservierung_id']) : 0;
        if (empty($datum_input)) { wp_send_json_error('No date provided'); exit; }

        // Unterstütze verschiedene Datumsformate: d.m.Y (europäische Schreibweise) und m/d/Y (US-Format)
        // Versuche verschiedene Formate
        $datum_obj = false;
        $current_language_for_date = mrtr_get_current_language();
        
        // Format 1: d.m.Y oder dd.mm.yyyy (europäische Schreibweise - bevorzugt)
        $datum_obj = DateTime::createFromFormat('d.m.Y', $datum_input);
        
        // Format 2: d.m.y oder dd.mm.yy (europäische Schreibweise mit 2-stelligem Jahr)
        if ($datum_obj === false) {
            $datum_obj = DateTime::createFromFormat('d.m.y', $datum_input);
        }
        
        // Format 3: m/d/Y oder mm/dd/yyyy (US-Format)
        if ($datum_obj === false && $current_language_for_date === 'en_US_AMPM') {
            $datum_obj = DateTime::createFromFormat('m/d/Y', $datum_input);
        }
        
        // Format 4: m/d/y oder mm/dd/yy (US-Format mit 2-stelligem Jahr)
        if ($datum_obj === false && $current_language_for_date === 'en_US_AMPM') {
            $datum_obj = DateTime::createFromFormat('m/d/y', $datum_input);
        }
        
        // Format 5: d-m-y oder dd-mm-yy (Fallback für alte Formate)
        if ($datum_obj === false) {
            $datum_obj = DateTime::createFromFormat('d-m-y', $datum_input);
        }
        
        // Format 6: d-m-Y oder dd-mm-yyyy (Fallback für alte Formate)
        if ($datum_obj === false) {
            $datum_obj = DateTime::createFromFormat('d-m-Y', $datum_input);
        }
        
        // Format 5: Flexibler Versuch mit strtotime (für verschiedene Formate)
        if ($datum_obj === false) {
            // Ersetze Punkte durch Bindestriche für strtotime
            $normalized_date = str_replace('.', '-', $datum_input);
            $timestamp = strtotime($normalized_date);
            if ($timestamp !== false) {
                $datum_obj = new DateTime();
                $datum_obj->setTimestamp($timestamp);
            }
        }
        
        if ($datum_obj === false) { 
            wp_send_json_error('Ungültiges Datumsformat: ' . esc_html($datum_input)); 
            exit; 
        }
        $mysql_datum = $datum_obj->format('Y-m-d');

        $default_map = mrtr_get_default_settings_map();
        $spezielle_tage_konfiguration = mrtr_get_option('mrtr_spezielle_tage_konfiguration', $default_map['mrtr_spezielle_tage_konfiguration']);

        // Standard Wochentag-Konfiguration
        $wochentag_php = strtolower($datum_obj->format('l'));
        $wochentag_key_map = ['monday'=>'montag', 'tuesday'=>'dienstag', 'wednesday'=>'mittwoch', 'thursday'=>'donnerstag', 'friday'=>'freitag', 'saturday'=>'samstag', 'sunday'=>'sonntag'];
        $wochentag_key = $wochentag_key_map[$wochentag_php] ?? 'montag';
        $wochentag_zeiten_cfg = mrtr_get_option('mrtr_wochentag_zeiten', $default_map['mrtr_wochentag_zeiten']);
        $tag_cfg_standard = $wochentag_zeiten_cfg[$wochentag_key] ?? $default_map['mrtr_wochentag_zeiten']['montag'];

        $beginn_zeit_final_str = $tag_cfg_standard['beginn'];
        $ende_zeit_final_str = $tag_cfg_standard['ende'];
        $tag_aktiv_final = ($tag_cfg_standard['aktiv'] === '1');

        // Prüfe spezielle Tageskonfiguration
        if (isset($spezielle_tage_konfiguration[$mysql_datum])) {
            $spezieller_tag_cfg = $spezielle_tage_konfiguration[$mysql_datum];
            if ($spezieller_tag_cfg['status'] === 'geschlossen') {
                wp_send_json_success('<option value="">-- ' . __('Closed on this day (Special)', 'mobile-refuel-table-reservation') . ' --</option>');
                exit;
            } elseif ($spezieller_tag_cfg['status'] === 'speziell' && !empty($spezieller_tag_cfg['beginn']) && !empty($spezieller_tag_cfg['ende'])) {
                $beginn_zeit_final_str = $spezieller_tag_cfg['beginn'];
                $ende_zeit_final_str = $spezieller_tag_cfg['ende'];
                $tag_aktiv_final = true; // Überschreibt Wochentag-Aktivität
            }
        }

        if (!$tag_aktiv_final) {
            wp_send_json_success('<option value="">-- ' . __('Closed on this day', 'mobile-refuel-table-reservation') . ' --</option>');
            exit;
        }

        global $wpdb;
        $table_reservierungen = $wpdb->prefix . 'reservierungen';
        $intervall_cfg = intval(mrtr_get_option('mrtr_intervall', $default_map['mrtr_intervall']));

        $options_html_out = '';
        $slot_gefunden = false;
        $start_ts_slot = strtotime($mysql_datum . ' ' . $beginn_zeit_final_str);
        $ende_ts_restaurant = strtotime($mysql_datum . ' ' . $ende_zeit_final_str);
        $intervall_sek = $intervall_cfg * 60;
        $mindestvorlauf_sek = intval(get_option('mrtr_mindestvorlauf_stunden', 0)) * 3600;
        $jetzt_ts_server = current_time('timestamp', true);
        
        // Hole aktuelle Sprache für Zeitformatierung
        $current_language = mrtr_get_current_language();

        for ($current_slot_start_ts = $start_ts_slot; $current_slot_start_ts < $ende_ts_restaurant; $current_slot_start_ts += $intervall_sek) {
            if ($jetzt_ts_server + $mindestvorlauf_sek > $current_slot_start_ts) continue;

            // Wert immer im 24h-Format für DB (value-Attribut)
            $slot_uhrzeit_value = gmdate('H:i', $current_slot_start_ts);
            // Anzeige basierend auf Sprache formatieren
            $slot_uhrzeit_display = mrtr_format_time($slot_uhrzeit_value, $current_language);

            // Alle Zeiten sind verfügbar (keine "Fully booked"-Prüfung mehr)
            $options_html_out .= '<option value="' . esc_attr($slot_uhrzeit_value) . '">' . esc_html($slot_uhrzeit_display) . '</option>';
            $slot_gefunden = true;
        }

        if (!$slot_gefunden) {
            $options_html_out = '<option value="">-- ' . __('No times available', 'mobile-refuel-table-reservation') . ' --</option>';
        } else {
            $options_html_out = '<option value="">-- ' . __('Select time', 'mobile-refuel-table-reservation') . ' --</option>' . $options_html_out;
        }
        wp_send_json_success($options_html_out);
        exit;
    }

    /**
     * Erstellt das Admin-Menü.
     */
    public function admin_menu_erstellen() {
         add_menu_page(__('Reservations','mobile-refuel-table-reservation'), __('Reservations','mobile-refuel-table-reservation'), 'manage_options', 'db-reservierungen-dashboard', [$this,'dashboard_seite_anzeigen'], 'dashicons-calendar-alt', 30);
        // Dashboard als erste Unterseite (wird als Hauptseite angezeigt)
        add_submenu_page('db-reservierungen-dashboard', __('Dashboard','mobile-refuel-table-reservation'), __('Dashboard','mobile-refuel-table-reservation'), 'manage_options', 'db-reservierungen-dashboard', [$this,'dashboard_seite_anzeigen']);
        add_submenu_page('db-reservierungen-dashboard', __('Reservations','mobile-refuel-table-reservation'), __('Reservations','mobile-refuel-table-reservation'), 'manage_options', 'db-reservierungen', [$this,'admin_seite_anzeigen']);
        add_submenu_page('db-reservierungen-dashboard', __('New Reservation','mobile-refuel-table-reservation'), __('New Reservation','mobile-refuel-table-reservation'), 'manage_options', 'db-reservierungen-neu', [$this,'neue_reservierung_seite']);
        add_submenu_page('db-reservierungen-dashboard', __('Calendar','mobile-refuel-table-reservation'), __('Calendar','mobile-refuel-table-reservation'), 'manage_options', 'db-reservierungen-kalender', [$this,'kalender_seite_anzeigen']);
        add_submenu_page('db-reservierungen-dashboard', __('Settings','mobile-refuel-table-reservation'), __('Settings','mobile-refuel-table-reservation'), 'manage_options', 'db-reservierungen-einstellungen', [$this,'einstellungen_seite_anzeigen_wrapper']);
        
        // Kalender-Aktionen behandeln (muss vor Output sein)
        add_action('admin_init', array($this, 'handle_kalender_status_aendern'), 1);
    }

    /**
     * Zeigt die Dashboard-Seite an.
     */
    public function dashboard_seite_anzeigen() {
        // Prüfe ob Wizard angezeigt werden soll
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (isset($_GET['mrtr_wizard'])) {
            $wizard_pfad = plugin_dir_path(__FILE__) . 'admin/setup-wizard.php';
            if (file_exists($wizard_pfad)) {
                include $wizard_pfad;
                return;
            }
        }

        // Dashboard anzeigen (Wizard-Hinweis wird in dashboard.php angezeigt, wenn nötig)
        $dashboard_pfad = plugin_dir_path(__FILE__) . 'admin/dashboard.php';
        if (file_exists($dashboard_pfad)) {
            include $dashboard_pfad;
        } else {
            echo '<div class="notice notice-error"><p>' . esc_html__('Dashboard file not found.', 'mobile-refuel-table-reservation') . '</p></div>';
        }
    }

    /**
     * Verarbeitet Reset-Requests vom Setup-Wizard.
     */
    public function handle_setup_wizard_reset() {
        // Nur auf der Wizard-Seite ausführen
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (!isset($_GET['page']) || $_GET['page'] !== 'db-reservierungen-dashboard' || !isset($_GET['mrtr_wizard'])) {
            return;
        }
        
        // Prüfe ob Reset-Request
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for action routing only
        if (!isset($_GET['reset_step']) || !isset($_GET['nonce'])) {
            return;
        }
        
        $step = intval($_GET['reset_step']);
        $nonce = sanitize_text_field(wp_unslash($_GET['nonce']));
        
        if (!wp_verify_nonce($nonce, 'mrtr_wizard_reset_step_' . $step)) {
            wp_die(esc_html__('Security check failed.', 'mobile-refuel-table-reservation'));
            return;
        }
        
        if ($step === 1) {
            // Schritt 1 zurücksetzen: Grunddaten
            update_option('mrtr_restaurant_name', get_bloginfo('name'));
            update_option('mrtr_benachrichtigungs_email', '');
            update_option('mrtr_email_benachrichtigungen', '1');
            
            wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=1&reset=success'));
            exit;
        }
    }
    
    /**
     * Verarbeitet kompletten Reset des Setup-Wizards (von Einstellungsseite).
     */
    public function handle_setup_wizard_complete_reset() {
        // Prüfe ob Reset-Request von Einstellungsseite
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for action routing only
        if (!isset($_GET['mrtr_wizard_reset']) || !isset($_GET['nonce'])) {
            return;
        }
        
        // Prüfe ob auf Dashboard oder Einstellungsseite
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        $current_page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if ($current_page !== 'db-reservierungen-dashboard' && $current_page !== 'db-reservierungen-einstellungen') {
            return;
        }
        
        $nonce = sanitize_text_field(wp_unslash($_GET['nonce']));
        
        if (!wp_verify_nonce($nonce, 'mrtr_wizard_reset')) {
            wp_die(esc_html__('Security check failed.', 'mobile-refuel-table-reservation'));
            return;
        }
        
        // Lösche den Wizard-Completed-Transient
        delete_transient('mrtr_setup_wizard_completed');

        // Willkommens-Hinweis wieder anzeigen (Wegklicken zurücksetzen)
        delete_user_meta(get_current_user_id(), 'mrtr_wizard_notice_dismissed');

        // Weiterleitung zum Wizard
        wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=1'));
        exit;
    }

    /**
     * AJAX: Willkommens-Hinweis des Einrichtungsassistenten dauerhaft pro Benutzer weggespeichert.
     */
    public function ajax_dismiss_wizard_notice() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'forbidden'), 403);
        }
        check_ajax_referer('mrtr_dismiss_wizard_notice', 'nonce');
        update_user_meta(get_current_user_id(), 'mrtr_wizard_notice_dismissed', '1');
        wp_send_json_success();
    }
    
    /**
     * Verarbeitet Setup-Wizard Formular-Submits (vor Output).
     */
    public function handle_setup_wizard_submit() {
        // Nur auf der Wizard-Seite ausführen
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (!isset($_GET['page']) || $_GET['page'] !== 'db-reservierungen-dashboard' || !isset($_GET['mrtr_wizard'])) {
            return;
        }
        
        // Prüfe ob Formular abgeschickt wurde
        if (!isset($_POST['mrtr_wizard_submit']) || !isset($_POST['wizard_step'])) {
            return;
        }
        
        $step = intval($_POST['wizard_step']);
        check_admin_referer('mrtr_wizard_step_' . $step);
        
        if ($step === 1) {
            // Schritt 1: Restaurant-Name und E-Mail
            if (isset($_POST['restaurant_name'])) {
                update_option('mrtr_restaurant_name', sanitize_text_field(wp_unslash($_POST['restaurant_name'])));
            }
            if (isset($_POST['benachrichtigungs_email'])) {
                $email = sanitize_email(wp_unslash($_POST['benachrichtigungs_email']));
                if (!empty($email)) {
                    update_option('mrtr_benachrichtigungs_email', $email);
                } else {
                    update_option('mrtr_benachrichtigungs_email', '');
                }
            }
            if (isset($_POST['email_benachrichtigungen'])) {
                update_option('mrtr_email_benachrichtigungen', '1');
            } else {
                update_option('mrtr_email_benachrichtigungen', '0');
            }
            wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=2'));
            exit;
        } elseif ($step === 2) {
            // Schritt 2: Öffnungszeiten (mindestens ein Tag)
            $wochentag_zeiten = get_option('mrtr_wochentag_zeiten', []);
            $wochentage_keys = ['montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag', 'sonntag'];
            
            $at_least_one_day = false;
            foreach ($wochentage_keys as $tag_key) {
                $aktiv = isset($_POST['mrtr_' . $tag_key . '_aktiv']) ? '1' : '0';
                $beginn = isset($_POST['mrtr_' . $tag_key . '_beginn']) ? sanitize_text_field(wp_unslash($_POST['mrtr_' . $tag_key . '_beginn'])) : '11:00';
                $ende = isset($_POST['mrtr_' . $tag_key . '_ende']) ? sanitize_text_field(wp_unslash($_POST['mrtr_' . $tag_key . '_ende'])) : '22:00';
                
                if ($aktiv === '1') {
                    $at_least_one_day = true;
                }
                
                $wochentag_zeiten[$tag_key] = [
                    'aktiv' => $aktiv,
                    'beginn' => $beginn,
                    'ende' => $ende
                ];
            }
            
            if ($at_least_one_day) {
                update_option('mrtr_wochentag_zeiten', $wochentag_zeiten);
                wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=3'));
                exit;
            } else {
                wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=2&error=no_day'));
                exit;
            }
        } elseif ($step === 3) {
            // Schritt 3: Sprache
            if (isset($_POST['mrtr_language'])) {
                $language = sanitize_text_field(wp_unslash($_POST['mrtr_language']));
                $valid_languages = ['de_DE', 'en_US', 'en_US_AMPM', 'it_IT', 'es_ES', 'fr_FR', 'pl_PL', 'en_GB', 'ru_RU', 'nl_NL'];
                if (in_array($language, $valid_languages, true)) {
                    update_option('mrtr_language', $language);
                    wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=4'));
                    exit;
                }
            }
        } elseif ($step === 4) {
            // Schritt 4: Abschluss
            set_transient('mrtr_setup_wizard_completed', true, YEAR_IN_SECONDS);
            wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard&wizard_completed=1'));
            exit;
        }
    }

    /**
     * Wrapper für die Anzeige der Einstellungsseite.
     */
    public function einstellungen_seite_anzeigen_wrapper() {
        $einstellungen_pfad = plugin_dir_path(__FILE__) . 'admin/einstellungen.php';
        if (file_exists($einstellungen_pfad)) include $einstellungen_pfad;
        else wp_die('Einstellungsdatei nicht gefunden.');
    }

    /**
     * Behandelt Status-Änderungen vom Kalender, bevor Output generiert wird.
     * Wird in admin_init mit hoher Priorität aufgerufen.
     */
    public function handle_kalender_status_aendern() {
        // Nur auf der Kalender-Seite ausführen
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for page routing only
        if (!isset($_GET['page']) || $_GET['page'] !== 'db-reservierungen-kalender') {
            return;
        }
        
        $aktion = isset($_GET['aktion']) ? sanitize_key($_GET['aktion']) : '';
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;

        if ($aktion === 'status_aendern' && $id > 0 && isset($_GET['status'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verification in conditional
            if (isset($_GET['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'status_change_'.$id)) {
                // Status ändern mit expliziter Weiterleitung zum Kalender
                global $wpdb;
                $tabellen_name = $wpdb->prefix . 'reservierungen';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table, table name is safe (derived from $wpdb->prefix), $id is sanitized
                $alter_status_db_val = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$tabellen_name} WHERE id = %d", $id));
                $neuer_status_val = sanitize_text_field(wp_unslash($_GET['status']));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table, table name is safe (derived from $wpdb->prefix)
                $wpdb->update($tabellen_name, ['status' => $neuer_status_val], ['id' => $id], ['%s'], ['%d']);
                
                if ($alter_status_db_val !== $neuer_status_val && mrtr_get_option('mrtr_email_benachrichtigungen', '1') === '1') {
                    // Output-Buffering verwenden, um sicherzustellen, dass keine Ausgabe vor den Headers passiert
                    ob_start();
                    $this->benachrichtige_gast_ueber_statusaenderung($id, $neuer_status_val);
                    ob_end_clean();
                }
                $nachricht_key_val = 'aktualisiert';
                if ($neuer_status_val === 'BESTÄTIGT') $nachricht_key_val = 'bestaetigt';
                if ($neuer_status_val === 'ABGELEHNT') $nachricht_key_val = 'abgelehnt';
                
                $redirect_url = admin_url('admin.php?page=db-reservierungen-kalender&nachricht=' . $nachricht_key_val);
                
                wp_safe_redirect($redirect_url);
                exit;
            }
        }

        if ($aktion === 'loeschen' && $id > 0) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verification in conditional
            if (isset($_GET['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'delete_'.$id)) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table
                $wpdb->delete($wpdb->prefix . 'reservierungen', ['id' => $id], ['%d']);
                wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-kalender&nachricht=geloescht'));
                exit;
            }
        }
    }

    /**
     * Zeigt die Kalender-Seite an.
     */
    public function kalender_seite_anzeigen() {
        // Aktionen werden bereits in handle_kalender_status_aendern() behandelt
        // Diese Funktion zeigt nur noch den Kalender an
        $kalender_pfad = plugin_dir_path(__FILE__) . 'admin/kalender.php';
        if (file_exists($kalender_pfad)) {
            include $kalender_pfad;
        } else {
            wp_die(esc_html__('Calendar file not found.', 'mobile-refuel-table-reservation'));
        }
    }

    /**
     * Zeigt die Haupt-Adminseite für Reservierungen an.
     */
    public function admin_seite_anzeigen() {
        $aktion = isset($_GET['aktion']) ? sanitize_key($_GET['aktion']) : '';
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;

        if ($aktion === 'bearbeiten' && $id > 0) {
            $bearbeiten_pfad = plugin_dir_path(__FILE__) . 'admin/reservierung-bearbeiten.php';
            if (file_exists($bearbeiten_pfad)) {
                 include $bearbeiten_pfad;
            } else {
                 echo '<div class="notice notice-error"><p>' . esc_html__( 'Edit file not found.', 'mobile-refuel-table-reservation' ) . '</p></div>';
                 $liste_pfad_fallback = plugin_dir_path(__FILE__) . 'admin/reservierungen-liste.php';
                 if (file_exists($liste_pfad_fallback)) {
                    include $liste_pfad_fallback;
                 }
            }
            return;
        }

        if ($aktion === 'loeschen' && $id > 0) {
            if (isset($_GET['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'delete_'.$id)) {
                 $this->reservierung_loeschen($id);
            } else {
                wp_die(esc_html__('Security check failed.', 'mobile-refuel-table-reservation'));
            }
        }

        if ($aktion === 'status_aendern' && $id > 0 && isset($_GET['status'])) {
            if (isset($_GET['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'status_change_'.$id)) {
                $this->status_aendern($id, sanitize_text_field(wp_unslash($_GET['status'])));
            } else {
                wp_die(esc_html__('Security check failed.', 'mobile-refuel-table-reservation'));
            }
        }

        $liste_pfad = plugin_dir_path(__FILE__) . 'admin/reservierungen-liste.php';
        if (file_exists($liste_pfad)) {
            include $liste_pfad;
        } else {
            echo '<div class="notice notice-error"><p>Listendatei nicht gefunden.</p></div>';
        }
    }


    /**
     * Zeigt die Seite zum Erstellen einer neuen Reservierung im Adminbereich an.
     */
    public function neue_reservierung_seite() {
        $pfad = plugin_dir_path(__FILE__) . 'admin/neue-reservierung.php';
        if (file_exists($pfad)) include $pfad; else echo '<div class="notice notice-error"><p>Datei für neue Reservierung nicht gefunden.</p></div>';
    }

    /**
     * Löscht eine Reservierung.
     */
    public function reservierung_loeschen($id) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table
        $wpdb->delete($wpdb->prefix . 'reservierungen', ['id' => $id], ['%d']);
        wp_safe_redirect(admin_url('admin.php?page=db-reservierungen&nachricht=geloescht')); exit;
    }

    /**
     * Ändert den Status einer Reservierung.
     */
    public function status_aendern($id, $neuer_status_val) {
        global $wpdb; $tabellen_name = $wpdb->prefix . 'reservierungen';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table, table name is safe (derived from $wpdb->prefix), $id is sanitized
        $alter_status_db_val = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$tabellen_name} WHERE id = %d", $id));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table
        $wpdb->update($tabellen_name, ['status' => $neuer_status_val], ['id' => $id], ['%s'], ['%d']);
        if ($alter_status_db_val !== $neuer_status_val && mrtr_get_option('mrtr_email_benachrichtigungen', '1') === '1') {
            $this->benachrichtige_gast_ueber_statusaenderung($id, $neuer_status_val);
        }
        $nachricht_key_val = 'aktualisiert';
        if ($neuer_status_val === 'BESTÄTIGT') $nachricht_key_val = 'bestaetigt';
        if ($neuer_status_val === 'ABGELEHNT') $nachricht_key_val = 'abgelehnt';
        wp_safe_redirect(admin_url('admin.php?page=db-reservierungen&nachricht=' . $nachricht_key_val)); exit;
    }

    /**
     * Ruft alle Reservierungen ab, optional gefiltert und sortiert.
     */
    public function alle_reservierungen_holen($limit = 20, $offset = 0, $order_by = 'datum', $direction = 'ASC', $filter_condition = '1=1') {
        global $wpdb; $table_name = $wpdb->prefix . 'reservierungen';
        $valid_cols = ['id', 'name', 'email', 'telefon', 'datum', 'uhrzeit', 'personen', 'status', 'erstellungsdatum'];
        $order_by_safe = in_array($order_by, $valid_cols) ? $order_by : 'datum';
        $direction_safe = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

        // Prepare SQL query with safe table name and validated filter condition
        // Note: $table_name is safe (from $wpdb->prefix), $filter_condition should be validated by caller
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // Table name and filter condition are validated/sanitized before use
        $sql = "SELECT * FROM `{$table_name}` WHERE {$filter_condition} ORDER BY `{$order_by_safe}` {$direction_safe}";
        if ($limit !== PHP_INT_MAX) {
            $sql .= $wpdb->prepare(" LIMIT %d OFFSET %d", $limit, $offset);
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table with dynamic filter, filter condition is validated
        $results = $wpdb->get_results($sql);
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
        if ($wpdb->last_error) error_log('MRTR DB Error in alle_reservierungen_holen: ' . $wpdb->last_error);
        return $results ?: [];
    }

    /**
     * Benachrichtigt einen Gast über eine Statusänderung seiner Reservierung.
     */
    public function benachrichtige_gast_ueber_statusaenderung($reservierungs_id_val, $neuer_status_val) {
        global $wpdb; $tabellen_name = $wpdb->prefix . 'reservierungen';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table, table name is safe (derived from $wpdb->prefix), $reservierungs_id_val is sanitized
        $reservierung = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tabellen_name} WHERE id = %d", $reservierungs_id_val));
        if (!$reservierung) return false;

        $default_map = mrtr_get_default_settings_map();
        $restaurant_name_opt_val = mrtr_get_option('mrtr_restaurant_name', $default_map['mrtr_restaurant_name']);
        $datum_obj_val = new DateTime($reservierung->datum);

        $current_language_for_email = mrtr_get_current_language();
        $datum_formatted = mrtr_format_date($reservierung->datum, $current_language_for_email);
        $uhrzeit_formatted = mrtr_format_time($reservierung->uhrzeit, $current_language_for_email);
        $daten_fuer_platzhalter_val = [
            'name' => $reservierung->name, 
            'email' => $reservierung->email, 
            'date' => $datum_formatted, 'datum' => $datum_formatted,
            'time' => $uhrzeit_formatted, 'uhrzeit' => $uhrzeit_formatted,
            'persons' => $reservierung->personen, 'personen' => $reservierung->personen,
            'status' => $neuer_status_val, 
            'restaurant_name' => $restaurant_name_opt_val
        ];

        $betreff_tpl_key = ''; $nachricht_tpl_key = ''; $html_template_key = '';
        if ($neuer_status_val === 'BESTÄTIGT') { $betreff_tpl_key = 'mrtr_email_bestaetigt_betreff'; $nachricht_tpl_key = 'mrtr_email_bestaetigt_nachricht'; $html_template_key = 'bestaetigt'; }
        elseif ($neuer_status_val === 'ABGELEHNT') { $betreff_tpl_key = 'mrtr_email_abgelehnt_betreff'; $nachricht_tpl_key = 'mrtr_email_abgelehnt_nachricht'; $html_template_key = 'abgelehnt'; }
        else { return false; }

        // Verwende leere Strings als Fallback, da mrtr_get_email_template() automatisch sprachspezifische Standardwerte verwendet
        $betreff_tpl_val = mrtr_get_email_template($betreff_tpl_key, '', $current_language_for_email);
        $nachricht_tpl_val = mrtr_get_email_template($nachricht_tpl_key, '', $current_language_for_email);

        $betreff_final = $this->ersetze_platzhalter($betreff_tpl_val, $daten_fuer_platzhalter_val);
        $nachricht_final = $this->ersetze_platzhalter($nachricht_tpl_val, $daten_fuer_platzhalter_val);

        $html_body = mrtr_build_guest_html_email($betreff_final, $nachricht_final, $restaurant_name_opt_val, $html_template_key);
        $html_headers = ['Content-Type: text/html; charset=UTF-8', 'Auto-Submitted: auto-generated'];
        $reply_to = mrtr_format_reply_to_header(mrtr_get_restaurant_reply_to_email(), $restaurant_name_opt_val);
        if ($reply_to !== '') {
            $html_headers[] = $reply_to;
        }

        return mrtr_send_plugin_mail($daten_fuer_platzhalter_val['email'], $betreff_final, $html_body, $html_headers, array(), $nachricht_final);
    }

    /**
     * Ersetzt Platzhalter in E-Mail-Vorlagen.
     * Unterstützt sowohl deutsche als auch englische Platzhalter für Rückwärtskompatibilität.
     */
    private function ersetze_platzhalter($text_val, $daten_val) {
        // Mapping von deutschen zu englischen Platzhaltern
        $placeholder_mapping = [
            'name' => 'name',
            'email' => 'email',
            'telefon' => 'phone',
            'datum' => 'date',
            'uhrzeit' => 'time',
            'personen' => 'persons',
            'nachricht' => 'message',
            'restaurant_name' => 'restaurant_name',
            'personen_text' => 'persons_text'
        ];
        
        foreach ($daten_val as $key_val => $value_val) {
            // Englische Platzhalter (neue Standard)
            $english_key = isset($placeholder_mapping[$key_val]) ? $placeholder_mapping[$key_val] : $key_val;
            $text_val = str_replace('{' . $english_key . '}', $value_val, $text_val);
            
            // Deutsche Platzhalter (für Rückwärtskompatibilität)
            $text_val = str_replace('{' . $key_val . '}', $value_val, $text_val);
            
            // Spezifische Behandlung für {persons_text} / {personen_text}
            if ($key_val === 'personen' && is_numeric($value_val)) {
                // translators: %d: Number of people
                $personen_text_val = sprintf(_n('%d person', '%d people', $value_val, 'mobile-refuel-table-reservation'), $value_val);
                $text_val = str_replace('{persons_text}', $personen_text_val, $text_val);
                $text_val = str_replace('{personen_text}', $personen_text_val, $text_val);
            }
        }
        return $text_val;
    }

    /**
     * Zählt Reservierungen basierend auf einer Filterbedingung.
     */
    public function reservierungen_zaehlen($filter_condition_val = '1=1') {
        global $wpdb; $table_name_val = $wpdb->prefix . 'reservierungen';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-specific table with dynamic filter, table name is safe (derived from $wpdb->prefix), filter condition is validated
        $count_val = $wpdb->get_var("SELECT COUNT(*) FROM $table_name_val WHERE $filter_condition_val");
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
        if ($wpdb->last_error) error_log('MRTR DB Error in reservierungen_zaehlen: ' . $wpdb->last_error);
        return intval($count_val);
    }

    public function debug_table_info() { return []; } // Platzhalter, falls benötigt
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table
    public function reservierung_holen($id_val) { global $wpdb; return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}reservierungen WHERE id = %d", $id_val)); }

    /**
     * Exportiert Reservierungen als CSV-Datei.
     */
    public function export_reservierungen_csv($filter_condition = '1=1', $order_by = 'datum', $direction = 'ASC') {
        $reservierungen = $this->alle_reservierungen_holen(PHP_INT_MAX, 0, $order_by, $direction, $filter_condition);
        $filename = "reservierungen_" . gmdate('Y-m-d_H-i-s') . ".csv";

        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        if ($output === false) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging for development
            error_log('MRTR: Konnte php://output Stream für CSV Export nicht öffnen.');
            echo esc_html__('Error creating the CSV file. Please try again or contact support.', 'mobile-refuel-table-reservation');
            exit;
        }

        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM für UTF-8

        $header_row = array(
            __('ID', 'mobile-refuel-table-reservation'),
            __('Created Date', 'mobile-refuel-table-reservation'),
            __('Name', 'mobile-refuel-table-reservation'),
            __('Email', 'mobile-refuel-table-reservation'),
            __('Phone', 'mobile-refuel-table-reservation'),
            __('Date', 'mobile-refuel-table-reservation'),
            __('Time', 'mobile-refuel-table-reservation'),
            __('Guests', 'mobile-refuel-table-reservation'),
            __('Message', 'mobile-refuel-table-reservation'),
            __('Status', 'mobile-refuel-table-reservation')
        );
        fputcsv($output, $header_row, ';');

        if (!empty($reservierungen)) {
            foreach ($reservierungen as $reservierung) {
                $row = array(
                    $reservierung->id,
                    $reservierung->erstellungsdatum,
                    $reservierung->name,
                    $reservierung->email,
                    $reservierung->telefon,
                    date_i18n(get_option('date_format', 'd.m.Y'), strtotime($reservierung->datum)),
                    date_i18n(get_option('time_format', 'H:i'), strtotime($reservierung->uhrzeit)),
                    $reservierung->personen,
                    $reservierung->nachricht,
                    $reservierung->status
                );
                fputcsv($output, $row, ';');
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- fclose() is required for php://output stream used in CSV export
        fclose($output);
        exit;
    }

    /**
     * AJAX-Handler für FullCalendar Events.
     * Gibt Reservierungen mit Status "AUSSTEHEND" oder "BESTÄTIGT" im angegebenen Datumsbereich zurück.
     */
    public function get_calendar_events_ajax() {
        // Nonce-Verification
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird im JavaScript übergeben
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'mrtr_calendar_events_nonce')) {
            wp_send_json_error(['message' => esc_html__('Invalid request.', 'mobile-refuel-table-reservation')]);
            return;
        }

        // Parameter aus POST-Daten holen
        $start = isset($_POST['start']) ? sanitize_text_field(wp_unslash($_POST['start'])) : '';
        $end = isset($_POST['end']) ? sanitize_text_field(wp_unslash($_POST['end'])) : '';

        if (empty($start) || empty($end)) {
            wp_send_json_error(['message' => esc_html__('Invalid date parameters.', 'mobile-refuel-table-reservation')]);
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'reservierungen';

        // Datum validieren und formatieren
        // FullCalendar sendet ISO 8601 Format (z.B. "2024-01-01T00:00:00" oder "2024-01-01")
        $start_date = null;
        $end_date = null;
        
        // Entferne Zeitzone-Informationen falls vorhanden
        $start_clean = preg_replace('/[+-]\d{2}:\d{2}$/', '', $start);
        $end_clean = preg_replace('/[+-]\d{2}:\d{2}$/', '', $end);
        
        // Versuche verschiedene Formate für Start-Datum
        $formats = [
            'Y-m-d\TH:i:s',      // 2024-01-01T00:00:00
            'Y-m-d\TH:i',        // 2024-01-01T00:00
            'Y-m-d',             // 2024-01-01
            DateTime::ISO8601,    // ISO 8601 Standard
            DateTime::ATOM        // Atom Format
        ];
        
        foreach ($formats as $format) {
            $start_date = DateTime::createFromFormat($format, $start_clean);
            if ($start_date !== false) {
                break;
            }
        }
        
        // Falls alle Formate fehlgeschlagen sind, versuche strtotime als Fallback
        if ($start_date === false) {
            $timestamp = strtotime($start_clean);
            if ($timestamp !== false) {
                $start_date = new DateTime();
                $start_date->setTimestamp($timestamp);
            }
        }
        
        // Gleiches für End-Datum
        foreach ($formats as $format) {
            $end_date = DateTime::createFromFormat($format, $end_clean);
            if ($end_date !== false) {
                break;
            }
        }
        
        if ($end_date === false) {
            $timestamp = strtotime($end_clean);
            if ($timestamp !== false) {
                $end_date = new DateTime();
                $end_date->setTimestamp($timestamp);
            }
        }

        if ($start_date === false || $end_date === false) {
            wp_send_json_error(['message' => esc_html__('Invalid date format.', 'mobile-refuel-table-reservation')]);
            return;
        }

        $start_mysql = $start_date->format('Y-m-d');
        $end_mysql = $end_date->format('Y-m-d');

        // Reservierungen mit Status "AUSSTEHEND" oder "BESTÄTIGT" im Datumsbereich abrufen
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table, table name is safe (derived from $wpdb->prefix), status values are fixed constants
        $table_name_escaped = esc_sql($table_name);
        $query = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is escaped with esc_sql(), cannot use placeholders for table names
            'SELECT * FROM ' . $table_name_escaped . " WHERE status IN ('AUSSTEHEND', 'BESTÄTIGT') AND datum BETWEEN %s AND %s ORDER BY datum ASC, uhrzeit ASC",
            $start_mysql,
            $end_mysql
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Query is prepared above, plugin-specific table
        $reservierungen = $wpdb->get_results($query);

        if ($wpdb->last_error) {
            wp_send_json_error(['message' => esc_html__('Error retrieving reservations.', 'mobile-refuel-table-reservation')]);
            return;
        }

        // Konvertierung zu FullCalendar Event-Format
        $events = [];
        foreach ($reservierungen as $reservierung) {
            // Uhrzeit formatieren (HH:MM:SS -> HH:MM)
            $uhrzeit_formatiert = substr($reservierung->uhrzeit, 0, 5);
            
            // Event-Farbe basierend auf Status
            $event_color = ($reservierung->status === 'BESTÄTIGT') ? '#46b450' : '#ffb900';
            
            // Personen-Text
            $personen_text = $reservierung->personen . ' ' . _n('person', 'Guests', $reservierung->personen, 'mobile-refuel-table-reservation');
            
            // Event-Titel
            $event_title = $reservierung->name . ' (' . $personen_text . ')';
            
            // FullCalendar Event-Format
            // Stelle sicher, dass die Uhrzeit im korrekten Format ist (HH:MM:SS)
            $uhrzeit_full = $reservierung->uhrzeit;
            if (strlen($uhrzeit_full) === 5) {
                $uhrzeit_full .= ':00'; // Füge Sekunden hinzu falls fehlend
            }
            
            // Erstelle ISO 8601 Datum/Zeit String
            $start_datetime = $reservierung->datum . 'T' . $uhrzeit_full;
            
            $events[] = [
                'id' => (string) $reservierung->id,
                'title' => $event_title,
                'start' => $start_datetime,
                'color' => $event_color,
                'extendedProps' => [
                    'personen' => (int) $reservierung->personen,
                    'uhrzeit' => $uhrzeit_formatiert,
                    'status' => $reservierung->status,
                    'name' => $reservierung->name,
                    'email' => $reservierung->email,
                    'telefon' => $reservierung->telefon
                ]
            ];
        }

        wp_send_json_success($events);
    }

    /**
     * Gibt Details einer einzelnen Reservierung zurück (für Kalender-Modal).
     */
    public function get_reservierung_details_ajax() {
        // Nonce-Verification
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird im JavaScript übergeben
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'mrtr_reservierung_details_nonce')) {
            wp_send_json_error(['message' => esc_html__('Invalid request.', 'mobile-refuel-table-reservation')]);
            return;
        }

        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ($id <= 0) {
            wp_send_json_error(['message' => esc_html__('Invalid reservation ID.', 'mobile-refuel-table-reservation')]);
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'reservierungen';

        // Reservierung abrufen
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table, table name is safe (derived from $wpdb->prefix)
        $table_name_escaped = esc_sql($table_name);
        $query = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is escaped with esc_sql(), cannot use placeholders for table names
            'SELECT * FROM ' . $table_name_escaped . ' WHERE id = %d',
            $id
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Query is prepared above, plugin-specific table
        $reservierung = $wpdb->get_row($query);

        if (!$reservierung) {
            wp_send_json_error(['message' => esc_html__('Reservation not found.', 'mobile-refuel-table-reservation')]);
            return;
        }

        // Daten formatieren
        $uhrzeit_formatiert = substr($reservierung->uhrzeit, 0, 5); // HH:MM

        $details = [
            'id' => (int) $reservierung->id,
            'name' => $reservierung->name,
            'email' => $reservierung->email,
            'telefon' => $reservierung->telefon,
            'datum' => $reservierung->datum,
            'uhrzeit' => $uhrzeit_formatiert,
            'personen' => (int) $reservierung->personen,
            'nachricht' => !empty($reservierung->nachricht) ? $reservierung->nachricht : '-',
            'status' => $reservierung->status
        ];

        wp_send_json_success($details);
    }

    /**
     * Generiert ein Token für Kalender-Abonnements.
     */
    public function generate_calendar_token_ajax() {
        // Nonce-Verification
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird im JavaScript übergeben
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'mrtr_calendar_token')) {
            wp_send_json_error(['message' => esc_html__('Invalid request.', 'mobile-refuel-table-reservation')]);
            return;
        }

        // Generiere ein zufälliges Token
        $token = bin2hex(random_bytes(32));
        
        // Speichere Token in Optionen
        $include_past = isset($_POST['include_past']) && intval($_POST['include_past']) === 1;
        update_option('mrtr_calendar_token', $token);
        update_option('mrtr_calendar_token_include_past', $include_past ? 1 : 0);

        // Erstelle Feed-URL
        $feed_url = admin_url('admin-ajax.php?action=mrtr_calendar_feed&token=' . $token);

        wp_send_json_success([
            'token' => $token,
            'url' => $feed_url
        ]);
    }

    /**
     * Löscht das Kalender-Token.
     */
    public function delete_calendar_token_ajax() {
        // Nonce-Verification
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird im JavaScript übergeben
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'mrtr_calendar_token')) {
            wp_send_json_error(['message' => esc_html__('Invalid request.', 'mobile-refuel-table-reservation')]);
            return;
        }

        delete_option('mrtr_calendar_token');
        delete_option('mrtr_calendar_token_include_past');

        wp_send_json_success(['message' => esc_html__('Token successfully deleted.', 'mobile-refuel-table-reservation')]);
    }

    /**
     * Generiert Nonces für Aktionen (Status ändern, Löschen, Bearbeiten) für eine Reservierung.
     */
    public function get_action_nonces_ajax() {
        // Nonce-Verification
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird im JavaScript übergeben
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'mrtr_get_action_nonces')) {
            wp_send_json_error(['message' => esc_html__('Invalid request.', 'mobile-refuel-table-reservation')]);
            return;
        }

        $reservierung_id = isset($_POST['mrtr_reservierung_id']) ? intval($_POST['mrtr_reservierung_id']) : 0;

        if ($reservierung_id <= 0) {
            wp_send_json_error(['message' => esc_html__('Invalid reservation ID.', 'mobile-refuel-table-reservation')]);
            return;
        }

        $nonces = [
            'bearbeiten_nonce' => wp_create_nonce('bearbeiten_' . $reservierung_id),
            'status_change_nonce' => wp_create_nonce('status_change_' . $reservierung_id),
            'delete_nonce' => wp_create_nonce('delete_' . $reservierung_id),
        ];

        wp_send_json_success($nonces);
    }

    /**
     * Gibt Kalender-Feed im iCal-Format zurück.
     */
    public function calendar_feed() {
        // Token aus GET-Parameter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token-based authentication
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        $saved_token = get_option('mrtr_calendar_token', '');

        if (empty($token) || $token !== $saved_token) {
            wp_die(esc_html__('Invalid token.', 'mobile-refuel-table-reservation'));
            return;
        }

        $include_past = get_option('mrtr_calendar_token_include_past', 0) === 1;

        global $wpdb;
        $table_name = $wpdb->prefix . 'reservierungen';

        // Datumsbereich bestimmen
        $start_date = new DateTime();
        if (!$include_past) {
            // Nur zukünftige Termine
        } else {
            // Letzte 2 Wochen + Zukunft
            $start_date->modify('-14 days');
        }
        $end_date = new DateTime();
        $end_date->modify('+1 year'); // 1 Jahr in die Zukunft

        // Reservierungen abrufen
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table, table name is safe
        $table_name_escaped = esc_sql($table_name);
        $query = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is escaped with esc_sql(), cannot use placeholders for table names
            'SELECT * FROM ' . $table_name_escaped . " WHERE status IN ('AUSSTEHEND', 'BESTÄTIGT') AND datum BETWEEN %s AND %s ORDER BY datum ASC, uhrzeit ASC",
            $start_date->format('Y-m-d'),
            $end_date->format('Y-m-d')
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Query is prepared above, plugin-specific table
        $reservierungen = $wpdb->get_results($query);

        // iCal-Format generieren
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="reservierungen.ics"');

        echo "BEGIN:VCALENDAR\r\n";
        echo "VERSION:2.0\r\n";
        echo "PRODID:-//Mobile-Refuel//Tischreservierungen//DE\r\n";
        echo "CALSCALE:GREGORIAN\r\n";
        echo "METHOD:PUBLISH\r\n";

        foreach ($reservierungen as $reservierung) {
            $datum_obj = DateTime::createFromFormat('Y-m-d', $reservierung->datum);
            $uhrzeit_obj = DateTime::createFromFormat('H:i:s', $reservierung->uhrzeit);
            
            if ($datum_obj === false || $uhrzeit_obj === false) {
                continue;
            }

            $start_datetime = clone $datum_obj;
            $start_datetime->setTime($uhrzeit_obj->format('H'), $uhrzeit_obj->format('i'), 0);
            
            // Endzeit: 2 Stunden später (Standard-Verweildauer)
            $end_datetime = clone $start_datetime;
            $end_datetime->modify('+2 hours');

            // UID für Event
            $uid = 'reservierung-' . $reservierung->id . '@' . wp_parse_url(home_url(), PHP_URL_HOST);

            // Titel
            $title = $reservierung->name . ' (' . $reservierung->personen . ' ' . _n('person', 'Guests', $reservierung->personen, 'mobile-refuel-table-reservation') . ')';
            // Bei AUSSTEHEND Status hinzufügen
            if ($reservierung->status === 'AUSSTEHEND') {
                $title .= ' - AUSSTEHEND';
            }
            $title = str_replace(["\r", "\n", ',', ';'], ['', '', '\\,', '\\;'], $title);

            // Beschreibung
            $description = sprintf(
                // translators: %1$d: Anzahl der Personen, %2$s: Singular oder Plural von "person"
                esc_html__('Reservation for %1$d %2$s', 'mobile-refuel-table-reservation'),
                $reservierung->personen,
                _n('person', 'Guests', $reservierung->personen, 'mobile-refuel-table-reservation')
            );
            if (!empty($reservierung->nachricht)) {
                $description .= '\\n' . str_replace(["\r", "\n", ',', ';'], ['', '\\n', '\\,', '\\;'], $reservierung->nachricht);
            }
            $description .= '\\n' . esc_html__('Email:', 'mobile-refuel-table-reservation') . ' ' . $reservierung->email;
            $description .= '\\n' . esc_html__('Phone:', 'mobile-refuel-table-reservation') . ' ' . $reservierung->telefon;

            // Farbe und Kategorie basierend auf Status
            $color = ($reservierung->status === 'BESTÄTIGT') ? '28a745' : 'ff9800';
            $category = ($reservierung->status === 'BESTÄTIGT') ? 'BESTÄTIGT' : 'AUSSTEHEND';
            
            echo "BEGIN:VEVENT\r\n";
            echo "UID:" . esc_html($uid) . "\r\n";
            echo "DTSTART:" . esc_html($start_datetime->format('Ymd\THis')) . "\r\n";
            echo "DTEND:" . esc_html($end_datetime->format('Ymd\THis')) . "\r\n";
            echo "SUMMARY:" . esc_html($title) . "\r\n";
            echo "DESCRIPTION:" . esc_html($description) . "\r\n";
            echo "COLOR:" . esc_attr($color) . "\r\n";
            echo "X-APPLE-CALENDAR-COLOR:#" . esc_attr($color) . "\r\n";
            echo "CATEGORIES:" . esc_attr($category) . "\r\n";
            echo "STATUS:CONFIRMED\r\n";
            echo "END:VEVENT\r\n";
        }

        echo "END:VCALENDAR\r\n";
        exit;
    }
}

register_activation_hook(__FILE__, array('MRTR_DB_Reservierungen', 'plugin_aktivieren_static'));
$mrtr_db_reservierungen_instanz_global = new MRTR_DB_Reservierungen();
if (!isset($GLOBALS['mrtr_db_reservierungen'])) {
    $GLOBALS['mrtr_db_reservierungen'] = $mrtr_db_reservierungen_instanz_global;
}

/**
 * Gibt die übersetzten Monatsnamen für den Datepicker zurück.
 */
function mrtr_get_datepicker_month_names($language = null) {
    if ($language === null) {
        $language = mrtr_get_current_language();
    }
    
    $months = array(
        'de_DE' => array(
            'full' => array('Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'),
            'short' => array('Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez')
        ),
        'en_US' => array(
            'full' => array('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'),
            'short' => array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec')
        ),
        'en_US_AMPM' => array(
            'full' => array('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'),
            'short' => array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec')
        ),
        'it_IT' => array(
            'full' => array('Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno', 'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'),
            'short' => array('Gen', 'Feb', 'Mar', 'Apr', 'Mag', 'Giu', 'Lug', 'Ago', 'Set', 'Ott', 'Nov', 'Dic')
        ),
        'es_ES' => array(
            'full' => array('Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'),
            'short' => array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic')
        ),
        'fr_FR' => array(
            'full' => array('Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'),
            'short' => array('Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc')
        ),
        'pl_PL' => array(
            'full' => array('Styczeń', 'Luty', 'Marzec', 'Kwiecień', 'Maj', 'Czerwiec', 'Lipiec', 'Sierpień', 'Wrzesień', 'Październik', 'Listopad', 'Grudzień'),
            'short' => array('Sty', 'Lut', 'Mar', 'Kwi', 'Maj', 'Cze', 'Lip', 'Sie', 'Wrz', 'Paź', 'Lis', 'Gru')
        ),
        'nl_NL' => array(
            'full' => array('januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'),
            'short' => array('jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec')
        ),
        'ru_RU' => array(
            'full' => array('Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'),
            'short' => array('Янв', 'Фев', 'Мар', 'Апр', 'Май', 'Июн', 'Июл', 'Авг', 'Сен', 'Окт', 'Ноя', 'Дек')
        )
    );
    
    if (isset($months[$language])) {
        return $months[$language];
    }
    
    // Fallback zu Englisch
    return $months['en_US'];
}

/**
 * Gibt die übersetzten Wochentagsnamen für den Datepicker zurück.
 */
function mrtr_get_datepicker_day_names($language = null) {
    if ($language === null) {
        $language = mrtr_get_current_language();
    }
    
    $days = array(
        'de_DE' => array(
            'full' => array('Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'),
            'short' => array('So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'),
            'min' => array('So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa')
        ),
        'en_US' => array(
            'full' => array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
            'short' => array('Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'),
            'min' => array('Su', 'Mon', 'Tu', 'We', 'Th', 'Fri', 'Sat')
        ),
        'en_US_AMPM' => array(
            'full' => array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
            'short' => array('Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'),
            'min' => array('Su', 'Mon', 'Tu', 'We', 'Th', 'Fri', 'Sat')
        ),
        'it_IT' => array(
            'full' => array('Domenica', 'Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato'),
            'short' => array('Dom', 'Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab'),
            'min' => array('Do', 'Lu', 'Ma', 'Me', 'Gi', 'Ve', 'Sa')
        ),
        'es_ES' => array(
            'full' => array('Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'),
            'short' => array('Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'),
            'min' => array('Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá')
        ),
        'fr_FR' => array(
            'full' => array('Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'),
            'short' => array('Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'),
            'min' => array('Di', 'Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa')
        ),
        'pl_PL' => array(
            'full' => array('Niedziela', 'Poniedziałek', 'Wtorek', 'Środa', 'Czwartek', 'Piątek', 'Sobota'),
            'short' => array('Nie', 'Pon', 'Wto', 'Śro', 'Czw', 'Pią', 'Sob'),
            'min' => array('Ni', 'Po', 'Wt', 'Śr', 'Cz', 'Pt', 'So')
        ),
        'nl_NL' => array(
            'full' => array('Zondag', 'Maandag', 'Dinsdag', 'Woensdag', 'Donderdag', 'Vrijdag', 'Zaterdag'),
            'short' => array('Zo', 'Ma', 'Di', 'Wo', 'Do', 'Vr', 'Za'),
            'min' => array('Zo', 'Ma', 'Di', 'Wo', 'Do', 'Vr', 'Za')
        ),
        'ru_RU' => array(
            'full' => array('Воскресенье', 'Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота'),
            'short' => array('Вс', 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб'),
            'min' => array('Вс', 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб')
        )
    );
    
    if (isset($days[$language])) {
        return $days[$language];
    }
    
    // Fallback zu Englisch
    return $days['en_US'];
}

/**
 * Passt die Helligkeit einer Hex-Farbe an.
 */
function mrtr_adjust_brightness($hex_val, $steps_val) {
    $hex_val = str_replace('#', '', $hex_val);
    if (strlen($hex_val) == 3) $hex_val = str_repeat(substr($hex_val,0,1),2).str_repeat(substr($hex_val,1,1),2).str_repeat(substr($hex_val,2,1),2);
    $r_val = max(0,min(255,hexdec(substr($hex_val,0,2)) + $steps_val));
    $g_val = max(0,min(255,hexdec(substr($hex_val,2,2)) + $steps_val));
    $b_val = max(0,min(255,hexdec(substr($hex_val,4,2)) + $steps_val));
    return '#'.str_pad(dechex($r_val),2,'0',STR_PAD_LEFT).str_pad(dechex($g_val),2,'0',STR_PAD_LEFT).str_pad(dechex($b_val),2,'0',STR_PAD_LEFT);
}

/**
 * Formatiert ein Datum basierend auf der Plugin-Sprache.
 * 
 * @param string $date_string Datum im Format YYYY-MM-DD
 * @param string|null $language Sprache (z.B. 'de_DE', 'en_US'). Wenn null, wird die aktuelle Plugin-Sprache verwendet.
 * @return string Formatiertes Datum (z.B. "24. Januar 2026" für Deutsch, "January 24, 2026" für Englisch)
 */
function mrtr_format_date($date_string, $language = null) {
    if (empty($date_string)) {
        return '';
    }
    
    if ($language === null) {
        $language = mrtr_get_option('mrtr_language', 'en_US');
    }
    
    // Parse das Datum
    $date_obj = DateTime::createFromFormat('Y-m-d', $date_string);
    if ($date_obj === false) {
        // Fallback: Versuche strtotime
        $timestamp = strtotime($date_string);
        if ($timestamp === false) {
            return $date_string; // Fallback: Original zurückgeben
        }
        $date_obj = new DateTime();
        $date_obj->setTimestamp($timestamp);
    }
    
    // Hole Monatsnamen basierend auf der Sprache
    $month_names = mrtr_get_datepicker_month_names($language);
    $day = (int) $date_obj->format('d');
    $month_index = (int) $date_obj->format('n') - 1; // 0-basiert
    $year = (int) $date_obj->format('Y');
    
    // Formatiere basierend auf der Sprache
    switch ($language) {
        case 'de_DE':
            // Deutsch: "24. Januar 2026"
            return $day . '. ' . $month_names['full'][$month_index] . ' ' . $year;
        case 'en_US':
            // Englisch: "January 24, 2026"
            return $month_names['full'][$month_index] . ' ' . $day . ', ' . $year;
        case 'en_US_AMPM':
            // US-Englisch: "January 24, 2026"
            return $month_names['full'][$month_index] . ' ' . $day . ', ' . $year;
        case 'fr_FR':
            // Französisch: "24 janvier 2026"
            return $day . ' ' . strtolower($month_names['full'][$month_index]) . ' ' . $year;
        case 'it_IT':
            // Italienisch: "24 gennaio 2026"
            return $day . ' ' . strtolower($month_names['full'][$month_index]) . ' ' . $year;
        case 'es_ES':
            // Spanisch: "24 de enero de 2026"
            return $day . ' de ' . strtolower($month_names['full'][$month_index]) . ' de ' . $year;
        case 'pl_PL':
            // Polnisch: "24 stycznia 2026"
            return $day . ' ' . strtolower($month_names['full'][$month_index]) . ' ' . $year;
        case 'nl_NL':
            // Niederländisch: "24 januari 2026"
            return $day . ' ' . $month_names['full'][$month_index] . ' ' . $year;
        default:
            // Fallback: Verwende WordPress date_i18n
            return date_i18n(get_option('date_format', 'd.m.Y'), $date_obj->getTimestamp());
    }
}

/**
 * Gibt das Zeitformat für eine Sprache zurück.
 * 
 * @param string|null $language Sprache (z.B. 'de_DE', 'en_US_AMPM'). Wenn null, wird die aktuelle Plugin-Sprache verwendet.
 * @return string Zeitformat ('H:i' für 24h oder 'h:i A' für 12h mit AM/PM)
 */
function mrtr_get_time_format($language = null) {
    if ($language === null) {
        $language = mrtr_get_option('mrtr_language', 'en_US');
    }
    
    // US-Sprache mit AM/PM verwendet 12-Stunden-Format
    if ($language === 'en_US_AMPM') {
        return 'h:i A';
    }
    
    // Alle anderen Sprachen verwenden 24-Stunden-Format
    return 'H:i';
}

/**
 * Formatiert eine Zeit basierend auf der Plugin-Sprache.
 * 
 * @param string $time_string Zeit im Format H:i (24h)
 * @param string|null $language Sprache (z.B. 'de_DE', 'en_US_AMPM'). Wenn null, wird die aktuelle Plugin-Sprache verwendet.
 * @return string Formatierte Zeit (z.B. "14:30" oder "02:30 PM")
 */
function mrtr_format_time($time_string, $language = null) {
    if (empty($time_string)) {
        return '';
    }
    
    if ($language === null) {
        $language = mrtr_get_option('mrtr_language', 'en_US');
    }
    
    // Parse die Zeit
    $time_obj = DateTime::createFromFormat('H:i', $time_string);
    if ($time_obj === false) {
        // Fallback: Versuche auch mit Sekunden
        $time_obj = DateTime::createFromFormat('H:i:s', $time_string);
        if ($time_obj === false) {
            return $time_string; // Fallback: Original zurückgeben
        }
    }
    
    // Wenn US-Sprache mit AM/PM, konvertiere zu 12h-Format
    if ($language === 'en_US_AMPM') {
        return $time_obj->format('h:i A');
    }
    
    // Alle anderen Sprachen: 24h-Format
    return $time_obj->format('H:i');
}

/**
 * Konvertiert eine Zeit vom 12h-Format (mit AM/PM) zurück zu 24h-Format.
 * 
 * @param string $time_string Zeit im Format h:i A (z.B. "02:30 PM")
 * @return string Zeit im Format H:i (z.B. "14:30") oder Original-String bei Fehler
 */
function mrtr_parse_time_12h($time_string) {
    if (empty($time_string)) {
        return '';
    }
    
    // Versuche 12h-Format zu parsen
    $time_obj = DateTime::createFromFormat('h:i A', $time_string);
    if ($time_obj === false) {
        // Fallback: Versuche auch ohne führende Null
        $time_obj = DateTime::createFromFormat('g:i A', $time_string);
        if ($time_obj === false) {
            // Falls bereits im 24h-Format, direkt zurückgeben
            $time_obj_24h = DateTime::createFromFormat('H:i', $time_string);
            if ($time_obj_24h !== false) {
                return $time_obj_24h->format('H:i');
            }
            return $time_string; // Fallback: Original zurückgeben
        }
    }
    
    // Konvertiere zu 24h-Format
    return $time_obj->format('H:i');
}
?>