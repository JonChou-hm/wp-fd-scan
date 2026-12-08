<?php

namespace Builderius\Bundle\SettingBundle\Registry;

use Builderius\Bundle\SettingBundle\Checker\SettingComponent\BuilderiusSettingComponentCheckerInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingComponentInterface;

class BuilderiusSettingsComponentsRegistry implements BuilderiusSettingsComponentsRegistryInterface
{
    /**
     * @var BuilderiusSettingComponentInterface[]
     */
    protected array $settingComponents = [];

    public function __construct(private BuilderiusSettingComponentCheckerInterface $checker)
    {
    }

    public function addComponent(BuilderiusSettingComponentInterface $settingComponent): static
    {
        if ($this->checker->check($settingComponent)) {
            $this->settingComponents[$settingComponent->getName()] = $settingComponent;
        }

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getComponents(): array
    {
        return $this->settingComponents;
    }

    public function getComponent(string $name): ?BuilderiusSettingComponentInterface
    {
        if ($this->hasComponent($name)) {
            return $this->settingComponents[$name];
        }
        
        return null;
    }

    public function hasComponent(string $name): bool
    {
        return isset($this->settingComponents[$name]);
    }
}
