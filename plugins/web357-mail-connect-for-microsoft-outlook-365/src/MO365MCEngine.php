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

namespace Web357\WP\MicrosoftOutlook365MailConnect;

defined('ABSPATH') || exit;


use Web357\WP\MicrosoftOutlook365MailConnect\Helpers\UrlHelper;
use Web357\WP\MicrosoftOutlook365MailConnect\Hooks\AdminPageHook;
use Web357\WP\MicrosoftOutlook365MailConnect\Hooks\MailHook;
use Web357\WP\MicrosoftOutlook365MailConnect\Hooks\OAuthCallbackHook;
use Web357\WP\MicrosoftOutlook365MailConnect\Hooks\PluginInstallHook;
use Web357\WP\MicrosoftOutlook365MailConnect\Hooks\RegisterAdminEndpointsHook;
use Web357\WP\MicrosoftOutlook365MailConnect\Models\PluginSettings;

class MO365MCEngine
{

    /** @var string */
    public static string $pluginName = 'web357-mail-connect-for-microsoft-outlook-365';

    /** @var string The current version of our plugin */
    public static string $pluginVersion = '1.0.4';

    /** @var PluginSettings */
    public static PluginSettings $pluginSettings;

    /** @var UrlHelper */
    public static UrlHelper $urlHelper;

    /** @var MO365MCEngine */
    protected static $instance;

    public function init(): void
    {
        static::$pluginSettings = new PluginSettings();
        static::$urlHelper = UrlHelper::getInstance();

        if (is_admin()) {
            add_filter('plugin_action_links_' . plugin_basename(dirname(__DIR__) . '/' . static::$pluginName . '.php'), [$this, 'displaySettingsLink']);
        }

         
        if (static::$pluginSettings->isPluginActive('web357-mail-connect-for-microsoft-outlook-365-pro')) {
            add_action('admin_notices', [$this, 'disableFreeVersionNotice'], 9);
            return;
        }
         

        (new PluginInstallHook())->register();
        (new RegisterAdminEndpointsHook())->register();
        
        (new AdminPageHook())->register();
        (new OAuthCallbackHook())->register();
        (new MailHook())->register();

        add_action('admin_notices', [$this, 'displayAdminNotices']);
    }

    /**
     * Display admin notices
     * @return void
     */
    public function displayAdminNotices(): void
    {
        $messages = get_transient('web357_mail365_error_messages');
        if (!empty($messages)) {
            foreach ($messages as $msg) {
                $type = $msg['type'] ?? 'error';
                $text = $msg['message'] ?? '';
                echo '<div class="notice notice-' . esc_attr($type) . ' is-dismissible">';
                echo '<p><strong>Web357 Mail Connect for Microsoft Outlook 365:</strong> ' . wp_kses_post($text) . '</p>';
                echo '</div>';
            }
            delete_transient('web357_mail365_error_messages');
        }
    }

     
    /**
     * Show a dismissible admin notice asking the user to deactivate the free version
     * when the pro version is active.
     */
    public function disableFreeVersionNotice(): void
    {
        $pluginFile = 'web357-mail-connect-for-microsoft-outlook-365/web357-mail-connect-for-microsoft-outlook-365.php';
        $deactivateUrl = current_user_can('deactivate_plugins') ? wp_nonce_url(
            admin_url('plugins.php?action=deactivate&plugin=' . $pluginFile),
            'deactivate-plugin_' . $pluginFile
        ) : '';

        echo '<div class="notice notice-warning is-dismissible">';
        echo '<p><strong>Microsoft/Outlook 365 Mail Connect:</strong> ';
        echo wp_kses_post(__('You need to deactivate and delete the old <b>Microsoft/Outlook 365 Mail Connect (Free)</b> plugin.', 'web357-mail-connect-for-microsoft-outlook-365'));
        if ($deactivateUrl) {
            echo '&nbsp;<a href="' . esc_url($deactivateUrl) . '">' . esc_html__('Click here to deactivate it', 'web357-mail-connect-for-microsoft-outlook-365') . '</a>';
        }
        echo '</p></div>';
    }
     

    /**
     * Display settings link in plugin list table
     * @return void
     */
    public function displaySettingsLink(array $links): array
    {
        $link = 'options-general.php?page=web357-mail365&tab=configuration';
        $settingsLink = '<a href="' . esc_url($link) . '">' . esc_html__('Settings', 'web357-mail-connect-for-microsoft-outlook-365') . '</a>';
        $docsLink = '<a href="https://docs.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin/intro/?utm_source=ms365wp&utm_medium=plugins_list&utm_campaign=docs&utm_content=plugins_list_docs" target="_blank">' . esc_html__('Documentation', 'web357-mail-connect-for-microsoft-outlook-365') . '</a>';
        array_push($links, $settingsLink, $docsLink);
        return $links;
    }

    /**
     * @return $this
     */
    public static function getInstance(): MO365MCEngine
    {
        if (!static::$instance) {
            static::$instance = new static();
            static::$instance->init();
        }
        return static::$instance;
    }
}
