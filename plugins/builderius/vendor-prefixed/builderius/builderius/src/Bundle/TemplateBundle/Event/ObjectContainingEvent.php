<?php

namespace Builderius\Bundle\TemplateBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class ObjectContainingEvent extends Event
{
    private ?\WP_Error $error = null;

    public function __construct(private object $object)
    {
    }

    public function getObject(): object
    {
        return $this->object;
    }

    public function setObject(object $object): static
    {
        $this->object = $object;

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