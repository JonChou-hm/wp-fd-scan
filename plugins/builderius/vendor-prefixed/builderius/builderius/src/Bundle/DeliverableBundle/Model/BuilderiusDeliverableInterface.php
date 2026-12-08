<?php

namespace Builderius\Bundle\DeliverableBundle\Model;

interface BuilderiusDeliverableInterface
{
    public function getId(): int;

    public function getVersion(): string;

    public function setVersion(string $version): static;

    public function getTags(): array;

    public function setTags(array $tags): static;

    public function addTag(string $tag): static;

    public function getDescription(): string;

    public function setDescription(string $description): static;

    /**
     * @return BuilderiusDeliverableSubModuleInterface[]
     */
    public function getSubModules(
        string|null $entityType = null,
        string|null $technology = null,
        string|null $type = null
    ): array;

    /**
     * @param BuilderiusDeliverableSubModuleInterface[] $subModules
     */
    public function setSubModules(array $subModules): static;

    public function getAuthor(): \WP_User;

    public function setAuthor(\WP_User $author): static;

    public function getCreatedAt(): string;

    public function setCreatedAt(string $createdAt): static;

    public function getStatus(): string;

    public function setStatus(string $status): static;
}