<?php

namespace Builderius\Bundle\TemplateBundle\Model;

class BuilderiusTemplateTypeDecorator implements BuilderiusTemplateTypeInterface
{
    public function __construct(private BuilderiusTemplateTypeInterface $templateType)
    {
    }

    public function setName(string $name): static
    {
        $this->templateType->setName($name);

        return $this;
    }

    public function getName(): string
    {
        return $this->templateType->getName();
    }

    public function setLabel(string $label): static
    {
        $this->templateType->setLabel($label);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->templateType->getLabel();
    }

    /**
     * @inheritDoc
     */
    public function getTechnologies(): array
    {
        return $this->templateType->getTechnologies();
    }

    public function getTechnology(string $name): ?BuilderiusTemplateTechnologyInterface
    {
        return $this->templateType->getTechnology($name);
    }

    public function hasTechnology(string $name): bool
    {
        return $this->templateType->hasTechnology($name);
    }

    /**
     * @inheritDoc
     */
    public function setTechnologies(array $technologies): static
    {
        $this->templateType->setTechnologies($technologies);

        return $this;
    }

    public function addTechnology(BuilderiusTemplateTechnologyInterface $technology): static
    {
        $this->templateType->addTechnology($technology);

        return $this;
    }

    public function setThemeDisabled(bool $themeDisabled): static
    {
        $this->templateType->setThemeDisabled($themeDisabled);

        return $this;
    }

    public function isThemeDisabled(): bool
    {
        return $this->templateType->isThemeDisabled();
    }
}