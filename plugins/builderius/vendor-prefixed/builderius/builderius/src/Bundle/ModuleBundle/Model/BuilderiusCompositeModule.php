<?php

namespace Builderius\Bundle\ModuleBundle\Model;

class BuilderiusCompositeModule extends BuilderiusModule implements BuilderiusCompositeModuleInterface
{
    const CONFIG_FIELD = 'config';

    public function getConfig(): array
    {
        return $this->get(self::CONFIG_FIELD);
    }

    public function setConfig(array $config): static
    {
        $this->set(self::CONFIG_FIELD, $config);

        return $this;
    }
}
