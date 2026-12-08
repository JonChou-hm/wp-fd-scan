<?php

namespace Builderius\Bundle\SettingBundle\Model;

interface BuilderiusSettingComponentInterface
{
    public function getName(): string;

    public function setName(string $name): static;

    /**
     * @return BuilderiusSettingComponentOption[]
     */
    public function getAcceptableOptions(): array;

    /**
     * @param BuilderiusSettingComponentOption[] $options
     */
    public function setAcceptableOptions(array $options): static;

    public function addAcceptableOption(string $name, array $arguments): static;
}
