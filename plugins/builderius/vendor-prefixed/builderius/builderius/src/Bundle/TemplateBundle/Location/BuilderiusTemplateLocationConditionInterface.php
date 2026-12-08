<?php

namespace Builderius\Bundle\TemplateBundle\Location;

use Builderius\Bundle\TemplateBundle\Location\Provider\LocationConditionArgumentsProviderInterface;

interface BuilderiusTemplateLocationConditionInterface
{
    public function getName(): string;

    public function setName(string $name): static;

    public function getLabel(): string;

    public function setLabel(string $label): static;

    public function getLocations(): array;

    public function setLocations(array $locations): static;

    public function addLocation(string $location): static;

    public function getExpression(): string;

    public function setExpression(string $expression): static;

    public function getArgument(): ?string;

    public function setArgument(string $argument): static;

    public function getPossibleArguments(): ?array;

    public function setPossibleArguments(array $possibleArguments): static;

    public function getPossibleArgumentsProviders(): array;

    public function setPossibleArgumentsProvider(LocationConditionArgumentsProviderInterface $possibleArgumentsProvider, array $operators = []): static;

    public function addPossibleArgumentsProvider(LocationConditionArgumentsProviderInterface $provider, array $operators = []): static;

    public function addLocationSpecificProvider(string $location, LocationConditionArgumentsProviderInterface $provider, array $operators = []): static;

    public function getPossibleArgumentsForOperator(string $operatorName): ?array;

    public function getPossibleArgumentsForOperatorAndLocation(string $operatorName, string $currentLocation): ?array;

    public function isAllLocations(): bool;

    public function setAllLocations(bool $allLocations = false): static;

    public function getOperators(): ?array;

    public function setOperators(array $operators): static;

    // Widget-related methods
    public function getWidgetType(): ?string;

    public function setWidgetType(string $widgetType): static;

    public function getWidgetConfig(): array;

    public function setWidgetConfig(array $widgetConfig): static;

    public function setOperatorWidget(string $operatorName, array $widgetConfig): static;

    public function getOperatorWidgets(): array;

    public function setOperatorProvider(string $operatorName, string $providerId): static;

    public function getOperatorProviders(): array;

    public function getOperatorExpressions(): array;

    public function addOperatorExpression(string $expression, array $operators = []): static;

    public function getOperatorExpression(string $operatorName): ?string;

    public function setOperatorExpressions(array $operatorExpressions): static;

    public function getCategory(): string;

    public function setCategory(string $category): static;

    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): static;
}
