<?php

namespace Builderius\Bundle\ModuleBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class DynamicDataConditionEvaluationEvent extends Event
{
    private mixed $value;

    public function __construct(private string $function, private array $arguments)
    {
    }

    public function getFunction(...$args): string
    {
        return $this->function;
    }

    public function getArguments(): array
    {
        return $this->arguments;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    public function setValue(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }
}