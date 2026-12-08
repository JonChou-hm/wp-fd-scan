<?php
// admin/einstellungen.php
// Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-lokale Variablen

// Formular-Verarbeitung erfolgt jetzt im admin_init Hook (mrtr_einstellungen_formular_verarbeiten)
// in reservation-plugin-main.php, damit Redirects funktionieren, bevor Header gesendet werden

/**
 * Gibt die übersetzten Wochentage zurück.
 */
function mrtr_get_wochentage() {
    return [
        'montag' => esc_html__('Monday', 'mobile-refuel-table-reservation'),
        'dienstag' => esc_html__('Tuesday', 'mobile-refuel-table-reservation'),
        'mittwoch' => esc_html__('Wednesday', 'mobile-refuel-table-reservation'),
        'donnerstag' => esc_html__('Thursday', 'mobile-refuel-table-reservation'),
        'freitag' => esc_html__('Friday', 'mobile-refuel-table-reservation'),
        'samstag' => esc_html__('Saturday', 'mobile-refuel-table-reservation'),
        'sonntag' => esc_html__('Sunday', 'mobile-refuel-table-reservation')
    ];
}

// Wochentage für die Anzeige (übersetzt)
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$wochentage = mrtr_get_wochentage();

// Formular-Verarbeitung erfolgt jetzt im admin_init Hook (mrtr_einstellungen_formular_verarbeiten)
// in reservation-plugin-main.php, damit Redirects funktionieren, bevor Header gesendet werden

// jQuery UI Datepicker und notwendige Skripte laden
wp_enqueue_script('jquery-ui-datepicker');
// WordPress includes jQuery UI styles, no need to enqueue external CSS
wp_enqueue_script('wp-color-picker');
wp_enqueue_style('wp-color-picker');

// Script für Einstellungen registrieren
wp_register_script('mrtr-einstellungen-script', plugin_dir_url(dirname(__FILE__)) . 'js/einstellungen.js', array('jquery', 'jquery-ui-datepicker', 'wp-color-picker'), '1.1.0', true);
wp_enqueue_script('mrtr-einstellungen-script');

// Style für Einstellungen registrieren (Pro-Design, identisch zur Pro-Version)
// lädt NACH dem Backend-Basis-Style (mrtr-backend-style), damit das Design-System greift
wp_register_style('mrtr-einstellungen-style', plugin_dir_url(dirname(__FILE__)) . 'css/admin-einstellungen.css', array('mrtr-backend-style'), '1.1.0');
wp_enqueue_style('mrtr-einstellungen-style');

// CSS-Variablen für Inline-Style vorbereiten
$container_bg = esc_html(get_option('mrtr_container_background', '#ffffff'));
$text_color = esc_html(get_option('mrtr_text_color', '#000000'));
$button_color = esc_html(get_option('mrtr_button_color', '#2271b1'));
$button_hover = esc_html(get_option('mrtr_button_hover', '#135e96'));
$active_color = esc_html(get_option('mrtr_button_color', '#2271b1'));

// CSS für Einstellungen-Seite
$einstellungen_css = "
    :root {
        --reservierung-container-bg: {$container_bg};
        --reservierung-text-color: {$text_color};
        --reservierung-button-color: {$button_color};
        --reservierung-button-hover: {$button_hover};
        --reservierung-input-text-color: #000000;
        --reservierung-active-color: {$active_color};
    }
    
    .email-templates h3 {
        margin: 15px 0 5px;
        padding-bottom: 5px;
        border-bottom: 1px solid #ccc;
    }
    .form-table td .description {
        margin-top: 5px;
    }
    .spezieller-tag-eintrag {
        padding: 10px;
        border: 1px solid #ddd;
        margin-bottom: 10px;
        background-color: #f9f9f9;
        border-radius: 4px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }
    .spezieller-tag-eintrag strong {
        flex-basis: 150px;
        flex-shrink: 0;
    }
    .spezieller-tag-eintrag select.spezieller-tag-status {
         flex-basis: 200px;
         flex-shrink: 0;
    }
    .wochentag-zeiten-inputs,
    .spezielle-zeiten-inputs {
        display: inline-flex;
        gap: 15px;
        align-items: center;
        flex-grow: 1;
        margin-top: 8px;
    }
    .time-input-group {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .time-label {
        font-weight: 500;
        color: #50575e;
        white-space: nowrap;
        min-width: auto;
    }
    .time-input {
        padding: 4px 8px;
        border: 1px solid #8c8f94;
        border-radius: 4px;
        font-size: 14px;
        line-height: 1.5;
        min-width: 100px;
        background-color: #fff;
        transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
    }
    .time-input:hover {
        border-color: #2271b1;
    }
    .time-input:focus {
        border-color: #2271b1;
        box-shadow: 0 0 0 1px #2271b1;
        outline: none;
    }
    .remove-speziellen-tag-btn {
        margin-left: auto;
        color: #a00 !important;
        text-decoration: none !important;
        border: none !important;
        background: none !important;
        cursor: pointer;
        padding: 5px;
    }
    .remove-speziellen-tag-btn:hover {
        color: #f00 !important;
    }
    
    /* Tab Content Positioning für Overlays */
    .mrtr-tab-content {
        position: relative;
    }

    /* Gesperrte Pro-Bereiche: Pro-Screenshot als Hintergrund, Lockout liegt darüber */
    .mrtr-pro-lock-media {
        position: relative;
        margin-top: 15px;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    }
    .mrtr-pro-lock-media img {
        display: block;
        width: 100%;
        height: auto;
        opacity: 0.85;
    }
    .mrtr-pro-lock-media .mrtr-pro-lock-overlay-table {
        background: rgba(255, 255, 255, 0.45) !important;
    }

    /* FREE (Pro-Muster): Upgrade-Sidebar außerhalb des Content-Flows, an der
       RECHTEN KANTE des Admin-Wraps angedockt (left: 100% + Abstand) - dadurch
       kann sie den Wrap-Inhalt nie überlappen, egal welche Breite der Wrap hat.
       Die Karte darin bleibt beim Scrollen sticky. Inline-Style druckt NACH
       allen verlinkten Dateien und setzt sich dadurch zuverlässig durch. */
    @media (min-width: 1600px) {
        body.wp-admin .mrtr-admin-wrap:has(.mrtr-settings-layout) {
            position: relative;
        }
        body.wp-admin .mrtr-settings-layout {
            display: block;
        }
        body.wp-admin .mrtr-settings-sidebar {
            position: absolute;
            top: 130px;
            bottom: 0;
            left: 100%;
            margin-left: 40px;
            width: 380px;
            z-index: 100;
        }
        body.wp-admin .mrtr-settings-sidebar .mrtr-settings-upgrade-card {
            position: sticky;
            top: 50px;
        }
    }
    @media (max-width: 1599px) {
        body.wp-admin .mrtr-settings-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
        }
        body.wp-admin .mrtr-settings-sidebar {
            position: relative !important;
            top: auto !important;
            left: auto !important;
            bottom: auto !important;
            width: 100%;
            max-width: 380px;
            margin-top: 30px;
        }
    }

    .mrtr-color-picker-group {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .mrtr-color-text-input {
        width: 100px;
    }
    .mrtr-push-grid {
        display: grid;
        gap: 20px;
    }
    .mrtr-push-checkbox-container {
        padding: 15px;
        background: #f6f7f7;
        border-radius: 4px;
    }
    .mrtr-push-buttons-container {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }
    .mrtr-install-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
        margin-top: 20px;
    }
    
    .ui-datepicker .ui-state-disabled .ui-state-default {
        opacity: 0.7 !important;
        background: #f5f5f5 !important;
        color: #999 !important;
        cursor: not-allowed !important;
        border: 1px solid #ddd !important;
    }
    div.ui-datepicker {
        font-size: 14px;
        border-radius: 4px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        z-index: 1000 !important;
        width: 300px !important;
        padding: 0 !important;
        background-color: #ffffff !important;
        border: 1px solid #ddd !important;
    }
    .ui-datepicker-header {
        background: var(--reservierung-container-bg) !important;
        color: var(--reservierung-text-color) !important;
        border-radius: 4px 4px 0 0;
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        padding: 5px !important;
        border-bottom: 1px solid #135e96;
    }
    .ui-datepicker-prev {
        order: 1;
        flex-shrink: 0;
        position: relative !important; top: auto !important; left: auto !important; right: auto !important;
        background: transparent !important; border: none !important; cursor: pointer;
    }
    .ui-datepicker-title {
        order: 2;
        flex-grow: 1;
        text-align: center !important;
        margin: 0 0.5em !important;
        line-height: 1.8em !important;
        font-weight: bold;
    }
    .ui-datepicker-next {
        order: 3;
        flex-shrink: 0;
        position: relative !important; top: auto !important; left: auto !important; right: auto !important;
        background: transparent !important; border: none !important; cursor: pointer;
    }
    .ui-datepicker-prev .ui-icon,
    .ui-datepicker-next .ui-icon {
        background-image: none !important;
        text-indent: -9999px !important;
        overflow: hidden;
        width: 1.2em; height: 1.2em;
        display: inline-block; position: relative; vertical-align: middle;
    }
    .ui-datepicker-prev .ui-icon::before {
        content: ''; display: block; width: 100%; height: 100%;
        background-image: url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23FFFFFF'%3E%3Cpath d='M11.043 1.561a.75.75 0 00-1.061 0L4.779 6.764a.75.75 0 000 1.06L9.982 13.03a.75.75 0 101.06-1.061L6.37 7.294l4.673-4.673a.75.75 0 000-1.06z'/%3E%3C/svg%3E\");
        background-repeat: no-repeat; background-position: center center; background-size: contain;
    }
    .ui-datepicker-next .ui-icon::before {
        content: ''; display: block; width: 100%; height: 100%;
        background-image: url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23FFFFFF'%3E%3Cpath d='M5.018 1.561a.75.75 0 011.061 0l5.203 5.203a.75.75 0 010 1.06l-5.203 5.203a.75.75 0 11-1.06-1.061L9.63 7.294 5.018 2.622a.75.75 0 010-1.06z'/%3E%3C/svg%3E\");
        background-repeat: no-repeat; background-position: center center; background-size: contain;
    }
    .ui-datepicker-calendar {
        width: 100%; border-collapse: collapse; margin: 0;
    }
    .ui-datepicker-calendar th {
        background-color: #f7f7f7 !important; color: #333 !important;
        padding: 5px 2px !important; font-size: 12px !important; line-height: 1.2 !important;
        text-align: center; font-weight: bold;
    }
    .ui-datepicker-calendar td {
        padding: 1px !important; border: none;
    }
    .ui-datepicker-calendar td a.ui-state-default,
    .ui-datepicker-calendar td span.ui-state-default {
        display: block !important; box-sizing: border-box !important; width: 100% !important;
        text-align: center !important; text-decoration: none !important;
        padding: 5px 2px !important; font-size: 13px !important; line-height: 1.4em !important;
        border-radius: 3px !important; border: 1px solid #ddd !important;
        color: #333 !important; background: #fdfdfd !important; opacity: 1.0 !important;
    }
    .ui-datepicker-calendar td a.ui-state-hover {
        background: #e0f7ff !important; border-color: #99d1ff !important; color: #004a7c !important;
    }
    .ui-datepicker-calendar td.ui-datepicker-today a.ui-state-default,
    .ui-datepicker-calendar td.ui-datepicker-today span.ui-state-default {
        background: #fffadd !important; border-color: #fcefae !important; color: #363636 !important; font-weight: bold;
    }
    .ui-datepicker-calendar td.ui-datepicker-current-day a.ui-state-default,
    .ui-datepicker-calendar td.ui-datepicker-current-day span.ui-state-default {
        background: #2271b1 !important; color: #ffffff !important; border-color: #135e96 !important; font-weight: bold;
    }
    .ui-datepicker-calendar td.ui-state-disabled span.ui-state-default,
    .ui-datepicker-calendar td.ui-state-disabled a.ui-state-default {
        background-color: var(--reservierung-container-bg) !important;
        color:rgb(9, 9, 9) !important;
        opacity: 0.9 !important;
        border-color:rgb(128, 117, 118) !important;
    }
    .mrtr-pro-lock-info {
        background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
        border: 2px solid #ffc107;
        border-radius: 8px;
        padding: 15px 20px;
        margin-top: 15px;
        box-shadow: 0 2px 8px rgba(255, 193, 7, 0.2);
        max-width: 100%;
    }
    @media (min-width: 782px) {
        .mrtr-pro-lock-info {
            max-width: 400px;
        }
    }
    .mrtr-pro-lock-info p {
        margin: 0 0 12px 0;
        font-size: 14px;
        color: #856404;
        font-weight: 500;
    }
    .mrtr-pro-unlock-btn {
        background: linear-gradient(135deg, #d4af37 0%, #b8860b 100%) !important;
        border: none !important;
        color: #fff !important;
        font-weight: 600 !important;
        padding: 10px 20px !important;
        border-radius: 6px !important;
        text-decoration: none !important;
        display: inline-block;
        transition: all 0.3s ease;
        box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        width: 100%;
        text-align: center;
    }
    @media (min-width: 782px) {
        .mrtr-pro-unlock-btn {
            width: auto;
        }
    }
    .mrtr-pro-unlock-btn:hover {
        background: linear-gradient(135deg, #b8860b 0%, #9a7209 100%) !important;
        box-shadow: 0 6px 16px rgba(212, 175, 55, 0.4);
        transform: translateY(-2px);
        color: #fff !important;
    }
    .mrtr-pro-unlock-btn:active {
        transform: translateY(0);
        box-shadow: 0 2px 8px rgba(212, 175, 55, 0.3);
    }
    @media (max-width: 782px) {
        div.ui-datepicker {
            width: 90% !important; max-width: none;
            background-color: #ffffff !important;
            border: 1px solid #ddd !important;
        }
        .ui-datepicker-calendar th {
            padding: 3px 1px !important; font-size: 11px !important;
        }
        .ui-datepicker-calendar td a.ui-state-default,
        .ui-datepicker-calendar td span.ui-state-default {
            font-size: 12px !important; padding: 4px 1px !important;
        }
        .spezieller-tag-eintrag {
            flex-direction: column;
            align-items: flex-start;
        }
        .spezieller-tag-eintrag strong,
        .spezieller-tag-eintrag select.spezieller-tag-status,
        .spezielle-zeiten-inputs,
        .remove-speziellen-tag-btn {
            width: 100%;
            margin-left: 0;
            flex-basis: auto;
        }
        .wochentag-zeiten-inputs,
        .spezielle-zeiten-inputs {
            flex-direction: column;
            align-items: flex-start;
            gap: 10px;
        }
        .time-input-group {
            width: 100%;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .time-label {
            min-width: 50px;
        }
        .time-input {
            flex: 1;
        }
        .remove-speziellen-tag-btn {
            text-align: right;
            margin-top: 5px;
        }
    }
";
wp_add_inline_style('mrtr-einstellungen-style', $einstellungen_css);

// Aktuelle Einstellungen laden
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$benachrichtigungen = get_option('mrtr_email_benachrichtigungen', '1');
$benachrichtigungs_email = get_option('mrtr_benachrichtigungs_email', get_option('admin_email'));
$mrtr_absender_email = trim((string) get_option('mrtr_absender_email', ''));
$mrtr_site_domain = function_exists('mrtr_get_site_email_domain') ? mrtr_get_site_email_domain() : '';
$mrtr_effective_notif = (trim((string) $benachrichtigungs_email) !== '' && is_email($benachrichtigungs_email))
    ? trim((string) $benachrichtigungs_email)
    : trim((string) get_option('admin_email', ''));

$mrtr_spezielle_tage_konfiguration = get_option('mrtr_spezielle_tage_konfiguration', []);


$button_color = get_option('mrtr_button_color', '#2271b1');
$container_background = get_option('mrtr_container_background', '#ffffff');
$text_color = get_option('mrtr_text_color', '#000000');
$tile_background = get_option('mrtr_tile_background', '#ffffff');
$border_radius = get_option('mrtr_border_radius', '8');
// Wochentag-Zeiten laden oder Standardwerte setzen
$wochentag_zeiten = get_option('mrtr_wochentag_zeiten', []);
$standard_beginn = '11:00';
$standard_ende = '22:00';
foreach ($wochentage as $tag_key => $tag_name) {
    if (!isset($wochentag_zeiten[$tag_key])) {
        $wochentag_zeiten[$tag_key] = [
            'aktiv' => '1',
            'beginn' => $standard_beginn,
            'ende' => $standard_ende
        ];
    }
}

// Aktive Tab aus URL oder Standard
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for tab selection only, validated against whitelist
$active_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'general';
$valid_tabs = array('general', 'opening-hours', 'cancellations', 'emails', 'events', 'design', 'language', 'app');
if (!in_array($active_tab, $valid_tabs, true)) {
    $active_tab = 'general';
}

// Sicherstellen, dass der erste Tab standardmäßig gecheckt ist
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter check only, no data processing
if (!isset($_GET['tab'])) {
    $active_tab = 'general';
}

// Aktuelle Sprache laden - NACH dem Speichern, damit die neue Sprache verwendet wird
$current_language = mrtr_get_option('mrtr_language', 'en_US');
// Verwende leere Strings als Fallback, da mrtr_get_email_template() automatisch sprachspezifische Standardwerte verwendet
$email_bestaetigungs_betreff = mrtr_get_email_template('mrtr_email_bestaetigungs_betreff', '', $current_language);
$email_bestaetigungs_nachricht = mrtr_get_email_template('mrtr_email_bestaetigungs_nachricht', '', $current_language);
// phpcs:enable

// PHP-Variablen für JavaScript vorbereiten
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$current_lang = mrtr_get_current_language();
$month_names = mrtr_get_datepicker_month_names($current_lang);
$day_names = mrtr_get_datepicker_day_names($current_lang);
// phpcs:enable

// Übersetzungen für JavaScript
$mrtr_translations = [
    'ganzen_tag_schliessen' => __('Close for the entire day', 'mobile-refuel-table-reservation'),
    'spezielle_oeffnungszeiten' => __('Special Opening Hours', 'mobile-refuel-table-reservation'),
    'of' => __('From:', 'mobile-refuel-table-reservation'),
    'bis' => __('To:', 'mobile-refuel-table-reservation'),
    'entfernen' => __('Remove', 'mobile-refuel-table-reservation'),
    'wochentag_geschlossen_warning' => __('This weekday is regularly closed and cannot be configured as a special day unless you first enable it in the regular opening hours.', 'mobile-refuel-table-reservation'),
    'datum_bereits_hinzugefuegt' => __('This date has already been added to the list of special days.', 'mobile-refuel-table-reservation'),
    'datum_auswaehlen' => __('Please select a date first.', 'mobile-refuel-table-reservation'),
];

// Datepicker-Übersetzungen
$datepicker_translations = [ // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    'monthNames' => $month_names['full'],
    'monthNamesShort' => $month_names['short'],
    'dayNames' => $day_names['full'],
    'dayNamesShort' => $day_names['short'],
    'dayNamesMin' => $day_names['min'],
    'currentLanguage' => $current_lang,
];

// Lokalisierte Daten für JavaScript
wp_localize_script('mrtr-einstellungen-script', 'mrtrEinstellungenData', [
    'translations' => $mrtr_translations,
    'datepickerTranslations' => $datepicker_translations,
    'wochentagZeitenSettings' => $wochentag_zeiten,
    'wochentagKeysSettings' => ['sonntag', 'montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag'],
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'emailTemplatesNonce' => wp_create_nonce('mrtr_email_templates_nonce'),
    'saveSettingsText' => __('Save Settings', 'mobile-refuel-table-reservation'),
]);

// Erfolgsmeldung anzeigen, wenn Einstellungen gespeichert wurden (auch nach Redirect)
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for display message only
if (isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true') {
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved.', 'mobile-refuel-table-reservation') . '</p></div>';
}
?>
<div class="wrap mrtr-admin-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('Reservation Settings', 'mobile-refuel-table-reservation'); ?></h1>

    <hr class="wp-header-end">

    <div class="mrtr-settings-layout">
        <div class="mrtr-settings-main">

    <form method="post" action="">
        <?php wp_nonce_field('mrtr_einstellungen'); ?>
        <input type="hidden" name="mrtr_active_tab" id="mrtr-active-tab" value="<?php echo esc_attr($active_tab); ?>" />
        
        <div class="mrtr-tabs">
            <input type="radio" id="tab-general" name="mrtr-tab" <?php checked($active_tab, 'general'); ?>>
            <input type="radio" id="tab-opening-hours" name="mrtr-tab" <?php checked($active_tab, 'opening-hours'); ?>>
            <input type="radio" id="tab-cancellations" name="mrtr-tab" <?php checked($active_tab, 'cancellations'); ?>>
            <input type="radio" id="tab-emails" name="mrtr-tab" <?php checked($active_tab, 'emails'); ?>>
            <input type="radio" id="tab-events" name="mrtr-tab" <?php checked($active_tab, 'events'); ?>>
            <input type="radio" id="tab-design" name="mrtr-tab" <?php checked($active_tab, 'design'); ?>>
            <input type="radio" id="tab-language" name="mrtr-tab" <?php checked($active_tab, 'language'); ?>>
            <input type="radio" id="tab-app" name="mrtr-tab" <?php checked($active_tab, 'app'); ?>>

            <div class="mrtr-tabs-bar">
                <label for="tab-general"><span class="dashicons dashicons-admin-settings"></span><?php esc_html_e('General', 'mobile-refuel-table-reservation'); ?></label>
                <label for="tab-opening-hours"><span class="dashicons dashicons-clock"></span><?php esc_html_e('Opening Hours', 'mobile-refuel-table-reservation'); ?></label>
                <label for="tab-cancellations"><span class="dashicons dashicons-no-alt"></span><?php esc_html_e('Cancellations', 'mobile-refuel-table-reservation'); ?></label>
                <label for="tab-emails"><span class="dashicons dashicons-email-alt"></span><?php esc_html_e('Emails', 'mobile-refuel-table-reservation'); ?></label>
                <label for="tab-events"><span class="dashicons dashicons-calendar-alt"></span><?php esc_html_e('Events', 'mobile-refuel-table-reservation'); ?></label>
                <label for="tab-design"><span class="dashicons dashicons-art"></span><?php esc_html_e('Design', 'mobile-refuel-table-reservation'); ?></label>
                <label for="tab-language"><span class="dashicons dashicons-translation"></span><?php esc_html_e('Language', 'mobile-refuel-table-reservation'); ?></label>
                <label for="tab-app"><span class="dashicons dashicons-smartphone"></span><?php esc_html_e('App', 'mobile-refuel-table-reservation'); ?></label>
            </div>
            
            <div class="mrtr-tab-content" id="content-general">
                <h2><?php esc_html_e('General Settings', 'mobile-refuel-table-reservation'); ?></h2>
                <div class="mrtr-settings-grid">
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Shortcode for the frontend form', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <code style="font-size: 16px; padding: 10px; background: #f5f5f5; border-radius: 4px; display: inline-block;">[reservation-form]</code>
                        </div>
                    </div>
                </table>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Restaurant Name', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <input name="restaurant_name" type="text" id="restaurant_name"
                                   value="<?php echo esc_attr(get_option('mrtr_restaurant_name', get_bloginfo('name'))); ?>"
                                   class="regular-text" style="width: 100%; max-width: 500px;">
                            <p class="description"><?php esc_html_e('This name is used in all emails.', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Email Notifications', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <label for="email_benachrichtigungen">
                                <input name="email_benachrichtigungen" type="checkbox" id="email_benachrichtigungen" value="1" <?php checked($benachrichtigungen, '1'); ?>>
                                <?php esc_html_e('Send an email for new reservations', 'mobile-refuel-table-reservation'); ?>
                            </label>
                        </div>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Email address for notifications', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <input name="benachrichtigungs_email" type="email" id="benachrichtigungs_email" value="<?php echo esc_attr($benachrichtigungs_email); ?>" class="regular-text" style="width: 100%; max-width: 500px;">
                            <p class="description"><?php 
                            // translators: %s: Admin email address
                            printf(esc_html__('Leave empty to use the admin email (%s).', 'mobile-refuel-table-reservation'), esc_html(get_option('admin_email'))); ?></p>
                        </div>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Sender Email (From)', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <input name="mrtr_absender_email" type="email" id="mrtr_absender_email" value="<?php echo esc_attr($mrtr_absender_email); ?>" placeholder="<?php echo esc_attr($mrtr_site_domain !== '' ? 'reservation@' . $mrtr_site_domain : ''); ?>" class="regular-text" style="width: 100%; max-width: 500px;">
                            <p class="description"><?php esc_html_e('Optional sender address matching your website domain. Leave empty for automatic detection or to use your configured SMTP plugin. Replies are automatically sent to your notification email (Reply-To).', 'mobile-refuel-table-reservation'); ?></p>
                            <?php if ($mrtr_absender_email !== '' && function_exists('mrtr_is_freemail_domain') && function_exists('mrtr_mail_domains_match') && (mrtr_is_freemail_domain($mrtr_absender_email) || !mrtr_mail_domains_match($mrtr_absender_email))) : ?>
                                <div style="background:#fff8e5;border-left:4px solid #dba617;color:#1d2327;padding:10px 12px;margin-top:10px;border-radius:4px;font-size:13px;">
                                    <?php
                                    printf(
                                        // translators: %1$s: sender email address, %2$s: website domain
                                        esc_html__('Deliverability notice: The sender address (%1$s) does not match this website domain (%2$s). Without a matching SMTP account, emails may end up in spam due to SPF/DMARC checks.', 'mobile-refuel-table-reservation'),
                                        esc_html($mrtr_absender_email),
                                        esc_html($mrtr_site_domain !== '' ? $mrtr_site_domain : home_url())
                                    );
                                    ?>
                                </div>
                            <?php elseif ($mrtr_absender_email === '' && $mrtr_effective_notif !== '' && function_exists('mrtr_is_freemail_domain') && function_exists('mrtr_mail_domains_match') && (mrtr_is_freemail_domain($mrtr_effective_notif) || !mrtr_mail_domains_match($mrtr_effective_notif))) : ?>
                                <div style="background:#fff8e5;border-left:4px solid #dba617;color:#1d2327;padding:10px 12px;margin-top:10px;border-radius:4px;font-size:13px;">
                                    <?php
                                    printf(
                                        // translators: %1$s: notification email address, %2$s: website domain
                                        esc_html__('Deliverability notice: Your notification address (%1$s) uses an external or freemail domain. To prevent spam filtering, the plugin automatically uses the website/SMTP address as From and sets %1$s as Reply-To. Recommendation: configure a sender address @%2$s and an SMTP plugin with SPF/DKIM/DMARC.', 'mobile-refuel-table-reservation'),
                                        esc_html($mrtr_effective_notif),
                                        esc_html($mrtr_site_domain !== '' ? $mrtr_site_domain : 'your-domain.com')
                                    );
                                    ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <?php
                // Kapazitätsplanung + Küchen-Kapazitätsplanung + Verfügbarkeit auf Intervall-Basis
                // ausbuchen sind Pro-Funktionen: hier gibt es bewusst KEINEN Funktionscode mehr,
                // nur die Pro-Screenshot-Vorschau als Hintergrund mit Lockout darüber.
                $mrtr_kapazitaet_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-kapazitaetsplanung.png';
                $mrtr_kueche_preview     = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-kueche-intervall.png';
                ?>
                <div class="mrtr-pro-lock-media">
                    <img src="<?php echo esc_url($mrtr_kapazitaet_preview); ?>" alt="<?php esc_attr_e('Capacity Planning (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Küchen-Kapazitätsplanung + Verfügbarkeit auf Intervall-Basis ausbuchen (Pro) -->
                <div class="mrtr-pro-lock-media" style="margin-top: 30px;">
                    <img src="<?php echo esc_url($mrtr_kueche_preview); ?>" alt="<?php esc_attr_e('Kitchen capacity planning and interval based availability (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <h2 style="margin-top: 30px;"><?php esc_html_e('Reset Setup Wizard', 'mobile-refuel-table-reservation'); ?></h2>
                <div class="mrtr-settings-grid">
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Setup Wizard', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <p class="description"><?php esc_html_e('Restart the setup wizard to perform the basic configuration of your reservation system.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard_reset=1&nonce=' . wp_create_nonce('mrtr_wizard_reset'))); ?>" class="button button-secondary" style="margin-top: 10px;">
                                <span class="dashicons dashicons-update"></span>
                                <?php esc_html_e('Reset Setup Wizard', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mrtr-tab-content" id="content-opening-hours">
                <h2><?php esc_html_e('Regular weekly opening hours', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Set the general options and regular reservation times for each day of the week here.', 'mobile-refuel-table-reservation'); ?></p>
                <div class="mrtr-settings-grid">
                <?php // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Loop variables
                foreach ($wochentage as $tag_key => $tag_name): ?>
                    <div class="mrtr-setting-card">
                        <h3><?php echo esc_html($tag_name); ?></h3>
                        <div>
                            <label for="mrtr_<?php echo esc_attr($tag_key); ?>_aktiv">
                                <input name="mrtr_<?php echo esc_attr($tag_key); ?>_aktiv" type="checkbox" id="mrtr_<?php echo esc_attr($tag_key); ?>_aktiv" value="1" <?php checked($wochentag_zeiten[$tag_key]['aktiv'] ?? '0', '1'); ?>>
                                <?php esc_html_e('Allow reservations on this day', 'mobile-refuel-table-reservation'); ?>
                            </label>
                            <div style="margin-top: 15px; <?php if ( ! ( $wochentag_zeiten[ $tag_key ]['aktiv'] ?? false ) ) { echo 'display:none;'; } ?>" class="wochentag-zeiten-inputs">
                                <div class="time-input-row">
                                    <span class="time-input-group">
                                        <span class="time-label"><?php esc_html_e('From:', 'mobile-refuel-table-reservation'); ?></span>
                                        <input name="mrtr_<?php echo esc_attr($tag_key); ?>_beginn" type="time" value="<?php echo esc_attr($wochentag_zeiten[$tag_key]['beginn'] ?? '11:00'); ?>" class="time-input">
                                    </span>
                                    <span class="time-input-group">
                                        <span class="time-label"><?php esc_html_e('To:', 'mobile-refuel-table-reservation'); ?></span>
                                        <input name="mrtr_<?php echo esc_attr($tag_key); ?>_ende" type="time" value="<?php echo esc_attr($wochentag_zeiten[$tag_key]['ende'] ?? '22:00'); ?>" class="time-input">
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach;
                // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
                </div>
            
                <h2 style="margin-top: 30px;"><?php esc_html_e('Holidays & Special Opening Hours', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Define days when your restaurant is completely closed or has opening hours that differ from the regular weekday settings.', 'mobile-refuel-table-reservation'); ?></p>
                <?php
                // Feiertage & Spezielle Öffnungszeiten (inkl. Event-Regeln) sind Pro-Funktionen:
                // Pro-Screenshot-Vorschau als Hintergrund mit Lockout darüber.
                $mrtr_feiertage_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-feiertage-speziell.png';
                ?>
                <div class="mrtr-pro-lock-media">
                    <img src="<?php echo esc_url($mrtr_feiertage_preview); ?>" alt="<?php esc_attr_e('Holidays & Special Opening Hours (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Urlaub & Saison Verwaltung (Pro Feature) -->
                <?php $mrtr_urlaub_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-urlaub-saison.png'; ?>
                <h2 style="margin-top: 30px;"><?php esc_html_e('Vacation & Season Management', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Define closed periods (e.g. company holidays, seasonal breaks) that automatically block all the dates in the range for reservations.', 'mobile-refuel-table-reservation'); ?></p>
                <div class="mrtr-pro-lock-media">
                    <img src="<?php echo esc_url($mrtr_urlaub_preview); ?>" alt="<?php esc_attr_e('Vacation & Season Management (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mrtr-tab-content" id="content-cancellations">
                <h2><?php esc_html_e('Cancellations', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Configure the settings for cancellations by guests.', 'mobile-refuel-table-reservation'); ?></p>
                <div style="position: relative;">
                <div class="mrtr-settings-grid">
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Cancel bookings', 'mobile-refuel-table-reservation'); ?></h3>
                        <p class="description"><?php esc_html_e('The guest can cancel bookings before an appointment', 'mobile-refuel-table-reservation'); ?></p>
                        <div>
                            <label for="stornierung_aktiviert">
                                <input name="stornierung_aktiviert" type="checkbox" id="stornierung_aktiviert" value="1" disabled>
                                <?php esc_html_e('Enable cancellation', 'mobile-refuel-table-reservation'); ?>
                            </label>
                        </div>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Minimum hours before appointment', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <input name="stornierung_mindeststunden" type="number" id="stornierung_mindeststunden" value="24" min="0" step="1" class="small-text" disabled>
                            <p class="description"><?php esc_html_e('Guests can only cancel reservations if at least this number of hours remain before the appointment.', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Phone number for cancellations', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <input name="stornierung_telefonnummer" type="text" id="stornierung_telefonnummer" value="" class="regular-text" style="width: 100%; max-width: 500px;" disabled>
                            <p class="description"><?php esc_html_e('This phone number is displayed when a cancellation is too late (below the minimum hours threshold).', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    <div class="mrtr-setting-card mrtr-setting-full-width">
                        <h3><?php esc_html_e('Email on cancellation', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <label for="email_storniert_betreff" style="display: block; margin-bottom: 8px; font-weight: 600;"><?php esc_html_e('Subject', 'mobile-refuel-table-reservation'); ?></label>
                            <input name="email_storniert_betreff" type="text" id="email_storniert_betreff"
                                   value="<?php echo esc_attr(__('Your reservation has been cancelled', 'mobile-refuel-table-reservation')); ?>"
                                   class="regular-text" style="width: 100%; max-width: 100%;" disabled>
                            <label for="email_storniert_nachricht" style="display: block; margin: 20px 0 8px 0; font-weight: 600;"><?php esc_html_e('Message', 'mobile-refuel-table-reservation'); ?></label>
                            <textarea name="email_storniert_nachricht" id="email_storniert_nachricht" rows="8" class="large-text" style="width: 100%;" disabled><?php echo esc_textarea(__("Dear {name},\n\nYour reservation for {date} at {time} for {persons_text} has been successfully cancelled.\n\nIf you would like a new appointment, you are welcome to make a new reservation.\n\nBest regards,\n{restaurant_name}", 'mobile-refuel-table-reservation')); ?></textarea>
                            <p class="description"><?php esc_html_e('Available placeholders: {name}, {date}, {time}, {persons}, {persons_text}, {restaurant_name}', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                </div>
                <!-- Pro Lock Overlay für Stornierungen -->
                <div class="mrtr-pro-lock-overlay-table">
                    <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                        <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                        <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                            <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                        </a>
                    </div>
                </div>
                </div>
            </div>
            
            <div class="mrtr-tab-content" id="content-emails">
                <h2><?php esc_html_e('Email Templates', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Customize the email templates sent to guests.', 'mobile-refuel-table-reservation'); ?></p>

                <?php
                // E-Mail Header Logo ist eine Pro-Funktion: Pro-Screenshot-Vorschau als Hintergrund mit Lockout darüber.
                $mrtr_email_logo_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-email-header-logo.png';
                ?>
                <h2 style="margin-top: 30px;"><?php esc_html_e('Email Header Logo', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Optional logo displayed on the right side of the header in all guest emails (30% width).', 'mobile-refuel-table-reservation'); ?></p>
                <div class="mrtr-pro-lock-media">
                    <img src="<?php echo esc_url($mrtr_email_logo_preview); ?>" alt="<?php esc_attr_e('Email Header Logo (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="mrtr-settings-grid" style="margin-top: 30px;">
                    <!-- Reservierungsbestätigung (Automatisch nach Buchung) -->
                    <div class="mrtr-setting-card mrtr-setting-full-width">
                        <h3><?php esc_html_e('Reservation Confirmation (Automatic after booking)', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <label for="email_bestaetigungs_betreff" style="display: block; margin-bottom: 8px; font-weight: 600;"><?php esc_html_e('Subject', 'mobile-refuel-table-reservation'); ?></label>
                            <input name="email_bestaetigungs_betreff" type="text" id="email_bestaetigungs_betreff"
                                   value="<?php echo esc_attr($email_bestaetigungs_betreff); ?>"
                                   class="regular-text" style="width: 100%; max-width: 100%;">
                            <label for="email_bestaetigungs_nachricht" style="display: block; margin: 20px 0 8px 0; font-weight: 600;"><?php esc_html_e('Message', 'mobile-refuel-table-reservation'); ?></label>
                            <textarea name="email_bestaetigungs_nachricht" id="email_bestaetigungs_nachricht" rows="8" class="large-text" style="width: 100%;"><?php echo esc_textarea($email_bestaetigungs_nachricht); ?></textarea>
                            <p class="description"><?php esc_html_e('Available placeholders: {name}, {email}, {phone}, {date}, {time}, {persons}, {message}, {restaurant_name}', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    <!-- Bestätigt Status -->
                    <div class="mrtr-setting-card mrtr-setting-full-width">
                        <h3><?php esc_html_e('Reservation Confirmed (Manually by Admin)', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <?php 
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                            $email_bestaetigt_betreff_val = mrtr_get_email_template('mrtr_email_bestaetigt_betreff', '', $current_language);
                            ?>
                            <label for="email_bestaetigt_betreff" style="display: block; margin-bottom: 8px; font-weight: 600;"><?php esc_html_e('Subject', 'mobile-refuel-table-reservation'); ?></label>
                            <input name="email_bestaetigt_betreff" type="text" id="email_bestaetigt_betreff"
                                   value="<?php echo esc_attr($email_bestaetigt_betreff_val); ?>"
                                   class="regular-text" style="width: 100%; max-width: 100%;">
                            <?php
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                            $email_bestaetigt_nachricht_val = mrtr_get_email_template('mrtr_email_bestaetigt_nachricht', '', $current_language);
                            ?>
                            <label for="email_bestaetigt_nachricht" style="display: block; margin: 20px 0 8px 0; font-weight: 600;"><?php esc_html_e('Message', 'mobile-refuel-table-reservation'); ?></label>
                            <textarea name="email_bestaetigt_nachricht" id="email_bestaetigt_nachricht" rows="8" class="large-text" style="width: 100%;"><?php echo esc_textarea($email_bestaetigt_nachricht_val); ?></textarea>
                            <p class="description"><?php esc_html_e('Available placeholders: {name}, {date}, {time}, {persons}, {persons_text}, {restaurant_name}', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    <!-- Abgelehnt Status -->
                    <div class="mrtr-setting-card mrtr-setting-full-width">
                        <h3><?php esc_html_e('Reservation Declined (Manually by Admin)', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <?php
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                            $email_abgelehnt_betreff_val = mrtr_get_email_template('mrtr_email_abgelehnt_betreff', '', $current_language);
                            ?>
                            <label for="email_abgelehnt_betreff" style="display: block; margin-bottom: 8px; font-weight: 600;"><?php esc_html_e('Subject', 'mobile-refuel-table-reservation'); ?></label>
                            <input name="email_abgelehnt_betreff" type="text" id="email_abgelehnt_betreff"
                                   value="<?php echo esc_attr($email_abgelehnt_betreff_val); ?>"
                                   class="regular-text" style="width: 100%; max-width: 100%;">
                            <?php
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                            $email_abgelehnt_nachricht_val = mrtr_get_email_template('mrtr_email_abgelehnt_nachricht', '', $current_language);
                            ?>
                            <label for="email_abgelehnt_nachricht" style="display: block; margin: 20px 0 8px 0; font-weight: 600;"><?php esc_html_e('Message', 'mobile-refuel-table-reservation'); ?></label>
                            <textarea name="email_abgelehnt_nachricht" id="email_abgelehnt_nachricht" rows="8" class="large-text" style="width: 100%;"><?php echo esc_textarea($email_abgelehnt_nachricht_val); ?></textarea>
                            <p class="description"><?php esc_html_e('Available placeholders: {name}, {date}, {time}, {persons}, {persons_text}, {restaurant_name}', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mrtr-tab-content" id="content-events">
                <?php
                // Veranstaltungsverwaltung ist eine Pro-Funktion: Pro-Screenshot-Vorschau als Hintergrund mit Lockout darüber.
                $mrtr_events_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-event-settings.png';
                ?>
                <h2><?php esc_html_e('Event Settings', 'mobile-refuel-table-reservation'); ?></h2>
                <div class="mrtr-pro-lock-media">
                    <img src="<?php echo esc_url($mrtr_events_preview); ?>" alt="<?php esc_attr_e('Event Settings (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mrtr-tab-content" id="content-design">
                <?php
                // Plugin-Theme und Formular-Layout kommen ZUERST (User-Reihenfolge), danach die freien
                // Design-Einstellungen und die Formular-Überschriften. Formular-Layout nutzt den
                // Form-Layout-Screenshot als Hintergrundbild; das Premium-Sidebar-Bild (englisch)
                // erscheint ausschließlich in der Lightbox über "Premium Sidebar Preview".
                $mrtr_premium_sidebar_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-form-premium-sidebar.png';
                $mrtr_theme_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-plugin-theme.png';
                $mrtr_layout_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-form-layout.png';
                $mrtr_design_colors_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-design-settings.png';
                ?>
                <h2><?php esc_html_e('Plugin Theme', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Activate a dark color mode for all pages of this plugin in the WordPress backend.', 'mobile-refuel-table-reservation'); ?></p>
                <div class="mrtr-pro-lock-media">
                    <img src="<?php echo esc_url($mrtr_theme_preview); ?>" alt="<?php esc_attr_e('Plugin Theme (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <h2 style="margin-top: 30px;"><?php esc_html_e('Form Layout', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Choose between different form layouts, such as the Premium Sidebar, and fine-tune the glass effect with opacity, blur and glow.', 'mobile-refuel-table-reservation'); ?></p>
                <div class="mrtr-pro-lock-media">
                    <img src="<?php echo esc_url($mrtr_layout_preview); ?>" alt="<?php esc_attr_e('Form Layout (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                            <a href="#" id="mrtr-premium-sidebar-preview-btn" class="button button-secondary" style="margin-left: 8px;">
                                <?php esc_html_e('Premium Sidebar Preview', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <h2 style="margin-top: 30px;"><?php esc_html_e('Design Settings', 'mobile-refuel-table-reservation'); ?></h2>
                <div class="mrtr-settings-grid">
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Form Background Color', 'mobile-refuel-table-reservation'); ?></h3>
                        <div class="mrtr-color-picker-group">
                            <input name="container_background" type="color" id="container_color_picker"
                                   value="<?php echo esc_attr($container_background); ?>">
                            <input name="container_background_text" type="text" id="container_background_input"
                                   value="<?php echo esc_attr($container_background); ?>"
                                   pattern="^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$"
                                   placeholder="#FFFFFF"
                                   class="mrtr-color-text-input">
                            <button type="button" id="apply_container_color_btn" class="button"><?php esc_html_e('Apply', 'mobile-refuel-table-reservation'); ?></button>
                        </div>
                        <p class="description"><?php esc_html_e('Choose the background color for the reservation form.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Text Color', 'mobile-refuel-table-reservation'); ?></h3>
                        <div class="mrtr-color-picker-group">
                            <input name="text_color" type="color" id="text_color_picker"
                                   value="<?php echo esc_attr($text_color); ?>">
                            <input name="text_color_text" type="text" id="text_color_input"
                                   value="<?php echo esc_attr($text_color); ?>"
                                   pattern="^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$"
                                   placeholder="#000000"
                                   class="mrtr-color-text-input">
                            <button type="button" id="apply_text_color_btn" class="button"><?php esc_html_e('Apply', 'mobile-refuel-table-reservation'); ?></button>
                        </div>
                        <p class="description"><?php esc_html_e('Choose the text color for the reservation form.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>
                </div>

                <div class="mrtr-pro-lock-media" style="margin-top: 30px;">
                    <img src="<?php echo esc_url($mrtr_design_colors_preview); ?>" alt="<?php esc_attr_e('Design Settings (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
                    <div class="mrtr-pro-lock-overlay-table">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <div style="position: relative; margin-top: 30px;">
                    <div class="mrtr-pro-lock-overlay-calendar">
                        <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                            <p><?php esc_html_e('Customizing form headings is only available in the Pro version.', 'mobile-refuel-table-reservation'); ?></p>
                            <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                                <?php esc_html_e('Upgrade to Pro now', 'mobile-refuel-table-reservation'); ?>
                            </a>
                        </div>
                    </div>
                    
                    <h2 style="margin-top: 10px; margin-bottom: 20px;"><?php esc_html_e('Form Headings', 'mobile-refuel-table-reservation'); ?></h2>
                    <p class="description" style="margin-bottom: 20px;"><?php esc_html_e('Customize the headings in the frontend reservation form. Leave the fields empty to use the default headings for the current language.', 'mobile-refuel-table-reservation'); ?></p>
                    
                    <div class="mrtr-form-headings-grid">
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Heading: Date Selection', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('When would you like to reserve? *', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Heading in the first step (date selection). Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('When would you like to reserve? *', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                        
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Heading: Booking Type', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('What would you like to book? *', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Heading for the selection between table reservation and event (only visible when events are enabled). Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('What would you like to book? *', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                        
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Text: Regular Reservation', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('Regular Reservation', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Text for the "Regular Reservation" tile (only visible when events are enabled). Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('Regular Reservation', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                        
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Text: Special Occasion', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('Special Occasion', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Text for the "Special Occasion" tile (only visible when events are enabled). Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('Special Occasion', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                        
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Heading: Occasion', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('Occasion *', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Heading for the occasion selection (only visible for event reservations). Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('Occasion *', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                        
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Heading: Number of Guests', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('For how many guests? *', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Heading in the second step (number of guests). Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('For how many guests? *', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                        
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Heading: Time', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('At what time? *', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Heading for the time selection. Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('At what time? *', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                        
                        <div class="mrtr-design-setting-card">
                            <h3><?php esc_html_e('Heading: Confirmation', 'mobile-refuel-table-reservation'); ?></h3>
                            <div>
                                <input type="text" disabled class="regular-text" style="width: 100%; max-width: 600px;" placeholder="<?php esc_attr_e('Confirm your reservation:', 'mobile-refuel-table-reservation'); ?>">
                                <p class="description"><?php esc_html_e('Heading in the last step (confirmation). Default:', 'mobile-refuel-table-reservation'); ?> "<?php esc_html_e('Confirm your reservation:', 'mobile-refuel-table-reservation'); ?>"</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mrtr-tab-content" id="content-language">
                <h2><?php esc_html_e('Language Settings', 'mobile-refuel-table-reservation'); ?></h2>
                <div class="mrtr-settings-grid">
                    <?php 
                    $wp_language = mrtr_get_wordpress_language();
                    $language_override = mrtr_get_option('mrtr_language_override', '');
                    $active_language = mrtr_get_current_language();
                    ?>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Current WordPress Language', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <strong style="font-size: 16px; color: #2271b1;"><?php echo esc_html(mrtr_get_language_name($wp_language)); ?></strong>
                            <p class="description"><?php esc_html_e('The plugin automatically uses your WordPress language. If your WordPress language is not available, English will be used.', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Override language', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <select name="mrtr_language_override" id="mrtr_language_override" style="width: 100%; max-width: 300px;">
                                <option value="auto" <?php selected(in_array($language_override, array('', 'auto'), true), true); ?>><?php esc_html_e('Automatic (WordPress language)', 'mobile-refuel-table-reservation'); ?></option>
                                <option value="de_DE" <?php selected($language_override, 'de_DE'); ?>>Deutsch</option>
                                <option value="en_US" <?php selected($language_override, 'en_US'); ?>>English (US)</option>
                                <option value="en_US_AMPM" <?php selected($language_override, 'en_US_AMPM'); ?>>English (US) - AM/PM</option>
                                <option value="en_GB" <?php selected($language_override, 'en_GB'); ?>><?php esc_html_e('English (UK)', 'mobile-refuel-table-reservation'); ?></option>
                                <option value="it_IT" <?php selected($language_override, 'it_IT'); ?>>Italiano</option>
                                <option value="es_ES" <?php selected($language_override, 'es_ES'); ?>>Español</option>
                                <option value="fr_FR" <?php selected($language_override, 'fr_FR'); ?>>Français</option>
                                <option value="pl_PL" <?php selected($language_override, 'pl_PL'); ?>>Polski</option>
                                <option value="ru_RU" <?php selected($language_override, 'ru_RU'); ?>><?php esc_html_e('Russian', 'mobile-refuel-table-reservation'); ?></option>
                                <option value="nl_NL" <?php selected($language_override, 'nl_NL'); ?>>Nederlands</option>
                            </select>
                            <p class="description"><?php esc_html_e('Override the automatic language detection. Leave it on "Automatic" to automatically follow WordPress language changes.', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Active Language', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <strong style="font-size: 16px; color: #46b450;"><?php echo esc_html(mrtr_get_language_name($active_language)); ?></strong>
                            <p class="description"><?php esc_html_e('This is the language the plugin currently uses for email templates and other features.', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mrtr-tab-content" id="content-app">
                <div class="mrtr-pro-lock-overlay-calendar">
                    <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                        <p><?php esc_html_e('The Progressive Web App (PWA) functionality is only available in the Pro version.', 'mobile-refuel-table-reservation'); ?></p>
                        <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                            <?php esc_html_e('Upgrade to Pro now', 'mobile-refuel-table-reservation'); ?>
                        </a>
                    </div>
                </div>
                
                <h2><?php esc_html_e('Progressive Web App (PWA)', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Transform your reservation system into an installable app for smartphones. Perfect for restaurant owners and staff to manage reservations on the go.', 'mobile-refuel-table-reservation'); ?></p>
                
                <div class="mrtr-settings-grid">
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('Enable PWA', 'mobile-refuel-table-reservation'); ?></h3>
                         <p class="description"><?php esc_html_e('Enables PWA functionality so that the app can be installed on the home screen.', 'mobile-refuel-table-reservation'); ?></p>
                        <div>
                            <label for="mrtr_pwa_enabled">
                                <input name="mrtr_pwa_enabled" type="checkbox" id="mrtr_pwa_enabled" value="1" disabled>
                                <?php esc_html_e('Enable Progressive Web App', 'mobile-refuel-table-reservation'); ?>
                            </label>
                        </div>
                    </div>
                    
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('App Name', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <input name="mrtr_pwa_app_name" type="text" id="mrtr_pwa_app_name"
                                   value="<?php echo esc_attr(get_bloginfo('name')); ?>"
                                   class="regular-text" style="width: 100%; max-width: 400px;" disabled>
                            <p class="description"><?php esc_html_e('The full name of the app displayed during installation.', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('App Short Name', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <input name="mrtr_pwa_app_short_name" type="text" id="mrtr_pwa_app_short_name"
                                   value="<?php echo esc_attr(substr(get_bloginfo('name'), 0, 12)); ?>"
                                   class="regular-text" style="width: 100%; max-width: 200px;" maxlength="12" disabled>
                            <p class="description"><?php esc_html_e('Short name for the home screen (max. 12 characters).', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    
                    <div class="mrtr-setting-card">
                        <h3><?php esc_html_e('App Color', 'mobile-refuel-table-reservation'); ?></h3>
                        <div class="mrtr-color-picker-group">
                            <input name="mrtr_pwa_app_color" type="color" id="mrtr_pwa_app_color_picker"
                                   value="#4A90E2" disabled>
                            <input name="mrtr_pwa_app_color_text" type="text" id="mrtr_pwa_app_color_input"
                                   value="#4A90E2"
                                   pattern="^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$"
                                   placeholder="#4A90E2"
                                   class="mrtr-color-text-input" disabled>
                            <button type="button" id="apply_pwa_app_color_btn" class="button" disabled><?php esc_html_e('Apply', 'mobile-refuel-table-reservation'); ?></button>
                        </div>
                        <p class="description"><?php esc_html_e('Main color of the app (for header, navigation, etc.).', 'mobile-refuel-table-reservation'); ?></p>
                    </div>
                    
                    <div class="mrtr-setting-card mrtr-setting-full-width">
                        <h3><?php esc_html_e('App Icon', 'mobile-refuel-table-reservation'); ?></h3>
                        <div>
                            <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
                                <input name="mrtr_pwa_icon_url" type="url" id="mrtr_pwa_icon_url"
                                       value=""
                                       class="regular-text" style="width: 100%; max-width: 500px;"
                                       placeholder="https://example.com/icon-512x512.png" disabled>
                                <button type="button" id="mrtr_pwa_icon_upload_btn" class="button" disabled>
                                    <span class="dashicons dashicons-upload" style="vertical-align: middle;"></span>
                                    <?php esc_html_e('Upload icon', 'mobile-refuel-table-reservation'); ?>
                                </button>
                            </div>
                            <p class="description"><?php esc_html_e('Square icon (at least 512x512 pixels, PNG format recommended). This icon appears on your smartphone\'s home screen when the app is installed.', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                </div>

                <h2 style="margin-top: 30px;"><?php esc_html_e('Push Notifications', 'mobile-refuel-table-reservation'); ?></h2>
                <p class="description"><?php esc_html_e('Receive real-time notifications on your smartphone for new reservations.', 'mobile-refuel-table-reservation'); ?></p>

                <div class="mrtr-settings-grid">
                    <div class="mrtr-setting-card mrtr-setting-full-width">
                        <h3><?php esc_html_e('Push Status & Configuration', 'mobile-refuel-table-reservation'); ?></h3>
                        <p class="description"><?php esc_html_e('When enabled, the app will ask for permission to send notifications on first launch. The necessary security keys are generated automatically in the background.', 'mobile-refuel-table-reservation'); ?></p>      
                        <div class="mrtr-push-grid">
                           
                                <div class="mrtr-push-checkbox-container">
                                    <label for="mrtr_pwa_push_enabled">
                                        <input name="mrtr_pwa_push_enabled" type="checkbox" id="mrtr_pwa_push_enabled" value="1" disabled>
                                        <strong><?php esc_html_e('Enable push notifications', 'mobile-refuel-table-reservation'); ?></strong>
                                    </label>
                                </div>
                                
                                <div class="mrtr-push-buttons-container">
                                    <button type="button" class="button button-secondary" disabled>
                                        <span class="dashicons dashicons-admin-generic" style="vertical-align: middle; margin-right: 5px;"></span>
                                        <?php esc_html_e('Advanced Settings (VAPID)', 'mobile-refuel-table-reservation'); ?>
                                    </button>
                                    
                                    <button type="button" id="mrtr_pwa_test_push_btn" class="button button-secondary" disabled>
                                        <span class="dashicons dashicons-megaphone" style="vertical-align: middle; margin-right: 5px;"></span>
                                        <?php esc_html_e('Send test push', 'mobile-refuel-table-reservation'); ?>
                                    </button>
                                    
                                    <button type="button" id="mrtr_pwa_clear_subscriptions_btn" class="button button-secondary" style="background: #dc3232; color: white; border-color: #dc3232;" disabled>
                                        <span class="dashicons dashicons-trash" style="vertical-align: middle; margin-right: 5px;"></span>
                                        <?php esc_html_e('Delete old subscriptions', 'mobile-refuel-table-reservation'); ?>
                                    </button>
                                </div>
                          
                        </div>
                    </div>
                </div>
                
                <div class="mrtr-app-install-box" style="background: linear-gradient(135deg, #4A90E2 0%, #357ABD 100%); color: white; padding: 40px 20px; border-radius: 12px; margin-top: 30px; text-align: center; opacity: 0.6;">
                    <div style="display: flex; flex-direction: column; gap: 30px; align-items: center; justify-content: center; min-height: 300px;">
                        <div style="max-width: 600px; text-align: center;">
                            <h3 style="margin: 0 0 15px; font-size: 28px; color: white; font-weight: 700;"><?php echo esc_html(get_bloginfo('name')); ?></h3>
                            <p style="margin: 0 0 25px; opacity: 0.9; font-size: 16px; line-height: 1.5;">
                                <?php esc_html_e('Install the app on your smartphone to manage reservations on the go.', 'mobile-refuel-table-reservation'); ?>
                            </p>
                        </div>
                        
                        <div style="text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; background: rgba(255,255,255,0.1); padding: 25px; border-radius: 15px; backdrop-filter: blur(5px);">
                            <div style="background: white; padding: 15px; border-radius: 12px; display: inline-block; line-height: 0; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
                                <div style="width: 180px; height: 180px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; color: #999;">QR</div>
                            </div>
                            <p style="margin: 15px 0 0; font-size: 14px; font-weight: 600; color: white;"><?php esc_html_e('Scan QR code', 'mobile-refuel-table-reservation'); ?></p>
                        </div>
                    </div>
                    
                    <div style="margin-top: 30px; padding-top: 25px; border-top: 1px solid rgba(255,255,255,0.2);">
                        <h4 style="margin: 0 0 15px; font-size: 16px; color: white; font-weight: 600;"><?php esc_html_e('📱 How to install the app', 'mobile-refuel-table-reservation'); ?></h4>
                        <div class="mrtr-install-grid">
                            <div style="background: rgba(255,255,255,0.1); padding: 20px; border-radius: 8px;">
                                <h5 style="margin: 0 0 12px; color: white; font-size: 14px; font-weight: 600;">🍎 iOS (iPhone/iPad):</h5>
                                <ol style="margin: 0; padding-left: 20px; color: rgba(255,255,255,0.9); font-size: 13px; line-height: 1.8;">
                                    <li><?php esc_html_e('Open the link in Safari', 'mobile-refuel-table-reservation'); ?></li>
                                    <li><?php esc_html_e('Tap the share icon (square with arrow)', 'mobile-refuel-table-reservation'); ?></li>
                                    <li><?php esc_html_e('Select "Add to Home Screen"', 'mobile-refuel-table-reservation'); ?></li>
                                </ol>
                            </div>
                            <div style="background: rgba(255,255,255,0.1); padding: 20px; border-radius: 8px;">
                                <h5 style="margin: 0 0 12px; color: white; font-size: 14px; font-weight: 600;">🤖 Android:</h5>
                                <ol style="margin: 0; padding-left: 20px; color: rgba(255,255,255,0.9); font-size: 13px; line-height: 1.8;">
                                    <li><?php esc_html_e('Open the link in Chrome', 'mobile-refuel-table-reservation'); ?></li>
                                    <li><?php esc_html_e('Tap the menu (⋮)', 'mobile-refuel-table-reservation'); ?></li>
                                    <li><?php esc_html_e('Select "Add to Home Screen"', 'mobile-refuel-table-reservation'); ?></li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <p class="submit">
            <input type="submit" name="mrtr_einstellungen_submit" class="button button-primary" value="<?php esc_attr_e('Save Settings', 'mobile-refuel-table-reservation'); ?>">
        </p>
    </form>

        </div><!-- .mrtr-settings-main -->

        <div class="mrtr-settings-sidebar">
            <div class="mrtr-settings-upgrade-card">
                <div class="mrtr-settings-upgrade-header">
                    <span class="mrtr-settings-upgrade-icon">⭐</span>
                    <h3><?php esc_html_e('Upgrade to Pro', 'mobile-refuel-table-reservation'); ?></h3>
                </div>
                <p><?php esc_html_e('Extend your plugin with professional features', 'mobile-refuel-table-reservation'); ?></p>

                <div class="mrtr-settings-upgrade-mini-grid">
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">⚙️</span>
                        <strong><?php esc_html_e('Capacity Planning', 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">🍽️</span>
                        <strong><?php esc_html_e('Capacity Planning - Kitchen', 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">🎉</span>
                        <strong><?php esc_html_e('Event Management', 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">🏖️</span>
                        <strong><?php esc_html_e('Vacation & Season Management', 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">🚫</span>
                        <strong><?php esc_html_e("Block Today's Availability", 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">📱</span>
                        <strong><?php esc_html_e('Smartphone App (PWA)', 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">🖼️</span>
                        <strong><?php esc_html_e('Premium Sidebar Form', 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                    <div class="mrtr-settings-upgrade-mini-card">
                        <span class="mrtr-settings-upgrade-mini-icon">📝</span>
                        <strong><?php esc_html_e('Custom Booking Forms', 'mobile-refuel-table-reservation'); ?></strong>
                    </div>
                </div>

                <div class="mrtr-settings-upgrade-badges">
                    <span class="mrtr-settings-upgrade-badge"><?php esc_html_e('14-day free trial', 'mobile-refuel-table-reservation'); ?></span>
                </div>
                <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary">
                    <?php esc_html_e('Upgrade to Pro now', 'mobile-refuel-table-reservation'); ?>
                </a>
            </div>
        </div><!-- .mrtr-settings-sidebar -->
    </div><!-- .mrtr-settings-layout -->
</div><!-- .mrtr-admin-wrap -->

<!-- Premium Sidebar Lightbox -->
<div id="mrtr-premium-lightbox" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.82); z-index:100050; cursor:zoom-out; align-items:center; justify-content:center; padding:40px;">
    <img src="<?php echo esc_url($mrtr_premium_sidebar_preview); ?>" alt="<?php esc_attr_e('Premium sidebar booking form (Pro Version)', 'mobile-refuel-table-reservation'); ?>"
         style="max-width:min(1100px,92vw); max-height:88vh; width:auto; height:auto; border-radius:10px; box-shadow:0 20px 60px rgba(0,0,0,0.5); cursor:default; background:#fff;" />
</div>
<script>
(function($) {
    $(document).on('click', '#mrtr-premium-sidebar-preview-btn', function(e) {
        e.preventDefault();
        $('#mrtr-premium-lightbox').css('display', 'flex');
    });
    $(document).on('click', '#mrtr-premium-lightbox', function() {
        $(this).hide();
    });
    $(document).on('keyup', function(e) {
        if (e.key === 'Escape') { $('#mrtr-premium-lightbox').hide(); }
    });
})(jQuery);
</script>
