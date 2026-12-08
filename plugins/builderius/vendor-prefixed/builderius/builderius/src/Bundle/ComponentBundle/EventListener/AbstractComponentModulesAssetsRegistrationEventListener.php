<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Twig\ComponentExtension;
use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Model\ModuleAssetWithConditionInterface;
use Builderius\Bundle\ModuleBundle\Model\ModuleConfigVersionsRelatedAssetInterface;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\ScriptInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\StyleInterface;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Exception;

abstract class AbstractComponentModulesAssetsRegistrationEventListener extends ConditionAwareEventListener
{
    protected BuilderiusModulesProviderInterface $modulesProvider;
    protected TemplateDataVarsExtension $twigExtension;
    protected ExpressionLanguage $expressionLanguage;
    protected ?array $configVersion = null;
    protected ComponentExtension $twigComponentExtension;

    public function setConfigVersion(?array $configVersion = null): static
    {
        $this->configVersion = $configVersion;

        return $this;
    }

    protected function processSsr(array $assets): array
    {
        $ssrHandles = [];
        $nonSsrHandles = [];
        foreach ($assets as $asset) {
            $src = $asset->getSource();
            $handle = $asset->getHandle();
            if (str_contains($src, 'builderius') && str_contains($src, '-ssr.js')) {
                if (!in_array($handle, $ssrHandles)) {
                    $ssrHandles[] = $handle;
                }
            } elseif (str_contains($src, 'builderius') && !str_contains($src, '-ssr.js')) {
                if (!in_array($handle, $nonSsrHandles)) {
                    $nonSsrHandles[] = $handle;
                }
            }
        }
        foreach ($ssrHandles as $ssrHandle) {
            $changed = str_replace('-ssr', '', $ssrHandle);
            if (in_array($changed, $nonSsrHandles)) {
                foreach ($assets as $k => $asset) {
                    if ($ssrHandle === $asset->getHandle()) {
                        unset($assets[$k]);
                        break;
                    }
                }
            }
        }

        return $assets;
    }

    /**
     * @throws Exception
     */
    protected function processModuleAssets(
        array|string $moduleName,
        string $componentName,
        array $componentProperties,
        string $technologyName,
        array $assets
    ): array
    {
        $configVersions = $this->configVersion !== null ? $this->configVersion : [];
        if (is_string($moduleName)) {
            $module = $this->modulesProvider->getModule($moduleName, $technologyName, false, $configVersions);
            if ($module instanceof AssetAwareInterface && !empty($module->getAssets())) {
                foreach ($module->getAssets() as $asset) {
                    if (!in_array($asset, $assets)) {
                        $assets[] = $asset;
                    }
                }
            }
        } elseif (is_array($moduleName) && isset($moduleName['name']) && isset($moduleName['visibilityCondition'])) {
            $condResult = $this->twigComponentExtension->evaluateVisibilityCondition(
                $componentName,
                json_encode($componentProperties),
                $moduleName['visibilityCondition']
            );
            if (true === $condResult) {
                $module = $this->modulesProvider->getModule($moduleName['name'], $technologyName, false, $configVersions);
                if ($module instanceof AssetAwareInterface && !empty($module->getAssets())) {
                    $moduleAssets = [];
                    foreach ($module->getAssets() as $asset) {
                        if ($asset instanceof ModuleAssetWithConditionInterface) {
                            $moduleAssets = $this->processModuleAssetWithCondition($asset, $moduleName, $moduleAssets);
                        } else {
                            if (!in_array($asset, $moduleAssets)) {
                                $moduleAssets[] = $asset;
                            }
                        }
                    }
                    if (null !== $this->configVersion) {
                        $moduleAssets = $this->processVersionRelatedModuleAssets($moduleAssets, $this->configVersion);
                    }
                    foreach ($moduleAssets as $moduleAsset) {
                        if (!in_array($moduleAsset, $assets)) {
                            $assets[] = $moduleAsset;
                        }
                    }
                }
            }
        }

        return $assets;
    }

    /**
     * @param ModuleAssetWithConditionInterface $asset
     * @param array $moduleName
     * @param AssetInterface[] $assets
     * @return AssetInterface[]
     */
    protected function processModuleAssetWithCondition(ModuleAssetWithConditionInterface $asset, array $moduleName, array $assets): array
    {
        $context = $moduleName['assetConditionContext'] ?? [];
        if (empty($context) && $asset->loadIfEmptyContext()) {
            if (!in_array($asset, $assets)) {
                $assets[] = $asset;
            }
        } else {
            try {
                $result = $this->expressionLanguage->evaluate($asset->getConditionExpression(), $context);
                if (true === $result) {
                    if (!in_array($asset, $assets)) {
                        $assets[] = $asset;
                    }
                }
            } catch (Exception) {
                return $assets;
            }
        }

        return $assets;
    }

    /**
     * @param AssetInterface[] $assets
     * @param array $version
     * @return AssetInterface[]
     */
    protected function processVersionRelatedModuleAssets(array $assets, array $version): array
    {
        $filteredAssets = [];
        $scripts = [];
        $styles = [];
        foreach ($assets as $asset) {
            if ($asset instanceof ScriptInterface) {
                if (!isset($scripts[$asset->getHandle()])) {
                    $scripts[$asset->getHandle()] = [];
                }
                $scripts[$asset->getHandle()][] = $asset;
            }
            if ($asset instanceof StyleInterface) {
                if (!isset($styles[$asset->getHandle()])) {
                    $styles[$asset->getHandle()] = [];
                }
                $styles[$asset->getHandle()][] = $asset;
            }
        }
        foreach ($scripts as &$sameHandleAssets) {
            usort(
                $sameHandleAssets,
                function ($a, $b) {
                    if ($a instanceof ModuleConfigVersionsRelatedAssetInterface && !$b instanceof ModuleConfigVersionsRelatedAssetInterface) {
                        return -1;
                    } elseif (!$a instanceof ModuleConfigVersionsRelatedAssetInterface && $b instanceof ModuleConfigVersionsRelatedAssetInterface) {
                        return 1;
                    }

                    return 0;
                });
        }
        foreach ($styles as &$sameHandleAssets) {
            usort(
                $sameHandleAssets,
                function ($a, $b) {
                    if ($a instanceof ModuleConfigVersionsRelatedAssetInterface && !$b instanceof ModuleConfigVersionsRelatedAssetInterface) {
                        return -1;
                    } elseif (!$a instanceof ModuleConfigVersionsRelatedAssetInterface && $b instanceof ModuleConfigVersionsRelatedAssetInterface) {
                        return 1;
                    }

                    return 0;
                });
        }
        foreach ($scripts as $sameHandleScripts) {
            foreach ($sameHandleScripts as $script) {
                $found = false;
                if ($script instanceof ModuleConfigVersionsRelatedAssetInterface) {
                    $aConfVersion = $script->getConfigVersions();
                    foreach ($version as $plugin => $pluginVersion) {
                        if (isset($aConfVersion[$plugin]) && version_compare($pluginVersion, $aConfVersion[$plugin]) < 1) {
                            $filteredAssets[] = $script;
                            $found = true;
                            break;
                        }
                    }
                }
                if (true === $found) {
                    break;
                }
                if (!$script instanceof ModuleConfigVersionsRelatedAssetInterface) {
                    $filteredAssets[] = $script;
                }
            }
        }
        foreach ($styles as $sameHandleStyles) {
            foreach ($sameHandleStyles as $style) {
                $found = false;
                if ($style instanceof ModuleConfigVersionsRelatedAssetInterface) {
                    $aConfVersion = $style->getConfigVersions();
                    foreach ($version as $plugin => $pluginVersion) {
                        if (isset($aConfVersion[$plugin]) && version_compare($pluginVersion, $aConfVersion[$plugin]) < 1) {
                            $filteredAssets[] = $style;
                            $found = true;
                            break;
                        }
                    }
                }
                if (true === $found) {
                    break;
                }
                if (!$style instanceof ModuleConfigVersionsRelatedAssetInterface) {
                    $filteredAssets[] = $style;
                }
            }
        }

        return $filteredAssets;
    }
}