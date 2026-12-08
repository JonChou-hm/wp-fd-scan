<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;
use Exception;

class BuilderiusCompositeModuleDecorator extends BuilderiusModuleDecorator implements BuilderiusCompositeModuleInterface
{
    public function __construct(BuilderiusModuleInterface $module)
    {
        if ($module instanceof BuilderiusContainerModuleInterface) {
            throw new Exception(
                sprintf(
                    '%s can\'t decorate classes which implements %s',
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

    public function getConfig(): array
    {
        return $this->module->getConfig();
    }

    public function setConfig(array $config): static
    {
        $this->module->setConfig($config);

        return $this;
    }
}