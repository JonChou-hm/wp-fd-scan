<?php

namespace Builderius\Bundle\GraphQLBundle\Type;

use Builderius\GraphQL\Error\Error;
use Builderius\GraphQL\Language\AST\BooleanValueNode;
use Builderius\GraphQL\Language\AST\Node;
use Builderius\GraphQL\Language\AST\StringValueNode;
use Builderius\GraphQL\Type\Definition\ScalarType;
use Exception;

class BooleanOrDataVarType extends ScalarType
{
    public $name = 'BooleanOrDataVar';
    public $description = 'bool|"{{localDataVar}}"|"[[globalDataVar]]"';

    /**
     * @param mixed $value
     */
    public function serialize($value): bool|string|null
    {
        return is_bool($value) ?
            $value :
            (
            (
                (is_string($value) && str_contains($value, '[[') && str_contains($value, ']]')) ||
                (is_string($value) && str_contains($value, '{{') && str_contains($value, '}}'))
            ) ?
                $value :
                null
            );
    }

    /**
     * @param mixed $value
     */
    public function parseValue($value) : mixed
    {
        return is_bool($value) ?
            $value :
            (
                (
                    (is_string($value) && str_contains($value, '[[') && str_contains($value, ']]')) ||
                    (is_string($value) && str_contains($value, '{{') && str_contains($value, '}}'))
                ) ?
                $value :
                null
            );
    }
    /**
     * @throws Exception
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): mixed
    {
        if ($valueNode instanceof BooleanValueNode) {
            return (bool)$valueNode->value;
        }
        if ($valueNode instanceof StringValueNode) {
            $bool = filter_var($valueNode->value, FILTER_VALIDATE_BOOLEAN);
            if ($bool !== false) {
                return (bool)$valueNode->value;
            } elseif ((str_contains($valueNode->value, '[[') && str_contains($valueNode->value, ']]'))) {
                return $valueNode->value;
            } elseif ((str_contains($valueNode->value, '{{') && str_contains($valueNode->value, '}}'))) {
                return $valueNode->value;
            } elseif ($valueNode->value === '') {
                return null;
            }
        }
        // Intentionally without message, as all information already in wrapped Exception
        throw new Error();
    }
}
