<?php

namespace Builderius\Bundle\ImportExportBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class WpDataResponseEvent extends Event
{
    public function __construct(
        private array $data,
        private array $context = []
    ) {
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function getContext(): array
    {
        return $this->context;
    }
}
