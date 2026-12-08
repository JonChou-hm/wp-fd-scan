<?php

namespace Builderius\Bundle\ModuleBundle\Model;

class BuilderiusContainerModule extends BuilderiusModule implements BuilderiusContainerModuleInterface
{
    public function getContainerFor(): array
    {
        return array_key_exists(
            BuilderiusContainerModuleInterface::CONTAINER_FOR_FIELD,
            $this->parameters
        ) ? $this->parameters[BuilderiusContainerModuleInterface::CONTAINER_FOR_FIELD] : [];
    }

    public function addContainerFor(string $module): static
    {
        $modules = $this->getContainerFor();
        if (!in_array($module, $modules)) {
            $modules[] = $module;
            $this->setContainerFor($modules);
        }

        return $this;
    }

    public function setContainerFor(array $modules): static
    {
        $this->parameters[BuilderiusContainerModuleInterface::CONTAINER_FOR_FIELD] = $modules;

        return $this;
    }

    public function getNotContainerFor(): array
    {
        return array_key_exists(
            BuilderiusContainerModuleInterface::NOT_CONTAINER_FOR_FIELD,
            $this->parameters
        ) ? $this->parameters[BuilderiusContainerModuleInterface::NOT_CONTAINER_FOR_FIELD] : [];
    }

    public function addNotContainerFor(string $module): static
    {
        $modules = $this->getNotContainerFor();
        if (!in_array($module, $modules)) {
            $modules[] = $module;
            $this->setNotContainerFor($modules);
        }

        return $this;
    }

    public function setNotContainerFor(array $modules): static
    {
        $this->parameters[BuilderiusContainerModuleInterface::NOT_CONTAINER_FOR_FIELD] = $modules;

        return $this;
    }
}
