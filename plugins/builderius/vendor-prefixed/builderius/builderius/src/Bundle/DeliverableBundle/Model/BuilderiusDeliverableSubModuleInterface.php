<?php

namespace Builderius\Bundle\DeliverableBundle\Model;

interface BuilderiusDeliverableSubModuleInterface
{
    public function getId(): int;

    public function getName(): string;

    public function setName(string $name): static;

    public function getEntityType(): string;

    public function setEntityType(string $entityType): static;

    public function getType(): string;

    public function setType(string $type): static;

    public function getTechnology(): string;

    public function setTechnology(string $technology): static;

    public function getContentConfig(): array;

    public function setContentConfig(array $contentConfig): static;

    public function getContent(?string $contentType = null): mixed;

    public function setContent(?array $content = null): static;

    public function getAttributes(): array;

    public function getAttribute(string $name): mixed;

    public function setAttributes(array $attributes): static;

    public function getOwnerEntityId(): ?int;

    public function setOwnerEntityId(?int $ownerEntityId): static;

    public function getOwner(): BuilderiusDeliverableInterface;

    public function setOwner(BuilderiusDeliverableInterface $owner): static;
}