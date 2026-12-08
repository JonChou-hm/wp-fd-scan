<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\SettingBundle\Model\BuilderiusGlobalSettingsSetInterface;
use Builderius\Bundle\VCSBundle\Event\VCSOwnerTypeResolvingEvent;

class GlobalSettingsSetVCSOwnerGraphQLTypeResolvingEventListener
{
    /**
     * @noinspection PhpUnused
     */
    public function onTypeResolving(VCSOwnerTypeResolvingEvent $event): void
    {
        $value = $event->getInputValue();
        if ($value instanceof BuilderiusGlobalSettingsSetInterface) {
            $event->setTypeName('BuilderiusGlobalSettingsSet');
        }
    }
}