<?php

namespace Builderius\Bundle\SettingBundle\Converter\Setting\ToArray\Chain\Element;

use Builderius\Bundle\SettingBundle\Checker\SettingValue\BuilderiusSettingValueCheckerInterface;
use Builderius\Bundle\SettingBundle\Converter\Setting\ToArray\BuilderiusSettingToArrayConverterInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;

abstract class AbstractBuilderiusSettingToArrayConverter implements
    BuilderiusSettingToArrayConverterInterface, BuilderiusSettingToArrayConverterChainElementInterface
{
    protected ?BuilderiusSettingToArrayConverterChainElementInterface $successor = null;

    public function __construct(
        protected BuilderiusSettingValueCheckerInterface $settingValueChecker,
        protected BuilderiusSettingsRegistryInterface $settingsRegistry
    ) {
    }

    public function convert(
        BuilderiusSettingInterface $setting,
        string $formName = 'all',
        string $templateTechnology = 'all'
    ): array|null
    {
        if ($this->isApplicable($setting, $formName, $templateTechnology)) {
            return $this->convertSetting($setting, $formName, $templateTechnology);
        } elseif ($this->getSuccessor() && $this->getSuccessor()->isApplicable($setting, $formName, $templateTechnology)) {
            return $this->getSuccessor()->convertSetting($setting, $formName, $templateTechnology);
        }

        return null;
    }

    protected function getSuccessor(): ?BuilderiusSettingToArrayConverterChainElementInterface
    {
        return $this->successor;
    }

    public function setSuccessor(BuilderiusSettingToArrayConverterChainElementInterface $successor): static
    {
        $this->successor = $successor;

        return $this;
    }
}