<?php

namespace Builderius\Bundle\ModuleBundle\RenderingCondition;

interface BuilderiusModuleRenderingConditionInterface
{
    public function getName(): string;

    public function setName(string $name): static;

    public function getLabel(): string;

    public function setLabel(string $label): static;

    public function getCategory(): string;

    public function setCategory(string $category): static;

    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): static;

    public function getExpression(): string;

    public function setExpression(string $expression): static;

    public function getGraphQLPath(): ?array;

    public function setGraphQLPath(array $graphqlPath): static;

    public function getOperators(): ?array;

    public function setOperators(array $operators): static;

    public function getWidgetType(): ?string;

    public function setWidgetType(string $widgetType): static;

    public function getPlaceholder(): ?string;

    public function setPlaceholder(string $placeholder): static;

    public function getValueList(): ?array;

    public function setValueList(array $valueList): static;

    // Widget configuration methods
    public function getWidgetConfig(): array;

    public function setWidgetConfig(array $widgetConfig): static;

    public function setOperatorWidget(string $operatorName, array $widgetConfig): static;

    public function getOperatorWidgets(): array;
    
    // Operator-specific expression methods
    public function addOperatorExpression(string $expression, array $operators): static;
    
    public function getOperatorExpressions(): array;
}