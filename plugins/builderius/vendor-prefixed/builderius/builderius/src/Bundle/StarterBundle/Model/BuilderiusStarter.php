<?php

namespace Builderius\Bundle\StarterBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusStarter extends ParameterBag implements BuilderiusStarterInterface
{
    public const NAME_FIELD = 'name';
    public const TITLE_FIELD = 'title';
    public const THUMBNAIL_URL_FIELD = 'thumbnailUrl';
    public const DESCRIPTION_FIELD = 'description';
    public const MODAL_CONTENT_FIELD = 'modalContent';
    public const RELEASE_URL_FIELD = 'releaseUrl';
    public const PUBLISHABLE_FIELD = 'publishable';
    public const INSTALL_BUTTON_LABEL_FIELD = 'installButtonLabel';
    public const WARNING_FIELD = 'warning';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getTitle(): string
    {
        return $this->get(self::TITLE_FIELD);
    }

    public function setTitle(string $title): static
    {
        $this->set(self::TITLE_FIELD, $title);

        return $this;
    }

    public function getThumbnailUrl(): ?string
    {
        return $this->get(self::THUMBNAIL_URL_FIELD);
    }

    public function setThumbnailUrl(string $thumbnailUrl): static
    {
        $this->set(self::THUMBNAIL_URL_FIELD, $thumbnailUrl);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->get(self::DESCRIPTION_FIELD);
    }

    public function setDescription(string $description): static
    {
        $this->set(self::DESCRIPTION_FIELD, $description);

        return $this;
    }

    public function getModalContent(): string
    {
        return $this->get(self::MODAL_CONTENT_FIELD);
    }

    public function setModalContent(string $modalContent): static
    {
        $this->set(self::MODAL_CONTENT_FIELD, $modalContent);

        return $this;
    }

    public function getReleaseUrl(): string
    {
        return $this->get(self::RELEASE_URL_FIELD);
    }

    public function setReleaseUrl(string $releaseUrl): static
    {
        $this->set(self::RELEASE_URL_FIELD, $releaseUrl);

        return $this;
    }

    public function isPublishable(): bool
    {
        return $this->get(self::PUBLISHABLE_FIELD, true);
    }

    public function setPublishable(bool $publishable = true): static
    {
        $this->set(self::PUBLISHABLE_FIELD, $publishable);

        return $this;
    }

    public function getInstallButtonLabel(): string
    {
        return $this->get(self::INSTALL_BUTTON_LABEL_FIELD, __('Install', 'builderius'));
    }

    public function setInstallButtonLabel(string $installButtonLabel): static
    {
        $this->set(self::INSTALL_BUTTON_LABEL_FIELD, $installButtonLabel);

        return $this;
    }

    /**
     * A one-line warning shown in the install dialog (e.g. a full site that overrides previous work).
     */
    public function getWarning(): string
    {
        return (string) $this->get(self::WARNING_FIELD, '');
    }
}
