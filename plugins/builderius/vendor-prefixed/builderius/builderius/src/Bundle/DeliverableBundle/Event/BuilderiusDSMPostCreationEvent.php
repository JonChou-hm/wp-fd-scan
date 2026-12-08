<?php

namespace Builderius\Bundle\DeliverableBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class BuilderiusDSMPostCreationEvent extends Event
{
    private string $type;
    private string $entityType;
    private string $title;
    private array $attributes = [];

    public function __construct(private BuilderiusVCSOwnerInterface $vcsOwner, private string $tag)
    {
    }

    public function getVcsOwner(): BuilderiusVCSOwnerInterface
    {
        return $this->vcsOwner;
    }

    public function getTag(): string
    {
        return $this->tag;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function setEntityType(string $entityType): static
    {
        $this->entityType = $entityType;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getAttributes(): ?array
    {
        return $this->attributes;
    }

    public function setAttributes(array $attributes): static
    {
        $this->attributes = $attributes;

        return $this;
    }
}