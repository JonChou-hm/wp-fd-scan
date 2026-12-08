<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Generator\FinalSettingValue\FinalSettingValueGeneratorInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;

class BuilderiusTemplateModulesWithAssetsContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    const CONTENT_TYPE = 'modulesWithAssets';
    const CONTENT_EXTRA_TYPE = 'modulesWithAssetsContextPart';

    public function __construct(
        private BuilderiusModulesProviderInterface $modulesProvider,
        private BuilderiusSettingValueFactoryInterface $settingValueFactory,
        private FinalSettingValueGeneratorInterface $finalSettingValueGenerator
    ) {
    }

    public function getContentType(): string
    {
        return static::CONTENT_TYPE;
    }

    protected function checkAssets(AssetAwareInterface $module): bool
    {
        return !empty($module->getAssets());
    }

    public function getContent(string $technology, array $contentConfig): array
    {
        if (!in_array($technology, $this->technologies)) {
            return [];
        }
        $modulesWithAssets = [];
        if (isset($contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
            foreach ($contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $moduleConfig) {
                if (isset($moduleConfig['name'])) {
                    $module = $this->modulesProvider->getModule($moduleConfig['name'], $technology);
                    if ($module instanceof AssetAwareInterface && $this->checkAssets($module)) {
                        $data = ['name' => $module->getName()];
                        $moduleAssetConditionContext = [
                            'id' => $moduleConfig['id']
                        ];
                        foreach ($moduleConfig['settings'] as $settingData) {
                            $setting = $module->getSetting($settingData['name']);
                            if ($setting) {
                                $setting->resetValues();
                                if ($settingData['name'] === 'visibilityCondition') {
                                    $settingValue = $this->settingValueFactory->create([
                                        BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                                        BuilderiusSettingValue::VALUE_FIELD => $settingData['value']
                                    ]);
                                    $setting->addValue($settingValue);
                                    $settingValues = $setting->getValues();
                                    $settingValue = reset($settingValues);
                                    $valueExpressions = $setting->getValueExpressions();
                                    $valueExpression = reset($valueExpressions);
                                    $data['visibilityCondition'] = $this->finalSettingValueGenerator->generateFinalSettingValue(
                                        $settingValue,
                                        $valueExpression,
                                        $setting->getValueSchema()
                                    );
                                } elseif ($setting->getContentType() === static::CONTENT_EXTRA_TYPE || $setting->getContentType() === 'html') {
                                    if ($module->getName() === 'Collection' && $settingData['name'] === 'htmlAttribute') {
                                        foreach ($settingData['value'] as $item) {
                                            if ($item['name'] === 'data-b-interactive') {
                                                $moduleAssetConditionContext['interactiveMode'] = true;
                                            }
                                        }
                                    }

                                    $settingValue = $this->settingValueFactory->create([
                                        BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                                        BuilderiusSettingValue::VALUE_FIELD => $settingData['value']
                                    ]);
                                    $setting->addValue($settingValue);
                                    $settingValues = $setting->getValues();
                                    $settingValue = reset($settingValues);
                                    $valueExpressions = $setting->getValueExpressions();
                                    if (!empty($valueExpressions)) {
                                        foreach ($valueExpressions as $valueExpression) {
                                            $moduleAssetConditionContext[$valueExpression->getName() ?? $setting->getName()] =
                                                $this->finalSettingValueGenerator->generateFinalSettingValue(
                                                    $settingValue,
                                                    $valueExpression,
                                                    $setting->getValueSchema()
                                                );
                                        }
                                    } else {
                                        $moduleAssetConditionContext[$setting->getName()] = $settingValue->getValue();
                                    }
                                }
                                $setting->resetValues();
                            }
                        }
                        if (!isset($data['visibilityCondition'])) {
                            $data['visibilityCondition'] = 'true==true';
                        }
                        if ($module->getName() === 'Collection' && !isset($moduleAssetConditionContext['interactiveMode'])) {
                            $moduleAssetConditionContext['interactiveMode'] = false;
                        }
                        $data['assetConditionContext'] = $moduleAssetConditionContext;

                        if (!in_array($data, $modulesWithAssets)) {
                            $modulesWithAssets[] = $data;
                        }
                    }
                }
            }
        }

        return $modulesWithAssets;
    }
}