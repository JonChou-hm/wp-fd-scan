<?php

namespace Builderius\Bundle\ModuleBundle\Model;

interface BuilderiusCompositeModuleInterface
{
    public function getConfig(): array;

    public function setConfig(array $config): static;
}
