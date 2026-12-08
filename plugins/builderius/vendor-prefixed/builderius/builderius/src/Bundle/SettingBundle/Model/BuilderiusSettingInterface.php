<?php

namespace Builderius\Bundle\SettingBundle\Model;

interface BuilderiusSettingInterface
{
    public function getName(): string;

    public function setName(string $name): static;

    public function getLabel(): string;

    public function setLabel(string $label): static;

    public function getContentType(): string;

    public function setContentType(string $contentType): static;

    public function isDynamicDataAllowed(): bool;

    public function setDynamicDataAllowed(bool $dynamicData): static;

    public function getDynamicDataTypes(): array;

    public function setDynamicDataTypes(array $dynamicDataTypes): static;

    public function isDisplayLabel(): bool;

    public function setDisplayLabel(bool $displayLabel): static;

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

    public function getSettingComponent(): string;

    public function setSettingComponent(string $settingComponent): static;

    public function getOptions(): array;

    public function setOptions(array $options): static;

    public function setValues(BuilderiusSettingValuesCollectionInterface $values): static;

    public function addValues(BuilderiusSettingValuesCollectionInterface $values): static;

    public function addValue(BuilderiusSettingValueInterface $value, bool $triggerValueCheck = true): static;

    public function addDefaultValues(BuilderiusSettingValuesCollectionInterface $values, array $for = []): static;

    public function addDefaultValue(BuilderiusSettingValueInterface $value, array $for = []): static;

    /**
     * @return BuilderiusSettingValueInterface[]
     */
    public function getValues(): array;

    /**
     * @return BuilderiusSettingValueInterface[]
     */
    public function getDefaultValues(?string $for = null): array;

    public function resetValues(): static;

    public function getValueSchema(): array;

    public function setValueSchema(array $valueSchema): static;

    /**
     * @return BuilderiusSettingValueExpressionInterface[]
     */
    public function getValueExpressions(): array;

    /**
     * @param BuilderiusSettingValueExpressionInterface[] $valueExpressions
     */
    public function setValueExpressions(array $valueExpressions): static;

    public function addValueExpression(BuilderiusSettingValueExpressionInterface $valueExpression): static;

    public function getShowIf(): string;

    public function setShowIf(string $showIf): static;

    /**
     * @return BuilderiusSettingFacadeInterface[]
     */
    public function getFacades(): array;

    public function addFacade(BuilderiusSettingFacadeInterface $facade): static;

    public function getTechnologies(): array;

    public function setTechnologies(array $technologies): static;

    public function addTechnology(string $technology): static;
}
