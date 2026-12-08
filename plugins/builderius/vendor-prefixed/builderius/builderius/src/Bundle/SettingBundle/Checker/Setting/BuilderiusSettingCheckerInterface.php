<?php

namespace Builderius\Bundle\SettingBundle\Checker\Setting;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

interface BuilderiusSettingCheckerInterface
{
    public function check(BuilderiusSettingInterface $setting): bool;
}
