<?php

namespace Builderius\Bundle\SettingBundle\Converter\Setting\ToArray\Chain\Element;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

interface BuilderiusSettingToArrayConverterChainElementInterface
{
    public function isApplicable(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): bool;

    public function convertSetting(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): array;
}
