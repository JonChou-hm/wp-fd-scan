<?php

namespace Builderius\Bundle\TemplateBundle\Factory;

use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner\Chain\Element\AbstractBuilderiusVCSOwnerFromPostFactoryChainElement;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

class BuilderiusVCSOwnerTemplateFromPostFactory extends AbstractBuilderiusVCSOwnerFromPostFactoryChainElement
{
    public function __construct(private BuilderiusTemplateFromPostFactory $templateFromPostFactory)
    {
    }

    public function isApplicable(\WP_Post $post): bool
    {
        return $post->post_type === BuilderiusTemplatePostType::POST_TYPE;
    }

    public function create(\WP_Post $post): BuilderiusVCSOwnerInterface
    {
        return $this->templateFromPostFactory->createTemplate($post);
    }
}