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

// Variables provided by AdminPageHook::renderConfigurationTab():
// $message, $settings, $redirectUri, $isConfigured, $isAuthorized,
// $connectedEmail, $disabledAttr, $connectUrl, $signInImgLight, $currentUserEmail,
// $web357Mail365ProLocked
?>

<div class="web357-mail365-plugin-header">
    <h2><?php esc_html_e('Microsoft/Outlook 365 Mail Connect Configuration', 'web357-mail-connect-for-microsoft-outlook-365'); ?></h2>
    <p>
        <?php echo wp_kses_post(
                sprintf(
                /* translators: %s: opening and closing anchor tag for the comprehensive guide link */
                        __('Welcome to Microsoft/Outlook 365 Mail Connect! Please read our %s to get the most out of this plugin. The guide includes step-by-step instructions for setting up OAuth 2.0 authentication and troubleshooting common issues.', 'web357-mail-connect-for-microsoft-outlook-365'),
                        '<strong style="text-decoration:underline;"><a href="https://docs.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin/intro/?utm_source=ms365wp&utm_medium=configuration&utm_campaign=docs&utm_content=configuration_guide" target="_blank">'
                        . esc_html__('comprehensive guide', 'web357-mail-connect-for-microsoft-outlook-365')
                        . '</a></strong>'
                )
        ); ?>
    </p>
</div>

<div id="web357-mail365-message"><?php echo wp_kses_post($message); ?></div>

<?php if ($isAuthorized) : ?>
    <div class="web357-mail365-oauth-status">
        <h4 class="web357-mail365-oauth-status__heading">
            <?php if ($connectedEmail) : ?>
                <?php echo wp_kses_post(
                        sprintf(
                        /* translators: %s: connected Microsoft account email address */
                                __('Microsoft/Outlook 365 Authentication Status: Connected&nbsp;(%s)&nbsp; &#10003;', 'web357-mail-connect-for-microsoft-outlook-365'),
                                esc_html($connectedEmail)
                        )
                ); ?>
            <?php else : ?>
                <?php echo wp_kses_post(__('Microsoft/Outlook 365 Authentication Status: Connected &#10003;', 'web357-mail-connect-for-microsoft-outlook-365')); ?>
            <?php endif; ?>
        </h4>
        <p class="web357-mail365-oauth-status__text">
            <?php echo wp_kses_post(
                    sprintf(
                    /* translators: %s: opening and closing anchor tag for the disconnection steps link */
                            __('To revoke access from your application, please follow these %s.', 'web357-mail-connect-for-microsoft-outlook-365'),
                            '<a href="https://docs.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin/revoking-access/?utm_source=ms365wp&utm_medium=configuration&utm_campaign=docs&utm_content=revoke_access" target="_blank"><u><strong>'
                            . esc_html__('steps', 'web357-mail-connect-for-microsoft-outlook-365')
                            . '</strong></u></a>'
                    )
            ); ?>

        </p>
        <button type="button" id="web357-mail365-revoke-btn" class="button web357-mail365-btn-danger">
            <span class="dashicons dashicons-trash"></span>
            <span><?php esc_html_e('Delete Access Key', 'web357-mail-connect-for-microsoft-outlook-365'); ?></span>
        </button>
        <span id="web357-mail365-revoke-spinner" class="spinner" style="float:none;visibility:hidden;"></span>
    </div>
<?php endif; ?>

<form id="web357-mail365-settings-form" method="post">
    <?php wp_nonce_field('web357_mail365_settings_action'); ?>
    <input type="hidden" name="web357_mail365_save_settings" value="1">

    <table class="form-table" role="presentation">
        <tbody>

        <tr>
            <th scope="row">
                <label><?php esc_html_e('Authorized Redirect URI', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
            </th>
            <td>
                <div class="web357-mail365-copy-field">
                    <input type="text" id="web357-mail365-redirect-uri" value="<?php echo esc_url($redirectUri); ?>" class="regular-text" disabled="disabled" readonly="readonly">
                    <button type="button" class="web357-mail365-copy-btn button" data-target="web357-mail365-redirect-uri" title="<?php esc_attr_e('Copy to clipboard', 'web357-mail-connect-for-microsoft-outlook-365'); ?>">
                        <?php esc_html_e('Copy', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                    </button>
                </div>
                <p class="description"><?php esc_html_e('Add this URL to your Azure Portal App Registration Redirect URIs.', 'web357-mail-connect-for-microsoft-outlook-365'); ?></p>
            </td>
        </tr>

        <tr>
            <th scope="row">
                <label for="oauth_application_id"><?php esc_html_e('Application ID', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
            </th>
            <td>
                <input name="oauth_application_id" type="text" id="oauth_application_id" value="<?php echo esc_attr($settings['oauth_application_id'] ?? ''); ?>" class="regular-text"<?php echo $disabledAttr ? ' disabled="disabled"' : ''; ?>>
            </td>
        </tr>

        <tr>
            <th scope="row">
                <label for="oauth_client_secret"><?php esc_html_e('Client Secret', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
            </th>
            <td>
                <input name="oauth_client_secret" type="password" id="oauth_client_secret" value="" autocomplete="new-password" class="regular-text"<?php echo !empty($settings['oauth_client_secret']) ? ' placeholder="' . esc_attr__('Saved (hidden). Leave blank to keep the current secret.', 'web357-mail-connect-for-microsoft-outlook-365') . '"' : ''; ?><?php echo $disabledAttr ? ' disabled="disabled"' : ''; ?>>
            </td>
        </tr>

        <tr class="web357-mail365-accordion__toggle-row">
            <th scope="row"></th>
            <td>
                <button type="button" class="web357-mail365-accordion__toggle button-link">
                    <span class="web357-mail365-accordion__arrow">&#9658;</span>
                    <?php esc_html_e('Additional Configuration', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </button>
            </td>
        </tr>

        <tr class="web357-mail365-accordion__content" style="display:none;">
            <th scope="row">
                <label for="oauth_from_email"><?php esc_html_e('From Email', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                <?php if (!empty($web357Mail365ProLocked)) : ?>
                    <?php $this->renderProBadge('from_email'); ?>
                <?php endif; ?>
            </th>
            <td>
                <div class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                    <input name="oauth_from_email" type="email" id="oauth_from_email" value="<?php echo esc_attr($settings['oauth_from_email'] ?? ''); ?>" class="regular-text"<?php echo (!empty($web357Mail365ProLocked) || $disabledAttr) ? ' disabled="disabled"' : ''; ?>>
                </div>
                <p class="description"><?php esc_html_e('(Optional) Shared mailbox or mailbox with "Send As" permission', 'web357-mail-connect-for-microsoft-outlook-365'); ?></p>
            </td>
        </tr>

        <tr class="web357-mail365-accordion__content" style="display:none;">
            <th scope="row">
                <label for="oauth_tenant_id"><?php esc_html_e('Tenant ID', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
            </th>
            <td>
                <input name="oauth_tenant_id" type="text" id="oauth_tenant_id" value="<?php echo esc_attr($settings['oauth_tenant_id'] ?? ''); ?>" class="regular-text" placeholder="common"<?php echo $disabledAttr ? ' disabled="disabled"' : ''; ?>>
                <p class="description"><?php esc_html_e('(Optional) Enter Tenant ID for Private-only applications or leave blank for Multi-tenant.', 'web357-mail-connect-for-microsoft-outlook-365'); ?></p>
            </td>
        </tr>

        <?php if (!$isAuthorized) : ?>
            <tr>
                <th scope="row">
                    <label><?php esc_html_e('Connection Status', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                </th>
                <td id="web357-mail365-auth-status">
                    <span class="web357-mail365-badge web357-mail365-badge--disconnected">&#10007; <?php esc_html_e('Not Connected', 'web357-mail-connect-for-microsoft-outlook-365'); ?></span>
                </td>
            </tr>
        <?php endif; ?>

        <?php if (!$isAuthorized && $isConfigured) : ?>
            <tr>
                <th scope="row"></th>
                <td>
                    <a href="<?php echo esc_url($connectUrl); ?>" id="web357-mail365-connect-btn" class="web357-mail365-sign-in-btn">
                        <img src="<?php echo esc_url($signInImgLight); ?>" alt="<?php esc_attr_e('Sign in with Microsoft', 'web357-mail-connect-for-microsoft-outlook-365'); ?>" class="web357-mail365-sign-in-img">
                    </a>
                </td>
            </tr>
        <?php endif; ?>

        <?php if ($isAuthorized) : ?>
            <tr id="web357-mail365-test-email-row">
                <th scope="row">
                    <label for="web357-mail365-test-email-input"><?php esc_html_e('Send Test Email', 'web357-mail-connect-for-microsoft-outlook-365'); ?></label>
                </th>
                <td>
                    <input type="email" id="web357-mail365-test-email-input" value="<?php echo esc_attr($currentUserEmail); ?>" class="regular-text">
                    <p class="description"><?php esc_html_e('Enter the email address where the test email should be sent.', 'web357-mail-connect-for-microsoft-outlook-365'); ?></p>
                    <br>
                    <button type="button" id="web357-mail365-test-email-btn" class="button button-primary">
                        <?php esc_html_e('Send Test Email', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                    </button>
                    <span id="web357-mail365-test-email-spinner" class="spinner" style="float:none;visibility:hidden;"></span>
                    <p id="web357-mail365-test-email-result" style="margin-top:6px;"></p>
                </td>
            </tr>
        <?php endif; ?>

        <?php if (!$isAuthorized) : ?>
            <tr>
                <th scope="row"></th>
                <td>
                    <button type="submit" name="submit" id="web357-mail365-save-btn" class="button button-primary">
                        <?php esc_html_e('Save Settings', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                    </button>
                </td>
            </tr>
        <?php endif; ?>

        </tbody>
    </table>
</form>
