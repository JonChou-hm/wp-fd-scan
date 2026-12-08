<?php

namespace Builderius\Bundle\LayoutBundle\Model;

class BuilderiusLayoutDecorator implements BuilderiusLayoutInterface
{
    public function __construct(private BuilderiusLayoutInterface $layout)
    {
    }

    public function getName(): string
    {
        return $this->layout->getName();
    }

    public function setName(string $name): static
    {
        $this->layout->setName($name);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->layout->getLabel();
    }

    public function setLabel(string $label): static
    {
        $this->layout->setLabel($label);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->layout->getDescription();
    }

    public function setDescription(string $description): static
    {
        $this->layout->setDescription($description);

        return $this;
    }

    public function getTags(): array
    {
        return $this->layout->getTags();
    }

    public function setTags(array $tags): static
    {
        $this->layout->setTags($tags);

        return $this;
    }

    public function addTag(string $tag): static
    {
        $this->layout->addTag($tag);

        return $this;
    }

    public function getConfig(): array
    {
        return $this->layout->getConfig();
    }

    public function setConfig(array $config): static
    {
        $this->layout->setConfig($config);

        return $this;
    }

    public function getCategory(): string
    {
        return $this->layout->getCategory();
    }

    public function setCategory(string $category): static
    {
        $this->layout->setCategory($category);

        return $this;
    }

    public function getImage(): string
    {
        return $this->layout->getImage();
    }

    public function setImage(string $image): static
    {
        $this->layout->setImage($image);

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->layout->getTechnologies();
    }

    public function setTechnologies(array $technologies): static
    {
        $this->layout->setTechnologies($technologies);

        return $this;
    }

    public function addTechnology(string $technology): static
    {
        $this->layout->addTechnology($technology);

        return $this;
    }
}