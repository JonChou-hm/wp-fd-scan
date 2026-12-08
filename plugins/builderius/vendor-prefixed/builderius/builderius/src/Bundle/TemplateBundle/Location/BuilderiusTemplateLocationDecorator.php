<?php

namespace Builderius\Bundle\TemplateBundle\Location;

class BuilderiusTemplateLocationDecorator implements BuilderiusTemplateLocationInterface
{
    public function __construct(private BuilderiusTemplateLocationInterface $location)
    {
    }

    public function getTemplateTypes(): array
    {
        return $this->location->getTemplateTypes();
    }

    public function setTemplateTypes(array $templateTypes): static
    {
        $this->location->setTemplateTypes($templateTypes);

        return $this;
    }

    public function addTemplateType(string $templateType): static
    {
        $this->location->addTemplateType($templateType);

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->location->getTechnologies();
    }

    public function getName(): string
    {
        return $this->location->getName();
    }

    public function setName(string $name): static
    {
        $this->location->setName($name);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->location->getLabel();
    }

    public function setLabel(string $label): static
    {
        $this->location->setLabel($label);

        return $this;
    }

    public function getSortOrder(): int
    {
        return $this->location->getSortOrder();
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->location->setSortOrder($sortOrder);

        return $this;
    }

    public function isValidWithoutConditions(): bool
    {
        return $this->location->isValidWithoutConditions();
    }

    public function setValidWithoutConditions(bool $validWithoutConditions): static
    {
        $this->location->setValidWithoutConditions($validWithoutConditions);

        return $this;
    }

    public function getExpression(): string
    {
        return $this->location->getExpression();
    }

    public function setExpression(string $expression): static
    {
        $this->location->setExpression($expression);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getConditions(): array
    {
        return $this->location->getConditions();
    }

    public function getCondition(string $name): ?BuilderiusTemplateLocationConditionInterface
    {
        return $this->location->getCondition($name);
    }

    public function addCondition(BuilderiusTemplateLocationConditionInterface $condition): static
    {
        $this->location->addCondition($condition);

        return $this;
    }

    public function ignoreIfNoConditions(): bool
    {
        return $this->location->ignoreIfNoConditions();
    }

    public function setIgnoreIfNoConditions(bool $ignore): static
    {
        $this->location->setIgnoreIfNoConditions($ignore);

        return $this;
    }
}