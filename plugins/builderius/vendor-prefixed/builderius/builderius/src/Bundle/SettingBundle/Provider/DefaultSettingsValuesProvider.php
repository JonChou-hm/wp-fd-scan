<?php


namespace Builderius\Bundle\SettingBundle\Provider;


use Builderius\Bundle\SettingBundle\Converter\Facade\ToArray\BuilderiusSettingFacadeToArrayConverter;
use Builderius\Bundle\SettingBundle\Converter\Setting\ToArray\BuilderiusSettingToArrayConverterInterface;
use Builderius\Bundle\SettingBundle\Event\SettingContainingEvent;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class DefaultSettingsValuesProvider
{
    public function __construct(
        private BuilderiusSettingsRegistryInterface $settingsRegistry,
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusSettingToArrayConverterInterface $settingConverter,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function getDefaultValues(string $formName, string $templateTechnology): array
    {
        $defaultValues = $this->cache->get(sprintf('%s_%s_settings_default_values', $formName, $templateTechnology));
        if (false === $defaultValues) {
            $defaultValues = [];
            $settingsList = [];
            foreach ($this->settingsRegistry->getSettings($templateTechnology) as $setting) {
                foreach ($setting->getPaths() as $path) {
                    $event = new SettingContainingEvent($setting);
                    $this->eventDispatcher->dispatch($event, sprintf('builderius_setting_convert_%s', $setting->getName()));
                    $settingsList[$path->getForm()->getName()][$path->getTab()->getName()][$path->getCategory()->getName()][] =
                        $this->settingConverter->convert($event->getSetting(), $formName, $templateTechnology);
                }
                foreach ($setting->getFacades() as $facade) {
                    foreach ($facade->getPaths() as $path) {
                        $settingsList[$path->getForm()->getName()][$path->getTab()->getName()][$path->getCategory()->getName()][] =
                            BuilderiusSettingFacadeToArrayConverter::convert($facade);
                    }
                }
            }
            if (isset($settingsList['template']) && is_array($settingsList['template'])) {
                foreach ($settingsList['template'] as $settingsByCategories) {
                    foreach ($settingsByCategories as $settings) {
                        foreach ($settings as $settingConfig) {
                            if (isset($settingConfig['name']) && is_array($settingConfig['value']) && !empty($settingConfig['value'])) {
                                $defaultValues[] = [
                                    'name' => $settingConfig['name'],
                                    'value' => $settingConfig['value']
                                ];
                            }
                        }
                    }
                }
            }
            $this->cache->set(sprintf('%s_%s_settings_default_values', $formName, $templateTechnology), $defaultValues);
        }

        return $defaultValues;
    }
}