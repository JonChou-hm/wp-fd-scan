<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Generator\FinalSettingValue\FinalSettingValueGeneratorInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;

class BuilderiusTemplateComponentsContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    const CONTENT_TYPE = 'components';

    public function __construct(
        private BuilderiusModulesProviderInterface $modulesProvider,
        private BuilderiusSettingValueFactoryInterface $settingValueFactory,
        private FinalSettingValueGeneratorInterface $finalSettingValueGenerator
    ) {
    }

    public function getContentType(): string
    {
        return self::CONTENT_TYPE;
    }

    public function getContent(string $technology, array $contentConfig): array
    {
        $components = [];
        if (!in_array($technology, $this->technologies)) {
            return $components;
        }
        if (isset($contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
            $modules = (array)$contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY];
            $indexes = isset($contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_INDEXES_KEY])
                ? (array)$contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_INDEXES_KEY]
                : [];
            $orderedModules = $this->getModulesInDomOrder($modules, $indexes);

            foreach ($orderedModules as $moduleConfig) {
                if (isset($moduleConfig['name'])) {
                    $module = $this->modulesProvider->getModule($moduleConfig['name'], $technology);
                    if ($moduleConfig['name'] === 'Component') {
                        $data = [];
                        $parentVisibilityCondition = null;
                        if (!empty($moduleConfig['parent'])) {
                            $parentVisibilityCondition = $this->getParentVisibilityCondition(
                                $contentConfig,
                                $moduleConfig['parent']
                            );
                        }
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
                                    $setting->resetValues();
                                } elseif ($settingData['name'] === 'componentName') {
                                    $data['name'] = $settingData['value'];
                                }  elseif ($settingData['name'] === 'componentProperties') {
                                    $data['properties'] = $settingData['value'];
                                }
                                $setting->resetValues();
                            }
                        }
                        if (!isset($data['visibilityCondition']) && empty($parentVisibilityCondition)) {
                            $data['visibilityCondition'] = 'true==true';
                        }
                        if (!empty($parentVisibilityCondition)) {
                            if (isset($data['visibilityCondition'])) {
                                $data['visibilityCondition'] = sprintf(
                                    '(%s) && (%s)',
                                    $parentVisibilityCondition,
                                    $data['visibilityCondition']
                                );
                            } else {
                                $data['visibilityCondition'] = $parentVisibilityCondition;
                            }
                        }

                        if (!in_array($data, $components)) {
                            $components[] = $data;
                        }
                    }
                }
            }
        }

        return $components;
    }

    /**
     * Walk the module tree using indexes to return modules in DOM order.
     */
    private function getModulesInDomOrder(array $modules, array $indexes, string $parentId = 'root'): array
    {
        $result = [];
        $childIds = isset($indexes[$parentId]) ? (array)$indexes[$parentId] : [];
        foreach ($childIds as $moduleId) {
            if (isset($modules[$moduleId])) {
                $result[] = $modules[$moduleId];
            }
            $result = array_merge($result, $this->getModulesInDomOrder($modules, $indexes, $moduleId));
        }

        return $result;
    }

    private function getParentVisibilityCondition(array $contentConfig, string $moduleId, string $technology = 'html'): ?string
    {
        $visibilityCondition = null;
        $parentVisibilityCondition = null;
        if (
            isset($contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$moduleId])
        ) {
            $moduleConfig = $contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY][$moduleId];
            $module = $this->modulesProvider->getModule($moduleConfig['name'] ?? 'HtmlElement', $technology);
            foreach ($moduleConfig['settings'] as $settingData) {
                if ($settingData['name'] === 'visibilityCondition') {
                    if ($module) {
                        $setting = $module->getSetting('visibilityCondition');
                        if ($setting) {
                            $setting->resetValues();
                            $settingValue = $this->settingValueFactory->create([
                                BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                                BuilderiusSettingValue::VALUE_FIELD => $settingData['value']
                            ]);
                            $setting->addValue($settingValue);
                            $settingValues = $setting->getValues();
                            $settingValue = reset($settingValues);
                            $valueExpressions = $setting->getValueExpressions();
                            $valueExpression = reset($valueExpressions);
                            $visibilityCondition = $this->finalSettingValueGenerator->generateFinalSettingValue(
                                $settingValue,
                                $valueExpression,
                                $setting->getValueSchema()
                            );
                            $setting->resetValues();
                        }
                    }
                    break;
                }
            }
            if (!empty($moduleConfig['parent'])) {
                $parentVisibilityCondition = $this->getParentVisibilityCondition(
                    $contentConfig,
                    $moduleConfig['parent'],
                    $technology
                );
            }
        }
        if (!empty($visibilityCondition) && !empty($parentVisibilityCondition)) {
            if ($visibilityCondition !== $parentVisibilityCondition) {
                return sprintf('(%s) && (%s)', $parentVisibilityCondition, $visibilityCondition);
            } else {
                return $visibilityCondition;
            }
        } elseif (empty($visibilityCondition)) {
            return $parentVisibilityCondition;
        } else {
            return $visibilityCondition;
        }
    }
}