<?php

namespace Builderius\Bundle\SettingBundle\Converter\Setting\ToArray\Chain\Element;

use Builderius\Bundle\SettingBundle\Model\AbstractBuilderiusSetting;
use Builderius\Bundle\SettingBundle\Model\BuilderiusModuleSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssValueInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpression;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueExpressionInterface;

class BuilderiusNonModuleSettingToArrayConverterChainElement extends AbstractBuilderiusSettingToArrayConverter
{
    public function isApplicable(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): bool
    {
        return !$setting instanceof BuilderiusModuleSettingInterface;
    }

    public function convertSetting(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): array
    {
        $paths = [];
        foreach ($setting->getPaths() as $path) {
            $paths[] = sprintf(
                '%s.%s.%s',
                $path->getForm()->getName(),
                $path->getTab()->getName(),
                $path->getCategory()->getName()
            );
        }

        $data = [
            AbstractBuilderiusSetting::NAME_FIELD => $setting->getName(),
            AbstractBuilderiusSetting::LABEL_FIELD => __($setting->getLabel(), 'builderius'),
            AbstractBuilderiusSetting::SETTING_COMPONENT_FIELD => $setting->getSettingComponent(),
            AbstractBuilderiusSetting::DYNAMIC_DATA_FIELD => $setting->isDynamicDataAllowed(),
            AbstractBuilderiusSetting::SORT_ORDER_FIELD => $setting->getSortOrder(),
            BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
            BuilderiusSettingValue::VALUE_FIELD => $this->convertDefaultValues($setting, $formName, $templateTechnology),
            AbstractBuilderiusSetting::OPTIONS_FIELD => $this->convertOptions($setting->getOptions()),
            AbstractBuilderiusSetting::VALUE_SCHEMA_FIELD => $setting->getValueSchema(),
            AbstractBuilderiusSetting::SHOW_IF_FIELD => $setting->getShowIf(),
            AbstractBuilderiusSetting::PATHS_FIELD => $paths
        ];
        if ($setting->isDynamicDataAllowed()) {
            $data[AbstractBuilderiusSetting::DYNAMIC_DATA_TYPES_FIELD] = $setting->getDynamicDataTypes();
        }
        foreach ($setting->getValueExpressions() as $valueExpression) {
            $data[AbstractBuilderiusSetting::VALUE_EXPRESSIONS_FIELD][] = $this->convertExpression($valueExpression);
        }
        if ($setting instanceof BuilderiusSettingCssAwareInterface) {
            $data[BuilderiusSettingCssAwareInterface::CSS_FIELD] = true;
        }

        return $data;
    }

    private function convertExpression(BuilderiusSettingValueExpressionInterface $valueExpression): array
    {
        return [
            BuilderiusSettingValueExpression::CONDITION_EXPRESSION_FIELD => $valueExpression->getConditionExpression(),
            BuilderiusSettingValueExpression::FORMAT_EXPRESSION_FIELD => $valueExpression->getFormatExpression()
        ];
    }

    private function convertOptions(array $options): array
    {
        if (isset($options['allow_empty'])) {
            if (isset($options['values']) && $options['allow_empty'] === true) {
                array_unshift($options['values'], '');
            }
            unset($options['allow_empty']);
        }

        return $options;
    }

    private function convertDefaultValues(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): mixed
    {
        $values = [];
        foreach ($setting->getDefaultValues(sprintf('%s_%s', $formName, $templateTechnology)) as $value) {
            if ($this->settingValueChecker->check($value, $setting)) {
                if ($value instanceof BuilderiusSettingCssValueInterface) {
                    $values[$value->getMediaQuery()][$value->getPseudoClass()] = $value->getValue();
                } else {
                    $values[] = $value->getValue();
                }
            }
        }
        if (count($values) === 1 && !$setting instanceof BuilderiusSettingCssAwareInterface) {
            $values = reset($values);
        }

        return $values;
    }
}
