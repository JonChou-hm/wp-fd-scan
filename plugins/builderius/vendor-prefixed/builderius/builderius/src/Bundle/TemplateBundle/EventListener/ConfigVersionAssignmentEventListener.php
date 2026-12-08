<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Version\ConfigVersions;

class ConfigVersionAssignmentEventListener
{
    public function __construct(private ConfigVersions $configVersions)
    {
    }

    public function beforeConfigSave(ConfigContainingEvent $event): void
    {
        $config = $event->getConfig();
        $config['version'] = $this->configVersions->current();
        $event->setConfig($config);
    }
}