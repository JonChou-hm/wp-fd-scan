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

namespace Web357\WP\MicrosoftOutlook365MailConnect\Models;

defined('ABSPATH') || exit;

use Exception;

class PluginSettings
{

    /** @var array */
    protected static $isPluginActive = [
        'web357-mail-connect-for-microsoft-outlook-365-pro' => false,
    ];

    /** @var string The installed plugin version */
    public string $pluginVersion = '1.0.4';
    public string $pluginPath = '';
    public array $licenseData = [];
    
    /** @var array Full settings object */
    public array $settings = [];

    public function __construct()
    {
        $this->pluginPath = dirname(plugin_dir_path(__FILE__), 2);

        if (!function_exists('is_plugin_active')) {
            include_once(ABSPATH . 'wp-admin/includes/plugin.php');
        }

        foreach (static::$isPluginActive as $pluginName => $pluginStatus) {
            static::$isPluginActive[$pluginName] = is_plugin_active($pluginName . '/' . $pluginName . '.php');
        }
        $this->loadPluginSettings();
    }

    public function getDefaultSettings(): array
    {
        $defaultSettingsPath = $this->pluginPath . '/default-settings.json';
        if (file_exists($defaultSettingsPath)) {
            $defaultSettingsJson = file_get_contents($defaultSettingsPath);
            $defaultSettings = json_decode($defaultSettingsJson, true);
            if (is_array($defaultSettings)) {
                return $defaultSettings;
            }
        }
        return [];
    }

    public function loadPluginSettings(): void
    {
        $defaultSettings = $this->getDefaultSettings();
        $savedSettings = get_option('web357_mail365_settings', false);
        
        if ($savedSettings === false) {
            $this->settings = $defaultSettings;
            update_option('web357_mail365_settings', $this->settings);
        } else {
            // Do not blindly array_merge string boolean values, just keep saved keys 
            // except if there are new ones from default
            $this->settings = is_array($savedSettings) ? array_merge($defaultSettings, $savedSettings) : $defaultSettings;
        }
        
        // Extract some core fields if they exist
        $this->licenseData = $this->settings['licenseData'] ?? ['license_key' => '', 'status' => false, 'updatedAt' => 0];
    }

    /**
     * Update plugin settings.
     *
     * @param array $settings
     * @return bool
     */
    public function updateSettings(array $settings): bool
    {
        $currentSettings = get_option('web357_mail365_settings', []);
        $updatedSettings = array_merge($currentSettings, $settings);
        $updateStatus = update_option('web357_mail365_settings', $updatedSettings);
        if ($updateStatus) {
            $this->loadPluginSettings();
        }
        return $updateStatus;
    }

    /**
     * Delete plugin settings.
     *
     * @return bool
     */
    public function deleteSettings(): bool
    {
        return delete_option('web357_mail365_settings');
    }

    /**
     * Check if a plugin is active.
     *
     * @param string $pluginName The name of the plugin to check.
     * @return bool True if the plugin is active, false otherwise.
     * @throws Exception If the plugin is not registered in the plugin settings.
     */
    public function isPluginActive(string $pluginName): bool
    {
        if (!array_key_exists($pluginName, static::$isPluginActive)) {
            // If it's the pro version of this plugin, we can check it
            if ($pluginName === 'web357-mail-connect-for-microsoft-outlook-365-pro') {
                 return is_plugin_active($pluginName . '/' . $pluginName . '.php');
            }
            return false;
        }
        return static::$isPluginActive[$pluginName];
    }
}
