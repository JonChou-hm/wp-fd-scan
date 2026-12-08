<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Generator\FinalSettingValue\FinalSettingValueGeneratorInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;

class BuilderiusTemplateInteractiveContextContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    const CONTENT_TYPE = 'interactiveContext';

    public function __construct(
        private BuilderiusModulesProviderInterface $modulesProvider,
        private BuilderiusSettingValueFactoryInterface $settingValueFactory,
        private FinalSettingValueGeneratorInterface $finalSettingValueGenerator
    ) {}

    public function getContentType(): string
    {
        return static::CONTENT_TYPE;
    }

    public function getContent(string $technology, array $contentConfig): array
    {
        $context = [];
        if (!in_array($technology, $this->technologies)) {
            return $context;
        }
        if (isset($contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY])) {
            foreach ($contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] as $moduleConfig) {
                if (isset($moduleConfig['name'])) {
                    $module = $this->modulesProvider->getModule($moduleConfig['name'], $technology);
                    $data = [];
                    // Per module. This was function-scoped and never cleared, so a module's
                    // visibility condition was compiled against a context holding the html
                    // settings of every module walked before it - and a module with no html
                    // setting of its own borrowed whatever the last one left behind. A
                    // condition reads its OWN element.
                    //
                    // Initialised rather than unset: the branch below tests `isset()`, and an
                    // empty array is set, so a module whose only html setting is absent still
                    // contributes its condition instead of silently dropping out.
                    $visibilityConditionContext = [];
                    foreach ($moduleConfig['settings'] as $settingData) {
                        $setting = $module->getSetting($settingData['name']);
                        if ($setting) {
                            $setting->resetValues();
                            if ($settingData['name'] === 'htmlAttribute') {
                                foreach ($settingData['value'] as $item) {
                                    if ($item['name'] === 'data-b-interactive') {
                                        $data['interactive'] = true;
                                    }
                                }
                            } elseif ($settingData['name'] === 'visibilityCondition') {
                                $settingValue = $this->settingValueFactory->create([
                                    BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                                    BuilderiusSettingValue::VALUE_FIELD => $settingData['value']
                                ]);
                                $setting->addValue($settingValue);
                                $settingValues = $setting->getValues();
                                $settingValue = reset($settingValues);
                                $valueExpressions = $setting->getValueExpressions();
                                $valueExpression = reset($valueExpressions);
                                $data['visibilityCondition']['expression'] = $this->finalSettingValueGenerator->generateFinalSettingValue(
                                    $settingValue,
                                    $valueExpression,
                                    $setting->getValueSchema()
                                );
                            }
                            if ($setting->getContentType() === 'html') {
                                $settingValue = $this->settingValueFactory->create([
                                    BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                                    BuilderiusSettingValue::VALUE_FIELD => $settingData['value']
                                ]);
                                $setting->resetValues();
                                $setting->addValue($settingValue);
                                $settingValues = $setting->getValues();
                                $settingValue = reset($settingValues);
                                $valueExpressions = $setting->getValueExpressions();
                                if (!empty($valueExpressions)) {
                                    foreach ($valueExpressions as $valueExpression) {
                                        $visibilityConditionContext[$valueExpression->getName()] =
                                            $this->finalSettingValueGenerator->generateFinalSettingValue(
                                                $settingValue,
                                                $valueExpression,
                                                $setting->getValueSchema()
                                            );
                                    }
                                } else {
                                    $visibilityConditionContext[$setting->getName()] = $settingValue->getValue();
                                }
                            }
                            $setting->resetValues();
                        }
                    }
                    if (isset($data['visibilityCondition']) && isset($visibilityConditionContext)) {
                        $data['visibilityCondition']['context'] = $visibilityConditionContext;
                        $context[] = $data;
                    } elseif (!empty($data['interactive'])) {
                        // An element carrying `data-b-interactive` belongs in the context, so
                        // that HasInteractivityCondition - the only reader, and it only asks
                        // whether this is empty - lets the Interactivity API onto the page.
                        //
                        // This branch used to read
                        //     elseif (isset($data['interactive']) && $data['interactive'] = true)
                        //         return $context;
                        // which got two things wrong and reported neither (BLDR-72):
                        //
                        //   1. `=` is an assignment, not a comparison. The condition was
                        //      whatever `true` is, so the branch was taken for any module that
                        //      reached it.
                        //   2. It RETURNED instead of appending. The attribute contributed
                        //      nothing at all, and the walk stopped there: every module after
                        //      the first interactive one was skipped, so their
                        //      visibilityCondition entries never made it into the context
                        //      either. Measured on this site's /contact/: 11 of 102 modules
                        //      visited.
                        //
                        // The reported symptom was the first half - "simply using attribute
                        // data-b-interactive does not trigger loading frontend.js". The second
                        // half was silent: `has_interactivity` was in practice "has visibility
                        // conditions declared before the first interactive element".
                        $context[] = $data;
                    }
                }
            }
        }

        return $context;
    }
}