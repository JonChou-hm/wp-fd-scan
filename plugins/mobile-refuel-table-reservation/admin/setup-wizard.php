<?php
// admin/setup-wizard.php
// Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-lokale Variablen

// Prüfe ob Wizard bereits durchgeführt wurde
$wizard_completed = get_transient('mrtr_setup_wizard_completed');
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for step display only
$current_step = isset($_GET['step']) ? intval($_GET['step']) : 1;

// Wenn Wizard bereits abgeschlossen und nicht explizit neu gestartet
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for restart check only
if ($wizard_completed && !isset($_GET['restart'])) {
    wp_safe_redirect(admin_url('admin.php?page=db-reservierungen-dashboard'));
    exit;
}

// Formular-Verarbeitung erfolgt jetzt im admin_init Hook (handle_setup_wizard_submit)
// in mobile-refuel-tischreservierungen.php, damit Redirects funktionieren, bevor Header gesendet werden

// Fehler aus URL lesen
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for display message only
$wizard_error = isset($_GET['error']) && $_GET['error'] === 'no_day' ? esc_html__('Please enable at least one weekday for reservations.', 'mobile-refuel-table-reservation') : '';

// Wochentage für Schritt 2
if (function_exists('mrtr_get_wochentage')) {
    $wochentage = mrtr_get_wochentage();
} else {
    // Fallback falls Funktion nicht verfügbar
    $wochentage = [
        'montag' => __('Monday', 'mobile-refuel-table-reservation'),
        'dienstag' => __('Tuesday', 'mobile-refuel-table-reservation'),
        'mittwoch' => __('Wednesday', 'mobile-refuel-table-reservation'),
        'donnerstag' => __('Thursday', 'mobile-refuel-table-reservation'),
        'freitag' => __('Friday', 'mobile-refuel-table-reservation'),
        'samstag' => __('Saturday', 'mobile-refuel-table-reservation'),
        'sonntag' => __('Sunday', 'mobile-refuel-table-reservation')
    ];
}
$wochentag_zeiten = get_option('mrtr_wochentag_zeiten', []);
$standard_beginn = '11:00';
$standard_ende = '22:00';
foreach ($wochentage as $tag_key => $tag_name) {
    if (!isset($wochentag_zeiten[$tag_key])) {
        $wochentag_zeiten[$tag_key] = [
            'aktiv' => '0',
            'beginn' => $standard_beginn,
            'ende' => $standard_ende
        ];
    }
}

// Aktuelle Werte laden
$restaurant_name = get_option('mrtr_restaurant_name', get_bloginfo('name'));
$benachrichtigungs_email = get_option('mrtr_benachrichtigungs_email', get_option('admin_email'));
$email_benachrichtigungen = get_option('mrtr_email_benachrichtigungen', '1');
$current_language = mrtr_get_option('mrtr_language', 'en_US');
?>

<div class="wrap mrtr-admin-wrap mrtr-setup-wizard">
    <div class="mrtr-wizard-container">
        <div class="mrtr-wizard-header">
            <h1><?php esc_html_e('Welcome to the Reservation System', 'mobile-refuel-table-reservation'); ?></h1>
            <p><?php esc_html_e('Let us set up your plugin in just a few steps.', 'mobile-refuel-table-reservation'); ?></p>
        </div>

        <div class="mrtr-wizard-progress">
            <?php for ($i = 1; $i <= 4; $i++) : ?>
                <div class="mrtr-progress-step <?php echo esc_attr( $i <= $current_step ? 'active' : '' ); ?> <?php echo esc_attr( $i < $current_step ? 'completed' : '' ); ?>">
                    <div class="mrtr-progress-number"><?php echo esc_html( $i < $current_step ? '✓' : $i ); ?></div>
                    <div class="mrtr-progress-label">
                        <?php
                        $labels = [
                            1 => __('Basic Data', 'mobile-refuel-table-reservation'),
                            2 => __('Opening Hours', 'mobile-refuel-table-reservation'),
                            3 => __('Language', 'mobile-refuel-table-reservation'),
                            4 => __('Done', 'mobile-refuel-table-reservation')
                        ];
                        echo esc_html($labels[$i]);
                        ?>
                    </div>
                </div>
                <?php if ($i < 4) : ?>
                    <div class="mrtr-progress-line <?php echo esc_attr( $i < $current_step ? 'completed' : '' ); ?>"></div>
                <?php endif; ?>
            <?php endfor; ?>
        </div>

        <?php if (isset($wizard_error)) : ?>
            <div class="notice notice-error">
                <p><?php echo esc_html($wizard_error); ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="" class="mrtr-wizard-form">
            <?php wp_nonce_field('mrtr_wizard_step_' . $current_step); ?>
            <input type="hidden" name="wizard_step" value="<?php echo esc_attr($current_step); ?>">

            <?php if ($current_step === 1) : ?>
                <div class="mrtr-wizard-step">
                    <h2><?php esc_html_e('Step 1: Basic Data', 'mobile-refuel-table-reservation'); ?></h2>
                    <p class="mrtr-wizard-description"><?php esc_html_e('Enter the basic information about your restaurant.', 'mobile-refuel-table-reservation'); ?></p>
                    
                    <div class="mrtr-wizard-field">
                        <label for="restaurant_name"><?php esc_html_e('Restaurant Name *', 'mobile-refuel-table-reservation'); ?></label>
                        <input type="text" id="restaurant_name" name="restaurant_name" value="<?php echo esc_attr($restaurant_name); ?>" class="regular-text" required>
                        <p class="description"><?php esc_html_e('This name is used in all emails.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>

                    <div class="mrtr-wizard-field">
                        <label for="benachrichtigungs_email"><?php esc_html_e('Email address for notifications', 'mobile-refuel-table-reservation'); ?></label>
                        <input type="email" id="benachrichtigungs_email" name="benachrichtigungs_email" value="<?php echo esc_attr($benachrichtigungs_email); ?>" class="regular-text">
                        <p class="description"><?php 
                        printf(
                            // translators: %s is the admin email address
                            esc_html__('Leave empty to use the admin email (%s).', 'mobile-refuel-table-reservation'),
                            esc_html(get_option('admin_email'))
                        ); ?></p>
                    </div>

                    <div class="mrtr-wizard-field">
                        <label>
                            <input type="checkbox" name="email_benachrichtigungen" value="1" <?php checked($email_benachrichtigungen, '1'); ?>>
                            <?php esc_html_e('Send an email for new reservations', 'mobile-refuel-table-reservation'); ?>
                        </label>
                    </div>
                    
                    <div class="mrtr-wizard-field">
                        <button type="button" id="mrtr-wizard-reset-step1" class="button button-secondary">
                            <span class="dashicons dashicons-update"></span>
                            <?php esc_html_e('Reset', 'mobile-refuel-table-reservation'); ?>
                        </button>
                        <p class="description"><?php esc_html_e('Resets all fields in this step to default values.', 'mobile-refuel-table-reservation'); ?></p>
                    </div>
                </div>

            <?php elseif ($current_step === 2) : ?>
                <div class="mrtr-wizard-step">
                    <h2><?php esc_html_e('Step 2: Opening Hours', 'mobile-refuel-table-reservation'); ?></h2>
                    <p class="mrtr-wizard-description"><?php esc_html_e('Enable at least one weekday and set the opening hours.', 'mobile-refuel-table-reservation'); ?></p>
                    
                    <div class="mrtr-wizard-opening-hours">
                        <?php foreach ($wochentage as $tag_key => $tag_name) : ?>
                            <div class="mrtr-wizard-day-card">
                                <label class="mrtr-wizard-day-checkbox">
                                    <input type="checkbox" name="mrtr_<?php echo esc_attr($tag_key); ?>_aktiv" value="1" <?php checked($wochentag_zeiten[$tag_key]['aktiv'] ?? '0', '1'); ?>>
                                    <strong><?php echo esc_html($tag_name); ?></strong>
                                </label>
                                <div class="mrtr-wizard-day-times">
                                    <span class="time-input-group">
                                        <label><?php esc_html_e('From:', 'mobile-refuel-table-reservation'); ?></label>
                                        <input type="time" name="mrtr_<?php echo esc_attr($tag_key); ?>_beginn" value="<?php echo esc_attr($wochentag_zeiten[$tag_key]['beginn'] ?? $standard_beginn); ?>" class="time-input">
                                    </span>
                                    <span class="time-input-group">
                                        <label><?php esc_html_e('To:', 'mobile-refuel-table-reservation'); ?></label>
                                        <input type="time" name="mrtr_<?php echo esc_attr($tag_key); ?>_ende" value="<?php echo esc_attr($wochentag_zeiten[$tag_key]['ende'] ?? $standard_ende); ?>" class="time-input">
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            <?php elseif ($current_step === 3) : ?>
                <div class="mrtr-wizard-step">
                    <h2><?php esc_html_e('Step 3: Language', 'mobile-refuel-table-reservation'); ?></h2>
                    <p class="mrtr-wizard-description"><?php esc_html_e('Select the language for the frontend and backend.', 'mobile-refuel-table-reservation'); ?></p>
                    
                    <div class="mrtr-wizard-field">
                        <label for="mrtr_language"><?php esc_html_e('Language *', 'mobile-refuel-table-reservation'); ?></label>
                        <select name="mrtr_language" id="mrtr_language" class="regular-text" required>
                            <option value="de_DE" <?php selected($current_language, 'de_DE'); ?>>Deutsch</option>
                            <option value="en_US" <?php selected($current_language, 'en_US'); ?>>English</option>
                            <option value="en_US_AMPM" <?php selected($current_language, 'en_US_AMPM'); ?>>English (US) - AM/PM</option>
                            <option value="it_IT" <?php selected($current_language, 'it_IT'); ?>>Italiano</option>
                            <option value="es_ES" <?php selected($current_language, 'es_ES'); ?>>Español</option>
                            <option value="fr_FR" <?php selected($current_language, 'fr_FR'); ?>>Français</option>
                            <option value="pl_PL" <?php selected($current_language, 'pl_PL'); ?>>Polski</option>
                            <option value="nl_NL" <?php selected($current_language, 'nl_NL'); ?>>Nederlands</option>
                        </select>
                    </div>
                </div>

            <?php elseif ($current_step === 4) : ?>
                <div class="mrtr-wizard-step">
                    <h2><?php esc_html_e('Done!', 'mobile-refuel-table-reservation'); ?></h2>
                    <p class="mrtr-wizard-description"><?php esc_html_e('Your reservation system is now set up. Here are the next steps:', 'mobile-refuel-table-reservation'); ?></p>
                    
                    <div class="mrtr-wizard-checklist">
                        <div class="mrtr-checklist-item">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <div>
                                <strong><?php esc_html_e('Insert Shortcode', 'mobile-refuel-table-reservation'); ?></strong>
                                <p><?php esc_html_e('Add the shortcode', 'mobile-refuel-table-reservation'); ?> <code>[reservation-form]</code> <?php esc_html_e('to a page or post.', 'mobile-refuel-table-reservation'); ?></p>
                            </div>
                        </div>
                        <div class="mrtr-checklist-item">
                            <span class="dashicons dashicons-admin-settings"></span>
                            <div>
                                <strong><?php esc_html_e('Adjust Settings', 'mobile-refuel-table-reservation'); ?></strong>
                                <p><?php esc_html_e('Customize email templates, design, and other settings to your preferences.', 'mobile-refuel-table-reservation'); ?></p>
                            </div>
                        </div>
                        <div class="mrtr-checklist-item">
                            <span class="dashicons dashicons-calendar-alt"></span>
                            <div>
                                <strong><?php esc_html_e('Manage Reservations', 'mobile-refuel-table-reservation'); ?></strong>
                                <p><?php esc_html_e('Manage reservations via the dashboard or the reservations list.', 'mobile-refuel-table-reservation'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="mrtr-wizard-actions">
                <?php if ($current_step > 1) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-dashboard&mrtr_wizard=1&step=' . ($current_step - 1))); ?>" class="button">
                        <?php esc_html_e('Back', 'mobile-refuel-table-reservation'); ?>
                    </a>
                <?php endif; ?>
                
                <?php if ($current_step < 4) : ?>
                    <button type="submit" name="mrtr_wizard_submit" class="button button-primary">
                        <?php esc_html_e('Next', 'mobile-refuel-table-reservation'); ?>
                    </button>
                <?php else : ?>
                    <button type="submit" name="mrtr_wizard_submit" class="button button-primary">
                        <?php esc_html_e('Finish', 'mobile-refuel-table-reservation'); ?>
                    </button>
                <?php endif; ?>
                
                <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen-dashboard')); ?>" class="button">
                    <?php esc_html_e('Skip', 'mobile-refuel-table-reservation'); ?>
                </a>
            </div>
        </form>
    </div>
</div>

<?php
