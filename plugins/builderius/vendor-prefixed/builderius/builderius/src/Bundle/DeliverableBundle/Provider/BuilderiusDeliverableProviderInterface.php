<?php

namespace Builderius\Bundle\DeliverableBundle\Provider;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;

interface BuilderiusDeliverableProviderInterface
{
    public function getDeliverablePost(): ?\WP_Post;

    public function getDeliverable(): ?BuilderiusDeliverableInterface;
}