<?php

namespace Builderius\Bundle\SettingBundle\Converter\Facade\ToArray;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingFacadeInterface;

interface BuilderiusSettingFacadeToArrayConverterInterface
{
    public static function convert(BuilderiusSettingFacadeInterface $facade): array;
}
