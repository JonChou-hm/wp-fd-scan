<?php

namespace Builderius\Bundle\TemplateBundle\Location;

use Builderius\Bundle\TemplateBundle\Location\Provider\LocationConditionArgumentsProviderInterface;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusTemplateLocationCondition extends ParameterBag implements
    BuilderiusTemplateLocationConditionInterface
{
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const LOCATIONS_FIELD = 'locations';
    const EXPRESSION_FIELD = 'expression';
    const ARGUMENT_FIELD = 'argument';
    const POSSIBLE_ARGUMENTS_PROVIDERS_FIELD = 'possible_arguments_providers';
    const POSSIBLE_ARGUMENTS_FIELD = 'possible_arguments';
    const ALL_LOCATIONS_FIELD = 'all_locations';
    const OPERATORS_FIELD = 'operators';
    const WIDGET_TYPE_FIELD = 'widget_type';
    const WIDGET_CONFIG_FIELD = 'widget_config';
    const OPERATOR_WIDGETS_FIELD = 'operator_widgets';
    const OPERATOR_PROVIDERS_FIELD = 'operator_providers';
    const OPERATOR_EXPRESSIONS_FIELD = 'operator_expressions';
    const CATEGORY_FIELD = 'category';
    const SORT_ORDER_FIELD = 'sort_order';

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

    public function getLocations(): array
    {
        return $this->get(self::LOCATIONS_FIELD, []);
    }

    public function setLocations(array $locations): static
    {
        $this->set(self::LOCATIONS_FIELD, $locations);
        return $this;
    }

    public function addLocation(string $location): static
    {
        $locations = $this->getLocations();
        if (!in_array($location, $locations)) {
            $locations[] = $location;
        }
        $this->set(self::LOCATIONS_FIELD, $locations);
        return $this;
    }

    public function getExpression(): string
    {
        $expression = $this->get(self::EXPRESSION_FIELD);
        if ($this->getArgument() && str_contains($expression, 'argument')) {
            return str_replace('argument', $this->getArgument(), $expression);
        }
        return $expression;
    }

    public function setExpression(string $expression): static
    {
        $this->set(self::EXPRESSION_FIELD, $expression);
        return $this;
    }

    public function getArgument(): ?string
    {
        return $this->get(self::ARGUMENT_FIELD);
    }

    public function setArgument(string $argument): static
    {
        $this->set(self::ARGUMENT_FIELD, $argument);
        return $this;
    }

    public function getPossibleArguments(): ?array
    {
        if ($possibleArguments = $this->get(self::POSSIBLE_ARGUMENTS_FIELD)) {
            return $possibleArguments;
        }

        // Check all providers - return first non-empty result
        $providers = $this->getPossibleArgumentsProviders();
        foreach ($providers as $providerData) {
            $arguments = $providerData['provider']->getArguments();
            if (!empty($arguments)) {
                return $arguments;
            }
        }

        return null;
    }

    public function setPossibleArguments(array $possibleArguments): static
    {
        $this->set(self::POSSIBLE_ARGUMENTS_FIELD, $possibleArguments);
        return $this;
    }

    public function getPossibleArgumentsProviders(): array
    {
        return $this->get(self::POSSIBLE_ARGUMENTS_PROVIDERS_FIELD, []);
    }

    public function setPossibleArgumentsProvider(LocationConditionArgumentsProviderInterface $possibleArgumentsProvider, array $operators = []): static
    {
        // Reset providers and set new one
        $this->set(self::POSSIBLE_ARGUMENTS_PROVIDERS_FIELD, [
            [
                'provider' => $possibleArgumentsProvider,
                'operators' => $operators
            ]
        ]);
        return $this;
    }

    public function addPossibleArgumentsProvider(LocationConditionArgumentsProviderInterface $provider, array $operators = []): static
    {
        $providers = $this->getPossibleArgumentsProviders();
        $providers[] = [
            'provider' => $provider,
            'operators' => $operators
        ];
        $this->set(self::POSSIBLE_ARGUMENTS_PROVIDERS_FIELD, $providers);
        return $this;
    }

    public function addLocationSpecificProvider(string $location, LocationConditionArgumentsProviderInterface $provider, array $operators = []): static
    {
        $providers = $this->getPossibleArgumentsProviders();
        $providers[] = [
            'provider' => $provider,
            'operators' => $operators,
            'location' => $location
        ];
        $this->set(self::POSSIBLE_ARGUMENTS_PROVIDERS_FIELD, $providers);
        return $this;
    }

    public function getPossibleArgumentsForOperator(string $operatorName): ?array
    {
        // First check static arguments
        if ($possibleArguments = $this->get(self::POSSIBLE_ARGUMENTS_FIELD)) {
            return $possibleArguments;
        }

        // Then check providers
        $providers = $this->getPossibleArgumentsProviders();
        foreach ($providers as $providerData) {
            $providerOperators = $providerData['operators'];

            // If no operators specified, provider applies to all operators
            // If operators specified, check if current operator is in the list
            if (empty($providerOperators) || in_array($operatorName, $providerOperators)) {
                $arguments = $providerData['provider']->getArguments();
                if (!empty($arguments)) {
                    return $arguments;
                }
            }
        }

        return null;
    }

    public function getPossibleArgumentsForOperatorAndLocation(string $operatorName, string $currentLocation): ?array
    {
        // First check static arguments
        if ($possibleArguments = $this->get(self::POSSIBLE_ARGUMENTS_FIELD)) {
            return $possibleArguments;
        }

        // Then check providers - prioritize location-specific ones
        $providers = $this->getPossibleArgumentsProviders();

        // First try to find a location-specific provider
        foreach ($providers as $providerData) {
            $providerOperators = $providerData['operators'];
            $providerLocation = $providerData['location'] ?? null;

            // Check if this provider is for the current location
            if ($providerLocation === $currentLocation) {
                // If no operators specified, provider applies to all operators
                // If operators specified, check if current operator is in the list
                if (empty($providerOperators) || in_array($operatorName, $providerOperators)) {
                    // Return whatever the location-specific provider returns,
                    // even if it's an empty array - don't fall back to general providers
                    return $providerData['provider']->getArguments();
                }
            }
        }

        // If no location-specific provider found, fall back to general providers
        foreach ($providers as $providerData) {
            $providerOperators = $providerData['operators'];
            $providerLocation = $providerData['location'] ?? null;

            // Skip location-specific providers (already checked above)
            if ($providerLocation !== null) {
                continue;
            }

            // If no operators specified, provider applies to all operators
            // If operators specified, check if current operator is in the list
            if (empty($providerOperators) || in_array($operatorName, $providerOperators)) {
                $arguments = $providerData['provider']->getArguments();
                if (!empty($arguments)) {
                    return $arguments;
                }
            }
        }

        return null;
    }

    public function isAllLocations(): bool
    {
        return (bool)$this->get(self::ALL_LOCATIONS_FIELD, false);
    }

    public function setAllLocations(bool $allLocations = false): static
    {
        $this->set(self::ALL_LOCATIONS_FIELD, $allLocations);
        return $this;
    }

    public function getOperators(): ?array
    {
        return $this->get(self::OPERATORS_FIELD);
    }

    public function setOperators(array $operators): static
    {
        $this->set(self::OPERATORS_FIELD, $operators);
        return $this;
    }

    // WIDGET-RELATED METHODS

    public function getWidgetType(): ?string
    {
        return $this->get(self::WIDGET_TYPE_FIELD);
    }

    public function setWidgetType(string $widgetType): static
    {
        $this->set(self::WIDGET_TYPE_FIELD, $widgetType);
        return $this;
    }

    public function getWidgetConfig(): array
    {
        return $this->get(self::WIDGET_CONFIG_FIELD, []);
    }

    public function setWidgetConfig(array $widgetConfig): static
    {
        $this->set(self::WIDGET_CONFIG_FIELD, $widgetConfig);
        return $this;
    }

    public function setOperatorWidget(string $operatorName, array $widgetConfig): static
    {
        $operatorWidgets = $this->get(self::OPERATOR_WIDGETS_FIELD, []);
        $operatorWidgets[$operatorName] = $widgetConfig;
        $this->set(self::OPERATOR_WIDGETS_FIELD, $operatorWidgets);
        return $this;
    }

    public function getOperatorWidgets(): array
    {
        return $this->get(self::OPERATOR_WIDGETS_FIELD, []);
    }

    public function setOperatorProvider(string $operatorName, string $providerId): static
    {
        $operatorProviders = $this->get(self::OPERATOR_PROVIDERS_FIELD, []);
        $operatorProviders[$operatorName] = $providerId;
        $this->set(self::OPERATOR_PROVIDERS_FIELD, $operatorProviders);
        return $this;
    }

    public function getOperatorProviders(): array
    {
        return $this->get(self::OPERATOR_PROVIDERS_FIELD, []);
    }

    /**
     * Get operator-specific expressions
     */
    public function getOperatorExpressions(): array
    {
        return $this->get(self::OPERATOR_EXPRESSIONS_FIELD, []);
    }

    /**
     * Add expression for multiple operators (like addPossibleArgumentsProvider)
     */
    public function addOperatorExpression(string $expression, array $operators = []): static
    {
        $operatorExpressions = $this->getOperatorExpressions();
        $operatorExpressions[] = [
            'expression' => $expression,
            'operators' => $operators
        ];
        $this->set(self::OPERATOR_EXPRESSIONS_FIELD, $operatorExpressions);
        return $this;
    }

    /**
     * Get expression for a specific operator
     */
    public function getOperatorExpression(string $operatorName): ?string
    {
        $operatorExpressions = $this->getOperatorExpressions();

        foreach ($operatorExpressions as $expressionData) {
            $operators = $expressionData['operators'] ?? [];

            // If no operators specified, expression applies to all operators
            // If operators specified, check if current operator is in the list
            if (empty($operators) || in_array($operatorName, $operators)) {
                return $expressionData['expression'];
            }
        }

        return null;
    }

    /**
     * Set operator expressions using the new pattern
     */
    public function setOperatorExpressions(array $operatorExpressions): static
    {
        $this->set(self::OPERATOR_EXPRESSIONS_FIELD, $operatorExpressions);
        return $this;
    }

    public function getCategory(): string
    {
        return $this->get(self::CATEGORY_FIELD, 'general');
    }

    public function setCategory(string $category): static
    {
        $this->set(self::CATEGORY_FIELD, $category);
        return $this;
    }

    public function getSortOrder(): int
    {
        return (int)$this->get(self::SORT_ORDER_FIELD, 1000);
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->set(self::SORT_ORDER_FIELD, $sortOrder);
        return $this;
    }
}
