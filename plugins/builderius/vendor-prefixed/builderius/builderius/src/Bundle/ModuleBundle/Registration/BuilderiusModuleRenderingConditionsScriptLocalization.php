<?php

namespace Builderius\Bundle\ModuleBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\ModuleBundle\RenderingCondition\BuilderiusModuleRenderingCondition;
use Builderius\Bundle\ModuleBundle\RenderingCondition\BuilderiusModuleRenderingConditionInterface;
use Builderius\Bundle\ModuleBundle\RenderingCondition\BuilderiusModuleRenderingConditionsProviderInterface;

class BuilderiusModuleRenderingConditionsScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'moduleRenderingConditions';

    public function __construct(
        private BuilderiusModuleRenderingConditionsProviderInterface $conditionsProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $data = [];
        foreach ($this->conditionsProvider->getRenderingConditions() as $condition) {
            $data[$condition->getCategory()][$condition->getName()] = $this->getConditionConfig($condition);
        }
        
        // Sort conditions within each category alphabetically by label
        foreach ($data as $category => &$conditions) {
            uasort($conditions, function($a, $b) {
                return strcasecmp($a[BuilderiusModuleRenderingCondition::LABEL_FIELD], $b[BuilderiusModuleRenderingCondition::LABEL_FIELD]);
            });
        }
        
        return $data;
    }

    private function getConditionConfig(BuilderiusModuleRenderingConditionInterface $condition): array
    {
        $widgetType = $condition->getWidgetType() ? : 'select';
        
        $config = [
            BuilderiusModuleRenderingCondition::NAME_FIELD => $condition->getName(),
            BuilderiusModuleRenderingCondition::LABEL_FIELD => $condition->getLabel(),
            BuilderiusModuleRenderingCondition::CATEGORY_FIELD => $condition->getCategory(),
            BuilderiusModuleRenderingCondition::SORT_ORDER_FIELD => $condition->getSortOrder(),
            BuilderiusModuleRenderingCondition::OPERATORS_FIELD => $condition->getOperators() ? : ['select_equals', 'select_not_equals'],
            BuilderiusModuleRenderingCondition::EXPRESSION_FIELD => $condition->getExpression(),
            BuilderiusModuleRenderingCondition::GRAPHQL_PATH_FIELD => $condition->getGraphQLPath(),
            'type' => $widgetType,
            BuilderiusModuleRenderingCondition::WIDGET_TYPE_FIELD => $widgetType,
            'preferWidgets' => [$widgetType],
            'valueSources' => ['value'],
            'valuePlaceholder' => $condition->getPlaceholder() ? : '',
            BuilderiusModuleRenderingCondition::VALUE_LIST_FIELD => $condition->getValueList(),
            'widget_configs' => $this->collectWidgetConfigs($condition),
            'operator_expressions' => $condition->getOperatorExpressions()
        ];
        
        // Add allowFreeInput for select widgets
        if ($widgetType === 'select') {
            $config['allowFreeInput'] = $condition->get('allowFreeInput', false);
        }
        
        // Add widget-specific configuration
        switch ($widgetType) {
            case 'key_value':
                $config['separator'] = $condition->get('separator', ':');
                $config['key_placeholder'] = $condition->get('key_placeholder', 'Key');
                $config['value_placeholder'] = $condition->get('value_placeholder', 'Value');
                break;
            case 'number':
                $config['min'] = $condition->get('min');
                $config['max'] = $condition->get('max');
                $config['step'] = $condition->get('step', 1);
                break;
            case 'date':
                $config['min'] = $condition->get('min');
                $config['max'] = $condition->get('max');
                break;
            case 'time':
                $config['min'] = $condition->get('min');
                $config['max'] = $condition->get('max');
                $config['step'] = $condition->get('step');
                break;
            case 'boolean':
                $config['true_label'] = $condition->get('true_label', 'True');
                $config['false_label'] = $condition->get('false_label', 'False');
                break;
            case 'textarea':
                $config['rows'] = $condition->get('rows', 3);
                break;
        }
        
        return $config;
    }
    
    private function collectWidgetConfigs(BuilderiusModuleRenderingConditionInterface $condition): array
    {
        $widgetConfigs = [];
        $operatorWidgets = $condition->getOperatorWidgets();
        
        // Check which operators have specific widget configs
        $operatorsWithWidgets = array_keys($operatorWidgets);
        $allOperators = $condition->getOperators() ?: [];
        $operatorsWithoutWidgets = array_diff($allOperators, $operatorsWithWidgets);
        
        // Only add default widget config if there are operators without specific configs
        if (!empty($operatorsWithoutWidgets)) {
            $widgetType = $condition->getWidgetType() ? : 'select';
            if ($widgetType || $condition->getWidgetConfig()) {
                $defaultConfig = [
                    'widget_type' => $widgetType,
                    'widget_config' => $condition->getWidgetConfig(),
                    'operators' => $operatorsWithoutWidgets // Specify which operators this applies to
                ];
                
                // Add widget-specific configuration
                switch ($widgetType) {
                    case 'key_value':
                        $defaultConfig['widget_config']['separator'] = $condition->get('separator', ':');
                        $defaultConfig['widget_config']['key_placeholder'] = $condition->get('key_placeholder', 'Key');
                        $defaultConfig['widget_config']['value_placeholder'] = $condition->get('value_placeholder', 'Value');
                        break;
                    case 'number':
                        $defaultConfig['widget_config']['min'] = $condition->get('min');
                        $defaultConfig['widget_config']['max'] = $condition->get('max');
                        $defaultConfig['widget_config']['step'] = $condition->get('step', 1);
                        break;
                    case 'date':
                        $defaultConfig['widget_config']['min'] = $condition->get('min');
                        $defaultConfig['widget_config']['max'] = $condition->get('max');
                        break;
                    case 'time':
                        $defaultConfig['widget_config']['min'] = $condition->get('min');
                        $defaultConfig['widget_config']['max'] = $condition->get('max');
                        $defaultConfig['widget_config']['step'] = $condition->get('step');
                        break;
                    case 'boolean':
                        $defaultConfig['widget_config']['true_label'] = $condition->get('true_label', 'True');
                        $defaultConfig['widget_config']['false_label'] = $condition->get('false_label', 'False');
                        break;
                    case 'textarea':
                        $defaultConfig['widget_config']['rows'] = $condition->get('rows', 3);
                        break;
                    case 'select':
                        $defaultConfig['widget_config']['placeholder'] = $condition->getPlaceholder() ? : '';
                        $defaultConfig['widget_config']['valueList'] = $condition->getValueList() ? : [];
                        $defaultConfig['widget_config']['allowFreeInput'] = $condition->get('allowFreeInput', false);
                        break;
                }
                
                $widgetConfigs[] = $defaultConfig;
            }
        }
        
        // Collect unique widget configs from operators
        $processedConfigs = [];
        
        // Process operator-specific widgets
        foreach ($operatorWidgets as $operatorName => $widgetData) {
            $widgetType = $widgetData['type'] ?? 'text';
            $widgetConfig = $widgetData['config'] ?? [];
            
            // Ensure valueList is present if not already set
            if (!isset($widgetConfig['valueList']) && $widgetType === 'select') {
                // The valueList should already be resolved by setOperatorWidget
                $widgetConfig['valueList'] = [];
            }
            
            // Create a signature for this widget config
            $configSignature = md5(serialize([$widgetType, $widgetConfig]));
            
            if (!isset($processedConfigs[$configSignature])) {
                $processedConfigs[$configSignature] = [
                    'widget_type' => $widgetType,
                    'widget_config' => $widgetConfig,
                    'operators' => []
                ];
            }
            
            $processedConfigs[$configSignature]['operators'][] = $operatorName;
        }
        
        // Add operator-specific configs to the list
        foreach ($processedConfigs as $config) {
            $widgetConfigs[] = $config;
        }
        
        return $widgetConfigs;
    }
}
