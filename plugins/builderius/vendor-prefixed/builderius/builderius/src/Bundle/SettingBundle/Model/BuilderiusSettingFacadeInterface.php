<?php

namespace Builderius\Bundle\SettingBundle\Model;

interface BuilderiusSettingFacadeInterface
{
    public function getName(): string;

    public function setName(string $name): static;

    public function getLabel(): string;

    public function setLabel(string $label): static;

    /**
     * @return BuilderiusSettingPathInterface[]
     */
    public function getPaths(): array;

    /**
     * @param BuilderiusSettingPathInterface[] $paths
     */
    public function setPaths(array $paths): static;

    public function addPath(BuilderiusSettingPathInterface $path): static;

    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): static;

    public function isDynamicDataAllowed(): bool;

    public function setDynamicDataAllowed(bool $dynamicData): static;

    public function getDynamicDataTypes(): array;

    public function setDynamicDataTypes(array $dynamicDataTypes): static;

    public function getShowIf(): string;

    public function setShowIf(string $showIf): static;

    public function getSettingComponent(): string;

    public function setSettingComponent(string $settingComponent): static;

    public function getOptions(): array;

    public function setOptions(array $options): static;

    public function getSetting(): BuilderiusSettingInterface;

    public function setSetting(BuilderiusSettingInterface $setting): static;

    public function setSettingToFacadeConditionExpression(string $conditionExpression): static;

    public function getSettingToFacadeConditionExpression(): ?string;

    public function setSettingToFacadeExpression(string $expression): static;

    public function getSettingToFacadeExpression(): ?string;

    public function setFacadeToSettingConditionExpression(string $conditionExpression): static;

    public function getFacadeToSettingConditionExpression(): ?string;

    public function setFacadeToSettingExpression(string $expression): static;

    public function getFacadeToSettingExpression(): ?string;

    public function setSettingBasePath(string $expression): static;

    public function getSettingBasePath(): ?string;
}