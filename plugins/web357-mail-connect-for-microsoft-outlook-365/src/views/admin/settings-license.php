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

// Settings page
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Variables provided by AdminPageHook::renderLicenseTab():
// $web357Mail365ProLocked

use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;


?>
<div class="wrap">
    <h1>Web357 Mail Connect for Microsoft Outlook 365 v<?php echo esc_html(MO365MCEngine::$pluginSettings->pluginVersion); ?></h1>
    <div class="lau-settings">
        <div class="lau-about">
            <h2>
                <?php echo esc_html__('About', 'web357-mail-connect-for-microsoft-outlook-365'); ?> Web357 Mail Connect for Microsoft Outlook 365   (Premium Version) 
            </h2>

            <div style="margin-top: 20px; overflow:hidden;">
                <p>
                    <?php echo esc_html__('Send WordPress emails securely with Microsoft\'s OAuth 2.0 via the Azure API, no SMTP required. The plugin enables password-free delivery with Microsoft accounts, fully compatible with WordPress 6.x and Microsoft\'s security standards.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
                <p>
                    <?php echo esc_html__('Admins can configure Azure credentials, authenticate in one click, and test email delivery instantly. Extra features include token storage, debug logs, status monitoring, and seamless Azure app setup.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                </p>
                <p>
                    <?php
                    printf(
                        /* translators: 1: opening anchor tag linking to the product page, 2: closing anchor tag, 3: opening anchor tag linking to the documentation, 4: closing anchor tag. */
                        esc_html__('Learn more on the %1$sproduct page%2$s or read the %3$sdocumentation%4$s.', 'web357-mail-connect-for-microsoft-outlook-365'),
                        '<a target="_blank" rel="noopener" href="' . esc_url('https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin?utm_source=ms365wp&utm_medium=license_about&utm_campaign=product_page&utm_content=about_product_page') . '">',
                        '</a>',
                        '<a target="_blank" rel="noopener" href="' . esc_url('https://docs.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin/intro/?utm_source=ms365wp&utm_medium=license_about&utm_campaign=docs&utm_content=about_docs') . '">',
                        '</a>'
                    );
                    ?>
                </p>
            </div>

            <div style="margin-top: 20px;">
                <hr>
                <h4><?php echo esc_html__('Need support?', 'web357-mail-connect-for-microsoft-outlook-365'); ?></h4>
                <p>
                <?php
                printf(
                        /* translators: 1: opening anchor tag linking to the support page, 2: closing anchor tag. */
                        esc_html__('If you are having problems with this plugin, please %1$scontact us%2$s and we will reply as soon as possible.', 'web357-mail-connect-for-microsoft-outlook-365'),
                        '<a target="_blank" rel="noopener" href="' . esc_url('https://www.web357.com/support?utm_source=ms365wp&utm_medium=license_about&utm_campaign=support&utm_content=about_support') . '">',
                        '</a>'
                );
                ?>
                </p>
            </div>

            <div style="margin-top: 20px;" class="lac-developed-by">
                <hr>
                <span style="vertical-align:middle;"><?php esc_html_e('Developed by', 'web357-mail-connect-for-microsoft-outlook-365'); ?></span>
                <a href="<?php echo esc_url('https://www.web357.com/?utm_source=ms365wp&utm_medium=license_about&utm_campaign=homepage&utm_content=about_logo'); ?>" target="_blank">
                    <img src="<?php echo esc_url(MO365MCEngine::$urlHelper->getPluginUrl('/public/images/web357-logo.png')); ?>" alt="Web357">
                </a>
            </div>

        </div>
        <div class="lau-form">
            <h2>
                <?php echo esc_html__('License', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
            </h2>
            <div class="wrap">
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row">
                            <?php echo esc_html__('License Key', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                            <?php if (!empty($web357Mail365ProLocked)) : ?>
                                <?php $this->renderProBadge('license_key'); ?>
                            <?php endif; ?>
                        </th>
                        <td>
                            <?php
                            $web357Mail365LicenseKeyValue = '';
                            $web357Mail365LicenseDisabled = !empty($web357Mail365ProLocked);
                            
                            ?>
                            <fieldset class="web357-mail365-pro-field<?php echo !empty($web357Mail365ProLocked) ? ' web357-mail365-pro-field--locked' : ''; ?>">
                                <input type="text" id="web357_mail365_license_key" class="" placeholder="<?php echo esc_attr__('Enter your license key from web357.com', 'web357-mail-connect-for-microsoft-outlook-365'); ?>" value="<?php echo esc_attr($web357Mail365LicenseKeyValue); ?>" <?php echo $web357Mail365LicenseDisabled ? 'disabled="disabled"' : ''; ?> size="60" maxlength="60">
                            </fieldset>
                            <p class="description"><?php echo wp_kses_post(__('In order to update commercial Web357 plugins, you have to enter the Web357 License Key.<br>You can find the License Key in your account settings at Web357.com, in the <a href="//www.web357.com/my-account/web357-license-manager?utm_source=ms365wp&utm_medium=license_form&utm_campaign=license_manager&utm_content=license_key_help" target="_blank"><strong>Web357 License Key Manager</strong></a> section.', 'web357-mail-connect-for-microsoft-outlook-365')); ?></p>

                            <div id="apikey-container">
                                <div class="web357-loading-gif text-center" style="display: none;"></div>
                                <br>
                                <div id="web357-mail365-api-response"></div>
                                <button id="web357-mail365-activate-api-key-btn" style="display: none" class="button-secondary"><strong><?php esc_html_e('Activate License Key', 'web357-mail-connect-for-microsoft-outlook-365'); ?></strong></button>
                                <button id="web357-mail365-remove-api-key-btn" style="display: none" class="button-secondary w357-button-danger"><strong><?php esc_html_e('Remove API Key', 'web357-mail-connect-for-microsoft-outlook-365'); ?></strong></button>
                            </div>
                        </td>
                    </tr>
                    </tbody>
                </table>


            </div>
        </div>
    </div>
</div>