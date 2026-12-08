<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\ImportExportBundle\Event\ConfigExportEvent;
use Builderius\Bundle\ImportExportBundle\Event\ConfigImportEvent;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Model\BuilderiusGlobalSettingsSet;
use Exception;

class BuilderiusConfigBeforeImportEventListener
{
    public function __construct(
        private BuilderiusGlobalSettingsSetFromPostFactory $gssFromPostFactory
    ) {
    }

    /**
     * @noinspection PhpUnused
     * @throws Exception
     */
    public function onConfigImport(ConfigImportEvent $event): void
    {
        $config = $event->getConfig();
        if (isset($config[ConfigExportEvent::OWNER_TYPE]) && $config[ConfigExportEvent::OWNER_TYPE] === 'global_settings_set') {
            $importEntityPost = $event->getImportEntityPost();
            /** @var BuilderiusGlobalSettingsSet $gss */
            $gss = $this->gssFromPostFactory->createGlobalSettingsSet($importEntityPost);
            if ($gss->getTechnology() !== $config['template']['technology']) {
                throw new Exception('Config technology is not same as technology of import entity');
            }
            unset($config[ConfigExportEvent::OWNER_TYPE]);
            $event->setConfig($config);
        }
    }
}