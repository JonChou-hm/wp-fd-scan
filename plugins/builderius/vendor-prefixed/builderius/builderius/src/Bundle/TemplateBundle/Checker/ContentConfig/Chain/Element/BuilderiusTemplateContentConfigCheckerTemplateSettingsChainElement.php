<?php

namespace Builderius\Bundle\TemplateBundle\Checker\ContentConfig\Chain\Element;

use Builderius\Bundle\SettingBundle\Checker\SettingValue\BuilderiusSettingValueCheckerInterface;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssValue;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\SettingBundle\Validation\Rule\MediaQuery;
use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;

class BuilderiusTemplateContentConfigCheckerTemplateSettingsChainElement implements BuilderiusTemplateContentConfigCheckerInterface
{
    private ?BuilderiusTemplateContentConfigCheckerInterface $successor = null;

    public function __construct(
        private BuilderiusSettingsRegistryInterface $settingsRegistry,
        private BuilderiusSettingValueCheckerInterface $settingValueChecker,
        private BuilderiusSettingValueFactoryInterface $settingValueFactory
    ) {
    }

    public function setSuccessor(BuilderiusTemplateContentConfigCheckerInterface $checker): static
    {
        $this->successor = $checker;

        return $this;
    }

    protected function getSuccessor(): ?BuilderiusTemplateContentConfigCheckerInterface
    {
        return $this->successor;
    }

    /**
     * @throws \Exception
     */
    public function check(array $contentConfig): bool
    {
        $templateConfig = $contentConfig['template'];
        $technology = $templateConfig['technology'];
        if (isset($templateConfig['settings']) && is_array($templateConfig['settings'])) {
            foreach ($templateConfig['settings'] as $settingConfig) {
                $settingName = $settingConfig['name'];
                $settingValue = $settingConfig['value'];
                $setting = $this->settingsRegistry->getSetting($technology, $settingName);
                if (!$setting) {
                    throw new \Exception(
                        sprintf(
                            'Not registered "%s" setting for "%s" technology',
                            $settingName,
                            $technology
                        )
                    );
                }
                if ($setting instanceof BuilderiusSettingCssAwareInterface) {
                    $mediaQueryValidator = new MediaQuery();
                    foreach ($settingValue as $mediaQuery => $pseudoClassData) {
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
                            if ($pseudoClass !== BuilderiusSettingCssValue::DEFAULT_PSEUDO_CLASS) {
                                if (trim($pseudoClass) === '') {
                                    throw new \Exception(
                                        'Pseudo Selector can\'t be empty'
                                    );
                                }
                            }
                            $this->settingValueChecker->check(
                                $this->settingValueFactory->create([
                                    BuilderiusSettingCssAwareInterface::CSS_FIELD => true,
                                    BuilderiusSettingCssValue::MEDIA_QUERY_FIELD => $mediaQuery,
                                    BuilderiusSettingCssValue::PSEUDO_CLASS_FIELD => $pseudoClass,
                                    BuilderiusSettingValue::VALUE_FIELD => $value
                                ]),
                                $setting
                            );
                        }
                    }
                } else {
                    $this->settingValueChecker->check(
                        $this->settingValueFactory->create([
                            BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                            BuilderiusSettingValue::VALUE_FIELD => $settingValue
                        ]),
                        $setting
                    );
                }
            }
        }

        if ($this->getSuccessor()) {
            return $this->getSuccessor()->check($contentConfig);
        } else {
            return true;
        }
    }
}