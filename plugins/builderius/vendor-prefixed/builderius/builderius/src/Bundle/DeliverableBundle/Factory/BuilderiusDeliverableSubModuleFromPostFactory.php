<?php

namespace Builderius\Bundle\DeliverableBundle\Factory;

use Builderius\Bundle\DeliverableBundle\Event\BuilderiusDeliverableFromPostCreationEvent;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Helper\ContentConfigHelper;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusDeliverableSubModuleFromPostFactory
{
    public function __construct(
        private BuilderiusRuntimeObjectCache $cache,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function createDeliverableSubModule(\WP_Post $post): BuilderiusDeliverableSubModuleInterface
    {
        $excerpt = json_decode($post->post_excerpt, true);

        return new BuilderiusDeliverableSubModule([
            BuilderiusDeliverableSubModule::ID_FIELD => $post->ID,
            BuilderiusDeliverableSubModule::NAME_FIELD => $post->post_title,
            BuilderiusDeliverableSubModule::ENTITY_TYPE_FIELD => $excerpt[BuilderiusDeliverableSubModule::ENTITY_TYPE_FIELD],
            BuilderiusDeliverableSubModule::TYPE_FIELD => $excerpt[BuilderiusDeliverableSubModule::TYPE_FIELD],
            BuilderiusDeliverableSubModule::TECHNOLOGY_FIELD => $excerpt[BuilderiusDeliverableSubModule::TECHNOLOGY_FIELD],
            BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD => function () use ($post) {
                return ContentConfigHelper::formatConfig(
                    json_decode(
                        get_post_meta(
                            $post->ID,
                            BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD,
                            true
                        ),
                        true
                    )
                ) ?? [];
            },
            BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD =>
                json_decode(
                    get_post_meta(
                        $post->ID,
                        BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD,
                        true
                    ),
                    true
                ),
            BuilderiusDeliverableSubModule::CONTENT_FIELD =>
                json_decode(
                    $post->post_content,
                    true
                ),
            BuilderiusDeliverableSubModule::OWNER_ENTITY_ID_FIELD =>
                get_post_meta(
                    $post->ID,
                    BuilderiusDeliverableSubModule::OWNER_ENTITY_ID_FIELD,
                    true
                ) ?: null,
            BuilderiusDeliverableSubModule::OWNER_FIELD => function () use ($post) {
                $deliverable = $this->cache->get(sprintf('builderius_deliverable_%s', $post->post_parent));
                if (false === $deliverable) {
                    $deliverable = null;
                    $deliverablePost = $this->cache->get(sprintf('builderius_deliverable_post_%s', $post->post_parent));
                    if (false === $deliverablePost) {
                        $deliverablePost = get_post((int)$post->post_parent);
                        $this->cache->set(sprintf('builderius_deliverable_post_%s', $post->post_parent), $deliverablePost);
                    }
                    if ($deliverablePost) {
                        $event = new BuilderiusDeliverableFromPostCreationEvent($deliverablePost);
                        $this->eventDispatcher->dispatch($event, 'builderius_deliverable_from_post_creation');
                        $deliverable = $event->getDeliverable();
                        if ($deliverable instanceof BuilderiusDeliverableInterface) {
                            $this->cache->set(sprintf('builderius_deliverable_%s', $post->post_parent), $deliverable);
                        }
                    }
                }
                return $deliverable;
            },
        ]);
    }
}
