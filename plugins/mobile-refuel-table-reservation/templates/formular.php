<?php
// templates/formular.php
// Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}

// Wochentage als Array für JavaScript und PHP
$mrtr_wochentage_keys = ['sonntag', 'montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag'];

// Tagesweise Einstellungen aus der Datenbank laden
$mrtr_wochentag_zeiten = get_option('mrtr_wochentag_zeiten', []);
$mrtr_intervall = get_option('mrtr_intervall', 30);

// Standardwerte falls noch keine Einstellungen vorhanden
$mrtr_standard_beginn = '11:00';
$mrtr_standard_ende = '22:00';

// Stellen Sie sicher, dass für jeden Wochentag Werte vorhanden sind
foreach ($mrtr_wochentage_keys as $mrtr_tag_key) {
    if (!isset($mrtr_wochentag_zeiten[$mrtr_tag_key])) {
        $mrtr_wochentag_zeiten[$mrtr_tag_key] = [
            'aktiv' => '1',
            'beginn' => $mrtr_standard_beginn,
            'ende' => $mrtr_standard_ende
        ];
    } else {
        // Sicherstellen, dass alle Keys existieren
        if (!isset($mrtr_wochentag_zeiten[$mrtr_tag_key]['aktiv'])) $mrtr_wochentag_zeiten[$mrtr_tag_key]['aktiv'] = '1';
        if (!isset($mrtr_wochentag_zeiten[$mrtr_tag_key]['beginn'])) $mrtr_wochentag_zeiten[$mrtr_tag_key]['beginn'] = $mrtr_standard_beginn;
        if (!isset($mrtr_wochentag_zeiten[$mrtr_tag_key]['ende'])) $mrtr_wochentag_zeiten[$mrtr_tag_key]['ende'] = $mrtr_standard_ende;
    }
}

// Ausgeschlossene Tage laden
$mrtr_ausgeschlossene_tage = get_option('mrtr_ausgeschlossene_tage', '');
$mrtr_ausgeschlossene_tage_array = [];
if (!empty($mrtr_ausgeschlossene_tage)) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    $dates = explode("\n", str_replace("\r", "", $mrtr_ausgeschlossene_tage));
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variables in loop
    foreach ($dates as $date) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $trimmed_date = trim($date);
        if (!empty($trimmed_date)) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
            $date_obj = DateTime::createFromFormat('Y-m-d', $trimmed_date);
            if ($date_obj !== false) {
                $mrtr_ausgeschlossene_tage_array[] = $trimmed_date; // Bereits imYYYY-MM-DD Format
            }
        }
    }
}

?>
<div class="reservierung-container">
    <div class="reservierung-steps">
        <div class="reservierung-step active" data-step="1">1
            <span class="reservierung-step-label"><?php esc_html_e('Date', 'mobile-refuel-table-reservation'); ?></span>
        </div>
         <div class="reservierung-step" data-step="2">2
            <span class="reservierung-step-label"><?php esc_html_e('Time & Guests', 'mobile-refuel-table-reservation'); ?></span>
        </div>
        <div class="reservierung-step" data-step="3">3
            <span class="reservierung-step-label"><?php esc_html_e('Details', 'mobile-refuel-table-reservation'); ?></span>
        </div>
        <div class="reservierung-step" data-step="4">4
            <span class="reservierung-step-label"><?php esc_html_e('Confirmation', 'mobile-refuel-table-reservation'); ?></span>
        </div>
    </div>

    <div class="reservierung-nachricht"></div>

    <form id="reservierung-formular" method="post">
        <div class="reservierung-form-step active" data-step="1">
			<div class="form-gruppe">
				<h2 class="form-section-header"><?php esc_html_e('When would you like to reserve? *', 'mobile-refuel-table-reservation'); ?></h2>
			</div>
            <div class="date-selection-options">
                <?php
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                $current_lang = mrtr_get_option('mrtr_language', 'en_US');
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                $date_format = ($current_lang === 'en_US_AMPM') ? 'm/d/Y' : 'd.m.Y';
                $today_date = current_time($date_format);
                $tomorrow_date = date($date_format, strtotime('+1 day', current_time('timestamp')));
                ?>
                <div class="date-option" data-date-value="<?php echo esc_attr($today_date); ?>"> <h3><?php esc_html_e('Today', 'mobile-refuel-table-reservation'); ?></h3>
                    <p><?php echo esc_html($today_date); ?></p>
                </div>
                <div class="date-option" data-date-value="<?php echo esc_attr($tomorrow_date); ?>"> <h3><?php esc_html_e('Tomorrow', 'mobile-refuel-table-reservation'); ?></h3>
                    <p><?php echo esc_html($tomorrow_date); ?></p>
                </div>
			 <div class="date-option" id="custom-date-option" data-date-value="custom"> <h3><?php esc_html_e('Other Date', 'mobile-refuel-table-reservation'); ?></h3>
				<p id="custom-date-display"><?php esc_html_e('Select a date', 'mobile-refuel-table-reservation'); ?></p>
				<input type="text" id="datum" name="datum" class="datepicker" readonly>
			</div>
            </div>

            <div class="selected-date-display" id="selected-date-display" style="display: none;">
                <?php esc_html_e('Selected date:', 'mobile-refuel-table-reservation'); ?> <span id="display-date"></span>
            </div>
        </div>

    <div class="reservierung-form-step" data-step="2">
        <div class="form-gruppe">
            <label class="label-anzahl-personen"><?php esc_html_e('For how many guests? *', 'mobile-refuel-table-reservation'); ?></label>
            <div class="people-selection-grid" id="people-selection">
                <?php 
                $mrtr_max_personen_setting = get_option('mrtr_max_personen', 20);
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                for ($i = 1; $i <= $mrtr_max_personen_setting; $i++) : ?>
                    <div class="people-option" data-people="<?php echo esc_attr($i); ?>">
                        <?php echo esc_html($i); ?>
                    </div>
                <?php endfor; ?>
            </div>
            <input type="hidden" id="personen" name="personen" value="">
        </div>
        <div class="form-gruppe">
            <label class="welche-uhrzeit"><?php esc_html_e('For what time? *', 'mobile-refuel-table-reservation'); ?></label>
            <div class="time-selection-grid" id="time-selection">
                <div class="time-option disabled"><?php esc_html_e('Please select date and number of guests first', 'mobile-refuel-table-reservation'); ?></div>
            </div>
            <input type="hidden" id="uhrzeit" name="uhrzeit" value="">
        </div>
    </div>

        <div class="reservierung-form-step" data-step="3">
            <div class="form-gruppe">
                <label for="name"><?php esc_html_e('Name *', 'mobile-refuel-table-reservation'); ?></label>
                <input type="text" id="name" name="name" required>
            </div>
            <div class="form-gruppe">
                <label for="email"><?php esc_html_e('Email *', 'mobile-refuel-table-reservation'); ?></label>
                <input type="email" id="email" name="email" required>
            </div>
            <div class="form-gruppe">
                <label for="telefon"><?php esc_html_e('Phone *', 'mobile-refuel-table-reservation'); ?></label>
                <input type="tel" id="telefon" name="telefon" required>
            </div>
            <div class="form-gruppe">
                <label for="nachricht"><?php esc_html_e('Remark', 'mobile-refuel-table-reservation'); ?></label>
                <textarea id="nachricht" name="nachricht" rows="4"></textarea>
            </div>
        </div>

        <div class="reservierung-form-step" data-step="4">
			<div class="form-gruppe">
				<label class="bestaetigung-daten"><?php esc_html_e('Confirm your reservation:', 'mobile-refuel-table-reservation'); ?></label>
            </div>
            <div class="summary-item">
                <span class="summary-label"><?php esc_html_e('Date:', 'mobile-refuel-table-reservation'); ?></span>
                <span id="summary-datum"></span>
				</br>
                <span class="summary-label"><?php esc_html_e('Time:', 'mobile-refuel-table-reservation'); ?></span>
                <span id="summary-uhrzeit"></span>
				</br>
                <span class="summary-label"><?php esc_html_e('Guests:', 'mobile-refuel-table-reservation'); ?></span>
                <span id="summary-personen"></span>
				</br>
                <span class="summary-label"><?php esc_html_e('Name:', 'mobile-refuel-table-reservation'); ?></span>
                <span id="summary-name"></span>
				</br>
                <span class="summary-label"><?php esc_html_e('Email:', 'mobile-refuel-table-reservation'); ?></span>
                <span id="summary-email"></span>
				</br>
                <span class="summary-label"><?php esc_html_e('Phone:', 'mobile-refuel-table-reservation'); ?></span>
                <span id="summary-telefon"></span>
				</br>
                <span class="summary-label"><?php esc_html_e('Remark:', 'mobile-refuel-table-reservation'); ?></span>
                <span id="summary-nachricht"></span>
            </div>
        </div>

        <div class="form-navigation">
            <button type="button" class="form-button back" data-prev="" style="display: none;"><?php esc_html_e('Back', 'mobile-refuel-table-reservation'); ?></button>
            <button type="button" class="form-button next" data-next="2"><?php esc_html_e('Next', 'mobile-refuel-table-reservation'); ?></button>
            <button type="submit" class="form-button submit" style="display: none;"><?php esc_html_e('Submit Reservation', 'mobile-refuel-table-reservation'); ?></button>
        </div>
    </form>
</div>
