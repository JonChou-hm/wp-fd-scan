<?php

namespace Builderius\Bundle\TemplateBundle\Checker\ContentConfig\Chain\Element;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\SettingBundle\Checker\SettingValue\BuilderiusSettingValueCheckerInterface;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssValue;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\SettingBundle\Validation\Rule\MediaQuery;

class BuilderiusTemplateContentConfigCheckerModuleHasSettingsChainElement extends
AbstractBuilderiusTemplateContentConfigCheckerChainElement
{
    public function __construct(
        private BuilderiusModulesProviderInterface $modulesProvider,
        private BuilderiusSettingValueCheckerInterface $settingValueChecker,
        private BuilderiusSettingValueFactoryInterface $settingValueFactory
    ) {
    }

    /**
     * Whether a setting is also checked against the module's registered
     * settings and its value schema.
     *
     * OFF, and not by oversight — this is the `return true` that used to sit
     * mid-function under a "TODO: check duplicated settings", which made every
     * line below it unreachable. Removing it outright switches on three
     * validations that have never run on any install, and they reject real
     * content: run over all 882 stored `content_config` rows on a development
     * site, 20 were refused —
     *
     *   19x  There is no registered setting with name "href" for module "HtmlElement"
     *    1x  Setting value is not applicable to schema … setting "visibilityCondition"
     *
     * `href` on HtmlElement is registered only nested inside `htmlAttribute`,
     * so those commits are almost certainly from a version where it was a
     * first-class setting. They load today. Enabling this would make them fail
     * to save or restore — which is precisely the failure BUI-13 exists to fix:
     * one rejected value aborting a whole template.
     *
     * Turning it on therefore needs the degrade path first (drop or rename the
     * offending setting and warn, rather than throw) plus a migration for the
     * settings that moved. Until then the flag records that the code is
     * deliberately dormant and says what it costs to wake it.
     */
    private const VALIDATE_AGAINST_MODULE_REGISTRY = false;

    /**
     * @throws \Exception
     */
    protected function evaluate(array $configItem, string $templateTechnology): bool
    {
        if (!isset($configItem['settings'])) {
            return true;
        }
        $settings = $configItem['settings'];

        // Always: two settings of one name on one module is corrupt data, and
        // silently one of them wins. Measured across 38,908 modules in those
        // same 882 configs: zero occurrences, so nothing real is refused.
        $settingsNames = [];
        foreach ($settings as $setting) {
            if (in_array($setting['name'], $settingsNames, true)) {
                throw new \Exception(
                    sprintf(
                        'There are multiple settings with name "%s" added for module "%s"',
                        $setting['name'],
                        $configItem['name']
                    )
                );
            }
            $settingsNames[] = $setting['name'];
        }

        if (!self::VALIDATE_AGAINST_MODULE_REGISTRY) {
            return true;
        }

        $module = $this->modulesProvider->getModule($configItem['name'], $templateTechnology);
        foreach ($settings as $setting) {
            if (!$module->hasSetting($setting['name'])) {
                throw new \Exception(
                    sprintf(
                        'There is no registered setting with name "%s" for module "%s"',
                        $setting['name'],
                        $configItem['name']
                    )
                );
            }
            $moduleSetting = $module->getSetting($setting['name']);
            if ($moduleSetting instanceof BuilderiusSettingCssAwareInterface) {
                $mediaQueryValidator = new MediaQuery();
                foreach ($setting['value'] as $mediaQuery => $pseudoClassData) {
                    if ($mediaQuery !== BuilderiusSettingCssValue::DEFAULT_MEDIA_QUERY) {
                        $isMediaQueryValid = $mediaQueryValidator->validate(sprintf('@media %s', $mediaQuery));
                        if ($isMediaQueryValid === false) {
                            throw new \Exception(
                                sprintf(
                                    'Not valid media query "%s"',
                                    $mediaQuery
                                )
                            );
                        }
                    }
                    foreach ($pseudoClassData as $pseudoClass => $value) {
                        $this->settingValueChecker->check(
                            $this->settingValueFactory->create([
                                BuilderiusSettingCssAwareInterface::CSS_FIELD => true,
                                BuilderiusSettingCssValue::MEDIA_QUERY_FIELD => $mediaQuery,
                                BuilderiusSettingCssValue::PSEUDO_CLASS_FIELD => $pseudoClass,
                                BuilderiusSettingValue::VALUE_FIELD => $value
                            ]),
                            $moduleSetting
                        );
                    }
                }
            } else {
                $this->settingValueChecker->check(
                    $this->settingValueFactory->create([
                        BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                        BuilderiusSettingValue::VALUE_FIELD => $setting['value']
                    ]),
                    $moduleSetting
                );
            }
        }

        return true;
    }
}
