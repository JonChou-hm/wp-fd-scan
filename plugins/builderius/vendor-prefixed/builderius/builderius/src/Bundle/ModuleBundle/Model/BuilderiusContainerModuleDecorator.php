<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;
use Exception;

class BuilderiusContainerModuleDecorator extends BuilderiusModuleDecorator implements BuilderiusContainerModuleInterface
{
    /**
     * @throws Exception
     */
    public function __construct(BuilderiusModuleInterface $module)
    {
        if (!$module instanceof BuilderiusContainerModuleInterface) {
            throw new Exception(
                sprintf(
                    '%s can decorate only classes which implements %s',
                    self::class,
                    BuilderiusContainerModuleInterface::class
                )
            );
        }
        if ($module instanceof AssetAwareInterface) {
            throw new Exception(
                sprintf(
                    '%s can\'t decorate classes which implements %s',
                    self::class,
                    AssetAwareInterface::class
                )
            );
        }
        parent::__construct($module);
    }

    public function setContainerFor(array $modules): static
    {
        $this->module->setContainerFor($modules);

        return $this;
    }

    public function addContainerFor(string $module): static
    {
        $this->module->addContainerFor($module);

        return $this;
    }

    public function getContainerFor(): array
    {
        return $this->module->getContainerFor();
    }

    public function setNotContainerFor(array $modules): static
    {
        $this->module->setNotContainerFor($modules);

        return $this;
    }

    public function addNotContainerFor(string $module): static
    {
        $this->module->addNotContainerFor($module);

        return $this;
    }

    public function getNotContainerFor(): array
    {
        return $this->module->getNotContainerFor();
    }
}