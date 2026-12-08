<?php
// admin/kalender.php
// Direkten Zugriff verhindern
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap mrtr-admin-wrap mrtr-kalender-page">
    <h1 class="wp-heading-inline"><?php esc_html_e('Calendar', 'mobile-refuel-table-reservation'); ?></h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=db-reservierungen')); ?>" class="page-title-action"><?php esc_html_e('Back to list', 'mobile-refuel-table-reservation'); ?></a>
    <hr class="wp-header-end">

    <div class="mrtr-calendar-container">
        <div id="calendar"></div>
    </div>

    <!-- Kalender-Abonnement Sektion -->
    <div class="mrtr-calendar-subscribe-section" style="position: relative;">
        <h2><?php esc_html_e('Subscribe to Calendar', 'mobile-refuel-table-reservation'); ?></h2>
        
        <div class="mrtr-calendar-subscribe-info">
            <p style="margin-top: 0;">
                <?php esc_html_e('Here you can link your reservations with a calendar program of your choice. This allows all your appointments to be automatically added to your calendar.', 'mobile-refuel-table-reservation'); ?>
            </p>
            <p style="margin-bottom: 0; color: #d63638; font-weight: 600;">
                <?php esc_html_e('Keep calendar links strictly confidential. They contain a token that allows access to your reservation data without a password. You can delete your current token at any time, which will invalidate previously created calendar links.', 'mobile-refuel-table-reservation'); ?>
            </p>
            <p style="margin-top: 10px; margin-bottom: 0; font-size: 13px; color: #666;">
                <?php esc_html_e('Your calendar program must regularly synchronize this calendar. Only then will new appointments appear and cancelled appointments disappear. If you download your current calendar instead, it will only contain your current appointments and will not be automatically updated.', 'mobile-refuel-table-reservation'); ?>
            </p>
        </div>

        <form id="mrtr-calendar-subscribe-form">
            <?php wp_nonce_field('mrtr_calendar_token', 'mrtr_calendar_token_nonce'); ?>
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; margin-bottom: 8px; font-weight: 600;">
                    <input type="checkbox" id="include_past" name="include_past" value="1" style="margin-right: 8px;">
                    <?php esc_html_e('Should past appointments from the last two weeks be included?', 'mobile-refuel-table-reservation'); ?>
                </label>
            </div>

            <div style="margin-bottom: 20px;">
                <label style="display: block; margin-bottom: 8px; font-weight: 600;">
                    <?php esc_html_e('Which calendar program do you use?', 'mobile-refuel-table-reservation'); ?>
                </label>
                <select id="calendar_app" name="calendar_app" style="width: 100%; max-width: 400px; padding: 8px;">
                    <option value="google"><?php esc_html_e('Google', 'mobile-refuel-table-reservation'); ?></option>
                    <option value="outlook"><?php esc_html_e('Outlook', 'mobile-refuel-table-reservation'); ?></option>
                    <option value="thunderbird"><?php esc_html_e('Thunderbird', 'mobile-refuel-table-reservation'); ?></option>
                    <option value="apple"><?php esc_html_e('Apple / Etar Calendar', 'mobile-refuel-table-reservation'); ?></option>
                </select>
            </div>

            <button type="submit" class="button button-primary" id="generate-calendar-url">
                <?php esc_html_e('Generate Calendar URL', 'mobile-refuel-table-reservation'); ?>
            </button>
            <button type="button" class="button" id="delete-calendar-token" style="display: none; margin-left: 10px;">
                <?php esc_html_e('Delete Token', 'mobile-refuel-table-reservation'); ?>
            </button>
        </form>

        <div id="calendar-url-result" style="display: none;">
            <h3 style="margin-top: 0;"><?php esc_html_e('Your Calendar URL:', 'mobile-refuel-table-reservation'); ?></h3>
            <div style="background: #f0f0f1; padding: 12px; border-radius: 4px; word-break: break-all; font-family: monospace; font-size: 13px; margin-bottom: 15px;" id="calendar-url-display"></div>
            <p style="margin-bottom: 10px; font-size: 13px; color: #666;">
                <?php esc_html_e('Copy this URL and paste it into your calendar program:', 'mobile-refuel-table-reservation'); ?>
            </p>
            <div id="calendar-app-instructions" style="font-size: 13px; color: #666;"></div>
        </div>
        
        <!-- Pro Lock Overlay -->
        <div class="mrtr-pro-lock-overlay-calendar">
            <div class="mrtr-pro-lock-info mrtr-pro-lock-overlay-content">
                <p><?php esc_html_e('This feature is not available in the free version.', 'mobile-refuel-table-reservation'); ?></p>
                <a href="https://mrstudio.codes/wordpress-tischreservierung-plugin-pro/" target="_blank" rel="noopener noreferrer" class="button button-primary mrtr-pro-unlock-btn">
                    <?php esc_html_e('Unlock with Pro Version', 'mobile-refuel-table-reservation'); ?>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Modal für Reservierungsdetails -->
<div id="reservierung-details-modal" class="modal" style="display:none;">
    <div class="modal-content reservierung-modal-content">
        <span class="close">&times;</span>
        <h2><?php esc_html_e('Reservation Details', 'mobile-refuel-table-reservation'); ?></h2>
        <div id="reservierung-details-content"></div>
    </div>
</div>

