<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Model\BuilderiusGlobalSettingsSetInterface;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnerFromPostCreationEvent;

class BuilderiusGlobalSettingsSetVCSOwnerFromPostCreationEventListener
{
    public function __construct(private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory)
    {
    }

    /**
     * @noinspection PhpUnused
     */
    public function createOwner(BuilderiusVCSOwnerFromPostCreationEvent $event): void
    {
        $post = $event->getPost();
        if ($post->post_type === BuilderiusGlobalSettingsSetPostType::POST_TYPE) {
            $gSetSet = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
            if ($gSetSet instanceof BuilderiusGlobalSettingsSetInterface) {
                $event->setOwner($gSetSet);
            }
        }
    }
}