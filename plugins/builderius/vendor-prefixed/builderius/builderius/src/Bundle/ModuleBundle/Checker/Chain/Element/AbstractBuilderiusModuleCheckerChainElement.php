<?php

namespace Builderius\Bundle\ModuleBundle\Checker\Chain\Element;

use Builderius\Bundle\ModuleBundle\Checker\BuilderiusModuleCheckerInterface;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusModuleInterface;

abstract class AbstractBuilderiusModuleCheckerChainElement implements BuilderiusModuleCheckerInterface
{
    protected ?BuilderiusModuleCheckerInterface $successor = null;

    public function setSuccessor(BuilderiusModuleCheckerInterface $checker): static
    {
        $this->successor = $checker;

        return $this;
    }

    protected function getSuccessor(): ?BuilderiusModuleCheckerInterface
    {
        return $this->successor;
    }

    public function check(BuilderiusModuleInterface $module): bool
    {
        $result = $this->checkModule($module);
        
        if ($this->getSuccessor()) {
            return $this->getSuccessor()->check($module);
        } else {
            return $result;
        }
    }

    abstract protected function checkModule(BuilderiusModuleInterface $module): bool;
}
