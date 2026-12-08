<?php

namespace Builderius\Bundle\ComponentBundle\Factory;

use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner\Chain\Element\AbstractBuilderiusVCSOwnerFromPostFactoryChainElement;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

class BuilderiusVCSOwnerComponentFromPostFactory extends AbstractBuilderiusVCSOwnerFromPostFactoryChainElement
{
    public function __construct(private BuilderiusComponentFromPostFactory $componentFromPostFactory)
    {
    }

    public function isApplicable(\WP_Post $post): bool
    {
        return $post->post_type === BuilderiusComponentPostType::POST_TYPE;
    }

    public function create(\WP_Post $post): BuilderiusVCSOwnerInterface
    {
        return $this->componentFromPostFactory->createComponent($post);
    }
}