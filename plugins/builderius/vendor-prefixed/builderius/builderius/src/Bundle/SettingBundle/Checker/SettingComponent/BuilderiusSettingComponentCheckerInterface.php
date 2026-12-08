<?php

namespace Builderius\Bundle\SettingBundle\Checker\SettingComponent;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingComponentInterface;

interface BuilderiusSettingComponentCheckerInterface
{
    public function check(BuilderiusSettingComponentInterface $settingComponent): bool;
}
