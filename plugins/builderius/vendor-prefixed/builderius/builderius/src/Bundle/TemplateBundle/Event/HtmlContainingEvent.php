<?php

namespace Builderius\Bundle\TemplateBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class HtmlContainingEvent extends Event
{
    private ?\WP_Error $error = null;

    public function __construct(private string $html)
    {
    }

    public function getHtml(): string
    {
        return $this->html;
    }

    public function setHtml(string $html): static
    {
        $this->html = $html;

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