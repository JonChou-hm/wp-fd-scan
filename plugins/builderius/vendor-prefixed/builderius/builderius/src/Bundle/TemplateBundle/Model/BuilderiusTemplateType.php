<?php

namespace Builderius\Bundle\TemplateBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusTemplateType extends ParameterBag implements BuilderiusTemplateTypeInterface
{
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const TECHNOLOGIES_FIELD = 'technologies';
    const THEME_DISABLED_FIELD = 'theme_disabled';

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, $label);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->get(self::LABEL_FIELD);
    }

    /**
     * @inheritDoc
     */
    public function getTechnologies(): array
    {
        return $this->get(self::TECHNOLOGIES_FIELD);
    }

    public function getTechnology(string $name): ?BuilderiusTemplateTechnologyInterface
    {
        if ($this->hasTechnology($name)) {
            return $this->getTechnologies()[$name];
        }

        return null;
    }

    public function hasTechnology(string $name): bool
    {
        return isset($this->getTechnologies()[$name]);
    }

    /**
     * @inheritDoc
     */
    public function setTechnologies(array $technologies): static
    {
        foreach ($technologies as $technology) {
            $this->addTechnology($technology);
        }

        return $this;
    }

    public function addTechnology(BuilderiusTemplateTechnologyInterface $technology): static
    {
        $technologies = $this->getTechnologies();
        if (!in_array($technology, $technologies)) {
            $technologies[$technology->getName()] = $technology;
            $this->set(self::TECHNOLOGIES_FIELD, $technologies);
        }

        return $this;
    }

    public function isThemeDisabled(): bool
    {
        return $this->get(self::THEME_DISABLED_FIELD, true);
    }

    public function setThemeDisabled(bool $themeDisabled): static
    {
        $this->set(self::THEME_DISABLED_FIELD, $themeDisabled);

        return $this;
    }
}