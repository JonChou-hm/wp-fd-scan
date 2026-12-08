<?php

namespace Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner\Chain\Element;

use Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner\BuilderiusVCSOwnerFromPostFactoryInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use WP_Post;

abstract class AbstractBuilderiusVCSOwnerFromPostFactoryChainElement implements
    BuilderiusVCSOwnerFromPostFactoryInterface,
    BuilderiusVCSOwnerFromPostFactoryChainElementInterface
{
    private ?BuilderiusVCSOwnerFromPostFactoryChainElementInterface $successor = null;

    public function getSuccessor(): ?BuilderiusVCSOwnerFromPostFactoryChainElementInterface
    {
        return $this->successor;
    }

    public function setSuccessor(BuilderiusVCSOwnerFromPostFactoryChainElementInterface $successor): static
    {
        $this->successor = $successor;

        return $this;
    }

    public function createOwner(WP_Post $post): ?BuilderiusVCSOwnerInterface
    {
        if ($this->isApplicable($post)) {
            return $this->create($post);
        } elseif ($this->getSuccessor()) {
            return $this->getSuccessor()->createOwner($post);
        }

        return null;
    }
}