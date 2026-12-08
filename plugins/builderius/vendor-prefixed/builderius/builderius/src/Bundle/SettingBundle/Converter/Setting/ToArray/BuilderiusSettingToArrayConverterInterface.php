<?php

namespace Builderius\Bundle\SettingBundle\Converter\Setting\ToArray;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

interface BuilderiusSettingToArrayConverterInterface
{
    public function convert(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): array|null;
}
