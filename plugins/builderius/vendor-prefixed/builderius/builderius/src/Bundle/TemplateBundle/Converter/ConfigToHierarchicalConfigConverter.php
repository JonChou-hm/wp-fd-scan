<?php

namespace Builderius\Bundle\TemplateBundle\Converter;

class ConfigToHierarchicalConfigConverter
{
    const CONFIG_MODULES_KEY = 'modules';
    const CONFIG_INDEXES_KEY = 'indexes';

    public static function convert(array $config): array
    {
        $modules = isset($config[self::CONFIG_MODULES_KEY]) ? (array)$config[self::CONFIG_MODULES_KEY] : [];
        $indexes = isset($config[self::CONFIG_INDEXES_KEY]) ? (array)$config[self::CONFIG_INDEXES_KEY] : [];
        $indexesOfLevel = isset($indexes['root']) ? (array)$indexes['root'] : [];
        
        return self::getHierarchicalConfig(
            $modules,
            $indexes,
            $indexesOfLevel
        );
    }

    private static function getHierarchicalConfig(
        array $modules,
        array $indexes,
        array $indexesOfLevel
    ): array
    {
        $hierarchicalConfig = [];
        foreach ($indexesOfLevel as $levelElement) {
            if (isset($modules[$levelElement])) {
                $hierarchicalConfig[$levelElement] = $modules[$levelElement];
                if (isset($indexes[$levelElement])) {
                    foreach ($indexes[$levelElement] as $childElement) {
                        // An index may name a module the config no longer holds — a delete
                        // that half-applied, an import from an older version. Without this
                        // guard the child is set to null and the renderer walks into it.
                        if (!isset($modules[$childElement])) {
                            continue;
                        }
                        $hierarchicalConfig[$levelElement]['children'][$childElement] = $modules[$childElement];
                        if (isset($indexes[$childElement])) {
                            $hierarchicalConfig[$levelElement]['children'][$childElement]['children'] =
                                self::getHierarchicalConfig($modules, $indexes, $indexes[$childElement]);
                        }
                    }
                }
            }
        }

        return $hierarchicalConfig;
    }
}
