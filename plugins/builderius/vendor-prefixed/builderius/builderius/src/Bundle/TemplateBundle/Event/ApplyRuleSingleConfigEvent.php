<?php

namespace Builderius\Bundle\TemplateBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class ApplyRuleSingleConfigEvent extends Event
{
    public function __construct(
        private string $expression,
        private bool   $expressionResult,
        private array  $applyRulesConfig,
        private string $rule,
        private mixed  $argument,
        private string $operator
    ) {
    }

    public function getExpression(): string
    {
        return $this->expression;
    }

    public function setExpression(string $expression): static
    {
        $this->expression = $expression;

        return $this;
    }

    public function getExpressionResult(): bool
    {
        return $this->expressionResult;
    }

    public function setExpressionResult(bool $expressionResult): static
    {
        $this->expressionResult = $expressionResult;

        return $this;
    }

    public function getApplyRulesConfig(): array
    {
        return $this->applyRulesConfig;
    }

    public function getRule(): string
    {
        return $this->rule;
    }

    public function getArgument(): mixed
    {
        return $this->argument;
    }

    public function getOperator(): string
    {
        return $this->operator;
    }
}