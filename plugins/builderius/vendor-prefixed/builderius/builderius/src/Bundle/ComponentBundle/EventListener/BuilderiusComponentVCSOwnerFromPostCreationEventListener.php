<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostFactory;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnerFromPostCreationEvent;

class BuilderiusComponentVCSOwnerFromPostCreationEventListener
{
    public function __construct(private BuilderiusComponentFromPostFactory $componentFromPostFactory)
    {
    }

    public function createOwner(BuilderiusVCSOwnerFromPostCreationEvent $event): void
    {
        $post = $event->getPost();
        if ($post instanceof \WP_Post && $post->post_type === BuilderiusComponentPostType::POST_TYPE) {
            $component = $this->componentFromPostFactory->createComponent($post);
            if ($component instanceof BuilderiusComponentInterface) {
                $event->setOwner($component);
            }
        }
    }
}