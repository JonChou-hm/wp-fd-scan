<?php

namespace Builderius\Bundle\SettingBundle\Registry;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingComponentInterface;

interface BuilderiusSettingsComponentsRegistryInterface
{
    /**
     * @return BuilderiusSettingComponentInterface[]
     */
    public function getComponents(): array;

    public function getComponent(string $name): ?BuilderiusSettingComponentInterface;

    public function hasComponent(string $name): bool;
}
