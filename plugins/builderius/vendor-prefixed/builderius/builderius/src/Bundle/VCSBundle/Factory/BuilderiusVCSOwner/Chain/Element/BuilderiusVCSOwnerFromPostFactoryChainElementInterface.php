<?php

namespace Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner\Chain\Element;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

interface BuilderiusVCSOwnerFromPostFactoryChainElementInterface
{
    public function getSuccessor(): ?BuilderiusVCSOwnerFromPostFactoryChainElementInterface;

    public function setSuccessor(BuilderiusVCSOwnerFromPostFactoryChainElementInterface $successor): static;

    public function isApplicable(\WP_Post $post): bool;

    public function create(\WP_Post $post): BuilderiusVCSOwnerInterface;
}