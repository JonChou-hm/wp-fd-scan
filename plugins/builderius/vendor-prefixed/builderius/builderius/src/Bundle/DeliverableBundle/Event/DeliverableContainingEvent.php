<?php

namespace Builderius\Bundle\DeliverableBundle\Event;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class DeliverableContainingEvent extends Event
{
    public function __construct(private BuilderiusDeliverableInterface $deliverable)
    {
    }

    public function getDeliverable(): BuilderiusDeliverableInterface
    {
        return $this->deliverable;
    }

    public function setDeliverable(BuilderiusDeliverableInterface $deliverable): static
    {
        $this->deliverable = $deliverable;

        return $this;
    }
}