<?php

namespace Builderius\Bundle\StarterBundle\Model;

interface BuilderiusStarterInterface
{
    public function getName(): string;

    public function setName(string $name): static;

    public function getTitle(): string;

    public function setTitle(string $title): static;

    public function getThumbnailUrl(): ?string;

    public function setThumbnailUrl(string $thumbnailUrl): static;

    public function getDescription(): string;

    public function setDescription(string $description): static;

    public function getModalContent(): string;

    public function setModalContent(string $modalContent): static;

    public function getReleaseUrl(): string;

    public function setReleaseUrl(string $releaseUrl): static;

    public function isPublishable(): bool;

    public function setPublishable(bool $publishable = true): static;

    public function getInstallButtonLabel(): string;

    public function setInstallButtonLabel(string $installButtonLabel): static;
}