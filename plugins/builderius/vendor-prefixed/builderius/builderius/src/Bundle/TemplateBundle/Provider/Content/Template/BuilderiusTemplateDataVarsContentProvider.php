<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Generator\FinalSettingValue\FinalSettingValueGeneratorInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;

class BuilderiusTemplateDataVarsContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    const CONTENT_TYPE = 'dataVars';

    public function __construct(
        private BuilderiusSettingValueFactoryInterface $settingValueFactory,
        private BuilderiusSettingsRegistryInterface $settingsRegistry,
        private FinalSettingValueGeneratorInterface $finalSettingValueGenerator
    ) {
    }

    public function getContentType(): string
    {
        return self::CONTENT_TYPE;
    }

    public function getContent(string $technology, array $contentConfig): array
    {
        if (!in_array($technology, $this->technologies)) {
            return [];
        }
        $templateTechnology = $contentConfig['template']['technology'];
        $dataVarsValuesConfig = [];
        if (!empty($contentConfig['template']['settings'])) {
            foreach ($contentConfig['template']['settings'] as $templateSettingConfig) {
                $templateSetting = $this->settingsRegistry->getSetting(
                    $templateTechnology,
                    $templateSettingConfig['name']
                );
                if ($templateSetting && !$templateSetting instanceof BuilderiusSettingCssAwareInterface &&
                    $templateSetting->getContentType() === self::CONTENT_TYPE) {
                    $settingValue = $this->settingValueFactory->create([
                        BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                        BuilderiusSettingValue::VALUE_FIELD => $templateSettingConfig['value']
                    ]);
                    $templateSetting->addValue($settingValue);
                    $settingValues = $templateSetting->getValues();
                    $settingValue = reset($settingValues);
                    $valueExpressions = $templateSetting->getValueExpressions();
                    foreach ($valueExpressions as $valueExpression) {
                        $dataVarsValuesConfig = $this->finalSettingValueGenerator->generateFinalSettingValue(
                            $settingValue,
                            $valueExpression,
                            $templateSetting->getValueSchema()
                        );
                    }
                    $templateSetting->resetValues();
                }
            }
        }

        return $dataVarsValuesConfig;
    }
}
