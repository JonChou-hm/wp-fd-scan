<?php

namespace Builderius\Bundle\SettingBundle\Registry;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

interface BuilderiusSettingsRegistryInterface
{
    /**
     * @return BuilderiusSettingInterface[]
     */
    public function getSettings(string $technology, bool $sort = true): array;

    public function getSetting(string $technology, string $name): ?BuilderiusSettingInterface;

    public function hasSetting(string $technology, string $name): bool;
}
