<?php

namespace Builderius\Bundle\SavedFragmentBundle\Model;

interface BuilderiusSavedFragmentInterface
{
    public function getId(): int;

    public function getName(): string;

    public function setName(string $name): BuilderiusSavedFragmentInterface;

    public function getTitle(): string;

    public function setTitle(string $title): BuilderiusSavedFragmentInterface;

    public function getDescription(): string;

    public function setDescription(string $description): BuilderiusSavedFragmentInterface;

    public function getCategory(): string;

    public function setCategory(string $category): BuilderiusSavedFragmentInterface;

    public function getTags(): array;

    public function setTags(array $tags): BuilderiusSavedFragmentInterface;

    public function addTag(string $tag): BuilderiusSavedFragmentInterface;

    public function getType(): string;

    public function setType(string $type): BuilderiusSavedFragmentInterface;

    public function getTechnologies(): array;

    public function setTechnologies(array $technologies): BuilderiusSavedFragmentInterface;

    public function addTechnology(string $technology): BuilderiusSavedFragmentInterface;

    public function getDynamicContentConfig(): array;

    public function setDynamicContentConfig(array $contentConfig): BuilderiusSavedFragmentInterface;

    public function getStaticContentConfig(): array;

    public function setStaticContentConfig(array $contentConfig): BuilderiusSavedFragmentInterface;

    public function getCreatedAt(): string;

    public function setCreatedAt(string $createdAt): BuilderiusSavedFragmentInterface;

    public function getUpdatedAt(): ?string;

    public function setUpdatedAt(?string $updatedAt = null): BuilderiusSavedFragmentInterface;

    public function getAuthor(): \WP_User;

    public function setAuthor(\WP_User $author): BuilderiusSavedFragmentInterface;

    public function getImage(): string;

    public function setImage(string $image): BuilderiusSavedFragmentInterface;
}