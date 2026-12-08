<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

abstract class AbstractBuilderiusTemplateContentProvider implements BuilderiusTemplateContentProviderInterface
{
    protected array $technologies = [];

    public function getTechnologies(): array
    {
        return $this->technologies;
    }

    public function setTechnologies(array $technologies): static
    {
        $this->technologies = $technologies;

        return $this;
    }

    public function addTechnology(string $technology): static
    {
        if (!in_array($technology, $this->technologies)) {
            $this->technologies[] = $technology;
        }

        return $this;
    }
}