<?php

namespace Builderius\Bundle\TemplateBundle\Model;

interface BuilderiusTemplateTypeInterface
{
    public function setName(string $name): static;

    public function getName(): string;

    public function setLabel(string $label): static;

    public function getLabel(): string;

    /**
     * @return BuilderiusTemplateTechnologyInterface[]
     */
    public function getTechnologies(): array;

    public function getTechnology(string $name): ?BuilderiusTemplateTechnologyInterface;

    public function hasTechnology(string $name): bool;

    /**
     * @param BuilderiusTemplateTechnologyInterface[] $technologies
     */
    public function setTechnologies(array $technologies): static;

    public function addTechnology(BuilderiusTemplateTechnologyInterface $technology): static;

    public function isThemeDisabled(): bool;

    public function setThemeDisabled(bool $themeDisabled): static;
}