<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Twig\ComponentExtension;
use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Model\ModuleInlineAssetWithConditionInterface;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\InlineAssetAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\ConditionAwareEventListener;
use Builderius\Symfony\Component\Templating\EngineInterface;
use Exception;

abstract class AbstractComponentModulesInlineAssetsRegistrationEventListener extends ConditionAwareEventListener
{
    protected BuilderiusModulesProviderInterface $modulesProvider;
    protected TemplateDataVarsExtension $twigExtension;
    protected ExpressionLanguage $expressionLanguage;
    protected EngineInterface $templatingEngine;
    protected ComponentExtension $twigComponentExtension;
    protected ?array $configVersion = null;

    public function setConfigVersion(?array $configVersion = null): static
    {
        $this->configVersion = $configVersion;

        return $this;
    }

    /**
     * @throws Exception
     */
    protected function processModuleAssets(
        array|string $moduleName,
        string $componentName,
        array $componentProperties,
        string $technologyName,
        string $assetType,
        array $assets
    ): array
    {
        $configVersions = $this->configVersion !== null ? $this->configVersion : [];
        if (is_string($moduleName)) {
            $module = $this->modulesProvider->getModule($moduleName, $technologyName, false, $configVersions);
            if ($module instanceof InlineAssetAwareInterface && !empty($module->getInlineAssets())) {
                foreach ($module->getInlineAssets() as $asset) {
                    if ($assetType === $asset->getType() && !in_array($asset, $assets)) {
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
                if ($module instanceof InlineAssetAwareInterface && !empty($module->getInlineAssets())) {
                    $moduleAssets = [];
                    foreach ($module->getInlineAssets() as $asset) {
                        if ($assetType === $asset->getType()) {
                            if ($asset instanceof ModuleInlineAssetWithConditionInterface) {
                                $moduleAssets = $this->processModuleAssetWithCondition(
                                    clone($asset),
                                    $moduleName,
                                    $moduleAssets
                                );
                            } else {
                                if (!in_array($asset, $moduleAssets)) {
                                    $moduleAssets[] = $asset;
                                }
                            }
                        }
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
     * @param ModuleInlineAssetWithConditionInterface $asset
     * @param array $moduleName
     * @param AssetInterface[] $assets
     * @return AssetInterface[]
     */
    protected function processModuleAssetWithCondition(
        ModuleInlineAssetWithConditionInterface $asset,
        array $moduleName,
        array $assets
    ): array
    {
        $context = $moduleName['assetConditionContext'] ?? [];
        if (empty($context) && $asset->loadIfEmptyContext()) {
            $content = $this->templatingEngine->render(
                $asset->getContentTemplate(),
                $this->preprocessContext($context)
            );
            $asset->setContent($content);
            if (!in_array($asset, $assets)) {
                $assets[] = $asset;
            }
        } else {
            try {
                $result = $this->expressionLanguage->evaluate($asset->getConditionExpression(), $context);
                if (true === $result) {
                    $content = $this->templatingEngine->render(
                        $asset->getContentTemplate(),
                        $this->preprocessContext($context)
                    );
                    $asset->setContent($content);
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

    private function preprocessContext(array $context): array
    {
        if (isset($context['htmlAttribute'])) {
            $htmlAttribute = [];
            foreach ($context['htmlAttribute'] as $v) {
                $htmlAttribute[str_replace('-', '_', $v['name'])] = $v['value'];
            }
            $context['htmlAttribute'] = $htmlAttribute;
        }

        return $context;
    }
}