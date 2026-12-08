<?php

namespace Builderius\Bundle\SettingBundle\Checker\SettingComponent\Chain\Element;

use Builderius\Bundle\SettingBundle\Checker\SettingComponent\BuilderiusSettingComponentCheckerInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingComponentInterface;

abstract class AbstractBuilderiusSettingComponentCheckerChainElement implements BuilderiusSettingComponentCheckerInterface
{
    protected ?BuilderiusSettingComponentCheckerInterface $successor = null;

    public function setSuccessor(BuilderiusSettingComponentCheckerInterface $checker): void
    {
        $this->successor = $checker;
    }

    protected function getSuccessor(): ?BuilderiusSettingComponentCheckerInterface
    {
        return $this->successor;
    }

    public function check(BuilderiusSettingComponentInterface $settingComponent): bool
    {
        $result = $this->checkSetting($settingComponent);
        
        if ($this->getSuccessor()) {
            return $this->getSuccessor()->check($settingComponent);
        } else {
            return $result;
        }
    }

    abstract protected function checkSetting(BuilderiusSettingComponentInterface $settingComponent): bool;
}
