<?php

namespace Builderius\Bundle\DeliverableBundle\Factory\BuilderiusDeliverable\Chain\Element;

use Builderius\Bundle\DeliverableBundle\Factory\BuilderiusDeliverable\BuilderiusDeliverableFromPostFactoryInterface;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use WP_Post;

abstract class AbstractBuilderiusDeliverableFromPostFactoryChainElement implements
    BuilderiusDeliverableFromPostFactoryInterface,
    BuilderiusDeliverableFromPostFactoryChainElementInterface
{
    private ?BuilderiusDeliverableFromPostFactoryChainElementInterface $successor = null;

    public function getSuccessor(): ?BuilderiusDeliverableFromPostFactoryChainElementInterface
    {
        return $this->successor;
    }

    public function setSuccessor(BuilderiusDeliverableFromPostFactoryChainElementInterface $successor): static
    {
        $this->successor = $successor;

        return $this;
    }

    public function createDeliverable(WP_Post $post): ?BuilderiusDeliverableInterface
    {
        if ($this->isApplicable($post)) {
            return $this->create($post);
        } elseif ($this->getSuccessor()) {
            return $this->getSuccessor()->createDeliverable($post);
        }

        return null;
    }
}