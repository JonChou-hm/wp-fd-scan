<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplateType;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateTechnologyInterface;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateTypeInterface;

class BuilderiusTemplateTypesProvider implements BuilderiusTemplateTypesProviderInterface
{
    /**
     * @var BuilderiusTemplateTypeInterface[]
     */
    private array $templateTypes = [];

    /**
     * @var BuilderiusTemplateTechnologyInterface[]
     */
    private array $templateTechnologies = [];

    private array $templateTypesByTechnologies = [];

    public function addType(BuilderiusTemplateTypeInterface $type): static
    {
        if (!in_array($type, $this->templateTypes)) {
            $this->templateTypes[$type->getName()] = $type;
        }
        foreach ($type->getTechnologies() as $technology) {
            $this->templateTechnologies[$technology->getName()] = $technology;
            $this->templateTypesByTechnologies[$technology->getName()][$type->getName()] = $type;
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getTypes(): array
    {
        return $this->templateTypes;
    }

    public function getType(string $name): ?BuilderiusTemplateTypeInterface
    {
        if ($this->hasType($name)) {
            return $this->templateTypes[$name];
        }

        return null;
    }

    public function hasType(string $name): bool
    {
        return isset($this->templateTypes[$name]);
    }

    /**
     * @inheritDoc
     */
    public function getTypesWithTechnology(string $technology): array
    {
        if (isset($this->templateTypesByTechnologies[$technology])) {
            return $this->templateTypesByTechnologies[$technology];
        }

        return [];
    }

    /**
     * @inheritDoc
     */
    public function getTechnologies(): array
    {
        return $this->templateTechnologies;
    }
}