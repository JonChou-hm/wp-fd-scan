<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;

interface DynamicDataHelperInterface extends ConditionAwareInterface
{
    public function getName(): string;

    public function setName(string $name): static;


    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): static;

    public function getGraphQLPath(): array;

    public function setGraphQLPath(array $graphqlPath): static;

    public function getExpression(): string;

    public function setExpression(string $expression): static;

    public function isEscaped(): bool;

    public function setIsEscaped(bool $isEscaped = true): static;

    /**
     * @return DynamicDataHelperArgumentInterface[]
     */
    public function getArguments(): array;

    public function setArguments(array $arguments): static;

    public function addArgument(DynamicDataHelperArgumentInterface $argument): static;

    public function getType(): string;

    public function setType(string $type): static;

    public function getGroup(): string;

    public function setGroup(string $group): static;
}