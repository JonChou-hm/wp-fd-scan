<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0;

use Builderius\Bundle\SettingBundle\Checker\Setting\Chain\Element\AbstractBuilderiusSettingCheckerChainElement;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

class DummyBuilderiusSettingCheckerChainElement extends AbstractBuilderiusSettingCheckerChainElement
{
    public function checkSetting(BuilderiusSettingInterface $setting): bool
    {
        return true;
    }
}
