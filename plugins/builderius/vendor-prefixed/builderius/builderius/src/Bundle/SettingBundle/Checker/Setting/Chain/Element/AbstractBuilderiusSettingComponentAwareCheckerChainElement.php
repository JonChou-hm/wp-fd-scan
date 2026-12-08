<?php

namespace Builderius\Bundle\SettingBundle\Checker\Setting\Chain\Element;

use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsComponentsRegistryInterface;

abstract class AbstractBuilderiusSettingComponentAwareCheckerChainElement extends AbstractBuilderiusSettingCheckerChainElement
{
    public function __construct(protected BuilderiusSettingsComponentsRegistryInterface $settingsComponentsRegistry)
    {
    }
}
