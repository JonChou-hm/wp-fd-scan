<?php

namespace Builderius\Bundle\ModuleBundle\RenderingCondition;

use Builderius\Bundle\TemplateBundle\Location\Provider\LocationConditionArgumentsProviderInterface;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusModuleRenderingCondition extends ParameterBag implements BuilderiusModuleRenderingConditionInterface
{
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const CATEGORY_FIELD = 'category';
    const SORT_ORDER_FIELD = 'sortOrder';
    const EXPRESSION_FIELD = 'expression';
    const GRAPHQL_PATH_FIELD = 'graphqlPath';
    const OPERATORS_FIELD = 'operators';
    const WIDGET_TYPE_FIELD = 'widgetType';
    const PLACEHOLDER_FIELD = 'placeholder';
    const VALUE_LIST_FIELD = 'valueList';
    const VALUE_LIST_PROVIDER_FIELD = 'valueListProvider';
    const WIDGET_CONFIG_FIELD = 'widget_config';
    const OPERATOR_WIDGETS_FIELD = 'operator_widgets';
    const OPERATOR_EXPRESSIONS_FIELD = 'operator_expressions';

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
        return $this->get(self::LABEL_FIELD);
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, $label);

        return $this;
    }

    public function getCategory(): string
    {
        return $this->get(self::CATEGORY_FIELD);
    }

    public function setCategory(string $category): static
    {
        $this->set(self::CATEGORY_FIELD, $category);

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

    public function getGraphQLPath(): ?array
    {
        return $this->get(self::GRAPHQL_PATH_FIELD);
    }

    public function setGraphQLPath(array $graphqlPath): static
    {
        $this->set(self::GRAPHQL_PATH_FIELD, $graphqlPath);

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

    public function getWidgetType(): ?string
    {
        return $this->get(self::WIDGET_TYPE_FIELD);
    }

    public function setWidgetType(string $widgetType): static
    {
        $this->set(self::WIDGET_TYPE_FIELD, $widgetType);

        return $this;
    }

    public function getPlaceholder(): ?string
    {
        return $this->get(self::PLACEHOLDER_FIELD);
    }

    public function setPlaceholder(string $placeholder): static
    {
        $this->set(self::PLACEHOLDER_FIELD, $placeholder);

        return $this;
    }

    public function getValueList(): ?array
    {
        if ($possibleArguments = $this->get(self::VALUE_LIST_FIELD)) {
            return $possibleArguments;
        } elseif ($possibleArgumentsProvider = $this->get(self::VALUE_LIST_PROVIDER_FIELD)) {
            return $possibleArgumentsProvider->getArguments();
        }

        return [];
    }

    public function setValueList(array $valueList): static
    {
        $this->set(self::VALUE_LIST_FIELD, $valueList);

        return $this;
    }

    public function setValueListProvider(LocationConditionArgumentsProviderInterface $valueListProvider): static
    {
        $this->set(self::VALUE_LIST_PROVIDER_FIELD, $valueListProvider);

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
    
    public function setOperatorWidgetValueListProvider(string $operatorName, LocationConditionArgumentsProviderInterface $provider): static
    {
        $operatorWidgets = $this->get(self::OPERATOR_WIDGETS_FIELD, []);
        
        if (isset($operatorWidgets[$operatorName])) {
            $operatorWidgets[$operatorName]['config']['valueList'] = $provider->getArguments();
            // Remove any valueListProvider reference
            unset($operatorWidgets[$operatorName]['config']['valueListProvider']);
            $this->set(self::OPERATOR_WIDGETS_FIELD, $operatorWidgets);
        }
        
        return $this;
    }

    public function getOperatorWidgets(): array
    {
        return $this->get(self::OPERATOR_WIDGETS_FIELD, []);
    }
    
    public function addOperatorExpression(string $expression, array $operators): static
    {
        $operatorExpressions = $this->get(self::OPERATOR_EXPRESSIONS_FIELD, []);
        foreach ($operators as $operator) {
            $operatorExpressions[$operator] = $expression;
        }
        $this->set(self::OPERATOR_EXPRESSIONS_FIELD, $operatorExpressions);
        return $this;
    }
    
    public function getOperatorExpressions(): array
    {
        return $this->get(self::OPERATOR_EXPRESSIONS_FIELD, []);
    }
}