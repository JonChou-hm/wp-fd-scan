<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\ImportExportBundle\Event\ConfigExportEvent;
use Builderius\Bundle\ImportExportBundle\Event\ConfigImportEvent;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;

class BuilderiusConfigBeforeImportEventListener
{
    public function __construct(
        private BuilderiusTemplateFromPostFactory $templateFromPostFactory
    ) {
    }

    /**
     * @throws \Exception
     */
    public function onConfigImport(ConfigImportEvent $event): void
    {
        $config = $event->getConfig();
        if (isset($config[ConfigExportEvent::OWNER_TYPE]) && $config[ConfigExportEvent::OWNER_TYPE] === 'template') {
            $importEntityPost = $event->getImportEntityPost();
            $template = $this->templateFromPostFactory->createTemplate($importEntityPost);
            if ($template->getTechnology() !== $config['template']['technology']) {
                throw new \Exception('Config technology is not same as technology of import entity');
            }
            unset($config[ConfigExportEvent::OWNER_TYPE]);
            $event->setConfig($config);
        }
    }
}