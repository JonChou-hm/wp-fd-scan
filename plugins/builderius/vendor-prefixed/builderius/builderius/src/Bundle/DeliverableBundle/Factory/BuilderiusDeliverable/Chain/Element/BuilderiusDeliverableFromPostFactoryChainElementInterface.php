<?php

namespace Builderius\Bundle\DeliverableBundle\Factory\BuilderiusDeliverable\Chain\Element;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;

interface BuilderiusDeliverableFromPostFactoryChainElementInterface
{
    public function getSuccessor(): ?BuilderiusDeliverableFromPostFactoryChainElementInterface;

    public function setSuccessor(BuilderiusDeliverableFromPostFactoryChainElementInterface $successor): static;

    public function isApplicable(\WP_Post $post): bool;

    public function create(\WP_Post $post): BuilderiusDeliverableInterface;
}