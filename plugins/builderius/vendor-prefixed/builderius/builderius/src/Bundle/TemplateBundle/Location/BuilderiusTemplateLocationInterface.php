<?php

namespace Builderius\Bundle\TemplateBundle\Location;

interface BuilderiusTemplateLocationInterface
{
    public function getTemplateTypes(): array;

    public function setTemplateTypes(array $templateTypes): static;

    public function addTemplateType(string $templateType): static;

    public function getTechnologies(): array;

    public function getName(): string;

    public function setName(string $name): static;

    public function getLabel(): string;

    public function setLabel(string $label): static;

    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): static;

    public function isValidWithoutConditions(): bool;

    public function setValidWithoutConditions(bool $validWithoutConditions): static;

    public function getExpression(): string;

    public function setExpression(string $expression): static;

    /**
     * @return BuilderiusTemplateLocationConditionInterface[]
     */
    public function getConditions(): array;

    public function getCondition(string $name): ?BuilderiusTemplateLocationConditionInterface;

    public function addCondition(BuilderiusTemplateLocationConditionInterface $condition): static;

    public function ignoreIfNoConditions(): bool;

    public function setIgnoreIfNoConditions(bool $ignore): static;
}
