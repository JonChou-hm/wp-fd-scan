<?php
// admin/reservierung-bearbeiten.php
if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-lokale Variablen

// Scripts über WordPress API laden
wp_enqueue_script('jquery-ui-datepicker');
wp_enqueue_style('jquery-ui');

// Script für Reservierung bearbeiten registrieren
wp_register_script('mrtr-reservierung-bearbeiten-script', false, array('jquery', 'jquery-ui-datepicker'), '1.0.0', true);
wp_enqueue_script('mrtr-reservierung-bearbeiten-script');

// Separates CSS für diese Seite laden
wp_enqueue_style(
    'mrtr-reservierung-bearbeiten-style',
    plugin_dir_url(__FILE__) . '../css/reservierung-bearbeiten.css',
    array(),
    '1.0'
);

// Dynamische CSS-Variablen als Inline-Style hinzufügen
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$dynamic_css_edit = "
    :root {
        --reservierung-container-bg: " . esc_html(get_option('mrtr_container_background', '#ffffff')) . ";
        --reservierung-text-color: " . esc_html(get_option('mrtr_text_color', '#000000')) . ";
        --reservierung-button-color: " . esc_html(get_option('mrtr_button_color', '#2271b1')) . ";
        --reservierung-button-hover: " . esc_html(get_option('mrtr_button_hover', '#135e96')) . ";
        --reservierung-input-text-color: #000000;
        --reservierung-active-color: " . esc_html(get_option('mrtr_button_color', '#2271b1')) . ";
    }
";
wp_add_inline_style('mrtr-reservierung-bearbeiten-style', $dynamic_css_edit);


// Wochentage und Zeiten aus der Datenbank laden (für beforeShowDay Logik)
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$wochentag_zeiten_config = get_option('mrtr_wochentag_zeiten', []);
$intervall = intval(get_option('mrtr_intervall', 30));
$ausgeschlossene_tage_config = get_option('mrtr_ausgeschlossene_tage', '');
// Spezielle Tage-Konfiguration laden
$default_map = mrtr_get_default_settings_map();
$spezielle_tage_konfiguration = mrtr_get_option('mrtr_spezielle_tage_konfiguration', $default_map['mrtr_spezielle_tage_konfiguration']);
$max_personen_einstellung = get_option('mrtr_max_personen', 20);

// Ausgeschlossene Tage in Array umwandeln (YYYY-MM-DD Format)
$ausgeschlossene_tage_array_config = array();
$ausgeschlossene_tage_formatiert = array();
if (!empty($ausgeschlossene_tage_config)) {
    $ausgeschlossene_tage_array_config = explode("\n", str_replace("\r", "", $ausgeschlossene_tage_config));
    $ausgeschlossene_tage_array_config = array_map('trim', $ausgeschlossene_tage_array_config);
    $ausgeschlossene_tage_array_config = array_filter($ausgeschlossene_tage_array_config); // Leere Zeilen entfernen
    
    // Daten formatieren für die Anzeige
    foreach ($ausgeschlossene_tage_array_config as $datum_raw) {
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

global $mrtr_db_reservierungen; // Sicherstellen, dass die Variable verfügbar ist

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$reservierung = $mrtr_db_reservierungen->reservierung_holen($id); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if (!$reservierung) {
    echo '<div class="notice notice-error"><p>' . esc_html__('Reservation not found.', 'mobile-refuel-table-reservation') . '</p></div>';
    return;
}

// Formular abgeschickt
if (isset($_POST['mrtr_bearbeiten_submit'])) {
    // Nonce überprüfen
    check_admin_referer('mrtr_bearbeiten_' . $id);

    // Daten sammeln
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $telefon = isset($_POST['telefon']) ? sanitize_text_field(wp_unslash($_POST['telefon'])) : '';
    $datum_input = isset($_POST['datum']) ? sanitize_text_field(wp_unslash($_POST['datum'])) : ''; // Kommt jetzt als dd-mm-yy
    $uhrzeit_raw = isset($_POST['uhrzeit']) ? sanitize_text_field(wp_unslash($_POST['uhrzeit'])) : '';
    // Konvertiere Zeit von 12h-Format (falls vorhanden) zu 24h-Format für DB
    $uhrzeit = mrtr_parse_time_12h($uhrzeit_raw);
    $personen = isset($_POST['personen']) ? intval(wp_unslash($_POST['personen'])) : 0;
    $nachricht = isset($_POST['nachricht']) ? sanitize_textarea_field(wp_unslash($_POST['nachricht'])) : '';
    // phpcs:enable
    $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';

    // Datum von dd.mm.yyyy (aus Datepicker) in YYYY-MM-DD (für DB) umwandeln
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $datum_mysql = $reservierung->datum; // Standardwert falls Umwandlung fehlschlägt
    if (!empty($datum_input)) {
        // Versuche verschiedene Formate: dd.mm.yyyy, dd.mm.yy, mm/dd/yyyy (US), dd-mm-yy (Fallback)
        $current_lang = mrtr_get_option('mrtr_language', 'en_US');
        $dt_obj = DateTime::createFromFormat('d.m.Y', $datum_input); // dd.mm.yyyy (z.B. 16.12.2025)
        if ($dt_obj === false) {
            $dt_obj = DateTime::createFromFormat('d.m.y', $datum_input); // dd.mm.yy (z.B. 16.12.25)
        }
        // US-Format: mm/dd/yyyy oder mm/dd/yy
        if ($dt_obj === false && $current_lang === 'en_US_AMPM') {
            $dt_obj = DateTime::createFromFormat('m/d/Y', $datum_input); // mm/dd/yyyy
        }
        if ($dt_obj === false && $current_lang === 'en_US_AMPM') {
            $dt_obj = DateTime::createFromFormat('m/d/y', $datum_input); // mm/dd/yy
        }
        if ($dt_obj === false) {
            $dt_obj = DateTime::createFromFormat('d-m-y', $datum_input); // Fallback: dd-mm-yy
        }
        if ($dt_obj === false) {
            $dt_obj = DateTime::createFromFormat('d-m-Y', $datum_input); // Fallback: dd-mm-yyyy
        }
        if ($dt_obj !== false) {
            $datum_mysql = $dt_obj->format('Y-m-d');
        } else {
    // phpcs:enable
            // Fehlerbehandlung, falls das Datum ungültig ist
            echo '<div class="notice notice-error"><p>' . esc_html__('Invalid date format submitted. Changes to the date may not have been saved.', 'mobile-refuel-table-reservation') . '</p></div>';
        }
    }


    // In die Datenbank aktualisieren
    global $wpdb;
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $tabellen_name = $wpdb->prefix . 'reservierungen';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-specific table
    $erfolg = $wpdb->update(
        $tabellen_name,
        array(
            'name' => $name,
            'email' => $email,
            'telefon' => $telefon,
            'datum' => $datum_mysql, // Konvertiertes Datum
            'uhrzeit' => $uhrzeit,
            'personen' => $personen,
            'nachricht' => $nachricht,
            'status' => $status
        ),
        array('id' => $id),
        array('%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s'), // Format für Daten
        array('%d')  // Format für WHERE-Klausel
    );

    if ($erfolg !== false) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Reservation successfully updated.', 'mobile-refuel-table-reservation') . '</p></div>';
        // Daten neu laden, um die Änderungen im Formular anzuzeigen
        $reservierung = $mrtr_db_reservierungen->reservierung_holen($id);
    } else {
        echo '<div class="notice notice-error"><p>' . esc_html__('Error updating the reservation.', 'mobile-refuel-table-reservation') . '</p></div>';
    }
}
?>

<div class="wrap mrtr-admin-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('Edit Reservation', 'mobile-refuel-table-reservation'); ?></h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen')); ?>" class="page-title-action"><?php esc_html_e('Back to list', 'mobile-refuel-table-reservation'); ?></a>
    
    <hr class="wp-header-end">

    <div class="mrtr-reservierung-layout">

    <form method="post" action="">
        <?php wp_nonce_field('mrtr_bearbeiten_' . $id); ?>
        
        <table class="form-table mrtr-neue-reservierung-form-table">
            <tr>
                <th scope="row"><label for="name"><?php esc_html_e('Name', 'mobile-refuel-table-reservation'); ?></label></th>
                <td><input name="name" id="name" type="text" value="<?php echo esc_attr($reservierung->name); ?>" class="regular-text" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="email"><?php esc_html_e('Email', 'mobile-refuel-table-reservation'); ?></label></th>
                <td><input name="email" id="email" type="email" value="<?php echo esc_attr($reservierung->email); ?>" class="regular-text" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="telefon"><?php esc_html_e('Phone', 'mobile-refuel-table-reservation'); ?></label></th>
                <td><input name="telefon" id="telefon" type="text" value="<?php echo esc_attr($reservierung->telefon); ?>" class="regular-text" required></td>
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
                <th scope="row"><label for="personen"><?php esc_html_e('Number of Guests', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <div class="mrtr-personen-combobox">
                        <div style="position: relative; display: inline-block;">
                            <input type="number" disabled value="<?php echo esc_attr($reservierung->personen); ?>" class="mrtr-personen-input" tabindex="-1" aria-hidden="true">
                            <div class="mrtr-pro-lock-input" title="<?php esc_attr_e('Free text entry is a Pro feature', 'mobile-refuel-table-reservation'); ?>">&#128142;</div>
                        </div>
                        <select name="personen" id="personen" class="mrtr-personen-preset" required>
                            <?php // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Loop variable
                            for ($i = 1; $i <= $max_personen_einstellung; $i++) : ?>
                                <option value="<?php echo esc_attr($i); ?>" <?php selected($reservierung->personen, $i); ?>><?php echo esc_html($i); ?></option>
                            <?php endfor;
                            // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
                        </select>
                    </div>
                </td>
            </tr>
            <tr>
				<th scope="row"><label for="datum"><?php esc_html_e('Date', 'mobile-refuel-table-reservation'); ?></label></th>
				<td>
					<?php
					// Datum von YYYY-MM-DD (DB) zu dd.mm.yyyy (europäische Schreibweise) konvertieren
					$anzeige_datum = '';
					if (!empty($reservierung->datum)) {
						$dt_obj_anzeige = DateTime::createFromFormat('Y-m-d', $reservierung->datum);
						if ($dt_obj_anzeige !== false) {
							$anzeige_datum = $dt_obj_anzeige->format('d.m.Y'); // dd.mm.yyyy (z.B. 16.12.2025)
						} else {
							$anzeige_datum = $reservierung->datum; // Fallback
						}
					}
					?>
					<input name="datum" id="datum" type="text" value="<?php echo esc_attr($anzeige_datum); ?>" class="datepicker regular-text" required autocomplete="off">
					 <?php if (!empty($ausgeschlossene_tage_array_config)): ?>
						<p class="description"><?php echo esc_html(esc_html__('Note: The following days are excluded:', 'mobile-refuel-table-reservation') . ' ' . implode(', ', $ausgeschlossene_tage_formatiert)); ?></p>
					<?php endif; ?>
				</td>
			</tr>
            <tr>
                <th scope="row"><label for="uhrzeit"><?php esc_html_e('Time', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <select name="uhrzeit" id="uhrzeit" required>
                        <option value="">-- <?php esc_html_e('Select time', 'mobile-refuel-table-reservation'); ?> --</option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="nachricht"><?php esc_html_e('Message', 'mobile-refuel-table-reservation'); ?></label></th>
                <td><textarea name="nachricht" id="nachricht" rows="5" cols="50"><?php echo esc_textarea($reservierung->nachricht); ?></textarea></td>
            </tr>
            <tr>
                <th scope="row"><label for="status"><?php esc_html_e('Status', 'mobile-refuel-table-reservation'); ?></label></th>
                <td>
                    <select name="status" id="status">
                        <option value="AUSSTEHEND" <?php selected($reservierung->status, 'AUSSTEHEND'); ?>><?php esc_html_e('Pending', 'mobile-refuel-table-reservation'); ?></option>
                        <option value="BESTÄTIGT" <?php selected($reservierung->status, 'BESTÄTIGT'); ?>><?php esc_html_e('Confirmed', 'mobile-refuel-table-reservation'); ?></option>
                        <option value="ABGELEHNT" <?php selected($reservierung->status, 'ABGELEHNT'); ?>><?php esc_html_e('Declined', 'mobile-refuel-table-reservation'); ?></option>
                    </select>
                </td>
            </tr>
        </table>
        
        <input type="submit" name="mrtr_bearbeiten_submit" class="button button-primary" value="<?php esc_attr_e('Save Changes', 'mobile-refuel-table-reservation'); ?>">
    </form>

    <aside class="mrtr-admin-hinweis-tile">
        <div class="mrtr-hinweis-header">
            <span class="mrtr-hinweis-icon">&#9888;</span>
            <h3><?php esc_html_e('Please Note – Edit Reservation', 'mobile-refuel-table-reservation'); ?></h3>
        </div>
        <p class="mrtr-hinweis-intro"><?php esc_html_e('As an administrator, you have extended rights. Please take care, the following special features apply when editing reservations:', 'mobile-refuel-table-reservation'); ?></p>
        <ul class="mrtr-hinweis-list">
            <li>
                <span class="mrtr-hinweis-badge mrtr-hinweis-badge--warn"><?php esc_html_e('Closed Days', 'mobile-refuel-table-reservation'); ?></span>
                <?php esc_html_e('Closed and excluded dates can also be selected. Check whether the day is closed to guests.', 'mobile-refuel-table-reservation'); ?>
            </li>
            <li>
                <span class="mrtr-hinweis-badge mrtr-hinweis-badge--warn"><?php esc_html_e('Overbooking', 'mobile-refuel-table-reservation'); ?></span>
                <?php esc_html_e('Fully booked time slots can also be selected. Changes are possible even if no capacity is available.', 'mobile-refuel-table-reservation'); ?>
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
// Inline Script erstellen
ob_start();
?>
jQuery(document).ready(function($) {
    // AJAX-Konfiguration für Verfügbarkeitsprüfung
    var mrtr_reservierungAjax = {
        ajax_url: '<?php echo esc_js(admin_url('admin-ajax.php')); ?>',
        times_nonce: '<?php echo esc_js(wp_create_nonce('get_available_times_nonce')); ?>',
        mrtr_reservierung_id: <?php echo intval($id); ?> // Aktuelle Reservierungs-ID (0 für neue Reservierung)
    };
    
    // Wochentage-Konfiguration für JavaScript (aus PHP übernommen)
    var wochentagZeiten = <?php echo wp_json_encode($wochentag_zeiten_config); ?>;
    var wochentagKeys = ['sonntag', 'montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag'];
    var zeitIntervall = <?php echo intval($intervall); ?>;
    
    // Array mit ausgeschlossenen Tagen für den Datepicker
    var ausgeschlosseneTage = <?php echo wp_json_encode($ausgeschlossene_tage_array_config); ?>;
    
    // Spezielle Tage-Konfiguration für JavaScript
    var spezielleTageKonfiguration = <?php echo wp_json_encode($spezielle_tage_konfiguration); ?>;

    // Datepicker-Übersetzungen basierend auf der aktuellen Plugin-Sprache
    <?php
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $current_lang = mrtr_get_current_language();
    $month_names = mrtr_get_datepicker_month_names($current_lang);
    $day_names = mrtr_get_datepicker_day_names($current_lang);
    // phpcs:enable
    ?>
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
        if (displayText.indexOf('.') !== -1 && displayText.indexOf('-') === -1) {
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
        minDate: null, // Im Bearbeitungsmodus auch vergangene Termine erlauben/anzeigen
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
            var $input = $(this);
            setTimeout(function() {
                var displayFormat = formatDateForDisplay(selectedDate);
                $input.val(displayFormat);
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
    // Das PHP gibt bereits dd.mm.yyyy zurück, wir müssen es parsen und formatieren
    // WICHTIG: setDate() NICHT beim Laden aufrufen, da dies den Datepicker automatisch anzeigen kann
    var initialValue = $datepicker.val();
    if (initialValue && initialValue.indexOf('.') !== -1) {
        // Versuche das Datum zu parsen (Format: dd.mm.yyyy oder dd.mm.yy)
        var parts = initialValue.split('.');
        if (parts.length === 3) {
            var day = parseInt(parts[0], 10);
            var month = parseInt(parts[1], 10) - 1; // Monate sind 0-basiert
            var yearStr = parts[2];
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
    
    // Funktion zum Normalisieren der Uhrzeit auf HH:MM Format (Sekunden entfernen)
    function normalizeTime(timeStr) {
        if (!timeStr) return '';
        // Wenn Sekunden vorhanden sind (Format: HH:MM:SS), nur HH:MM zurückgeben
        if (timeStr.length > 5) {
            return timeStr.substring(0, 5);
        }
        return timeStr;
    }
    
    // Funktion zum Generieren der Uhrzeiten basierend auf dem Wochentag und speziellen Tagen
    // Verwendet jetzt AJAX für Verfügbarkeitsprüfung
    function generiereUhrzeiten(wochentag, dateStringYMD) {
        var $uhrzeit = $('#uhrzeit');
        var currentUhrzeit = normalizeTime($uhrzeit.data('current-value') || '');
        var $personen = $('#personen');
        var personenAnzahl = $personen.val() || 2;
        
        // Zeige Ladeanzeige
        $uhrzeit.empty();
        $uhrzeit.append('<option value="">-- <?php esc_html_e('Loading times...', 'mobile-refuel-table-reservation'); ?> --</option>');
        
        // Datum für AJAX - kann im Anzeigeformat (z.B. "17. Dezember 2025") oder dd.mm.yyyy sein
        var dateInput = $('#datum').val();
        var dateForAjax = dateInput;
        
        // Wenn es im Anzeigeformat ist, konvertiere zu dd.mm.yyyy
        if (dateInput && dateInput.indexOf('. ') !== -1) {
            dateInput = convertDisplayToDbFormat(dateInput);
        }
        
        // Konvertiere dd.mm.yyyy zu d.m.Y Format für die AJAX-Funktion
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
                exclude_mrtr_reservierung_id: mrtr_reservierungAjax.reservierung_id, // Aktuelle Reservierung ausschließen
                nonce: mrtr_reservierungAjax.times_nonce
            },
            success: function(response) {
                if (response.success) {
                    // HTML-Optionen aus der Antwort parsen
                    var $options = $(response.data);
                    $uhrzeit.empty();
                    
                    // Optionen hinzufügen und aktuelle Uhrzeit vorauswählen
                    $options.each(function() {
                        var $option = $(this);
                        var optionValue = $option.val();
                        var optionText = $option.text();
                        var isDisabled = $option.is(':disabled');
                        var isSelected = (!isDisabled && normalizeTime(optionValue) === currentUhrzeit) ? 'selected' : '';
                        
                        if (optionValue) {
                            $uhrzeit.append('<option value="' + optionValue + '" ' + (isDisabled ? 'disabled' : '') + ' ' + isSelected + '>' + optionText + '</option>');
                        } else {
                            // Erste Option (Uhrzeit wählen)
                            $uhrzeit.append('<option value="">' + optionText + '</option>');
                        }
                    });
                    
                    // Falls die aktuelle Uhrzeit nicht in der Liste ist, sie trotzdem hinzufügen
                    if (currentUhrzeit && !$uhrzeit.find('option[value="' + currentUhrzeit + '"]').length) {
                        $uhrzeit.append('<option value="' + currentUhrzeit + '" selected>' + currentUhrzeit + '</option>');
                    }
                } else {
                    $uhrzeit.empty();
                    $uhrzeit.append('<option value="">-- ' + (response.data || '<?php esc_html_e('Error loading', 'mobile-refuel-table-reservation'); ?>') + ' --</option>');
                    // Aktuelle Uhrzeit trotzdem hinzufügen falls vorhanden
                    if (currentUhrzeit) {
                        $uhrzeit.append('<option value="' + currentUhrzeit + '" selected>' + currentUhrzeit + '</option>');
                    }
                }
            },
            error: function() {
                $uhrzeit.empty();
                $uhrzeit.append('<option value="">-- <?php esc_html_e('Error loading times', 'mobile-refuel-table-reservation'); ?> --</option>');
                // Aktuelle Uhrzeit trotzdem hinzufügen falls vorhanden
                if (currentUhrzeit) {
                    $uhrzeit.append('<option value="' + currentUhrzeit + '" selected>' + currentUhrzeit + '</option>');
                }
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
                    
                    // Aktuelle Uhrzeit aus der DB für die Vorauswahl speichern
                    <?php
                    // Uhrzeit auf HH:MM Format reduzieren (Sekunden entfernen) und dann basierend auf Sprache formatieren
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in template
                    $uhrzeit_raw = $reservierung->uhrzeit;
                    if (strlen($uhrzeit_raw) > 5) {
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in template
                        $uhrzeit_raw = substr($uhrzeit_raw, 0, 5); // Nur erste 5 Zeichen (HH:MM)
                    }
                    // Formatiere Zeit basierend auf aktueller Sprache
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in template
                    $uhrzeit_formatiert = mrtr_format_time($uhrzeit_raw, $current_lang);
                    ?>
                    $('#uhrzeit').data('current-value', '<?php echo esc_js($uhrzeit_raw); ?>'); // Immer 24h für Vergleich
                    $('#uhrzeit').data('current-display', '<?php echo esc_js($uhrzeit_formatiert); ?>'); // Formatierte Anzeige
                    
                    generiereUhrzeiten(wochentag, dateStringYMD);
                }
            }
        }
    }
});
<?php
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable for inline script output
$mrtr_inline_js_edit = ob_get_clean();
wp_add_inline_script('mrtr-reservierung-bearbeiten-script', $mrtr_inline_js_edit);
?>