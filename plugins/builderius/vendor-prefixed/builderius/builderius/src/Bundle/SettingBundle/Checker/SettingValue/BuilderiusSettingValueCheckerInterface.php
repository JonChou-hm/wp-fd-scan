<?php

namespace Builderius\Bundle\SettingBundle\Checker\SettingValue;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueInterface;

interface BuilderiusSettingValueCheckerInterface
{
    public function check(BuilderiusSettingValueInterface $settingValue, BuilderiusSettingInterface $setting): bool;
}
