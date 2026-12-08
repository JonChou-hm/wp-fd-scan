<?php

namespace Builderius\Bundle\TemplateBundle\Location;

use Builderius\Bundle\TemplateBundle\Location\Provider\LocationConditionArgumentsProviderInterface;

class BuilderiusTemplateLocationConditionDecorator implements BuilderiusTemplateLocationConditionInterface
{
    public function __construct(private BuilderiusTemplateLocationConditionInterface $condition)
    {
    }

    public function getName(): string
    {
        return $this->condition->getName();
    }

    public function setName(string $name): static
    {
        $this->condition->setName($name);
        return $this;
    }

    public function getLabel(): string
    {
        return $this->condition->getLabel();
    }

    public function setLabel(string $label): static
    {
        $this->condition->setLabel($label);
        return $this;
    }

    public function getLocations(): array
    {
        return $this->condition->getLocations();
    }

    public function setLocations(array $locations): static
    {
        $this->condition->setLocations($locations);
        return $this;
    }

    public function addLocation(string $location): static
    {
        $this->condition->addLocation($location);
        return $this;
    }

    public function getExpression(): string
    {
        return $this->condition->getExpression();
    }

    public function setExpression(string $expression): static
    {
        $this->condition->setExpression($expression);
        return $this;
    }

    public function getArgument(): ?string
    {
        return $this->condition->getArgument();
    }

    public function setArgument(string $argument): static
    {
        $this->condition->setArgument($argument);
        return $this;
    }

    public function getPossibleArguments(): ?array
    {
        return $this->condition->getPossibleArguments();
    }

    public function setPossibleArguments(array $possibleArguments): static
    {
        $this->condition->setPossibleArguments($possibleArguments);
        return $this;
    }

    public function getPossibleArgumentsProviders(): array
    {
        return $this->condition->getPossibleArgumentsProviders();
    }

    public function setPossibleArgumentsProvider(LocationConditionArgumentsProviderInterface $possibleArgumentsProvider, array $operators = []): static
    {
        $this->condition->setPossibleArgumentsProvider($possibleArgumentsProvider, $operators);
        return $this;
    }

    public function addPossibleArgumentsProvider(LocationConditionArgumentsProviderInterface $provider, array $operators = []): static
    {
        $this->condition->addPossibleArgumentsProvider($provider, $operators);
        return $this;
    }

    public function addLocationSpecificProvider(string $location, LocationConditionArgumentsProviderInterface $provider, array $operators = []): static
    {
        $this->condition->addLocationSpecificProvider($location, $provider, $operators);
        return $this;
    }

    public function getPossibleArgumentsForOperator(string $operatorName): ?array
    {
        return $this->condition->getPossibleArgumentsForOperator($operatorName);
    }

    public function getPossibleArgumentsForOperatorAndLocation(string $operatorName, string $currentLocation): ?array
    {
        return $this->condition->getPossibleArgumentsForOperatorAndLocation($operatorName, $currentLocation);
    }

    public function isAllLocations(): bool
    {
        return $this->condition->isAllLocations();
    }

    public function setAllLocations(bool $allLocations = false): static
    {
        $this->condition->setAllLocations($allLocations);
        return $this;
    }

    public function getOperators(): ?array
    {
        return $this->condition->getOperators();
    }

    public function setOperators(array $operators): static
    {
        $this->condition->setOperators($operators);
        return $this;
    }

    public function getWidgetType(): ?string
    {
        return $this->condition->getWidgetType();
    }

    public function setWidgetType(string $widgetType): static
    {
        $this->condition->setWidgetType($widgetType);
        return $this;
    }

    public function getWidgetConfig(): array
    {
        return $this->condition->getWidgetConfig();
    }

    public function setWidgetConfig(array $widgetConfig): static
    {
        $this->condition->setWidgetConfig($widgetConfig);
        return $this;
    }

    public function setOperatorWidget(string $operatorName, array $widgetConfig): static
    {
        $this->condition->setOperatorWidget($operatorName, $widgetConfig);
        return $this;
    }

    public function getOperatorWidgets(): array
    {
        return $this->condition->getOperatorWidgets();
    }

    public function setOperatorProvider(string $operatorName, string $providerId): static
    {
        $this->condition->setOperatorProvider($operatorName, $providerId);
        return $this;
    }

    public function getOperatorProviders(): array
    {
        return $this->condition->getOperatorProviders();
    }

    public function getOperatorExpressions(): array
    {
        return $this->condition->getOperatorExpressions();
    }

    public function addOperatorExpression(string $expression, array $operators = []): static
    {
        $this->condition->addOperatorExpression($expression, $operators);
        return $this;
    }

    public function getOperatorExpression(string $operatorName): ?string
    {
        return $this->condition->getOperatorExpression($operatorName);
    }

    public function setOperatorExpressions(array $operatorExpressions): static
    {
        $this->condition->setOperatorExpressions($operatorExpressions);
        return $this;
    }

    public function getCategory(): string
    {
        return $this->condition->getCategory();
    }

    public function setCategory(string $category): static
    {
        $this->condition->setCategory($category);
        return $this;
    }

    public function getSortOrder(): int
    {
        return $this->condition->getSortOrder();
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->condition->setSortOrder($sortOrder);
        return $this;
    }
}