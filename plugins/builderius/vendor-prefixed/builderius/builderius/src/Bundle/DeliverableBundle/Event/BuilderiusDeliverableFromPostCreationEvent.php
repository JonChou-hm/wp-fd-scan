<?php

namespace Builderius\Bundle\DeliverableBundle\Event;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class BuilderiusDeliverableFromPostCreationEvent extends Event
{
    private ?BuilderiusDeliverableInterface $deliverable = null;

    public function __construct(private \WP_Post $post)
    {
    }

    public function getPost(): \WP_Post
    {
        return $this->post;
    }

    public function setPost(\WP_Post $post): static
    {
        $this->post = $post;

        return $this;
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