<?php

namespace Builderius\Bundle\VCSBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class VCSOwnerTypeResolvingEvent extends Event
{
    private ?string $typeName = null;

    public function __construct(private BuilderiusVCSOwnerInterface $inputValue)
    {
    }

    public function getInputValue(): BuilderiusVCSOwnerInterface
    {
        return $this->inputValue;
    }

    public function getTypeName(): ?string
    {
        return $this->typeName;
    }

    public function setTypeName(string $typeName): static
    {
        $this->typeName = $typeName;

        return $this;
    }
}