<?php

namespace Builderius\Bundle\SettingBundle\Registry;

use Builderius\Bundle\SettingBundle\Generator\GlobalSetting\BuilderiusGlobalSettingValueGeneratorInterface;

class BuilderiusGlobalSettingValueGeneratorsRegistry implements BuilderiusGlobalSettingValueGeneratorsRegistryInterface
{
    /**
     * @var BuilderiusGlobalSettingValueGeneratorInterface[]
     */
    private array $generators = [];

    public function addGenerator(BuilderiusGlobalSettingValueGeneratorInterface $generator): static
    {
        $this->generators[$generator->getSettingName()] = $generator;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getGenerators(): array
    {
        return $this->generators;
    }

    public function getGenerator(string $settingName): ?BuilderiusGlobalSettingValueGeneratorInterface
    {
        if ($this->hasGenerator($settingName)) {
            return $this->getGenerators()[$settingName];
        }

        return null;
    }

    public function hasGenerator(string $settingName): bool
    {
        return array_key_exists($settingName, $this->getGenerators());
    }
}