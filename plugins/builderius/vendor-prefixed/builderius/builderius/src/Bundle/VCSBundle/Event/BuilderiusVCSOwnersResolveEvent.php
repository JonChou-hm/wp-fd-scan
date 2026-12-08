<?php

namespace Builderius\Bundle\VCSBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class BuilderiusVCSOwnersResolveEvent extends Event
{
    /**
     * @var BuilderiusVCSOwnerInterface[]
     */
    private array $vscOwners = [];

    public function __construct(
        private mixed $objectValue,
        private array $args,
        private mixed $context,
        private ResolveInfo $info
    ) {
    }

    public function getObjectValue(): mixed
    {
        return $this->objectValue;
    }

    public function setObjectValue(mixed $objectValue): static
    {
        $this->objectValue = $objectValue;

        return $this;
    }

    public function getArgs(): array
    {
        return $this->args;
    }

    public function setArgs(array $args): static
    {
        $this->args = $args;

        return $this;
    }

    public function getContext(): mixed
    {
        return $this->context;
    }

    public function setContext(mixed $context): static
    {
        $this->context = $context;

        return $this;
    }

    public function getInfo(): ResolveInfo
    {
        return $this->info;
    }

    public function setInfo(ResolveInfo $info): static
    {
        $this->info = $info;

        return $this;
    }

    /**
     * @return BuilderiusVCSOwnerInterface[]
     */
    public function getVscOwners(): array
    {
        return $this->vscOwners;
    }

    /**
     * @param BuilderiusVCSOwnerInterface[] $vscOwners
     */
    public function setVscOwners(array $vscOwners): static
    {
        $this->vscOwners = $vscOwners;

        return $this;
    }
}
