<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v1_1_2;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusModule;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionOrderedConverterInterface;

class BuilderiusComponentReferencesConverter implements BuilderiusTemplateConfigVersionConverterInterface,
    BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    public function getVersion(): ?string
    {
        return '1.1.2';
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
                // Check if this is a Component module
                if (isset($moduleConfig['name']) && $moduleConfig['name'] === 'Component' 
                    && isset($moduleConfig[BuilderiusModule::SETTINGS_FIELD])) {
                    foreach ($moduleConfig[BuilderiusModule::SETTINGS_FIELD] as $index => $settingConfig) {
                        if (isset($settingConfig['name']) && $settingConfig['name'] === 'componentName' 
                            && isset($settingConfig['value'])) {
                            // Convert hyphens to underscores in component names
                            $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$moduleId][BuilderiusModule::SETTINGS_FIELD][$index]['value'] = 
                                str_replace('-', '_', $settingConfig['value']);
                        }
                    }
                }
            }
        }

        return $config;
    }
}