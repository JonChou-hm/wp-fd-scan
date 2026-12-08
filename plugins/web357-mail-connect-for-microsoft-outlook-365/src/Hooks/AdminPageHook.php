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

declare(strict_types=1);

namespace Web357\WP\MicrosoftOutlook365MailConnect\Hooks;

defined('ABSPATH') || exit;

use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;

use Web357\WP\MicrosoftOutlook365MailConnect\Models\SettingsModel;
use Web357\WP\MicrosoftOutlook365MailConnect\Services\OAuthService;

class AdminPageHook extends HookAbstract
{

    public function register(): void
    {
        add_action('admin_menu', [$this, 'registerAdminMenu']);
        add_filter('admin_footer_text', [$this, 'ratingFooterText']);
    }

    public function registerAdminMenu(): void
    {
        add_options_page(
            __('Web357 Mail Connect for Microsoft Outlook 365', 'web357-mail-connect-for-microsoft-outlook-365'),
            __('MS 365 Mail Connect', 'web357-mail-connect-for-microsoft-outlook-365'),
            'manage_options',
            'web357-mail365',
            [$this, 'renderSettingsPage']
        );
    }

    public function renderSettingsPage(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch, no state change.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'configuration';
        $pageSlug = 'web357-mail365';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Web357 Mail Connect for Microsoft Outlook 365', 'web357-mail-connect-for-microsoft-outlook-365') . '</h1>';

        echo '<nav class="nav-tab-wrapper">';
        echo '<a href="' . esc_url(admin_url('options-general.php?page=' . $pageSlug . '&tab=configuration')) . '" class="nav-tab' . ($tab === 'configuration' ? ' nav-tab-active' : '') . '">'
            . esc_html__('Configuration', 'web357-mail-connect-for-microsoft-outlook-365') . '</a>';
        $proTabSuffix = $this->areProFeaturesLocked() ? ' [PRO]' : '';
        echo '<a href="' . esc_url(admin_url('options-general.php?page=' . $pageSlug . '&tab=mail-log')) . '" class="nav-tab' . ($tab === 'mail-log' ? ' nav-tab-active' : '') . '">'
            . esc_html__('Mail Log', 'web357-mail-connect-for-microsoft-outlook-365') . esc_html($proTabSuffix) . '</a>';
        echo '<a href="' . esc_url(admin_url('options-general.php?page=' . $pageSlug . '&tab=advanced')) . '" class="nav-tab' . ($tab === 'advanced' ? ' nav-tab-active' : '') . '">'
            . esc_html__('Advanced Configuration', 'web357-mail-connect-for-microsoft-outlook-365') . esc_html($proTabSuffix) . '</a>';
        echo '<a href="' . esc_url(admin_url('options-general.php?page=' . $pageSlug . '&tab=license')) . '" class="nav-tab' . ($tab === 'license' ? ' nav-tab-active' : '') . '">'
            . esc_html__('License', 'web357-mail-connect-for-microsoft-outlook-365') . esc_html($proTabSuffix) . '</a>';
        echo '</nav>';

        if ($tab === 'license') {
            $this->renderLicenseTab();
        } elseif ($tab === 'mail-log') {
            $this->renderMailLogTab();
        } elseif ($tab === 'advanced') {
            $this->renderAdvancedTab();
        } else {
            $this->renderConfigurationTab();
        }

        echo '</div>';
    }

    private function renderConfigurationTab(): void
    {
        // Handle notices and form submission
        $message = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice display after redirect, no state change.
        if (isset($_GET['web357_mail365_notice'])) {
            $notice = sanitize_key(wp_unslash($_GET['web357_mail365_notice']));
            $noticeMap = [
                'connected' => ['type' => 'success', 'text' => __('Microsoft account connected successfully.', 'web357-mail-connect-for-microsoft-outlook-365')],
                'exchange_error' => ['type' => 'error', 'text' => __('Failed to exchange authorization code. Check your App credentials and try again.', 'web357-mail-connect-for-microsoft-outlook-365')],
                'state_error' => ['type' => 'error', 'text' => __('OAuth security check failed. Please try connecting again.', 'web357-mail-connect-for-microsoft-outlook-365')],
                'no_code' => ['type' => 'error', 'text' => __('No authorization code received from Microsoft.', 'web357-mail-connect-for-microsoft-outlook-365')],
                'not_configured' => ['type' => 'error', 'text' => __('Please fill in Application ID and Client Secret before connecting.', 'web357-mail-connect-for-microsoft-outlook-365')],
            ];
            if (isset($noticeMap[$notice])) {
                $n = $noticeMap[$notice];
                $message = '<div class="notice notice-' . esc_attr($n['type']) . ' is-dismissible web357-mail365-notice web357-mail365-notice--' . esc_attr($n['type']) . '"><p>' . esc_html($n['text']) . '</p></div>';
            }
        }
        if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) && isset($_POST['web357_mail365_save_settings']) && current_user_can('manage_options')) {
            if (isset($_POST['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'web357_mail365_settings_action')) {
                try {
                    $settingsModel = new SettingsModel();
                    // Raw request data is unslashed here; SettingsModel validates and sanitizes each value.
                    $settingsModel->saveSettings(wp_unslash($_POST)); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-field in SettingsModel::saveSettings().
                    $message = '<div class="notice notice-success is-dismissible web357-mail365-notice web357-mail365-notice--success"><p>' . esc_html__('Settings successfully updated.', 'web357-mail-connect-for-microsoft-outlook-365') . '</p></div>';
                } catch (\Exception $e) {
                    $message = '<div class="notice notice-error is-dismissible web357-mail365-notice web357-mail365-notice--error"><p>' . esc_html($e->getMessage()) . '</p></div>';
                }
            } else {
                $message = '<div class="notice notice-error is-dismissible web357-mail365-notice web357-mail365-notice--error"><p>' . esc_html__('Invalid security token.', 'web357-mail-connect-for-microsoft-outlook-365') . '</p></div>';
            }
        }

        $this->enqueueAdminAssets();

        // Prepare view data
        $web357Mail365ProLocked = $this->areProFeaturesLocked();
        $settings = MO365MCEngine::$pluginSettings->settings;
        $oauthService = new OAuthService();
        $redirectUri = $oauthService->getRedirectUri();
        $isConfigured = $oauthService->isConfigured();
        $isAuthorized = $oauthService->isAuthorized();
        $connectedEmail = $settings['oauth_connected_email'] ?? '';
        $disabledAttr = $isAuthorized ? ' disabled="disabled"' : '';
        $connectUrl = '';
        $signInImgLight = '';
        $currentUserEmail = '';

        if (!$isAuthorized && $isConfigured) {
            $connectUrl = wp_nonce_url(
                admin_url('admin-post.php?action=web357_mail365_oauth_start'),
                'web357_mail365_oauth_start'
            );
            $signInImgLight = esc_url(MO365MCEngine::$urlHelper->getPluginUrl('/public/images/ms-symbollockup_signin_light.svg'));
        }

        if ($isAuthorized) {
            $currentUserEmail = esc_attr(wp_get_current_user()->user_email ?? '');
        }

        ob_start();
        include MO365MCEngine::$pluginSettings->pluginPath . '/src/views/admin/settings-configuration.php';
        echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output is composed of escaped template partials.
    }

    private function renderMailLogTab(): void
    {
        $this->enqueueAdminAssets();

        $web357Mail365ProLocked = $this->areProFeaturesLocked();
        $perPage = 20;
        $currentPage = 1;
        $total = 0;
        $totalPages = 1;
        $items = [];
        $pageSlug = 'web357-mail365';
        $stagingMode = false;

        

        ob_start();
        include MO365MCEngine::$pluginSettings->pluginPath . '/src/views/admin/settings-mail-log.php';
        echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output is composed of escaped template partials.
    }

    private function renderAdvancedTab(): void
    {
        $this->enqueueAdminAssets();

        $web357Mail365ProLocked = $this->areProFeaturesLocked();
        $message = '';
        

        $settings = MO365MCEngine::$pluginSettings->settings;

        ob_start();
        include MO365MCEngine::$pluginSettings->pluginPath . '/src/views/admin/settings-advanced.php';
        echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output is composed of escaped template partials.
    }

    private function renderLicenseTab(): void
    {
        $web357Mail365ProLocked = $this->areProFeaturesLocked();
        wp_enqueue_style('web357-mail365-app-css', MO365MCEngine::$urlHelper->getPluginUrl('/public/css/admin-view.css'), [], MO365MCEngine::$pluginSettings->pluginVersion);
        wp_enqueue_style('web357-mail365-license-page-css', MO365MCEngine::$urlHelper->getPluginUrl('/public/css/license-page.css'), [], MO365MCEngine::$pluginSettings->pluginVersion);
        
        ob_start();
        include MO365MCEngine::$pluginSettings->pluginPath . '/src/views/admin/settings-license.php';
        echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output is composed of escaped template partials.
    }

    /**
     * PRO features are visible in the free build but locked behind an upgrade badge.
     */
    private function areProFeaturesLocked(): bool
    {
        $locked = false;
         
        $locked = true;
         
        return $locked;
    }

    /**
     * Render the locked-field PRO badge with a link to the premium product page.
     * Included views call this via $this because they run in this method's scope.
     */
    private function renderProBadge(string $utmContent): void
    {
        $url = 'https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin?utm_source=ms365wp&utm_medium=free_upgrade&utm_campaign=product_page&utm_content=' . rawurlencode($utmContent);
        echo '<a class="web357-mail365-pro-badge" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__('Available only in PRO', 'web357-mail-connect-for-microsoft-outlook-365') . '">';
        echo '<span class="web357-mail365-pro-badge__label">' . esc_html__('PRO', 'web357-mail-connect-for-microsoft-outlook-365') . '</span>';
        echo '</a>';
    }

    private function enqueueAdminAssets(): void
    {
        wp_enqueue_script('web357-mail365-app-js', MO365MCEngine::$urlHelper->getPluginUrl('/public/js/admin-view.js'), ['jquery'], MO365MCEngine::$pluginSettings->pluginVersion, true);
        wp_enqueue_style('web357-mail365-app-css', MO365MCEngine::$urlHelper->getPluginUrl('/public/css/admin-view.css'), [], MO365MCEngine::$pluginSettings->pluginVersion);
        wp_localize_script('web357-mail365-app-js', 'web357Mail365', [
            'baseUrl' => get_site_url(),
            'restUrl' => rest_url('web357/mail365/v1/settings'),
            'revokeUrl' => rest_url('web357/mail365/v1/oauth/revoke'),
            'testEmailUrl' => rest_url('web357/mail365/v1/email/test'),
            'mailLogUrl' => rest_url('web357/mail365/v1/mail-log'),
            'isPro' => MO365MCEngine::$pluginSettings->isPluginActive('web357-mail-connect-for-microsoft-outlook-365-pro'),
            
            'ajaxNonce' => wp_create_nonce('wp_rest'),
            'version' => MO365MCEngine::$pluginVersion,
            'i18n' => [
                'revokeConfirm' => __('Are you sure you want to disconnect your Microsoft account?', 'web357-mail-connect-for-microsoft-outlook-365'),
                'revokeSuccess' => __('Account disconnected successfully.', 'web357-mail-connect-for-microsoft-outlook-365'),
                'revokeError' => __('Failed to disconnect. Please try again.', 'web357-mail-connect-for-microsoft-outlook-365'),
                'testEmailSuccess' => __('Test email sent successfully! Check your inbox.', 'web357-mail-connect-for-microsoft-outlook-365'),
                'testEmailError' => __('Failed to send test email.', 'web357-mail-connect-for-microsoft-outlook-365'),
                'testEmailInvalid' => __('Please enter a valid email address.', 'web357-mail-connect-for-microsoft-outlook-365'),
                'copied' => __('Copied!', 'web357-mail-connect-for-microsoft-outlook-365'),
                'copy' => __('Copy', 'web357-mail-connect-for-microsoft-outlook-365'),
                'mailLogView' => __('View Mail Details', 'web357-mail-connect-for-microsoft-outlook-365'),
                'mailLogResend' => __('Resend Email', 'web357-mail-connect-for-microsoft-outlook-365'),
                'mailLogDelete' => __('Delete', 'web357-mail-connect-for-microsoft-outlook-365'),
                'mailLogDeleteConfirm' => __('Are you sure you want to delete this log entry?', 'web357-mail-connect-for-microsoft-outlook-365'),
                'mailLogResendConfirm' => __('Resend this email?', 'web357-mail-connect-for-microsoft-outlook-365'),
                'mailLogResendSuccess' => __('Email resent successfully!', 'web357-mail-connect-for-microsoft-outlook-365'),
                'mailLogResendError' => __('Failed to resend email.', 'web357-mail-connect-for-microsoft-outlook-365'),
                'close' => __('Close', 'web357-mail-connect-for-microsoft-outlook-365'),
                'showHeaders' => __('Show Headers', 'web357-mail-connect-for-microsoft-outlook-365'),
                'hideHeaders' => __('Hide Headers', 'web357-mail-connect-for-microsoft-outlook-365'),
                'htmlView' => __('HTML View', 'web357-mail-connect-for-microsoft-outlook-365'),
                'textView' => __('Text View', 'web357-mail-connect-for-microsoft-outlook-365'),
            ],
        ]);
    }

    /**
     * "Please rate us" line in the admin footer, on this plugin's pages only (both editions; links point to the Free listing on WordPress.org).
     *
     * @param mixed $text Default footer text.
     * @return mixed
     */
    public function ratingFooterText($text)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page !== 'web357-mail365') {
            return $text;
        }
        $link = '<a href="https://wordpress.org/support/plugin/web357-mail-connect-for-microsoft-outlook-365/reviews/?filter=5#new-post" target="_blank" rel="noopener noreferrer">&#9733;&#9733;&#9733;&#9733;&#9733;</a>';
        return sprintf(
            /* translators: 1: plugin name, 2: five-star link, 3: WordPress.org link */
            __('Please rate %1$s %2$s on %3$s to help us spread the word.', 'web357-mail-connect-for-microsoft-outlook-365'),
            '<strong>Web357 Mail Connect for Microsoft Outlook 365</strong>',
            $link,
            '<a href="https://wordpress.org/plugins/web357-mail-connect-for-microsoft-outlook-365/" target="_blank" rel="noopener noreferrer">WordPress.org</a>'
        );
    }
}
