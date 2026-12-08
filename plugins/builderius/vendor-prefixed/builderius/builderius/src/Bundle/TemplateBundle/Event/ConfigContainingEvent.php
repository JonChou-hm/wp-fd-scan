<?php

namespace Builderius\Bundle\TemplateBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class ConfigContainingEvent extends Event
{
    private ?\WP_Error $error = null;

    public function __construct(private ?array $config = null)
    {
    }

    public function getConfig(): ?array
    {
        return $this->config;
    }

    public function setConfig(array $config): static
    {
        $this->config = $config;

        return $this;
    }

    public function getError(): ?\WP_Error
    {
        return $this->error;
    }

    public function setError(\WP_Error $error): static
    {
        $this->error = $error;

        return $this;
    }
}