<?php

namespace Builderius\Bundle\ReleaseBundle\Factory;

use Builderius\Bundle\DeliverableBundle\Factory\BuilderiusDeliverable\Chain\Element\AbstractBuilderiusDeliverableFromPostFactoryChainElement;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;

class BuilderiusDeliverableReleaseFromPostFactory extends AbstractBuilderiusDeliverableFromPostFactoryChainElement
{
    public function __construct(private BuilderiusReleaseFromPostFactory $releaseFromPostFactory)
    {
    }

    public function isApplicable(\WP_Post $post): bool
    {
        return $post->post_type === BulderiusReleasePostType::POST_TYPE;
    }

    public function create(\WP_Post $post): BuilderiusDeliverableInterface
    {
        return $this->releaseFromPostFactory->createRelease($post);
    }
}