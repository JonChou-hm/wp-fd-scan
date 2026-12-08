<?php

namespace Builderius\Bundle\GraphQLBundle\EventListener;

use Builderius\Bundle\GraphQLBundle\Event\GraphQLQueryBeforeExecutionEvent;
use Builderius\GraphQL\Language\Parser;
use Builderius\GraphQL\Language\Source;

class GraphQLQueryBeforeExecutionRecursionEventListener
{
    private int $defaultDepth = 10;

    public function beforeQueryExecution(GraphQLQueryBeforeExecutionEvent $event): void
    {
        $query = $event->getQuery();
        if (is_string($query) && str_contains($query, '@recursive')) {
            $expandedQuery = $this->expandRecursiveDirectives($query);
            $event->setQuery($expandedQuery);
        }
    }

    private function expandRecursiveDirectives(string $query): string
    {
        $documentNode = Parser::parse(new Source($query, 'GraphQL'));
        $queryArray = $documentNode->toArray(true);

        // Process all operation definitions
        foreach ($queryArray['definitions'] as &$definition) {
            if ($definition['kind'] === 'OperationDefinition') {
                $definition['selectionSet'] = $this->processSelectionSet($definition['selectionSet']);
            }
        }

        return $this->arrayToGraphQL($queryArray);
    }

    private function processSelectionSet(array $selectionSet): array
    {
        if (!isset($selectionSet['selections'])) {
            return $selectionSet;
        }

        $newSelections = [];

        foreach ($selectionSet['selections'] as $selection) {
            $recursiveDirective = $this->findRecursiveDirective($selection);

            if ($recursiveDirective) {
                // Get recursion depth from directive
                $depth = $this->getDepthFromDirective($recursiveDirective);

                // Remove the @recursive directive from the selection
                $selection['directives'] = $this->removeDirective($selection['directives'], 'recursive');

                // Expand the recursive structure
                $expandedSelection = $this->expandRecursiveSelection($selection, $depth);
                $newSelections[] = $expandedSelection;
            } else {
                // Process nested selections recursively
                if (isset($selection['selectionSet'])) {
                    $selection['selectionSet'] = $this->processSelectionSet($selection['selectionSet']);
                }
                $newSelections[] = $selection;
            }
        }

        $selectionSet['selections'] = $newSelections;
        return $selectionSet;
    }

    private function expandRecursiveSelection(array $selection, int $depth): array
    {
        if ($depth <= 0 || !isset($selection['selectionSet'])) {
            return $selection;
        }

        // Create a deep copy of the current selection for nesting
        $nestedSelection = $this->deepCopySelection($selection);

        // Recursively expand the nested selection
        $nestedSelection = $this->expandRecursiveSelection($nestedSelection, $depth - 1);

        // Add the nested selection to the current selection's selectionSet
        $selection['selectionSet']['selections'][] = $nestedSelection;

        return $selection;
    }

    private function findRecursiveDirective(array $selection): ?array
    {
        if (!isset($selection['directives'])) {
            return null;
        }

        foreach ($selection['directives'] as $directive) {
            if ($directive['name']['value'] === 'recursive') {
                return $directive;
            }
        }

        return null;
    }

    private function getDepthFromDirective(array $directive): int
    {
        $depth = $this->defaultDepth;

        if (isset($directive['arguments'])) {
            foreach ($directive['arguments'] as $argument) {
                if ($argument['name']['value'] === 'depth') {
                    $value = $argument['value']['value'] ?? $this->defaultDepth;
                    $depth = max(1, min(20, intval($value))); // Clamp between 1 and 20
                    break;
                }
            }
        }

        return $depth;
    }

    private function removeDirective(array $directives, string $directiveName): array
    {
        return array_filter($directives, function($directive) use ($directiveName) {
            return $directive['name']['value'] !== $directiveName;
        });
    }

    private function deepCopySelection(array $selection): array
    {
        // Create a true deep copy to avoid reference issues
        return json_decode(json_encode($selection), true);
    }

    private function arrayToGraphQL(array $queryArray): string
    {
        // Convert the array back to GraphQL string
        return $this->generateGraphQLFromArray($queryArray);
    }

    private function generateGraphQLFromArray(array $data): string
    {
        if (isset($data['definitions'])) {
            $result = '';
            foreach ($data['definitions'] as $definition) {
                $result .= $this->generateDefinition($definition);
            }
            return trim($result);
        }

        return $this->generateNode($data);
    }

    private function generateDefinition(array $definition): string
    {
        $result = '';

        if ($definition['kind'] === 'OperationDefinition') {
            $result .= $definition['operation'] ?? 'query';

            if (isset($definition['name'])) {
                $result .= ' ' . $definition['name']['value'];
            }

            if (isset($definition['selectionSet'])) {
                $result .= ' ' . $this->generateSelectionSet($definition['selectionSet']);
            }
        }

        return $result;
    }

    private function generateSelectionSet(array $selectionSet): string
    {
        if (!isset($selectionSet['selections'])) {
            return '{}';
        }

        $result = "{\n";
        foreach ($selectionSet['selections'] as $selection) {
            $result .= $this->generateSelection($selection) . "\n";
        }
        $result .= "}";

        return $result;
    }

    private function generateSelection(array $selection): string
    {
        $result = '';

        // Add alias if present
        if (isset($selection['alias'])) {
            $result .= $selection['alias']['value'] . ': ';
        }

        // Add field name
        $result .= $selection['name']['value'];

        // Add arguments if present
        if (!empty($selection['arguments'])) {
            $result .= '(';
            $args = [];
            foreach ($selection['arguments'] as $arg) {
                $args[] = $arg['name']['value'] . ': ' . $this->generateValue($arg['value']);
            }
            $result .= implode(', ', $args);
            $result .= ')';
        }

        // Add directives if present (excluding recursive which should be removed)
        if (!empty($selection['directives'])) {
            foreach ($selection['directives'] as $directive) {
                $result .= ' @' . $directive['name']['value'];
                if (!empty($directive['arguments'])) {
                    $result .= '(';
                    $args = [];
                    foreach ($directive['arguments'] as $arg) {
                        $args[] = $arg['name']['value'] . ': ' . $this->generateValue($arg['value']);
                    }
                    $result .= implode(', ', $args);
                    $result .= ')';
                }
            }
        }

        // Add selection set if present
        if (isset($selection['selectionSet'])) {
            $result .= ' ' . $this->generateSelectionSet($selection['selectionSet']);
        }

        return $result;
    }

    private function generateValue(array $value): string
    {
        switch ($value['kind']) {
            case 'StringValue':
                return '"' . addslashes($value['value']) . '"';
            case 'IntValue':
            case 'FloatValue':
                return (string) $value['value'];
            case 'BooleanValue':
                return $value['value'] ? 'true' : 'false';
            case 'NullValue':
                return 'null';
            case 'EnumValue':
                return $value['value'];
            case 'ListValue':
                $values = array_map([$this, 'generateValue'], $value['values']);
                return '[' . implode(', ', $values) . ']';
            case 'ObjectValue':
                $fields = [];
                foreach ($value['fields'] as $field) {
                    $fields[] = $field['name']['value'] . ': ' . $this->generateValue($field['value']);
                }
                return '{' . implode(', ', $fields) . '}';
            default:
                return (string) ($value['value'] ?? '');
        }
    }

    private function generateNode(array $node): string
    {
        // Fallback method for any other node types
        return json_encode($node);
    }
}
