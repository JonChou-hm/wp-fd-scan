<?php

namespace Builderius\Bundle\DeliverableBundle\Factory\BuilderiusDeliverable;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;

interface BuilderiusDeliverableFromPostFactoryInterface
{
    public function createDeliverable(\WP_Post $post): ?BuilderiusDeliverableInterface;
}