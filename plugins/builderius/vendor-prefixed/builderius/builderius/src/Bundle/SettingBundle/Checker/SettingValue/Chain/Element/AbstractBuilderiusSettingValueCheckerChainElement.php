<?php

namespace Builderius\Bundle\SettingBundle\Checker\SettingValue\Chain\Element;

use Builderius\Bundle\SettingBundle\Checker\SettingValue\BuilderiusSettingValueCheckerInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueInterface;
use Exception;

abstract class AbstractBuilderiusSettingValueCheckerChainElement implements BuilderiusSettingValueCheckerInterface
{
    private ?BuilderiusSettingValueCheckerInterface $successor = null;

    public function setSuccessor(BuilderiusSettingValueCheckerInterface $checker): void
    {
        $this->successor = $checker;
    }

    protected function getSuccessor(): ?BuilderiusSettingValueCheckerInterface
    {
        return $this->successor;
    }

    /**
     * @throws Exception
     */
    public function check(BuilderiusSettingValueInterface $settingValue, BuilderiusSettingInterface $setting): bool
    {
        $result = $this->checkValue($settingValue, $setting);

        if ($this->getSuccessor()) {
            return $this->getSuccessor()->check($settingValue, $setting);
        } else {
            return $result;
        }
    }

    abstract protected function checkValue(
        BuilderiusSettingValueInterface $settingValue,
        BuilderiusSettingInterface $setting
    ): bool;
}
