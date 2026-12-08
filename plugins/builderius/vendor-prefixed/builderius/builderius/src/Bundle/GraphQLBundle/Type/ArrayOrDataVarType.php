<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\ListValueNode;
use Builderius\GraphQL\Language\AST\Node;
use Builderius\GraphQL\Language\AST\StringValueNode;
use Builderius\GraphQL\Type\Definition\ScalarType;

class ArrayOrDataVarType extends ScalarType
{
    public $name = 'ArrayOrDataVar';
    public $description = 'array|"{{localDataVar}}"|"[[globalDataVar]]"';

    public function serialize($value)
    {
        return is_array($value) ?
            $value :
            (
                is_string($value) && (
                    (str_contains($value, '[[') && strpos($value, ']]')) ||
                    (str_contains($value, '{{') && strpos($value, '}}'))
                ) !== false ?
                $value :
                null
            );
    }

    public function parseValue($value) : mixed
    {
        return is_array($value) ?
            $value :
            (
                is_string($value) && (
                    (str_contains($value, '[[') && strpos($value, ']]')) ||
                    (str_contains($value, '{{') && strpos($value, '}}'))
                ) !== false ?
                $value :
                null
            );
    }

    /**
     * @throws Error
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): mixed
    {
        if ($valueNode instanceof StringValueNode) {
            $number = filter_var($valueNode->value, FILTER_VALIDATE_INT);
            if ($number !== false) {
                return (int)$valueNode->value;
            } elseif ((str_contains($valueNode->value, '[[') && str_contains($valueNode->value, ']]'))) {
                return $valueNode->value;
            } elseif ((str_contains($valueNode->value, '{{') && str_contains($valueNode->value, '}}'))) {
                return $valueNode->value;
            } elseif ($valueNode->value === '') {
                return null;
            }
        } elseif ($valueNode instanceof ListValueNode) {
            $value = [];
            foreach ($valueNode->values as $node) {
                $value[] = $node->value;
            }

            return $value;
        }
        // Intentionally without message, as all information already in wrapped Exception
        throw new Error();
    }
}
