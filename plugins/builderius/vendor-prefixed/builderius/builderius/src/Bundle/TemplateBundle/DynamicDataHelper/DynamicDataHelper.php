<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareTrait;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class DynamicDataHelper extends ParameterBag implements DynamicDataHelperInterface
{
    use ConditionAwareTrait;

    const NAME_FIELD = 'name';
    const SORT_ORDER_FIELD = 'sortOrder';
    const EXPRESSION_FIELD = 'expression';
    const ESCAPED_FIELD = 'escaped';
    const TYPE_FIELD = 'type';
    const GROUP_FIELD = 'group';
    const GRAPHQL_PATH_FIELD = 'graphqlPath';
    const ARGUMENTS_FIELD = 'args';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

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

    public function getExpression(): string
    {
        return $this->get(self::EXPRESSION_FIELD);
    }

    public function setExpression(string $expression): static
    {
        $this->set(self::EXPRESSION_FIELD, $expression);

        return $this;
    }

    public function isEscaped(): bool
    {
        return $this->get(self::ESCAPED_FIELD, true);
    }

    public function setIsEscaped(bool $isEscaped = true): static
    {
        $this->set(self::EXPRESSION_FIELD, $isEscaped);

        return $this;
    }

    public function getGraphQLPath(): array
    {
        return $this->get(self::GRAPHQL_PATH_FIELD, (object)[]);
    }

    public function setGraphQLPath(array $graphqlPath): static
    {
        $this->set(self::GRAPHQL_PATH_FIELD, $graphqlPath);

        return $this;
    }

    public function getArguments(): array
    {
        return $this->get(self::ARGUMENTS_FIELD, []);
    }

    public function setArguments(array $arguments): static
    {
        $this->set(self::ARGUMENTS_FIELD, $arguments);

        return $this;
    }

    public function addArgument(DynamicDataHelperArgumentInterface $argument): static
    {
        $args = $this->getArguments();
        $args[$argument->getName()] = $argument;
        $this->setArguments($args);

        return $this;
    }

    public function getType(): string
    {
        return $this->get(self::TYPE_FIELD, 'scalar');
    }

    public function setType(string $type): static
    {
        $this->set(self::TYPE_FIELD, $type);

        return $this;
    }

    public function getGroup(): string
    {
        return $this->get(self::GROUP_FIELD, 'general');
    }

    public function setGroup(string $group): static
    {
        $this->set(self::GROUP_FIELD, $group);

        return $this;
    }
}