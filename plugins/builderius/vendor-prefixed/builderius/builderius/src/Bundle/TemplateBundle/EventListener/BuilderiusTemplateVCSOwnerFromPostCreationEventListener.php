<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnerFromPostCreationEvent;

class BuilderiusTemplateVCSOwnerFromPostCreationEventListener
{
    public function __construct(private BuilderiusTemplateFromPostFactory $templateFromPostFactory)
    {
    }

    public function createOwner(BuilderiusVCSOwnerFromPostCreationEvent $event): void
    {
        $post = $event->getPost();
        if ($post instanceof \WP_Post && $post->post_type === BuilderiusTemplatePostType::POST_TYPE) {
            $template = $this->templateFromPostFactory->createTemplate($post);
            if ($template instanceof BuilderiusTemplateInterface) {
                $event->setOwner($template);
            }
        }
    }
}