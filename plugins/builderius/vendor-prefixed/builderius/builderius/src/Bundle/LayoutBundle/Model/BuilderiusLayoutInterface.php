<?php

namespace Builderius\Bundle\LayoutBundle\Model;

interface BuilderiusLayoutInterface
{
    public function getName(): string;

    public function setName(string $name): static;

    public function getLabel(): string;

    public function setLabel(string $label): static;

    public function getDescription(): string;

    public function setDescription(string $description): static;

    public function getTags(): array;

    public function setTags(array $tags): static;

    public function addTag(string $tag): static;

    public function getConfig(): array;

    public function setConfig(array $config): static;

    public function getCategory(): string;

    public function setCategory(string $category): static;

    public function getImage(): string;

    public function setImage(string $image): static;

    public function getTechnologies(): array;

    public function setTechnologies(array $technologies): static;

    public function addTechnology(string $technology): static;
}
