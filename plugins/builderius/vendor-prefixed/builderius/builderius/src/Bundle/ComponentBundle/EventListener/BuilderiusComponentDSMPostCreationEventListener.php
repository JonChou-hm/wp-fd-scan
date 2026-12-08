<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\DeliverableBundle\Event\BuilderiusDSMPostCreationEvent;

class BuilderiusComponentDSMPostCreationEventListener
{
    public function onDSMPostCreation(BuilderiusDSMPostCreationEvent $event): void
    {
        $owner = $event->getVcsOwner();
        if ($owner instanceof BuilderiusComponentInterface) {
            // The release keeps the component's name (its identity: instances refer to it by
            // name, and the title can differ), its categories and its description.
            $attributes = ['name' => $owner->getName()];
            if ($owner->getId()) {
                $attributes['categories'] = ComponentCategoryHelper::getCategoryNames((int)$owner->getId())
                    ?: [ComponentCategoryHelper::defaultFor($owner->getName())];
                // with their labels: a site that does not have one creates it with its label
                $attributes[ComponentCategoryHelper::LABELS_ATTRIBUTE] = ComponentCategoryHelper::getCategoryLabels((int)$owner->getId());
                $attributes['description'] = (string)get_post_field('post_excerpt', (int)$owner->getId());
            }
            $event
                ->setType('component')
                ->setEntityType('component')
                ->setTitle($owner->getTitle())
                ->setAttributes($attributes);
            $event->stopPropagation();
        }
    }
}