<?php
// admin/neue-reservierung.php
// Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}

// jQuery UI Datepicker und notwendige Skripte laden
wp_enqueue_script('jquery-ui-datepicker');
// WordPress includes jQuery UI styles, no need to enqueue external CSS

// NEU: Separates CSS für diese Seite laden
wp_enqueue_style(
    'mrtr-neue-reservierung-style',
    plugin_dir_url(__FILE__) . '../css/neue-reservierung.css', // Pfad zur neuen CSS-Datei
    array(), // No dependency on external jQuery UI CSS
    '1.0' // Versionsnummer
);

// NEU: Dynamische CSS-Variablen als Inline-Style hinzufügen
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable for CSS output
$dynamic_css = "
    :root {
        --reservierung-container-bg: " . esc_html(get_option('mrtr_container_background', '#ffffff')) . ";
        --reservierung-text-color: " . esc_html(get_option('mrtr_text_color', '#000000')) . ";
        --reservierung-button-color: " . esc_html(get_option('mrtr_button_color', '#2271b1')) . ";
        --reservierung-button-hover: " . esc_html(get_option('mrtr_button_hover', '#135e96')) . ";
        --reservierung-input-text-color: #000000;
        --reservierung-active-color: " . esc_html(get_option('mrtr_button_color', '#2271b1')) . ";
    }
";
wp_add_inline_style('mrtr-neue-reservierung-style', $dynamic_css);

// Script für neue Reservierung registrieren
wp_register_script('mrtr-neue-reservierung-script', false, array('jquery', 'jquery-ui-datepicker'), '1.0.0', true);
wp_enqueue_script('mrtr-neue-reservierung-script');


// Wochentage und Zeiten aus der Datenbank laden
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$wochentag_zeiten = get_option('mrtr_wochentag_zeiten', []);
$intervall = intval(get_option('mrtr_intervall', 30));
$ausgeschlossene_tage = get_option('mrtr_ausgeschlossene_tage', '');
// Spezielle Tage-Konfiguration laden
$default_map = mrtr_get_default_settings_map();
$spezielle_tage_konfiguration = mrtr_get_option('mrtr_spezielle_tage_konfiguration', $default_map['mrtr_spezielle_tage_konfiguration']);
// Maximale Personenanzahl aus den Einstellungen laden
$max_personen_einstellung = get_option('mrtr_max_personen', 20);

// Standardwerte falls keine Zeiten gesetzt sind
$standard_beginn = '11:00';
$standard_ende = '22:00';

// Wochentage übersetzbar definieren
$wochentage = [
    'montag' => __('Monday', 'mobile-refuel-table-reservation'),
    'dienstag' => __('Tuesday', 'mobile-refuel-table-reservation'),
    'mittwoch' => __('Wednesday', 'mobile-refuel-table-reservation'),
    'donnerstag' => __('Thursday', 'mobile-refuel-table-reservation'),
    'freitag' => __('Friday', 'mobile-refuel-table-reservation'),
    'samstag' => __('Saturday', 'mobile-refuel-table-reservation'),
    'sonntag' => __('Sunday', 'mobile-refuel-table-reservation')
];

// Inaktive Wochentage finden
$deaktivierte_wochentage = [];
foreach ($wochentag_zeiten as $tag_key => $tag_settings) {
    if ($tag_settings['aktiv'] !== '1') {
        $deaktivierte_wochentage[] = $tag_key;
    }
}

// Ausgeschlossene Tage in Array umwandeln
$ausgeschlossene_tage_array = array();
$ausgeschlossene_tage_formatiert = array();
if (!empty($ausgeschlossene_tage)) {
    $ausgeschlossene_tage_array = explode("\n", str_replace("\r", "", $ausgeschlossene_tage));
    $ausgeschlossene_tage_array = array_map('trim', $ausgeschlossene_tage_array);
    $ausgeschlossene_tage_array = array_filter($ausgeschlossene_tage_array);
    
    // Daten formatieren für die Anzeige
    foreach ($ausgeschlossene_tage_array as $datum_raw) {
        $datum_obj = DateTime::createFromFormat('Y-m-d', $datum_raw);
        if ($datum_obj !== false) {
            $ausgeschlossene_tage_formatiert[] = date_i18n(get_option('date_format'), $datum_obj->getTimestamp());
        } else {
            // Fallback: Wenn Format nicht passt, Original verwenden
            $ausgeschlossene_tage_formatiert[] = $datum_raw;
        }
    }
}
// phpcs:enable

if (!function_exists('mrtr_sende_reservierungsbestaetigung')) {
/**
 * Sendet eine Bestätigungsmail an den Gast
 *
 * @param array $daten Reservierungsdaten
 * @return bool True bei erfolgreicher E-Mail-Zustellung, ansonsten False
 */
function mrtr_sende_reservierungsbestaetigung($daten) {
    $name = $daten['name'];
    $email = $daten['email'];
    $current_lang = function_exists('mrtr_get_current_language') ? mrtr_get_current_language() : null;
    $datum = function_exists('mrtr_format_date') ? mrtr_format_date($daten['datum'], $current_lang) : $daten['datum'];
    $uhrzeit = function_exists('mrtr_format_time') ? mrtr_format_time($daten['uhrzeit'], $current_lang) : $daten['uhrzeit'];
    $personen = $daten['personen'];
    
    // E-Mail-Inhalt erstellen
    $gast_betreff = __('Your reservation has been confirmed', 'mobile-refuel-table-reservation');
    $gast_nachricht = __('Dear', 'mobile-refuel-table-reservation') . ' ' . $name . ",\n\n";
    $gast_nachricht .= __('Thank you for your reservation.', 'mobile-refuel-table-reservation') . "\n";
    $gast_nachricht .= __('We look forward to welcoming you on:', 'mobile-refuel-table-reservation') . "\n\n";
    $gast_nachricht .= __('Date:', 'mobile-refuel-table-reservation') . " $datum\n";
    $gast_nachricht .= __('Time:', 'mobile-refuel-table-reservation') . " $uhrzeit\n";
    $gast_nachricht .= __('Guests:', 'mobile-refuel-table-reservation') . " $personen\n\n";
    
    // Absender-Einstellungen
    $restaurant_name = get_option('mrtr_restaurant_name', get_bloginfo('name'));
    $gast_nachricht .= __('Best regards,', 'mobile-refuel-table-reservation') . "\n" . $restaurant_name;
    $gast_html_body = mrtr_build_guest_html_email($gast_betreff, $gast_nachricht, $restaurant_name, 'bestaetigt');
    $headers = array(
        'Content-Type: text/html; charset=UTF-8',
        'Auto-Submitted: auto-generated',
    );
    $reply_to = mrtr_format_reply_to_header(mrtr_get_restaurant_reply_to_email(), $restaurant_name);
    if ($reply_to !== '') {
        $headers[] = $reply_to;
    }
    
    // E-Mail senden
    return mrtr_send_plugin_mail($email, $gast_betreff, $gast_html_body, $headers, array(), $gast_nachricht);
}
}

// Formular abgeschickt
if (isset($_POST['mrtr_neu_submit'])) {
    // Nonce überprüfen
    check_admin_referer('mrtr_neu');

    // Daten validieren und sanitizen
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $name_val = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    $email_val = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $telefon_val = isset($_POST['telefon']) ? sanitize_text_field(wp_unslash($_POST['telefon'])) : '';
    $uhrzeit_val_raw = isset($_POST['uhrzeit']) ? sanitize_text_field(wp_unslash($_POST['uhrzeit'])) : '';
    // Konvertiere Zeit von 12h-Format (falls vorhanden) zu 24h-Format für DB
    $uhrzeit_val = mrtr_parse_time_12h($uhrzeit_val_raw);
    $personen_val = isset($_POST['personen']) ? intval(wp_unslash($_POST['personen'])) : 2;
    $nachricht_val = isset($_POST['nachricht']) ? sanitize_textarea_field(wp_unslash($_POST['nachricht'])) : '';
    $status_val = isset($_POST['status']) && in_array(sanitize_text_field(wp_unslash($_POST['status'])), ['AUSSTEHEND', 'BESTÄTIGT', 'ABGELEHNT'], true)
                   ? sanitize_text_field(wp_unslash($_POST['status']))
                   : 'AUSSTEHEND';
    $email_senden_val = isset($_POST['send_confirmation_email']) && sanitize_text_field(wp_unslash($_POST['send_confirmation_email'])) === '1';

    // Datum aus dem Datepicker-Format (dd.mm.yyyy) in YYYY-MM-DD für die Datenbank umwandeln
    $datum_eingabe_raw = isset($_POST['datum']) ? sanitize_text_field(wp_unslash($_POST['datum'])) : '';
    $datum_mysql_format_val = '';

    if (!empty($datum_eingabe_raw)) {
        // Der Datepicker ist auf 'dd.mm.yy' (europäisch) oder 'mm/dd/yy' (US) konfiguriert
        // Versuche verschiedene Formate
        $current_lang = mrtr_get_option('mrtr_language', 'en_US');
        $dt_obj = DateTime::createFromFormat('d.m.Y', $datum_eingabe_raw); // dd.mm.yyyy
        if ($dt_obj === false) {
            $dt_obj = DateTime::createFromFormat('d.m.y', $datum_eingabe_raw); // dd.mm.yy
        }
        // US-Format: mm/dd/yyyy oder mm/dd/yy
        if ($dt_obj === false && $current_lang === 'en_US_AMPM') {
            $dt_obj = DateTime::createFromFormat('m/d/Y', $datum_eingabe_raw); // mm/dd/yyyy
        }
        if ($dt_obj === false && $current_lang === 'en_US_AMPM') {
            $dt_obj = DateTime::createFromFormat('m/d/y', $datum_eingabe_raw); // mm/dd/yy
        }
        if ($dt_obj === false) {
            // Fallback: Alte Formate mit Bindestrichen
            $dt_obj = DateTime::createFromFormat('d-m-y', $datum_eingabe_raw);
        }
        if ($dt_obj === false) {
            $dt_obj = DateTime::createFromFormat('d-m-Y', $datum_eingabe_raw);
        }
        if ($dt_obj !== false) {
            $datum_mysql_format_val = $dt_obj->format('Y-m-d');
        } else {
            echo '<div class="notice notice-error"><p>' . sprintf(
                // translators: %s: Invalid date string that was received
                esc_html__('Invalid date format received: %s. Please check your input.', 'mobile-refuel-table-reservation'), 
                esc_html($datum_eingabe_raw)
            ) . '</p></div>';
            $datum_mysql_format_val = current_time('Y-m-d'); // Fallback
        }
    } else {
        // Wenn kein Datum übergeben wurde, Fallback auf aktuelles Datum
        $datum_mysql_format_val = current_time('Y-m-d');
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('No date provided, current date was used.', 'mobile-refuel-table-reservation') . '</p></div>';
    }

    $daten = [
        'name' => $name_val,
        'email' => $email_val,
        'telefon' => $telefon_val,
        'datum' => $datum_mysql_format_val,
        'uhrzeit' => $uhrzeit_val,
        'personen' => $personen_val,
        'nachricht' => $nachricht_val,
        'status' => $status_val
    ];

    // In die Datenbank einfügen
    global $wpdb;
    $erfolg = false;
    $mrtr_new_reservation_id = 0;
    if (!empty($daten['datum'])) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-specific table
        $erfolg = $wpdb->insert(
            $wpdb->prefix . 'reservierungen',
            $daten,
            ['%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );
        if ($erfolg) {
            $mrtr_new_reservation_id = (int) $wpdb->insert_id;
        }
    }


    // Rückmeldung an den Benutzer
    if ($erfolg) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Reservation successfully created.', 'mobile-refuel-table-reservation') . '</p></div>';

        if ($daten['status'] === 'BESTÄTIGT' && $email_senden_val) {
            $email_gesendet = ($mrtr_new_reservation_id > 0 && isset($this) && method_exists($this, 'benachrichtige_gast_ueber_statusaenderung'))
                ? $this->benachrichtige_gast_ueber_statusaenderung($mrtr_new_reservation_id, 'BESTÄTIGT')
                : mrtr_sende_reservierungsbestaetigung($daten);
    // phpcs:enable

            if ($email_gesendet) {
                echo '<div class="notice notice-success is-dismissible"><p>' . sprintf(
                    // translators: %s: Email address
                    esc_html__('Confirmation email was sent to %s.', 'mobile-refuel-table-reservation'), 
                    esc_html($daten['email'])
                ) . '</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>' . esc_html__('Error sending the confirmation email.', 'mobile-refuel-table-reservation') . '</p></div>';
            }
        } elseif ($daten['status'] === 'BESTÄTIGT' && !$email_senden_val) {
             echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__('Reservation saved as "Confirmed", but no email sent (option not selected).', 'mobile-refuel-table-reservation') . '</p></div>';
        }

        // Formularfelder zurücksetzen - nur die für dieses Formular relevanten Felder entfernen
        // Dies verhindert, dass das gesamte $_POST Array verarbeitet wird (WordPress Best Practice)
        $mrtr_form_fields = array('name', 'email', 'telefon', 'datum', 'uhrzeit', 'personen', 'nachricht', 'status', 'send_confirmation_email', 'mrtr_neu_submit');
        foreach ($mrtr_form_fields as $mrtr_field) {
            if (isset($_POST[$mrtr_field])) {
                unset($_POST[$mrtr_field]);
            }
        }
    } else {
        if (empty($daten['datum'])) {
             echo '<div class="notice notice-error"><p>' . esc_html__('Error creating the reservation: Date could not be processed.', 'mobile-refuel-table-reservation') . '</p></div>';
        } else {
             echo '<div class="notice notice-error"><p>' . sprintf(
                 // translators: %s: Database error message
                 esc_html__('Error creating the reservation: %s', 'mobile-refuel-table-reservation'), 
                 esc_html($wpdb->last_error)
             ) . '</p></div>';
        }
    }
}
?>

<div class="wrap mrtr-admin-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('New Reservation', 'mobile-refuel-table-reservation'); ?></h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen')); ?>" class="page-title-action"><?php esc_html_e('Back to list', 'mobile-refuel-table-reservation'); ?></a>
    
    <hr class="wp-header-end">

    <div class="mrtr-reservierung-layout">

    <form method="post" action="">
        <?php wp_nonce_field('mrtr_neu'); ?>
        
        <table class="form-table mrtr-neue-reservierung-form-table">
            <tr>
                <th scope="row"><label for="name"><?php esc_html_e('Name *', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <input name="name" id="name" type="text" 
                           value="<?php echo esc_attr(isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : ''); ?>" 
                           class="regular-text" required>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="email"><?php esc_html_e('Email *', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <input name="email" id="email" type="email" 
                           value="<?php echo esc_attr(isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : ''); ?>" 
                           class="regular-text" required>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="telefon"><?php esc_html_e('Phone *', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <input name="telefon" id="telefon" type="text" 
                           value="<?php echo esc_attr(isset($_POST['telefon']) ? sanitize_text_field(wp_unslash($_POST['telefon'])) : ''); ?>" 
                           class="regular-text" required>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Occasion', 'mobile-refuel-table-reservation'); ?></th>
                <td>
                    <div style="position: relative;">
                        <select disabled>
                            <option><?php esc_html_e('None (regular table reservation)', 'mobile-refuel-table-reservation'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Select an event type for special occasions. The event duration is taken into account for capacity planning.', 'mobile-refuel-table-reservation'); ?></p>
                        <div class="mrtr-pro-lock-hover-overlay" data-tooltip="<?php esc_attr_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?>"></div>
                    </div>
                </td>
            </tr>
            <tr id="mrtr-custom-duration-row">
                <th scope="row"><?php esc_html_e('Dwell time for this reservation', 'mobile-refuel-table-reservation'); ?></th>
                <td>
                    <div style="position: relative;">
                        <label class="mrtr-toggle-label">
                            <input type="checkbox" disabled>
                            <span class="mrtr-toggle-switch"></span>
                            <span class="mrtr-toggle-text"><?php esc_html_e('Manually adjust dwell time', 'mobile-refuel-table-reservation'); ?></span>
                        </label>
                        <p class="description mrtr-duration-hint">
                            <?php printf(esc_html__('Active dwell time: %d min. (default setting)', 'mobile-refuel-table-reservation'), intval(mrtr_get_option('mrtr_verweildauer', 90))); ?>
                        </p>
                        <div class="mrtr-custom-duration-box" style="display:none;">
                            <label><?php esc_html_e('Custom dwell time for this reservation:', 'mobile-refuel-table-reservation'); ?></label>
                            <input type="number" disabled min="5" max="720" step="5" value="90" class="small-text">
                            <span style="margin-left:4px;"><?php esc_html_e('Minutes', 'mobile-refuel-table-reservation'); ?></span>
                            <p class="description" style="margin-top:8px;">
                                <?php esc_html_e('This duration applies only to this reservation and overrides the standard dwell time of the occasion for capacity calculation. Use this e.g. for a large group that requires more kitchen capacity than usual.', 'mobile-refuel-table-reservation'); ?>
                            </p>
                        </div>
                        <div class="mrtr-pro-lock-hover-overlay" data-tooltip="<?php esc_attr_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?>"></div>
                    </div>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="personen"><?php esc_html_e('Guests *', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <div class="mrtr-personen-combobox">
                        <div style="position: relative; display: inline-block;">
                            <?php $selected_people = isset($_POST['personen']) ? intval(wp_unslash($_POST['personen'])) : 2; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
                            <input type="number" disabled value="<?php echo esc_attr($selected_people); ?>" class="mrtr-personen-input" tabindex="-1" aria-hidden="true">
                            <div class="mrtr-pro-lock-input" title="<?php esc_attr_e('Free text entry is a Pro feature', 'mobile-refuel-table-reservation'); ?>">&#128142;</div>
                        </div>
                        <select name="personen" id="personen" class="mrtr-personen-preset" required>
                            <?php
                            // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                            for ($i = 1; $i <= $max_personen_einstellung; $i++) {
                                echo '<option value="' . esc_attr($i) . '"'
                                    . selected($selected_people, $i, false) . '>'
                                    . esc_html($i) . '</option>';
                            }
                            // phpcs:enable
                            ?>
                        </select>
                    </div>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="datum"><?php esc_html_e('Date *', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <input name="datum" id="datum" type="text" class="datepicker" 
                           value="<?php echo esc_attr(isset($_POST['datum']) ? sanitize_text_field(wp_unslash($_POST['datum'])) : current_time('d.m.Y')); ?>" 
                           required autocomplete="off">
                    <?php if (!empty($ausgeschlossene_tage_array)): ?>
                        <p class="description"><?php echo esc_html(esc_html__('Note: The following days are excluded:', 'mobile-refuel-table-reservation') . ' ' . implode(', ', $ausgeschlossene_tage_formatiert)); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="uhrzeit"><?php esc_html_e('Time *', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <select name="uhrzeit" id="uhrzeit" required>
                        <option value="">-- <?php esc_html_e('Select time', 'mobile-refuel-table-reservation'); ?> --</option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="nachricht"><?php esc_html_e('Message', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <textarea name="nachricht" id="nachricht" rows="5" cols="50"><?php 
                        echo esc_textarea(isset($_POST['nachricht']) ? sanitize_textarea_field(wp_unslash($_POST['nachricht'])) : ''); 
                    ?></textarea>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="status"><?php esc_html_e('Status', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <select name="status" id="status">
                        <?php $status_value = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : ''; ?>
                        <option value="AUSSTEHEND" <?php selected($status_value, 'AUSSTEHEND'); ?>><?php esc_html_e('Pending', 'mobile-refuel-table-reservation'); ?></option>
                        <option value="BESTÄTIGT" <?php selected($status_value, 'BESTÄTIGT'); ?>><?php esc_html_e('Confirmed', 'mobile-refuel-table-reservation'); ?></option>
                        <option value="ABGELEHNT" <?php selected($status_value, 'ABGELEHNT'); ?>><?php esc_html_e('Declined', 'mobile-refuel-table-reservation'); ?></option>
                    </select>
                </td>
            </tr>
            <tr id="send_email_row"> <th scope="row"><label for="send_confirmation_email"><?php esc_html_e('Send confirmation email to guest?', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <input type="checkbox" name="send_confirmation_email" id="send_confirmation_email" value="1" <?php checked(true); ?>> 
                    <span class="description"><?php esc_html_e('Only relevant if status is "Confirmed".', 'mobile-refuel-table-reservation'); ?></span>
                </td>
            </tr>
        </table>
        
        <input type="submit" name="mrtr_neu_submit" class="button button-primary" value="<?php esc_attr_e('Create Reservation', 'mobile-refuel-table-reservation'); ?>">
    </form>

    <aside class="mrtr-admin-hinweis-tile">
        <div class="mrtr-hinweis-header">
            <span class="mrtr-hinweis-icon">&#9888;</span>
            <h3><?php esc_html_e('Please Note – Manual Reservation', 'mobile-refuel-table-reservation'); ?></h3>
        </div>
        <p class="mrtr-hinweis-intro"><?php esc_html_e('As an administrator, you have extended rights. Please take care, the following special features apply to manual reservations:', 'mobile-refuel-table-reservation'); ?></p>
        <ul class="mrtr-hinweis-list">
            <li>
                <span class="mrtr-hinweis-badge mrtr-hinweis-badge--warn"><?php esc_html_e('Closed Days', 'mobile-refuel-table-reservation'); ?></span>
                <?php esc_html_e('Closed and excluded dates can also be selected. Check whether the day is closed to guests.', 'mobile-refuel-table-reservation'); ?>
            </li>
            <li>
                <span class="mrtr-hinweis-badge mrtr-hinweis-badge--warn"><?php esc_html_e('Overbooking', 'mobile-refuel-table-reservation'); ?></span>
                <?php esc_html_e('Fully booked time slots can also be selected. A reservation is possible even if no capacity is available.', 'mobile-refuel-table-reservation'); ?>
            </li>
            <li>
                <span class="mrtr-hinweis-badge mrtr-hinweis-badge--info"><?php esc_html_e('Capacity', 'mobile-refuel-table-reservation'); ?></span>
                <?php esc_html_e('The number of guests can exceed the standard capacity. Only enter accurate values.', 'mobile-refuel-table-reservation'); ?>
            </li>
            <li>
                <span class="mrtr-hinweis-badge mrtr-hinweis-badge--ok"><?php esc_html_e('Email', 'mobile-refuel-table-reservation'); ?></span>
                <?php esc_html_e('A confirmation email to the guest is only sent when the status is set to "Confirmed" and the option is activated.', 'mobile-refuel-table-reservation'); ?>
            </li>
        </ul>
    </aside>

    </div><!-- .mrtr-reservierung-layout -->
</div>

<?php
// Datepicker-Übersetzungen für das inline Script vorbereiten
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$current_lang = mrtr_get_current_language();
$month_names = mrtr_get_datepicker_month_names($current_lang);
$day_names = mrtr_get_datepicker_day_names($current_lang);
// phpcs:enable

// Inline Script erstellen
ob_start();
?>
jQuery(document).ready(function($) {
    // AJAX-Konfiguration für Verfügbarkeitsprüfung
    var mrtr_reservierungAjax = {
        ajax_url: '<?php echo esc_js(admin_url('admin-ajax.php')); ?>',
        times_nonce: '<?php echo esc_js(wp_create_nonce('get_available_times_nonce')); ?>',
        mrtr_reservierung_id: 0 // Keine Reservierungs-ID für neue Reservierung
    };
    
    // Wochentage-Konfiguration für JavaScript
    var wochentagZeiten = <?php echo wp_json_encode($wochentag_zeiten); ?>;
    var wochentagKeys = ['sonntag', 'montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag'];
    var zeitIntervall = <?php echo intval($intervall); ?>;
    
    // Array mit ausgeschlossenen Tagen für den Datepicker
    var ausgeschlosseneTage = <?php echo wp_json_encode($ausgeschlossene_tage_array); ?>;
    
    // Spezielle Tage-Konfiguration für JavaScript
    var spezielleTageKonfiguration = <?php echo wp_json_encode($spezielle_tage_konfiguration); ?>;
    
    // Datepicker-Übersetzungen basierend auf der aktuellen Plugin-Sprache
    var mrtrDatepickerTranslations = {
        monthNames: <?php echo wp_json_encode($month_names['full']); ?>,
        monthNamesShort: <?php echo wp_json_encode($month_names['short']); ?>,
        dayNames: <?php echo wp_json_encode($day_names['full']); ?>,
        dayNamesShort: <?php echo wp_json_encode($day_names['short']); ?>,
        dayNamesMin: <?php echo wp_json_encode($day_names['min']); ?>,
        currentLanguage: <?php echo wp_json_encode($current_lang); ?>
    };
    
    // Übersetzungen für JavaScript
    var mrtrTranslations = {
        uhrzeit_waehlen: <?php echo wp_json_encode(__('Select time', 'mobile-refuel-table-reservation')); ?>,
        keine_reservierungen_an_diesem_tag: <?php echo wp_json_encode(__('No reservations on this day', 'mobile-refuel-table-reservation')); ?>
    };
    
    // Überprüfung, ob ein Wochentag für Reservierungen deaktiviert ist
    function isWochentagDeaktiviert(date) {
        var wochentag = wochentagKeys[date.getDay()]; // getDay() gibt 0 für Sonntag zurück
        
        // Überprüfen, ob der Wochentag deaktiviert ist
        return !wochentagZeiten[wochentag] || wochentagZeiten[wochentag]['aktiv'] !== '1';
    }
    
    // Funktion zum Formatieren des Datums für die Anzeige (z.B. "17. Dezember 2025")
    function formatDateForDisplay(date) {
        if (!date) return '';
        var day = date.getDate();
        var monthIndex = date.getMonth();
        var year = date.getFullYear();
        var monthName = mrtrDatepickerTranslations.monthNames[monthIndex];
        return day + '. ' + monthName + ' ' + year;
    }
    
    // Funktion zum Konvertieren des Anzeigeformats zurück zu dd.mm.yyyy
    function convertDisplayToDbFormat(displayText) {
        // Format: "17. Dezember 2025" -> "17.12.2025"
        if (!displayText) return '';
        
        // Wenn bereits im Format dd.mm.yyyy oder dd.mm.yy (ohne Monatsnamen), direkt zurückgeben
        // Prüfe ob es Zahlen mit Punkten sind, nicht Monatsnamen
        if (displayText.indexOf('.') !== -1 && displayText.indexOf('-') === -1 && displayText.indexOf('. ') === -1) {
            // Prüfe ob es ein Monatsname enthalten ist (nicht nur Zahlen)
            var hasMonthName = false;
            for (var i = 0; i < mrtrDatepickerTranslations.monthNames.length; i++) {
                if (displayText.indexOf(mrtrDatepickerTranslations.monthNames[i]) !== -1) {
                    hasMonthName = true;
                    break;
                }
            }
            // Wenn kein Monatsname gefunden wurde, ist es bereits im richtigen Format
            if (!hasMonthName) {
                return displayText;
            }
        }
        
        // Versuche das Format mit Monatsnamen zu parsen
        var parts = displayText.split('. ');
        if (parts.length >= 2) {
            var day = parts[0];
            var monthYear = parts[1].split(' ');
            if (monthYear.length >= 2) {
                var monthName = monthYear[0];
                var year = monthYear[1];
                
                // Finde Monatsindex
                var monthIndex = mrtrDatepickerTranslations.monthNames.indexOf(monthName);
                if (monthIndex === -1) {
                    monthIndex = mrtrDatepickerTranslations.monthNamesShort.indexOf(monthName);
                }
                if (monthIndex !== -1) {
                    var month = (monthIndex + 1).toString().padStart(2, '0');
                    return day.padStart(2, '0') + '.' + month + '.' + year;
                }
            }
        }
        return displayText; // Fallback
    }
    
    // Datepicker konfigurieren
    var $datepicker = $(".datepicker");
    
    // Speichere das Anzeigeformat, damit wir es nach dem Schließen wiederherstellen können
    var savedDisplayFormat = null;
    var datepickerIsOpening = false; // Flag um zu verhindern, dass change-Handler während des Öffnens aktiv ist
    
    // Bestimme Datumsformat und firstDay basierend auf Sprache
    var dateFormat = 'dd.mm.yy';
    var firstDay = 1; // Montag
    if (mrtrDatepickerTranslations.currentLanguage === 'en_US_AMPM') {
        dateFormat = 'mm/dd/yy';
        firstDay = 0; // Sonntag
    }
    
    $datepicker.datepicker({
        dateFormat: dateFormat,
        minDate: 0, // Keine Termine in der Vergangenheit
        firstDay: firstDay,
        showOn: 'focus', // Nur beim Fokus/Klick anzeigen
        position: { my: 'left top', at: 'left bottom', collision: 'flip' },
        monthNames: mrtrDatepickerTranslations.monthNames,
        monthNamesShort: mrtrDatepickerTranslations.monthNamesShort,
        dayNames: mrtrDatepickerTranslations.dayNames,
        dayNamesShort: mrtrDatepickerTranslations.dayNamesShort,
        dayNamesMin: mrtrDatepickerTranslations.dayNamesMin,
        beforeShow: function(input, inst) {
            // Setze Flag, dass Datepicker geöffnet wird
            datepickerIsOpening = true;
            
            // Beim Öffnen des Datepickers: Anzeigeformat zurück zu dd-mm-yy konvertieren
            var displayValue = $(input).val();
            if (displayValue && displayValue.indexOf('. ') !== -1) {
                // Speichere das Anzeigeformat
                savedDisplayFormat = displayValue;
                // Es ist im Anzeigeformat, konvertiere zurück
                var dbFormat = convertDisplayToDbFormat(displayValue);
                if (dbFormat && dbFormat !== displayValue) {
                    // Setze das Datum im Datepicker (verwendet internes Format)
                    var dateObj = $.datepicker.parseDate('dd.mm.yy', dbFormat);
                    if (dateObj) {
                        $(input).datepicker('setDate', dateObj);
                        // Setze das DB-Format für den Datepicker
                        $(input).val(dbFormat);
                    }
                }
            } else {
                savedDisplayFormat = null;
            }
            
            // Reset Flag nach kurzer Verzögerung
            setTimeout(function() {
                datepickerIsOpening = false;
            }, 100);
        },
        onClose: function(dateText, inst) {
            // Beim Schließen des Datepickers
            var selectedDate = $(this).datepicker('getDate');
            if (selectedDate) {
                // Wenn ein Datum ausgewählt wurde, formatiere es im Anzeigeformat
                var displayFormat = formatDateForDisplay(selectedDate);
                $(this).val(displayFormat);
            } else if (savedDisplayFormat) {
                // Wenn kein Datum ausgewählt wurde, Anzeigeformat wiederherstellen
                $(this).val(savedDisplayFormat);
            }
            savedDisplayFormat = null;
        },
        beforeShowDay: function(date) {
            // Datum in das Format YYYY-MM-DD konvertieren
            var dateString = $.datepicker.formatDate('yy-mm-dd', date);
            
            // Überprüfen, ob das Datum in der Liste der ausgeschlossenen Tage ist
            var isExcluded = ($.inArray(dateString, ausgeschlosseneTage) != -1);
            
            // Überprüfen, ob der Wochentag deaktiviert ist
            var isDeaktiviert = isWochentagDeaktiviert(date);
            
            // CSS-Klassen für Styling
            var cssClass = '';
            if (isExcluded) cssClass = 'ausgeschlossener-tag';
            if (isDeaktiviert) cssClass = 'deaktivierter-wochentag';
            
            // Wenn true zurückgegeben wird, ist der Tag auswählbar, wenn false, dann nicht
            return [!isExcluded && !isDeaktiviert, cssClass];
        },
        onSelect: function(dateText, inst) {
            // Datum im YYYY-MM-DD Format für die Prüfung spezieller Tage
            var selectedDate = $(this).datepicker('getDate');
            if (!selectedDate) return;
            
            var dateStringYMD = $.datepicker.formatDate('yy-mm-dd', selectedDate);
            var wochentag = wochentagKeys[selectedDate.getDay()];
            
            // Anzeigeformat setzen (z.B. "17. Dezember 2025")
            // Verwende setTimeout um sicherzustellen, dass der Datepicker das Datum gesetzt hat
            setTimeout(function() {
                var displayFormat = formatDateForDisplay(selectedDate);
                $datepicker.val(displayFormat);
            }, 10);
            
            // Uhrzeiten für den ausgewählten Tag generieren (berücksichtigt spezielle Tage)
            generiereUhrzeiten(wochentag, dateStringYMD);
        }
    });
    
    
    // Event-Handler: Stelle das Anzeigeformat wieder her, wenn der Datepicker das Format ändert
    // Aber nur wenn der Datepicker nicht gerade geöffnet wird
    $datepicker.on('change blur', function() {
        // Überspringe, wenn Datepicker gerade geöffnet wird
        if (datepickerIsOpening) {
            return;
        }
        
        var currentValue = $(this).val();
        // Wenn das Format dd.mm.yyyy oder dd.mm.yy ist (nicht unser Anzeigeformat mit Monatsnamen), konvertiere es
        if (currentValue && currentValue.indexOf('.') !== -1 && currentValue.indexOf('. ') === -1) {
            // Format: dd.mm.yyyy oder dd.mm.yy
            var parts = currentValue.split('.');
            if (parts.length === 3) {
                var day = parseInt(parts[0], 10);
                var month = parseInt(parts[1], 10) - 1;
                var yearStr = parts[2];
                var year = (yearStr.length === 2) ? parseInt('20' + yearStr, 10) : parseInt(yearStr, 10);
                var date = new Date(year, month, day);
                if (date && !isNaN(date.getTime())) {
                    var displayFormat = formatDateForDisplay(date);
                    $(this).val(displayFormat);
                }
            }
        }
    });
    
    // Beim Laden der Seite: Initiales Datum sofort formatieren
    // WICHTIG: setDate() NICHT beim Laden aufrufen, da dies den Datepicker automatisch anzeigen kann
    var initialValue = $datepicker.val();
    if (initialValue && initialValue.indexOf('.') !== -1) {
        // Versuche das Datum zu parsen (Format: dd.mm.yyyy oder dd.mm.yy)
        var parts = initialValue.split('.');
        if (parts.length === 3) {
            var day = parseInt(parts[0], 10);
            var month = parseInt(parts[1], 10) - 1; // Monate sind 0-basiert
            var yearStr = parts[2];
            // Unterstütze sowohl yy als auch yyyy
            var year = (yearStr.length === 2) ? parseInt('20' + yearStr, 10) : parseInt(yearStr, 10);
            var initialDate = new Date(year, month, day);
            if (initialDate && !isNaN(initialDate.getTime())) {
                var displayFormat = formatDateForDisplay(initialDate);
                // Setze nur das Anzeigeformat, NICHT setDate() beim Laden
                // setDate() wird nur beim Öffnen des Datepickers aufgerufen
                $datepicker.val(displayFormat);
                // Speichere das Datum intern für den Datepicker, ohne es anzuzeigen
                $datepicker.data('datepicker-internal-date', initialDate);
            }
        }
    }
    
    // Stelle sicher, dass der Datepicker beim ersten Öffnen das gespeicherte Datum verwendet
    $datepicker.on('focus', function() {
        var savedDate = $(this).data('datepicker-internal-date');
        if (savedDate) {
            // Setze das Datum erst beim Öffnen, nicht beim Laden
            $(this).datepicker('setDate', savedDate);
            $(this).removeData('datepicker-internal-date');
        }
    });
    
    // Beim Submit: Datum zurück zu dd.mm.yyyy konvertieren
    $('form').on('submit', function(e) {
        var displayValue = $datepicker.val();
        if (!displayValue) return;
        
        // Konvertiere Anzeigeformat (z.B. "16. Dezember 2025") zu dd.mm.yyyy
        var dbFormat = convertDisplayToDbFormat(displayValue);
        
        // Stelle sicher, dass das Format korrekt ist (dd.mm.yyyy oder dd.mm.yy)
        // Prüfe ob es noch im Anzeigeformat ist (enthält Monatsnamen)
        if (dbFormat) {
            var hasMonthName = false;
            for (var i = 0; i < mrtrDatepickerTranslations.monthNames.length; i++) {
                if (dbFormat.indexOf(mrtrDatepickerTranslations.monthNames[i]) !== -1) {
                    hasMonthName = true;
                    break;
                }
            }
            if (hasMonthName) {
                // Falls noch im Anzeigeformat, nochmal konvertieren
                dbFormat = convertDisplayToDbFormat(dbFormat);
            }
        }
        
        // Setze das DB-Format für den Submit (immer, auch wenn gleich)
        if (dbFormat) {
            $datepicker.val(dbFormat);
        }
    });
    
    // Funktion zum Generieren der Uhrzeiten basierend auf dem Wochentag und speziellen Tagen
    // Verwendet jetzt AJAX für Verfügbarkeitsprüfung
    function generiereUhrzeiten(wochentag, dateStringYMD) {
        var $uhrzeit = $('#uhrzeit');
        var $personen = $('#personen');
        var personenAnzahl = $personen.val() || 2;
        
        // Zeige Ladeanzeige
        $uhrzeit.empty();
        $uhrzeit.append('<option value="">-- <?php echo esc_js(__('Loading times...', 'mobile-refuel-table-reservation')); ?> --</option>');
        
        // Datum für AJAX - kann im Anzeigeformat (z.B. "17. Dezember 2025") oder dd.mm.yyyy sein
        var dateInput = $('#datum').val();
        var dateForAjax = dateInput;
        
        // Wenn es im Anzeigeformat ist, konvertiere zu dd.mm.yyyy
        if (dateInput && dateInput.indexOf('. ') !== -1) {
            dateInput = convertDisplayToDbFormat(dateInput);
        }
        
        // Konvertiere dd.mm.yyyy zu d.m.Y Format für die AJAX-Funktion (falls nötig)
        if (dateInput && dateInput.indexOf('.') !== -1) {
            var parts = dateInput.split('.');
            if (parts.length === 3) {
                var day = parseInt(parts[0], 10);
                var month = parseInt(parts[1], 10);
                var yearStr = parts[2];
                // Jahr: yy zu yyyy
                var year = (yearStr.length === 2) ? parseInt('20' + yearStr, 10) : parseInt(yearStr, 10);
                
                // Format: d.m.Y (Tag und Monat ohne führende Nullen)
                dateForAjax = day + '.' + month + '.' + year;
            }
        }
        
        // AJAX-Aufruf für Verfügbarkeitsprüfung
        $.ajax({
            url: mrtr_reservierungAjax.ajax_url,
            type: 'POST',
            data: {
                action: 'mrtr_get_available_times',
                datum: dateForAjax,
                personen: personenAnzahl,
                exclude_mrtr_reservierung_id: 0, // Keine Reservierung auszuschließen
                nonce: mrtr_reservierungAjax.times_nonce
            },
            success: function(response) {
                if (response.success) {
                    // HTML-Optionen aus der Antwort parsen
                    var $options = $(response.data);
                    $uhrzeit.empty();
                    
                    // Optionen hinzufügen
                    $options.each(function() {
                        var $option = $(this);
                        var optionValue = $option.val();
                        var optionText = $option.text();
                        var isDisabled = $option.is(':disabled');
                        
                        if (optionValue) {
                            $uhrzeit.append('<option value="' + optionValue + '" ' + (isDisabled ? 'disabled' : '') + '>' + optionText + '</option>');
                        } else {
                            // Erste Option (Uhrzeit wählen)
                            $uhrzeit.append('<option value="">' + optionText + '</option>');
                        }
                    });
                } else {
                    $uhrzeit.empty();
                    $uhrzeit.append('<option value="">-- ' + (response.data || '<?php echo esc_js(__('Error loading', 'mobile-refuel-table-reservation')); ?>') + ' --</option>');
                }
            },
            error: function() {
                $uhrzeit.empty();
                $uhrzeit.append('<option value="">-- <?php echo esc_js(__('Error loading times', 'mobile-refuel-table-reservation')); ?> --</option>');
            }
        });
    }
    
    // Bei Änderung der Personenanzahl Uhrzeiten neu laden
    $('#personen').on('change', function() {
        if ($('#datum').val()) {
            var selectedDate = $('.datepicker').datepicker('getDate');
            if (selectedDate) {
                var dateStringYMD = $.datepicker.formatDate('yy-mm-dd', selectedDate);
                var wochentag = wochentagKeys[selectedDate.getDay()];
                generiereUhrzeiten(wochentag, dateStringYMD);
            }
        }
    });
    
    // Initial Uhrzeiten laden, falls bereits ein Datum ausgewählt ist
    if ($('#datum').val()) {
        var dateInput = $('#datum').val();
        var dateToParse = dateInput;
        
        // Wenn es im Anzeigeformat ist, konvertiere zu dd.mm.yyyy
        if (dateInput && dateInput.indexOf('. ') !== -1) {
            dateToParse = convertDisplayToDbFormat(dateInput);
        }
        
        // Versuche das Datum zu parsen (Format: dd.mm.yyyy oder dd.mm.yy)
        if (dateToParse && dateToParse.indexOf('.') !== -1) {
            var dateParts = dateToParse.split('.');
            if (dateParts.length === 3) {
                // Konvertiere dd.mm.yyyy zu Date-Objekt
                var day = parseInt(dateParts[0], 10);
                var month = parseInt(dateParts[1], 10) - 1; // Monate sind 0-basiert
                var yearStr = dateParts[2];
                var year = (yearStr.length === 2) ? parseInt('20' + yearStr, 10) : parseInt(yearStr, 10);
                var selectedDate = new Date(year, month, day);
                
                if (selectedDate && !isNaN(selectedDate.getTime())) {
                    // Datum im YYYY-MM-DD Format für die Prüfung spezieller Tage
                    var dateStringYMD = $.datepicker.formatDate('yy-mm-dd', selectedDate);
                    var wochentag = wochentagKeys[selectedDate.getDay()];
                    generiereUhrzeiten(wochentag, dateStringYMD);
                }
            }
        }
    }

    // Show/hide email checkbox based on status
    $('#status').on('change', function() {
        if ($(this).val() === 'BESTÄTIGT') {
            $('#send_email_row').show();
        } else {
            $('#send_email_row').hide();
        }
    }).trigger('change'); // Trigger on page load to set initial state

});
<?php
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable for inline script output
$mrtr_inline_js = ob_get_clean();
wp_add_inline_script('mrtr-neue-reservierung-script', $mrtr_inline_js);

