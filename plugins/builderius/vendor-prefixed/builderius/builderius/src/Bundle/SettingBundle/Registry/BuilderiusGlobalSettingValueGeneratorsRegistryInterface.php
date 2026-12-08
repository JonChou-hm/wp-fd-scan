<?php

namespace Builderius\Bundle\SettingBundle\Registry;

use Builderius\Bundle\SettingBundle\Generator\GlobalSetting\BuilderiusGlobalSettingValueGeneratorInterface;

interface BuilderiusGlobalSettingValueGeneratorsRegistryInterface
{
    /**
     * @return BuilderiusGlobalSettingValueGeneratorInterface[]
     */
    public function getGenerators(): array;

    public function getGenerator(string $settingName): ?BuilderiusGlobalSettingValueGeneratorInterface;

    public function hasGenerator(string $settingName): bool;
}