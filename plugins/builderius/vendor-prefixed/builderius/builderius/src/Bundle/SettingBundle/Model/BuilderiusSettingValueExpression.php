<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusSettingValueExpression extends ParameterBag implements BuilderiusSettingValueExpressionInterface
{
    const NAME_FIELD = 'name';
    const CONDITION_EXPRESSION_FIELD = 'conditionExpression';
    const FORMAT_EXPRESSION_FIELD = 'formatExpression';

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getName(): ?string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setConditionExpression(string $conditionExpression): static
    {
        $this->set(self::CONDITION_EXPRESSION_FIELD, $conditionExpression);

        return $this;
    }

    public function getConditionExpression(): string
    {
        return $this->get(self::CONDITION_EXPRESSION_FIELD, 'true');
    }

    public function setFormatExpression(string $formatExpression): static
    {
        $this->set(self::FORMAT_EXPRESSION_FIELD, $formatExpression);

        return $this;
    }

    public function getFormatExpression(): string
    {
        return $this->get(self::FORMAT_EXPRESSION_FIELD);
    }
}
