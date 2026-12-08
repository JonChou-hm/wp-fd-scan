<?php

namespace Builderius\Bundle\TemplateBundle\Location;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusTemplateLocation extends ParameterBag implements
    BuilderiusTemplateLocationInterface
{
    const TEMPLATE_TYPES_FIELD = 'template_types';
    const TECHNOLOGIES_FIELD = 'technologies';
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const SORT_ORDER_FIELD = 'sort_order';
    const VALID_WITHOUT_CONDITIONS_FIELD = 'valid_without_conditions';
    const CATEGORY_FIELD = 'category';
    const EXPRESSION_FIELD = 'expression';
    const CONDITIONS_FIELD = 'conditions';
    const IGNORE_IF_NO_CONDITIONS_FIELD = 'ignore_if_no_conditions';

    public function getTemplateTypes(): array
    {
        return $this->get(self::TEMPLATE_TYPES_FIELD, ['regular', 'hook']);
    }

    public function setTemplateTypes(array $templateTypes): static
    {
        $this->set(self::TEMPLATE_TYPES_FIELD, $templateTypes);

        return $this;
    }

    public function addTemplateType(string $templateType): static
    {
        $templateTypes = $this->getTemplateTypes();
        if (!in_array($templateType, $templateTypes)) {
            $templateTypes[] = $templateType;
            $this->set(self::TEMPLATE_TYPES_FIELD, $templateTypes);
        }

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->get(self::TECHNOLOGIES_FIELD, ['html']);
    }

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

    public function getSortOrder(): int
    {
        return $this->get(self::SORT_ORDER_FIELD, 10);
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->set(self::SORT_ORDER_FIELD, $sortOrder);

        return $this;
    }

    public function isValidWithoutConditions(): bool
    {
        return $this->get(self::VALID_WITHOUT_CONDITIONS_FIELD, true);
    }

    public function setValidWithoutConditions(bool $validWithoutConditions): static
    {
        $this->set(self::VALID_WITHOUT_CONDITIONS_FIELD, $validWithoutConditions);

        return $this;
    }

    public function getExpression(): string
    {
        return $this->get(self::EXPRESSION_FIELD);
    }

    public function setExpression(string $expression): static
    {
        $this->set(self::EXPRESSION_FIELD, $expression);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getConditions(): array
    {
        return $this->get(self::CONDITIONS_FIELD, []);
    }

    public function getCondition(string $name): ?BuilderiusTemplateLocationConditionInterface
    {
        if (isset($this->getConditions()[$name])) {
            return $this->getConditions()[$name];
        }

        return null;
    }

    public function addCondition(BuilderiusTemplateLocationConditionInterface $condition): static
    {
        if (in_array($this, $condition->getLocations())) {
            $condition->addLocation($this->getName());
        }
        $conditions = $this->getConditions();
        $conditions[$condition->getName()] = $condition;
        $this->set(self::CONDITIONS_FIELD, $conditions);
        
        return $this;
    }

    public function ignoreIfNoConditions(): bool
    {
        return (bool)$this->get(self::IGNORE_IF_NO_CONDITIONS_FIELD, false);
    }

    public function setIgnoreIfNoConditions(bool $ignore): static
    {
        $this->set(self::IGNORE_IF_NO_CONDITIONS_FIELD, $ignore);

        return $this;
    }
}
