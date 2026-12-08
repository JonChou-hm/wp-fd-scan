<?php

namespace Builderius\Bundle\SettingBundle\Generator\FinalSettingValue;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueInterface;

interface FinalSettingValueGeneratorInterface
{
    public function generateFinalSettingValue(
        BuilderiusSettingValueInterface $value,
        BuilderiusSettingValueExpressionInterface $valueExpression,
        array $settingSchema
    ): mixed;
}