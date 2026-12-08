<?php

namespace Builderius\Bundle\TemplateBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class ApplicantSingleConfigEvent extends Event
{
    public function __construct(
        private array  $applicants,
        private array  $applyRulesConfig,
        private string $rule,
        private mixed  $argument,
        private string $operator
    ) {
    }

    public function getApplicants(): array
    {
        return $this->applicants;
    }

    public function setApplicants(array $applicants): static
    {
        $this->applicants = $applicants;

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