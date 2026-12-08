<?php
// admin/dashboard.php
// Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-lokale Variablen

// Globale Instanz verwenden
global $mrtr_db_reservierungen_instanz_global;
if (!isset($mrtr_db_reservierungen_instanz_global)) {
    $mrtr_db_reservierungen_instanz_global = new MRTR_DB_Reservierungen();
}

// Diese Woche: Montag bis Sonntag der aktuellen Woche (für die untere Leiste)
$now = current_time('timestamp');
$woche_start = strtotime('monday this week', $now);
$woche_ende = strtotime('sunday this week 23:59:59', $now);
$woche_start_sql = wp_date('Y-m-d', $woche_start);
$woche_ende_sql = wp_date('Y-m-d', $woche_ende);

$woche_filter = "datum >= '{$woche_start_sql}' AND datum <= '{$woche_ende_sql}'";
$woche_reservierungen = $mrtr_db_reservierungen_instanz_global->alle_reservierungen_holen(PHP_INT_MAX, 0, 'datum', 'ASC', $woche_filter);

// ── Offene Reservierungen: 3 Zeiträume (Heute / Morgen bis Wochenende / Nächste Woche und weiter) ──
$heute_ymd_dash = current_time('Y-m-d');
$zukunft_reservierungen = $mrtr_db_reservierungen_instanz_global->alle_reservierungen_holen(PHP_INT_MAX, 0, 'datum', 'ASC', "datum >= '{$heute_ymd_dash}'");
// Nach Datum + Uhrzeit sortieren (zweites Sortierkriterium)
usort($zukunft_reservierungen, function ($a, $b) {
    $cmp = strcmp($a->datum, $b->datum);
    if ($cmp !== 0) { return $cmp; }
    return strcmp($a->uhrzeit, $b->uhrzeit);
});

// Zeiträume initialisieren
$mrtr_zeitraeume = [
    'heute' => [
        'titel'              => __('Today', 'mobile-refuel-table-reservation'),
        'pending'            => [],
        'storno'             => [],
        'pending_personen'   => 0,
        'bestaetigt_anzahl'  => 0,
        'bestaetigt_personen' => 0,
    ],
    'woche' => [
        'titel'              => __('Tomorrow and rest of the week', 'mobile-refuel-table-reservation'),
        'pending'            => [],
        'storno'             => [],
        'pending_personen'   => 0,
        'bestaetigt_anzahl'  => 0,
        'bestaetigt_personen' => 0,
    ],
    'spaeter' => [
        'titel'              => __('Next week and beyond', 'mobile-refuel-table-reservation'),
        'pending'            => [],
        'storno'             => [],
        'pending_personen'   => 0,
        'bestaetigt_anzahl'  => 0,
        'bestaetigt_personen' => 0,
    ],
];

foreach ($zukunft_reservierungen as $res) {
    if ($res->datum === $heute_ymd_dash) {
        $bucket_key = 'heute';
    } elseif ($res->datum <= $woche_ende_sql) {
        $bucket_key = 'woche';
    } else {
        $bucket_key = 'spaeter';
    }
    $bucket =& $mrtr_zeitraeume[$bucket_key];

    if ($res->status === 'AUSSTEHEND') {
        $bucket['pending'][] = $res;
        $bucket['pending_personen'] += intval($res->personen);
    } elseif ($res->status === 'STORNIERT' || $res->status === 'ABGELEHNT') {
        $bucket['storno'][] = $res;
    } elseif ($res->status === 'BESTÄTIGT') {
        $bucket['bestaetigt_anzahl']++;
        $bucket['bestaetigt_personen'] += intval($res->personen);
    }
}
unset($bucket);

// Untere Leiste: bestätigte Reservierungen pro Zeitraum
$bar_heute = [
    'anzahl'   => $mrtr_zeitraeume['heute']['bestaetigt_anzahl'],
    'personen' => $mrtr_zeitraeume['heute']['bestaetigt_personen'],
];
// Diese Woche (inkl. heute und vergangener Tage dieser Woche)
$bar_woche = ['anzahl' => 0, 'personen' => 0];
foreach ($woche_reservierungen as $res) {
    if ($res->status === 'BESTÄTIGT') {
        $bar_woche['anzahl']++;
        $bar_woche['personen'] += intval($res->personen);
    }
}
$bar_spaeter = [
    'anzahl'   => $mrtr_zeitraeume['spaeter']['bestaetigt_anzahl'],
    'personen' => $mrtr_zeitraeume['spaeter']['bestaetigt_personen'],
];

// Validierung wichtiger Einstellungen
$validierung_warnungen = [];
$wochentag_zeiten = get_option('mrtr_wochentag_zeiten', []);
$hat_oeffnungszeiten = false;
foreach ($wochentag_zeiten as $tag_settings) {
    if (isset($tag_settings['aktiv']) && $tag_settings['aktiv'] === '1') {
        $hat_oeffnungszeiten = true;
        break;
    }
}
if (!$hat_oeffnungszeiten) {
    $validierung_warnungen[] = [
        'type' => 'warning',
        'message' => esc_html__('No opening hours configured. Please configure at least one weekday.', 'mobile-refuel-table-reservation'),
        'link' => admin_url('admin.php?page=db-reservierungen-einstellungen&tab=opening-hours'),
        'link_text' => esc_html__('Configure Opening Hours', 'mobile-refuel-table-reservation')
    ];
}

$benachrichtigungs_email = get_option('mrtr_benachrichtigungs_email', '');
if (empty($benachrichtigungs_email)) {
    $admin_email = get_option('admin_email');
    if (empty($admin_email)) {
        $validierung_warnungen[] = [
            'type' => 'error',
            'message' => esc_html__('No email address configured for notifications.', 'mobile-refuel-table-reservation'),
            'link' => admin_url('admin.php?page=db-reservierungen-einstellungen&tab=general'),
            'link_text' => esc_html__('Configure Email Address', 'mobile-refuel-table-reservation')
        ];
    }
}

$current_language = mrtr_get_option('mrtr_language', '');
if (empty($current_language)) {
    $validierung_warnungen[] = [
        'type' => 'warning',
        'message' => esc_html__('No language selected. Please select a language for the plugin.', 'mobile-refuel-table-reservation'),
        'link' => admin_url('admin.php?page=db-reservierungen-einstellungen&tab=language'),
        'link_text' => esc_html__('Select Language', 'mobile-refuel-table-reservation')
    ];
}

// Prüfe ob Shortcode bereits auf einer Seite verwendet wird
$shortcode_seite_gefunden = false;
$pages_with_shortcode = [];
$pages = get_pages();
foreach ($pages as $page) {
    if (has_shortcode($page->post_content, 'reservation-form')) {
        $shortcode_seite_gefunden = true;
        $pages_with_shortcode[] = $page;
    }
}
$posts = get_posts(['numberposts' => -1]);
foreach ($posts as $post) {
    if (has_shortcode($post->post_content, 'reservation-form')) {
        $shortcode_seite_gefunden = true;
        $pages_with_shortcode[] = $post;
    }
}
?>

<div class="wrap mrtr-admin-wrap mrtr-dashboard-page">
    <h1 class="wp-heading-inline"><?php esc_html_e('Dashboard', 'mobile-refuel-table-reservation'); ?></h1>
    <hr class="wp-header-end">

    <?php
    // Erfolgsmeldung nach Wizard-Abschluss
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for display message only
    if (isset($_GET['wizard_completed']) && $_GET['wizard_completed'] === '1') :
    ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <strong><?php esc_html_e('Setup complete!', 'mobile-refuel-table-reservation'); ?></strong>
                <?php esc_html_e('Your reservation system is now set up. Add the shortcode', 'mobile-refuel-table-reservation'); ?> <code>[reservation-form]</code> <?php esc_html_e('to a page to display the form.', 'mobile-refuel-table-reservation'); ?>
            </p>
        </div>
    <?php endif; ?>

    <?php
    // Prüfe ob Wizard noch nicht abgeschlossen wurde (Wegklicken wird pro Benutzer gespeichert)
    $wizard_completed = get_transient('mrtr_setup_wizard_completed');
    $wizard_notice_dismissed = get_user_meta(get_current_user_id(), 'mrtr_wizard_notice_dismissed', true);
    if (!$wizard_completed && $wizard_notice_dismissed !== '1') :
    ?>
        <div class="notice notice-info is-dismissible mrtr-wizard-notice" data-nonce="<?php echo esc_attr(wp_create_nonce('mrtr_dismiss_wizard_notice')); ?>">
            <p>
                <strong><?php esc_html_e('Welcome!', 'mobile-refuel-table-reservation'); ?></strong>
                <?php esc_html_e('Run the setup wizard to quickly set up your reservation system.', 'mobile-refuel-table-reservation'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1')); ?>" class="button button-primary" style="margin-left: 10px;">
                    <?php esc_html_e('Start Setup Wizard', 'mobile-refuel-table-reservation'); ?>
                </a>
            </p>
        </div>
    <?php endif; ?>

    <?php if (!empty($validierung_warnungen)) : ?>
        <div class="mrtr-dashboard-warnings">
            <?php foreach ($validierung_warnungen as $warnung) : ?>
                <div class="notice notice-<?php echo esc_attr($warnung['type']); ?> is-dismissible">
                    <p>
                        <strong><?php echo esc_html($warnung['message']); ?></strong>
                        <a href="<?php echo esc_url($warnung['link']); ?>" class="button button-small" style="margin-left: 10px;">
                            <?php echo esc_html($warnung['link_text']); ?>
                        </a>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Quick Actions -->
    <div class="mrtr-dashboard-quick-actions">
        <h2><?php esc_html_e('Quick Access', 'mobile-refuel-table-reservation'); ?></h2>
        <div class="mrtr-quick-actions-grid">
            <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-neu')); ?>" class="mrtr-quick-action">
                <span class="dashicons dashicons-plus-alt"></span>
                <span><?php esc_html_e('New Reservation', 'mobile-refuel-table-reservation'); ?></span>
            </a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-kalender')); ?>" class="mrtr-quick-action">
                <span class="dashicons dashicons-calendar-alt"></span>
                <span><?php esc_html_e('Calendar', 'mobile-refuel-table-reservation'); ?></span>
            </a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-einstellungen')); ?>" class="mrtr-quick-action">
                <span class="dashicons dashicons-admin-settings"></span>
                <span><?php esc_html_e('Settings', 'mobile-refuel-table-reservation'); ?></span>
            </a>
        </div>
    </div>

    <?php
    // Zeilen-Renderer für Reservierungs-Karten (offen & storniert)
    $mrtr_res_list_base = admin_url('admin.php?page=db-reservierungen');
    $mrtr_lang_day_names = mrtr_get_datepicker_day_names(mrtr_get_current_language());
    $mrtr_render_res_row = function ($res, $is_storno = false, $target_filter = 'heute') use ($mrtr_res_list_base, $mrtr_lang_day_names) {
        $url       = add_query_arg(['filter' => $target_filter, 'open_modal' => intval($res->id)], $mrtr_res_list_base);
        $ts        = strtotime($res->datum);
        $day_abbr  = isset($mrtr_lang_day_names['short'][(int) date('w', $ts)]) ? $mrtr_lang_day_names['short'][(int) date('w', $ts)] : '';
        $date_num  = date('j/n', $ts);
        $classes   = 'mrtr-res-row' . ($is_storno ? ' mrtr-res-row-storno' : ' mrtr-res-row-open');
        ?>
        <div class="<?php echo esc_attr($classes); ?>">
            <a href="<?php echo esc_url($url); ?>" class="mrtr-res-link">
                <span class="mrtr-res-date">
                    <span class="mrtr-res-day"><?php echo esc_html($day_abbr); ?></span>
                    <span class="mrtr-res-date-num"><?php echo esc_html($date_num); ?></span>
                </span>
                <span class="mrtr-res-info">
                    <span class="mrtr-res-primary"><?php echo esc_html(mrtr_format_time($res->uhrzeit)); ?> · <?php echo esc_html($res->name); ?><?php
                    // Dokument-Icon bei vorhandener Nachricht, Inhalt als Hover-Tooltip
                    // über den body-ebenen Fixed-Layer (mrtr-lock-tooltip-fixed)
                    $mrtr_row_msg = isset($res->nachricht) ? trim((string) $res->nachricht) : '';
                    if ($mrtr_row_msg !== '' && $mrtr_row_msg !== '-') :
                    ?><span class="mrtr-tooltip-trigger mrtr-res-msg-trigger" style="display:inline-flex;align-items:center;vertical-align:middle;cursor:help;margin-left:6px;"><span class="dashicons dashicons-media-document" style="font-size:18px;width:18px;height:18px;margin:0;vertical-align:middle;"></span><div class="mrtr-tooltip mrtr-locked-tooltip-src" style="display:none;"><?php echo esc_html($mrtr_row_msg); ?></div></span><?php endif; ?></span>
                    <span class="mrtr-res-secondary"><?php echo esc_html($res->personen); ?> <?php esc_html_e('Guests', 'mobile-refuel-table-reservation'); ?> · <?php esc_html_e('Table Reservation', 'mobile-refuel-table-reservation'); ?></span>
                </span>
            </a>
            <?php if ($is_storno) :
                $storno_label = ($res->status === 'ABGELEHNT') ? __('Declined', 'mobile-refuel-table-reservation') : __('Cancelled', 'mobile-refuel-table-reservation');
                $storno_class = ($res->status === 'ABGELEHNT') ? 'mrtr-storno-badge-rejected' : 'mrtr-storno-badge-canceled';
                ?>
                <span class="mrtr-storno-badge <?php echo esc_attr($storno_class); ?>"><?php echo esc_html($storno_label); ?></span>
            <?php else :
                // Gleiche Status-URLs (aktion=status_aendern + Nonce, Kalender-Seite) wie in der
                // Reservierungsübersicht, damit der dortige Flow 1:1 greift.
                $mrtr_status_base = admin_url('admin.php?page=db-reservierungen-kalender');
                $confirm_url = add_query_arg([
                    'aktion' => 'status_aendern',
                    'id'     => intval($res->id),
                    'status' => 'BESTÄTIGT',
                    'nonce'  => wp_create_nonce('status_change_' . intval($res->id)),
                ], $mrtr_status_base);
                $reject_url  = add_query_arg([
                    'aktion' => 'status_aendern',
                    'id'     => intval($res->id),
                    'status' => 'ABGELEHNT',
                    'nonce'  => wp_create_nonce('status_change_' . intval($res->id)),
                ], $mrtr_status_base);
                ?>
                <span class="mrtr-res-actions">
                    <a href="<?php echo esc_url($confirm_url); ?>" class="mrtr-res-btn mrtr-res-btn-confirm" data-res-id="<?php echo esc_attr(intval($res->id)); ?>"><span class="dashicons dashicons-yes"></span><?php esc_html_e('Confirm', 'mobile-refuel-table-reservation'); ?></a>
                    <a href="<?php echo esc_url($reject_url); ?>" class="mrtr-res-btn mrtr-res-btn-reject" data-res-id="<?php echo esc_attr(intval($res->id)); ?>"><span class="dashicons dashicons-no"></span><?php esc_html_e('Reject', 'mobile-refuel-table-reservation'); ?></a>
                </span>
            <?php endif; ?>
        </div>
        <?php
    };

    // Untertitel je Zeitraum (Datumsangaben in der aktiven Plugin-Sprache)
    $mrtr_ts_heute   = strtotime($heute_ymd_dash);
    $mrtr_ts_morgen  = strtotime('+1 day', $mrtr_ts_heute);
    $mrtr_ts_naechste = strtotime($woche_ende_sql . ' +1 day');
    $mrtr_zeitraum_subtitles = [
        'heute'   => mrtr_format_date($heute_ymd_dash),
        'woche'   => mrtr_format_date(date('Y-m-d', $mrtr_ts_morgen)) . ' – ' . mrtr_format_date($woche_ende_sql),
        'spaeter' => sprintf(__('From %s', 'mobile-refuel-table-reservation'), mrtr_format_date(date('Y-m-d', $mrtr_ts_naechste))),
    ];
    ?>
    <?php
    $mrtr_zeitraum_filter_map = [
        'heute'   => 'heute',
        'woche'   => 'woche',
        'spaeter' => 'naechste_woche',
    ];
    ?>
    <div class="mrtr-dashboard-columns">
        <?php foreach ($mrtr_zeitraeume as $mrtr_zeit_key => $mrtr_zeitraum) : ?>
        <div class="mrtr-dashboard-card mrtr-period-card">
            <div class="mrtr-period-header">
                <div class="mrtr-period-title-wrap">
                    <h2><?php echo esc_html($mrtr_zeitraum['titel']); ?></h2>
                    <p class="mrtr-period-subtitle"><?php echo esc_html($mrtr_zeitraum_subtitles[$mrtr_zeit_key]); ?></p>
                </div>
                <span class="mrtr-period-counter"><?php echo esc_html(count($mrtr_zeitraum['pending'])); ?></span>
            </div>
            <div class="mrtr-period-list">
                <?php if (empty($mrtr_zeitraum['pending'])) : ?>
                    <p class="mrtr-period-empty"><?php esc_html_e('No pending reservations', 'mobile-refuel-table-reservation'); ?></p>
                <?php else : ?>
                    <?php foreach ($mrtr_zeitraum['pending'] as $mrtr_res) : ?>
                        <?php $mrtr_render_res_row($mrtr_res, false, $mrtr_zeitraum_filter_map[$mrtr_zeit_key] ?? 'heute'); ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($mrtr_zeitraum['storno'])) : ?>
            <div class="mrtr-period-storno">
                <h3><?php esc_html_e('Cancellations', 'mobile-refuel-table-reservation'); ?></h3>
                <?php foreach ($mrtr_zeitraum['storno'] as $mrtr_res) : ?>
                    <?php $mrtr_render_res_row($mrtr_res, true, 'storniert'); ?>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="mrtr-period-total">
                <span class="mrtr-period-total-label"><?php esc_html_e('Total', 'mobile-refuel-table-reservation'); ?>:</span>
                <strong><?php echo esc_html(count($mrtr_zeitraum['pending'])); ?> <?php esc_html_e('Reservations', 'mobile-refuel-table-reservation'); ?> · <?php echo esc_html($mrtr_zeitraum['pending_personen']); ?> <?php esc_html_e('Guests', 'mobile-refuel-table-reservation'); ?></strong>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php
    // Reservierungsdaten der offenen Kacheln für den Confirm-Flow (Live-Update der Zähler)
    $mrtr_js_reservierungen = [];
    foreach ($mrtr_zeitraeume as $mrtr_zeitraum_data) {
        foreach ($mrtr_zeitraum_data['pending'] as $mrtr_js_res) {
            $mrtr_status_base = admin_url('admin.php?page=db-reservierungen-kalender');
            $mrtr_js_reservierungen[] = [
                'id'       => intval($mrtr_js_res->id),
                'name'     => $mrtr_js_res->name,
                'email'    => $mrtr_js_res->email,
                'telefon'  => $mrtr_js_res->telefon,
                'datum'    => mrtr_format_date($mrtr_js_res->datum),
                'uhrzeit'  => mrtr_format_time($mrtr_js_res->uhrzeit),
                'personen' => intval($mrtr_js_res->personen),
                // Zeitraum-Bucket wie in der unteren Leiste (für Live-Update der Bestätigt-Statistik)
                'bucket'   => ($mrtr_js_res->datum === $heute_ymd_dash) ? 'heute' : (($mrtr_js_res->datum <= $woche_ende_sql) ? 'woche' : 'spaeter'),
                'status'   => $mrtr_js_res->status,
                'bestaetigen_url' => add_query_arg([
                    'aktion' => 'status_aendern',
                    'id'     => intval($mrtr_js_res->id),
                    'status' => 'BESTÄTIGT',
                    'nonce'  => wp_create_nonce('status_change_' . intval($mrtr_js_res->id)),
                ], $mrtr_status_base),
                'ablehnen_url' => add_query_arg([
                    'aktion' => 'status_aendern',
                    'id'     => intval($mrtr_js_res->id),
                    'status' => 'ABGELEHNT',
                    'nonce'  => wp_create_nonce('status_change_' . intval($mrtr_js_res->id)),
                ], $mrtr_status_base),
            ];
        }
    }
    if (wp_script_is('mrtr-dashboard-script', 'enqueued')) {
        wp_add_inline_script('mrtr-dashboard-script', 'var mrtrDashboardData = ' . wp_json_encode($mrtr_js_reservierungen) . ';', 'after');
    }
    ?>

    <!-- Untere Leiste: Bestätigte Reservierungen pro Zeitraum -->
    <div class="mrtr-dashboard-bottom-bar">
        <div class="mrtr-bottom-stats">
            <span class="mrtr-bottom-highlight"><?php esc_html_e('Confirmed', 'mobile-refuel-table-reservation'); ?></span>
            <span><?php esc_html_e('Today', 'mobile-refuel-table-reservation'); ?>: <strong data-mrtr-bar="heute"><?php echo esc_html($bar_heute['anzahl']); ?> <?php esc_html_e('Reservations', 'mobile-refuel-table-reservation'); ?> · <?php echo esc_html($bar_heute['personen']); ?> <?php esc_html_e('Guests', 'mobile-refuel-table-reservation'); ?></strong></span>
            <span><?php esc_html_e('This week', 'mobile-refuel-table-reservation'); ?>: <strong data-mrtr-bar="woche"><?php echo esc_html($bar_woche['anzahl']); ?> <?php esc_html_e('Reservations', 'mobile-refuel-table-reservation'); ?> · <?php echo esc_html($bar_woche['personen']); ?> <?php esc_html_e('Guests', 'mobile-refuel-table-reservation'); ?></strong></span>
            <span><?php esc_html_e('Next week & beyond', 'mobile-refuel-table-reservation'); ?>: <strong data-mrtr-bar="spaeter"><?php echo esc_html($bar_spaeter['anzahl']); ?> <?php esc_html_e('Reservations', 'mobile-refuel-table-reservation'); ?> · <?php echo esc_html($bar_spaeter['personen']); ?> <?php esc_html_e('Guests', 'mobile-refuel-table-reservation'); ?></strong></span>
        </div>
        <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen&filter=alle')); ?>" class="mrtr-bottom-link">
            <?php esc_html_e('View all reservations', 'mobile-refuel-table-reservation'); ?>
        </a>
    </div>

    <?php
    // Pro-Funktionen "Verfügbarkeiten ausbuchen / Intervall-Ausbuchung": hier gibt es
    // bewusst KEINEN Funktionscode, nur die Pro-Screenshot-Vorschau als Hintergrund
    // mit Lockout darüber (wie in den Einstellungen).
    $mrtr_dash_verfuegbarkeiten_preview = plugin_dir_url(dirname(__FILE__)) . 'assets/img/pro-verfuegbarkeiten-intervall.png';
    ?>
    <div class="mrtr-pro-lock-media mrtr-dashboard-pro-lock">
        <img src="<?php echo esc_url($mrtr_dash_verfuegbarkeiten_preview); ?>" alt="<?php esc_attr_e('Dashboard availability with interval based booking out (Pro Version)', 'mobile-refuel-table-reservation'); ?>" />
        <div class="mrtr-pro-lock-overlay-table">
            <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                    <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                </a>
            </div>
        </div>
    </div>

    <!-- Shortcode-Box -->
    <div class="mrtr-dashboard-shortcode-box">
        <h2><?php esc_html_e('Embed Reservation Form', 'mobile-refuel-table-reservation'); ?></h2>
        <p><?php esc_html_e('Add the following shortcode to a page or post to display the reservation form:', 'mobile-refuel-table-reservation'); ?></p>
        <div class="mrtr-shortcode-display">
            <code id="mrtr-shortcode-text">[reservation-form]</code>
            <button type="button" class="button button-primary" id="mrtr-copy-shortcode">
                <span class="dashicons dashicons-clipboard"></span>
                <?php esc_html_e('Copy', 'mobile-refuel-table-reservation'); ?>
            </button>
        </div>
        <?php if ($shortcode_seite_gefunden) : ?>
            <p class="mrtr-shortcode-status success">
                <span class="dashicons dashicons-yes-alt"></span>
                <?php esc_html_e('Shortcode has already been used on the following pages:', 'mobile-refuel-table-reservation'); ?>
                <?php foreach ($pages_with_shortcode as $item) : ?>
                    <a href="<?php echo esc_url( get_edit_post_link( $item->ID ) ); ?>" target="_blank"><?php echo esc_html( $item->post_title ); ?></a><?php echo esc_html( ( $item !== end( $pages_with_shortcode ) ) ? ', ' : '' ); ?>
                <?php endforeach; ?>
            </p>
        <?php else : ?>
            <p class="mrtr-shortcode-status warning">
                <span class="dashicons dashicons-warning"></span>
                <?php esc_html_e('The shortcode has not been used on any page yet.', 'mobile-refuel-table-reservation'); ?>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=page')); ?>" class="button button-small" style="margin-left: 10px;">
                    <?php esc_html_e('Create New Page', 'mobile-refuel-table-reservation'); ?>
                </a>
            </p>
        <?php endif; ?>
    </div>
</div>
