<?php

namespace Builderius\Bundle\LayoutBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusLayout extends ParameterBag implements BuilderiusLayoutInterface
{
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const DESCRIPTION_FIELD = 'description';
    const TAGS_FIELD = 'tags';
    const CONFIG_FIELD = 'config';
    const CATEGORY_FIELD = 'category';
    const IMAGE_FIELD = 'image';
    const TECHNOLOGIES_FIELD = 'technologies';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getLabel(): string
    {
        return __($this->get(self::LABEL_FIELD), 'builderius');
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, $label);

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

    public function getTags(): array
    {
        return $this->get(self::TAGS_FIELD, []);
    }

    public function setTags(array $tags): static
    {
        $this->set(self::TAGS_FIELD, $tags);

        return $this;
    }

    public function addTag(string $tag): static
    {
        $tags = $this->getTags();
        if (!in_array($tag, $tags)) {
            $tags[] = $tag;
            $this->set(self::TAGS_FIELD, $tags);
        }

        return $this;
    }

    public function getConfig(): array
    {
        return $this->get(self::CONFIG_FIELD, []);
    }

    public function setConfig(array $config): static
    {
        $this->set(self::CONFIG_FIELD, $config);

        return $this;
    }

    public function getCategory(): string
    {
        return $this->get(self::CATEGORY_FIELD);
    }

    public function setCategory(string $category): static
    {
        $this->set(self::CATEGORY_FIELD, $category);

        return $this;
    }

    public function getImage(): string
    {
        return $this->get(self::IMAGE_FIELD);
    }

    public function setImage(string $image): static
    {
        $this->set(self::IMAGE_FIELD, $image);

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->get(self::TECHNOLOGIES_FIELD, []);
    }

    public function setTechnologies(array $technologies): static
    {
        $this->set(self::TECHNOLOGIES_FIELD, $technologies);

        return $this;
    }

    public function addTechnology(string $technology): static
    {
        $technologies = $this->getTechnologies();
        if (!in_array($technology, $technologies)) {
            $technologies[] = $technology;
            $this->set(self::TECHNOLOGIES_FIELD, $technologies);
        }

        return $this;
    }
}
