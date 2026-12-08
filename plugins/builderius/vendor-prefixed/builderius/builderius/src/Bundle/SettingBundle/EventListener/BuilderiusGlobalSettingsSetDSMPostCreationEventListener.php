<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Event\BuilderiusDSMPostCreationEvent;
use Builderius\Bundle\SettingBundle\Model\BuilderiusGlobalSettingsSetInterface;

class BuilderiusGlobalSettingsSetDSMPostCreationEventListener
{
    /**
     * @noinspection PhpUnused
     */
    public function onDSMPostCreation(BuilderiusDSMPostCreationEvent $event): void
    {
        $owner = $event->getVcsOwner();
        if ($owner instanceof BuilderiusGlobalSettingsSetInterface) {
            $event
                ->setType('global_settings_set')
                ->setEntityType('global_settings_set')
                ->setTitle(
                    explode(
                        '(technology',
                        str_replace('Global settings ', '', $owner->getTitle())
                    )[0]);
            $event->stopPropagation();
        }
    }
}