<?php

namespace Builderius\Bundle\SettingBundle\Factory;

use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner\Chain\Element\AbstractBuilderiusVCSOwnerFromPostFactoryChainElement;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

class BuilderiusVCSOwnerGlobalSettingsSetFromPostFactory extends AbstractBuilderiusVCSOwnerFromPostFactoryChainElement
{
    public function __construct(private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory)
    {
    }

    public function isApplicable(\WP_Post $post): bool
    {
        return $post->post_type === BuilderiusGlobalSettingsSetPostType::POST_TYPE;
    }

    public function create(\WP_Post $post): BuilderiusVCSOwnerInterface
    {
        return $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
    }
}