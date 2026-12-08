<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionInterface;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusSettingValueExpression extends ParameterBag implements BuilderiusSettingValueExpressionInterface
{
    const NAME_FIELD = 'name';
    const CONDITION_EXPRESSION_FIELD = 'conditionExpression';
    const FORMAT_EXPRESSION_FIELD = 'formatExpression';
    const CONTEXT_SOURCE_FIELD = 'contextSource';
    const DEPENDS_ON_EXPRESSIONS = 'dependsOnExpressions';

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
        return $this->get(self::CONDITION_EXPRESSION_FIELD);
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

    public function setContextSource($contextSource): static
    {
        $this->set(self::CONTEXT_SOURCE_FIELD, $contextSource);

        return $this;
    }

    public function getContextSource()
    {
        return $this->get(self::CONTEXT_SOURCE_FIELD);
    }

    public function addDependsOnSettingValueExpression(BuilderiusSettingValueExpression $expression): static
    {
        $expressions = $this->get(self::DEPENDS_ON_EXPRESSIONS, []);
        if (!in_array($expression, $expressions)) {
            $expressions[] = $expression;
            $this->set(self::DEPENDS_ON_EXPRESSIONS, $expressions);
        }

        return $this;
    }

    public function getDependsOnSettingValueExpressions()
    {
        return $this->get(self::DEPENDS_ON_EXPRESSIONS, []);
    }
}