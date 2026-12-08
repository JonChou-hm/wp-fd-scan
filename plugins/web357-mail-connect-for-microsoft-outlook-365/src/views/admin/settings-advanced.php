<?php
/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

if (!defined('ABSPATH')) {
    exit;
}

// Variables provided by AdminPageHook::renderAdvancedTab():
// $message, $settings, $web357Mail365ProLocked
?>

<div class="web357-mail365-plugin-header">
    <h2><?php esc_html_e('Advanced Configuration', 'web357-mail-connect-for-microsoft-outlook-365'); ?></h2>
</div>

<div id="web357-mail365-message"><?php echo wp_kses_post($message); ?></div>

<form id="web357-mail365-advanced-form" method="post">
    <?php wp_nonce_field('web357_mail365_settings_action'); ?>
    <input type="hidden" name="web357_mail365_save_settings" value="1">

    <table class="form-table" role="presentation">
        <tbody>

        <tr>
            <th scope="row">
                <label><?php esc_html_e('Staging Mode', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                <?php if (!empty($web357Mail365ProLocked)) : ?>
                    <?php $this->renderProBadge('staging_mode'); ?>
                <?php endif; ?>
            </th>
            <td>
                <input type="hidden" name="staging_mode" value="0"<?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                <div class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                    <label>
                        <input type="checkbox" name="staging_mode" value="1"<?php checked(!empty($settings['staging_mode'])); ?><?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                        <?php esc_html_e('Enable Mail Staging Mode', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                    </label>
                </div>
                <p class="description">
                    <?php esc_html_e('Mail Staging Mode is useful for debugging and staging environments. WordPress emails will be logged and saved in the database instead of being sent.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row">
                <label><?php esc_html_e('Mail Logging', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                <?php if (!empty($web357Mail365ProLocked)) : ?>
                    <?php $this->renderProBadge('mail_logging'); ?>
                <?php endif; ?>
            </th>
            <td>
                <input type="hidden" name="mail_logging" value="0"<?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                <div class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                    <label>
                        <input type="checkbox" name="mail_logging" value="1"<?php checked(!isset($settings['mail_logging']) || !empty($settings['mail_logging'])); ?><?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                        <?php esc_html_e('Enable Mail Logging', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                    </label>
                </div>
                <p class="description">
                    <?php esc_html_e('Log all sent, failed, and staged emails to the Mail Log. Disable to stop recording mail activity.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row">
                <label for="mail_throttle"><?php esc_html_e('Mail Throttle', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                <?php if (!empty($web357Mail365ProLocked)) : ?>
                    <?php $this->renderProBadge('mail_throttle'); ?>
                <?php endif; ?>
            </th>
            <td>
                <div class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                    <input type="number" name="mail_throttle" id="mail_throttle"
                            value="<?php echo (int)($settings['mail_throttle'] ?? 0); ?>"
                            min="0" max="1000" class="small-text"<?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                    <span class="description">&nbsp;<?php esc_html_e('emails / minute', 'web357-mail-connect-for-microsoft-outlook-365'); ?></span>
                </div>
                <p class="description">
                    <?php esc_html_e('Throttle the number of emails sent from your website per minute. Set to 0 to disable throttling.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
            </td>
        </tr>
        <tr>
            <th scope="row">
                <label for="send_bcc"><?php esc_html_e('Send BCC', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                <?php if (!empty($web357Mail365ProLocked)) : ?>
                    <?php $this->renderProBadge('send_bcc'); ?>
                <?php endif; ?>
            </th>
            <td>
                <div class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                    <input type="email" name="send_bcc" id="send_bcc"
                            value="<?php echo esc_attr($settings['send_bcc'] ?? ''); ?>"
                            class="regular-text"<?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                </div>
                <p class="description">
                    <?php esc_html_e('Send a copy of outgoing emails as BCC to this address. Leave empty to disable.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row">
                <label for="default_reply_to"><?php esc_html_e('Default Reply-To', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                <?php if (!empty($web357Mail365ProLocked)) : ?>
                    <?php $this->renderProBadge('default_reply_to'); ?>
                <?php endif; ?>
            </th>
            <td>
                <div class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                    <input type="email" name="default_reply_to" id="default_reply_to"
                            value="<?php echo esc_attr($settings['default_reply_to'] ?? ''); ?>"
                            class="regular-text"<?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                </div>
                <p class="description">
                    <?php esc_html_e('Configure a default reply-to email address for all outgoing emails. Applied only when no reply-to is set in the email headers. Leave empty to disable.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row">
                <label for="oauth_allowed_from_emails"><?php esc_html_e("Allowed 'From' Addresses", 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                <?php if (!empty($web357Mail365ProLocked)) : ?>
                    <?php $this->renderProBadge('allowed_from_emails'); ?>
                <?php endif; ?>
            </th>
            <td>
                <div class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                    <textarea name="oauth_allowed_from_emails" id="oauth_allowed_from_emails" rows="5" class="large-text code"<?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>><?php echo esc_textarea($settings['oauth_allowed_from_emails'] ?? ''); ?></textarea>
                </div>
                <p class="description">
                    <?php esc_html_e('Additional shared mailboxes or mailboxes with "Send As" permission allowed as the "From" address, one per line. If a message\'s From address is not listed, the From Email default is used.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row"></th>
            <td>
                <button type="submit" name="submit" class="button button-primary"<?php echo !empty($web357Mail365ProLocked) ? ' disabled="disabled"' : ''; ?>>
                    <?php esc_html_e('Save Settings', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </button>
            </td>
        </tr>

        </tbody>
    </table>
</form>
