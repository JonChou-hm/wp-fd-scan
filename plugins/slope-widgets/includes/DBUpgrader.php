<?php
declare(strict_types=1);

namespace SlopeWidgets;

class DBUpgrader
{
    /**
     * Determine the current schema version and whether an upgrade is needed.
     */
    public function upgradeIfNeeded()
    {
        $current_version = get_option(SLOPE_DB_VERSION_OPTION_KEY, '0');

        if (version_compare($current_version, SLOPE_SCHEMA_VERSION, '<')) {
            $this->performUpgrades($current_version);

            update_option(SLOPE_DB_VERSION_OPTION_KEY, SLOPE_SCHEMA_VERSION);
        }
    }

    /**
     * Perform the necessary upgrades based on the current version.
     */
    private function performUpgrades(string $fromVersion)
    {
        // Advance to version 1.0
        if (version_compare($fromVersion, '1.0', '<')) {
            $previousOptions = get_option('slope_options');
            $uuid = $previousOptions['uuid'] ?? '';
            $bookTarget = $previousOptions['book_target'] ?? 0;

            $newOptions = [
                'uuid' => $uuid,
                'book_target' => $bookTarget,
            ];
            update_option('slope_global_settings', $newOptions);
        }
    }
}
