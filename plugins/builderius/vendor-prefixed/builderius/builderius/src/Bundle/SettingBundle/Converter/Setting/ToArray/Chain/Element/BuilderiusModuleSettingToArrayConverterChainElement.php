<?php

namespace Builderius\Bundle\SettingBundle\Converter\Setting\ToArray\Chain\Element;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusModuleSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

class BuilderiusModuleSettingToArrayConverterChainElement extends BuilderiusNonModuleSettingToArrayConverterChainElement
{
    private BuilderiusModulesProviderInterface $modulesProvider;

    public function setModulesProvider(BuilderiusModulesProviderInterface $modulesProvider): static
    {
        $this->modulesProvider = $modulesProvider;

        return $this;
    }

    public function isApplicable(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): bool
    {
        return $setting instanceof BuilderiusModuleSettingInterface;
    }

    /**
     * @param BuilderiusSettingInterface $setting
     * @param string $formName
     * @param string $templateTechnology
     * @return array
     */
    public function convertSetting(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): array
    {
        $data = parent::convertSetting($setting);
        if ($setting instanceof BuilderiusModuleSettingInterface) {
            $allModules = [];
            $modules = $this->modulesProvider->getModules($templateTechnology, false);
            if ($setting->isAppliedToAllModules()) {
                $allModules = array_keys($modules);
                if (!empty($setting->getExcludedFromModules())) {
                    foreach ($setting->getExcludedFromModules() as $exclModule) {
                        if (($key = array_search($exclModule, $allModules)) !== false) {
                            unset($allModules[$key]);
                        }
                    }
                }
            } elseif (!empty($setting->getAppliedToModules())) {
                $allModules = $setting->getAppliedToModules();
            }
            foreach ($allModules as $moduleName) {
                if (!isset($modules[$moduleName])) {
                    if (($key = array_search($moduleName, $allModules)) !== false) {
                        unset($allModules[$key]);
                    }
                } else {
                    $module = $modules[$moduleName];
                    if ($setting instanceof BuilderiusSettingCssAwareInterface && $module->isAllCssSettingsExcluded()) {
                        if (($key = array_search($module->getName(), $allModules)) !== false) {
                            unset($allModules[$key]);
                        }
                    }
                    if (in_array($setting->getName(), $module->getExcludedSettings())) {
                        if (($key = array_search($module->getName(), $allModules)) !== false) {
                            unset($allModules[$key]);
                        }
                    }
                }
            }
            $data['applyTo'] = count($allModules) === count($modules) ? [] : array_values($allModules);
        }

        return $data;
    }
}
