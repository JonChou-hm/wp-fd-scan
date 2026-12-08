<?php

namespace Builderius\Bundle\ModuleBundle\Provider;

use Builderius\Bundle\ModuleBundle\Checker\BuilderiusModuleCheckerInterface;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusModuleSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionInterface;

class BuilderiusRegularModulesProvider implements BuilderiusModulesProviderInterface
{
    private array $modulesByTechs = [];

    public function __construct(
        private BuilderiusModuleCheckerInterface $checker,
        private BuilderiusSettingsRegistryInterface $settingsRegistry,
        private BuilderiusRuntimeObjectCache $cache,
        private ConditionInterface $isBuilderModeCondition
    ) {
    }

    public function addModule(BuilderiusModuleInterface $module): static
    {
        if ($this->isBuilderModeCondition->evaluate()) {
            if ($this->checker->check($module)) {
                $this->preprocessModule($module);
            }
        } else {
            $this->preprocessModule($module);
        }

        return $this;
    }

    private function preprocessModule(BuilderiusModuleInterface $module): void
    {
        foreach ($module->getTechnologies() as $technology) {
            if (!isset($this->modulesByTechs[$technology])) {
                $this->modulesByTechs[$technology] = [];
            }
            if (!in_array($module, $this->modulesByTechs[$technology])) {
                $this->modulesByTechs[$technology][$module->getName()] = $module;
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function getModules(string $technology, bool $withSettings = true, array $configVersions = []): array
    {
        $cacheKey = sprintf(
            'builderius_%s_regular_modules_%s_%s',
            $technology,
            $withSettings,
            json_encode($configVersions)
        );
        $modules = $this->cache->get($cacheKey);
        if (false === $modules) {
            if ($technology === 'all') {
                $technology = 'html';
            }
            if (!isset($this->modulesByTechs[$technology])) {
                return [];
            }
            if (true === $withSettings) {
                $settings = $this->settingsRegistry->getSettings($technology);
                /** @var BuilderiusModuleInterface $module */
                foreach ($this->modulesByTechs[$technology] as $name => $module) {
                    /** @var BuilderiusSettingInterface|BuilderiusModuleSettingInterface $setting */
                    foreach ($settings as $setting) {
                        if ($setting instanceof BuilderiusModuleSettingInterface) {
                            if ($setting instanceof BuilderiusSettingCssAwareInterface && $module->isAllCssSettingsExcluded()) {
                                continue;
                            } elseif (in_array($setting->getName(), $module->getExcludedSettings())) {
                                continue;
                            } else {
                                if (
                                    (in_array($technology, $setting->getTechnologies())) &&
                                    (($setting->isAppliedToAllModules()
                                            && !in_array($name, $setting->getExcludedFromModules()))
                                        || in_array($name, $setting->getAppliedToModules()))
                                ) {
                                    $module->addSetting($setting);
                                }
                            }
                        }
                    }
                }
            }

            $modules = $this->modulesByTechs[$technology];
            $filteredModules = [];
            foreach ($modules as $name => $module) {
                $aConfVersion = $module->getConfigVersions();
                if ((empty($aConfVersion) && empty($configVersions)) || (empty($aConfVersion) && !empty($configVersions))) {
                    $filteredModules[$name] = $module;
                } else {
                    foreach ($configVersions as $plugin => $pluginVersion) {
                        if (isset($aConfVersion[$plugin]) && version_compare($pluginVersion, $aConfVersion[$plugin]) < 1) {
                            $filteredModules[$name] = $module;
                        }
                    }
                }
            }
            $modules = $filteredModules;
            $this->cache->set($cacheKey, $modules);
        }

        return $modules;
    }

    public function getModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): ?BuilderiusModuleInterface
    {
        if ($this->hasModule($name, $technology, $withSettings, $configVersions)) {
            return $this->getModules($technology, $withSettings, $configVersions)[$name];
        }

        return null;
    }

    public function hasModule(
        string $name,
        string $technology,
        bool $withSettings = true,
        array $configVersions = []
    ): bool
    {
        return array_key_exists($name, $this->getModules($technology, $withSettings, $configVersions));
    }
}
