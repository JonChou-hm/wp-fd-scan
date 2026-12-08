<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v1_0_5;

use Builderius\Bundle\ModuleBundle\Model\BuilderiusModule;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionOrderedConverterInterface;

class BuilderiusTemplateConfigModulesConverter implements BuilderiusTemplateConfigVersionConverterInterface,
    BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    public function getVersion(): ?string
    {
        return '1.0.5';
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
                if (isset($moduleConfig[BuilderiusModule::SETTINGS_FIELD])) {
                    foreach ($moduleConfig[BuilderiusModule::SETTINGS_FIELD] as $index => $settingConfig) {
                        /*
                         * Take off the old single-key wrapper, if it is still on.
                         *
                         * Settings used to be stored as a record keyed `a1` —
                         * `{"a1": false}` for a checkbox, `{"a1": "a"}` for a tag.
                         * v0_92_0 unwraps them, but only for configs stamped at or
                         * below 0.92.0: `filterConverters()` runs a converter only
                         * when its own version is >= the config's. So a config
                         * stamped anywhere between 0.92.0 and here was never
                         * unwrapped by anything, and never would be — each later
                         * stamp puts it further out of reach.
                         *
                         * Found on a 1.4.x install on 2026-10-08: 6,188 values
                         * still wrapped, 1,014 of them `isLinkWrapper`. A boolean
                         * schema refuses an array, so the value checker threw and
                         * took the whole entity's markup with it; the builder reads
                         * the same setting bare, where `{"a1": false}` is an object
                         * and therefore truthy, so a link wrapper switched OFF
                         * behaved as on.
                         *
                         * The rule is v0_92_0's own and nothing wider: ONE key,
                         * named a1 or i1. A record list is a LIST whose records
                         * carry several keys, so data variables, fonts, scripts and
                         * html attributes are a different shape and are untouched.
                         */
                        $unwrapped = self::unwrapLegacyValue($settingConfig['value'] ?? null);
                        if ($unwrapped !== ($settingConfig['value'] ?? null)) {
                            $settingConfig['value'] = $unwrapped;
                            $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$moduleId][BuilderiusModule::SETTINGS_FIELD][$index]['value'] = $unwrapped;
                        }
                        if ($settingConfig['name'] === 'css') {
                            $value = $settingConfig['value'];
                            $value = str_replace('%root%', '%local%', $value);
                            $value = str_replace('%#root%', '%#local%', $value);
                            $config[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$moduleId][BuilderiusModule::SETTINGS_FIELD][$index]['value'] = $value;
                        }
                    }
                }
            }
        }

        return $config;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private static function unwrapLegacyValue($value)
    {
        if (!is_array($value) || 1 !== count($value)) {
            return $value;
        }
        foreach (['a1', 'i1'] as $wrapperKey) {
            if (array_key_exists($wrapperKey, $value)) {
                return $value[$wrapperKey];
            }
        }

        return $value;
    }
}
