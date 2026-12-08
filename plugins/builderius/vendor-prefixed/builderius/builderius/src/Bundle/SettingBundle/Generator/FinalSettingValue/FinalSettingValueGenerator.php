<?php

namespace Builderius\Bundle\SettingBundle\Generator\FinalSettingValue;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueInterface;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class FinalSettingValueGenerator implements FinalSettingValueGeneratorInterface
{
    public function __construct(private ExpressionLanguage $expressionLanguage)
    {
    }

    public function generateFinalSettingValue(
        BuilderiusSettingValueInterface $value,
        BuilderiusSettingValueExpressionInterface $valueExpression,
        array $settingSchema
    ): mixed
    {
        $value = clone $value;
        $context = ['value' => $value->getValue()];
        if ($this->expressionLanguage->evaluate($valueExpression->getConditionExpression(), $context) === true) {
            $generatedValue = $this->expressionLanguage->evaluate($valueExpression->getFormatExpression(), $context);

            return is_string($generatedValue) ? trim($generatedValue) : $generatedValue;
        }

        return null;
    }
}