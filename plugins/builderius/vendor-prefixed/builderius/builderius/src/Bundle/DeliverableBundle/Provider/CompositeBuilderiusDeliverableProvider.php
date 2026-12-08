<?php

namespace Builderius\Bundle\DeliverableBundle\Provider;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;

class CompositeBuilderiusDeliverableProvider implements BuilderiusDeliverableProviderInterface
{
    /**
     * @var BuilderiusDeliverableProviderInterface[]
     */
    private array $providers = [];

    public function addProvider(BuilderiusDeliverableProviderInterface $provider): static
    {
        $this->providers[] = $provider;

        return $this;
    }

    public function getDeliverablePost(): ?\WP_Post
    {
        foreach ($this->providers as $provider) {
            if ($deliverablePost = $provider->getDeliverablePost()) {
                return $deliverablePost;
            }
        }

        return null;
    }

    public function getDeliverable(): ?BuilderiusDeliverableInterface
    {
        foreach ($this->providers as $provider) {
            if ($deliverable = $provider->getDeliverable()) {
                return $deliverable;
            }
        }

        return null;
    }
}