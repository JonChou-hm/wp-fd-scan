<?php

namespace Builderius\Bundle\CategoryBundle\Model;

interface BuilderiusCategoryInterface
{
    public function getId(): ?int;
    public function setId(int $id): static;
    public function getName(): string;
    public function setName(string $name): static;
    public function getLabel(bool $translated = true): string;
    public function setLabel(string $label): static;
    public function getSortOrder(): int;
    public function setSortOrder(int $sortOrder): static;
    public function getGroups(): array;
    public function setGroups(array $groups): static;
    public function isEditable(): bool;
    public function setEditable(bool $editable): static;
    public function isDefault(): bool;
    public function setDefault(bool $default): static;
}
