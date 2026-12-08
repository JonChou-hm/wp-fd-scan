<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v0_11_9;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusModule;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionOrderedConverterInterface;

class BuilderiusTemplateConfigModulesConverter implements BuilderiusTemplateConfigVersionConverterInterface,
    BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    public function __construct(
        private BuilderiusSettingsRegistryInterface $settingsRegistry
    ) {
    }

    public function getVersion(): ?string
    {
        return '0.11.9';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function convert(array $config, ?string $ownerPostType = null): array
    {
        if (isset($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])
            && is_array($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
            foreach ($config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $moduleId => $moduleConfig) {
                if (isset($moduleConfig['name'])) {
                    if ($moduleConfig['name'] === 'Source') {
                        $found = false;
                        if (isset($moduleConfig[BuilderiusModule::SETTINGS_FIELD])) {
                            foreach ($moduleConfig[BuilderiusModule::SETTINGS_FIELD] as $index => $settingConfig) {
                                $setting = $this->settingsRegistry->getSetting('html', $settingConfig['name']);
                                if ($setting instanceof BuilderiusSettingCssAwareInterface) {
                                    unset($moduleConfig[BuilderiusModule::SETTINGS_FIELD][$index]);
                                    $found = true;
                                }
                            }
                        }
                        if ($found === true) {
                            $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$moduleId][BuilderiusModule::SETTINGS_FIELD] = array_values($moduleConfig[BuilderiusModule::SETTINGS_FIELD]);
                        }
                    }
                }
            }
        }

        return $config;
    }
}