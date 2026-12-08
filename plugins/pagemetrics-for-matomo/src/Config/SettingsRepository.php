<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Config;

use function array_merge;
use function get_option;
use function get_site_option;
use function is_multisite;
use function update_option;
use function update_site_option;

final class SettingsRepository
{
    public const OPTION_KEY = 'pm_matomo_tracking_settings';

    public const NETWORK_OPTION_KEY = 'pm_matomo_tracking_network_settings';

    private ?Settings $cachedSettings = null;

    public function get(): Settings
    {
        if ($this->cachedSettings instanceof Settings) {
            return $this->cachedSettings;
        }

        $site = $this->getSiteSettingsArray();
        $network = is_multisite() ? $this->getNetworkSettingsArray() : [];

        $merged = array_merge($network, $site);

        $this->cachedSettings = Settings::fromArray($merged);

        return $this->cachedSettings;
    }

    public function getSiteSettingsArray(): array
    {
        $options = get_option(self::OPTION_KEY, []);

        return is_array($options) ? $options : [];
    }

    public function getNetworkSettingsArray(): array
    {
        if (!is_multisite()) {
            return [];
        }

        $options = get_site_option(self::NETWORK_OPTION_KEY, []);

        return is_array($options) ? $options : [];
    }

    public function saveSite(array $data): Settings
    {
        $settings = Settings::fromArray($data);
        update_option(self::OPTION_KEY, $settings->toArray());
        $this->cachedSettings = null;

        return $settings;
    }

    public function saveNetwork(array $data): Settings
    {
        $settings = Settings::fromArray($data);
        if (is_multisite()) {
            update_site_option(self::NETWORK_OPTION_KEY, $settings->toArray());
        }
        $this->cachedSettings = null;

        return $settings;
    }
}
