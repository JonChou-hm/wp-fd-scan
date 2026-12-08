<?php

namespace Builderius\Bundle\DeliverableBundle\Event;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class DeliverableTypeResolvingEvent extends Event
{
    private string $typeName;

    public function __construct(private BuilderiusDeliverableInterface $inputValue)
    {
    }

    public function getInputValue(): BuilderiusDeliverableInterface
    {
        return $this->inputValue;
    }

    public function getTypeName(): string
    {
        return $this->typeName;
    }

    public function setTypeName(string $typeName): static
    {
        $this->typeName = $typeName;

        return $this;
    }
}