<?php

namespace Builderius\Bundle\SettingBundle\Checker\Setting\Chain\Element;

use Builderius\Bundle\SettingBundle\Checker\Setting\BuilderiusSettingCheckerInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

abstract class AbstractBuilderiusSettingCheckerChainElement implements BuilderiusSettingCheckerInterface
{
    protected ?BuilderiusSettingCheckerInterface $successor = null;

    public function check(BuilderiusSettingInterface $setting): bool
    {
        $result = $this->checkSetting($setting);

        if ($this->getSuccessor()) {
            return $this->getSuccessor()->check($setting);
        } else {
            return $result;
        }
    }

    abstract protected function checkSetting(BuilderiusSettingInterface $setting): bool;

    protected function getSuccessor(): ?BuilderiusSettingCheckerInterface
    {
        return $this->successor;
    }

    public function setSuccessor(BuilderiusSettingCheckerInterface $checker): void
    {
        $this->successor = $checker;
    }
}
