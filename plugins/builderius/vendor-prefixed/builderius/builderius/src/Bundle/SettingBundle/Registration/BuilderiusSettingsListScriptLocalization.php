<?php

namespace Builderius\Bundle\SettingBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\SettingBundle\Converter\Facade\ToArray\BuilderiusSettingFacadeToArrayConverter;
use Builderius\Bundle\SettingBundle\Converter\Setting\ToArray\BuilderiusSettingToArrayConverterInterface;
use Builderius\Bundle\SettingBundle\Event\SettingContainingEvent;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusSettingsListScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'settingsList';

    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusSettingToArrayConverterInterface $settingConverter,
        private BuilderiusSettingsRegistryInterface $settingsRegistry,
        private BuilderiusTemplateProviderInterface $templatesProvider
    ) {
    }

    /**
     * @throws \Exception
     */
    public function getPropertyData(): array
    {
        $data = [];
        $template = $this->templatesProvider->getTemplate();
        if ($template) {
            foreach ($this->settingsRegistry->getSettings($template->getTechnology()) as $setting) {
                $event = new SettingContainingEvent($setting);
                $this->eventDispatcher->dispatch($event, sprintf('builderius_setting_convert_%s', $setting->getName()));
                $converted = $this->settingConverter->convert($event->getSetting());
                unset($converted['name']);
                $data[$setting->getName()] = $converted;
                foreach ($setting->getFacades() as $facade) {
                    $converted = BuilderiusSettingFacadeToArrayConverter::convert($facade);
                    unset($converted['name']);
                    $data[$facade->getName()] = $converted;
                }
            }
        }

        return $data;
    }
}
