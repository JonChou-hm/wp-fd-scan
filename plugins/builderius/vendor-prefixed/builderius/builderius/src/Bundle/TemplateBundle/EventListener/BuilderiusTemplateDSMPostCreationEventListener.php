<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Event\BuilderiusDSMPostCreationEvent;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;

class BuilderiusTemplateDSMPostCreationEventListener
{
    public function onDSMPostCreation(BuilderiusDSMPostCreationEvent $event): void
    {
        $owner = $event->getVcsOwner();
        if ($owner instanceof BuilderiusTemplateInterface) {
            $entityType = in_array($owner->getType(), ['regular', 'hook']) ? 'template': $owner->getEntityType();
            $event
                ->setType($owner->getType())
                ->setEntityType($entityType)
                ->setTitle($owner->getTitle());
            if ($owner->getType() === 'hook') {
                $event->setAttributes(
                    [
                        BuilderiusTemplate::SORT_ORDER_FIELD => $owner->getSortOrder(),
                        BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD => $owner->getApplyRulesConfig(),
                        BuilderiusTemplate::HOOK_FIELD => $owner->getHook(),
                        BuilderiusTemplate::HOOK_TYPE_FIELD => $owner->getHookType(),
                        BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD => $owner->getHookAcceptedArgs(),
                        BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD => $owner->isClearExistingHooks(),
                    ]
                );
            } else {
                $event->setAttributes(
                    [
                        BuilderiusTemplate::SORT_ORDER_FIELD => $owner->getSortOrder(),
                        BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD => $owner->getApplyRulesConfig(),
                    ]
                );
            }
            $event->stopPropagation();
        }
    }
}